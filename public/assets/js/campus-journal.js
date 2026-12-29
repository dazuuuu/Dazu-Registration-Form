(() => {
  const journal = document.querySelector('.journal');
  if (!journal) return;
  journal.querySelector('.journal-options').addEventListener('change', e => e.currentTarget.requestSubmit());
  const album = journal.querySelector('.album');
  if (!album) return;

  const book = album.querySelector('.book');
  const spread = book.querySelector('.spread');
  const leaves = book.querySelector('.leaves');
  const grid = journal.querySelector('#photo-grid');
  const photos = [...grid.querySelectorAll('a')];
  const count = photos.length;
  const viewer = journal.querySelector('.photo-view');
  const browse = album.querySelector('.browse');
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const mobile = matchMedia('(max-width: 720px)');
  const wrap = n => (n % count + count) % count;
  let current = 0;
  let turning = false;

  function photo(index) {
    const image = new Image();
    image.alt = photos[index].querySelector('img').alt;
    image.src = photos[index].href;
    image.draggable = false;
    return image;
  }

  function drawEdges() {
    leaves.replaceChildren();
    const depth = Math.min(mobile.matches ? 4 : 7, count - 1);
    for (let i = depth; i > 0; i--) {
      for (const side of [-1, 1]) {
        const index = wrap(current + side * i);
        const edge = document.createElement('button');
        edge.type = 'button';
        edge.tabIndex = -1;
        const distance = i / depth;
        const scale = 1 - distance * .24;
        const reach = mobile.matches ? 17 : 40;
        edge.style.transform = 'translateX(' + side * distance * (reach + 12) + '%) scale(' + scale + ')';
        edge.append(photos[index].querySelector('img').cloneNode());
        edge.addEventListener('click', () => turn(side * i));
        leaves.append(edge);
      }
    }
  }

  function show(index, image) {
    photos[current].removeAttribute('aria-current');
    current = index;
    photos[current].setAttribute('aria-current', 'true');
    spread.replaceChildren(image);
    album.querySelector('output').textContent = (current + 1) + ' / ' + count;
    drawEdges();
    turning = false;
  }

  function half(image, side) {
    const page = document.createElement('div');
    page.className = 'half ' + side;
    page.setAttribute('aria-hidden', 'true');
    page.append(image.cloneNode());
    return page;
  }

  async function turn(delta) {
    const next = wrap(current + delta);
    if (turning || next === current) return;
    turning = true;
    const incoming = photo(next);
    try {
      await incoming.decode();
    } catch {
      incoming.src = photos[next].querySelector('img').src;
    }
    if (reduced.matches || !window.gsap) return show(next, incoming);

    // The outgoing half swings up to the spine. Its reverse unfolds on the opposite side.
    const forward = delta > 0;
    const start = forward ? 'right' : 'left';
    const end = forward ? 'left' : 'right';
    const angle = forward ? -90 : 90;
    const old = spread.firstElementChild;
    const front = half(old, start);
    const back = half(incoming, end);
    spread.replaceChildren(incoming, half(old, end), front, back);
    gsap.set(back, {rotationY: -angle, visibility: 'hidden'});
    gsap.timeline({onComplete: () => show(next, incoming)})
      .to(front, {rotationY: angle, filter: 'brightness(0.66)', duration: .31, ease: 'power1.in'})
      .set(front, {visibility: 'hidden'})
      .set(back, {visibility: 'visible'})
      .fromTo(back, {filter: 'brightness(0.66)'}, {rotationY: 0, filter: 'brightness(1)', duration: .36, ease: 'power2.out'});
  }

  album.querySelectorAll('[data-step]').forEach(button => {
    button.hidden = count < 2;
    button.addEventListener('click', () => turn(Number(button.dataset.step)));
  });
  const enlarge = album.querySelector('.enlarge');
  enlarge.addEventListener('click', () => {
    viewer.querySelector('img').replaceWith(photo(current));
    if (viewer.showModal) viewer.showModal();
    else viewer.setAttribute('open', '');
  });
  function closePhoto() {
    if (viewer.close) viewer.close();
    else viewer.removeAttribute('open');
  }
  viewer.addEventListener('click', e => { if (e.target === viewer) closePhoto(); });
  viewer.querySelector('form').addEventListener('submit', event => {
    event.preventDefault();
    closePhoto();
  });
  browse.addEventListener('click', () => {
    grid.hidden = !grid.hidden;
    browse.setAttribute('aria-expanded', String(!grid.hidden));
    if (!grid.hidden) photos[current].focus();
  });
  photos.forEach((link, index) => link.addEventListener('click', event => {
    if (event.metaKey || event.ctrlKey || event.shiftKey) return;
    event.preventDefault();
    grid.hidden = true;
    browse.setAttribute('aria-expanded', 'false');
    browse.focus();
    book.scrollIntoView({block: 'center'});
    turn(index - current);
  }));
  document.addEventListener('keydown', event => {
    if (viewer.open || event.target.matches?.('select,input,textarea') || event.altKey || event.metaKey || event.ctrlKey) return;
    if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
      event.preventDefault();
      turn(event.key === 'ArrowRight' ? 1 : -1);
    }
  });
  let origin;
  let swiped = false;
  book.addEventListener('pointerdown', e => {
    swiped = false;
    origin = e.clientX;
  });
  book.addEventListener('pointercancel', () => { origin = null; });
  book.addEventListener('pointerup', e => {
    if (origin == null || Math.abs(e.clientX - origin) < 36) return;
    swiped = true;
    turn(e.clientX < origin ? 1 : -1);
  });
  book.addEventListener('click', event => {
    if (swiped) event.stopImmediatePropagation();
  }, true);
  spread.addEventListener('click', e => {
    if (count === 1) return enlarge.click();
    turn(e.clientX < spread.getBoundingClientRect().left + spread.clientWidth / 2 ? -1 : 1);
  });
  mobile.addEventListener('change', drawEdges);
  show(0, photo(0));
  grid.hidden = true;
  album.hidden = false;
})();
