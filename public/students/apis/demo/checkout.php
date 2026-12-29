<?php
// "NovaTrend" demo storefront — Checkout. Requires signing in as a customer (account.php); places a real order +
// a simulated payment per cart line, tied to this customer's account so they can track it on orders.php.
require_once __DIR__ . '/../../../../app/v1/init.php';
require_once __DIR__ . '/../../../../app/v1/helpers/uploads.php';
require_once __DIR__ . '/../../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../../app/v1/helpers/course_share.php';
require_once __DIR__ . '/../../../../app/v1/helpers/demo_storefront.php';

$db = \Models\Connection::getInstance()->getConnection();
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$base = url('students/apis/demo');
$user = demo_current_user($db);

$lines = demo_cart_lines($db);
$total = demo_cart_total($db);

$blocker = null;
if (!$user || $user['role'] !== 'customer') {
    $blocker = 'Please sign in with a customer account to check out.';
} elseif (!$lines) {
    $blocker = 'Your cart is empty.';
}

$result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$blocker) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $blocker = 'Security check failed. Please try again.';
    } else {
        $method = in_array($_POST['payment_method'] ?? '', ['mpesa', 'card', 'bank_transfer', 'cash'], true) ? $_POST['payment_method'] : 'mpesa';
        $orders = [];
        foreach ($lines as $line) {
            $p = $line['product'];
            $db->prepare("INSERT INTO apx_orders (customer_name, customer_id, product_id, quantity, status, total, created_at) VALUES (?, ?, ?, ?, 'pending', ?, UTC_TIMESTAMP())")
               ->execute([$user['name'], $user['id'], (int) $p['id'], $line['qty'], $line['line_total']]);
            $orderId = (int) $db->lastInsertId();
            $db->prepare("INSERT INTO apx_payments (order_id, amount, method, status, reference, created_at) VALUES (?, ?, ?, 'confirmed', ?, UTC_TIMESTAMP())")
               ->execute([$orderId, $line['line_total'], $method, 'PMT-' . strtoupper(bin2hex(random_bytes(4)))]);
            $db->prepare('UPDATE apx_products SET stock = GREATEST(0, stock - ?) WHERE id = ?')->execute([$line['qty'], (int) $p['id']]);
            $orders[] = ['id' => $orderId, 'product' => $p, 'total' => $line['line_total'], 'status' => 'pending'];
        }
        demo_cart_clear();
        $result = ['orders' => $orders, 'total' => $total, 'method' => $method];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><title>Checkout — NovaTrend</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php echo demo_styles(); ?>
</head>
<body class="nt-body">
<?php echo demo_nav('products', $base, demo_cart_count(), $user); ?>
<div class="nt-main">
    <div class="nt-section">
        <h2>Checkout</h2>

        <?php if ($result): ?>
            <div style="background:#e8f7ee;border:1px solid #bfe8cd;border-radius:10px;padding:20px;color:#14532d;margin-bottom:20px">
                <strong>Order placed!</strong> Paid via <?php echo $e(str_replace('_', ' ', $result['method'])); ?>, total KSh <?php echo number_format($result['total'], 2); ?>.
            </div>
            <table class="nt-cart-table">
                <?php foreach ($result['orders'] as $row): ?>
                <tr>
                    <td><?php echo demo_image_tag($row['product']['image_url'] ?? null, 'thumb', $row['product']['name']); ?></td>
                    <td><?php echo $e($row['product']['name']); ?></td>
                    <td>Order #<?php echo (int) $row['id']; ?></td>
                    <td>KSh <?php echo number_format($row['total'], 2); ?></td>
                    <td><span style="background:#dbeafe;color:#1e40af;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:600;text-transform:capitalize"><?php echo $e($row['status']); ?></span></td>
                </tr>
                <?php endforeach; ?>
            </table>
            <a href="<?php echo $base; ?>/products.php" class="nt-btn" style="margin-top:20px">Continue Shopping</a>
            <a href="<?php echo $base; ?>/orders.php" class="nt-btn alt" style="margin-top:20px">Track My Orders</a>

        <?php elseif ($blocker): ?>
            <div style="background:#fff3cd;border:1px solid #ffe69c;border-radius:10px;padding:16px;color:#664d03;margin-bottom:20px"><?php echo $e($blocker); ?></div>
            <?php if (!$user): ?>
                <a href="<?php echo $base; ?>/account.php" class="nt-btn">Sign In / Sign Up</a>
            <?php else: ?>
                <a href="<?php echo $base; ?>/cart.php" class="nt-btn alt">Back to Cart</a>
            <?php endif; ?>

        <?php else: ?>
        <div style="display:grid;grid-template-columns:1.4fr 1fr;gap:40px;align-items:start">
            <form method="POST" action="<?php echo $e($base . '/checkout.php'); ?>">
                <?php echo csrf_field(); ?>
                <h3 style="font-size:16px;margin-bottom:14px">Checking out as <?php echo $e($user['name']); ?> (<?php echo $e($user['email']); ?>)</h3>
                <h3 style="font-size:16px;margin:20px 0 14px">Payment method <span style="font-weight:400;color:#9ca3af;font-size:12px">(simulated — no real money moves)</span></h3>
                <div class="nt-pay-methods">
                    <label><input type="radio" name="payment_method" value="mpesa" checked>M-Pesa</label>
                    <label><input type="radio" name="payment_method" value="card">Card</label>
                    <label><input type="radio" name="payment_method" value="bank_transfer">Bank Transfer</label>
                    <label><input type="radio" name="payment_method" value="cash">Cash</label>
                </div>
                <button type="submit" class="nt-btn">Place Order &amp; Pay</button>
            </form>

            <div class="nt-summary">
                <?php foreach ($lines as $line): ?>
                <div class="row"><span><?php echo $e($line['product']['name']); ?> &times; <?php echo (int) $line['qty']; ?></span><span>KSh <?php echo number_format($line['line_total'], 2); ?></span></div>
                <?php endforeach; ?>
                <div class="row total"><span>Total</span><span>KSh <?php echo number_format($total, 2); ?></span></div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>
<div class="nt-footer">NovaTrend is a fictional training storefront — not a real store.</div>
</body>
</html>
