/**
 * Page Builder — editor engine (Phase 1: foundation).
 *
 * A self-contained tree editor: widget registry -> JSON node tree -> canvas renderer,
 * with drag-and-drop insertion/reordering, click-to-select with a Content/Style/Advanced
 * side panel, a navigator (layer tree), and undo/redo over JSON snapshots.
 *
 * Deliberately vanilla JS / no build step, to match how the rest of this PHP app ships
 * its frontend. Everything here is one module-scope IIFE; nothing leaks to window
 * except window.PageBuilder (for console debugging only).
 */
(function () {
  'use strict';

  var body = document.body;
  var API = body.getAttribute('data-api');
  var CSRF = body.getAttribute('data-csrf');
  var SLUG = body.getAttribute('data-page-slug');

  function uid(prefix) {
    return prefix + '_' + Math.random().toString(36).slice(2, 9);
  }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function icon(path) {
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + path + '</svg>';
  }

  /* =========================================================================
   * WIDGET REGISTRY
   * Each widget: { type, label, category, icon, container?, create(), render(node, children), contentFields(node) }
   * ===================================================================== */
  var ICONS = {
    section: '<rect x="3" y="4" width="18" height="16" rx="1.5"/><path d="M3 9h18"/>',
    heading: '<path d="M6 4v16M18 4v16M6 12h12"/>',
    text: '<path d="M4 6h16M4 12h16M4 18h10"/>',
    image: '<rect x="3" y="4" width="18" height="16" rx="1.5"/><circle cx="9" cy="10" r="1.5"/><path d="M21 16l-5-5-4 4-3-3-5 5"/>',
    button: '<rect x="3" y="8" width="18" height="8" rx="2"/>',
    divider: '<path d="M4 12h16"/>',
    spacer: '<path d="M12 4v4M12 16v4M4 12h3M17 12h3"/>'
  };

  var WIDGETS = {
    section: {
      type: 'section', label: 'Section', category: 'Layout', icon: ICONS.section, container: true,
      create: function () {
        return { id: uid('section'), type: 'section', content: {}, styles: { padding: '40px 20px', background: '#ffffff' }, children: [] };
      },
      render: function (node, childrenHtml) {
        var empty = !childrenHtml;
        return '<div class="pb-section' + (empty ? ' is-empty' : '') + '" data-dropzone-parent="' + node.id + '">'
          + (empty ? 'Drop elements here, or drag a Section from the left' : childrenHtml)
          + '</div>';
      },
      contentFields: function () { return []; }
    },
    heading: {
      type: 'heading', label: 'Heading', category: 'Basic', icon: ICONS.heading,
      create: function () {
        return { id: uid('heading'), type: 'heading', content: { text: 'Heading text', level: 'h2' }, styles: { fontSize: '32px', fontWeight: '800', color: '#101828', textAlign: 'left' }, children: [] };
      },
      render: function (node) {
        var level = node.content.level || 'h2';
        return '<' + level + ' class="pb-editable" data-field="text">' + esc(node.content.text || '') + '</' + level + '>';
      },
      contentFields: function () {
        return [
          { key: 'text', label: 'Text', type: 'textarea' },
          { key: 'level', label: 'Tag', type: 'select', options: [['h1', 'H1'], ['h2', 'H2'], ['h3', 'H3'], ['h4', 'H4']] }
        ];
      }
    },
    text: {
      type: 'text', label: 'Text editor', category: 'Basic', icon: ICONS.text,
      create: function () {
        return { id: uid('text'), type: 'text', content: { text: 'Add your text here. Click to select, then edit it in the panel on the left.' }, styles: { fontSize: '16px', color: '#344054', textAlign: 'left' }, children: [] };
      },
      render: function (node) {
        return '<p class="pb-editable" data-field="text">' + esc(node.content.text || '') + '</p>';
      },
      contentFields: function () { return [{ key: 'text', label: 'Text', type: 'textarea' }]; }
    },
    image: {
      type: 'image', label: 'Image', category: 'Basic', icon: ICONS.image,
      create: function () {
        return { id: uid('image'), type: 'image', content: { src: '', alt: '' }, styles: { width: '100%', borderRadius: '0px' }, children: [] };
      },
      render: function (node) {
        if (!node.content.src) {
          return '<div class="pb-canvas-empty" style="min-height:140px;border:1.5px dashed #d7dae0;">Select this image, then paste a URL in the Content panel</div>';
        }
        return '<img src="' + esc(node.content.src) + '" alt="' + esc(node.content.alt) + '" style="max-width:100%;display:block">';
      },
      contentFields: function () {
        return [
          { key: 'src', label: 'Image URL', type: 'text' },
          { key: 'alt', label: 'Alt text', type: 'text' }
        ];
      }
    },
    button: {
      type: 'button', label: 'Button', category: 'Basic', icon: ICONS.button,
      create: function () {
        return { id: uid('button'), type: 'button', content: { text: 'Click here', url: '#' }, styles: { background: '#2f6feb', color: '#ffffff', padding: '12px 24px', borderRadius: '8px', fontWeight: '700', textAlign: 'left' }, children: [] };
      },
      render: function (node) {
        return '<a href="' + esc(node.content.url || '#') + '" class="pb-editable" data-field="text" style="display:inline-block;text-decoration:none">' + esc(node.content.text || '') + '</a>';
      },
      contentFields: function () {
        return [
          { key: 'text', label: 'Button text', type: 'text' },
          { key: 'url', label: 'Link URL', type: 'text' }
        ];
      }
    },
    divider: {
      type: 'divider', label: 'Divider', category: 'Basic', icon: ICONS.divider,
      create: function () {
        return { id: uid('divider'), type: 'divider', content: {}, styles: { borderColor: '#e3e6ea', margin: '16px 0' }, children: [] };
      },
      render: function (node) {
        return '<hr style="border:0;border-top:1px solid ' + (node.styles.borderColor || '#e3e6ea') + ';margin:' + (node.styles.margin || '16px 0') + '">';
      },
      contentFields: function () { return []; }
    },
    spacer: {
      type: 'spacer', label: 'Spacer', category: 'Basic', icon: ICONS.spacer,
      create: function () {
        return { id: uid('spacer'), type: 'spacer', content: { height: '40px' }, styles: {}, children: [] };
      },
      render: function (node) {
        return '<div style="height:' + esc(node.content.height || '40px') + '"></div>';
      },
      contentFields: function () { return [{ key: 'height', label: 'Height (e.g. 40px)', type: 'text' }]; }
    },
    students_table: {
      type: 'students_table', label: 'Students (live)', category: 'Dynamic', icon: ICONS.section,
      create: function () { return { id: uid('students'), type: 'students_table', content: { limit: '10' }, styles: {}, children: [] }; },
      render: function () { return '<div class="pb-data-widget" data-pb-datawidget="students">Loading live data...</div>'; },
      renderRows: function (rows) {
        if (!rows.length) return '<div class="pb-data-empty">No students found.</div>';
        var head = '<tr><th>Name</th><th>Course</th><th>Status</th></tr>';
        var body = rows.map(function (r) { return '<tr><td>' + esc(r.name || '') + '</td><td>' + esc(r.course || '') + '</td><td>' + esc(r.status || '') + '</td></tr>'; }).join('');
        return '<table class="pb-data-table"><thead>' + head + '</thead><tbody>' + body + '</tbody></table>';
      },
      contentFields: function () { return [{ key: 'limit', label: 'Max rows', type: 'text' }]; }
    },
    certificate: {
      type: 'certificate', label: 'Certificates (live)', category: 'Dynamic', icon: ICONS.section,
      create: function () { return { id: uid('cert'), type: 'certificate', content: { limit: '10' }, styles: {}, children: [] }; },
      render: function () { return '<div class="pb-data-widget" data-pb-datawidget="certificates">Loading live data...</div>'; },
      renderRows: function (rows) {
        if (!rows.length) return '<div class="pb-data-empty">No certificates found.</div>';
        return '<div class="pb-cert-grid">' + rows.map(function (r) {
          return '<div class="pb-cert-card"><div class="pb-cert-card__num">' + esc(r.certificate_number || '') + '</div><div class="pb-cert-card__name">' + esc(r.holder || '') + '</div><div class="pb-cert-card__course">' + esc(r.course || '') + '</div></div>';
        }).join('') + '</div>';
      },
      contentFields: function () { return [{ key: 'limit', label: 'Max rows', type: 'text' }]; }
    },
    legacy: {
      type: 'legacy', label: 'Existing section', category: 'Page', icon: ICONS.section,
      create: function () {
        return { id: uid('legacy'), type: 'legacy', content: { label: 'Section', note: '' }, styles: {}, children: [] };
      },
      render: function (node) {
        return '<div class="pb-legacy-block">'
          + '<div class="pb-legacy-block__badge">Existing section</div>'
          + '<div class="pb-legacy-block__label">' + esc(node.content.label || 'Section') + '</div>'
          + (node.content.note ? '<div class="pb-legacy-block__note">' + esc(node.content.note) + '</div>' : '')
          + '</div>';
      },
      contentFields: function () {
        return [
          { key: 'label', label: 'Label', type: 'text' },
          { key: 'note', label: 'Note (not editable here)', type: 'text', readonly: true }
        ];
      }
    }
  };
  var WIDGET_ORDER = ['section', 'heading', 'text', 'image', 'button', 'divider', 'spacer', 'students_table', 'certificate'];

  /* =========================================================================
   * STATE
   * ===================================================================== */
  var state = {
    pageId: null, slug: SLUG, title: 'Untitled page', status: 'draft',
    root: { id: 'root', type: 'root', content: {}, styles: {}, children: [] },
    selectedId: null, device: 'desktop', dirty: false
  };
  var history = { stack: [], index: -1 };
  var dragCtx = null; // {kind:'new'|'move', widgetType|nodeId}

  function findNode(id, node) {
    node = node || state.root;
    if (node.id === id) return node;
    for (var i = 0; i < (node.children || []).length; i++) {
      var found = findNode(id, node.children[i]);
      if (found) return found;
    }
    return null;
  }
  function findParent(id, node) {
    node = node || state.root;
    for (var i = 0; i < (node.children || []).length; i++) {
      if (node.children[i].id === id) return { parent: node, index: i };
      var found = findParent(id, node.children[i]);
      if (found) return found;
    }
    return null;
  }
  function isDescendant(ancestorId, maybeChildId) {
    var node = findNode(ancestorId);
    if (!node) return false;
    var stack = (node.children || []).slice();
    while (stack.length) {
      var n = stack.pop();
      if (n.id === maybeChildId) return true;
      stack = stack.concat(n.children || []);
    }
    return false;
  }

  function snapshot() { return JSON.stringify({ root: state.root, title: state.title, status: state.status }); }
  function pushHistory() {
    history.stack = history.stack.slice(0, history.index + 1);
    history.stack.push(snapshot());
    if (history.stack.length > 80) history.stack.shift();
    history.index = history.stack.length - 1;
    updateUndoRedoButtons();
    markDirty();
  }
  function applySnapshot(json) {
    var data = JSON.parse(json);
    state.root = data.root; state.title = data.title; state.status = data.status;
    document.getElementById('pbPageTitle').value = state.title;
    document.getElementById('pbPageStatus').value = state.status;
    renderCanvas();
    renderNavigator();
  }
  function undo() {
    if (history.index <= 0) return;
    history.index--;
    applySnapshot(history.stack[history.index]);
    updateUndoRedoButtons();
  }
  function redo() {
    if (history.index >= history.stack.length - 1) return;
    history.index++;
    applySnapshot(history.stack[history.index]);
    updateUndoRedoButtons();
  }
  function updateUndoRedoButtons() {
    document.getElementById('pbUndo').disabled = history.index <= 0;
    document.getElementById('pbRedo').disabled = history.index >= history.stack.length - 1;
  }

  var saveStatusEl, saveTimer;
  function markDirty() {
    state.dirty = true;
    if (saveStatusEl) saveStatusEl.textContent = 'Unsaved changes';
    clearTimeout(saveTimer);
    saveTimer = setTimeout(function () { save(state.status); }, 2500); // debounced autosave as a draft
  }

  /* =========================================================================
   * RENDER
   * ===================================================================== */
  var canvasEl;
  function dropzoneHtml(parentId, index) {
    return '<div class="pb-dropzone" data-dz-parent="' + parentId + '" data-dz-index="' + index + '"></div>';
  }
  function renderChildren(node) {
    var out = [];
    var kids = node.children || [];
    out.push(dropzoneHtml(node.id, 0));
    kids.forEach(function (child, i) {
      out.push(renderNode(child));
      out.push(dropzoneHtml(node.id, i + 1));
    });
    return out.join('');
  }
  function renderNode(node) {
    var widget = WIDGETS[node.type];
    if (!widget) return '';
    var hidden = node.styles && node.styles.__hidden;
    var customClass = (node.advanced && node.advanced.cssClass) || '';
    var customId = (node.advanced && node.advanced.elId) || '';
    var inner = widget.container ? widget.render(node, renderChildren(node)) : widget.render(node);
    var styleStr = buildStyleString(node.styles || {});
    return '<div class="pb-el' + (hidden ? ' is-hidden-el' : '') + '" data-id="' + node.id + '" draggable="true">'
      + '<div class="pb-el-badge"><span>' + widget.label + '</span></div>'
      + '<div class="pb-el-outline" id="el-' + customId + '" ' + (customClass ? 'class="' + esc(customClass) + '"' : '') + ' style="' + styleStr + (hidden ? 'display:none;' : '') + '">' + inner + '</div>'
      + '</div>';
  }
  function buildStyleString(styles) {
    var map = {
      color: 'color', background: 'background-color', fontSize: 'font-size', fontWeight: 'font-weight',
      textAlign: 'text-align', padding: 'padding', margin: 'margin', borderRadius: 'border-radius', width: 'width'
    };
    var parts = [];
    Object.keys(map).forEach(function (k) {
      if (styles[k]) parts.push(map[k] + ':' + styles[k]);
    });
    if (styles.customCss) parts.push(styles.customCss);
    return parts.join(';');
  }

  function renderCanvas() {
    var scrollTop = document.querySelector('.pb-canvas-scroll') ? document.querySelector('.pb-canvas-scroll').scrollTop : 0;
    var kids = state.root.children || [];
    canvasEl.innerHTML = kids.length
      ? renderChildren(state.root)
      : dropzoneHtml('root', 0) + '<div class="pb-canvas-empty">This page is empty. Drag a Section (or any element) here from the left panel.</div>';
    highlightSelection();
    var scroller = document.querySelector('.pb-canvas-scroll');
    if (scroller) scroller.scrollTop = scrollTop;
    hydrateDataWidgets();
  }

  function hydrateDataWidgets() {
    canvasEl.querySelectorAll('[data-pb-datawidget]').forEach(function (el) {
      var kind = el.getAttribute('data-pb-datawidget');
      el.textContent = 'Loading live data...';
      fetch(API + '?action=widget_data&widget=' + encodeURIComponent(kind))
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (!res.ok) { el.textContent = 'Could not load data.'; return; }
          var key = kind === 'students' ? 'students_table' : 'certificate';
          el.innerHTML = WIDGETS[key].renderRows(res.rows || []);
        })
        .catch(function () { el.textContent = 'Could not load data.'; });
    });
  }


  function highlightSelection() {
    canvasEl.querySelectorAll('.pb-el.is-selected').forEach(function (el) { el.classList.remove('is-selected'); });
    if (state.selectedId) {
      var el = canvasEl.querySelector('[data-id="' + state.selectedId + '"]');
      if (el) el.classList.add('is-selected');
    }
  }

  /* =========================================================================
   * NAVIGATOR (layer tree)
   * ===================================================================== */
  var navEl;
  function renderNavigator() {
    navEl.innerHTML = renderNavRow(state.root, 0);
    navEl.querySelectorAll('.pb-nav-row').forEach(function (row) {
      row.addEventListener('click', function (e) {
        if (e.target.closest('button')) return;
        selectNode(row.getAttribute('data-id'));
      });
    });
    navEl.querySelectorAll('[data-nav-action]').forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        e.stopPropagation();
        var id = btn.closest('.pb-nav-row').getAttribute('data-id');
        var action = btn.getAttribute('data-nav-action');
        if (action === 'delete') deleteNode(id);
        if (action === 'duplicate') duplicateNode(id);
        if (action === 'hide') toggleHidden(id);
      });
    });
  }
  function renderNavRow(node, depth) {
    if (node.id === 'root') {
      return (node.children || []).map(function (c) { return renderNavRow(c, depth); }).join('');
    }
    var widget = WIDGETS[node.type];
    if (!widget) return '';
    var hidden = node.styles && node.styles.__hidden;
    var label = widget.label + (node.content && node.content.text ? ': ' + String(node.content.text).slice(0, 18) : '');
    var html = '<div class="pb-nav-row' + (node.id === state.selectedId ? ' is-selected' : '') + (hidden ? ' is-hidden-el' : '') + '" data-id="' + node.id + '">'
      + '<span class="pb-nav-row__label">' + esc(label) + '</span>'
      + '<span class="pb-nav-row__actions">'
      + '<button type="button" data-nav-action="hide" title="Show/hide">' + icon(hidden ? '<path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7z"/><circle cx="12" cy="12" r="3"/>' : '<path d="M17.94 17.94A10.94 10.94 0 0112 19c-7 0-11-7-11-7a21.8 21.8 0 015.06-5.94M9.9 4.24A10.4 10.4 0 0112 4c7 0 11 7 11 7a21.6 21.6 0 01-2.16 3.19M14.12 14.12a3 3 0 10-4.24-4.24"/><path d="M1 1l22 22"/>') + '</button>'
      + '<button type="button" data-nav-action="duplicate" title="Duplicate">' + icon('<rect x="9" y="9" width="12" height="12" rx="1.5"/><path d="M5 15H4a1 1 0 01-1-1V4a1 1 0 011-1h10a1 1 0 011 1v1"/>') + '</button>'
      + '<button type="button" data-nav-action="delete" title="Delete">' + icon('<path d="M3 6h18M8 6V4a2 2 0 012-2h4a2 2 0 012 2v2m3 0-1 14a2 2 0 01-2 2H7a2 2 0 01-2-2L4 6"/>') + '</button>'
      + '</span></div>';
    if (node.children && node.children.length) {
      html += '<div class="pb-nav-children">' + node.children.map(function (c) { return renderNavRow(c, depth + 1); }).join('') + '</div>';
    }
    return html;
  }

  /* =========================================================================
   * MUTATIONS
   * ===================================================================== */
  function insertNode(node, parentId, index) {
    var parent = findNode(parentId) || state.root;
    if (!parent.children) parent.children = [];
    parent.children.splice(index, 0, node);
  }
  function removeNode(id) {
    var ref = findParent(id);
    if (!ref) return null;
    return ref.parent.children.splice(ref.index, 1)[0];
  }
  function deleteNode(id) {
    removeNode(id);
    if (state.selectedId === id) deselect();
    pushHistory(); renderCanvas(); renderNavigator();
  }
  function duplicateNode(id) {
    var ref = findParent(id);
    if (!ref) return;
    var clone = JSON.parse(JSON.stringify(ref.parent.children[ref.index]));
    (function reassign(n) { n.id = uid(n.type); (n.children || []).forEach(reassign); })(clone);
    ref.parent.children.splice(ref.index + 1, 0, clone);
    pushHistory(); renderCanvas(); renderNavigator();
  }
  function toggleHidden(id) {
    var node = findNode(id);
    if (!node) return;
    node.styles = node.styles || {};
    node.styles.__hidden = !node.styles.__hidden;
    pushHistory(); renderCanvas(); renderNavigator();
  }

  /* =========================================================================
   * SELECTION + EDIT PANEL
   * ===================================================================== */
  function selectNode(id) {
    state.selectedId = id;
    highlightSelection();
    renderNavigator();
    openEditPanel(id);
  }
  function deselect() {
    state.selectedId = null;
    highlightSelection();
    switchSidebarTab('elements');
  }
  function switchSidebarTab(tab) {
    document.querySelectorAll('.pb-sidebar__tab').forEach(function (t) { t.classList.toggle('is-active', t.getAttribute('data-tab') === tab); });
    document.querySelectorAll('.pb-sidebar__panel').forEach(function (p) { p.classList.toggle('is-active', p.getAttribute('data-panel') === tab); });
  }
  function fieldInputHtml(node, field) {
    var val = (node.content || {})[field.key] || '';
    var id = 'f_' + field.key;
    if (field.type === 'textarea') return '<textarea id="' + id + '" data-key="' + field.key + '">' + esc(val) + '</textarea>';
    if (field.type === 'select') {
      var opts = field.options.map(function (o) { return '<option value="' + o[0] + '"' + (o[0] === val ? ' selected' : '') + '>' + o[1] + '</option>'; }).join('');
      return '<select id="' + id + '" data-key="' + field.key + '">' + opts + '</select>';
    }
    return '<input type="text" id="' + id + '" data-key="' + field.key + '" value="' + esc(val) + '">';
  }
  function openEditPanel(id) {
    var node = findNode(id);
    if (!node) return;
    var widget = WIDGETS[node.type];
    switchSidebarTab('edit');

    // Content tab
    var fields = widget.contentFields(node);
    var contentEl = document.getElementById('pbEditContent');
    contentEl.innerHTML = fields.length
      ? fields.map(function (f) { return '<div class="pb-field"><label>' + esc(f.label) + '</label>' + fieldInputHtml(node, f) + '</div>'; }).join('')
      : '<div class="pb-field"><p class="pb-hint">This element has no content settings — try the Style tab.</p></div>';
    contentEl.querySelectorAll('[data-key]').forEach(function (input) {
      input.addEventListener('input', function () {
        node.content = node.content || {};
        node.content[input.getAttribute('data-key')] = input.value;
        renderCanvas(); renderNavigator();
      });
      input.addEventListener('change', pushHistory);
    });

    // Style tab (generic — same properties for every widget, Phase 1)
    var s = node.styles || {};
    var styleEl = document.getElementById('pbEditStyle');
    styleEl.innerHTML = ''
      + '<div class="pb-field"><label>Text color</label><div class="pb-color-row"><input type="color" data-skey="color" value="' + (s.color || '#101828') + '"><input type="text" data-skey="color" value="' + esc(s.color || '') + '"></div></div>'
      + '<div class="pb-field"><label>Background</label><div class="pb-color-row"><input type="color" data-skey="background" value="' + (s.background || '#ffffff') + '"><input type="text" data-skey="background" value="' + esc(s.background || '') + '"></div></div>'
      + '<div class="pb-field-row"><div class="pb-field"><label>Font size</label><input type="text" data-skey="fontSize" value="' + esc(s.fontSize || '') + '"></div>'
      + '<div class="pb-field"><label>Font weight</label><select data-skey="fontWeight"><option value="">Default</option>' + ['400', '600', '700', '800'].map(function (w) { return '<option' + (s.fontWeight === w ? ' selected' : '') + '>' + w + '</option>'; }).join('') + '</select></div></div>'
      + '<div class="pb-field"><label>Text align</label><select data-skey="textAlign"><option value="">Default</option>' + ['left', 'center', 'right'].map(function (a) { return '<option value="' + a + '"' + (s.textAlign === a ? ' selected' : '') + '>' + a + '</option>'; }).join('') + '</select></div>'
      + '<div class="pb-field-row"><div class="pb-field"><label>Padding</label><input type="text" data-skey="padding" placeholder="e.g. 20px" value="' + esc(s.padding || '') + '"></div>'
      + '<div class="pb-field"><label>Margin</label><input type="text" data-skey="margin" placeholder="e.g. 0 0 20px" value="' + esc(s.margin || '') + '"></div></div>'
      + '<div class="pb-field"><label>Border radius</label><input type="text" data-skey="borderRadius" value="' + esc(s.borderRadius || '') + '"></div>';
    styleEl.querySelectorAll('[data-skey]').forEach(function (input) {
      input.addEventListener('input', function () {
        node.styles = node.styles || {};
        node.styles[input.getAttribute('data-skey')] = input.value;
        // keep the paired color-picker/text-input for the same property in sync
        styleEl.querySelectorAll('[data-skey="' + input.getAttribute('data-skey') + '"]').forEach(function (other) { if (other !== input) other.value = input.value; });
        renderCanvas();
      });
      input.addEventListener('change', pushHistory);
    });

    // Advanced tab
    var adv = node.advanced || {};
    var advEl = document.getElementById('pbEditAdvanced');
    advEl.innerHTML = ''
      + '<div class="pb-field"><label>CSS class</label><input type="text" data-akey="cssClass" value="' + esc(adv.cssClass || '') + '"></div>'
      + '<div class="pb-field"><label>Element ID</label><input type="text" readonly value="' + esc(node.id) + '"></div>'
      + '<div class="pb-field"><label>Custom CSS (applied to this element)</label><textarea data-skey-css="1" placeholder="e.g. letter-spacing:2px;">' + esc(s.customCss || '') + '</textarea></div>';
    advEl.querySelector('[data-akey="cssClass"]').addEventListener('input', function (e) {
      node.advanced = node.advanced || {};
      node.advanced.cssClass = e.target.value;
      renderCanvas();
    });
    advEl.querySelector('[data-akey="cssClass"]').addEventListener('change', pushHistory);
    advEl.querySelector('[data-skey-css]').addEventListener('input', function (e) {
      node.styles = node.styles || {};
      node.styles.customCss = e.target.value;
      renderCanvas();
    });
    advEl.querySelector('[data-skey-css]').addEventListener('change', pushHistory);
  }

  /* =========================================================================
   * CANVAS INTERACTION: select, inline edit, drag/drop
   * ===================================================================== */
  function nearestElId(target) {
    var el = target.closest('.pb-el');
    return el ? el.getAttribute('data-id') : null;
  }
  function wireCanvasEvents() {
    canvasEl.addEventListener('click', function (e) {
      var id = nearestElId(e.target);
      if (!id) { deselect(); return; }
      e.stopPropagation();
      selectNode(id);
    });
    canvasEl.addEventListener('mouseover', function (e) {
      canvasEl.querySelectorAll('.pb-el.is-hovered').forEach(function (el) { el.classList.remove('is-hovered'); });
      var id = nearestElId(e.target);
      if (id) {
        var el = canvasEl.querySelector('[data-id="' + id + '"]');
        if (el) el.classList.add('is-hovered');
      }
    });
    canvasEl.addEventListener('dblclick', function (e) {
      var field = e.target.closest('[data-field]');
      if (!field) return;
      field.setAttribute('contenteditable', 'true');
      field.focus();
    });
    canvasEl.addEventListener('blur', function (e) {
      var field = e.target.closest && e.target.closest('[data-field]');
      if (!field || field.getAttribute('contenteditable') !== 'true') return;
      field.removeAttribute('contenteditable');
      var id = nearestElId(field);
      var node = findNode(id);
      if (node) {
        node.content = node.content || {};
        node.content[field.getAttribute('data-field')] = field.textContent;
        pushHistory();
        if (state.selectedId === id) openEditPanel(id);
      }
    }, true);

    // --- drag and drop ---
    canvasEl.addEventListener('dragstart', function (e) {
      var el = e.target.closest('.pb-el');
      if (!el) return;
      dragCtx = { kind: 'move', nodeId: el.getAttribute('data-id') };
      e.dataTransfer.effectAllowed = 'move';
      e.dataTransfer.setData('text/plain', el.getAttribute('data-id'));
      setTimeout(function () { el.style.opacity = '.4'; }, 0);
    });
    canvasEl.addEventListener('dragend', function (e) {
      var el = e.target.closest('.pb-el');
      if (el) el.style.opacity = '';
      clearActiveDropzones();
      dragCtx = null;
    });
    canvasEl.addEventListener('dragover', function (e) {
      var dz = e.target.closest('.pb-dropzone');
      if (!dz || !dragCtx) return;
      e.preventDefault();
      clearActiveDropzones();
      dz.classList.add('is-active');
    });
    canvasEl.addEventListener('dragleave', function (e) {
      var dz = e.target.closest('.pb-dropzone');
      if (dz) dz.classList.remove('is-active');
    });
    canvasEl.addEventListener('drop', function (e) {
      var dz = e.target.closest('.pb-dropzone');
      if (!dz || !dragCtx) return;
      e.preventDefault();
      var parentId = dz.getAttribute('data-dz-parent');
      var index = parseInt(dz.getAttribute('data-dz-index'), 10);

      if (dragCtx.kind === 'new') {
        var widget = WIDGETS[dragCtx.widgetType];
        insertNode(widget.create(), parentId, index);
      } else if (dragCtx.kind === 'move') {
        if (dragCtx.nodeId === parentId || isDescendant(dragCtx.nodeId, parentId)) { dragCtx = null; return; } // no dropping into itself
        var removedFrom = findParent(dragCtx.nodeId);
        var movedNode = removeNode(dragCtx.nodeId);
        if (!movedNode) { dragCtx = null; return; }
        // Adjust index if we removed an earlier sibling from the very same parent.
        if (removedFrom && removedFrom.parent.id === parentId && removedFrom.index < index) index--;
        insertNode(movedNode, parentId, index);
      }
      dragCtx = null;
      pushHistory(); renderCanvas(); renderNavigator();
    });
  }
  function clearActiveDropzones() {
    canvasEl.querySelectorAll('.pb-dropzone.is-active').forEach(function (d) { d.classList.remove('is-active'); });
  }

  /* =========================================================================
   * WIDGET PANEL (left) — drag source
   * ===================================================================== */
  function renderWidgetList(filter) {
    var listEl = document.getElementById('pbWidgetList');
    var groups = {};
    WIDGET_ORDER.forEach(function (type) {
      var w = WIDGETS[type];
      if (filter && w.label.toLowerCase().indexOf(filter.toLowerCase()) === -1) return;
      (groups[w.category] = groups[w.category] || []).push(w);
    });
    var html = '';
    Object.keys(groups).forEach(function (cat) {
      html += '<div class="pb-widget-group-title">' + cat + '</div>';
      groups[cat].forEach(function (w) {
        html += '<div class="pb-widget" draggable="true" data-widget-type="' + w.type + '">' + icon(w.icon) + '<span>' + w.label + '</span></div>';
      });
    });
    listEl.innerHTML = html || '<div class="pb-widget-group-title">No matches</div>';
    listEl.querySelectorAll('.pb-widget').forEach(function (el) {
      el.addEventListener('dragstart', function (e) {
        dragCtx = { kind: 'new', widgetType: el.getAttribute('data-widget-type') };
        e.dataTransfer.effectAllowed = 'copy';
        e.dataTransfer.setData('text/plain', dragCtx.widgetType);
      });
      el.addEventListener('dragend', function () { clearActiveDropzones(); dragCtx = null; });
    });
  }

  /* =========================================================================
   * TOP BAR: devices, undo/redo, save/publish, title
   * ===================================================================== */
  function toast(msg, isError) {
    var el = document.getElementById('pbToast');
    el.textContent = msg;
    el.hidden = false;
    el.classList.toggle('is-error', !!isError);
    clearTimeout(el._t);
    el._t = setTimeout(function () { el.hidden = true; }, 2400);
  }

  function save(statusToUse) {
    var payload = new URLSearchParams();
    payload.set('action', 'save');
    payload.set('csrf_token', CSRF);
    payload.set('slug', state.slug);
    payload.set('title', state.title);
    payload.set('status', statusToUse);
    payload.set('data', JSON.stringify(state.root));
    saveStatusEl.textContent = 'Saving…';
    return fetch(API, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: payload.toString() })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res.ok) { toast(res.error || 'Could not save.', true); saveStatusEl.textContent = 'Save failed'; return; }
        state.status = res.status;
        state.dirty = false;
        document.getElementById('pbPageStatus').value = state.status;
        saveStatusEl.textContent = 'Saved ' + new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
      })
      .catch(function () { toast('Network error while saving.', true); saveStatusEl.textContent = 'Save failed'; });
  }

  function wireTopbar() {
    document.querySelectorAll('.pb-device').forEach(function (btn) {
      btn.addEventListener('click', function () {
        document.querySelectorAll('.pb-device').forEach(function (b) { b.classList.remove('is-active'); });
        btn.classList.add('is-active');
        state.device = btn.getAttribute('data-device');
        canvasEl.setAttribute('data-device', state.device);
      });
    });
    document.getElementById('pbUndo').addEventListener('click', undo);
    document.getElementById('pbRedo').addEventListener('click', redo);
    document.getElementById('pbPageTitle').addEventListener('input', function (e) { state.title = e.target.value; });
    document.getElementById('pbPageTitle').addEventListener('change', pushHistory);
    document.getElementById('pbPageStatus').addEventListener('change', function (e) { state.status = e.target.value; pushHistory(); save(state.status); });
    document.getElementById('pbSaveDraft').addEventListener('click', function () { save('draft'); toast('Saved as draft.'); });
    document.getElementById('pbPublish').addEventListener('click', function () { save('published').then(function () { toast('Published.'); }); });

    document.addEventListener('keydown', function (e) {
      var inField = /^(input|textarea|select)$/i.test(e.target.tagName) || e.target.isContentEditable;
      if (inField) return;
      var mod = e.ctrlKey || e.metaKey;
      if (mod && e.key.toLowerCase() === 'z' && !e.shiftKey) { e.preventDefault(); undo(); }
      if (mod && ((e.key.toLowerCase() === 'z' && e.shiftKey) || e.key.toLowerCase() === 'y')) { e.preventDefault(); redo(); }
      if ((e.key === 'Delete' || e.key === 'Backspace') && state.selectedId) { e.preventDefault(); deleteNode(state.selectedId); }
    });

    document.querySelectorAll('.pb-sidebar__tab').forEach(function (tab) {
      tab.addEventListener('click', function () {
        var t = tab.getAttribute('data-tab');
        switchSidebarTab(t);
        if (t === 'pages') loadPagesList();
      });
    });
    document.getElementById('pbEditBack').addEventListener('click', function () { deselect(); });
    document.querySelectorAll('.pb-edit-tab').forEach(function (tab) {
      tab.addEventListener('click', function () {
        document.querySelectorAll('.pb-edit-tab').forEach(function (t) { t.classList.toggle('is-active', t === tab); });
        document.querySelectorAll('.pb-edit-body').forEach(function (b) { b.classList.toggle('is-active', b.getAttribute('data-edit-body') === tab.getAttribute('data-edit-tab')); });
      });
    });
    document.getElementById('pbWidgetSearch').addEventListener('input', function (e) { renderWidgetList(e.target.value); });
  }

  function loadPagesList() {
    var listEl = document.getElementById('pbPagesList');
    if (!listEl) return;
    listEl.innerHTML = '<div class="pb-hint">Loading...</div>';
    fetch(API + '?action=pages')
      .then(function (r) { return r.json(); })
      .then(function (res) {
        var pages = (res.ok && res.pages) ? res.pages : [];
        var rowsHtml = pages.map(function (p) {
          var statusLabel = p.edited ? (p.status === 'published' ? 'Published' : 'Draft saved') : 'Not edited yet';
          var active = p.slug === state.slug ? ' is-active' : '';
          return '<div class="pb-page-row' + active + '">'
            + '<a class="pb-page-row__main" href="?page=' + encodeURIComponent(p.slug) + '">'
            + '<div class="pb-page-row__title">' + esc(p.title) + '</div>'
            + (p.url ? '<div class="pb-page-row__url">' + esc(p.url) + '</div>' : '')
            + '<div class="pb-page-row__status">' + esc(statusLabel) + (p.section_count ? ' - ' + p.section_count + ' sections' : '') + '</div>'
            + '</a>'
            + '<div class="pb-page-row__actions">'
            + '<a class="pb-page-row__btn" href="?page=' + encodeURIComponent(p.slug) + '" title="Edit">Edit</a>'
            + (p.edited ? '<button type="button" class="pb-page-row__btn pb-page-row__btn--danger" data-delete-slug="' + esc(p.slug) + '" title="Delete saved edits">Delete</button>' : '')
            + '</div>'
            + '</div>';
        }).join('');
        listEl.innerHTML = '<button type="button" id="pbCreatePage" class="pb-btn pb-btn--primary pb-create-page-btn">+ Create new page</button>'
          + (rowsHtml || '<div class="pb-hint">No pages found.</div>');
        var createBtn = document.getElementById('pbCreatePage');
        if (createBtn) createBtn.addEventListener('click', function () {
          var name = prompt('New page name (e.g. "Admissions"):');
          if (!name) return;
          var slug = name.toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
          if (!slug) return;
          window.location.href = '?page=' + encodeURIComponent(slug);
        });
        listEl.querySelectorAll('[data-delete-slug]').forEach(function (btn) {
          btn.addEventListener('click', function (e) {
            e.preventDefault();
            var slug = btn.getAttribute('data-delete-slug');
            if (!confirm('Delete saved edits for "' + slug + '"? Known site pages revert to their live layout; custom pages are removed entirely.')) return;
            var payload = new URLSearchParams();
            payload.set('action', 'delete');
            payload.set('slug', slug);
            payload.set('csrf_token', CSRF);
            fetch(API, { method: 'POST', body: payload })
              .then(function (r) { return r.json(); })
              .then(function (res) {
                if (res.ok) { toast('Deleted.'); loadPagesList(); if (slug === state.slug) window.location.reload(); }
                else toast(res.error || 'Could not delete.', true);
              })
              .catch(function () { toast('Network error while deleting.', true); });
          });
        });
      })
      .catch(function () { listEl.innerHTML = '<div class="pb-hint">Failed to load pages.</div>'; });
  }

  /* =========================================================================
   * BOOT
   * ===================================================================== */
  function boot() {
    canvasEl = document.getElementById('pbCanvas');
    navEl = document.getElementById('pbNavigator');
    saveStatusEl = document.getElementById('pbSaveStatus');
    document.getElementById('pbPageSlug').value = state.slug;

    renderWidgetList('');
    wireCanvasEvents();
    wireTopbar();

    fetch(API + '?action=load&slug=' + encodeURIComponent(state.slug))
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res.ok && res.page) {
          state.pageId = res.page.id;
          state.title = res.page.title || 'Untitled page';
          state.status = res.page.status || 'draft';
          state.root = res.page.data && res.page.data.children ? res.page.data : { id: 'root', type: 'root', content: {}, styles: {}, children: [] };
          document.getElementById('pbPageTitle').value = state.title;
          document.getElementById('pbPageStatus').value = state.status;
        }
        renderCanvas();
        renderNavigator();
        history.stack = [snapshot()]; history.index = 0; updateUndoRedoButtons();
        saveStatusEl.textContent = state.pageId ? 'Loaded' : 'New page — not yet saved';
      })
      .catch(function () {
        renderCanvas(); renderNavigator();
        history.stack = [snapshot()]; history.index = 0; updateUndoRedoButtons();
        saveStatusEl.textContent = 'Could not load — starting blank';
      });
  }

  window.PageBuilder = { state: state, WIDGETS: WIDGETS };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
