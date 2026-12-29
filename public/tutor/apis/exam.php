<?php
// API Exams (tutor only, ONE page): assign the exam to students, watch them connect live (attempts, points,
// locked/open) right here, and see the actual endpoints + try them yourself — no other pages to visit.
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../app/v1/models/AssignmentModel.php';
require_once __DIR__ . '/../../../app/v1/models/Session.php';
require_once __DIR__ . '/../../../app/v1/services/ApiPlaygroundService.php';
require_once __DIR__ . '/../../../app/v1/helpers/course_share.php';

Middleware::requireTutor();
$db = \Models\Connection::getInstance()->getConnection();
$me = (int) ($_SESSION['user_id'] ?? 0);
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$self = url('tutor/apis/exam.php');
$st = $db->prepare('SELECT id FROM tutors WHERE user_id = ?');
$st->execute([$me]);
$tutorId = (int) $st->fetchColumn();

if (!apx_installed($db)) {
    $page_title = 'API Exams';
    ob_start();
    echo '<div class="card-tutor p-3"><div class="alert alert-warning mb-0">Not set up yet — ask the office to run System Updates (migration 148, then 159).</div></div>';
    $content = ob_get_clean();
    require __DIR__ . '/../../templates/tutor/layout.php';
    exit;
}
apx_seed_if_empty($db);

$students = (new \Models\AssignmentModel($db))->tutorStudents($tutorId);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        SessionModel::setFlash('error', 'Security check failed. Please try again.');
        header('Location: ' . $self);
        exit;
    }
    $action = $_POST['action'] ?? '';

    if ($action === 'start') {
        $ids = array_values(array_unique(array_map('intval', (array) ($_POST['user_ids'] ?? []))));
        $minutes = max(1, min(10080, (int) ($_POST['minutes'] ?? 60)));
        $started = [];
        foreach ($ids as $uid) {
            if ($uid !== $me && !array_key_exists($uid, $students)) continue; // only your own students, or yourself
            apx_issue_token($db, $uid, $uid === $me ? 'tutor' : 'student', $me);
            apx_waive_exam($db, $uid, $minutes, 999999);
            $started[] = $uid;
        }
        SessionModel::setFlash($started ? 'success' : 'error', $started
            ? 'Exam assigned to ' . count($started) . ' account(s), window ' . $minutes . ' minute(s). Every connection counts and scores — end it yourself with "End now" when you want it over.'
            : 'Pick at least one student first.');
    } elseif ($action === 'revoke') {
        $uid = (int) ($_POST['user_id'] ?? 0);
        if ($uid === $me || array_key_exists($uid, $students)) {
            apx_revoke($db, $uid);
            SessionModel::setFlash('success', 'Exam ended.');
        }
    } elseif ($action === 'reset_token') {
        $uid = (int) ($_POST['user_id'] ?? 0);
        if ($uid === $me || array_key_exists($uid, $students)) {
            apx_reset_token($db, $uid);
            SessionModel::setFlash('success', 'Token reset — their old token stopped working, and any exam/access state was cleared.');
        }
    } elseif ($action === 'reset_timer') {
        $ids = array_values(array_unique(array_map('intval', (array) ($_POST['user_ids'] ?? []))));
        $minutes = max(1, min(10080, (int) ($_POST['minutes'] ?? 60)));
        $allowed = array_values(array_filter($ids, fn($uid) => $uid === $me || array_key_exists($uid, $students)));
        $n = $allowed ? apx_reset_timer($db, $allowed, $minutes) : 0;
        SessionModel::setFlash($n ? 'success' : 'error', $n
            ? 'Timer reset for ' . $n . ' account(s): ' . $minutes . ' more minute(s). Score and attempts so far are unchanged.'
            : 'Pick at least one student (or yourself) first.');
    }
    header('Location: ' . $self . (isset($_GET['u']) ? '?u=' . (int) $_GET['u'] : ''));
    exit;
}

// Who the endpoints/try-it panel below previews as — defaults to yourself.
$u = (int) ($_GET['u'] ?? $me);
$viewingOwn = $u === $me;
$name = $viewingOwn ? 'Yourself' : ($students[$u]['full_name'] ?? null);
if (!$viewingOwn && $name === null) { $u = $me; $viewingOwn = true; $name = 'Yourself'; }

