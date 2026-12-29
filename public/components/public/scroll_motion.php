<?php /** Shared dependencies for public page reveals, the photo book and student videos. */ ?>
<script defer src="<?= htmlspecialchars(asset('js/vendor/gsap.min.js')) ?>"></script>
<script defer src="<?= htmlspecialchars(asset('js/vendor/ScrollTrigger.min.js')) ?>"></script>
<script defer src="<?= htmlspecialchars(asset('js/public-scroll.js')) ?>?v=<?= filemtime(__DIR__ . '/../../assets/js/public-scroll.js') ?>"></script>
<style>
[data-dazu-enter] { transition: none !important; }
@media print {
  [data-dazu-enter] { opacity: 1 !important; translate: none !important; scale: none !important; rotate: none !important; clip-path: none !important; }
}
</style>
