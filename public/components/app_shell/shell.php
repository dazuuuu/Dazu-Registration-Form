<?php
// App shell: desktop sidebar + top bar (this file), and the phone tab bar + "More" sheet (tabs.php).
// Expects $shell = [
//   'portal'   => 'tutor' | 'students'          (PWA portal key, for the bell)
//   'role'     => 'Tutor portal'                 (chip under the logo)
//   'title'    => page title, 'subtitle' => small line under it (optional)
//   'user'     => display name, 'user_sub' => small line under it, 'photo' => avatar URL or null
//   'items'    => [[key, label, icon, href, active(bool), tab(bool: on the phone tab bar), section(optional heading)]...]
//   'menu'     => extra <li> HTML for the avatar dropdown
//   'logout'   => logout URL
//   'hide_nav' => true to show only the bar (e.g. locked portal)
//   'app_title', 'app_hello' => optional phone header ("Dazu Tutor" / "Hi, Jane") shown instead of the page title below 992px
//   'tabs'     => optional phone tab bar, see tabs.php
// ]
require_once __DIR__ . '/../../../app/v1/helpers/brand.php';
$sh = $shell;
$shE = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$shInitials = strtoupper(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', trim((string) $sh['user'])) ?: ['?'], 0, 2))));
$shAvatar = !empty($sh['photo'])
    ? '<img class="as-ava" src="' . $shE($sh['photo']) . '" alt="">'
    : '<span class="as-ava">' . $shE($shInitials ?: '?') . '</span>';
?>
<?php if (empty($sh['hide_nav'])): ?>
<script>(function(){try{if(localStorage.getItem('dazu-sidebar-collapsed')==='1')document.body.classList.add('as-collapsed');}catch(e){}})();</script>
<aside class="as-side d-none d-lg-flex" id="asSide" aria-label="Main navigation">
    <a class="as-logo" href="<?php echo $shE($sh['items'][0][3] ?? '#'); ?>"><img src="<?php echo $shE(brand_url('logo')); ?>" alt="Dazu Training Institute"></a>
    <span class="as-role"><i class="fas fa-circle" style="font-size:.4rem"></i><?php echo $shE($sh['role']); ?></span>
    <nav class="as-nav" id="asNav">
        <?php
        $shTop = []; $shGroups = [];
        foreach ($sh['items'] as $it) {
            if (!empty($it[6])) $shGroups[] = ['label' => $it[6], 'items' => []];
            if (empty($shGroups)) $shTop[] = $it; else $shGroups[count($shGroups) - 1]['items'][] = $it;
        }
        $shLinkHtml = function ($it) use ($shE) {
            return '<a href="' . $shE($it[3]) . '" class="' . (!empty($it[4]) ? 'on' : '') . '"' . (!empty($it[4]) ? ' aria-current="page"' : '') . '>'
                . '<i class="fas ' . $shE($it[2]) . '"></i><span>' . $shE($it[1]) . '</span>'
                . (!empty($it[8]) ? '<span class="ms-auto badge rounded-pill" style="background:var(--g);color:#fff" aria-label="' . (int) $it[8] . ' waiting">' . (int) $it[8] . '</span>' : '')
                . '</a>';
        };
        ?>
        <?php foreach ($shTop as $it) echo $shLinkHtml($it); ?>
        <?php foreach ($shGroups as $gi => $g):
            $gActive = false;
            foreach ($g['items'] as $it) if (!empty($it[4])) $gActive = true;
            $gid = 'asGrp' . $gi;
        ?>
        <div class="as-group<?php echo $gActive ? ' is-active' : ''; ?>">
            <button type="button" class="as-grouptoggle" data-as-group="<?php echo $gid; ?>" aria-expanded="<?php echo $gActive ? 'true' : 'false'; ?>">
                <span><?php echo $shE($g['label']); ?></span>
                <i class="fas fa-chevron-down"></i>
            </button>
            <div class="as-groupbody" id="<?php echo $gid; ?>"<?php echo $gActive ? '' : ' hidden'; ?>>
                <?php foreach ($g['items'] as $it) echo $shLinkHtml($it); ?>
            </div>
        </div>
        <?php endforeach; ?>
    </nav>
    <script>(function () {
        var nav = document.getElementById('asNav');
        if (!nav) return;
        nav.querySelectorAll('.as-grouptoggle').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var body = document.getElementById(btn.getAttribute('data-as-group'));
                var isOpen = btn.getAttribute('aria-expanded') === 'true';
                nav.querySelectorAll('.as-grouptoggle').forEach(function (other) {
                    if (other === btn) return;
                    other.setAttribute('aria-expanded', 'false');
                    var ob = document.getElementById(other.getAttribute('data-as-group'));
                    if (ob) ob.hidden = true;
                });
                btn.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
                if (body) body.hidden = isOpen;
            });
        });
    })();</script>
    <div class="as-me">
        <?php echo $shAvatar; ?>
        <div style="min-width:0"><div class="nm"><?php echo $shE($sh['user']); ?></div><div class="sb"><?php echo $shE($sh['user_sub'] ?? ''); ?></div></div>
        <a href="<?php echo $shE($sh['logout']); ?>" title="Sign out"><i class="fas fa-arrow-right-from-bracket"></i></a>
    </div>
