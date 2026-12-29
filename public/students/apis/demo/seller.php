<?php
// "NovaTrend" demo storefront — Seller Dashboard. Seller-only: post new products, update stock or remove a
// listing, and manage orders placed for your own products.
require_once __DIR__ . '/../../../../app/v1/init.php';
require_once __DIR__ . '/../../../../app/v1/helpers/uploads.php';
require_once __DIR__ . '/../../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../../app/v1/helpers/course_share.php';
require_once __DIR__ . '/../../../../app/v1/helpers/demo_storefront.php';

$db = \Models\Connection::getInstance()->getConnection();
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$base = url('students/apis/demo');
$self = url('students/apis/demo/seller.php');
$user = demo_current_user($db);
$flash = null;
$error = null;

if (!$user || $user['role'] !== 'seller') {
    header('Location: ' . url('students/apis/demo/account.php'));
    exit;
}

$absDir = public_path('uploads/demo_storefront');
$webDir = url('uploads/demo_storefront');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $error = 'Security check failed. Please try again.';
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'create') {
            $name = trim((string) ($_POST['name'] ?? ''));
            $category = trim((string) ($_POST['category'] ?? '')) ?: 'General';
            $price = (float) ($_POST['price'] ?? 0);
            $stock = max(0, (int) ($_POST['stock'] ?? 0));
            $description = trim((string) ($_POST['description'] ?? ''));
            if ($name === '' || $price <= 0) {
                $error = 'Please give the product a name and a price.';
            } else {
                $imageUrl = null;
                if (!empty($_FILES['image']['name'])) {
                    $up = upload_image($_FILES['image'], $absDir, $webDir);
                    if ($up['ok']) {
                        $imageUrl = $up['path'];
                    }
                }
                $db->prepare("INSERT INTO apx_products (sku, name, category, seller_id, price, stock, description, image_url, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())")
                   ->execute(['SKU-' . strtoupper(bin2hex(random_bytes(3))), $name, $category, $user['id'], $price, $stock, $description ?: null, $imageUrl]);
                $flash = 'Product listed.';
            }
        } elseif ($action === 'update_stock') {
            $pid = (int) ($_POST['product_id'] ?? 0);
            $stock = max(0, (int) ($_POST['stock'] ?? 0));
            $st = $db->prepare('SELECT seller_id FROM apx_products WHERE id = ?');
            $st->execute([$pid]);
            if ((int) $st->fetchColumn() === (int) $user['id']) {
                $db->prepare('UPDATE apx_products SET stock = ? WHERE id = ?')->execute([$stock, $pid]);
                $flash = 'Stock updated.';
            }
        } elseif ($action === 'delete_product') {
            $pid = (int) ($_POST['product_id'] ?? 0);
            $st = $db->prepare('SELECT seller_id FROM apx_products WHERE id = ?');
            $st->execute([$pid]);
            if ((int) $st->fetchColumn() === (int) $user['id']) {
                $db->prepare('DELETE FROM apx_products WHERE id = ?')->execute([$pid]);
                $flash = 'Product removed.';
            }
        } elseif ($action === 'order_status') {
            $orderId = (int) ($_POST['order_id'] ?? 0);
            $status = $_POST['status'] ?? '';
            if (in_array($status, ['pending', 'shipped', 'delivered', 'cancelled'], true)) {
                $ok = $db->prepare('SELECT o.id FROM apx_orders o JOIN apx_products p ON p.id = o.product_id WHERE o.id = ? AND p.seller_id = ?');
                $ok->execute([$orderId, $user['id']]);
                if ($ok->fetch()) {
                    $db->prepare('UPDATE apx_orders SET status = ? WHERE id = ?')->execute([$status, $orderId]);
                    $flash = 'Order #' . $orderId . ' marked ' . $status . '.';
                }
            }
        }
    }
}

$products = $db->prepare('SELECT * FROM apx_products WHERE seller_id = ? ORDER BY id DESC');
$products->execute([$user['id']]);
$products = $products->fetchAll(PDO::FETCH_ASSOC);

