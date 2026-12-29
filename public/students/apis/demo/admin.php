<?php
// "NovaTrend" demo storefront — Admin. Admin-only: a bird's-eye view of every account, product and order, plus
// a recent-activity feed across all sellers and customers.
require_once __DIR__ . '/../../../../app/v1/init.php';
require_once __DIR__ . '/../../../../app/v1/helpers/uploads.php';
require_once __DIR__ . '/../../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../../app/v1/helpers/course_share.php';
require_once __DIR__ . '/../../../../app/v1/helpers/demo_storefront.php';

$db = \Models\Connection::getInstance()->getConnection();
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$base = url('students/apis/demo');
$user = demo_current_user($db);

if (!$user || $user['role'] !== 'admin') {
    header('Location: ' . url('students/apis/demo/account.php'));
    exit;
}

$userCounts = $db->query("SELECT role, COUNT(*) c FROM apx_users GROUP BY role")->fetchAll(PDO::FETCH_KEY_PAIR);
$productCount = (int) $db->query('SELECT COUNT(*) FROM apx_products')->fetchColumn();
$orderCounts = $db->query("SELECT status, COUNT(*) c FROM apx_orders GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
$revenue = (float) $db->query("SELECT COALESCE(SUM(amount), 0) FROM apx_payments WHERE status = 'confirmed'")->fetchColumn();

$recentOrders = $db->query(
    "SELECT o.id, o.customer_name, o.total, o.status, o.created_at, p.name AS product_name, su.store_name, su.name AS seller_name
     FROM apx_orders o
     JOIN apx_products p ON p.id = o.product_id
     LEFT JOIN apx_users su ON su.id = p.seller_id
     ORDER BY o.id DESC LIMIT 20"
)->fetchAll(PDO::FETCH_ASSOC);

$sellers = $db->query("SELECT id, name, email, store_name, created_at FROM apx_users WHERE role = 'seller' ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
$customers = $db->query("SELECT id, name, email, created_at FROM apx_users WHERE role = 'customer' ORDER BY id DESC LIMIT 15")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><title>Admin — NovaTrend</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php echo demo_styles(); ?>
</head>
<body class="nt-body">
<?php echo demo_nav('admin', $base, demo_cart_count(), $user); ?>
<div class="nt-main">
    <div class="nt-section">
        <h2>Admin Overview</h2>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:16px;margin-bottom:30px">
            <div class="nt-exam-stat"><div class="num"><?php echo (int) ($userCounts['customer'] ?? 0); ?></div><div class="label">Customers</div></div>
            <div class="nt-exam-stat"><div class="num"><?php echo (int) ($userCounts['seller'] ?? 0); ?></div><div class="label">Sellers</div></div>
            <div class="nt-exam-stat"><div class="num"><?php echo $productCount; ?></div><div class="label">Products listed</div></div>
            <div class="nt-exam-stat"><div class="num"><?php echo array_sum($orderCounts); ?></div><div class="label">Total orders</div></div>
            <div class="nt-exam-stat"><div class="num">KSh <?php echo number_format($revenue, 0); ?></div><div class="label">Confirmed revenue</div></div>
        </div>

        <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin-bottom:30px">
            <?php foreach (['pending', 'shipped', 'delivered', 'cancelled'] as $s): ?>
                <div style="background:#f8f8f8;border-radius:10px;padding:14px;text-align:center">
                    <div style="font-weight:800;font-size:20px"><?php echo (int) ($orderCounts[$s] ?? 0); ?></div>
                    <div class="small text-muted text-capitalize"><?php echo $s; ?></div>
                </div>
            <?php endforeach; ?>
        </div>

        <h3 style="font-size:16px;margin-bottom:12px">Recent activity (last 20 orders)</h3>
        <table class="nt-cart-table" style="margin-bottom:30px">
            <thead><tr style="text-align:left;color:#9ca3af;font-size:12px"><th>Order</th><th>Product</th><th>Seller</th><th>Customer</th><th>Total</th><th>Status</th><th>When</th></tr></thead>
            <tbody>
            <?php foreach ($recentOrders as $o): ?>
                <tr>
                    <td>#<?php echo (int) $o['id']; ?></td>
                    <td><?php echo $e($o['product_name']); ?></td>
                    <td><?php echo $e($o['store_name'] ?: ($o['seller_name'] ?: '—')); ?></td>
                    <td><?php echo $e($o['customer_name']); ?></td>
                    <td>KSh <?php echo number_format((float) $o['total'], 2); ?></td>
                    <td><span class="small text-capitalize"><?php echo $e($o['status']); ?></span></td>
                    <td class="small text-muted"><?php echo $e(date('j M, H:i', strtotime($o['created_at'] . ' UTC'))); ?> UTC</td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$recentOrders): ?><tr><td colspan="7" class="text-muted text-center py-3">No orders yet.</td></tr><?php endif; ?>
            </tbody>
        </table>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:30px">
            <div>
                <h3 style="font-size:16px;margin-bottom:12px">Sellers</h3>
                <?php if (!$sellers): ?><p class="text-muted small">None yet.</p><?php endif; ?>
                <?php foreach ($sellers as $s): ?>
                    <div class="small" style="margin-bottom:6px"><strong><?php echo $e($s['store_name'] ?: $s['name']); ?></strong> — <?php echo $e($s['email']); ?></div>
                <?php endforeach; ?>
            </div>
            <div>
                <h3 style="font-size:16px;margin-bottom:12px">Customers (latest 15)</h3>
                <?php if (!$customers): ?><p class="text-muted small">None yet.</p><?php endif; ?>
                <?php foreach ($customers as $c): ?>
                    <div class="small" style="margin-bottom:6px"><strong><?php echo $e($c['name']); ?></strong> — <?php echo $e($c['email']); ?></div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
<div class="nt-footer">NovaTrend is a fictional training storefront — not a real store.</div>
</body>
</html>