</aside>
<?php endif; ?>

<div class="<?php echo empty($sh['hide_nav']) ? 'as-body' : ''; ?>">
<header class="as-top" id="asTop">
    <a class="as-mark d-lg-none" href="<?php echo $shE($sh['items'][0][3] ?? '#'); ?>"><img src="<?php echo $shE(brand_url('mark')); ?>" alt="Dazu"></a>
    <button type="button" class="as-sidetoggle" id="asSideToggle" aria-controls="asSide" aria-expanded="true" aria-label="Hide sidebar"><i class="fas fa-bars"></i></button>
    <div class="as-title<?php echo !empty($sh['app_title']) ? ' d-none d-lg-block' : ''; ?>">
        <div class="t"><?php echo $shE($sh['title']); ?></div>
        <div class="s"><?php echo $shE($sh['subtitle'] ?? date('l, j F')); ?></div>
    </div>
    <?php if (!empty($sh['app_title'])): ?>
    <div class="as-title as-apptitle d-lg-none">
        <div class="t"><?php echo $shE($sh['app_title']); ?></div>
        <div class="s"><?php echo $shE($sh['app_hello'] ?? ''); ?></div>
    </div>
    <?php endif; ?>
    <div class="as-actions">
        <button type="button" class="as-iconbtn d-none" data-pwa-install title="Install app"><i class="fas fa-download"></i></button>
        <?php $pwaPortal = $sh['portal']; require __DIR__ . '/../pwa/bell.php'; ?>
        <div class="dropdown">
            <button class="as-user" type="button" data-bs-toggle="dropdown" aria-label="Account"><?php echo $shAvatar; ?></button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li class="px-3 py-2"><div class="fw-semibold small"><?php echo $shE($sh['user']); ?></div><div class="text-muted" style="font-size:.75rem"><?php echo $shE($sh['user_sub'] ?? ''); ?></div></li>
                <li><hr class="dropdown-divider"></li>
                <?php echo $sh['menu'] ?? ''; ?>
                <li><a class="dropdown-item d-none" href="#" data-pwa-enable-push><i class="fas fa-bell me-2"></i>Turn on alerts</a></li>
                <li><a class="dropdown-item text-danger" href="<?php echo $shE($sh['logout']); ?>"><i class="fas fa-arrow-right-from-bracket me-2"></i>Sign out</a></li>
            </ul>
        </div>
    </div>
</header>
<script>(function(){
    var btn = document.getElementById('asSideToggle');
    if (!btn) return;
    function sync() { btn.setAttribute('aria-expanded', document.body.classList.contains('as-collapsed') ? 'false' : 'true'); }
    sync();
    btn.addEventListener('click', function () {
        document.body.classList.toggle('as-collapsed');
        try { localStorage.setItem('dazu-sidebar-collapsed', document.body.classList.contains('as-collapsed') ? '1' : '0'); } catch (e) {}
        sync();
    });
})();</script>
