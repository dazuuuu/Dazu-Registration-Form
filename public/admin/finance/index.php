<?php
// Admin: Finance — the accounts module for school-fee payments. Shows the paybill students pay to, the
// automatic M-Pesa C2B reconciliation (a payment's account number = the student's registration number,
// matched and credited automatically), and any payment that couldn't be matched (wrong account number
// typed, etc.) for admin to link to the right student by hand — the fallback for when auto-matching misses.
// The existing per-student "submit my M-Pesa code, admin verifies" flow (admin/registrations/view.php) is
// untouched and still works alongside this.
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/helpers/uploads.php';
require_once __DIR__ . '/../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../app/v1/models/Session.php';
require_once __DIR__ . '/../../../app/v1/services/C2BPaymentService.php';

Middleware::requireAdmin();
$pdo = \Models\Connection::getInstance()->getConnection();
$me = (int) ($_SESSION['user_id'] ?? 0);
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$back = function (?string $ok, ?string $err = null) {
    if ($ok) SessionModel::setFlash('success', htmlspecialchars($ok));
    if ($err) SessionModel::setFlash('error', htmlspecialchars($err));
    header('Location: index.php');
    exit();
};

$installed = c2b_installed($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $installed) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) $back(null, 'Security check failed. Please refresh and try again.');
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'register_urls') {
        $r = c2b_register_urls();
        $r['ok'] ? $back('C2B Validation/Confirmation URLs registered with Safaricom.') : $back(null, $r['error'] ?? 'Could not register the URLs.');
    }

    if ($action === 'resolve') {
        $txId = (int) ($_POST['transaction_id'] ?? 0);
        $regNo = strtoupper(trim((string) ($_POST['registration_no'] ?? '')));
        if ($regNo === '') $back(null, 'Enter the student\'s registration number.');
        $st = $pdo->prepare("SELECT id FROM registrations WHERE UPPER(registration_no) = ? AND status = 'approved' LIMIT 1");
        $st->execute([$regNo]);
        $regId = (int) $st->fetchColumn();
        if (!$regId) $back(null, 'No approved student found with registration number "' . $regNo . '".');
        $r = c2b_resolve($pdo, $txId, $regId, $me);
        $r['ok'] ? $back('Payment matched to ' . $regNo . '.') : $back(null, $r['error']);
    }
    $back(null);
}

$cfg = c2b_cfg();
$cfgReady = !empty($cfg['consumer_key']) && !empty($cfg['consumer_secret']) && !empty($cfg['shortcode']);
$unmatched = $installed ? c2b_unmatched($pdo) : [];
$recent = $installed ? c2b_recent($pdo, 50) : [];
$monthTotal = 0.0; $monthCount = 0;
if ($installed) {
    $st = $pdo->query("SELECT COALESCE(SUM(trans_amount),0), COUNT(*) FROM c2b_transactions WHERE status = 'matched' AND created_at >= DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-01')");
    [$monthTotal, $monthCount] = $st->fetch(PDO::FETCH_NUM);
}

$page_title = 'Finance';
$breadcrumbs = [['label' => 'Finance', 'active' => true]];
ob_start();
?>
<?php if (!$installed): ?>
    <div class="alert alert-warning">Run <a href="<?php echo $e(url('admin/system/updates.php')); ?>">System Updates</a> first (update 144: C2B payments).</div>
<?php else: ?>

