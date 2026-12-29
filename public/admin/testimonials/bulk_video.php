<?php
// public/admin/testimonials/bulk_video.php — upload many student-story videos at once instead of the
// one-at-a-time form. Each file becomes its own testimonial, named from its filename (admin edits the real
// name, role, and description afterwards from the testimonials list).
require_once __DIR__ . '/../../../app/v1/config/paths.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
Middleware::requireAdmin();
require_once __DIR__ . '/../../../app/v1/bootstrap.php';
require_once __DIR__ . '/../../../app/v1/config/db_connect.php';
require_once __DIR__ . '/../../../app/v1/helpers/uploads.php';

$page_title = 'Bulk upload student stories';
$breadcrumbs = [['label' => 'Video Testimonials', 'url' => 'videos.php'], ['label' => 'Bulk upload', 'active' => true]];
$e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

function testimonial_name_from_filename(string $name): string
{
    $base = pathinfo($name, PATHINFO_FILENAME);
    $base = preg_replace('/[_\-]+/', ' ', $base);
    $base = preg_replace('/\s+/', ' ', trim($base));
    return $base !== '' ? mb_convert_case($base, MB_CASE_TITLE, 'UTF-8') : 'Student';
}

$results = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? '')) {
        $_SESSION['flash']['error'] = 'Invalid CSRF token';
        header('Location: bulk_video.php');
        exit();
    }
    $files = $_FILES['video_files'] ?? null;
    $count = $files ? count($files['name']) : 0;
    $results = ['ok' => 0, 'failed' => []];

    if ($count === 0) {
        $_SESSION['flash']['error'] = 'Choose at least one video (or a whole folder) to upload.';
    } else {
        $serviceTag = trim((string) ($_POST['service_tag'] ?? '')) ?: null;
        $status = !empty($_POST['publish']) ? 'approved' : 'pending';
        $sortOrder = (int) ($_POST['sort_order'] ?? 0);
        $vidDir = public_path('uploads/testimonials/videos');

        for ($i = 0; $i < $count; $i++) {
            if ((int) $files['error'][$i] === UPLOAD_ERR_NO_FILE) continue; // folder pickers include empty slots for subfolders
            $name = (string) $files['name'][$i];
            if ($name === '' || str_starts_with(basename($name), '.')) continue; // .DS_Store and other hidden/system files
            $one = ['name' => $name, 'type' => $files['type'][$i], 'tmp_name' => $files['tmp_name'][$i], 'error' => $files['error'][$i], 'size' => $files['size'][$i]];

            $up = upload_video($one, $vidDir, 'uploads/testimonials/videos');
            if (!$up['ok']) {
                $results['failed'][] = $name . ': ' . ($up['error'] ?? 'could not be uploaded');
                continue;
            }

            $studentName = testimonial_name_from_filename($name);
            $stmt = $pdo->prepare(
                'INSERT INTO testimonials (customer_name, customer_initial, rating, testimonial_text, testimonial_type, video_url, video_provider, thumbnail_url, service_tag, role, status, is_featured, sort_order, approved_at)
                 VALUES (?, ?, 5, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, NOW())'
            );
            $ok = $stmt->execute([
                $studentName,
                strtoupper(substr($studentName, 0, 1)),
                '',
                'video',
                url($up['path']),
                'upload',
                null,
                $serviceTag,
                null,
                $status,
                $sortOrder,
            ]);
            if ($ok) $results['ok']++;
            else $results['failed'][] = $name . ': could not be saved';
        }

        $_SESSION['flash'][$results['failed'] ? 'error' : 'success'] =
            $results['ok'] . ' story(ies) uploaded.' . ($results['failed'] ? ' ' . count($results['failed']) . ' failed: ' . implode('; ', array_slice($results['failed'], 0, 5)) . (count($results['failed']) > 5 ? '…' : '') : '') . ' Edit each one to set the real student name.';
        header('Location: videos.php');
        exit();
    }
}

$maxMb = round(MAX_VIDEO_UPLOAD_BYTES / 1048576);

ob_start();
?>
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0"><i class="fas fa-folder-open me-2"></i>Bulk upload student stories</h5>
        <a href="videos.php" class="btn btn-sm btn-outline-secondary">Back</a>
    </div>
    <div class="card-body">
        <p class="text-muted small">Pick a whole folder (or select many videos at once) — every video is added as its own student story, named from its filename. Open each one from the testimonials list afterwards to set the real student name, role and description.</p>
        <?php if ($results): ?><div class="alert alert-info"><?php echo $results['ok']; ?> uploaded<?php if ($results['failed']): ?>, <?php echo count($results['failed']); ?> failed<?php endif; ?>.</div><?php endif; ?>
        <form method="POST" enctype="multipart/form-data">
            <?php echo csrf_field(); ?>
            <div class="mb-3">
                <label class="form-label">Videos</label>
                <div class="btn-group mb-2" role="group">
                    <button type="button" class="btn btn-outline-success" id="pickFolder"><i class="fas fa-folder me-1"></i>Choose a folder</button>
                    <button type="button" class="btn btn-outline-success" id="pickFiles"><i class="fas fa-video me-1"></i>Choose files</button>
                </div>
                <input type="file" name="video_files[]" id="folderInput" webkitdirectory directory multiple accept="video/mp4,video/webm,video/quicktime" style="display:none">
                <input type="file" name="video_files[]" id="filesInput" multiple accept="video/mp4,video/webm,video/quicktime" style="display:none">
                <div id="fileSummary" class="small text-muted mt-1">No files chosen yet.</div>
                <small class="text-muted">MP4, WebM or MOV, up to <?php echo $maxMb; ?>MB per video. "Choose a folder" only works in Chrome/Edge — use "Choose files" on other browsers.</small>
            </div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Course (applied to all)</label>
                    <input type="text" name="service_tag" class="form-control" placeholder="e.g. Web Development">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Sort order</label>
                    <input class="form-control" type="number" name="sort_order" value="0">
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <div class="form-check"><input type="checkbox" name="publish" class="form-check-input" value="1" id="publish"><label class="form-check-label" for="publish">Publish on the homepage now</label></div>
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
        document.getElementById('uploadBtn').textContent = 'Uploading… this can take a while for many videos, please wait.';
    });
})();
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../../templates/admin/layout.php';