apx_issue_token($db, $u, $viewingOwn ? 'tutor' : 'student', $me);
$token = apx_token_row($db, $u);
$active = $token && !empty($token['waived_until']) && strtotime($token['waived_until'] . ' UTC') > time();
$base = url('api/sandbox');
$absBase = course_share_absolute_url($base);
$cardClass = 'card-tutor';
$waiveHint = 'No access window yet. Assign the exam below, then come back and pick this person from the list.';

$flash = SessionModel::getFlash('success') ?? null;
$flashErr = SessionModel::getFlash('error') ?? null;

// Live activity: every student (+ yourself) who currently has an exam token, with their latest event.
function apx_exam_activity_rows(PDO $db, int $tutorUserId, array $students): array
{
    $ids = array_merge([$tutorUserId], array_keys($students));
    $in = implode(',', array_map('intval', $ids));
    if ($in === '') return [];
    $rows = $db->query("SELECT * FROM api_playground_tokens WHERE user_id IN ($in) AND exam_mode = 1 ORDER BY attempts_used DESC")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$r) {
        $last = $db->prepare('SELECT method, path, status_code, points_awarded, created_at FROM api_playground_exam_events WHERE token_id = ? ORDER BY id DESC LIMIT 1');
        $last->execute([(int) $r['id']]);
        $r['last_event'] = $last->fetch(PDO::FETCH_ASSOC) ?: null;
        $r['display_name'] = (int) $r['user_id'] === $tutorUserId ? 'Yourself' : ($students[(int) $r['user_id']]['full_name'] ?? ('User #' . $r['user_id']));
    }
    return $rows;
}

$page_title = 'API Exams';
ob_start();
?>
<div class="card-tutor p-3 p-md-4 mb-3">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
        <div>
            <h5 class="fw-bold mb-1"><i class="fas fa-flag-checkered text-success me-2"></i>API Exams</h5>
            <p class="text-muted small mb-0">Assign the exam to one or more students below. Watch them connect live in the activity table — attempts used and points earned update automatically as they make requests. The endpoints they're calling (and a tester to try them yourself) are further down this same page.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="<?php echo $e(url('students/apis/demo/index.php')); ?>" target="_blank" class="btn btn-sm btn-outline-dark text-nowrap"><i class="fas fa-up-right-from-square me-1"></i>Preview demo website</a>
            <a href="<?php echo $e(url('tutor/apis/demo_images.php')); ?>" class="btn btn-sm btn-outline-secondary text-nowrap"><i class="fas fa-image me-1"></i>Manage images</a>
            <a href="<?php echo $e(url('tutor/apis/demo_orders.php')); ?>" class="btn btn-sm btn-outline-secondary text-nowrap"><i class="fas fa-box me-1"></i>View orders</a>
        </div>
    </div>
</div>
<?php if ($flash): ?><div class="alert alert-success"><?php echo $e($flash); ?></div><?php endif; ?>
<?php if ($flashErr): ?><div class="alert alert-danger"><?php echo $e($flashErr); ?></div><?php endif; ?>

