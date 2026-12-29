<?php
// "NovaTrend" demo storefront — Cart. Session-based, no API calls (reading/editing the cart is local only;
// Checkout is what actually places real orders through the sandbox API).
require_once __DIR__ . '/../../../../app/v1/init.php';
require_once __DIR__ . '/../../../../app/v1/helpers/uploads.php';
require_once __DIR__ . '/../../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../../app/v1/helpers/course_share.php';
require_once __DIR__ . '/../../../../app/v1/helpers/demo_storefront.php';

$db = \Models\Connection::getInstance()->getConnection();
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$base = url('students/apis/demo');
$user = demo_current_user($db);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        header('Location: ' . $base . '/cart.php');
        exit;
    }
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $pid = (int) ($_POST['product_id'] ?? 0);
        $qty = max(1, (int) ($_POST['qty'] ?? 1));
        if ($pid) {
            demo_cart_add($pid, $qty);
        }
        $return = (string) ($_POST['return'] ?? 'products');
        [$page, $query] = array_pad(explode('&', $return, 2), 2, null);
        $page = preg_match('/^[a-z]+$/', $page) ? $page : 'products';
        header('Location: ' . $base . '/' . $page . '.php' . ($query ? '?' . $query : ''));
        exit;
    } elseif ($action === 'update') {
        foreach ((array) ($_POST['qty'] ?? []) as $pid => $qty) {
            demo_cart_set((int) $pid, max(0, (int) $qty));
        }
    } elseif ($action === 'remove') {
        demo_cart_remove((int) ($_POST['product_id'] ?? 0));
    } elseif ($action === 'clear') {
        demo_cart_clear();
    }
    header('Location: ' . $base . '/cart.php');
    exit;
}

$lines = demo_cart_lines($db);
$total = demo_cart_total($db);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><title>Your Cart — NovaTrend</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php echo demo_styles(); ?>
</head>
<body class="nt-body">
<?php echo demo_nav('products', $base, demo_cart_count(), $user); ?>
<div class="nt-main">
    <div class="nt-section">
        <h2>Your Cart</h2>
        <?php if (!$lines): ?>
            <p style="color:#9ca3af;">Your cart is empty. <a href="<?php echo $base; ?>/products.php">Browse products</a>.</p>
        <?php else: ?>
        <form method="POST" action="<?php echo $e($base . '/cart.php'); ?>">
            <input type="hidden" name="action" value="update">
            <?php echo csrf_field(); ?>
            <table class="nt-cart-table">
                <?php foreach ($lines as $line): $p = $line['product']; ?>
                <tr>
                    <td><?php echo demo_image_tag($p['image_url'] ?? null, 'thumb', $p['name']); ?></td>
                    <td>
                        <div style="font-weight:700"><?php echo $e($p['name']); ?></div>
                        <div style="font-size:12px;color:#9ca3af"><?php echo $e($p['category']); ?></div>
                    </td>
                    <td>KSh <?php echo number_format((float) $p['price'], 2); ?></td>
                    <td><input type="number" name="qty[<?php echo (int) $p['id']; ?>]" value="<?php echo (int) $line['qty']; ?>" min="0" max="<?php echo (int) $p['stock']; ?>" class="nt-qty-input"></td>
                    <td style="font-weight:700">KSh <?php echo number_format($line['line_total'], 2); ?></td>
                </tr>
                <?php endforeach; ?>
            </table>
            <div class="d-flex gap-2 mt-3" style="margin-top:16px;display:flex;gap:10px">
                <button type="submit" class="nt-btn alt">Update Cart</button>
            </div>
        </form>
        <form method="POST" action="<?php echo $e($base . '/cart.php'); ?>" style="display:inline">
            <input type="hidden" name="action" value="clear">
            <?php echo csrf_field(); ?>
            <button type="submit" class="nt-btn alt" style="margin-top:10px">Clear Cart</button>
        </form>

        <div class="nt-summary" style="margin-top:30px">
            <div class="row"><span>Subtotal</span><span>KSh <?php echo number_format($total, 2); ?></span></div>
            <div class="row total"><span>Total</span><span>KSh <?php echo number_format($total, 2); ?></span></div>
            <?php if ($user && $user['role'] === 'customer'): ?>
                <a href="<?php echo $base; ?>/checkout.php" class="nt-btn" style="width:100%;text-align:center;margin-top:14px;display:block;box-sizing:border-box">Proceed to Checkout</a>
            <?php elseif ($user): ?>
                <div class="small text-muted" style="margin-top:14px;text-align:center">Only customer accounts can check out. You're signed in as a <?php echo $e($user['role']); ?>.</div>
            <?php else: ?>
                <a href="<?php echo $e($base . '/account.php'); ?>" class="nt-btn" style="width:100%;text-align:center;margin-top:14px;display:block;box-sizing:border-box">Sign In to Checkout</a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
<div class="nt-footer">NovaTrend is a fictional training storefront built for the API Playground — not a real store.</div>
</body>
</html>
