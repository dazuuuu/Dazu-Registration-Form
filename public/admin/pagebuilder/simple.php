<?php
/**
 * Simple Page Editor — edit real text, button colour/size on a real page, and preview it at
 * desktop/tablet/mobile widths, live, before saving. No widget tree, no drag-and-drop: a field
 * list on the left and the actual page in an iframe on the right. Much more limited than the
 * full Page Builder (admin/pagebuilder/index.php) — only the fields listed in simple_api.php's
 * pb_simple_fields() can be edited — but far simpler to use for the common case of "change this
 * headline / this button's colour and text".
 */
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/helpers/uploads.php';
require_once __DIR__ . '/simple_fields.php';

Middleware::requireAdmin();

$registry = pb_simple_fields();
$slug = preg_replace('/[^a-z0-9-]/', '', strtolower((string) ($_GET['page'] ?? 'homepage'))) ?: 'homepage';
if (!isset($registry[$slug])) $slug = array_key_first($registry);
$pageUrls = [];
foreach ($registry as $pSlug => $info) $pageUrls[$pSlug] = url(ltrim($info['url'], '/') ?: '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Simple Editor — Dazu Training Institute</title>
<meta name="robots" content="noindex, nofollow">
<style>
* { box-sizing: border-box; }
body { margin: 0; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: #f4f5f7; color: #1f2430; }
.se-top { display: flex; align-items: center; gap: 12px; padding: 10px 16px; background: #1b1e24; color: #fff; }
.se-top a { color: #b7bdc6; text-decoration: none; display: flex; align-items: center; }
.se-top select { background: #2a2e36; color: #fff; border: 1px solid #3a3f48; border-radius: 6px; padding: 6px 10px; font-size: .85rem; }
.se-top .se-spacer { flex: 1; }
.se-devices { display: flex; gap: 4px; }
.se-devices button { width: 34px; height: 34px; border-radius: 7px; border: 1px solid #3a3f48; background: #2a2e36; color: #b7bdc6; cursor: pointer; display: flex; align-items: center; justify-content: center; }
.se-devices button.is-active { background: #2563eb; border-color: #2563eb; color: #fff; }
.se-devices svg { width: 16px; height: 16px; }
.se-save { background: #15a24a; border: 0; color: #fff; font-weight: 700; font-size: .85rem; padding: 8px 16px; border-radius: 7px; cursor: pointer; }
.se-status { font-size: .78rem; color: #8b93a0; }
.se-body { display: flex; height: calc(100vh - 54px); }
.se-fields { width: 320px; flex: none; overflow-y: auto; background: #fff; border-right: 1px solid #e3e6ea; padding: 14px; }
.se-field { margin-bottom: 14px; }
.se-field label { display: block; font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; color: #6b7280; margin-bottom: 5px; }
.se-field input[type="text"], .se-field textarea { width: 100%; border: 1px solid #d7dae0; border-radius: 7px; padding: 8px 10px; font-size: .85rem; font-family: inherit; }
.se-field textarea { min-height: 70px; resize: vertical; }
.se-field input[type="color"] { width: 100%; height: 38px; border: 1px solid #d7dae0; border-radius: 7px; padding: 2px; }
.se-preview-wrap { flex: 1; display: flex; align-items: flex-start; justify-content: center; overflow: auto; padding: 20px; background: #e9eaed; }
.se-preview-frame { background: #fff; border: 0; height: calc(100vh - 94px); transition: width .2s ease; box-shadow: 0 0 0 1px #d7dae0; }
.se-preview-frame[data-device="desktop"] { width: 100%; }
.se-preview-frame[data-device="tablet"] { width: 768px; }
.se-preview-frame[data-device="mobile"] { width: 390px; }
</style>
</head>
<body
  data-slug="<?php echo htmlspecialchars($slug, ENT_QUOTES); ?>"
  data-api="<?php echo htmlspecialchars(url('admin/pagebuilder/simple_api.php')); ?>"
  data-csrf="<?php echo htmlspecialchars(csrf_token(), ENT_QUOTES); ?>"
  data-page-urls="<?php echo htmlspecialchars(json_encode($pageUrls), ENT_QUOTES); ?>">

<div class="se-top">
  <a href="<?php echo htmlspecialchars(url('admin/pagebuilder/index.php?page=' . $slug)); ?>" title="Advanced builder">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18"><path d="M15 18l-6-6 6-6"/></svg>
  </a>
  <select id="sePageSelect">
    <?php foreach ($registry as $pSlug => $info): ?>
      <option value="<?php echo htmlspecialchars($pSlug, ENT_QUOTES); ?>"<?php echo $pSlug === $slug ? ' selected' : ''; ?>><?php echo htmlspecialchars($info['title']); ?></option>
    <?php endforeach; ?>
  </select>
  <div class="se-spacer"></div>
  <span class="se-status" id="seStatus"></span>
  <div class="se-devices">
    <button type="button" data-device="desktop" class="is-active" title="Desktop"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="13" rx="1.5"/><path d="M8 20h8"/></svg></button>
    <button type="button" data-device="tablet" title="Tablet"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="2" width="14" height="20" rx="1.5"/><path d="M12 18h.01"/></svg></button>
    <button type="button" data-device="mobile" title="Mobile"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="7" y="2" width="10" height="20" rx="1.5"/><path d="M12 18h.01"/></svg></button>
  </div>
  <button type="button" class="se-save" id="seSave">Save</button>
</div>

<div class="se-body">
  <div class="se-fields" id="seFields"></div>
  <div class="se-preview-wrap">
    <iframe class="se-preview-frame" id="sePreview" data-device="desktop"></iframe>
  </div>
</div>

<script src="<?php echo htmlspecialchars(asset('js/pagebuilder/simple.js')); ?>?v=<?php echo filemtime(public_path('assets/js/pagebuilder/simple.js')); ?>" defer></script>
</body>
</html>
