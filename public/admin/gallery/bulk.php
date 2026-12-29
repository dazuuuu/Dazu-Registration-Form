<?php
// public/admin/gallery/bulk.php — upload many gallery images/videos at once (pick a whole folder or several
// files together) instead of the one-at-a-time form. Title is auto-filled from each file's name (editable
// later from the gallery list); category/tags/status/featured are set once and applied to every file.
require_once __DIR__ . '/../../../app/v1/config/paths.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
Middleware::requireAdmin();
require_once __DIR__ . '/../../../app/v1/bootstrap.php';
require_once __DIR__ . '/../../../app/v1/config/db_connect.php';
require_once __DIR__ . '/../../../app/v1/controllers/GalleryController.php';
require_once __DIR__ . '/../../../app/v1/helpers/uploads.php';

$galleryController = new GalleryController($pdo);
$page_title = 'Bulk upload';
$breadcrumbs = [['label' => 'Gallery', 'url' => 'index.php'], ['label' => 'Bulk upload', 'active' => true]];
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

/** "beach_day_2.JPG" -> "Beach Day 2" — used as the default title for each file, editable afterwards. */
function gallery_title_from_filename(string $name): string
{
    $base = pathinfo($name, PATHINFO_FILENAME);
    $base = preg_replace('/[_\-]+/', ' ', $base);
    $base = preg_replace('/\s+/', ' ', trim($base));
    return $base !== '' ? mb_convert_case($base, MB_CASE_TITLE, 'UTF-8') : 'Untitled';
}

/** iPhones export .heic; browsers can't display it, so convert to a JPEG copy before upload_image() sees it. */
function gallery_heic_to_jpeg(string $tmpPath): ?string
{
    if (!class_exists('Imagick')) return null;
    try {
        $img = new Imagick($tmpPath);
        $img->setImageFormat('jpeg');
        $img->setImageCompressionQuality(85);
        $out = $tmpPath . '_heic.jpg';
        $img->writeImage($out);
        $img->destroy();
        return is_file($out) ? $out : null;
    } catch (Throwable $e) {
        return null;
    }
}

function gallery_make_thumbnail(string $source, string $destination, int $w = 300, int $h = 300): void
{
    $info = @getimagesize($source);
    if ($info === false) return;
    $src = match ($info['mime']) {
        'image/jpeg' => @imagecreatefromjpeg($source),
        'image/png' => @imagecreatefrompng($source),
        'image/webp' => @imagecreatefromwebp($source),
        default => null,
    };
    if (!$src) return;
    $thumb = imagecreatetruecolor($w, $h);
    imagecopyresampled($thumb, $src, 0, 0, 0, 0, $w, $h, $info[0], $info[1]);
    match ($info['mime']) {
        'image/jpeg' => imagejpeg($thumb, $destination, 80),
        'image/png' => imagepng($thumb, $destination, 8),
        'image/webp' => imagewebp($thumb, $destination, 80),
        default => null,
    };
    imagedestroy($src);
    imagedestroy($thumb);
}

$results = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? '')) {
        $_SESSION['flash']['error'] = 'Invalid CSRF token';
        header('Location: bulk.php');
        exit();
    }
    $files = $_FILES['media_files'] ?? null;
    $count = $files ? count($files['name']) : 0;
    $results = ['ok' => 0, 'failed' => []];

    if ($count === 0) {
        $_SESSION['flash']['error'] = 'Choose at least one file (or a whole folder) to upload.';
    } else {
        $category = trim((string) ($_POST['category'] ?? '')) ?: null;
        $tags = trim((string) ($_POST['tags'] ?? '')) ?: null;
        $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
        $featured = !empty($_POST['is_featured']) ? 1 : 0;
        $st = $pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM gallery');
        $sortOrder = (int) $st->fetchColumn();

        $imgDir = public_path('uploads/gallery');
        $vidDir = public_path('uploads/gallery');

        for ($i = 0; $i < $count; $i++) {
            if ((int) $files['error'][$i] === UPLOAD_ERR_NO_FILE) continue; // folder pickers include empty slots for subfolders
            $name = (string) $files['name'][$i];
            if ($name === '' || str_starts_with(basename($name), '.')) continue; // .DS_Store and other hidden/system files
            $one = ['name' => $name, 'type' => $files['type'][$i], 'tmp_name' => $files['tmp_name'][$i], 'error' => $files['error'][$i], 'size' => $files['size'][$i]];
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $isVideo = in_array($ext, ['mp4', 'webm', 'mov', 'ogg'], true);

            if (!$isVideo && in_array($ext, ['heic', 'heif'], true) && (int) $one['error'] === UPLOAD_ERR_OK && is_uploaded_file($one['tmp_name'])) {
                // iPhones export .heic; browsers can't display it, so save a converted JPEG copy directly
                // (skipping upload_image()'s is_uploaded_file() gate, since this copy is no longer the raw HTTP upload).
                $jpegTmp = gallery_heic_to_jpeg($one['tmp_name']);
                if ($jpegTmp) {
                    $jpegName = time() . '_' . bin2hex(random_bytes(6)) . '.jpg';
                    $dest = rtrim($imgDir, '/') . '/' . $jpegName;
                    $moved = @rename($jpegTmp, $dest);
                    $up = $moved ? ['ok' => true, 'path' => 'uploads/gallery/' . $jpegName] : ['ok' => false, 'error' => 'Could not save the converted photo.'];
                    @unlink($jpegTmp);
                } else {
                    $up = ['ok' => false, 'error' => 'Could not convert this HEIC photo.'];
                }
            } else {
                $up = $isVideo
                    ? upload_video($one, $vidDir, 'uploads/gallery')
                    : upload_image($one, $imgDir, 'uploads/gallery');
            }

            if (!$up['ok']) {
                $results['failed'][] = $name . ': ' . ($up['error'] ?? 'could not be uploaded');
                continue;
            }

            $thumbPath = null;
            if (!$isVideo) {
                $absPath = public_path($up['path']);
                $thumbName = 'thumb_' . basename($up['path']);
                $thumbAbs = $imgDir . '/' . $thumbName;
                gallery_make_thumbnail($absPath, $thumbAbs);
                if (is_file($thumbAbs)) $thumbPath = 'uploads/gallery/' . $thumbName;
            }

            $sortOrder++;
            $galleryId = (new GalleryModel($pdo))->create([
                ':title' => gallery_title_from_filename($name),
                ':description' => null,
                ':media_type' => $isVideo ? 'video' : 'image',
                ':file_path' => url($up['path']),
                ':thumbnail_path' => $thumbPath ? url($thumbPath) : null,
                ':video_url' => null,
                ':video_embed_code' => null,
                ':category' => $category,
                ':tags' => $tags,
                ':sort_order' => $sortOrder,
                ':is_featured' => $featured,
                ':status' => $status,
                ':created_by' => $_SESSION['user_id'] ?? null,
            ]);
            if ($galleryId) $results['ok']++;
            else $results['failed'][] = $name . ': could not be saved';
        }

        $_SESSION['flash'][$results['failed'] ? 'error' : 'success'] =
            $results['ok'] . ' file(s) uploaded.' . ($results['failed'] ? ' ' . count($results['failed']) . ' failed: ' . implode('; ', array_slice($results['failed'], 0, 5)) . (count($results['failed']) > 5 ? '…' : '') : '');
        header('Location: index.php');
        exit();
    }
}

