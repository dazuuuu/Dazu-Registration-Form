<?php
// My ID Card (secretary portal): the same idea as a tutor's own ID page — she edits her printed name, title and
// email, uploads her signature (the photo is her existing profile photo), and downloads her staff ID card.
// The server refuses it unless the admin switched "id_card" on for her (checked on every request, secretary_require).
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/uploads.php';
require_once __DIR__ . '/../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../app/v1/helpers/secretary_ui.php';
require_once __DIR__ . '/../../../app/v1/services/StaffIdGeneric.php';

$sec = secretary_require('id_card');
$db = \Models\Connection::getInstance()->getConnection();
$uid = (int) SessionModel::get('user_id', 0);
$kind = 'secretary';

if (!sid_installed($db, $kind)) {
    $soon = ['My ID Card', 'fa-id-card', 'Not ready yet — ask the office to run System Updates (migration 147).', 'id_card'];
    require __DIR__ . '/../../components/secretary/soon.php';
    return;
}

$t = sid_person($db, $kind, $uid);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['sid_flash'] = ['error', 'Your session expired. Please try again.'];
    } else {
        $_SESSION['sid_flash'] = sid_handle_post($db, $t, $kind, false);
    }
    header('Location: ' . url('secretary/idcard/index.php'));
    exit;
}
$t = sid_issue($db, $kind, $t);

$page_title = 'My ID Card';
$sp_active = 'id_card';
$tidAdmin = false; $tidSelf = url('secretary/idcard/index.php');
ob_start();
?>
<section class="st-box">
    <div class="st-head"><h2><i class="fas fa-id-card me-2"></i>My ID Card</h2></div>
    <p class="text-muted small mt-2">Edit your name, title and email, upload your signature, and download your staff ID card. The ID number and when it expires are set by the office.</p>
    <?php require __DIR__ . '/../../components/staff_id/panel.php'; ?>
</section>
<?php $content = ob_get_clean(); require __DIR__ . '/../../templates/secretary/layout.php';
