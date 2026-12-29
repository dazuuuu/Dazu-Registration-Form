<?php
// Student: My profile — change or delete their photo, and change their password (OTP-verified).
// Their name comes from their approved registration and can't be changed here.
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../app/v1/helpers/profile_photo.php';
require_once __DIR__ . '/../../../app/v1/helpers/profile_security.php';
require_once __DIR__ . '/../../../app/v1/helpers/guardian_contact.php';

Middleware::requireStudent();
$db = \Models\Connection::getInstance()->getConnection();
$uid = (int) ($_SESSION['user_id'] ?? 0);
$self = url('students/profile/index.php');
pp_handle($db, $uid, $self);
psec_handle_post($db, $uid, $self, false);

$regSt = $db->prepare("SELECT * FROM registrations WHERE user_id = ? AND status = 'approved' ORDER BY id DESC LIMIT 1");
$regSt->execute([$uid]);
$myReg = $regSt->fetch(PDO::FETCH_ASSOC) ?: null;
$studentName = $myReg['full_name'] ?? null;

if ($myReg && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_parent_contact') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        SessionModel::setFlash('error', 'Security check failed. Please try again.');
    } else {
        $r = guardian_contact_save($db, $myReg, $_POST['parent_phone'] ?? '', $_POST['parent_email'] ?? '');
        SessionModel::setFlash($r['ok'] ? 'success' : 'error', $r['ok'] ? 'Parent/guardian contact saved.' : $r['error']);
    }
    header('Location: ' . $self . '#guardian'); exit();
}
$guardian = $myReg ? guardian_contact_get($db, (int) $myReg['id']) : ['parent_phone' => '', 'parent_email' => ''];

$page_title = 'My profile';
ob_start();
require __DIR__ . '/../../components/profile/photo_card.php';
psec_card($db, $uid, false, $studentName);
if ($myReg): ?>
<div class="card-tutor p-3 p-md-4 mt-3" id="guardian">
    <div class="fw-bold mb-2"><i class="fas fa-user-shield text-success me-1"></i>Parent/guardian contact</div>
    <?php if (empty($guardian['parent_phone'])): ?>
    <div class="alert alert-warning mb-3"><i class="fas fa-triangle-exclamation me-1"></i>Please add your parent or guardian's phone number. Payment receipts and fee reminders are sent to them, not to you.</div>
    <?php endif; ?>
    <form method="POST" class="row g-2">
        <?php echo csrf_field(); ?><input type="hidden" name="action" value="update_parent_contact">
        <div class="col-sm-6"><label class="form-label small">Parent/guardian phone</label><input type="text" name="parent_phone" class="form-control" value="<?php echo htmlspecialchars((string)$guardian['parent_phone'], ENT_QUOTES); ?>" required></div>
        <div class="col-sm-6"><label class="form-label small">Parent/guardian email <span class="text-muted">(optional)</span></label><input type="email" name="parent_email" class="form-control" value="<?php echo htmlspecialchars((string)$guardian['parent_email'], ENT_QUOTES); ?>"></div>
        <div class="col-12"><button class="btn btn-primary">Save parent contact</button></div>
    </form>
</div>
<?php endif;
require_once __DIR__ . '/../../../app/v1/services/StudentLetterService.php';
if (sl_installed($db) && ($slRegs = sl_student_regs($db, $uid))): ?>
<div class="card-tutor p-3 p-md-4 mt-3">
    <div class="fw-bold mb-2"><i class="fas fa-envelope-open-text text-success me-1"></i>Letter of recommendation</div>
    <?php foreach ($slRegs as $slr): sl_sync($db, (int) $slr['id']); $slL = sl_letter($db, (int) $slr['id']); ?>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 border-top">
            <span><?php echo htmlspecialchars($slr['title']); ?></span>
            <?php if ($slL): ?><a class="btn btn-sm btn-success" href="<?php echo htmlspecialchars(url('letters/student.php?reg=' . (int) $slr['id'])); ?>">Open my letter</a>
            <?php else: ?><span class="small text-muted">Ready when your course is finished and your fees are paid in full.</span><?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>
<?php endif;
$content = ob_get_clean();
require __DIR__ . '/../../templates/students/layout.php';
