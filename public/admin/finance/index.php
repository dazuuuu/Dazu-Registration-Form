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
require_once __DIR__ . '/../../../app/v1/models/UserModel.php';
require_once __DIR__ . '/../../../app/v1/models/PasswordResetModel.php';
require_once __DIR__ . '/../../../app/v1/services/AuthNotifier.php';
require_once __DIR__ . '/../../../app/v1/services/C2BPaymentService.php';

/** Sends (or resends) the Finance PIN reset OTP to $uid's account email + phone, and records the session step. */
function fin_pin_send_otp(PDO $pdo, UserModel $users, int $uid): array {
    $account = $users->getUserById($uid);
    $email = (string) ($account['email'] ?? '');
    $profile = $users->getProfile($uid) ?: [];
    $name = trim(($profile['first_name'] ?? '') . ' ' . ($profile['last_name'] ?? '')) ?: ($account['username'] ?? $email);
    $reset = new PasswordResetModel($pdo);
    if ($reset->isRateLimited($email)) {
        return ['ok' => false, 'message' => 'Too many codes requested. Please wait an hour and try again.'];
    }
    $otpData = $reset->createOtp($uid, $email, (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    $mail = (new AuthNotifier())->sendPasswordResetOtp($email, $name, $otpData['otp'], 'Admin', $reset->getOtpTtlMinutes(), (string) ($profile['phone'] ?? ''));
    if (empty($mail['ok'])) {
        return ['ok' => false, 'message' => $mail['message'] ?? 'Could not send the verification code.'];
    }
    $_SESSION['fin_pin_reset'] = ['step' => 'otp', 'email' => $email, 'at' => time()];
    return ['ok' => true, 'message' => $mail['message'] ?? ('A verification code was sent to ' . $email . '.')];
}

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

// Locked by a 6-digit PIN, same shape as the tutor's wallet PIN: each admin sets their own on first visit,
// asked again each new login (or after "Lock"), 5 wrong tries lock it for 15 minutes, and a superadmin can
// reset it from Superadmin -> Admins (admin_finance_pins row deleted, so this admin is asked to set a fresh
// one next time). Replaces the old fixed, hardcoded, never-changeable ADMIN_FINANCE_PIN.
$pinReady = true;
try { $pdo->query("SELECT 1 FROM admin_finance_pins LIMIT 0"); } catch (Throwable $ex) { $pinReady = false; }
$pinRow = null;
if ($pinReady) {
    $st = $pdo->prepare("SELECT * FROM admin_finance_pins WHERE user_id = ?");
    $st->execute([$me]);
    $pinRow = $st->fetch(PDO::FETCH_ASSOC) ?: null;
}
$unlocked = !$pinReady || (($_SESSION['admin_finance_ok'] ?? 0) === $me);
$pinError = '';
$resetNotice = '';
$nowTs = date('Y-m-d H:i:s');
// Self-service "forgot my PIN" — no superadmin needed. Step 1 asks for the admin's own ACCOUNT password
// (proves it's really them, not just whoever is at the keyboard with the browser tab open); once that
// checks out we send a 6-digit OTP to their account email (and SMS, best-effort — see AuthNotifier) the
// same way "forgot password" does, and only once that OTP is verified do we let them set a new PIN.
$resetStep = (string) ($_SESSION['fin_pin_reset']['step'] ?? '');
if ($resetStep !== '' && (time() - (int) ($_SESSION['fin_pin_reset']['at'] ?? 0)) > 900) {
    unset($_SESSION['fin_pin_reset']);
    $resetStep = '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['set_pin', 'pin_unlock', 'pin_lock', 'pin_reset_start', 'pin_reset_request', 'pin_reset_resend', 'pin_reset_confirm', 'pin_reset_cancel'], true)) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $pinError = 'Security check failed. Please refresh and try again.';
    } elseif (($_POST['action'] ?? '') === 'pin_reset_start' && $pinRow) {
        $_SESSION['fin_pin_reset'] = ['step' => 'account_password', 'at' => time()];
        header('Location: ' . url('admin/finance/index.php')); exit();
    } elseif (($_POST['action'] ?? '') === 'pin_lock') {
        unset($_SESSION['admin_finance_ok']);
        header('Location: ' . url('admin/finance/index.php')); exit();
    } elseif (($_POST['action'] ?? '') === 'set_pin' && $pinReady && !$pinRow) {
        $p1 = (string) ($_POST['pin'] ?? ''); $p2 = (string) ($_POST['pin2'] ?? '');
        if (!preg_match('/^\d{6}$/', $p1)) $pinError = 'The PIN must be exactly 6 digits.';
        elseif ($p1 !== $p2) $pinError = 'The two PINs do not match.';
        elseif (preg_match('/^(\d)\1{5}$/', $p1) || in_array($p1, ['123456', '654321'], true)) $pinError = 'Choose a PIN that is harder to guess.';
        else {
            $pdo->prepare("INSERT INTO admin_finance_pins (user_id, pin_hash, created_at, updated_at) VALUES (?, ?, ?, ?)")->execute([$me, password_hash($p1, PASSWORD_DEFAULT), $nowTs, $nowTs]);
            $_SESSION['admin_finance_ok'] = $me;
            header('Location: ' . url('admin/finance/index.php')); exit();
        }
    } elseif (($_POST['action'] ?? '') === 'pin_unlock' && $pinRow) {
        if (!empty($pinRow['locked_until']) && $pinRow['locked_until'] > $nowTs) {
            $pinError = 'Too many wrong tries. Try again after ' . date('H:i', strtotime($pinRow['locked_until'])) . '.';
        } elseif (password_verify((string) ($_POST['pin'] ?? ''), $pinRow['pin_hash'])) {
            $pdo->prepare("UPDATE admin_finance_pins SET failed_tries = 0, locked_until = NULL WHERE user_id = ?")->execute([$me]);
            $_SESSION['admin_finance_ok'] = $me;
            header('Location: ' . url('admin/finance/index.php')); exit();
        } else {
            $tries = (int) $pinRow['failed_tries'] + 1;
            $lock = $tries >= 5 ? date('Y-m-d H:i:s', time() + 900) : null;
            $pdo->prepare("UPDATE admin_finance_pins SET failed_tries = ?, locked_until = ? WHERE user_id = ?")->execute([$lock ? 0 : $tries, $lock, $me]);
            $pinError = $lock ? 'Too many wrong tries. Finance is locked for 15 minutes.' : 'Wrong PIN. ' . (5 - $tries) . ' tries left.';
        }
    } elseif (($_POST['action'] ?? '') === 'pin_reset_cancel') {
        unset($_SESSION['fin_pin_reset']);
        header('Location: ' . url('admin/finance/index.php')); exit();
    } elseif (($_POST['action'] ?? '') === 'pin_reset_request' && $resetStep === 'account_password') {
        $users = new UserModel($pdo);
        $account = $users->getUserById($me);
        if (!password_verify((string) ($_POST['account_password'] ?? ''), $account['password_hash'] ?? '')) {
            $pinError = 'That is not your current account password.';
        } else {
            $sent = fin_pin_send_otp($pdo, $users, $me);
            if (!$sent['ok']) {
                $pinError = $sent['message'];
            } else {
                $resetStep = 'otp';
                $resetNotice = $sent['message'];
            }
        }
    } elseif (($_POST['action'] ?? '') === 'pin_reset_resend' && $resetStep === 'otp') {
        // Already proved identity via the account password in the step before this — resending doesn't need
        // it again. Important for a slow SMTP relay/email delay: the admin doesn't have to redo step 1 from
        // scratch just to get a fresh code, and a stale code sitting in their inbox stops being tempting to
        // (mis)enter once a newer one has clearly just been sent.
        $users = new UserModel($pdo);
        $sent = fin_pin_send_otp($pdo, $users, $me);
        if (!$sent['ok']) {
            $pinError = $sent['message'];
        } else {
            $resetNotice = $sent['message'];
        }
    } elseif (($_POST['action'] ?? '') === 'pin_reset_confirm' && $resetStep === 'otp') {
        $otp = trim((string) ($_POST['otp'] ?? ''));
        $p1 = (string) ($_POST['pin'] ?? ''); $p2 = (string) ($_POST['pin2'] ?? '');
        if (!preg_match('/^\d{6}$/', $otp)) {
            $pinError = 'Enter the 6-digit code.';
        } elseif (!preg_match('/^\d{6}$/', $p1)) {
            $pinError = 'The new PIN must be exactly 6 digits.';
        } elseif ($p1 !== $p2) {
            $pinError = 'The two PINs do not match.';
        } elseif (preg_match('/^(\d)\1{5}$/', $p1) || in_array($p1, ['123456', '654321'], true)) {
            $pinError = 'Choose a PIN that is harder to guess.';
        } else {
            $reset = new PasswordResetModel($pdo);
            $verify = $reset->verifyOtp((string) $_SESSION['fin_pin_reset']['email'], $otp);
            if (!$verify['ok'] || (int) ($verify['user_id'] ?? 0) !== $me) {
                $pinError = $verify['message'] ?? 'Invalid verification code.';
            } else {
                $hash = password_hash($p1, PASSWORD_DEFAULT);
                if ($pinRow) {
                    $pdo->prepare("UPDATE admin_finance_pins SET pin_hash = ?, failed_tries = 0, locked_until = NULL, updated_at = ? WHERE user_id = ?")->execute([$hash, $nowTs, $me]);
                } else {
                    $pdo->prepare("INSERT INTO admin_finance_pins (user_id, pin_hash, created_at, updated_at) VALUES (?, ?, ?, ?)")->execute([$me, $hash, $nowTs, $nowTs]);
                }
                unset($_SESSION['fin_pin_reset']);
                $_SESSION['admin_finance_ok'] = $me;
                header('Location: ' . url('admin/finance/index.php')); exit();
            }
        }
    }
}

if (!$unlocked) {
    $page_title = 'Finance';
    ob_start();
    $locked = $pinRow && !empty($pinRow['locked_until']) && $pinRow['locked_until'] > $nowTs;
    ?>
    <div class="card mx-auto" style="max-width:380px;margin-top:6vh"><div class="card-body text-center p-4">
        <div class="mb-3" style="width:64px;height:64px;border-radius:50%;background:#ecfdf5;color:#15803d;display:flex;align-items:center;justify-content:center;font-size:26px;margin:0 auto"><i class="fas fa-lock"></i></div>
        <?php if ($resetStep === 'otp'): ?>
        <h5 class="mb-1">Reset your Finance PIN</h5>
        <p class="small text-muted">Enter the 6-digit code we sent you, and your new PIN.</p>
        <?php if ($resetNotice): ?><div class="alert alert-info py-2 small"><?php echo $e($resetNotice); ?></div><?php endif; ?>
        <?php if ($pinError): ?><div class="alert alert-danger py-2 small"><?php echo $e($pinError); ?></div><?php endif; ?>
        <form method="POST" autocomplete="off"><?php echo csrf_field(); ?><input type="hidden" name="action" value="pin_reset_confirm">
            <input name="otp" class="form-control text-center mb-2" inputmode="numeric" pattern="\d{6}" maxlength="6" minlength="6" required placeholder="6-digit code" autofocus>
            <input name="pin" class="form-control text-center mb-2" style="letter-spacing:.6em;font-size:1.4rem;font-weight:700" type="password" inputmode="numeric" pattern="\d{6}" maxlength="6" minlength="6" required placeholder="New PIN">
            <input name="pin2" class="form-control text-center mb-3" style="letter-spacing:.6em;font-size:1.4rem;font-weight:700" type="password" inputmode="numeric" pattern="\d{6}" maxlength="6" minlength="6" required placeholder="Repeat new PIN">
            <button class="btn btn-success w-100 mb-2">Set new PIN and open</button>
        </form>
        <div class="d-flex justify-content-center gap-3">
            <form method="POST"><?php echo csrf_field(); ?><input type="hidden" name="action" value="pin_reset_resend">
                <button class="btn btn-link btn-sm">Resend code</button>
            </form>
            <form method="POST"><?php echo csrf_field(); ?><input type="hidden" name="action" value="pin_reset_cancel">
                <button class="btn btn-link btn-sm text-muted">Cancel</button>
            </form>
        </div>
        <?php elseif ($resetStep === 'account_password'): ?>
        <h5 class="mb-1">Reset your Finance PIN</h5>
        <p class="small text-muted">First, confirm it's you — enter your account (login) password. We'll then send a verification code to your account.</p>
        <?php if ($pinError): ?><div class="alert alert-danger py-2 small"><?php echo $e($pinError); ?></div><?php endif; ?>
        <form method="POST" autocomplete="off"><?php echo csrf_field(); ?><input type="hidden" name="action" value="pin_reset_request">
            <input name="account_password" type="password" class="form-control mb-3" required placeholder="Your account password" autofocus>
            <button class="btn btn-success w-100 mb-2">Send verification code</button>
        </form>
        <form method="POST"><?php echo csrf_field(); ?><input type="hidden" name="action" value="pin_reset_cancel">
            <button class="btn btn-link btn-sm text-muted">Cancel</button>
        </form>
        <?php elseif (!$pinRow): ?>
        <h5 class="mb-1">Set your Finance PIN</h5>
        <p class="small text-muted">Choose a 6-digit PIN. You will enter it every time you open Finance.</p>
        <?php if ($pinError): ?><div class="alert alert-danger py-2 small"><?php echo $e($pinError); ?></div><?php endif; ?>
        <form method="POST" autocomplete="off"><?php echo csrf_field(); ?><input type="hidden" name="action" value="set_pin">
            <input name="pin" class="form-control text-center mb-2" style="letter-spacing:.6em;font-size:1.4rem;font-weight:700" type="password" inputmode="numeric" pattern="\d{6}" maxlength="6" minlength="6" required placeholder="••••••" autofocus>
            <input name="pin2" class="form-control text-center mb-3" style="letter-spacing:.6em;font-size:1.4rem;font-weight:700" type="password" inputmode="numeric" pattern="\d{6}" maxlength="6" minlength="6" required placeholder="Repeat">
            <button class="btn btn-success w-100">Save PIN and open</button>
        </form>
        <?php else: ?>
        <h5 class="mb-1">Enter the Finance PIN</h5>
        <?php if ($pinError): ?><div class="alert alert-danger py-2 small"><?php echo $e($pinError); ?></div><?php endif; ?>
        <form method="POST" autocomplete="off"><?php echo csrf_field(); ?><input type="hidden" name="action" value="pin_unlock">
            <input name="pin" class="form-control text-center mb-3" style="letter-spacing:.6em;font-size:1.4rem;font-weight:700" type="password" inputmode="numeric" pattern="\d{6}" maxlength="6" minlength="6" required placeholder="••••••" autofocus<?php echo $locked ? ' disabled' : ''; ?>>
            <button class="btn btn-success w-100"<?php echo $locked ? ' disabled' : ''; ?>>Open Finance</button>
        </form>
        <form method="POST" class="mt-2"><?php echo csrf_field(); ?><input type="hidden" name="action" value="pin_reset_start">
            <button class="btn btn-link btn-sm text-muted">Forgot your PIN?</button>
        </form>
        <?php endif; ?>
    </div></div>
    <?php
    $content = ob_get_clean();
    require __DIR__ . '/../../templates/admin/layout.php';
    exit();
}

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
$txFilters = [
    'diploma_only' => !empty($_GET['diploma_only']),
    'from' => trim((string) ($_GET['from'] ?? '')),
    'to' => trim((string) ($_GET['to'] ?? '')),
];
$recent = $installed ? c2b_recent($pdo, 200, $txFilters) : [];
$monthTotal = 0.0; $monthCount = 0;
if ($installed) {
    $st = $pdo->query("SELECT COALESCE(SUM(trans_amount),0), COUNT(*) FROM c2b_transactions WHERE status = 'matched' AND created_at >= DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-01')");
    [$monthTotal, $monthCount] = $st->fetch(PDO::FETCH_NUM);
}

$page_title = 'Finance';
$breadcrumbs = [['label' => 'Finance', 'active' => true]];
ob_start();
?>
<div class="d-flex justify-content-end mb-2">
    <form method="POST"><?php echo csrf_field(); ?><input type="hidden" name="action" value="pin_lock"><button class="btn btn-sm btn-outline-secondary"><i class="fas fa-lock me-1"></i>Lock</button></form>
</div>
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
    <div class="card-body py-2 border-bottom">
        <form method="GET" class="row g-2 align-items-center small">
            <div class="col-auto"><label class="form-check"><input type="checkbox" class="form-check-input" name="diploma_only" value="1" onchange="this.form.submit()" <?php echo $txFilters['diploma_only'] ? 'checked' : ''; ?>> <span class="form-check-label">Diploma only</span></label></div>
            <div class="col-auto"><input type="date" name="from" class="form-control form-control-sm" value="<?php echo $e($txFilters['from']); ?>" placeholder="From"></div>
            <div class="col-auto"><input type="date" name="to" class="form-control form-control-sm" value="<?php echo $e($txFilters['to']); ?>" placeholder="To"></div>
            <div class="col-auto"><button class="btn btn-sm btn-outline-secondary">Filter</button></div>
            <?php if ($txFilters['diploma_only'] || $txFilters['from'] || $txFilters['to']): ?><div class="col-auto"><a href="<?php echo $e(url('admin/finance/index.php')); ?>" class="small">Clear</a></div><?php endif; ?>
        </form>
    </div>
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
