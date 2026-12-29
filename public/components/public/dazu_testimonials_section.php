<?php
/**
 * Testimonials section — video + text, ported from Dazu-frontend Home.tsx
 * Expects $videoTestimonials and $textTestimonials from index.php
 */
$videoTestimonials = $videoTestimonials ?? [];
$textTestimonials = $textTestimonials ?? [];
// Student stories come only from approved video testimonials (Admin → Video Testimonials).
$playable = array_values(array_filter($videoTestimonials, static fn($t) => (bool) testimonial_video_embed_url($t)));

$gradients = [
    'linear-gradient(to bottom right, #10b981, #115e59)',
    'linear-gradient(to bottom right, #2563eb, #312e81)',
    'linear-gradient(to bottom right, #9333ea, #4a044e)',
    'linear-gradient(to bottom right, #f59e0b, #9a3412)',
];
?>
<section class="bg-white" id="testimonials">

    <?php if ($playable): ?>
    <section id="student-videos" aria-labelledby="stories-heading">
      <h2 id="stories-heading">Hear From <span>Our Students</span></h2>
      <p>Meet the students behind the projects and hear what they learned at Dazu.</p>
      <div class="story-strip">
        <?php foreach ($playable as $story):
          $embed = testimonial_video_embed_url($story);
          $youtube = testimonial_youtube_id($story['video_url']);
          $file = !$youtube && ($story['video_provider'] ?? '') !== 'vimeo';
          $preview = $embed;
          if ($youtube) $preview .= '&autoplay=1&mute=1&controls=0&loop=1&playlist=' . $youtube;
          elseif (!$file) $preview .= '&muted=1&loop=1&background=1';
          $poster = $youtube ? testimonial_video_thumb($story) : ($story['thumbnail_url'] ?? '');
        ?>
          <button type="button" class="story-tile" aria-label="Watch <?= htmlspecialchars($story['customer_name'] ?? 'student') ?> with sound"
                  data-kind="<?= $file ? 'video' : 'iframe' ?>" data-preview="<?= htmlspecialchars($preview) ?>"
                  data-source="<?= htmlspecialchars($youtube ? $embed . '&autoplay=1' : $embed) ?>">
            <?php if ($poster): ?>
              <img src="<?= htmlspecialchars($poster) ?>" alt="" loading="lazy">
            <?php elseif ($file): ?>
              <video muted playsinline preload="metadata" src="<?= htmlspecialchars($embed) ?>#t=0.1" aria-hidden="true"></video>
            <?php endif; ?>
          </button>
        <?php endforeach; ?>
      </div>
      <button type="button" class="story-toggle">Pause previews</button>
      <dialog aria-label="Student testimonial"><form method="dialog"><button aria-label="Close video">×</button></form></dialog>
    </section>
    <style>
      #student-videos {background:#fff;text-align:center;padding:clamp(48px,7vw,100px) 0 24px;scroll-margin-top:80px}
      #student-videos h2 {font-size:clamp(2rem,4vw,3.75rem);font-weight:800;letter-spacing:-.047em;color:#0f172a;line-height:1.08;padding:0 18px}
      #student-videos h2 span {color:#15803d}
      #student-videos p {max-width:490px;color:#526176;margin:18px auto 32px;padding:0 20px;line-height:1.6}
      .story-strip {display:flex;overflow-x:auto;gap:16px;align-items:center;position:relative;touch-action:pan-y pinch-zoom}
      .story-strip.moving {display:block;overflow:hidden}
      .story-tile {position:relative;flex:none;width:200px;aspect-ratio:2/3;overflow:hidden;border-radius:clamp(12px,1.4vw,24px);background:#eef2f5;box-shadow:0 6px 20px #16233b12}
      .moving .story-tile {position:absolute;top:50%;left:50%;will-change:transform}
      .story-tile:focus-visible {outline:3px solid #15803d;outline-offset:3px}
      .story-tile :is(img,video,iframe) {position:absolute;inset:0;width:100%;height:100%;object-fit:cover;pointer-events:none;border:none}
      .story-tile iframe {width:267%;left:-83.5%}
      .story-toggle {font-weight:600;font-size:14px;border:1px solid #cbd5e1;border-radius:24px;padding:10px 20px;margin-top:20px;color:#166534}
      #student-videos dialog {position:fixed;margin:auto;padding:0;background:#111;border-radius:18px;overflow:hidden}
      #student-videos dialog :is(video,iframe) {display:block;width:min(92vw,960px);height:min(80svh,620px);object-fit:contain;border:none}
      #student-videos dialog button {position:absolute;right:10px;top:10px;width:42px;height:42px;background:#111c;color:white;font-size:24px;border-radius:50%;z-index:1}
    </style>
    <script defer src="<?= htmlspecialchars(asset('js/student-stories.js')) ?>?v=<?= filemtime(__DIR__.'/../../assets/js/student-stories.js') ?>"></script>
    <?php endif; ?>

    <!-- Text Testimonials -->
    <?php if ($textTestimonials): ?>
      <div class="max-w-[1280px] mx-auto px-4 md:px-8 lg:px-12 py-24 md:py-32">
      <div class="max-w-2xl mx-auto space-y-4 text-center mb-16">
        <span class="text-[#15A24A] text-xs uppercase tracking-widest font-extrabold">Proven Outcomes</span>
        <h2 class="text-3xl md:text-4xl font-extrabold tracking-tight text-slate-950">Student Success Stories</h2>
        <p class="text-slate-500 text-sm font-medium leading-relaxed max-w-lg mx-auto">Read how Dazu Training Institute alumni launched high-growth technology careers through our Nairobi, Thika, and online learning paths.</p>
      </div>

      <div class="max-w-[1120px] mx-auto" id="dazu-text-testimonials">
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
        <?php foreach ($textTestimonials as $i => $t):
            $initials = $t['customer_initial'] ?? testimonial_initials($t['customer_name'] ?? '');
            $role = $t['role'] ?? '';
            $quote = $t['testimonial_text'] ?? '';
        ?>
          <article class="dazu-text-slide bg-slate-50 border border-slate-200 rounded-3xl p-8 md:p-12 text-left relative overflow-hidden <?php echo $i < 2 ? '' : 'hidden'; ?>" data-index="<?php echo $i; ?>">
            <span class="absolute top-8 left-10 text-5xl font-serif text-slate-200/70 select-none">"</span>
            <div class="space-y-8 relative z-10">
              <p class="text-lg md:text-xl text-slate-700 italic font-semibold leading-relaxed pt-8">"<?php echo htmlspecialchars($quote); ?>"</p>
              <div class="flex items-center gap-4 pt-4">
                <div class="h-12 w-12 bg-[#15A24A] rounded-full flex items-center justify-center text-white font-extrabold text-sm tracking-wide"><?php echo htmlspecialchars($initials); ?></div>
                <div>
                  <h4 class="text-base font-bold text-slate-950"><?php echo htmlspecialchars($t['customer_name'] ?? ''); ?></h4>
                  <?php if ($role): ?>
                    <p class="text-xs text-slate-500 font-semibold uppercase tracking-wider mt-0.5"><?php echo htmlspecialchars($role); ?></p>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
        </div>

        <?php if (count($textTestimonials) > 1): ?>
          <div class="flex items-center justify-between mt-8">
            <div class="flex items-center gap-2" id="dazu-text-dots">
              <?php for ($i = 0, $pages = (int) ceil(count($textTestimonials) / 2); $i < $pages; $i++): ?>
                <button type="button" class="dazu-text-dot h-2.5 rounded-full transition-all duration-300 <?php echo $i === 0 ? 'w-8 bg-[#15A24A]' : 'w-2.5 bg-slate-200'; ?>" data-index="<?php echo $i; ?>" aria-label="Go to testimonial <?php echo $i + 1; ?>"></button>
              <?php endfor; ?>
            </div>
            <div class="flex gap-2">
              <button type="button" id="dazu-text-prev" class="p-2.5 border border-slate-200 bg-white hover:bg-slate-50 rounded-lg text-slate-700 transition-colors" aria-label="Previous">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
              </button>
              <button type="button" id="dazu-text-next" class="p-2.5 border border-slate-200 bg-white hover:bg-slate-50 rounded-lg text-slate-700 transition-colors" aria-label="Next">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
              </button>
            </div>
          </div>
        <?php endif; ?>
      </div>
      </div>
    <?php endif; ?>
</section>

<script>
(function(){
  var slides = document.querySelectorAll('.dazu-text-slide');
  var dots = document.querySelectorAll('.dazu-text-dot');
  if(slides.length > 1){
    var cur = 0;
    var perPage = 2;
    var pages = Math.ceil(slides.length / perPage);
    function show(n){
      cur = (n + pages) % pages;
      slides.forEach(function(s,i){
        var page = Math.floor(i / perPage);
        s.classList.toggle('hidden', page !== cur);
      });
      dots.forEach(function(d,i){
        d.classList.toggle('w-8', i === cur); d.classList.toggle('bg-[#15A24A]', i === cur);
        d.classList.toggle('w-2.5', i !== cur); d.classList.toggle('bg-slate-200', i !== cur);
      });
    }
    var prev = document.getElementById('dazu-text-prev');
    var next = document.getElementById('dazu-text-next');
    if(prev) prev.addEventListener('click', function(){ show(cur-1); });
    if(next) next.addEventListener('click', function(){ show(cur+1); });
    dots.forEach(function(d){ d.addEventListener('click', function(){ show(parseInt(d.dataset.index,10)); }); });
    setInterval(function(){ show(cur+1); }, 6000);
  }
})();
</script>
