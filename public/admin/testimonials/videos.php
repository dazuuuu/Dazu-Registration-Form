<?php
require_once __DIR__ . '/../../../app/v1/config/paths.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
Middleware::requireAdmin();
require_once __DIR__ . '/../../../app/v1/bootstrap.php';
require_once __DIR__ . '/../../../app/v1/config/db_connect.php';
require_once __DIR__ . '/../../../app/v1/helpers/uploads.php';
require_once __DIR__ . '/../../../app/v1/helpers/testimonials.php';
require_once __DIR__ . '/../../../app/v1/controllers/TestimonialController.php';

$page_title = 'Video Testimonials';
$breadcrumbs = [['label' => $page_title, 'active' => true]];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $controller = new TestimonialController($pdo);
    $id = (int) ($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $video = $controller->getById($id);
    if (!csrf_verify($_POST['csrf_token'] ?? '') || !$video || !testimonial_video_embed_url($video)
        || !in_array($action, ['publish', 'hide'], true)) {
        $_SESSION['flash']['error'] = 'Unable to update this video. Refresh and try again.';
    } else {
        $result = $action === 'publish' ? $controller->approve($id) : $controller->reject($id);
        $_SESSION['flash'][$result['success'] ? 'success' : 'error'] = $result['message'];
    }
    header('Location: ' . url('admin/testimonials/videos.php'));
    exit;
}
$stories = testimonial_videos($pdo);
ob_start();
?>
<section class="card">
  <div class="card-body">
    <h2 class="h4">Hear From Our Students</h2>
    <p class="text-muted">Published videos play as muted previews on the homepage. Choose a video to watch it with sound.</p>
    <div class="d-flex flex-wrap gap-2 mb-4">
      <a class="btn btn-success" href="create_video.php">Add video</a>
      <a class="btn btn-outline-success" href="bulk_video.php">Upload files or folder</a>
      <a class="btn btn-outline-secondary" href="<?= url('/') ?>#student-videos">View homepage section</a>
    </div>
    <?php if (!$stories): ?><p>No video testimonials yet.</p><?php endif; ?>
    <div class="row g-3">
    <?php foreach ($stories as $story):
        $id = (int)$story['id'];
        $source = testimonial_video_embed_url($story);
        $published = $story['status'] === 'approved';
        $name = htmlspecialchars($story['customer_name'] ?? 'Student');
    ?>
      <article class="col-12 col-md-6 col-xl-4">
        <div class="border rounded p-3 h-100">
          <?php if (!$source): ?>
            <p>Missing video. Edit this story to add a video.</p>
          <?php elseif (testimonial_youtube_id($story['video_url']) || ($story['video_provider'] ?? '') === 'vimeo'): ?>
            <iframe class="w-100 rounded" style="aspect-ratio:16/9" loading="lazy" allowfullscreen title="<?= $name ?>" src="<?= htmlspecialchars(str_replace('autoplay=1', 'autoplay=0', $source)) ?>"></iframe>
          <?php else: ?>
            <video class="w-100 rounded bg-dark" style="aspect-ratio:16/9" src="<?= htmlspecialchars($source) ?>" controls playsinline preload="metadata"></video>
          <?php endif; ?>
          <h3 class="h6 mt-3"><?= $name ?></h3>
          <p><?= htmlspecialchars($story['service_tag'] ?? '') ?>
            <span class="badge bg-<?= $published ? 'success' : 'secondary' ?>"><?= $published ? 'Published' : ($story['status'] === 'pending' ? 'Pending' : 'Hidden') ?></span>
          </p>
          <form method="post" class="d-flex gap-2">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $id ?>">
            <a class="btn btn-sm btn-outline-primary" href="edit.php?id=<?= $id ?>">Edit</a>
            <?php if ($source): ?>
              <button class="btn btn-sm btn-outline-secondary" name="action" value="<?= $published ? 'hide' : 'publish' ?>"><?= $published ? 'Hide' : 'Publish' ?></button>
            <?php endif; ?>
          </form>
        </div>
      </article>
    <?php endforeach; ?>
    </div>
  </div>
</section>
<?php
$content = ob_get_clean();
require __DIR__ . '/../../templates/admin/layout.php';
