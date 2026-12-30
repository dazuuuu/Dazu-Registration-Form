(function () {
  'use strict';
  // Only loaded when the page is rendered in edit mode (see dazu_hero.php's $pbEditMode), so this
  // never runs for an ordinary visitor.

  function send(key, value) {
    try { window.parent.postMessage({ source: 'dazu-pb-inline', key: key, value: value }, '*'); } catch (e) {}
  }

  document.querySelectorAll('[data-pb-field]').forEach(function (el) {
    el.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      if (el.getAttribute('contenteditable') === 'true') return;
      el.setAttribute('contenteditable', 'true');
      el.focus();
      var range = document.createRange();
      range.selectNodeContents(el);
      var sel = window.getSelection();
      sel.removeAllRanges();
      sel.addRange(range);
    });
    el.addEventListener('blur', function () {
      el.removeAttribute('contenteditable');
      send(el.getAttribute('data-pb-field'), el.textContent.trim());
    });
    el.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); el.blur(); }
      if (e.key === 'Escape') { el.blur(); }
    });
  });

  function closeColorPopover() {
    document.querySelectorAll('.pb-color-pop').forEach(function (p) { p.remove(); });
  }

  function openColorPopover(el) {
    closeColorPopover();
    var rect = el.getBoundingClientRect();
    var pop = document.createElement('div');
    pop.className = 'pb-color-pop';
    pop.style.cssText = 'position:fixed;z-index:999999;top:' + (rect.bottom + 6) + 'px;left:' + rect.left + 'px;'
      + 'background:#fff;border:1px solid #d7dae0;border-radius:8px;padding:10px;box-shadow:0 8px 24px rgba(0,0,0,.18);'
      + 'display:flex;gap:8px;align-items:center;font-family:sans-serif;font-size:12px;';
    var colorKey = el.getAttribute('data-pb-color-field');
    var sizeKey = el.getAttribute('data-pb-size-field');
    var computed = window.getComputedStyle(el);
    var currentColor = rgbToHex(computed.backgroundColor) || '#15a24a';
    pop.innerHTML = '<input type="color" value="' + currentColor + '" style="width:36px;height:30px;border:0;padding:0;cursor:pointer">'
      + (sizeKey ? '<input type="text" placeholder="1rem" style="width:60px;border:1px solid #d7dae0;border-radius:5px;padding:4px 6px;">' : '')
      + '<button type="button" style="border:0;background:#eee;border-radius:5px;padding:4px 8px;cursor:pointer;">Close</button>';
    document.body.appendChild(pop);
    var colorInput = pop.children[0];
    colorInput.addEventListener('input', function () {
      el.style.background = colorInput.value;
      send(colorKey, colorInput.value);
    });
    if (sizeKey) {
      var sizeInput = pop.children[1];
      sizeInput.addEventListener('input', function () {
        el.style.fontSize = sizeInput.value;
        send(sizeKey, sizeInput.value);
      });
    }
    pop.querySelector('button').addEventListener('click', closeColorPopover);
    setTimeout(function () {
      document.addEventListener('click', function onDoc(ev) {
        if (!pop.contains(ev.target)) { closeColorPopover(); document.removeEventListener('click', onDoc); }
      });
    }, 0);
  }

  function rgbToHex(rgb) {
    var m = rgb.match(/\d+/g);
    if (!m) return null;
    return '#' + m.slice(0, 3).map(function (n) { return ('0' + parseInt(n, 10).toString(16)).slice(-2); }).join('');
  }

  document.querySelectorAll('[data-pb-color-field]').forEach(function (el) {
    el.addEventListener('click', function (e) {
      if (e.target.closest('[data-pb-field]')) return; // the label inside handles its own click
      e.preventDefault();
      e.stopPropagation();
      openColorPopover(el);
    });
  });
})();
