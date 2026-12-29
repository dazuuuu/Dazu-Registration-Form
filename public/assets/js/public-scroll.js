// Load after the homepage has registered its pinned photo stack.
document.addEventListener('DOMContentLoaded', () => {
  if (!window.gsap || !window.ScrollTrigger) return;
  gsap.registerPlugin(ScrollTrigger);

  const selectors = [
    'main :is(h1,h2,h3,article,figure,.card,.card-modern,.vf-card,.product-card,.feedback-card,.rb-mini)',
    'main .grid > :is(div,a,article,li)',
    'main :is(.rounded-2xl,.rounded-3xl,.ab-card,.ab-lead,.ab-btns,.bl-latest)',
    'main .blog-article > :is(p,div,ul,ol,blockquote,h3,pre)',
    'main :is(.box,.note,.ab-eye)', 'main :is(h1,h2,h3) + p',
    '#partners-section > div','#popular-courses .max-w-xl','.journal-videos > figure','#student-videos > p','#newsletter .max-w-2xl',
    '.journal .album','#photo-grid > a','.result-card','.section-block','.benefit-card',
    '.cta-section','footer .grid > div','[data-scroll-reveal]'
  ].join(',');
  const exclude = [
    '#dazu-hero','#campus-media','.pin-spacer','.story-strip','.bl-slide',
    'form','dialog','.modal','[role="dialog"]','[role="tablist"]','[aria-hidden="true"]',
    '[aria-roledescription="carousel"]','.sticky','.fixed','.absolute','[data-no-reveal]'
  ].join(',');

  gsap.matchMedia().add('(prefers-reduced-motion: no-preference)', () => {
    const candidates = [...document.querySelectorAll(selectors)].filter(el =>
      !el.closest(exclude) && !el.querySelector('form,dialog,.sticky,.fixed,#campus-media,.story-strip')
    );
    // Pick a single level per branch. Long articles and grid columns reveal in pieces.
    const selected = new Set();
    for (const el of candidates) {
      // The card's internal button grid belongs to the card reveal.
      if (el.matches('.dazu-course-card')) {
        selected.add(el);
        continue;
      }
      if (el.matches('.grid,.blog-article') ||
          el.querySelector('.grid,article,.blog-article,.ab-card,.product-card,.section-block')) continue;
      if (el.matches('.grid > div') && el.querySelector('.rounded-2xl,.rounded-3xl,h2')) continue;
      let parent = el.parentElement;
      while (parent && !selected.has(parent)) parent = parent.parentElement;
      if (!parent) selected.add(el);
    }

    const hero = document.querySelector('#dazu-hero');
    if (hero && window.scrollY < 40) {
      const panel = hero.querySelector('.dazu-hero__panel:not([hidden])');
      if (panel) {
        const parts = panel.querySelectorAll('.dazu-hero__eyebrow, .dazu-hero__title, .dazu-hero__text, .dazu-hero__ctas, .dazu-hero__foot');
        gsap.from(parts, {
          y: 30, opacity: 0, duration: .55, stagger: .07, ease: 'power3.out',
          clearProps: 'transform,opacity'
        });
        gsap.from(panel.querySelector('.dazu-hero__media'), {
          opacity: 0, scale: .92, y: 24, duration: .65, ease: 'power2.out',
          clearProps: 'transform,opacity'
        });
      }
    }

    // Let the hero recede as the next section comes into view.
    const heroInner = hero?.querySelector('.dazu-hero__inner');
    if (heroInner) {
      gsap.to(heroInner, {
        scale: .84, opacity: .12, yPercent: -8, ease: 'none',
        transformOrigin: '50% 85%',
        scrollTrigger: {trigger: hero, start: 'top top', end: 'bottom 12%', scrub: .3}
      });
    }

    // Animate independent transform properties to preserve card hover effects.
    const original = new Map();
    function clear(el) {
      if (!el.hasAttribute('data-dazu-enter')) return;
      Object.assign(el.style, original.get(el));
      el.removeAttribute('data-dazu-enter');
    }
    const reset = () => selected.forEach(clear);
    ScrollTrigger.addEventListener('refreshInit', reset);

    for (const el of selected) {
      const {opacity, translate, scale, rotate, clipPath} = el.style;
      original.set(el, {opacity, translate, scale, rotate, clipPath});
      const heading = el.matches('h1,h2,h3,#popular-courses .max-w-xl,#partners-section > div:first-child');
      const card = el.matches('article,.card,.ab-card,.product-card,.rounded-2xl,.rounded-3xl,.grid > *');
      const rect = el.getBoundingClientRect();
      const side = gsap.utils.clamp(-1, 1, (rect.left + rect.width / 2) / innerWidth * 2 - 1);
      const delay = card ? Math.round((side + 1) * 5) : 0;
      const state = {amount: 0};

      function draw() {
        if (state.amount >= .999 || el.matches(':focus-within,:target')) {
          clear(el);
          return;
        }
        const remaining = 1 - state.amount;
        el.setAttribute('data-dazu-enter', '');
        el.style.opacity = state.amount;
        if (heading) {
          el.style.translate = '0 ' + remaining * 28 + 'px';
          el.style.clipPath = 'inset(0 0 ' + remaining * 100 + '% 0)';
        } else if (card) {
          el.style.translate = (-side * remaining * 34) + 'px ' + (remaining * 50) + 'px';
          el.style.scale = 1 - remaining * .1;
          el.style.rotate = (side * remaining * 4) + 'deg';
        } else {
          el.style.translate = '0 ' + remaining * 32 + 'px';
        }
      }

      // Spread the motion over a short stretch of the viewport, finishing well before the
      // element reaches mid-screen — a fast scroll never outruns it and leaves a blank gap.
      const motion = gsap.to(state, {
        amount: 1, paused: true, ease: 'sine.inOut', onUpdate: draw
      });
      ScrollTrigger.create({
        trigger: el,
        start: 'clamp(top ' + (92 - delay) + '%)',
        end: 'clamp(top ' + (74 - delay) + '%)',
        animation: motion,
        scrub: .1,
        onRefresh: trigger => {
          // Always leave content readable on short pages and at the end of the page.
          if (trigger.end - trigger.start <= 1 || !el.getClientRects().length) {
            clear(el);
          } else {
            draw();
          }
        }
      });
    }

    function showFocused(event) {
      const el = event.target.closest('[data-dazu-enter]');
      if (el) clear(el);
    }
    document.addEventListener('focusin', showFocused);
    // Course filters, expanding articles and the thumbnail browser change page height.
    const root = document.querySelector('main') || document.body;
    let height = root.offsetHeight;
    let frame;
    const refresh = () => {
      cancelAnimationFrame(frame);
      frame = requestAnimationFrame(() => ScrollTrigger.refresh());
    };
    const resize = new ResizeObserver(() => {
      if (root.offsetHeight === height) return;
      height = root.offsetHeight;
      refresh();
    });
    resize.observe(root);
    // Swapping categories can replace cards without changing the number of rows.
    const filters = new MutationObserver(refresh);
    root.querySelectorAll('.dazu-course-list-item, .dazu-course-card').forEach(el => {
      filters.observe(el, {attributes: true, attributeFilter: ['class', 'hidden']});
    });
    return () => {
      document.removeEventListener('focusin', showFocused);
      resize.disconnect();
      filters.disconnect();
      cancelAnimationFrame(frame);
      ScrollTrigger.removeEventListener('refreshInit', reset);
      reset();
    };
  });
});
