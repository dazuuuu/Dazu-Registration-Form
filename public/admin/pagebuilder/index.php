<?php
/**
 * Page Builder — editor shell (Phase 1: foundation).
 *
 * A standalone, full-screen editor (not the normal admin chrome — a builder is
 * workspace software, not a dashboard page). Loads ?page=<slug> into the canvas and
 * talks to api.php for load/save. See editor.js for the actual engine.
 */
require_once __DIR__ . '/../../../app/v1/init.php';
require_once __DIR__ . '/../../../app/v1/helpers/middleware.php';
require_once __DIR__ . '/../../../app/v1/helpers/uploads.php';

Middleware::requireAdmin();

$slug = preg_replace('/[^a-z0-9-]/', '', strtolower((string) ($_GET['page'] ?? 'homepage'))) ?: 'homepage';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Page Builder — Dazu Training Institute</title>
<meta name="robots" content="noindex, nofollow">
<link rel="stylesheet" href="<?php echo htmlspecialchars(asset('css/pagebuilder.css')); ?>?v=<?php echo filemtime(public_path('assets/css/pagebuilder.css')); ?>">
</head>
<body data-page-slug="<?php echo htmlspecialchars($slug, ENT_QUOTES); ?>" data-api="<?php echo htmlspecialchars(url('admin/pagebuilder/api.php')); ?>" data-csrf="<?php echo htmlspecialchars(csrf_token(), ENT_QUOTES); ?>" data-back="<?php echo htmlspecialchars(url('admin/dashboard.php')); ?>">

<header class="pb-topbar">
  <div class="pb-topbar__group">
    <a href="<?php echo htmlspecialchars(url('admin/dashboard.php')); ?>" class="pb-back" title="Back to dashboard">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg>
    </a>
    <span class="pb-logo">Page Builder</span>
    <input type="text" id="pbPageTitle" class="pb-title-input" value="Untitled page" placeholder="Page title">
  </div>
  <div class="pb-topbar__group pb-topbar__center">
    <button type="button" class="pb-device is-active" data-device="desktop" title="Desktop"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="13" rx="1.5"/><path d="M8 20h8"/></svg></button>
    <button type="button" class="pb-device" data-device="tablet" title="Tablet"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="2" width="14" height="20" rx="1.5"/><path d="M12 18h.01"/></svg></button>
    <button type="button" class="pb-device" data-device="mobile" title="Mobile"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="7" y="2" width="10" height="20" rx="1.5"/><path d="M12 18h.01"/></svg></button>
  </div>
  <div class="pb-topbar__group">
    <button type="button" id="pbUndo" class="pb-icon-btn" title="Undo (Ctrl+Z)" disabled><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 14l-4-4 4-4"/><path d="M5 10h11a4 4 0 010 8h-1"/></svg></button>
    <button type="button" id="pbRedo" class="pb-icon-btn" title="Redo (Ctrl+Shift+Z)" disabled><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 14l4-4-4-4"/><path d="M19 10H8a4 4 0 000 8h1"/></svg></button>
    <span id="pbSaveStatus" class="pb-save-status">Loading…</span>
    <button type="button" id="pbSaveDraft" class="pb-btn pb-btn--ghost">Save draft</button>
    <button type="button" id="pbPublish" class="pb-btn pb-btn--primary">Publish</button>
  </div>
</header>

<div class="pb-body">
  <aside class="pb-sidebar">
    <nav class="pb-sidebar__tabs" role="tablist">
      <button type="button" class="pb-sidebar__tab is-active" data-tab="elements">Elements</button>
      <button type="button" class="pb-sidebar__tab" data-tab="navigator">Navigator</button>
      <button type="button" class="pb-sidebar__tab" data-tab="pages">Pages</button>
      <button type="button" class="pb-sidebar__tab" data-tab="page">Page</button>
    </nav>

    <div class="pb-sidebar__panel is-active" data-panel="elements">
      <div class="pb-search"><input type="search" id="pbWidgetSearch" placeholder="Search elements…"></div>
      <div id="pbWidgetList" class="pb-widget-list"></div>
    </div>

    <div class="pb-sidebar__panel" data-panel="navigator">
      <div id="pbNavigator" class="pb-navigator"></div>
    </div>

    <div class="pb-sidebar__panel" data-panel="pages">
      <p class="pb-hint">All known site pages. Opening one loads its real current sections.</p>
      <div id="pbPagesList" class="pb-pages-list"></div>
    </div>

    <div class="pb-sidebar__panel" data-panel="page">
      <div class="pb-field">
        <label>Page slug</label>
        <input type="text" id="pbPageSlug" readonly>
        <p class="pb-hint">Set from the URL (?page=slug). Phase 1 pages are saved separately from the live site.</p>
      </div>
      <div class="pb-field">
        <label>Status</label>
        <select id="pbPageStatus"><option value="draft">Draft</option><option value="published">Published</option></select>
      </div>
    </div>

    <!-- Rendered in place of "elements" when something is selected: Content / Style / Advanced. -->
    <div class="pb-sidebar__panel" data-panel="edit">
      <button type="button" id="pbEditBack" class="pb-edit-back">&larr; Back to elements</button>
      <div class="pb-edit-tabs">
        <button type="button" class="pb-edit-tab is-active" data-edit-tab="content">Content</button>
        <button type="button" class="pb-edit-tab" data-edit-tab="style">Style</button>
        <button type="button" class="pb-edit-tab" data-edit-tab="advanced">Advanced</button>
      </div>
      <div id="pbEditContent" class="pb-edit-body is-active" data-edit-body="content"></div>
      <div id="pbEditStyle" class="pb-edit-body" data-edit-body="style"></div>
      <div id="pbEditAdvanced" class="pb-edit-body" data-edit-body="advanced"></div>
    </div>
  </aside>

  <main class="pb-canvas-wrap">
    <div class="pb-canvas-scroll">
      <div id="pbCanvas" class="pb-canvas" data-device="desktop"></div>
    </div>
  </main>
</div>

<div id="pbToast" class="pb-toast" hidden></div>

<script src="<?php echo htmlspecialchars(asset('js/pagebuilder/editor.js')); ?>?v=<?php echo filemtime(public_path('assets/js/pagebuilder/editor.js')); ?>" defer></script>
</body>
</html>
