<?php
// Superadmin: My ID Card — the same idea as a tutor's own ID page: edit the printed name, title and email,
// upload a signature (the photo is the existing profile photo), and download the staff ID card.
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/helpers/uploads.php';
require_once __DIR__ . '/../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../app/v1/services/StaffIdGeneric.php';

Middleware::requireSuperPortal();
$db = \Models\Connection::getInstance()->getConnection();
$uid = (int) ($_SESSION['user_id'] ?? 0);
$kind = 'superadmin';
$self = url('superadmin/profile/id.php');
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

if (!sid_installed($db, $kind)) {
    $page_title = 'My ID Card';
    ob_start();
    echo '<div class="alert alert-warning">Not ready yet — run System Updates (migration 147) first.</div>';
    $content = ob_get_clean();
    require __DIR__ . '/../../templates/superadmin/layout.php';
    exit;
}

$t = sid_person($db, $kind, $uid);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['sid_flash'] = ['error', 'Your session expired. Please try again.'];
    } else {
        $_SESSION['sid_flash'] = sid_handle_post($db, $t, $kind, false);
    }
    header('Location: ' . $self);
    exit;
}
$t = sid_issue($db, $kind, $t);

$page_title = 'My ID Card';
$tidAdmin = false; $tidSelf = $self;
ob_start();
?>
<div class="container-fluid py-4">
    <h2 class="mb-1"><i class="fas fa-id-card text-success me-2"></i>My ID Card</h2>
    <p class="text-muted small mb-3">Edit your name, title and email, upload your signature, and download your staff ID card. The ID number and when it expires are set in Admin → Tutor IDs.</p>
    <?php require __DIR__ . '/../../components/staff_id/panel.php'; ?>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/../../templates/superadmin/layout.php';
