(() => {
  const section = document.querySelector('#student-videos');
  if (!section) return;
  const strip = section.querySelector('.story-strip');
  const toggle = section.querySelector('.story-toggle');
  const viewer = section.querySelector('dialog');
  const originals = [...strip.children];
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  let paused = reduced.matches, visible = false, hovering = false, dragging = false;
  let offset = 0, step, width, span, tiles, dragStart, startOffset, moved;
  const active = new Map();

  function player(tile, preview) {
    const media = document.createElement(tile.dataset.kind);
    if (media.tagName === 'VIDEO') {
      media.playsInline = true;
      media.muted = preview;
      media.loop = preview;
      media.controls = !preview;
      media.autoplay = true;
    } else {
      media.allow = 'autoplay; fullscreen; picture-in-picture';
      media.allowFullscreen = true;
      media.title = tile.getAttribute('aria-label');
    }
    if (preview) {
      media.tabIndex = -1;
      media.setAttribute('aria-hidden', 'true');
    }
    media.src = preview ? tile.dataset.preview : tile.dataset.source;
    return media;
  }

  function preview(tile, play) {
    const media = active.get(tile);
    if (play && !media) {
      const node = player(tile, true);
      active.set(tile, node);
      node.className = 'story-preview';
      tile.append(node);
    } else if (!play && media) {
      if (media.tagName === 'VIDEO') media.pause();
      media.remove();
      active.delete(tile);
    }
  }

  // A shared moving coordinate gives each tile its tilt as it crosses the screen.
  function paint() {
    const playing = visible && !paused && !viewer.open && !document.hidden;
    tiles.forEach((tile, i) => {
      const position = i - offset;
      const units = position - Math.floor(position / tiles.length + .5) * tiles.length;
      const x = units * step;
      const edge = Math.max(-1, Math.min(1, x / (span / 2)));
      const curve = edge * edge;
      const scale = 1 + .22 * curve;
      tile.style.transform = 'translate(-50%,-50%) translateX(' + x + 'px) perspective(' + width * 2.2 +
        'px) rotateY(' + (-edge * 28) + 'deg) scale(' + scale + ')';
      preview(tile, playing && Math.abs(x) < span / 2 + width * .65);
    });
  }

  function layout() {
    span = strip.clientWidth;
    if (!span) return;
    const slots = span < 640 ? 2.45 : span < 1000 ? 4.45 : 6.55;
    // Repeat a short collection only enough to wrap beyond both screen edges.
    const copies = originals.length === 1 ? 1 : Math.ceil((slots + 1.25) / originals.length);
    const target = copies * originals.length;
    while (strip.children.length > target) {
      preview(strip.lastElementChild, false);
      strip.lastElementChild.remove();
    }
    while (strip.children.length < target) {
      const clone = originals[strip.children.length % originals.length].cloneNode(true);
      clone.querySelector('.story-preview')?.remove();
      clone.tabIndex = -1;
      clone.setAttribute('aria-hidden', 'true');
      strip.append(clone);
    }
    tiles = [...strip.children];
    step = span / slots;
    width = Math.min(320, step * .85);
    strip.style.height = Math.ceil(width * 2.16) + 'px';
    tiles.forEach(tile => tile.style.width = width + 'px');
    strip.classList.add('moving');
    paint();
  }

  function tick(time, delta) {
    if (dragging || hovering || strip.querySelector(':focus-visible')) return;
    offset = gsap.utils.wrap(0, tiles.length, offset + Math.min(delta, 60) * .00038);
    paint();
  }
  function sync() {
    toggle.textContent = paused ? 'Play previews' : 'Pause previews';
    if (window.gsap) {
      gsap.ticker.remove(tick);
      if (visible && !document.hidden && !paused && !viewer.open && originals.length > 1) gsap.ticker.add(tick);
    }
    paint();
  }
  layout();
  new ResizeObserver(layout).observe(strip);
  new IntersectionObserver(([entry]) => {
    visible = entry.isIntersecting;
    sync();
  }).observe(strip);
  document.addEventListener('visibilitychange', sync);
  reduced.addEventListener('change', () => { paused = reduced.matches; sync(); });
  toggle.addEventListener('click', () => { paused = !paused; sync(); });
  strip.addEventListener('mouseenter', () => { hovering = true; });
  strip.addEventListener('mouseleave', () => { hovering = false; });
  strip.addEventListener('focusin', event => {
    if (!event.target.matches(':focus-visible')) return;
    offset = tiles.indexOf(event.target);
    paint();
  });
  strip.addEventListener('pointerdown', e => {
    dragging = true;
    moved = false;
    dragStart = e.clientX;
    startOffset = offset;
  });
  strip.addEventListener('pointermove', e => {
    if (!dragging || originals.length < 2 || Math.abs(e.clientX - dragStart) < 6) return;
    moved = true;
    strip.setPointerCapture(e.pointerId);
    offset = startOffset + (dragStart - e.clientX) / step;
    paint();
  });
  for (const event of ['pointerup', 'pointercancel']) {
    window.addEventListener(event, () => { dragging = false; });
  }
  strip.addEventListener('click', e => {
    const tile = e.target.closest('.story-tile');
    if (!tile || (moved && e.detail)) return;
    viewer.showModal();
    sync();
    viewer.append(player(tile, false));
  });
  viewer.addEventListener('click', e => { if (e.target === viewer) viewer.close(); });
  viewer.addEventListener('close', () => {
    viewer.querySelector('iframe,video')?.remove();
    sync();
  });
  sync();
})();
