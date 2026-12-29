<?php
// "NovaTrend" demo storefront — Track Orders. Customer-only: every order they've placed, with its current status
// and payment, newest first.
require_once __DIR__ . '/../../../../app/v1/init.php';
require_once __DIR__ . '/../../../../app/v1/helpers/uploads.php';
require_once __DIR__ . '/../../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../../app/v1/helpers/course_share.php';
require_once __DIR__ . '/../../../../app/v1/helpers/demo_storefront.php';

$db = \Models\Connection::getInstance()->getConnection();
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$base = url('students/apis/demo');
$user = demo_current_user($db);

$orders = [];
if ($user && $user['role'] === 'customer') {
    $st = $db->prepare(
        "SELECT o.*, p.name AS product_name, p.image_url,
                (SELECT status FROM apx_payments pay WHERE pay.order_id = o.id ORDER BY pay.id DESC LIMIT 1) AS payment_status,
                (SELECT method FROM apx_payments pay WHERE pay.order_id = o.id ORDER BY pay.id DESC LIMIT 1) AS payment_method
         FROM apx_orders o
         JOIN apx_products p ON p.id = o.product_id
         WHERE o.customer_id = ?
         ORDER BY o.id DESC"
    );
    $st->execute([$user['id']]);
    $orders = $st->fetchAll(PDO::FETCH_ASSOC);
}
$statusColors = ['pending' => '#6b7280', 'shipped' => '#2563eb', 'delivered' => '#16a34a', 'cancelled' => '#dc2626'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><title>Track Orders — NovaTrend</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php echo demo_styles(); ?>
</head>
<body class="nt-body">
<?php echo demo_nav('orders', $base, demo_cart_count(), $user); ?>
<div class="nt-main">
    <div class="nt-section">
        <h2>Track Orders</h2>
        <?php if (!$user || $user['role'] !== 'customer'): ?>
            <div style="background:#fff3cd;border:1px solid #ffe69c;border-radius:10px;padding:16px;color:#664d03;">Sign in with a customer account to see your orders. <a href="<?php echo $e($base . '/account.php'); ?>">Sign in / Sign up</a>.</div>
        <?php elseif (!$orders): ?>
            <p style="color:#9ca3af;">No orders yet. <a href="<?php echo $e($base . '/products.php'); ?>">Start shopping</a>.</p>
        <?php else: ?>
        <table class="nt-cart-table">
            <thead><tr style="text-align:left;color:#9ca3af;font-size:12px"><th>Order</th><th>Product</th><th>Qty</th><th>Total</th><th>Payment</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($orders as $o): ?>
                <tr>
                    <td>#<?php echo (int) $o['id']; ?></td>
                    <td style="display:flex;align-items:center;gap:10px"><?php echo demo_image_tag($o['image_url'] ?? null, 'thumb', $o['product_name']); ?><?php echo $e($o['product_name']); ?></td>
                    <td><?php echo (int) $o['quantity']; ?></td>
                    <td>KSh <?php echo number_format((float) $o['total'], 2); ?></td>
                    <td>
                        <?php if ($o['payment_status']): ?>
                            <span style="font-size:12px;text-transform:capitalize"><?php echo $e($o['payment_status']); ?> (<?php echo $e(str_replace('_', ' ', (string) $o['payment_method'])); ?>)</span>
                        <?php else: ?>
                            <span class="text-muted small">No payment</span>
                        <?php endif; ?>
                    </td>
                    <td><span style="background:<?php echo $statusColors[$o['status']] ?? '#6b7280'; ?>;color:#fff;padding:4px 12px;border-radius:999px;font-size:12px;font-weight:600;text-transform:capitalize"><?php echo $e($o['status']); ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>
<div class="nt-footer">NovaTrend is a fictional training storefront — not a real store.</div>
</body>
</html>
