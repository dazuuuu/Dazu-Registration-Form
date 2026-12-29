<?php
// "NovaTrend" demo storefront — Product detail. Open to everyone, no login or API token required.
require_once __DIR__ . '/../../../../app/v1/init.php';
require_once __DIR__ . '/../../../../app/v1/helpers/uploads.php';
require_once __DIR__ . '/../../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../../app/v1/helpers/course_share.php';
require_once __DIR__ . '/../../../../app/v1/helpers/demo_storefront.php';

$db = \Models\Connection::getInstance()->getConnection();
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$base = url('students/apis/demo');
$user = demo_current_user($db);
$id = (int) ($_GET['id'] ?? 0);

$product = null;
if ($id) {
    $st = $db->prepare('SELECT * FROM apx_products WHERE id = ?');
    $st->execute([$id]);
    $product = $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

$gallery = [];
if ($product) {
    $st = $db->prepare('SELECT image_url FROM apx_product_images WHERE product_id = ? ORDER BY sort_order, id');
    $st->execute([$id]);
    $gallery = array_column($st->fetchAll(PDO::FETCH_ASSOC), 'image_url');
    if (!empty($product['image_url'])) {
        array_unshift($gallery, $product['image_url']);
    }
    $gallery = array_values(array_unique($gallery));
}
$mainImage = $gallery[0] ?? null;

$seller = null;
if ($product && !empty($product['seller_id'])) {
    $st = $db->prepare('SELECT name, store_name FROM apx_users WHERE id = ?');
    $st->execute([$product['seller_id']]);
    $seller = $st->fetch(PDO::FETCH_ASSOC) ?: null;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><title><?php echo $product ? $e($product['name']) : 'Product'; ?> — NovaTrend</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php echo demo_styles(); ?>
</head>
<body class="nt-body">
<?php echo demo_nav('products', $base, demo_cart_count(), $user); ?>
<div class="nt-main">
    <?php if (!$product): ?>
        <p style="color:#9ca3af;">Product not found.</p>
    <?php else: ?>
    <a href="<?php echo $base; ?>/products.php" style="font-size:13px;color:#6b7280;text-decoration:none;">&larr; Back to Products</a>
    <div class="nt-detail">
        <div class="nt-gallery">
            <div class="nt-gallery-main">
                <?php echo demo_image_tag($mainImage, 'nt-gallery-main-img', $product['name']); ?>
            </div>
            <?php if (count($gallery) > 1): ?>
            <div class="nt-gallery-thumbs">
                <?php foreach ($gallery as $i => $img): ?>
                    <img src="<?php echo $e($img); ?>" class="nt-gallery-thumb<?php echo $i === 0 ? ' active' : ''; ?>" onclick="document.querySelector('.nt-gallery-main-img').src=this.src;document.querySelectorAll('.nt-gallery-thumb').forEach(t=>t.classList.remove('active'));this.classList.add('active')">
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <div class="nt-detail-info">
            <div class="cat" style="text-transform:uppercase;letter-spacing:.05em;font-size:12px;color:#9ca3af;"><?php echo $e($product['category']); ?></div>
            <h1 style="font-size:28px;margin:6px 0"><?php echo $e($product['name']); ?></h1>
            <div class="price" style="font-size:26px;font-weight:800;color:#ff5a3c;margin-bottom:14px;">KSh <?php echo number_format((float) $product['price'], 2); ?></div>
            <div class="stock" style="margin-bottom:10px;color:<?php echo (int) $product['stock'] > 0 ? '#16a34a' : '#dc2626'; ?>;font-weight:600;font-size:13px;">
                <?php echo (int) $product['stock'] > 0 ? (int) $product['stock'] . ' in stock' : 'Out of stock'; ?>
            </div>
            <?php if ($seller): ?>
                <div style="font-size:12px;color:#9ca3af;margin-bottom:14px;">Sold by <strong><?php echo $e($seller['store_name'] ?: $seller['name']); ?></strong></div>
            <?php endif; ?>
            <p style="line-height:1.7;color:#374151;"><?php echo nl2br($e($product['description'] ?? 'No description yet for this product.')); ?></p>
            <?php if ((int) $product['stock'] > 0): ?>
            <form method="POST" action="<?php echo $e($base . '/cart.php'); ?>" style="display:flex;gap:10px;align-items:center;margin-top:10px">
                <input type="hidden" name="action" value="add">
                <input type="hidden" name="product_id" value="<?php echo (int) $product['id']; ?>">
                <input type="hidden" name="return" value="<?php echo $e('product&id=' . (int) $product['id']); ?>">
                <?php echo csrf_field(); ?>
                <input type="number" name="qty" value="1" min="1" max="<?php echo (int) $product['stock']; ?>" class="nt-qty-input">
                <button type="submit" class="nt-btn">Add to Cart</button>
            </form>
            <?php endif; ?>
            <a class="nt-btn alt" style="margin-top:10px" href="<?php echo $base; ?>/products.php">Back to Products</a>
        </div>
    </div>
    <?php endif; ?>
</div>
<div class="nt-footer">NovaTrend is a fictional training storefront — not a real store.</div>
</body>
</html>
