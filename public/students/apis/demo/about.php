<?php
// "NovaTrend" demo storefront — About Us. Static, no API call, free to browse.
require_once __DIR__ . '/../../../../app/v1/init.php';
require_once __DIR__ . '/../../../../app/v1/helpers/course_share.php';
require_once __DIR__ . '/../../../../app/v1/helpers/uploads.php';
require_once __DIR__ . '/../../../../app/v1/helpers/demo_storefront.php';
require_once __DIR__ . '/../../../../app/v1/models/Connection.php';

$db = \Models\Connection::getInstance()->getConnection();
$base = url('students/apis/demo');
$user = demo_current_user($db);
$settings = ['hero_image' => null, 'about_image' => null];
try {
    $settings = demo_settings($db);
} catch (\Throwable $ex) {
    // Migration 160 not applied yet — fall back to a placeholder.
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><title>About Us — NovaTrend</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php echo demo_styles(); ?>
</head>
<body class="nt-body">
<?php echo demo_nav('about', $base, demo_cart_count(), $user); ?>
<div class="nt-main">
    <div class="nt-section">
        <h2>About NovaTrend</h2>
        <div class="nt-about-grid">
            <div>
                <p>NovaTrend is a fictional electronics retailer built purely as a teaching example. Every "product" you'll find here is sample data seeded into the API Playground sandbox — gadgets, accessories and tech essentials that exist only inside this training environment.</p>
                <p>This About page is here on purpose: to show that not every page in a real app hits an API. A good app mixes static content (like this one) with live data fetched from a backend (like the Products page) — knowing the difference is part of learning to build with APIs.</p>
            </div>
            <div class="nt-hero-img">
                <?php echo demo_image_tag($settings['about_image'] ?? null, 'nt-hero-photo', 'About NovaTrend', '🏢'); ?>
            </div>
        </div>
    </div>
</div>
<div class="nt-footer">NovaTrend is a fictional training storefront built for the API Playground — not a real store.</div>
</body>
</html>
