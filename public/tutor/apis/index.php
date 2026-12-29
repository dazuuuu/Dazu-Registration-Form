<?php
// API Playground (tutor only): pick one of your own students (or yourself), waive their access window for however
// long the lesson needs, then open the docs & tester for them. Nothing here touches real student/payment data —
// it is a separate training sandbox (ApiPlaygroundService.php) so a locked (unpaid fees) account is never an issue.
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/helpers/uploads.php';
require_once __DIR__ . '/../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../app/v1/models/Session.php';
require_once __DIR__ . '/../../../app/v1/models/AssignmentModel.php';
require_once __DIR__ . '/../../../app/v1/services/ApiPlaygroundService.php';
require_once __DIR__ . '/../../../app/v1/services/ApiSandboxService.php';

Middleware::requireTutor();
$db = \Models\Connection::getInstance()->getConnection();
$me = (int) ($_SESSION['user_id'] ?? 0);
$self = url('tutor/apis/index.php');
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$st = $db->prepare('SELECT id FROM tutors WHERE user_id = ?');
$st->execute([$me]);
$tutorId = (int) $st->fetchColumn();

if (!apx_installed($db)) {
    $page_title = 'API Playground';
    ob_start();
    echo '<div class="card-tutor p-3"><div class="alert alert-warning mb-0">Not set up yet — ask the office to run System Updates (migration 148).</div></div>';
    $content = ob_get_clean();
    require __DIR__ . '/../../templates/tutor/layout.php';
    exit;
}
apx_seed_if_empty($db);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        SessionModel::setFlash('error', 'Security check failed. Please try again.');
        header('Location: ' . $self);
        exit;
    }
    if (($_POST['action'] ?? '') === 'revoke') {
        $uid = (int) ($_POST['user_id'] ?? 0);
        $mine = (new \Models\AssignmentModel($db))->tutorStudents($tutorId);
        if ($uid === $me || array_key_exists($uid, $mine)) {
            apx_revoke($db, $uid);
            SessionModel::setFlash('success', 'Access revoked.');
        }
        header('Location: ' . $self);
        exit;
    }
    if (($_POST['action'] ?? '') === 'reset_token') {
        $uid = (int) ($_POST['user_id'] ?? 0);
        $mine = (new \Models\AssignmentModel($db))->tutorStudents($tutorId);
        if ($uid === $me || array_key_exists($uid, $mine)) {
            apx_reset_token($db, $uid);
            SessionModel::setFlash('success', 'Token reset — their old token stopped working, and any exam/access state was cleared.');
        }
        header('Location: ' . $self);
        exit;
    }

    $ids = array_values(array_unique(array_map('intval', (array) ($_POST['user_ids'] ?? []))));
    $minutes = (int) ($_POST['minutes'] ?? 60);
    $examMode = !empty($_POST['exam_mode']);
    $mine = (new \Models\AssignmentModel($db))->tutorStudents($tutorId);
    $granted = [];
    foreach ($ids as $uid) {
        $own = $uid === $me || array_key_exists($uid, $mine);
        if (!$own) continue; // silently skip anything that is not this tutor's own student or themself
        apx_issue_token($db, $uid, $uid === $me ? 'tutor' : 'student', $me);
        if ($examMode) {
            apx_waive_exam($db, $uid, $minutes, 999999);
        } else {
            apx_waive($db, $uid, $minutes);
        }
        $granted[] = $uid;
    }
    if (!$granted) {
        SessionModel::setFlash('error', 'Select at least one student (or yourself) first.');
    } else {
        $msg = $examMode
            ? 'API Exam started for ' . count($granted) . ' account' . (count($granted) === 1 ? '' : 's') . ' for up to ' . $minutes . ' minute' . ($minutes === 1 ? '' : 's') . '. Every connection counts and scores — end it yourself when you want it over.'
            : 'Access granted to ' . count($granted) . ' account' . (count($granted) === 1 ? '' : 's') . ' for ' . $minutes . ' minute' . ($minutes === 1 ? '' : 's') . '.';
        SessionModel::setFlash('success', $msg);
        if (count($granted) === 1) { header('Location: ' . url('tutor/apis/docs.php?u=' . $granted[0])); exit; }
    }
    header('Location: ' . $self);
    exit;
}

