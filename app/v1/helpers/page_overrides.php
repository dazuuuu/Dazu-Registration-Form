<?php
/**
 * Simple Page Editor — per-field overrides for real, already-rendered public pages.
 *
 * A public component calls pb_field($slug, $key, $default) around a hardcoded string (or colour,
 * or size) it already renders; if an admin has saved a value for that slug+key in page_overrides,
 * that value is shown instead — otherwise the component's own default renders unchanged, so a page
 * with no overrides looks exactly as it does today.
 *
 * While previewing unsaved edits (admin/pagebuilder/simple.php opens the real page in an iframe
 * with ?pb_draft=1), a logged-in admin's session draft is used instead of what's saved, so changes
 * show live before "Save" is pressed.
 */

function pb_overrides_all(string $slug): array
{
    static $cache = [];
    if (isset($cache[$slug])) return $cache[$slug];

    $out = [];
    try {
        require_once __DIR__ . '/../models/Connection.php';
        $pdo = \Models\Connection::getInstance()->getConnection();
        $st = $pdo->prepare('SELECT field_key, value FROM page_overrides WHERE page_slug = ?');
        $st->execute([$slug]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[$row['field_key']] = $row['value'];
        }
    } catch (Throwable $e) {
        // Table not migrated yet, or DB unavailable — pages still render with their defaults.
    }

    if (!empty($_GET['pb_draft']) && !empty($_SESSION['user_id']) && !empty($_SESSION['pb_draft'][$slug]) && is_array($_SESSION['pb_draft'][$slug])) {
        $out = array_merge($out, $_SESSION['pb_draft'][$slug]);
    }

    return $cache[$slug] = $out;
}

function pb_field(string $slug, string $key, string $default): string
{
    $all = pb_overrides_all($slug);
    return (array_key_exists($key, $all) && $all[$key] !== '') ? $all[$key] : $default;
}

/** Marks an element as click-to-edit on a real page (see inline-edit.js) when $on — only ever
 *  true while admin/pagebuilder/simple.php previews the page in an iframe with ?pb_draft=1. */
function pb_edit_attr(bool $on, string $key): string
{
    return $on ? ' data-pb-field="' . htmlspecialchars($key, ENT_QUOTES) . '" data-pb-type="text"' : '';
}

/** True only while a logged-in admin previews this real page from the Simple Editor. */
function pb_edit_mode(): bool
{
    return !empty($_GET['pb_draft']) && !empty($_SESSION['user_id']);
}
