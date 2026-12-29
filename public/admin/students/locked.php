<?php
// Admin: every account that is currently locked out, and why — pulled from the three places
// this system stores a lock (users.is_active, users.account_status, registrations.portal_locked).
// Read-only aggregation; unlocking reuses the existing unlock methods, nothing new is invented.
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../app/v1/models/StudentModel.php';
require_once __DIR__ . '/../../../app/v1/models/Session.php';
require_once __DIR__ . '/../../../app/v1/controllers/StudentController.php';
require_once __DIR__ . '/../../../app/v1/services/StudentNotifier.php';

use Models\Connection;
use Models\StudentModel;
use Controllers\StudentController;

Middleware::requireAdmin();

$pdo = Connection::getInstance()->getConnection();
$studentModel = new StudentModel($pdo);
$self = basename($_SERVER['PHP_SELF']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        SessionModel::setFlash('error', 'Your session expired. Please try again.');
        header('Location: ' . $self); exit();
    }
    $action = $_POST['action'] ?? '';

    if ($action === 'unlock_portal') {
        $regId = (int) ($_POST['reg_id'] ?? 0);
        $studentModel->unlockPortal($regId);
        SessionModel::setFlash('success', 'Portal unlocked.');
    } elseif ($action === 'activate_user') {
        $uid = (int) ($_POST['user_id'] ?? 0);
        if ($uid > 0) {
            $pdo->prepare("UPDATE users SET is_active = 1, account_status = 'active' WHERE id = ?")->execute([$uid]);
            SessionModel::setFlash('success', 'Account activated.');
        }
    } elseif ($action === 'reset_password') {
        $regId = (int) ($_POST['reg_id'] ?? 0);
        $reg = $studentModel->getById($regId);
        $r = (new StudentController())->sendCredentials($regId);
        if ($r['ok'] && $reg) {
            $mail = (new StudentNotifier($pdo, null, true))->sendCredentials($reg, $r['temp_password']);
            [$flashType, $flashMsg] = StudentNotifier::credentialsFlash($mail, $reg, $r['temp_password']);
            SessionModel::setFlash($flashType, $flashMsg);
        } else {
            SessionModel::setFlash('error', $r['error'] ?? 'Could not reset password.');
        }
    }
    header('Location: ' . $self); exit();
}

$flash = null;
if ($f = SessionModel::getFlash('success')) $flash = ['type' => 'success', 'msg' => $f];
elseif ($f = SessionModel::getFlash('warning')) $flash = ['type' => 'warning', 'msg' => $f];
elseif ($f = SessionModel::getFlash('error')) $flash = ['type' => 'error', 'msg' => $f];

/* ====================================================================
   Gather every locked account, one row per mechanism.
   ==================================================================== */
$rows = [];

// 1. Deactivated accounts (users.is_active = 0).
$st = $pdo->query(
    "SELECT u.id AS user_id, u.username, r.role_name,
            reg.id AS reg_id, reg.full_name, reg.email, reg.registration_no
     FROM users u
     JOIN roles r ON r.id = u.role_id
     LEFT JOIN registrations reg ON reg.user_id = u.id AND reg.status = 'approved'
     WHERE u.is_active = 0
     GROUP BY u.id"
);
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $rows[] = [
        'user_id' => (int) $r['user_id'], 'reg_id' => $r['reg_id'] ? (int) $r['reg_id'] : null,
        'name' => $r['full_name'] ?: $r['username'], 'email' => $r['email'] ?: '', 'role' => $r['role_name'],
        'reason' => 'Account deactivated', 'mechanism' => 'is_active',
    ];
}

// 2. Suspended accounts (users.account_status = 'suspended') that aren't already a portal fee-lock (see #3 below).
$st = $pdo->query(
    "SELECT u.id AS user_id, u.username, r.role_name,
            reg.id AS reg_id, reg.full_name, reg.email, reg.registration_no, reg.portal_locked
     FROM users u
     JOIN roles r ON r.id = u.role_id
     LEFT JOIN registrations reg ON reg.user_id = u.id AND reg.status = 'approved'
     WHERE u.account_status = 'suspended'
     GROUP BY u.id"
);
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
    if (!empty($r['portal_locked'])) continue; // covered by mechanism #3, with the real reason
    $rows[] = [
        'user_id' => (int) $r['user_id'], 'reg_id' => $r['reg_id'] ? (int) $r['reg_id'] : null,
        'name' => $r['full_name'] ?: $r['username'], 'email' => $r['email'] ?: '', 'role' => $r['role_name'],
        'reason' => 'Suspended', 'mechanism' => 'account_status',
    ];
}

