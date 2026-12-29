<?php
// "NovaTrend" demo storefront — My API Exam. A standalone page (opens in its own tab from everywhere else in the
// storefront) showing the student's own exam timer, attempts/score, and a log of their recent successful
// connections — so it never overlaps the storefront content it's linked from.
require_once __DIR__ . '/../../../../app/v1/init.php';
require_once __DIR__ . '/../../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../../app/v1/services/ApiPlaygroundService.php';
require_once __DIR__ . '/../../../../app/v1/helpers/course_share.php';
require_once __DIR__ . '/../../../../app/v1/helpers/demo_storefront.php';

Middleware::requireAuth();
$db = \Models\Connection::getInstance()->getConnection();
$uid = (int) ($_SESSION['user_id'] ?? 0);
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$base = url('students/apis/demo');

$token = apx_installed($db) ? apx_token_row($db, $uid) : null;
$active = $token && !empty($token['waived_until']) && strtotime($token['waived_until'] . ' UTC') > time();
$locked = $token && !empty($token['exam_mode']) && !empty($token['exam_closed_at']);

$events = [];
if ($token) {
    try {
        $st = $db->prepare('SELECT method, path, status_code, points_awarded, created_at FROM api_playground_exam_events WHERE token_id = ? ORDER BY created_at DESC, id DESC LIMIT 25');
        $st->execute([$token['id']]);
        $events = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (\Throwable $ex) {
        // migration 159 not applied — no events table yet.
    }
}

$deadlineIso = ($token && !empty($token['waived_until'])) ? gmdate('c', strtotime($token['waived_until'] . ' UTC')) : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><title>My API Exam — NovaTrend</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="refresh" content="8">
<?php echo demo_styles(); ?>
</head>
<body class="nt-body">
<?php echo demo_nav('products', $base, demo_cart_count()); ?>
<div class="nt-main">
    <div class="nt-section">
        <h2>My API Exam</h2>
        <div class="sub">This page refreshes itself every few seconds — keep it open in its own tab while you shop.</div>

        <?php if (!$token): ?>
            <div style="background:#fff3cd;border:1px solid #ffe69c;border-radius:10px;padding:16px;color:#664d03;">No API Playground token yet — ask your tutor to grant you access or start an API Exam.</div>
        <?php else: ?>

        <?php if ($deadlineIso && !$locked): ?>
        <div style="background:#111827;color:#fff;border-radius:14px;padding:20px;margin-bottom:24px;text-align:center">
            <div style="font-size:12px;opacity:.6;text-transform:uppercase;letter-spacing:.08em">Time remaining</div>
            <div id="nt-countdown" style="font-size:34px;font-weight:800;color:#ff5a3c;font-variant-numeric:tabular-nums">--:--:--</div>
        </div>
        <script>
        (function () {
            var deadline = new Date(<?php echo json_encode($deadlineIso); ?>).getTime();
            var el = document.getElementById('nt-countdown');
            function tick() {
                var diff = Math.max(0, deadline - Date.now());
                var h = Math.floor(diff / 3600000), m = Math.floor((diff % 3600000) / 60000), s = Math.floor((diff % 60000) / 1000);
                el.textContent = [h, m, s].map(function (n) { return String(n).padStart(2, '0'); }).join(':');
            }
            tick();
            setInterval(tick, 1000);
        })();
        </script>
        <?php endif; ?>

        <?php if ($token['exam_mode']): ?>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:16px;margin-bottom:28px">
            <div class="nt-exam-stat"><div class="num"><?php echo (int) $token['attempts_used']; ?></div><div class="label">Connections made</div></div>
            <div class="nt-exam-stat"><div class="num"><?php echo (int) $token['exam_score']; ?></div><div class="label">Points earned</div></div>
            <div class="nt-exam-stat"><div class="num"><?php echo $locked ? 'Closed' : 'Open'; ?></div><div class="label">Exam status</div></div>
        </div>
        <?php else: ?>
            <div style="background:#eef2ff;border:1px solid #c7d2fe;border-radius:10px;padding:16px;color:#3730a3;margin-bottom:24px">You're not on a graded exam right now — just plain API Playground access. Browse the storefront or hit the endpoints directly; nothing here is scored.</div>
        <?php endif; ?>

        <h3 style="font-size:16px;margin-bottom:12px">Recent connections</h3>
        <?php if (!$events): ?>
            <p style="color:#9ca3af;">No connections yet — browse the Products page or place an order to make your first API call.</p>
        <?php else: ?>
        <table class="nt-cart-table" style="font-size:13px">
            <thead><tr style="text-align:left;color:#9ca3af;font-size:12px"><th>When</th><th>Method</th><th>Endpoint</th><th>Status</th><th>Points</th></tr></thead>
            <tbody>
            <?php foreach ($events as $ev): ?>
                <tr>
                    <td><?php echo $e(date('H:i:s', strtotime($ev['created_at'] . ' UTC'))); ?></td>
                    <td><strong><?php echo $e($ev['method']); ?></strong></td>
                    <td><code><?php echo $e($ev['path']); ?></code></td>
                    <td><span style="color:<?php echo (int) $ev['status_code'] < 300 ? '#16a34a' : '#dc2626'; ?>"><?php echo (int) $ev['status_code']; ?></span></td>
                    <td>+<?php echo (int) $ev['points_awarded']; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>

        <?php endif; ?>
    </div>
</div>
<div class="nt-footer">NovaTrend is a fictional training storefront built for the API Playground — not a real store.</div>
</body>
</html>
