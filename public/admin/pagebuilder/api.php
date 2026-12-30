<?php
/**
 * Page Builder — JSON API (Phase 1 + "edit the real site" seeding).
 *
 * A page the editor has never saved is no longer handed back blank: if its slug is one
 * of the site's known pages (SITE_PAGES below), it is seeded with "legacy" nodes — one
 * per real section currently included on that live PHP page — so opening it looks like
 * the page you actually have, in its real current order, ready to reorder/hide/remove
 * and drop new widgets into. The legacy sections' own markup isn't edited here (that
 * would mean rewriting every public component into the widget system — a later phase);
 * what you can do today is reorder them, hide/delete them, and add new widgets around
 * and between them. Saving a page here does not yet change what the live site renders.
 *
 * GET  ?action=pages                      -> every known site page + whether it has been opened/saved here
 * GET  ?action=list                       -> saved pages (id, slug, title, status, updated_at)
 * GET  ?action=load&slug=...              -> {id, slug, title, status, data}
 * POST action=save   (slug, title, data, status)  -> upsert, snapshot a revision, return the row
 * POST action=delete (slug)                       -> drop any saved edits for a page (known pages revert to live; custom ones vanish)
 * GET  ?action=widget_data&widget=students|certificates -> live rows for the "Students (live)" / "Certificates (live)" widgets
 */

/** The site's real pages and the real section includes each one renders today, in order. */
function pb_site_pages(): array
{
    return [
        'homepage' => ['title' => 'Homepage', 'url' => '/', 'sections' => [
            ['label' => 'Hero', 'note' => 'components/public/dazu_hero.php'],
            ['label' => 'Our Courses', 'note' => 'components/public/dazu_popular_courses.php'],
            ['label' => 'Partners', 'note' => 'components/public/dazu_partners_section.php'],
            ['label' => 'Course Finder', 'note' => 'components/public/dazu_course_match_section.php'],
            ['label' => 'Campus Media', 'note' => 'components/public/dazu_campus_media_section.php'],
            ['label' => 'Testimonials', 'note' => 'components/public/dazu_testimonials_section.php'],
            ['label' => 'Call To Action', 'note' => 'components/public/dazu_cta_section.php'],
            ['label' => 'Newsletter', 'note' => 'components/public/dazu_newsletter_section.php'],
        ]],
        'courses' => ['title' => 'Courses listing', 'url' => '/courses', 'sections' => [
            ['label' => 'Page heading', 'note' => 'courses/index.php (title + intro)'],
            ['label' => 'Course Finder', 'note' => 'components/public/dazu_course_match_section.php'],
            ['label' => 'Search & category filters', 'note' => 'components/public/dazu_course_category_cards.php'],
            ['label' => 'Course grid', 'note' => 'courses/index.php (card grid)'],
        ]],
        'about' => ['title' => 'About', 'url' => '/about', 'sections' => [
            ['label' => 'Page content', 'note' => 'about/index.php'],
        ]],
        'contact' => ['title' => 'Contact', 'url' => '/contact', 'sections' => [
            ['label' => 'Page content', 'note' => 'contact/index.php'],
        ]],
        'services' => ['title' => 'Services', 'url' => '/services', 'sections' => [
            ['label' => 'Page hero', 'note' => 'components/public/page_hero.php'],
            ['label' => 'Page content', 'note' => 'services/index.php'],
        ]],
        'gallery' => ['title' => 'Gallery', 'url' => '/gallery', 'sections' => [
            ['label' => 'Page content', 'note' => 'gallery/index.php'],
        ]],
        'blogs' => ['title' => 'Blog listing', 'url' => '/blogs', 'sections' => [
            ['label' => 'Page content', 'note' => 'blogs/index.php'],
        ]],
        'store' => ['title' => 'Shop', 'url' => '/store', 'sections' => [
            ['label' => 'Page content', 'note' => 'store/index.php'],
        ]],
    ];
}

