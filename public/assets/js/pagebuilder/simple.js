(function () {
  'use strict';
  var body = document.body;
  var SLUG = body.getAttribute('data-slug');
  var API = body.getAttribute('data-api');
  var CSRF = body.getAttribute('data-csrf');
  var PAGE_URLS = JSON.parse(body.getAttribute('data-page-urls') || '{}');

  var fieldsEl = document.getElementById('seFields');
  var statusEl = document.getElementById('seStatus');
  var frame = document.getElementById('sePreview');
  var pageSelect = document.getElementById('sePageSelect');
  var saveBtn = document.getElementById('seSave');
  var registry = {};
  var current = {};
  var debounceTimer = null;

  function previewSrc() {
    var base = PAGE_URLS[SLUG] || '/';
    return base + (base.indexOf('?') >= 0 ? '&' : '?') + 'pb_draft=1&_=' + Date.now();
  }

  // Clicking text or a button directly in the preview (inline-edit.js, inside the iframe) posts
  // the new value here instead of reloading the iframe — the DOM there already shows the change.
  window.addEventListener('message', function (e) {
    if (!e.data || e.data.source !== 'dazu-pb-inline') return;
    current[e.data.key] = e.data.value;
    var input = fieldsEl.querySelector('[data-key="' + e.data.key + '"]');
    if (input) input.value = e.data.value;
    statusEl.textContent = 'Editing...';
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(sendDraftSilent, 500);
  });

  function sendDraftSilent() {
    var payload = new URLSearchParams();
    payload.set('action', 'draft');
    payload.set('slug', SLUG);
    Object.keys(current).forEach(function (k) { payload.set('fields[' + k + ']', current[k]); });
    fetch(API, { method: 'POST', body: payload })
      .then(function () { statusEl.textContent = 'Previewing unsaved changes'; })
      .catch(function () { statusEl.textContent = 'Preview failed to update.'; });
  }

  function renderFields() {
    var page = registry[SLUG];
    if (!page) { fieldsEl.innerHTML = '<p>Unknown page.</p>'; return; }
    fieldsEl.innerHTML = page.fields.map(function (f) {
      var val = current[f.key] || '';
      var input;
      if (f.type === 'textarea') {
        input = '<textarea data-key="' + f.key + '">' + escapeHtml(val) + '</textarea>';
      } else if (f.type === 'color') {
        input = '<input type="color" data-key="' + f.key + '" value="' + escapeHtml(val || '#15a24a') + '">';
      } else {
        input = '<input type="text" data-key="' + f.key + '" value="' + escapeHtml(val) + '">';
      }
      return '<div class="se-field"><label>' + escapeHtml(f.label) + '</label>' + input + '</div>';
    }).join('');
    fieldsEl.querySelectorAll('[data-key]').forEach(function (el) {
      el.addEventListener('input', function () {
        current[el.getAttribute('data-key')] = el.value;
        scheduleDraft();
      });
    });
  }

  function escapeHtml(s) {
    return String(s || '').replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function scheduleDraft() {
    statusEl.textContent = 'Editing...';
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(sendDraft, 450);
  }

  function sendDraft() {
    var payload = new URLSearchParams();
    payload.set('action', 'draft');
    payload.set('slug', SLUG);
    Object.keys(current).forEach(function (k) { payload.set('fields[' + k + ']', current[k]); });
    fetch(API, { method: 'POST', body: payload })
      .then(function () {
        statusEl.textContent = 'Previewing unsaved changes';
        frame.src = previewSrc();
      })
      .catch(function () { statusEl.textContent = 'Preview failed to update.'; });
  }

  function loadValues() {
    fetch(API + '?action=values&slug=' + encodeURIComponent(SLUG))
      .then(function (r) { return r.json(); })
      .then(function (res) {
        current = (res.ok && res.values) ? res.values : {};
        renderFields();
        frame.src = previewSrc();
        statusEl.textContent = 'Saved';
      });
  }

  function save() {
    var payload = new URLSearchParams();
    payload.set('action', 'save');
    payload.set('slug', SLUG);
    payload.set('csrf_token', CSRF);
    Object.keys(current).forEach(function (k) { payload.set('fields[' + k + ']', current[k]); });
    statusEl.textContent = 'Saving...';
    fetch(API, { method: 'POST', body: payload })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res.ok) { statusEl.textContent = 'Saved'; frame.src = previewSrc(); }
        else { statusEl.textContent = res.error || 'Save failed'; }
      })
      .catch(function () { statusEl.textContent = 'Network error while saving.'; });
  }

  document.querySelectorAll('.se-devices button').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.querySelectorAll('.se-devices button').forEach(function (b) { b.classList.remove('is-active'); });
      btn.classList.add('is-active');
      frame.setAttribute('data-device', btn.getAttribute('data-device'));
    });
  });

  pageSelect.addEventListener('change', function () {
    window.location.href = '?page=' + encodeURIComponent(pageSelect.value);
  });

  saveBtn.addEventListener('click', save);

  fetch(API + '?action=fields')
    .then(function (r) { return r.json(); })
    .then(function (res) {
      registry = (res.ok && res.pages) ? res.pages : {};
      loadValues();
    });
})();
