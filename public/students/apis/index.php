<?php
// Student: API Playground — your own bearer token and the training sandbox endpoints (Auth, Users, Inventory,
// Orders & Shopping, Payments), if your tutor has given you access. Separate sandbox, never your real account.
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../app/v1/services/ApiPlaygroundService.php';
require_once __DIR__ . '/../../../app/v1/helpers/course_share.php';

Middleware::requireStudent();
$db = \Models\Connection::getInstance()->getConnection();
$uid = (int) ($_SESSION['user_id'] ?? 0);
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$page_title = 'API Playground';
ob_start();

if (!apx_installed($db)) {
    echo '<div class="card-student p-3"><div class="alert alert-warning mb-0">Not set up yet. Ask your tutor.</div></div>';
} else {
    $token = apx_token_row($db, $uid);
    if (!$token) {
        echo '<div class="card-student p-3 p-md-4"><h5 class="fw-bold mb-2"><i class="fas fa-plug text-success me-2"></i>API Playground</h5>'
           . '<p class="text-muted mb-0">Your tutor has not given you access yet. Ask them to open <strong>API Playground</strong> on their dashboard and grant you access.</p></div>';
    } else {
        $name = 'Yourself';
        $active = !empty($token['waived_until']) && strtotime($token['waived_until'] . ' UTC') > time();
        $base = url('api/sandbox');
        $absBase = course_share_absolute_url($base);
        $cardClass = 'card-student';
        $waiveHint = 'Your access window has expired. Ask your tutor to waive it again from the API Playground page on their dashboard.';
        echo '<div class="card-student p-3 p-md-4 mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2">'
           . '<div class="small text-muted">Want to see this in action instead of raw requests? Try the demo storefront — browsing its Products page makes a real API call on your token.</div>'
           . '<a href="' . $e(url('students/apis/demo/index.php')) . '" target="_blank" class="btn btn-sm btn-success text-nowrap"><i class="fas fa-up-right-from-square me-1"></i>Preview demo website</a>'
           . '</div>';
        require __DIR__ . '/../../components/api_playground/docs_panel.php';
    }
}
$content = ob_get_clean();
require __DIR__ . '/../../templates/students/layout.php';