$orders = $db->prepare(
    "SELECT o.*, p.name AS product_name, p.image_url
     FROM apx_orders o JOIN apx_products p ON p.id = o.product_id
     WHERE p.seller_id = ?
     ORDER BY o.id DESC"
);
$orders->execute([$user['id']]);
$orders = $orders->fetchAll(PDO::FETCH_ASSOC);
$statusColors = ['pending' => '#6b7280', 'shipped' => '#2563eb', 'delivered' => '#16a34a', 'cancelled' => '#dc2626'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><title>Seller Dashboard — NovaTrend</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php echo demo_styles(); ?>
</head>
<body class="nt-body">
<?php echo demo_nav('seller', $base, demo_cart_count(), $user); ?>
<div class="nt-main">
    <div class="nt-section">
        <h2>Seller Dashboard — <?php echo $e($user['store_name'] ?: $user['name']); ?></h2>
        <?php if ($flash): ?><div style="background:#e8f7ee;border:1px solid #bfe8cd;border-radius:10px;padding:14px;color:#14532d;margin-bottom:16px"><?php echo $e($flash); ?></div><?php endif; ?>
        <?php if ($error): ?><div style="background:#fff3cd;border:1px solid #ffe69c;border-radius:10px;padding:14px;color:#664d03;margin-bottom:16px"><?php echo $e($error); ?></div><?php endif; ?>

        <h3 style="font-size:16px;margin-bottom:12px">List a new product</h3>
        <form method="POST" enctype="multipart/form-data" style="background:#f8f8f8;border-radius:14px;padding:20px;margin-bottom:30px">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="create">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
                <div class="nt-form-group"><label>Name</label><input type="text" name="name" required></div>
                <div class="nt-form-group"><label>Category</label><input type="text" name="category" placeholder="General"></div>
                <div class="nt-form-group"><label>Price (KSh)</label><input type="number" step="0.01" min="0.01" name="price" required></div>
                <div class="nt-form-group"><label>Stock</label><input type="number" min="0" name="stock" value="0"></div>
            </div>
            <div class="nt-form-group"><label>Description</label><input type="text" name="description"></div>
            <div class="nt-form-group"><label>Image (optional)</label><input type="file" name="image" accept="image/*"></div>
            <button type="submit" class="nt-btn">List Product</button>
        </form>

        <h3 style="font-size:16px;margin-bottom:12px">My Products</h3>
        <?php if (!$products): ?>
            <p style="color:#9ca3af;margin-bottom:30px">You haven't listed anything yet.</p>
        <?php else: ?>
        <table class="nt-cart-table" style="margin-bottom:30px">
            <?php foreach ($products as $p): ?>
            <tr>
                <td><?php echo demo_image_tag($p['image_url'] ?? null, 'thumb', $p['name']); ?></td>
                <td><div style="font-weight:700"><?php echo $e($p['name']); ?></div><div class="small text-muted"><?php echo $e($p['category']); ?></div></td>
                <td>KSh <?php echo number_format((float) $p['price'], 2); ?></td>
                <td>
                    <form method="POST" style="display:flex;gap:6px;align-items:center">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="update_stock">
                        <input type="hidden" name="product_id" value="<?php echo (int) $p['id']; ?>">
                        <input type="number" name="stock" value="<?php echo (int) $p['stock']; ?>" min="0" class="nt-qty-input">
                        <button type="submit" class="nt-btn alt" style="padding:6px 12px;font-size:12px">Update</button>
                    </form>
                </td>
                <td>
                    <form method="POST" onsubmit="return confirm('Remove this product entirely?');">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="delete_product">
                        <input type="hidden" name="product_id" value="<?php echo (int) $p['id']; ?>">
                        <button type="submit" class="nt-btn alt" style="padding:6px 12px;font-size:12px;color:#dc2626;border-color:#dc2626">Remove</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>

        <h3 style="font-size:16px;margin-bottom:12px">Orders for my products</h3>
        <?php if (!$orders): ?>
            <p style="color:#9ca3af;">No orders yet.</p>
        <?php else: ?>
        <table class="nt-cart-table">
            <thead><tr style="text-align:left;color:#9ca3af;font-size:12px"><th>Order</th><th>Product</th><th>Customer</th><th>Qty</th><th>Total</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($orders as $o): ?>
                <tr>
                    <td>#<?php echo (int) $o['id']; ?></td>
                    <td style="display:flex;align-items:center;gap:10px"><?php echo demo_image_tag($o['image_url'] ?? null, 'thumb', $o['product_name']); ?><?php echo $e($o['product_name']); ?></td>
                    <td><?php echo $e($o['customer_name']); ?></td>
                    <td><?php echo (int) $o['quantity']; ?></td>
                    <td>KSh <?php echo number_format((float) $o['total'], 2); ?></td>
                    <td><span style="background:<?php echo $statusColors[$o['status']] ?? '#6b7280'; ?>;color:#fff;padding:3px 10px;border-radius:999px;font-size:11px;font-weight:600;text-transform:capitalize"><?php echo $e($o['status']); ?></span></td>
                    <td>
                        <form method="POST" style="display:flex;gap:6px">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="order_status">
                            <input type="hidden" name="order_id" value="<?php echo (int) $o['id']; ?>">
                            <select name="status" style="font-size:12px;padding:4px;border-radius:6px;border:1px solid #d1d5db">
                                <?php foreach (['pending', 'shipped', 'delivered', 'cancelled'] as $s): ?>
                                    <option value="<?php echo $s; ?>" <?php echo $s === $o['status'] ? 'selected' : ''; ?>><?php echo ucfirst($s); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="nt-btn alt" style="padding:4px 10px;font-size:11px">Update</button>
                        </form>
                    </td>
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
