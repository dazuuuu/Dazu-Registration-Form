<?php
// Student: API Exams — a dashboard page (not the storefront): your exam timer, insights (attempts/score, recent
// connections), the actual sandbox endpoints + a tester, and a button to preview the demo storefront.
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../app/v1/services/ApiPlaygroundService.php';
require_once __DIR__ . '/../../../app/v1/helpers/course_share.php';

Middleware::requireStudent();
$db = \Models\Connection::getInstance()->getConnection();
$uid = (int) ($_SESSION['user_id'] ?? 0);
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$page_title = 'API Exams';
ob_start();

if (!apx_installed($db)) {
    echo '<div class="card-student p-3"><div class="alert alert-warning mb-0">Not set up yet. Ask your tutor.</div></div>';
} else {
    $token = apx_token_row($db, $uid);
    if (!$token) {
        echo '<div class="card-student p-3 p-md-4"><h5 class="fw-bold mb-2"><i class="fas fa-flag-checkered text-success me-2"></i>API Exams</h5>'
           . '<p class="text-muted mb-0">Your tutor has not given you access yet. Ask them to open <strong>API Exams</strong> on their dashboard and assign you one.</p></div>';
    } else {
        $name = 'Yourself';
        $active = !empty($token['waived_until']) && strtotime($token['waived_until'] . ' UTC') > time();
        $locked = !empty($token['exam_mode']) && (!empty($token['exam_closed_at']) || !$active);
        $base = url('api/sandbox');
        $absBase = course_share_absolute_url($base);
        $cardClass = 'card-student';
        $waiveHint = 'Your access window has expired. Ask your tutor to waive it again, or re-assign the exam, from the API Exams page on their dashboard.';
        $deadlineIso = !empty($token['waived_until']) ? gmdate('c', strtotime($token['waived_until'] . ' UTC')) : null;

        $events = [];
        try {
            $st = $db->prepare('SELECT method, path, status_code, points_awarded, created_at FROM api_playground_exam_events WHERE token_id = ? ORDER BY created_at DESC, id DESC LIMIT 15');
            $st->execute([$token['id']]);
            $events = $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $ex) {
            // migration 159 not applied — no events table yet.
        }
        ?>
        <div class="card-student p-3 p-md-4 mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                <div>
                    <h5 class="fw-bold mb-1"><i class="fas fa-flag-checkered text-success me-2"></i>API Exams</h5>
                    <p class="text-muted small mb-0">Your exam status, points earned, and the live log of your own successful connections — plus the actual endpoints and a tester below, and a button to try it all through the demo storefront.</p>
                </div>
                <a href="<?php echo $e(url('students/apis/demo/index.php')); ?>" target="_blank" class="btn btn-sm btn-success text-nowrap"><i class="fas fa-up-right-from-square me-1"></i>Preview demo website</a>
            </div>
        </div>

        <div id="apxLiveStats">
        <?php if (!empty($token['exam_mode'])): ?>
        <div class="card-student p-3 p-md-4 mb-3">
            <?php if ($deadlineIso && !$locked): ?>
            <div style="background:#111827;color:#fff;border-radius:14px;padding:20px;margin-bottom:20px;text-align:center">
                <div style="font-size:12px;opacity:.6;text-transform:uppercase;letter-spacing:.08em">Time remaining</div>
                <div class="apxCountdown" data-deadline="<?php echo $e($deadlineIso); ?>" style="font-size:34px;font-weight:800;color:#ff5a3c;font-variant-numeric:tabular-nums">--:--:--</div>
            </div>
            <?php endif; ?>
            <div class="row g-3 text-center">
                <div class="col-4">
                    <div class="fw-bold" style="font-size:26px;color:#198754"><?php echo (int) $token['attempts_used']; ?></div>
                    <div class="small text-muted">Connections made</div>
                </div>
                <div class="col-4">
                    <div class="fw-bold" style="font-size:26px;color:#198754"><?php echo (int) $token['exam_score']; ?></div>
                    <div class="small text-muted">Points earned</div>
                </div>
                <div class="col-4">
                    <div class="fw-bold" style="font-size:26px;color:#198754"><?php echo $locked ? 'Closed' : 'Open'; ?></div>
                    <div class="small text-muted">Exam status</div>
                </div>
            </div>
        </div>
        <?php else: ?>
            <div class="alert alert-info">You're not on a graded exam right now — just plain API Playground access. Nothing here is scored until your tutor assigns one.</div>
        <?php endif; ?>

        <div class="card-student p-3 p-md-4 mb-3">
            <h6 class="fw-bold mb-2">Recent connections</h6>
            <?php if (!$events): ?>
                <p class="text-muted small mb-0">No connections yet — try an endpoint below, or visit the demo storefront's Products page to make your first call.</p>
            <?php else: ?>
            <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>When</th><th>Method</th><th>Endpoint</th><th>Status</th><th>Points</th></tr></thead>
                <tbody>
                <?php foreach ($events as $ev): ?>
                    <tr>
                        <td class="small"><?php echo $e(date('H:i:s', strtotime($ev['created_at'] . ' UTC'))); ?></td>
                        <td class="small fw-semibold"><?php echo $e($ev['method']); ?></td>
                        <td class="small"><code><?php echo $e($ev['path']); ?></code></td>
                        <td class="small"><span class="<?php echo (int) $ev['status_code'] < 300 ? 'text-success' : 'text-danger'; ?>"><?php echo (int) $ev['status_code']; ?></span></td>
                        <td class="small fw-bold">+<?php echo (int) $ev['points_awarded']; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <?php endif; ?>
        </div>
        </div>

        <div class="card-student p-3 p-md-4 mb-3">
            <h6 class="fw-bold mb-2">Endpoints &amp; tester</h6>
            <?php require __DIR__ . '/../../components/api_playground/docs_panel.php'; ?>
        </div>
        <script>
        (function () {
            function startCountdowns(root) {
                root.querySelectorAll('.apxCountdown').forEach(function (el) {
                    var deadline = new Date(el.dataset.deadline).getTime();
                    function tick() {
                        var diff = Math.max(0, deadline - Date.now());
                        var h = Math.floor(diff / 3600000), m = Math.floor((diff % 3600000) / 60000), s = Math.floor((diff % 60000) / 1000);
                        el.textContent = [h, m, s].map(function (n) { return String(n).padStart(2, '0'); }).join(':');
                    }
                    tick();
                    setInterval(tick, 1000);
                });
            }
            startCountdowns(document);

            async function refreshStats() {
                try {
                    var res = await fetch(location.pathname + location.search, { cache: 'no-store' });
                    var html = await res.text();
                    var doc = new DOMParser().parseFromString(html, 'text/html');
                    var fresh = doc.getElementById('apxLiveStats');
                    var cur = document.getElementById('apxLiveStats');
                    if (fresh && cur) { cur.innerHTML = fresh.innerHTML; startCountdowns(cur); }
                } catch (e) { /* network hiccup: just try again next tick */ }
            }
            setInterval(refreshStats, 8000);
        })();
        </script>
        <?php
    }
}
$content = ob_get_clean();
require __DIR__ . '/../../templates/students/layout.php';
