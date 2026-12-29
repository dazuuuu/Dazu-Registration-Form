<?php
// Tutor-only: manage the NovaTrend demo storefront's visuals and copy — a hero banner, an about-page photo, and
// per-product main image + description + gallery — instead of the placeholder emoji thumbnails.
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/helpers/uploads.php';
require_once __DIR__ . '/../../../app/v1/models/Connection.php';
require_once __DIR__ . '/../../../app/v1/models/Session.php';
require_once __DIR__ . '/../../../app/v1/helpers/demo_storefront.php';

Middleware::requireTutor();
$db = \Models\Connection::getInstance()->getConnection();
$self = url('tutor/apis/demo_images.php');
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$absDir = public_path('uploads/demo_storefront');
$webDir = url('uploads/demo_storefront');

try {
    $db->query('SELECT 1 FROM demo_storefront_settings LIMIT 1');
    $db->query('SELECT description FROM apx_products LIMIT 1');
    $db->query('SELECT 1 FROM apx_product_images LIMIT 1');
} catch (\Throwable $ex) {
    $page_title = 'Demo Storefront Images';
    ob_start();
    echo '<div class="card-tutor p-3"><div class="alert alert-warning mb-0">Not set up yet — ask the office to run System Updates (migration 160, then 161).</div></div>';
    $content = ob_get_clean();
    require __DIR__ . '/../../templates/tutor/layout.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        SessionModel::setFlash('error', 'Security check failed. Please try again.');
        header('Location: ' . $self);
        exit;
    }
    $action = $_POST['action'] ?? '';
    if ($action === 'hero' || $action === 'about') {
        $field = $action === 'hero' ? 'hero_image' : 'about_image';
        $up = upload_image($_FILES['image'] ?? [], $absDir, $webDir);
        if (!$up['ok']) {
            SessionModel::setFlash('error', $up['error']);
        } else {
            $db->prepare("UPDATE demo_storefront_settings SET {$field} = ? WHERE id = 1")->execute([$up['path']]);
            SessionModel::setFlash('success', 'Image updated.');
        }
    } elseif ($action === 'product_image') {
        $productId = (int) ($_POST['product_id'] ?? 0);
        $up = upload_image($_FILES['image'] ?? [], $absDir, $webDir);
        if (!$up['ok']) {
            SessionModel::setFlash('error', $up['error']);
        } else {
            $db->prepare('UPDATE apx_products SET image_url = ? WHERE id = ?')->execute([$up['path'], $productId]);
            SessionModel::setFlash('success', 'Main image updated.');
        }
    } elseif ($action === 'description') {
        $productId = (int) ($_POST['product_id'] ?? 0);
        $db->prepare('UPDATE apx_products SET description = ? WHERE id = ?')->execute([trim((string) ($_POST['description'] ?? '')), $productId]);
        SessionModel::setFlash('success', 'Description saved.');
    } elseif ($action === 'gallery_add') {
        $productId = (int) ($_POST['product_id'] ?? 0);
        $files = $_FILES['images'] ?? null;
        $added = 0;
        if ($files && is_array($files['name'])) {
            foreach ($files['name'] as $i => $name) {
                if ($name === '') continue;
                $one = ['name' => $files['name'][$i], 'type' => $files['type'][$i], 'tmp_name' => $files['tmp_name'][$i], 'error' => $files['error'][$i], 'size' => $files['size'][$i]];
                $up = upload_image($one, $absDir, $webDir);
                if ($up['ok']) {
                    $db->prepare('INSERT INTO apx_product_images (product_id, image_url, sort_order, created_at) VALUES (?, ?, 0, UTC_TIMESTAMP())')->execute([$productId, $up['path']]);
                    $added++;
                }
            }
        }
        SessionModel::setFlash($added ? 'success' : 'error', $added ? "Added {$added} gallery image(s)." : 'No images were uploaded.');
    } elseif ($action === 'gallery_delete') {
        $imageId = (int) ($_POST['image_id'] ?? 0);
        $db->prepare('DELETE FROM apx_product_images WHERE id = ?')->execute([$imageId]);
        SessionModel::setFlash('success', 'Gallery image removed.');
    }
    header('Location: ' . $self);
    exit;
}