$categories = $galleryController->getCategories();
$maxMb = round(MAX_IMAGE_UPLOAD_BYTES / 1048576);

ob_start();
?>
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="fas fa-folder-open me-2"></i>Bulk upload</h5>
        <a href="index.php" class="btn btn-sm btn-outline-secondary">Back</a>
    </div>
    <div class="card-body">
        <p class="text-muted small">Pick a whole folder (or select many files at once) — every image and video in it is added as its own gallery item, titled from its filename. You can rename, categorize or feature any of them individually afterwards from the gallery list.</p>
        <?php if ($results): ?><div class="alert alert-info"><?php echo $results['ok']; ?> uploaded<?php if ($results['failed']): ?>, <?php echo count($results['failed']); ?> failed<?php endif; ?>.</div><?php endif; ?>
        <form method="POST" enctype="multipart/form-data">
            <?php echo csrf_field(); ?>
            <div class="mb-3">
                <label class="form-label">Files</label>
                <div class="btn-group mb-2" role="group">
                    <button type="button" class="btn btn-outline-success" id="pickFolder"><i class="fas fa-folder me-1"></i>Choose a folder</button>
                    <button type="button" class="btn btn-outline-success" id="pickFiles"><i class="fas fa-images me-1"></i>Choose files</button>
                </div>
                <input type="file" name="media_files[]" id="folderInput" webkitdirectory directory multiple accept="image/*,.heic,.heif,video/mp4,video/webm,video/quicktime,video/ogg" style="display:none">
                <input type="file" name="media_files[]" id="filesInput" multiple accept="image/*,.heic,.heif,video/mp4,video/webm,video/quicktime,video/ogg" style="display:none">
                <div id="fileSummary" class="small text-muted mt-1">No files chosen yet.</div>
                <small class="text-muted">Images and videos only. Max <?php echo $maxMb; ?>MB per image (videos have their own limit). "Choose a folder" only works in Chrome/Edge — use "Choose files" on other browsers.</small>
            </div>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Category (applied to all)</label>
                    <input type="text" name="category" class="form-control" list="categories">
                    <datalist id="categories"><?php foreach ($categories as $cat): ?><option value="<?php echo $e($cat); ?>"><?php endforeach; ?></datalist>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Tags (applied to all)</label>
                    <input type="text" name="tags" class="form-control" placeholder="tag1, tag2, tag3">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
                <div class="col-12">
                    <div class="form-check"><input type="checkbox" name="is_featured" class="form-check-input" value="1" id="isFeatured"><label class="form-check-label" for="isFeatured">Feature all of these items</label></div>
                </div>
            </div>
            <button type="submit" class="btn btn-primary mt-3" id="uploadBtn"><i class="fas fa-upload me-1"></i>Upload all</button>
        </form>
    </div>
</div>
<script>
(function () {
    var folderInput = document.getElementById('folderInput'), filesInput = document.getElementById('filesInput'), summary = document.getElementById('fileSummary');
    document.getElementById('pickFolder').addEventListener('click', function () { folderInput.click(); });
    document.getElementById('pickFiles').addEventListener('click', function () { filesInput.click(); });
    function onPick(input) {
        var n = input.files.length;
        summary.textContent = n ? (n + ' file(s) selected') : 'No files chosen yet.';
        document.getElementById('uploadBtn').form.querySelectorAll('input[type=file]').forEach(function (f) { if (f !== input) f.value = ''; });
    }
    folderInput.addEventListener('change', function () { onPick(folderInput); });
    filesInput.addEventListener('change', function () { onPick(filesInput); });
    document.getElementById('uploadBtn').form.addEventListener('submit', function () {
        document.getElementById('uploadBtn').disabled = true;
        document.getElementById('uploadBtn').textContent = 'Uploading… this can take a while for many files, please wait.';
    });
})();
</script>
<?php
$content = ob_get_clean();
require_once __DIR__ . '/../../templates/admin/layout.php';