// You always have your own playground ready, with no extra clicks — so you can retest anything a student
// reports as "not working" on your own account, right away. Auto-renews whenever it's within a day of expiring.
apx_issue_token($db, $me, 'tutor', $me);
$myTokenCheck = apx_token_row($db, $me);
if (empty($myTokenCheck['waived_until']) || strtotime($myTokenCheck['waived_until'] . ' UTC') < time() + 86400) {
    apx_waive($db, $me, 43200); // 30 days
}

$students = (new \Models\AssignmentModel($db))->tutorStudents($tutorId);
$tokens = [];
if ($students || $me) {
    $ids = array_merge(array_keys($students), [$me]);
    $in = implode(',', array_map('intval', $ids));
    foreach ($db->query("SELECT * FROM api_playground_tokens WHERE user_id IN ($in)")->fetchAll(PDO::FETCH_ASSOC) as $r) $tokens[(int) $r['user_id']] = $r;
}
$flash = SessionModel::getFlash('success') ?? null; $flashErr = SessionModel::getFlash('error') ?? null;

$page_title = 'API Playground';
ob_start();
?>
<div class="card-tutor p-3 p-md-4 mb-3">
    <h5 class="fw-bold mb-1"><i class="fas fa-plug text-success me-2"></i>API Playground</h5>
    <p class="text-muted small mb-0">A safe training sandbox — Authentication, User Management, Inventory, Orders &amp; Shopping and Payments, with lots of sample data. Pick a student (or yourself), grant access for the lesson, then open the docs and try real GET/POST/PATCH/DELETE calls.</p>
    <p class="text-muted small mb-0 mt-2">Looking for the self-service <strong>API Sandbox Generator</strong> (pick a project template, get your own full REST API) instead — no waiving needed? <a href="<?php echo $e(url('tutor/apis/sandbox.php')); ?>">Open your own API Sandbox</a>.</p>
</div>
<?php if ($flash): ?><div class="alert alert-success"><?php echo $e($flash); ?></div><?php endif; ?>
<?php if ($flashErr): ?><div class="alert alert-danger"><?php echo $e($flashErr); ?></div><?php endif; ?>

