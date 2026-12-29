<?php
// Reusable "my name" (optional) + OTP-verified "change my password" block, shared by every role's
// own profile page (admin, superadmin, tutor, student). The OTP reuses the same password_reset_otps
// table/flow as "Forgot password" (PasswordResetModel/AuthNotifier) — just addressed to the logged-in
// user's own email instead of one typed on a public form, since they're already authenticated.
require_once __DIR__ . '/../models/UserModel.php';
require_once __DIR__ . '/../models/PasswordResetModel.php';
require_once __DIR__ . '/../models/Session.php';
require_once __DIR__ . '/../services/AuthNotifier.php';

if (!function_exists('psec_handle_post')) {
    /** Call near the top of a profile page, before any output. Redirects back to $self when it handles a POST. */
    function psec_handle_post(PDO $db, int $uid, string $self, bool $allowNameEdit): void
    {
        $action = $_POST['action'] ?? '';
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !in_array($action, ['update_name', 'send_otp', 'change_password'], true)) {
            return;
        }
        if (!csrf_verify($_POST['csrf_token'] ?? null)) {
            SessionModel::setFlash('error', 'Security check failed. Please refresh and try again.');
            header('Location: ' . $self);
            exit;
        }
        $users = new UserModel($db);

        if ($action === 'update_name') {
            if ($allowNameEdit) {
                $first = trim((string) ($_POST['first_name'] ?? ''));
                $last = trim((string) ($_POST['last_name'] ?? ''));
                if ($first === '') {
                    SessionModel::setFlash('error', 'Enter your first name.');
                } else {
                    $profile = $users->getProfile($uid) ?: [];
                    $users->updateProfile($uid, mb_substr($first, 0, 100), mb_substr($last, 0, 100), (string) ($profile['phone'] ?? ''));
                    SessionModel::setFlash('success', 'Name updated.');
                }
            }
            header('Location: ' . $self);
            exit;
        }

        $user = $users->getUserById($uid);
        $email = (string) ($user['email'] ?? '');

        if ($action === 'send_otp') {
            $reset = new PasswordResetModel($db);
            if ($email === '') {
                SessionModel::setFlash('error', 'Your account has no email on file. Contact the office.');
            } elseif ($reset->isRateLimited($email)) {
                SessionModel::setFlash('error', 'Too many requests. Please wait an hour and try again.');
            } else {
                $profile = $users->getProfile($uid) ?: [];
                $name = trim(($profile['first_name'] ?? '') . ' ' . ($profile['last_name'] ?? ''));
                if ($name === '') $name = (string) ($user['username'] ?? $email);
                $otpData = $reset->createOtp($uid, $email, (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
                $mail = (new AuthNotifier())->sendPasswordResetOtp($email, $name, $otpData['otp'], ucfirst((string) ($user['role_name'] ?? 'user')), $reset->getOtpTtlMinutes(), (string) ($profile['phone'] ?? ''));
                SessionModel::setFlash(empty($mail['ok']) ? 'error' : 'success',
                    empty($mail['ok']) ? ($mail['message'] ?? 'Could not send the code.') : 'A verification code was sent to ' . $email . '.');
            }
            header('Location: ' . $self . '#change-password');
            exit;
        }

        if ($action === 'change_password') {
            $otp = trim((string) ($_POST['otp'] ?? ''));
            $new = (string) ($_POST['new_password'] ?? '');
            $confirm = (string) ($_POST['confirm_password'] ?? '');
            if (!preg_match('/^\d{6}$/', $otp)) {
                SessionModel::setFlash('error', 'Enter the 6-digit code sent to your email.');
            } elseif (strlen($new) < 6) {
                SessionModel::setFlash('error', 'Password must be at least 6 characters.');
            } elseif ($new !== $confirm) {
                SessionModel::setFlash('error', 'Passwords do not match.');
            } else {
                $reset = new PasswordResetModel($db);
                $verify = $reset->verifyOtp($email, $otp);
                if (!$verify['ok'] || (int) ($verify['user_id'] ?? 0) !== $uid) {
                    SessionModel::setFlash('error', $verify['message'] ?? 'Invalid verification code.');
                } else {
                    $users->updatePassword($uid, $new);
                    SessionModel::setFlash('success', 'Password changed.');
                }
            }
            header('Location: ' . $self . '#change-password');
            exit;
        }
    }
}

if (!function_exists('psec_card')) {
    /**
     * Renders the "My name" (editable, or read-only with $displayName) and "Change my password" cards.
     * Place inside the page's own output buffer, wherever the card should appear.
     */
    function psec_card(PDO $db, int $uid, bool $allowNameEdit, ?string $displayName = null): void
    {
        $e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $users = new UserModel($db);
        $user = $users->getUserById($uid) ?: [];
        $profile = $users->getProfile($uid) ?: [];
        $email = (string) ($user['email'] ?? '');
        ?>
        <?php if ($allowNameEdit): ?>
        <form method="POST" class="card border-0 shadow-sm mb-3"><div class="card-body">
            <?php echo csrf_field(); ?><input type="hidden" name="action" value="update_name">
            <div class="fw-bold mb-2"><i class="fas fa-user me-2 text-success"></i>My name</div>
            <div class="row g-2">
                <div class="col-sm-6"><input name="first_name" class="form-control form-control-sm" placeholder="First name" maxlength="100" value="<?php echo $e($profile['first_name'] ?? ''); ?>" required></div>
                <div class="col-sm-6"><input name="last_name" class="form-control form-control-sm" placeholder="Last name" maxlength="100" value="<?php echo $e($profile['last_name'] ?? ''); ?>"></div>
            </div>
            <button class="btn btn-sm btn-success mt-2">Save name</button>
        </div></form>
        <?php elseif ($displayName): ?>
        <div class="card border-0 shadow-sm mb-3"><div class="card-body">
            <div class="fw-bold mb-1"><i class="fas fa-user me-2 text-success"></i>My name</div>
            <div><?php echo $e($displayName); ?> <span class="text-muted small">— contact the office to change this.</span></div>
        </div></div>
        <?php endif; ?>

        <div class="card border-0 shadow-sm mb-3" id="change-password"><div class="card-body">
            <div class="fw-bold mb-2"><i class="fas fa-key me-2 text-success"></i>Change my password</div>
            <div class="small text-muted mb-3">For your security, we email a 6-digit code to <strong><?php echo $e($email); ?></strong> before the password changes.</div>
            <form method="POST" class="mb-3"><?php echo csrf_field(); ?><input type="hidden" name="action" value="send_otp">
                <button class="btn btn-sm btn-outline-success"><i class="fas fa-paper-plane me-1"></i>Send me a verification code</button>
            </form>
            <form method="POST">
                <?php echo csrf_field(); ?><input type="hidden" name="action" value="change_password">
                <div class="row g-2">
                    <div class="col-sm-4"><input name="otp" class="form-control form-control-sm" placeholder="6-digit code" maxlength="6" inputmode="numeric" required></div>
                    <div class="col-sm-4"><input type="password" name="new_password" class="form-control form-control-sm" placeholder="New password" required></div>
                    <div class="col-sm-4"><input type="password" name="confirm_password" class="form-control form-control-sm" placeholder="Confirm new password" required></div>
                </div>
                <button class="btn btn-sm btn-success mt-2">Change password</button>
            </form>
        </div></div>
        <?php
    }
}
