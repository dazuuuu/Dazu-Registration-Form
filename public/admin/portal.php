<?php
// public/admin/portal.php
require_once __DIR__ . '/../../app/v1/config/paths.php';
require_once __DIR__ . '/../../app/v1/config/db_connect.php';
require_once __DIR__ . '/../../app/v1/helpers/functions.php';
require_once __DIR__ . '/../../app/v1/helpers/uploads.php';
require_once __DIR__ . '/../../app/v1/models/UserModel.php';

// If already logged in as admin, redirect to admin profile
if (isLoggedIn() && isAdmin()) {
    redirect(url((int) ($_SESSION['role_id'] ?? 2) === 1 ? 'superadmin/dashboard.php' : 'admin/dashboard.php'));
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Please try again.';
    } elseif (empty($email) || empty($password)) {
        $error = 'Email and password are required';
    } else {
        $userModel = new UserModel($pdo);
        $user = $userModel->getUserByEmail($email);

        if (!$user) {
            $error = 'Invalid credentials';
        } elseif (!password_verify($password, $user['password_hash'])) {
            $error = 'Invalid credentials';
        } elseif ((int) $user['role_id'] === 1) {
            $error = 'Invalid credentials';   // the superadmin signs in on their own portal
        } elseif ($user['role_id'] > 2) {
            $error = 'Access denied. Admin privileges required.';
        } elseif (!$user['is_active']) {
            $error = 'Account is deactivated.';
        } else {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['role'] = $user['role_name'];
            $_SESSION['role_id'] = $user['role_id'];
            $_SESSION['logged_in'] = true;

            if (!empty($user['must_change_password'])) {
                redirect(url('auth/change_password.php'));
            }

            redirect(url('admin/dashboard.php'));
        }
    }
}

// Logo (mirrors the navbar's logic — PNG if present, else inline mark)
$logoPath = url('assets/images/logo/logo.png');
$logoExists = isset($_SERVER['DOCUMENT_ROOT']) && is_file($_SERVER['DOCUMENT_ROOT'] . $logoPath);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Portal — Dazu Training Institute</title>

    <link rel="stylesheet" href="../assets/css/theme.css">
    <link rel="stylesheet" href="../assets/css/auth.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
<body class="wp-auth-body">

<div class="wp-auth-wrap">

    <a class="wp-auth-logo" href="<?php echo url('/'); ?>" aria-label="Dazu Training Institute — Home">
        <?php if ($logoExists): ?>
            <img src="<?php echo $logoPath; ?>" alt="Dazu Training Institute logo">
        <?php else: ?>
            <span class="wp-auth-logo-mark"><i class="fas fa-user-shield"></i></span>
        <?php endif; ?>
        <span class="wp-auth-logo-name">Dazu Training Institute</span>
    </a>

    <div class="wp-auth-card">
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?php echo htmlspecialchars($error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <form method="POST" novalidate>
            <?php echo csrf_field(); ?>
            <div class="wp-auth-field">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" placeholder="admin@example.com"
                       value="<?php echo htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" required>
            </div>

            <div class="wp-auth-field">
                <label for="password">Password</label>
                <div style="position:relative">
                    <input type="password" id="password" name="password" placeholder="Enter your password" required autocomplete="current-password" style="padding-right:44px">
                    <button type="button" id="pwToggle" aria-label="Show password" aria-pressed="false" title="Show password"
                            style="position:absolute;top:0;right:0;bottom:0;width:44px;border:0;background:none;color:#6b7280;cursor:pointer"><i class="fas fa-eye"></i></button>
                </div>
                <script>(function () { var b = document.getElementById('pwToggle'), i = document.getElementById('password');
                    b.addEventListener('click', function () { var show = i.type === 'password'; i.type = show ? 'text' : 'password';
                        b.setAttribute('aria-pressed', show); b.setAttribute('aria-label', show ? 'Hide password' : 'Show password'); b.title = b.getAttribute('aria-label');
                        b.querySelector('i').className = show ? 'fas fa-eye-slash' : 'fas fa-eye'; i.focus(); }); })();</script>
            </div>

            <div class="wp-auth-row">
                <a href="<?php echo url('auth/forgot_password.php'); ?>" class="wp-auth-forgot">Forgot password?</a>
            </div>

            <button type="submit" class="wp-auth-submit">
                <i class="fas fa-user-shield"></i> Sign in as admin
            </button>
        </form>
    </div>

    <p class="wp-auth-back">
        <a href="<?php echo url('auth/login.php'); ?>"><i class="fas fa-arrow-left me-1"></i> Back to user login</a>
    </p>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