<div class="row g-3">
<div class="col-lg-4">
    <div class="card mb-3"><div class="card-body">
        <h5 class="mb-1">How students pay</h5>
        <p class="small text-muted mb-2">Shown on every student's dashboard, with their own account number filled in automatically.</p>
        <div class="p-3 rounded border bg-light">
            <div class="small text-muted text-uppercase fw-bold">Paybill</div>
            <div class="fs-4 fw-bold"><?php echo $e($cfg['shortcode'] ?? '4329721'); ?></div>
            <div class="small text-muted text-uppercase fw-bold mt-2">Account number</div>
            <div class="fw-semibold">Each student's own registration number</div>
        </div>
    </div></div>

    <div class="card mb-3"><div class="card-body">
        <h5 class="mb-1">Safaricom connection</h5>
        <p class="small text-muted mb-2">
            <?php echo $cfgReady ? '<span class="text-success"><i class="fas fa-circle-check"></i> Credentials filled in.</span>' : '<span class="text-danger"><i class="fas fa-circle-exclamation"></i> Fill in app/v1/config/mpesa_c2b.php first (consumer key, secret, shortcode).</span>'; ?>
        </p>
        <form method="POST"><?php echo csrf_field(); ?><input type="hidden" name="action" value="register_urls">
            <button class="btn btn-sm btn-primary w-100" <?php echo $cfgReady ? '' : 'disabled'; ?>><i class="fas fa-plug me-1"></i>Register C2B URLs with Safaricom</button>
        </form>
        <p class="small text-muted mt-2 mb-0">Only needed once, or again if the Validation/Confirmation web addresses in that config file ever change.</p>
    </div></div>

    <div class="card"><div class="card-body">
        <h5 class="mb-1">This month</h5>
        <div class="fs-3 fw-bold">KES <?php echo number_format((float) $monthTotal, 2); ?></div>
        <div class="small text-muted"><?php echo (int) $monthCount; ?> payment(s) auto-matched</div>
    </div></div>
</div>

<div class="col-lg-8">
    <div class="card mb-3"><div class="card-header fw-semibold d-flex justify-content-between align-items-center">
        <span>Needs matching to a student <?php if ($unmatched) echo '<span class="badge bg-warning text-dark">' . count($unmatched) . '</span>'; ?></span>
    </div>
        <?php if (!$unmatched): ?><div class="card-body text-muted small">Nothing waiting — every payment received has been matched automatically.</div><?php endif; ?>
        <div class="list-group list-group-flush">
        <?php foreach ($unmatched as $t): ?>
            <div class="list-group-item">
                <div class="d-flex justify-content-between flex-wrap gap-2">
                    <div>
                        <div class="fw-semibold">KES <?php echo number_format((float) $t['trans_amount'], 2); ?> <span class="text-muted small">· <?php echo $e($t['trans_id']); ?></span></div>
                        <div class="small text-muted">Typed as account "<strong><?php echo $e($t['bill_ref_number']); ?></strong>" <?php echo $t['payer_name'] ? '· ' . $e($t['payer_name']) : ''; ?> <?php echo $t['msisdn'] ? '· ' . $e($t['msisdn']) : ''; ?></div>
                        <div class="small text-muted"><?php echo $e(date('j M Y, H:i', strtotime($t['created_at']))); ?></div>
                    </div>
                    <form method="POST" class="d-flex gap-2 align-items-start">
                        <?php echo csrf_field(); ?><input type="hidden" name="action" value="resolve"><input type="hidden" name="transaction_id" value="<?php echo (int) $t['id']; ?>">
                        <input name="registration_no" class="form-control form-control-sm" style="width:160px" placeholder="Registration no." required>
                        <button class="btn btn-sm btn-success">Match</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
        </div>
    </div>

    <div class="card"><div class="card-header fw-semibold">Recent payments</div>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0">
        <thead><tr><th>When</th><th>Student</th><th>Account typed</th><th class="text-end">Amount</th><th>Status</th></tr></thead>
        <tbody>
        <?php if (!$recent): ?><tr><td colspan="5" class="text-muted small p-3">Nothing yet.</td></tr><?php endif; ?>
        <?php foreach ($recent as $t): ?>
            <tr>
                <td class="small"><?php echo $e(date('j M, H:i', strtotime($t['created_at']))); ?></td>
                <td class="small"><?php echo $t['full_name'] ? $e($t['full_name']) . '<div class="text-muted">' . $e($t['registration_no']) . '</div>' : '<span class="text-muted">—</span>'; ?></td>
                <td class="small"><?php echo $e($t['bill_ref_number']); ?></td>
                <td class="text-end fw-semibold">KES <?php echo number_format((float) $t['trans_amount'], 2); ?></td>
                <td><span class="badge bg-<?php echo $t['status'] === 'matched' ? 'success' : 'warning text-dark'; ?>"><?php echo $e(ucfirst($t['status'])); ?></span></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div></div>
</div>
</div>
<?php endif; ?>
<?php
$content = ob_get_clean();
require __DIR__ . '/../../templates/admin/layout.php';
