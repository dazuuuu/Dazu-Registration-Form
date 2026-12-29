<?php
/** Homepage preview of the latest school gallery uploads. */
if (empty($campusMedia)) {
    return;
}
$galleryUrl = url('gallery/index.php');
?>
<section id="campus-media" aria-labelledby="campus-heading">
  <div class="campus-row">
    <?php foreach ($campusMedia as $item):
        $src = campus_media_url($item['file_path'] ?? '');
        if (!$src) continue;
        $title = trim((string) ($item['title'] ?? '')) ?: 'Campus photo';
    ?>
      <a class="campus-card" href="<?= htmlspecialchars($src) ?>">
        <img src="<?= htmlspecialchars($src) ?>" alt="<?= htmlspecialchars($title) ?>" loading="lazy" draggable="false">
      </a>
    <?php endforeach; ?>
  </div>
  <div class="campus-copy">
    <h2 id="campus-heading">Campus <span>photos</span></h2>
    <a href="<?= htmlspecialchars($galleryUrl) ?>">View gallery &nbsp; →</a>
  </div>
</section>
<dialog id="campus-viewer" aria-label="Campus media preview">
  <form method="dialog"><button aria-label="Close preview">×</button></form>
</dialog>
<style>
#campus-media {
  position: relative;
  background: #fff;
  color: #0f172a;
  overflow: hidden;
  padding: 3rem 0;
}
.campus-row {
  display: flex;
  gap: 12px;
  padding: 1.5rem 3vw;
  overflow-x: auto;
  scroll-snap-type: x proximity;
  scroll-padding-left: 3vw;
}
.campus-card {
  position: relative;
  flex: none;
  width: clamp(220px, 21vw, 380px);
  max-width: 78vw;
  aspect-ratio: 4/5;
  border-radius: 16px;
  overflow: hidden;
  background: #eef2f5;
  box-shadow: -8px 6px 24px #0f172a26;
  scroll-snap-align: start;
  color: white;
  text-decoration: none;
}
.campus-card:focus-visible { outline: 3px solid #15803d; z-index: 1; }
.campus-card img { width: 100%; height: 100%; object-fit: cover; }
.campus-copy { text-align: center; padding: 1rem; }
.campus-copy h2 { font-size: clamp(2rem, 4vw, 4.5rem); line-height: 1.05; letter-spacing: -.045em; font-weight: 600; margin: 1rem 0 2rem; }
.campus-copy h2 span { color: #15803d; }
.campus-copy a { display: inline-block; padding: .8rem 1.5rem; background: #15803d; border-radius: 9px; color: white; text-decoration: none; }
.campus-copy a:hover, .campus-copy a:focus-visible { background: #166534; }
#campus-media.stacking { display: flex; align-items: center; height: 100svh; padding: 0; }
.stacking .campus-row { overflow: visible; width: 100%; }
.stacking .campus-card { width: min(21vw, 48vh); }
.stacking .campus-copy { position: absolute; right: 3%; width: 52%; }
#campus-viewer { margin: auto; border: 0; padding: 0; border-radius: 16px; background: black; }
#campus-viewer::backdrop { background: #000c; }
#campus-viewer :is(img) { display: block; max-width: 90vw; max-height: 85vh; }
#campus-viewer button { position: absolute; z-index: 1; right: 10px; top: 10px; width: 42px; height: 42px; border-radius: 50%; background: #000b; color: white; font-size: 24px; }
</style>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const section = document.getElementById('campus-media');
  const cards = [...section.querySelectorAll('.campus-card')];
  const viewer = document.getElementById('campus-viewer');
  cards.forEach(card => {
    const preview = card.querySelector('img');
    if (!preview || !viewer.showModal) return;
    card.addEventListener('click', event => {
      if (event.ctrlKey || event.metaKey || event.shiftKey) return;
      event.preventDefault();
      const media = preview.cloneNode(false);
      media.loading = 'eager';
      viewer.append(media);
      viewer.showModal();
    });
  });
  viewer.addEventListener('click', event => {
    if (event.target === viewer) viewer.close();
  });
  viewer.addEventListener('close', () => viewer.querySelector('img')?.remove());

  if (!window.gsap || !window.ScrollTrigger || cards.length < 2) return;
  gsap.registerPlugin(ScrollTrigger);
  gsap.matchMedia().add('(min-width: 900px) and (min-height: 520px) and (prefers-reduced-motion: no-preference)', () => {
    section.classList.add('stacking');
    const copy = section.querySelector('.campus-copy');
    // Keep the first card anchored and leave a narrow strip of each covered photo visible.
    const timeline = gsap.timeline({
      defaults: {ease: 'none'},
      scrollTrigger: {
        trigger: section, start: 'top top', end: '+=120%', pin: true,
        scrub: 0.35, invalidateOnRefresh: true
      }
    });
    timeline.to(cards, {
      x: i => cards[0].offsetLeft - cards[i].offsetLeft + i * section.clientWidth * 0.024,
      duration: 1
    }, 0)
    .from(copy, {autoAlpha: 0, y: 28, duration: 0.25}, 0.96);
    return () => section.classList.remove('stacking');
  });
});
</script>