<div class="card-tutor p-3 p-md-4 mb-3">
    <h6 class="fw-bold mb-2">1. Assign the exam (or reset the timer for students already running one)</h6>
    <div class="table-responsive" style="max-height:260px;overflow-y:auto">
    <table class="table table-sm align-middle mb-0">
        <thead><tr><th style="width:32px"><input type="checkbox" class="form-check-input" id="apxAll"></th><th>Who</th><th>Course</th></tr></thead>
        <tbody>
            <tr>
                <td><input type="checkbox" class="form-check-input apx-pick" name="user_ids[]" value="<?php echo $me; ?>"></td>
                <td class="small fw-semibold">Yourself</td>
                <td class="small text-muted">—</td>
            </tr>
            <?php foreach ($students as $uid => $s): ?>
            <tr>
                <td><input type="checkbox" class="form-check-input apx-pick" name="user_ids[]" value="<?php echo (int) $uid; ?>"></td>
                <td class="small"><?php echo $e($s['full_name']); ?> <span class="text-muted"><?php echo $e($s['registration_no']); ?></span></td>
                <td class="small"><?php echo $e($s['course_title']); ?></td>
            </tr>
            <?php endforeach; ?>
            <?php if (!$students): ?><tr><td colspan="3" class="text-muted small">You have no students assigned yet — you can still try it on yourself above.</td></tr><?php endif; ?>
        </tbody>
    </table>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center mt-2">
        <form method="POST" id="apxAssignForm" class="d-flex flex-wrap gap-2 align-items-center mb-0">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="start">
            <label class="small text-muted mb-0">Time window</label>
            <select name="minutes" class="form-select form-select-sm" style="width:auto">
                <?php foreach ([15 => '15 minutes', 60 => '1 hour', 240 => '4 hours', 1440 => '24 hours', 10080 => '7 days'] as $m => $l): ?>
                    <option value="<?php echo $m; ?>"<?php echo $m === 60 ? ' selected' : ''; ?>><?php echo $l; ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-sm btn-success" id="apxAssignBtn" disabled><i class="fas fa-play me-1"></i>Assign exam (<span id="apxAssignCount">0</span>)</button>
        </form>
        <form method="POST" id="apxResetTimerForm" class="d-flex flex-wrap gap-2 align-items-center mb-0" onsubmit="return confirm('Reset the timer for the selected account(s)? Score and attempts so far stay as they are — only the time window restarts.');">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="reset_timer">
            <select name="minutes" class="form-select form-select-sm" style="width:auto">
                <?php foreach ([15 => '15 minutes', 60 => '1 hour', 240 => '4 hours', 1440 => '24 hours', 10080 => '7 days'] as $m => $l): ?>
                    <option value="<?php echo $m; ?>"<?php echo $m === 60 ? ' selected' : ''; ?>><?php echo $l; ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-sm btn-outline-primary" id="apxResetTimerBtn" disabled><i class="fas fa-clock-rotate-left me-1"></i>Reset timer (<span id="apxResetTimerCount">0</span>)</button>
        </form>
    </div>
</div>

<div class="card-tutor p-3 p-md-4 mb-3">
    <h6 class="fw-bold mb-2">2. Watch them connect <span class="badge bg-light text-dark fw-normal" id="apxLiveDot"><i class="fas fa-circle text-success me-1" style="font-size:6px"></i>live</span></h6>
    <div id="apxLiveActivity">
        <?php
        $rows = apx_exam_activity_rows($db, $me, $students);
        if (!$rows): ?>
            <p class="text-muted small mb-0">No exam running yet. Assign one above and this table fills in as soon as a student makes their first request.</p>
        <?php else: ?>
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Student</th><th>Status</th><th>Attempts</th><th>Score</th><th>Last action</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r):
                $isActive = !empty($r['waived_until']) && strtotime($r['waived_until'] . ' UTC') > time();
                $locked = !empty($r['exam_closed_at']) || !$isActive;
            ?>
                <tr>
                    <td class="small fw-semibold"><?php echo $e($r['display_name']); ?></td>
                    <td class="small"><?php echo $locked ? '<span class="badge bg-dark">Closed</span>' : '<span class="badge bg-warning text-dark">Live</span>'; ?></td>
                    <td class="small"><?php echo (int) $r['attempts_used']; ?></td>
                    <td class="small fw-bold"><?php echo (int) $r['exam_score']; ?></td>
                    <td class="small text-muted">
                        <?php if ($r['last_event']): ?>
                            <?php echo $e($r['last_event']['method']); ?> <?php echo $e($r['last_event']['path']); ?>
                            — <?php echo (int) $r['last_event']['status_code']; ?>
                            (<?php echo '+' . (int) $r['last_event']['points_awarded']; ?> pt<?php echo ((int) $r['last_event']['points_awarded'] === 1 ? '' : 's'); ?>)
                        <?php else: ?>no connections yet<?php endif; ?>
                    </td>
                    <td class="text-end d-flex gap-1 justify-content-end">
                        <?php if (!$locked): ?>
                        <form method="POST" onsubmit="return confirm('End this exam now?');">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="revoke">
                            <input type="hidden" name="user_id" value="<?php echo (int) $r['user_id']; ?>">
                            <button class="btn btn-sm btn-outline-danger">End now</button>
                        </form>
                        <?php endif; ?>
                        <form method="POST" onsubmit="return confirm('Reset <?php echo $e(addslashes($r['display_name'])); ?>\'s timer for another 60 minutes? Score and attempts so far stay as they are.');">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="reset_timer">
                            <input type="hidden" name="user_ids[]" value="<?php echo (int) $r['user_id']; ?>">
                            <input type="hidden" name="minutes" value="60">
                            <button class="btn btn-sm btn-outline-primary">Reset timer</button>
                        </form>
                        <form method="POST" onsubmit="return confirm('Reset this token? Their current token stops working immediately and any exam progress is cleared.');">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="reset_token">
                            <input type="hidden" name="user_id" value="<?php echo (int) $r['user_id']; ?>">
                            <button class="btn btn-sm btn-outline-secondary">Reset token</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<div class="card-tutor p-3 p-md-4 mb-3">
    <h6 class="fw-bold mb-2">3. Preview the actual endpoints as <?php echo $e($name); ?></h6>
    <form method="GET" class="d-flex flex-wrap gap-2 align-items-center mb-2">
        <select name="u" class="form-select form-select-sm" style="max-width:320px" onchange="this.form.submit()">
            <option value="<?php echo $me; ?>"<?php echo $viewingOwn ? ' selected' : ''; ?>>Yourself (unlimited preview)</option>
            <?php foreach ($students as $uid => $s): ?>
                <option value="<?php echo (int) $uid; ?>"<?php echo ((int) $uid === $u) ? ' selected' : ''; ?>><?php echo $e($s['full_name']); ?> (<?php echo $e($s['registration_no']); ?>)</option>
            <?php endforeach; ?>
        </select>
        <noscript><button class="btn btn-sm btn-outline-dark">Switch</button></noscript>
    </form>
    <?php if (!$viewingOwn): ?>
    <form method="POST" class="mb-3" onsubmit="return confirm('Reset <?php echo $e(addslashes($name)); ?>\'s token? Their current token stops working immediately and any exam progress is cleared.');">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="reset_token">
        <input type="hidden" name="user_id" value="<?php echo (int) $u; ?>">
        <button class="btn btn-sm btn-outline-secondary"><i class="fas fa-rotate me-1"></i>Reset <?php echo $e($name); ?>'s token</button>
    </form>
    <?php endif; ?>
    <?php require __DIR__ . '/../../components/api_playground/docs_panel.php'; ?>
