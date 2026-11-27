<?php
$navLinks = [
    ['Home', 'top'],
    ['About', 'about'],
    ['Rooms', 'rooms'],
    ['Gallery', 'gallery'],
    ['Location', 'location'],
];
?>
<a href="#main-content" class="skip-link">Skip to main content</a>
<header class="sticky top-0 z-40 border-b border-border/60 bg-background/90 backdrop-blur">
    <nav class="mx-auto flex max-w-7xl items-center justify-between px-5 py-3" aria-label="Main">
        <a href="#top" aria-label="BAMStay home" class="site-logo">
            <img src="<?= e(image_url('logo.webp')) ?>" width="36" height="36" alt="" class="h-9 w-9 rounded-full object-contain">
            <span class="leading-none">
                <span class="block font-serif text-2xl font-semibold text-primary">BAMStay</span>
                <span class="block text-[0.55rem] uppercase tracking-[0.25em] text-muted-foreground">Ladies' Dormitory</span>
            </span>
        </a>
        <ul class="hidden items-center lg:flex jelly-nav" data-jelly-nav data-jelly-swell="0.2" data-jelly-barge="6" data-jelly-shrink="0.05" data-jelly-stagger="22" aria-label="Page sections">
            <?php foreach ($navLinks as [$label, $id]): ?>
                <li class="jelly-nav__chip" data-jelly-chip data-section="<?= e($id) ?>" data-on="false">
                    <a href="#<?= e($id) ?>" class="jelly-nav__link"><?= e($label) ?></a>
                </li>
            <?php endforeach; ?>
        </ul>
        <div class="hidden items-center gap-3 lg:flex">
            <a href="<?= e($business['tenant_login_url']) ?>" class="btn-outline">Login</a>
            <a href="register.php" class="btn-primary">Ask or Register</a>
        </div>
        <button class="site-theme-toggle" type="button" data-theme-toggle aria-label="Switch to dark mode" title="Switch to dark mode" aria-pressed="false">
            <span class="theme-icon-stack">
                <svg class="theme-icon theme-icon-sun" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="3.5"></circle><path d="M12 2v2m0 16v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"></path></svg>
                <svg class="theme-icon theme-icon-moon" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M20.2 15.1A8.5 8.5 0 0 1 8.9 3.8 8.5 8.5 0 1 0 20.2 15.1Z"></path></svg>
            </span>
            <span data-theme-label>Dark mode</span>
        </button>
        <button id="mobile-menu-toggle" class="grid h-11 w-11 place-items-center rounded-full text-primary lg:hidden" type="button" aria-label="Open menu" aria-expanded="false" aria-controls="mobile-menu">
            <?php icon('menu'); ?>
        </button>
    </nav>
    <div id="mobile-menu" class="hidden border-t border-border bg-background px-5 pb-5 lg:hidden">
        <ul class="flex flex-col py-2">
            <?php foreach ($navLinks as [$label, $id]): ?>
                <li><a href="#<?= e($id) ?>" class="block py-3 text-sm uppercase tracking-[0.16em]"><?= e($label) ?></a></li>
            <?php endforeach; ?>
        </ul>
        <div class="flex flex-col gap-2">
            <a href="<?= e($business['tenant_login_url']) ?>" class="btn-outline">Login</a>
            <a href="register.php" class="btn-primary">Ask or Register</a>
        </div>
    </div>
</header>