<form method="POST" id="apxGrantForm">
<?php echo csrf_field(); ?>
<div class="card-tutor p-3 p-md-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <h6 class="fw-bold mb-0">Select who gets access</h6>
        <div class="d-flex gap-2 align-items-center flex-wrap">
            <div class="form-check form-switch mb-0 me-1">
                <input class="form-check-input" type="checkbox" role="switch" id="apxExamToggle" name="exam_mode" value="1">
                <label class="form-check-label small fw-semibold" for="apxExamToggle">API Exam</label>
            </div>
            <select name="minutes" class="form-select form-select-sm" style="width:auto">
                <?php foreach ([15 => '15 minutes', 60 => '1 hour', 240 => '4 hours', 1440 => '24 hours', 10080 => '7 days'] as $m => $l): ?>
                    <option value="<?php echo $m; ?>"<?php echo $m === 60 ? ' selected' : ''; ?>><?php echo $l; ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-sm btn-success" id="apxGrantBtn" disabled><i class="fas fa-unlock me-1"></i><span id="apxGrantLabel">Waive &amp; allow access</span> (<span id="apxGrantCount">0</span>)</button>
        </div>
    </div>
    <p class="text-muted small mb-2 d-none" id="apxExamHint"><i class="fas fa-circle-info me-1"></i>API Exam: every connection the student makes counts and earns points by data sent/received per request — there's no limit on connections, it just keeps counting until the time window ends or you end it yourself with "End now".</p>
    <table class="table table-sm align-middle mb-0">
        <thead><tr><th style="width:32px"><input type="checkbox" class="form-check-input" id="apxAll"></th><th>Who</th><th>Course</th><th>Access</th><th>Sandbox activity</th><th class="text-end"></th></tr></thead>
        <tbody>
        <?php
        $renderAccess = function (?array $tok) use ($e): string {
            if (!$tok) return '<span class="badge bg-secondary">No active waiver</span>';
            $active = !empty($tok['waived_until']) && strtotime($tok['waived_until'] . ' UTC') > time();
            if (!empty($tok['exam_mode'])) {
                $locked = !empty($tok['exam_closed_at']) || !$active;
                if ($locked) {
                    return '<span class="badge bg-dark">Exam closed — score ' . (int) $tok['exam_score'] . '</span>';
                }
                return '<span class="badge bg-warning text-dark">Exam live — ' . (int) $tok['attempts_used'] . ' connection' . ((int) $tok['attempts_used'] === 1 ? '' : 's') . ', score ' . (int) $tok['exam_score'] . '</span>';
            }
            return $active ? '<span class="badge bg-success">Active until ' . $e(date('j M, H:i', strtotime($tok['waived_until'] . ' UTC'))) . ' UTC</span>' : '<span class="badge bg-secondary">No active waiver</span>';
        };
        $myTok = $tokens[$me] ?? null; ?>
        <tr>
            <td><input type="checkbox" class="form-check-input apx-pick" name="user_ids[]" value="<?php echo $me; ?>"></td>
            <td class="small fw-semibold">Yourself</td>
            <td class="small text-muted">—</td>
            <td class="small"><?php echo $renderAccess($myTok); ?></td>
            <td class="small text-muted">Your own — see <a href="<?php echo $e(url('tutor/apis/sandbox.php')); ?>">API Sandbox</a></td>
            <td class="text-end"><?php if ($myTok): ?><a class="btn btn-sm btn-outline-dark" href="<?php echo $e(url('tutor/apis/docs.php?u=' . $me)); ?>">Docs &amp; tester</a><?php endif; ?></td>
        </tr>
        <?php foreach ($students as $uid => $s): $tok = $tokens[$uid] ?? null;
            $sbx = apisbx_installed($db) ? apisbx_my_instance($db, (int) $uid) : null; ?>
            <tr>
                <td><input type="checkbox" class="form-check-input apx-pick" name="user_ids[]" value="<?php echo (int) $uid; ?>"></td>
                <td class="small"><?php echo $e($s['full_name']); ?> <span class="text-muted"><?php echo $e($s['registration_no']); ?></span></td>
                <td class="small"><?php echo $e($s['course_title']); ?></td>
                <td class="small"><?php echo $renderAccess($tok); ?></td>
                <td class="small"><?php if ($sbx): ?><a href="<?php echo $e(url('tutor/apis/student_sandbox.php?u=' . (int) $uid)); ?>">View activity<?php echo apisbx_is_live($sbx) ? '' : ' (expired)'; ?></a><?php else: ?><span class="text-muted">No sandbox yet</span><?php endif; ?></td>
                <td class="text-end">
                    <?php if ($tok): ?><a class="btn btn-sm btn-outline-dark" href="<?php echo $e(url('tutor/apis/docs.php?u=' . (int) $uid)); ?>">Docs &amp; tester</a><?php endif; ?>
                    <?php if ($tok && !empty($tok['waived_until']) && strtotime($tok['waived_until'] . ' UTC') > time()): ?>
                    <form method="POST" class="d-inline" onsubmit="return confirm('Revoke access now?');">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="revoke">
                        <input type="hidden" name="user_id" value="<?php echo (int) $uid; ?>">
                        <button class="btn btn-sm btn-outline-danger">Revoke</button>
                    </form>
                    <?php endif; ?>
                    <?php if ($tok): ?>
                    <form method="POST" class="d-inline" onsubmit="return confirm('Reset <?php echo $e(addslashes($s['full_name'])); ?>\'s token? Their current token stops working immediately and any exam/access state is cleared.');">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="reset_token">
                        <input type="hidden" name="user_id" value="<?php echo (int) $uid; ?>">
                        <button class="btn btn-sm btn-outline-secondary">Reset token</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$students): ?><tr><td colspan="6" class="text-muted small">You have no students assigned yet — you can still grant yourself access above.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
</form>
<script>
(function () {
    var boxes = document.querySelectorAll('.apx-pick'), all = document.getElementById('apxAll'), btn = document.getElementById('apxGrantBtn');
    function upd() { var n = document.querySelectorAll('.apx-pick:checked').length; btn.disabled = !n; document.getElementById('apxGrantCount').textContent = n; }
    boxes.forEach(function (b) { b.addEventListener('change', upd); });
    all.addEventListener('change', function () { boxes.forEach(function (b) { b.checked = all.checked; }); upd(); });

    var examToggle = document.getElementById('apxExamToggle'),
        examHint = document.getElementById('apxExamHint'), grantLabel = document.getElementById('apxGrantLabel');
    examToggle.addEventListener('change', function () {
        examHint.classList.toggle('d-none', !examToggle.checked);
        grantLabel.textContent = examToggle.checked ? 'Start API Exam' : 'Waive & allow access';
    });
})();
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../../templates/tutor/layout.php';
