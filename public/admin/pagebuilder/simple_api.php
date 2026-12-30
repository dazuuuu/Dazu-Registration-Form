<?php
/**
 * Simple Page Editor — JSON API.
 *
 * GET  ?action=fields                 -> the page registry (slug => title, url, fields[])
 * GET  ?action=values&slug=...        -> saved values for a page's fields
 * POST action=draft (slug, fields[key]=value...) -> stash in session, previewed via ?pb_draft=1 (not saved)
 * POST action=save  (slug, fields[key]=value...) -> persist to page_overrides, clear the draft
 */

require_once __DIR__ . '/simple_fields.php';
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

$action = $_SERVER['REQUEST_METHOD'] === 'POST' ? (string) ($_POST['action'] ?? '') : (string) ($_GET['action'] ?? '');

if ($action === 'fields') {
    echo json_encode(['ok' => true, 'pages' => pb_simple_fields()]);
    exit;
}

if ($action === 'values') {
    $slug = trim((string) ($_GET['slug'] ?? ''));
    if ($slug === '') pb_fail('Missing slug.');
    $st = $pdo->prepare('SELECT field_key, value FROM page_overrides WHERE page_slug = ?');
    $st->execute([$slug]);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) $out[$row['field_key']] = $row['value'];
    echo json_encode(['ok' => true, 'values' => $out]);
    exit;
}

if ($action === 'draft') {
    $slug = trim((string) ($_POST['slug'] ?? ''));
    if ($slug === '') pb_fail('Missing slug.');
    $fields = is_array($_POST['fields'] ?? null) ? $_POST['fields'] : [];
    $clean = [];
    foreach ($fields as $k => $v) $clean[(string) $k] = (string) $v;
    $_SESSION['pb_draft'][$slug] = $clean;
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'save') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) pb_fail('Session expired — reload and try again.', 419);
    $slug = trim((string) ($_POST['slug'] ?? ''));
    if ($slug === '') pb_fail('Missing slug.');
    $fields = is_array($_POST['fields'] ?? null) ? $_POST['fields'] : [];
    $st = $pdo->prepare(
        'INSERT INTO page_overrides (page_slug, field_key, value, updated_by) VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE value = VALUES(value), updated_by = VALUES(updated_by)'
    );
    foreach ($fields as $key => $value) {
        $st->execute([$slug, (string) $key, (string) $value, $me]);
    }
    unset($_SESSION['pb_draft'][$slug]);
    echo json_encode(['ok' => true]);
    exit;
}

pb_fail('Unknown action.', 404);
