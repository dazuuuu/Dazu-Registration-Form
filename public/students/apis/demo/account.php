<?php
// "NovaTrend" demo storefront — Account. Sign up / sign in / log out. Separate from the main site's login and
// from API Playground tokens entirely — anyone can create a customer or seller account here for free.
require_once __DIR__ . '/../../../../app/v1/init.php';
require_once __DIR__ . '/../../../../app/v1/helpers/uploads.php';
require_once __DIR__ . '/../../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../../app/v1/helpers/course_share.php';
require_once __DIR__ . '/../../../../app/v1/helpers/demo_storefront.php';

$db = \Models\Connection::getInstance()->getConnection();
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$base = url('students/apis/demo');
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $error = 'Security check failed. Please try again.';
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'logout') {
            demo_logout();
            header('Location: ' . $base . '/index.php');
            exit;
        } elseif ($action === 'login') {
            $user = demo_login($db, (string) ($_POST['email'] ?? ''), (string) ($_POST['password'] ?? ''));
            if ($user) {
                header('Location: ' . $base . '/index.php');
                exit;
            }
            $error = 'Wrong email or password.';
        } elseif ($action === 'signup') {
            $res = demo_signup(
                $db,
                (string) ($_POST['name'] ?? ''),
                (string) ($_POST['email'] ?? ''),
                (string) ($_POST['password'] ?? ''),
                (string) ($_POST['role'] ?? 'customer'),
                (string) ($_POST['store_name'] ?? '')
            );
            if ($res['ok']) {
                header('Location: ' . $base . '/index.php');
                exit;
            }
            $error = $res['error'];
        }
    }
}

$user = demo_current_user($db);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><title>Account — NovaTrend</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php echo demo_styles(); ?>
</head>
<body class="nt-body">
<?php echo demo_nav('account', $base, demo_cart_count(), $user); ?>
<div class="nt-main">
    <div class="nt-section">
        <h2>Account</h2>
        <?php if ($error): ?><div style="background:#fff3cd;border:1px solid #ffe69c;border-radius:10px;padding:16px;color:#664d03;margin-bottom:20px"><?php echo $e($error); ?></div><?php endif; ?>

        <?php if ($user): ?>
            <div style="background:#e8f7ee;border:1px solid #bfe8cd;border-radius:10px;padding:20px;color:#14532d;margin-bottom:20px">
                Signed in as <strong><?php echo $e($user['name']); ?></strong> (<?php echo $e($user['role']); ?>).
                <?php if ($user['role'] === 'seller'): ?><a href="<?php echo $e($base . '/seller.php'); ?>">Go to Seller Dashboard &rarr;</a>
                <?php elseif ($user['role'] === 'admin'): ?><a href="<?php echo $e($base . '/admin.php'); ?>">Go to Admin &rarr;</a>
                <?php else: ?><a href="<?php echo $e($base . '/orders.php'); ?>">Track your orders &rarr;</a><?php endif; ?>
            </div>
            <form method="POST">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="logout">
                <button type="submit" class="nt-btn alt">Log Out</button>
            </form>
        <?php else: ?>
        <div style="background:#eef2ff;border:1px solid #c7d2fe;border-radius:10px;padding:16px;color:#3730a3;margin-bottom:24px;font-size:13px">
            Default admin login (for testing): <strong>admin@novatrend.test</strong> / <strong>Passw0rd!</strong>
        </div>
        <div class="nt-auth-grid">
            <div class="nt-auth-card">
                <h3>Sign In</h3>
                <form method="POST">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="login">
                    <div class="nt-form-group"><label>Email</label><input type="email" name="email" required></div>
                    <div class="nt-form-group"><label>Password</label><input type="password" name="password" required></div>
                    <button type="submit" class="nt-btn" style="width:100%">Sign In</button>
                </form>
            </div>
            <div class="nt-auth-card">
                <h3>Create an Account</h3>
                <form method="POST">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="signup">
                    <div class="nt-role-toggle">
                        <label><input type="radio" name="role" value="customer" checked onclick="document.getElementById('ntStoreNameField').style.display='none'"> Customer</label>
                        <label><input type="radio" name="role" value="seller" onclick="document.getElementById('ntStoreNameField').style.display='block'"> Seller</label>
                    </div>
                    <div class="nt-form-group"><label>Full name</label><input type="text" name="name" required></div>
                    <div class="nt-form-group"><label>Email</label><input type="email" name="email" required></div>
                    <div class="nt-form-group"><label>Password</label><input type="password" name="password" required minlength="4"></div>
                    <div class="nt-form-group" id="ntStoreNameField" style="display:none"><label>Store name</label><input type="text" name="store_name" placeholder="e.g. Jane's Gadgets"></div>
                    <button type="submit" class="nt-btn" style="width:100%">Create Account</button>
                </form>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>
<div class="nt-footer">NovaTrend is a fictional training storefront — not a real store.</div>
</body>
</html>