$settings = demo_settings($db);
$products = $db->query('SELECT id, name, category, price, image_url, description FROM apx_products ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);
$galleryByProduct = [];
foreach ($db->query('SELECT id, product_id, image_url FROM apx_product_images ORDER BY product_id, sort_order, id')->fetchAll(PDO::FETCH_ASSOC) as $img) {
    $galleryByProduct[(int) $img['product_id']][] = $img;
}

$page_title = 'Demo Storefront Images';
ob_start();
?>
<div class="card-tutor p-3 p-md-4 mb-3">
    <h5 class="fw-bold mb-1"><i class="fas fa-image text-success me-2"></i>Demo Storefront Images</h5>
    <p class="text-muted small mb-0">Upload real photos and write descriptions for the NovaTrend demo storefront (<a href="<?php echo $e(url('students/apis/demo/index.php')); ?>" target="_blank">preview it</a>) — a hero banner, an about photo, and per-product main image, description and image gallery. Anything left blank falls back to a placeholder.</p>
</div>

<div class="row g-3 mb-3">
    <div class="col-md-6">
        <div class="card-tutor p-3 h-100">
            <h6 class="fw-bold">Hero image <span class="text-muted small fw-normal">(landing page)</span></h6>
            <?php if (!empty($settings['hero_image'])): ?>
                <img src="<?php echo $e($settings['hero_image']); ?>" class="img-fluid rounded mb-2" style="max-height:140px;object-fit:cover;width:100%">
            <?php endif; ?>
            <form method="POST" enctype="multipart/form-data" class="d-flex gap-2">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="hero">
                <input type="file" name="image" class="form-control form-control-sm" accept="image/*" required>
                <button class="btn btn-sm btn-success text-nowrap">Upload</button>
            </form>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card-tutor p-3 h-100">
            <h6 class="fw-bold">About page image</h6>
            <?php if (!empty($settings['about_image'])): ?>
                <img src="<?php echo $e($settings['about_image']); ?>" class="img-fluid rounded mb-2" style="max-height:140px;object-fit:cover;width:100%">
            <?php endif; ?>
            <form method="POST" enctype="multipart/form-data" class="d-flex gap-2">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="about">
                <input type="file" name="image" class="form-control form-control-sm" accept="image/*" required>
                <button class="btn btn-sm btn-success text-nowrap">Upload</button>
            </form>
        </div>
    </div>
</div>

<h6 class="fw-bold mb-2">Products</h6>
<?php foreach ($products as $p): $gallery = $galleryByProduct[(int) $p['id']] ?? []; ?>
<div class="card-tutor p-3 p-md-4 mb-3">
    <div class="row g-3">
        <div class="col-md-2">
            <?php if (!empty($p['image_url'])): ?>
                <img src="<?php echo $e($p['image_url']); ?>" class="img-fluid rounded mb-2" style="width:100%;height:100px;object-fit:cover">
            <?php else: ?>
                <div class="d-flex align-items-center justify-content-center bg-light rounded mb-2" style="width:100%;height:100px;font-size:28px;">🛍️</div>
            <?php endif; ?>
            <form method="POST" enctype="multipart/form-data">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="product_image">
                <input type="hidden" name="product_id" value="<?php echo (int) $p['id']; ?>">
                <input type="file" name="image" class="form-control form-control-sm mb-1" accept="image/*" required>
                <button class="btn btn-sm btn-outline-success w-100">Set main image</button>
            </form>
        </div>
        <div class="col-md-5">
            <div class="fw-bold"><?php echo $e($p['name']); ?></div>
            <div class="text-muted small mb-2"><?php echo $e($p['category']); ?> · KSh <?php echo number_format((float) $p['price'], 2); ?></div>
            <form method="POST">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="description">
                <input type="hidden" name="product_id" value="<?php echo (int) $p['id']; ?>">
                <textarea name="description" class="form-control form-control-sm mb-1" rows="3" placeholder="Product description shown on its detail page..."><?php echo $e($p['description'] ?? ''); ?></textarea>
                <button class="btn btn-sm btn-outline-success">Save description</button>
            </form>
        </div>
        <div class="col-md-5">
            <div class="fw-bold small mb-2">Image gallery</div>
            <div class="d-flex flex-wrap gap-2 mb-2">
                <?php foreach ($gallery as $img): ?>
                    <div class="position-relative">
                        <img src="<?php echo $e($img['image_url']); ?>" style="width:56px;height:56px;object-fit:cover;border-radius:8px">
                        <form method="POST" class="position-absolute top-0 end-0">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="gallery_delete">
                            <input type="hidden" name="image_id" value="<?php echo (int) $img['id']; ?>">
                            <button class="btn btn-sm btn-danger p-0" style="width:18px;height:18px;line-height:1;font-size:11px;border-radius:50%;transform:translate(30%,-30%)" title="Remove">&times;</button>
                        </form>
                    </div>
                <?php endforeach; ?>
                <?php if (!$gallery): ?><span class="text-muted small">No extra gallery images yet.</span><?php endif; ?>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="action" value="gallery_add">
                <input type="hidden" name="product_id" value="<?php echo (int) $p['id']; ?>">
                <input type="file" name="images[]" class="form-control form-control-sm mb-1" accept="image/*" multiple required>
                <button class="btn btn-sm btn-outline-success w-100">Add to gallery</button>
            </form>
        </div>
    </div>
</div>
<?php endforeach; ?>
<?php if (!$products): ?>
    <div class="card-tutor p-3 text-muted text-center">No sandbox products yet.</div>
<?php endif; ?>
<?php
$content = ob_get_clean();
require __DIR__ . '/../../templates/tutor/layout.php';