</div>

<script>
(function () {
    var boxes = document.querySelectorAll('.apx-pick'), all = document.getElementById('apxAll'),
        btn = document.getElementById('apxAssignBtn'), count = document.getElementById('apxAssignCount'),
        resetBtn = document.getElementById('apxResetTimerBtn'), resetCount = document.getElementById('apxResetTimerCount');
    function upd() {
        var n = document.querySelectorAll('.apx-pick:checked').length;
        btn.disabled = !n; count.textContent = n;
        resetBtn.disabled = !n; resetCount.textContent = n;
    }
    boxes.forEach(function (b) { b.addEventListener('change', upd); });
    all.addEventListener('change', function () { boxes.forEach(function (b) { b.checked = all.checked; }); upd(); });

    // The checkboxes live outside both forms (they're shared by "Assign exam" and "Reset timer"), so copy the
    // checked ids in as hidden fields right before whichever form actually submits.
    function injectIds(form) {
        form.querySelectorAll('input[name="user_ids[]"]').forEach(function (n) { n.remove(); });
        document.querySelectorAll('.apx-pick:checked').forEach(function (b) {
            var hidden = document.createElement('input');
            hidden.type = 'hidden'; hidden.name = 'user_ids[]'; hidden.value = b.value;
            form.appendChild(hidden);
        });
    }
    ['apxAssignForm', 'apxResetTimerForm'].forEach(function (id) {
        document.getElementById(id).addEventListener('submit', function () { injectIds(this); });
    });

    // Live activity: re-fetch this same page every few seconds and swap in just the activity table,
    // so attempts/points update on screen without the tutor doing anything or losing their place.
    async function refreshActivity() {
        try {
            var res = await fetch(location.pathname + location.search, { cache: 'no-store' });
            var html = await res.text();
            var doc = new DOMParser().parseFromString(html, 'text/html');
            var fresh = doc.getElementById('apxLiveActivity');
            var cur = document.getElementById('apxLiveActivity');
            if (fresh && cur) cur.innerHTML = fresh.innerHTML;
        } catch (e) { /* network hiccup: just try again next tick */ }
    }
    setInterval(refreshActivity, 4000);
})();
</script>

<?php
$content = ob_get_clean();
require __DIR__ . '/../../templates/tutor/layout.php';