function pb_seed_root(string $slug): array
{
    $pages = pb_site_pages();
    $root = ['id' => 'root', 'type' => 'root', 'content' => [], 'styles' => [], 'children' => []];
    if (!isset($pages[$slug])) return $root;
    foreach ($pages[$slug]['sections'] as $i => $s) {
        $root['children'][] = [
            'id' => 'legacy_' . $slug . '_' . $i,
            'type' => 'legacy',
            'content' => ['label' => $s['label'], 'note' => $s['note']],
            'styles' => [],
            'children' => [],
        ];
    }
    return $root;
}
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/helpers/uploads.php';
require_once __DIR__ . '/../../../app/v1/models/Connection.php';

use Models\Connection;

Middleware::requireAdmin();
header('Content-Type: application/json');
$pdo = Connection::getInstance()->getConnection();
$me = (int) ($_SESSION['user_id'] ?? 0);

function pb_fail(string $msg, int $code = 400): void
{
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg]);
    exit;
}

function pb_slugify(string $s): string
{
    $s = strtolower(trim($s));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    return trim($s, '-') ?: 'page-' . substr(bin2hex(random_bytes(4)), 0, 8);
}

$action = $_SERVER['REQUEST_METHOD'] === 'POST' ? (string) ($_POST['action'] ?? '') : (string) ($_GET['action'] ?? '');

if ($action === 'pages') {
    $saved = $pdo->query('SELECT slug, status, updated_at FROM page_builder_pages')->fetchAll(PDO::FETCH_ASSOC);
    $savedBySlug = [];
    foreach ($saved as $row) $savedBySlug[$row['slug']] = $row;

    $out = [];
    foreach (pb_site_pages() as $slug => $info) {
        $out[] = [
            'slug' => $slug, 'title' => $info['title'], 'url' => $info['url'],
            'section_count' => count($info['sections']),
            'edited' => isset($savedBySlug[$slug]),
            'status' => $savedBySlug[$slug]['status'] ?? null,
            'updated_at' => $savedBySlug[$slug]['updated_at'] ?? null,
        ];
        unset($savedBySlug[$slug]);
    }
    // Pages saved here that aren't (or are no longer) one of the known site pages — custom ones.
    foreach ($savedBySlug as $slug => $row) {
        $out[] = ['slug' => $slug, 'title' => $slug, 'url' => null, 'section_count' => null, 'edited' => true, 'status' => $row['status'], 'updated_at' => $row['updated_at']];
    }
    echo json_encode(['ok' => true, 'pages' => $out]);
    exit;
}

if ($action === 'list') {
    $rows = $pdo->query('SELECT id, slug, title, status, updated_at FROM page_builder_pages ORDER BY updated_at DESC')->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['ok' => true, 'pages' => $rows]);
    exit;
}

if ($action === 'load') {
    $slug = trim((string) ($_GET['slug'] ?? ''));
    if ($slug === '') pb_fail('Missing slug.');
    $st = $pdo->prepare('SELECT id, slug, title, status, data FROM page_builder_pages WHERE slug = ?');
    $st->execute([$slug]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        // Never opened here before: seed it from the real, current site page (if known), rather
        // than handing back a blank canvas that would look nothing like what is actually live.
        $pages = pb_site_pages();
        $title = $pages[$slug]['title'] ?? 'Untitled page';
        echo json_encode(['ok' => true, 'page' => [
            'id' => null, 'slug' => $slug, 'title' => $title, 'status' => 'draft',
            'data' => pb_seed_root($slug),
        ]]);
        exit;
    }
    $row['data'] = json_decode($row['data'], true) ?: ['id' => 'root', 'type' => 'root', 'children' => []];
    echo json_encode(['ok' => true, 'page' => $row]);
    exit;
}

