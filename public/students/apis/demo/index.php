<?php
// "NovaTrend" demo storefront — landing page. Open to everyone, no login or API token required: sign up as a
// customer or seller (or use the default admin account) and test the entire flow for free.
require_once __DIR__ . '/../../../../app/v1/init.php';
require_once __DIR__ . '/../../../../app/v1/helpers/course_share.php';
require_once __DIR__ . '/../../../../app/v1/helpers/uploads.php';
require_once __DIR__ . '/../../../../app/v1/helpers/demo_storefront.php';
require_once __DIR__ . '/../../../../app/v1/models/Connection.php';

$db = \Models\Connection::getInstance()->getConnection();
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$base = url('students/apis/demo');
$user = demo_current_user($db);

$settings = ['hero_image' => null, 'about_image' => null];
$featured = [];
try {
    $settings = demo_settings($db);
    $featured = $db->query("SELECT id, name, category, price, image_url FROM apx_products WHERE stock > 0 ORDER BY id DESC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC);
} catch (\Throwable $ex) {
    // Migration 160 not applied yet — fall back to placeholders, no hard failure.
}
$categories = ['Fashion' => '👗', 'Electronics' => '🎧', 'Beauty' => '💄', 'Fitness' => '🏋️', 'Home Decor' => '🛋️', 'Accessories' => '⌚'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><title>NovaTrend — Demo Storefront</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php echo demo_styles(); ?>
</head>
<body class="nt-body">
<?php echo demo_nav('index', $base, demo_cart_count(), $user); ?>

<div class="nt-hero">
    <div class="nt-hero-copy">
        <div class="eyebrow">Trending Now</div>
        <h1>Discover Products You'll <span style="color:#ff5a3c">Love</span></h1>
        <p>A free, self-contained demo storefront — sign up as a <strong>customer</strong> to shop, as a <strong>seller</strong> to list products, or try the default <strong>admin</strong> account to see everything. No API Playground token needed.</p>
        <a class="nt-btn" href="<?php echo $base; ?>/products.php">Shop Now</a>
        <a class="nt-btn alt" href="<?php echo $base; ?>/account.php">Sign Up / Sign In</a>
    </div>
    <div class="nt-hero-img">
        <?php echo demo_image_tag($settings['hero_image'] ?? null, 'nt-hero-photo', 'NovaTrend', '🛍️'); ?>
    </div>
</div>

<div class="nt-trust">
    <div><i class="fas fa-truck"></i>Free Shipping<br>On orders over $50</div>
    <div><i class="fas fa-lock"></i>Secure Payments<br>100% secure checkout</div>
    <div><i class="fas fa-rotate-left"></i>Easy Returns<br>30-day return policy</div>
    <div><i class="fas fa-headset"></i>24/7 Support<br>Always here to help</div>
</div>

<div class="nt-main">
    <div class="nt-section">
        <h2>Shop by Categories</h2>
        <div class="sub">A taste of what NovaTrend carries — browse Products for the full list.</div>
        <div class="nt-cats">
            <?php foreach ($categories as $name => $emoji): ?>
            <div class="nt-cat">
                <div class="nt-placeholder thumb" style="background:linear-gradient(135deg,#fce7e2,#fef3f0);display:flex;align-items:center;justify-content:center;font-size:30px;"><span><?php echo $emoji; ?></span></div>
                <div class="name"><?php echo $e($name); ?></div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if ($featured): ?>
    <div class="nt-section" style="margin-top:50px">
        <h2>New Arrivals</h2>
        <div class="nt-grid">
            <?php foreach ($featured as $p): ?>
            <a class="nt-card" href="<?php echo $e($base . '/product.php?id=' . (int) $p['id']); ?>" style="text-decoration:none;color:inherit;display:block">
                <?php echo demo_image_tag($p['image_url'] ?? null, 'thumb', $p['name']); ?>
                <div class="info">
                    <div class="name"><?php echo $e($p['name']); ?></div>
                    <div class="cat"><?php echo $e($p['category']); ?></div>
                    <div class="price">KSh <?php echo number_format((float) $p['price'], 2); ?></div>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <div class="nt-section" style="margin-top:50px">
        <div class="nt-banner">
            <div>
                <h3>Flash Sale — Up To 70% Off</h3>
                <p>Browse, add to cart and checkout — the entire flow works without any setup.</p>
            </div>
            <a class="nt-btn alt" href="<?php echo $base; ?>/products.php">Browse Products</a>
        </div>
    </div>
</div>
<div class="nt-footer">NovaTrend is a fictional training storefront — not a real store. <a href="<?php echo $e(url('students/apis/exam.php')); ?>" style="color:#9ca3af">Looking for the graded API Exam instead?</a></div>
</body>
</html>
