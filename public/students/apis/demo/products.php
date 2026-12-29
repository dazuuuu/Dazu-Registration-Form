<?php
// "NovaTrend" demo storefront — Products. Open to everyone, no login or API token required to browse; signing in
// as a customer lets you add to cart and check out.
require_once __DIR__ . '/../../../../app/v1/init.php';
require_once __DIR__ . '/../../../../app/v1/helpers/uploads.php';
require_once __DIR__ . '/../../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../../app/v1/helpers/course_share.php';
require_once __DIR__ . '/../../../../app/v1/helpers/demo_storefront.php';

$db = \Models\Connection::getInstance()->getConnection();
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$base = url('students/apis/demo');
$user = demo_current_user($db);

$cat = trim((string) ($_GET['category'] ?? ''));
$sql = 'SELECT id, name, category, price, stock, image_url FROM apx_products';
$args = [];
if ($cat !== '') {
    $sql .= ' WHERE category = ?';
    $args[] = $cat;
}
$sql .= ' ORDER BY id DESC';
$st = $db->prepare($sql);
$st->execute($args);
$products = $st->fetchAll(PDO::FETCH_ASSOC);
$categories = $db->query('SELECT DISTINCT category FROM apx_products ORDER BY category')->fetchAll(PDO::FETCH_COLUMN);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><title>Products — NovaTrend</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php echo demo_styles(); ?>
</head>
<body class="nt-body">
<?php echo demo_nav('products', $base, demo_cart_count(), $user); ?>
<div class="nt-main">
    <div class="nt-section">
        <h2>Products</h2>
        <div class="d-flex flex-wrap gap-2 mb-3">
            <a href="<?php echo $e($base . '/products.php'); ?>" style="padding:6px 14px;border-radius:999px;font-size:12px;font-weight:600;text-decoration:none;<?php echo $cat === '' ? 'background:#111827;color:#fff' : 'background:#f3f4f6;color:#111827'; ?>">All</a>
            <?php foreach ($categories as $c): ?>
                <a href="<?php echo $e($base . '/products.php?category=' . urlencode($c)); ?>" style="padding:6px 14px;border-radius:999px;font-size:12px;font-weight:600;text-decoration:none;<?php echo $cat === $c ? 'background:#111827;color:#fff' : 'background:#f3f4f6;color:#111827'; ?>"><?php echo $e($c); ?></a>
            <?php endforeach; ?>
        </div>
        <?php if (!$products): ?>
            <p style="color:#9ca3af;">No products listed yet. <?php if ($user && $user['role'] === 'seller'): ?><a href="<?php echo $e($base . '/seller.php'); ?>">Add your first one</a>.<?php else: ?>Sign up as a seller to list some.<?php endif; ?></p>
        <?php else: ?>
        <div class="nt-grid">
            <?php foreach ($products as $p): ?>
            <div class="nt-card">
                <a class="nt-card-link" href="<?php echo $e($base . '/product.php?id=' . (int) $p['id']); ?>" style="text-decoration:none;color:inherit;display:block">
                    <?php echo demo_image_tag($p['image_url'] ?? null, 'thumb', $p['name']); ?>
                    <div class="info">
                        <div class="name"><?php echo $e($p['name']); ?></div>
                        <div class="cat"><?php echo $e($p['category']); ?></div>
                        <div class="price">KSh <?php echo number_format((float) $p['price'], 2); ?></div>
                        <div class="stock"><?php echo (int) $p['stock'] > 0 ? (int) $p['stock'] . ' in stock' : 'Out of stock'; ?></div>
                    </div>
                </a>
                <?php if ((int) $p['stock'] > 0): ?>
                <form method="POST" action="<?php echo $e($base . '/cart.php'); ?>" class="nt-add-form">
                    <input type="hidden" name="action" value="add">
                    <input type="hidden" name="product_id" value="<?php echo (int) $p['id']; ?>">
                    <input type="hidden" name="qty" value="1">
                    <input type="hidden" name="return" value="products">
                    <?php echo csrf_field(); ?>
                    <button type="submit">Add to Cart</button>
                </form>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
<div class="nt-footer">NovaTrend is a fictional training storefront — not a real store.</div>
</body>
</html>
