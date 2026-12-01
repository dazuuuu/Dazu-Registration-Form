/* Self-study code blocks: a Copy button and a language label on every <pre> in a topic's rendered text
   (.ss-doc, used by the student lesson view, the tutor's "Preview as student", and live inside the tutor's
   editor). Decoration elements (the label chip and the Copy button) are inserted as SIBLINGS of the real
   <code> element inside each <pre>, never inside <code> itself, and are never part of what gets saved —
   DazuCodeBlocks.strip() removes them before the editor sends a topic's HTML back to the server. This file
   has no dependency on the editor or the student page; both load it and call DazuCodeBlocks.decorate(). */
(function () {
    'use strict';
    var COMMON = ['JavaScript', 'HTML', 'CSS', 'SQL', 'Python', 'Terminal', 'Plain text'];
    var RECENT_KEY = 'dazu_ss_lang_recent';

    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

    function labelText(raw) {
        var v = (raw || '').trim();
        if (v === '') return 'Code';
        if (v === 'TEXT') return 'TEXT';
        return v;
    }

    function codeEl(pre) { return pre.querySelector(':scope > code') || pre.querySelector('code'); }

    /* ---------------- recent choices (per browser, localStorage) ---------------- */
    function getRecent() {
        try { var v = JSON.parse(localStorage.getItem(RECENT_KEY) || '[]'); return Array.isArray(v) ? v.slice(0, 6) : []; } catch (e) { return []; }
    }
    function pushRecent(name) {
        try {
            var r = getRecent().filter(function (x) { return x.toLowerCase() !== name.toLowerCase(); });
            r.unshift(name);
            localStorage.setItem(RECENT_KEY, JSON.stringify(r.slice(0, 6)));
        } catch (e) { /* storage unavailable: recents just won't persist */ }
    }

    /* ---------------- copy to clipboard, with a fallback for older/restrictive browsers ---------------- */
    function copyText(text) {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            return navigator.clipboard.writeText(text).catch(function () { return legacyCopy(text); });
        }
        return legacyCopy(text);
    }
    function legacyCopy(text) {
        return new Promise(function (resolve, reject) {
            var ta = document.createElement('textarea');
            ta.value = text; ta.setAttribute('readonly', ''); ta.style.position = 'fixed'; ta.style.top = '-9999px'; ta.style.left = '-9999px';
            document.body.appendChild(ta); ta.select(); ta.setSelectionRange(0, text.length);
            var ok = false;
            try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
            document.body.removeChild(ta);
            ok ? resolve() : reject(new Error('copy failed'));
        });
    }
    function flashCopied(btn) {
        var old = btn.textContent;
        btn.textContent = 'Copied'; btn.classList.add('ok');
        setTimeout(function () { btn.textContent = old || 'Copy'; btn.classList.remove('ok'); }, 2000);
    }

    /* ---------------- the language picker (editor only) ---------------- */
    var panel = null;
    function closePanel() { if (panel) { panel.remove(); panel = null; } document.removeEventListener('keydown', onEsc); }
    function onEsc(e) { if (e.key === 'Escape') closePanel(); }

    function openPicker(labelEl, pre) {
        closePanel();
        var mobile = (window.innerWidth || 1200) < 760;
        panel = document.createElement('div');
        panel.className = 'ssc-lpanel' + (mobile ? ' sheet' : '');
        var recent = getRecent();
        function optRow(name) { return '<button type="button" class="ssc-lopt" data-v="' + esc(name) + '">' + esc(name) + '</button>'; }
        panel.innerHTML = (mobile ? '<div class="ssc-lgrab"></div>' : '')
            + '<input type="text" class="ssc-lsearch" placeholder="Search a language…" autocomplete="off">'
            + '<div class="ssc-llist">'
            + (recent.length ? '<div class="ssc-lgroup">Recent</div>' + recent.map(optRow).join('') : '')
            + '<div class="ssc-lgroup">Common</div>' + COMMON.map(optRow).join('')
            + '</div>'
            + '<button type="button" class="ssc-lopt ssc-lother" data-other="1">Other…</button>'
            + '<div class="ssc-lother-box" hidden><input type="text" class="ssc-lotherinput" maxlength="40" placeholder="Type a language name"><button type="button" class="ssc-lotherok">Use this</button></div>';
        document.body.appendChild(panel);

        if (!mobile) {
            var r = labelEl.getBoundingClientRect();
            panel.style.top = (window.scrollY + r.bottom + 6) + 'px';
            panel.style.left = Math.max(8, window.scrollX + r.left) + 'px';
        }

        function choose(name) {
            name = name.trim(); if (name === '') return;
            var stored = name.toLowerCase() === 'plain text' ? 'TEXT' : name;
            pre.setAttribute('data-lang', stored.slice(0, 40));
            labelEl.firstChild.textContent = labelText(stored) + ' ';
            pushRecent(name.toLowerCase() === 'plain text' ? 'Plain text' : name);
            if (typeof pre.dispatchEvent === 'function') pre.dispatchEvent(new Event('ssc-lang-change', { bubbles: true }));
            closePanel();
        }
        panel.addEventListener('click', function (e) {
            var o = e.target.closest('.ssc-lopt[data-v]'); if (o) { choose(o.dataset.v); return; }
            if (e.target.closest('[data-other]')) { panel.querySelector('.ssc-lother-box').hidden = false; panel.querySelector('.ssc-lotherinput').focus(); return; }
            if (e.target.closest('.ssc-lotherok')) { choose(panel.querySelector('.ssc-lotherinput').value); }
        });
        panel.querySelector('.ssc-lotherinput').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); choose(this.value); } });
        var search = panel.querySelector('.ssc-lsearch');
        search.addEventListener('input', function () {
            var q = search.value.trim().toLowerCase();
            panel.querySelectorAll('.ssc-lopt[data-v]').forEach(function (b) { b.hidden = q !== '' && b.dataset.v.toLowerCase().indexOf(q) === -1; });
            panel.querySelectorAll('.ssc-lgroup').forEach(function (g) {
                var any = false, n = g.nextElementSibling;
                while (n && n.classList.contains('ssc-lopt')) { if (!n.hidden) any = true; n = n.nextElementSibling; }
                g.hidden = !any;
            });
        });
        if (!mobile) search.focus();
        document.addEventListener('keydown', onEsc);
        setTimeout(function () {
            document.addEventListener('click', function outside(e) { if (panel && !panel.contains(e.target) && e.target !== labelEl && !labelEl.contains(e.target)) { closePanel(); } document.removeEventListener('click', outside); });
        }, 0);
    }

    /* ---------------- decorate every <pre> inside root ---------------- */
    function decorate(root, opts) {
        opts = opts || {}; var editable = !!opts.editable;
        (root || document).querySelectorAll('pre').forEach(function (pre) {
            if (pre.querySelector(':scope > .ssc-clabel')) {   // already decorated: just refresh editability/label text
                var lbl = pre.querySelector(':scope > .ssc-clabel');
                lbl.classList.toggle('ro', !editable);
                lbl.firstChild.textContent = labelText(pre.getAttribute('data-lang')) + ' ';
                return;
            }
            var code = codeEl(pre); if (!code) return;
            var label = document.createElement('span');
            label.className = 'ssc-clabel' + (editable ? '' : ' ro');
            label.setAttribute('contenteditable', 'false');
            label.innerHTML = esc(labelText(pre.getAttribute('data-lang'))) + ' ' + (editable ? '<i class="fas fa-chevron-down" aria-hidden="true"></i>' : '');
            if (editable) {
                label.setAttribute('role', 'button'); label.setAttribute('tabindex', '0');
                label.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); openPicker(label, pre); });
                label.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openPicker(label, pre); } });
            }
            var btn = document.createElement('button');
            btn.type = 'button'; btn.className = 'ssc-copybtn'; btn.textContent = 'Copy'; btn.setAttribute('contenteditable', 'false'); btn.setAttribute('aria-label', 'Copy code');
            btn.addEventListener('click', function (e) {
                e.preventDefault(); e.stopPropagation();
                copyText(code.textContent || '').then(function () { flashCopied(btn); }).catch(function () { btn.textContent = "Couldn't copy"; setTimeout(function () { btn.textContent = 'Copy'; }, 2000); });
            });
            pre.insertBefore(btn, code);
            pre.insertBefore(label, btn);
        });
    }

    /** Removes every decoration element from a clone of the given HTML string, for saving. Never mutates the live DOM. */
    function strip(html) {
        var tmp = document.createElement('div'); tmp.innerHTML = html || '';
        tmp.querySelectorAll('.ssc-clabel, .ssc-copybtn').forEach(function (el) { el.remove(); });
        return tmp.innerHTML;
    }

    window.DazuCodeBlocks = { decorate: decorate, strip: strip };

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.ss-doc').forEach(function (doc) {
            if (doc.closest('#sscBody')) return;   // the live editor decorates itself (editable mode) via selfstudy-editor.js
            decorate(doc, { editable: false });
        });
    });
})();