// 3. Student portal locked (registrations.portal_locked = 1) — fee arrears or a manual admin lock.
$st = $pdo->query(
    "SELECT reg.id AS reg_id, reg.user_id, reg.full_name, reg.email, reg.registration_no,
            reg.next_payment_due, reg.payment_plan, reg.portal_locked_at
     FROM registrations reg
     WHERE reg.portal_locked = 1 AND reg.status = 'approved'"
);
foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $overdue = $r['payment_plan'] !== 'full' && $r['next_payment_due'] && strtotime($r['next_payment_due']) < time();
    $rows[] = [
        'user_id' => $r['user_id'] ? (int) $r['user_id'] : null, 'reg_id' => (int) $r['reg_id'],
        'name' => $r['full_name'], 'email' => $r['email'] ?: '', 'role' => 'student',
        'reason' => $overdue ? 'Fee arrears (payment overdue since ' . date('d M Y', strtotime($r['next_payment_due'])) . ')' : 'Locked by admin',
        'mechanism' => 'portal_locked',
    ];
}

$page_title = 'Locked Accounts';
$breadcrumbs = [['label' => 'Students', 'url' => url('admin/students/index.php')], ['label' => 'Locked Accounts', 'active' => true]];

ob_start();
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
        <h5 class="mb-1"><i class="fas fa-lock me-2"></i>Locked Accounts</h5>
        <div class="text-muted small">Every account currently locked out, and why.</div>
    </div>
    <a href="<?php echo url('admin/students/index.php'); ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left me-1"></i>All students</a>
</div>

<?php if ($flash): ?>
    <div class="alert alert-<?php echo $flash['type'] === 'success' ? 'success' : ($flash['type'] === 'warning' ? 'warning' : 'danger'); ?> alert-dismissible fade show">
        <?php echo $flash['msg']; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if (!$rows): ?>
    <div class="card"><div class="card-body text-muted">No accounts are currently locked. 🎉</div></div>
<?php else: ?>
    <div class="card">
        <div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead><tr><th>Name</th><th>Role</th><th>Reason</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td>
                        <?php echo htmlspecialchars((string) $r['name']); ?>
                        <?php if ($r['email']): ?><div class="text-muted small"><?php echo htmlspecialchars((string) $r['email']); ?></div><?php endif; ?>
                    </td>
                    <td><span class="badge bg-secondary"><?php echo htmlspecialchars((string) $r['role']); ?></span></td>
                    <td><?php echo htmlspecialchars((string) $r['reason']); ?></td>
                    <td class="text-end text-nowrap">
                        <?php if ($r['mechanism'] === 'portal_locked'): ?>
                            <form method="POST" class="d-inline"><?php echo csrf_field(); ?><input type="hidden" name="action" value="unlock_portal"><input type="hidden" name="reg_id" value="<?php echo (int) $r['reg_id']; ?>">
                                <button class="btn btn-sm btn-outline-success">Unlock</button>
                            </form>
                        <?php else: ?>
                            <form method="POST" class="d-inline"><?php echo csrf_field(); ?><input type="hidden" name="action" value="activate_user"><input type="hidden" name="user_id" value="<?php echo (int) $r['user_id']; ?>">
                                <button class="btn btn-sm btn-outline-success">Unlock</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($r['role'] === 'student' && $r['reg_id']): ?>
                            <form method="POST" class="d-inline" onsubmit="return confirm('Send a new temporary password to this student?');">
                                <?php echo csrf_field(); ?><input type="hidden" name="action" value="reset_password"><input type="hidden" name="reg_id" value="<?php echo (int) $r['reg_id']; ?>">
                                <button class="btn btn-sm btn-outline-warning">Reset password</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </div>
<?php endif; ?>
<?php
$content = ob_get_clean();
require __DIR__ . '/../../templates/admin/layout.php';