if ($action === 'save') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) pb_fail('Session expired — reload and try again.', 419);

    $slug = pb_slugify((string) ($_POST['slug'] ?? ''));
    $title = trim((string) ($_POST['title'] ?? '')) ?: 'Untitled page';
    $status = ($_POST['status'] ?? 'draft') === 'published' ? 'published' : 'draft';
    $dataRaw = (string) ($_POST['data'] ?? '');
    $data = json_decode($dataRaw, true);
    if (!is_array($data)) pb_fail('Page data is not valid JSON.');
    // A crude but real cap: editor JSON for one page should never need more than this.
    if (strlen($dataRaw) > 4 * 1024 * 1024) pb_fail('Page is too large to save.');

    $st = $pdo->prepare('SELECT id FROM page_builder_pages WHERE slug = ?');
    $st->execute([$slug]);
    $existingId = $st->fetchColumn();

    if ($existingId) {
        $pdo->prepare('UPDATE page_builder_pages SET title = ?, data = ?, status = ?, updated_by = ? WHERE id = ?')
            ->execute([$title, $dataRaw, $status, $me, $existingId]);
        $id = (int) $existingId;
    } else {
        $pdo->prepare('INSERT INTO page_builder_pages (slug, title, data, status, updated_by) VALUES (?, ?, ?, ?, ?)')
            ->execute([$slug, $title, $dataRaw, $status, $me]);
        $id = (int) $pdo->lastInsertId();
    }

    // One revision snapshot per save; keep the most recent 30 so the table can't grow forever.
    $pdo->prepare('INSERT INTO page_builder_revisions (page_id, data, created_by) VALUES (?, ?, ?)')->execute([$id, $dataRaw, $me]);
    $pdo->prepare('DELETE FROM page_builder_revisions WHERE page_id = ? AND id NOT IN (
        SELECT id FROM (SELECT id FROM page_builder_revisions WHERE page_id = ? ORDER BY id DESC LIMIT 30) t
    )')->execute([$id, $id]);

    echo json_encode(['ok' => true, 'id' => $id, 'slug' => $slug, 'title' => $title, 'status' => $status]);
    exit;
}

if ($action === 'revisions') {
    $slug = trim((string) ($_GET['slug'] ?? ''));
    $st = $pdo->prepare('SELECT r.id, r.created_at FROM page_builder_revisions r JOIN page_builder_pages p ON p.id = r.page_id WHERE p.slug = ? ORDER BY r.id DESC');
    $st->execute([$slug]);
    echo json_encode(['ok' => true, 'revisions' => $st->fetchAll(PDO::FETCH_ASSOC)]);
    exit;
}

if ($action === 'restore') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) pb_fail('Session expired — reload and try again.', 419);
    $revId = (int) ($_POST['revision_id'] ?? 0);
    $st = $pdo->prepare('SELECT data FROM page_builder_revisions WHERE id = ?');
    $st->execute([$revId]);
    $data = $st->fetchColumn();
    if ($data === false) pb_fail('Revision not found.', 404);
    echo json_encode(['ok' => true, 'data' => json_decode($data, true)]);
    exit;
}

if ($action === 'widget_data') {
    $widget = (string) ($_GET['widget'] ?? '');
    if ($widget === 'students') {
        $rows = $pdo->query("SELECT r.full_name AS name, c.title AS course, r.status FROM registrations r JOIN courses c ON c.id = r.course_id WHERE r.status = 'approved' ORDER BY r.reviewed_at DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['ok' => true, 'rows' => $rows]);
        exit;
    }
    if ($widget === 'certificates') {
        $rows = $pdo->query("SELECT certificate_no AS certificate_number, snapshot_name AS holder, snapshot_course AS course FROM certificates WHERE status = 'issued' ORDER BY issued_at DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['ok' => true, 'rows' => $rows]);
        exit;
    }
    pb_fail('Unknown widget.', 404);
}

if ($action === 'delete') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) pb_fail('Session expired — reload and try again.', 419);
    $slug = trim((string) ($_POST['slug'] ?? ''));
    if ($slug === '') pb_fail('Missing slug.');
    $st = $pdo->prepare('SELECT id FROM page_builder_pages WHERE slug = ?');
    $st->execute([$slug]);
    $id = $st->fetchColumn();
    if ($id) {
        $pdo->prepare('DELETE FROM page_builder_revisions WHERE page_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM page_builder_pages WHERE id = ?')->execute([$id]);
    }
    // A known site page just reverts to its live, seeded state; a custom page is simply gone.
    echo json_encode(['ok' => true]);
    exit;
}

pb_fail('Unknown action.', 404);
