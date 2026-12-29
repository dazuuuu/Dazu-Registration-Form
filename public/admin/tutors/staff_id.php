<?php
// Admin: one Secretary's or Superadmin's staff ID card — same idea as admin/tutors/id.php (the tutor one), reusing
// the same panel (components/staff_id/panel.php) with full admin edit rights (name, title, email, ID number, signature, status, valid-until year).
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/helpers/uploads.php';
require_once __DIR__ . '/../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../app/v1/services/StaffIdGeneric.php';

Middleware::requireAdmin();
$db = \Models\Connection::getInstance()->getConnection();
$kind = (string) ($_GET['kind'] ?? '');
$id = (int) ($_GET['id'] ?? 0);
$self = url('admin/tutors/staff_id.php?kind=' . $kind . '&id=' . $id);
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

if (!isset(SID_KINDS[$kind]) || !sid_installed($db, $kind)) {
    http_response_code(404);
    exit('Not found. Run System Updates (migration 147) first.');
}
$st = $db->prepare('SELECT user_id FROM ' . SID_KINDS[$kind]['table'] . ' WHERE id = ?');
$st->execute([$id]);
$uid = (int) $st->fetchColumn();
$t = $uid ? sid_person($db, $kind, $uid) : null;
if (!$t) { http_response_code(404); exit('Not found.'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['sid_flash'] = ['error', 'Your session expired. Please try again.'];
    } else {
        $_SESSION['sid_flash'] = sid_handle_post($db, $t, $kind, true);
    }
    header('Location: ' . $self);
    exit;
}
$t = sid_issue($db, $kind, $t);

$page_title = sid_name($t) . ' — Staff ID';
$breadcrumbs = [['label' => 'Tutors', 'url' => url('admin/tutors/index.php')], ['label' => 'Tutor IDs', 'url' => url('admin/tutors/ids.php')], ['label' => sid_name($t), 'active' => true]];
$tidAdmin = true; $tidSelf = $self;
ob_start();
?>
<div class="container-fluid py-3">
    <a href="<?php echo $e(url('admin/tutors/ids.php')); ?>" class="btn btn-link btn-sm ps-0 mb-2">← Back to Tutor IDs</a>
    <h4 class="mb-1"><?php echo $e(sid_name($t)); ?> <span class="badge bg-secondary"><?php echo $e(SID_KINDS[$kind]['role']); ?></span></h4>
    <p class="text-muted small"><?php echo $e($t['email'] ?? ''); ?></p>
    <?php require __DIR__ . '/../../components/staff_id/panel.php'; ?>
</div>
<?php
$content = ob_get_clean();
require __DIR__ . '/../../templates/admin/layout.php';
