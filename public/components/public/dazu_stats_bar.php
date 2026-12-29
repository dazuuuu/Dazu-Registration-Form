<?php /** Stats bar — ported from Dazu-frontend Home.tsx */ ?>
<section class="relative py-16 bg-[#0F172A] overflow-hidden" id="dazu-stats">
  <div class="absolute inset-0 opacity-[0.07] pointer-events-none" aria-hidden="true"
       style="background-image:radial-gradient(circle at 1px 1px, #ffffff 1px, transparent 0); background-size: 24px 24px;"></div>
  <div class="max-w-[1280px] mx-auto px-4 md:px-8 lg:px-12 relative">
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 md:gap-6">
      <?php
      $stats = [
          ['target' => 1200, 'label' => 'Students Trained', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l9-5-9-5-9 5 9 5z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z"/>'],
          ['target' => 14, 'label' => 'Practical Courses', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>'],
          ['target' => 350, 'label' => 'Projects Completed', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>'],
          ['target' => 25, 'label' => 'Industry Mentors', 'icon' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a4 4 0 00-3-3.87M9 20H4v-2a4 4 0 013-3.87m5-5a4 4 0 100-8 4 4 0 000 8zm6 1a4 4 0 00-3.87-3.99M9.87 7.01A4 4 0 005 11"/>'],
      ];
      foreach ($stats as $stat): ?>
        <div class="rounded-2xl bg-white/5 border border-white/10 px-4 py-6 md:py-8 text-center backdrop-blur-sm hover:bg-white/10 transition-colors duration-200">
          <div class="mx-auto mb-3 w-10 h-10 rounded-xl bg-[#15A24A]/15 text-[#2ecc71] flex items-center justify-center">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><?php echo $stat['icon']; ?></svg>
          </div>
          <span class="block text-3xl md:text-4xl font-extrabold text-white">
            <span class="dazu-counter" data-target="<?php echo (int) $stat['target']; ?>">0</span>+
          </span>
          <span class="block mt-1 text-[10px] uppercase tracking-widest font-bold text-slate-400"><?php echo htmlspecialchars($stat['label']); ?></span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<script>
(function(){
  function animateCounter(el){
    var target = parseInt(el.getAttribute('data-target'), 10);
    var start = null, duration = 2000;
    function step(ts){
      if(!start) start = ts;
      var p = Math.min((ts - start) / duration, 1);
      var eased = p * (2 - p);
      el.textContent = Math.floor(eased * target).toLocaleString();
      if(p < 1) requestAnimationFrame(step); else el.textContent = target.toLocaleString();
    }
    requestAnimationFrame(step);
  }
  var obs = new IntersectionObserver(function(entries){
    entries.forEach(function(e){
      if(e.isIntersecting && !e.target.dataset.done){
        e.target.dataset.done = '1';
        animateCounter(e.target);
      }
    });
  }, { threshold: 0.3 });
  document.querySelectorAll('.dazu-counter').forEach(function(el){ obs.observe(el); });
})();
</script>
