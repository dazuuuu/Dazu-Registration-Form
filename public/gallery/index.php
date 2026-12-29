<?php
require_once __DIR__ . '/../../app/v1/bootstrap.php';
require_once __DIR__ . '/../../app/v1/config/db_connect.php';
require_once __DIR__ . '/../../app/v1/controllers/GalleryController.php';

$galleryController = new GalleryController($pdo);
$page_title        = 'Campus Gallery';
$page_description  = 'Photos and videos from classes, student projects and campus activities.';


$category = is_string($_GET['category'] ?? null) ? trim($_GET['category']) : '';
$curated = ($_GET['sort'] ?? '') === 'curated';
$videos = ($_GET['type'] ?? '') === 'video';
$items = $categories = [];
$loadError = false;
try {
    $items = $galleryController->getFiltered([
        'status' => 'active', 'category' => $category, 'curated' => $curated,
        'media_type' => $videos ? 'video' : 'image',
    ]);
    if (!$videos) {
        $items = array_values(array_filter($items, fn($item) => !empty($item['file_path'])));
    }
    $categories = $galleryController->getCategories();
    $hasVideos = $videos || $galleryController->getFiltered(['status' => 'active', 'media_type' => 'video', 'limit' => 1]);
} catch (Throwable $e) {
    error_log('[public gallery] ' . $e->getMessage());
    $loadError = true;
}
if (!$videos && $items) $og_image = $items[0]['file_path'];

function gallery_video_html(array $item, string $context): string {
    $height = $context === 'modal' ? 'height="500"' : '';

    if (!empty($item['video_embed_code'])) {
        return $item['video_embed_code'];
    }

    if (!empty($item['video_url'])) {
        $url = $item['video_url'];

        if (strpos($url, 'youtube.com') !== false || strpos($url, 'youtu.be') !== false) {
            if (strpos($url, 'youtu.be') !== false) {
                $vid = trim(parse_url($url, PHP_URL_PATH) ?? '', '/');
            } else {
                parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $q);
                $vid = $q['v'] ?? '';
            }
            $vid = preg_replace('/[^A-Za-z0-9_\-]/', '', $vid);
            return '<iframe src="https://www.youtube.com/embed/' . $vid . '" width="100%" ' . $height . ' frameborder="0" allowfullscreen></iframe>';
        }

        if (strpos($url, 'vimeo.com') !== false) {
            $vid = preg_replace('/[^0-9]/', '', basename(parse_url($url, PHP_URL_PATH) ?? ''));
            return '<iframe src="https://player.vimeo.com/video/' . $vid . '" width="100%" ' . $height . ' frameborder="0" allowfullscreen></iframe>';
        }

        return '<video controls class="w-100"><source src="' . htmlspecialchars($url) . '" type="video/mp4"></video>';
    }

    if (!empty($item['file_path'])) {
        return '<video controls class="w-100"><source src="' . htmlspecialchars($item['file_path']) . '" type="video/mp4">Your browser does not support the video tag.</video>';
    }

    return '';
}

ob_start();
?>
<section class="journal" aria-labelledby="journal-title">
  <header>
    <h1 id="journal-title">Campus Gallery</h1>
    <?php if (!$loadError): ?>
      <p><?= count($items) ?> <?= $videos ? 'videos' : (count($items) === 1 ? 'page' : 'pages') ?></p>
    <?php endif; ?>
    <form method="get" class="journal-options">
      <?php if (!empty($hasVideos)): ?>
        <select name="type" aria-label="Media type">
          <option value="image">Photos</option>
          <option value="video" <?= $videos ? 'selected' : '' ?>>Videos</option>
        </select>
      <?php endif; ?>
      <?php if ($categories): ?>
        <select name="category" aria-label="Category">
          <option value="">All categories</option>
          <?php foreach ($categories as $cat): ?>
            <option <?= $category === $cat ? 'selected' : '' ?>><?= htmlspecialchars($cat) ?></option>
          <?php endforeach; ?>
        </select>
      <?php endif; ?>
      <select name="sort" aria-label="Order">
        <option value="latest">Newest first</option>
        <option value="curated" <?= $curated ? 'selected' : '' ?>>Curated</option>
      </select>
      <noscript><button>Apply</button></noscript>
    </form>
  </header>
  <?php if ($loadError): ?>
    <p>We couldn’t load the gallery. Please try again later.</p>
  <?php elseif (!$items): ?>
    <p>No items in this selection. <a href="<?= htmlspecialchars(url('gallery/index.php')) ?>">Reset filters</a></p>
  <?php elseif ($videos): ?>
    <div class="journal-videos">
      <?php foreach ($items as $item): ?>
        <figure><?= gallery_video_html($item, 'card') ?><figcaption><?= htmlspecialchars($item['title'] ?? '') ?></figcaption></figure>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="album" hidden>
      <div class="book">
        <div class="leaves" aria-hidden="true"></div>
        <div class="spread"></div>
      </div>
      <div class="book-tools">
        <button type="button" data-step="-1" aria-label="Previous page">←</button>
        <output aria-live="polite"></output>
        <button type="button" data-step="1" aria-label="Next page">→</button>
        <button type="button" class="enlarge" aria-label="View full photo">
          <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9V3h6m6 0h6v6m0 6v6h-6m-6 0H3v-6"/></svg>
        </button>
        <button type="button" class="browse" aria-label="Browse thumbnails" aria-expanded="false" aria-controls="photo-grid">
          <svg width="18" height="18" viewBox="0 0 20 20" fill="currentColor"><path d="M1 1h7v7H1zm11 0h7v7h-7zM1 12h7v7H1zm11 0h7v7h-7z"/></svg>
        </button>
      </div>
    </div>
    <div id="photo-grid">
      <?php foreach ($items as $i => $item): ?>
        <a href="<?= htmlspecialchars($item['file_path']) ?>">
          <img src="<?= htmlspecialchars($item['thumbnail_path'] ?: $item['file_path']) ?>" loading="lazy"
               alt="<?= htmlspecialchars($item['title'] ?: 'Campus photo ' . ($i + 1)) ?>">
        </a>
      <?php endforeach; ?>
    </div>
    <dialog class="photo-view"><form method="dialog"><button aria-label="Close photo">×</button></form><img alt=""></dialog>
  <?php endif; ?>
</section>
<?php
$content = ob_get_clean();
$extra_head = '<link rel="stylesheet" href="' . htmlspecialchars(asset('css/campus-journal.css')) . '?v=' . filemtime(__DIR__.'/../assets/css/campus-journal.css') . '">';
$extra_js = '<script defer src="' . htmlspecialchars(asset('js/campus-journal.js')) . '?v=' . filemtime(__DIR__.'/../assets/js/campus-journal.js') . '"></script>';
require __DIR__ . '/../templates/public/dazu_layout.php';
