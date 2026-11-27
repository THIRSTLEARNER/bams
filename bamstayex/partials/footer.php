<?php $footerMapQuery = rawurlencode($business['map_query']); ?>
<footer class="bg-primary-deep text-primary-foreground">
    <div class="mx-auto grid max-w-7xl gap-10 px-5 py-14 md:grid-cols-3">
        <div>
            <a href="#top" class="site-logo site-logo-light" aria-label="BAMStay home">
                <img src="<?= e(image_url('logo.webp')) ?>" width="36" height="36" alt="" class="h-9 w-9 rounded-full object-contain">
                <span class="leading-none">
                    <span class="block font-serif text-2xl font-semibold text-primary-foreground">BAMStay</span>
                    <span class="block text-[0.55rem] uppercase tracking-[0.25em] text-primary-foreground/70">Ladies' Dormitory</span>
                </span>
            </a>
            <p class="mt-4 max-w-xs text-sm text-primary-foreground/70"><?= e($business['tagline']) ?> A safe, welcoming ladies' dormitory and bedspace accommodation.</p>
        </div>
        <div>
            <p class="text-xs uppercase tracking-[0.2em] text-primary-foreground/60">Quick Links</p>
            <ul class="footer-links mt-3">
                <?php foreach ([['Rooms', 'rooms'], ['About', 'about'], ['Gallery', 'gallery'], ['Location', 'location']] as [$label, $id]): ?>
                    <li><a href="#<?= e($id) ?>"><?= e($label) ?></a></li>
                <?php endforeach; ?>
                <li><a href="register.php">Ask or Register</a></li>
                <li><a href="<?= e($business['tenant_login_url']) ?>">Login</a></li>
            </ul>
        </div>
        <div class="text-sm text-primary-foreground/80">
            <p class="text-xs uppercase tracking-[0.2em] text-primary-foreground/60">Visit us</p>
            <p class="mt-4 max-w-xs"><?= e($business['address']) ?><br><?= e($business['municipality']) ?>, <?= e($business['province']) ?></p>
            <ul class="footer-links mt-3">
                <li><a href="https://www.google.com/maps/dir/?api=1&amp;destination=<?= e($footerMapQuery) ?>" target="_blank" rel="noreferrer">Get directions</a></li>
                <li><a href="register.php?type=inquiry">Send an inquiry</a></li>
            </ul>
        </div>
    </div>
    <p class="border-t border-primary-foreground/15 py-5 text-center text-xs text-primary-foreground/60">© <?= date('Y') ?> BAMStay. All rights reserved.</p>
</footer>
