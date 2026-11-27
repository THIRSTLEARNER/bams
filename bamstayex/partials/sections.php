<?php
$totalBedspaces = array_sum(array_map(static fn (array $room): int => occupancy($room)['total'], $rooms));
$rates = array_values(array_filter(array_map(
    static fn (array $room): ?int => $room['monthly_rate'] > 0 ? (int) $room['monthly_rate'] : null,
    $rooms
)));
$fromRate = $rates === [] ? null : min($rates);
?>
<section id="top" class="hero-section relative isolate overflow-hidden" data-hero-slideshow data-hero-interval="3000" data-hero-autoplay="true" data-hero-accent="#e9bdd0">
    <div class="hero-slideshow absolute inset-0 z-0" aria-hidden="true">
        <img class="hero-slide hero-slide--exterior is-active" src="<?= e(image_url('bamstay-exterior.webp')) ?>" alt="" fetchpriority="high" decoding="async">
        <img class="hero-slide" src="<?= e(image_url('gallery-living-room-seating.webp')) ?>" alt="" decoding="async">
        <img class="hero-slide" src="<?= e(image_url('gallery-hallway.webp')) ?>" alt="" decoding="async">
        <img class="hero-slide" src="<?= e(image_url('gallery-kitchen.webp')) ?>" alt="" decoding="async">
        <img class="hero-slide" src="<?= e(image_url('gallery-balcony.webp')) ?>" alt="" decoding="async">
        <div class="hero-webgl" data-hero-slider></div>
    </div>
    <div class="hero-overlay absolute inset-0 z-[1]" aria-hidden="true"></div>
    <div class="relative z-10 mx-auto flex min-h-[72svh] max-w-7xl items-center px-5 py-20 md:min-h-[calc(100svh-4.6rem)] md:py-24">
        <div data-reveal class="max-w-3xl">
            <p class="hero-headline-line" data-hero-animate>More Than a Room,</p>
            <p class="hero-headline-line hero-headline-accent" data-hero-animate>It's Your Home.</p>
            <p class="hero-copy mt-7 max-w-xl" data-hero-animate>Discover a comfortable and welcoming place to stay at BAMStay, where everyday living feels easy and familiar. Settle into a space made for convenience, comfort, and peace of mind.</p>
            <p class="hero-facts" data-hero-animate>Ladies' dormitory in Nasugbu, Batangas<?php if ($fromRate !== null): ?>, from <?= e(rate_label($fromRate)) ?> a month<?php endif; ?>.</p>
            <div class="mt-6 mb-4 flex flex-wrap gap-3 md:mt-8 md:mb-6" data-hero-animate>
                <a href="#rooms" class="btn-primary">Explore Rooms <?php icon('arrow-right', 'h-4 w-4'); ?></a>
                <a href="register.php?type=inquiry" class="btn-outline hero-outline">Ask a question</a>
            </div>
        </div>
    </div>
</section>

<section id="about" class="bg-cream pb-24 pt-28 md:pt-36">
    <div class="mx-auto max-w-7xl px-5">
        <div class="grid items-center gap-12 md:grid-cols-2" data-reveal>
            <div class="relative order-2 md:order-1">
                <div class="absolute -left-6 -top-6 h-40 w-40 blob bg-primary/15" aria-hidden="true"></div>
                <img src="<?= e(image_url('bamstay-hallway.webp')) ?>" width="1024" height="768" alt="Hallway inside BAMStay" loading="lazy" decoding="async" class="relative aspect-[5/4] w-full rounded-[45%_55%_40%_60%/55%_45%_55%_45%] object-cover shadow-soft">
            </div>
            <div class="order-1 md:order-2">
                <?php section_heading('A Trusted Home', 'for Ladies', null, false); ?>
                <p class="mt-5 text-muted-foreground">BAMStay provides a welcoming living environment for female students and boarders. Our goal is to offer comfortable accommodation, convenient facilities, and a supportive place where residents can focus on their studies and everyday activities.</p>
                <p class="about-facts">
                    <?= e((string) count($rooms)) ?> rooms · <?= e((string) $totalBedspaces) ?> bedspaces<?php if ($fromRate !== null): ?> · from <?= e(rate_label($fromRate)) ?> a month<?php endif; ?>
                </p>
                <p class="about-facts-note">Electricity and water are included in the monthly rate.</p>
            </div>
        </div>

        <div class="about-facilities-section essentials" aria-labelledby="essentials-heading">
            <div class="feature-shifter" data-feature-shifter style="--panel-count: <?= e((string) (count($facilities) + 1)) ?>;">
                <div class="feature-shifter-track">
                    <div class="feature-panel feature-panel--intro">
                        <div class="essentials-intro">
                            <div class="essentials-eyebrow" data-text-slide><span class="essentials-eyebrow-line" aria-hidden="true"></span><span>The feature of our website</span></div>
                            <h2 id="essentials-heading" class="essentials-heading text-5xl text-foreground md:text-6xl" data-text-slide>Everything you need, <em class="text-primary">close to home</em></h2>
                            <p class="essentials-lead" data-text-slide>Daily essentials are already part of life at BAMStay, so you can settle in and focus on what matters.</p>
                        </div>
                    </div>
                    <?php
                    $cardAccents = ['#762a42', '#b4613c', '#c79a3c', '#3f7c6a', '#3c6f9e', '#7a4e8c'];
                    foreach ($facilities as $index => $facility): ?>
                        <article class="feature-panel feature-card" style="--card-accent: <?= e($cardAccents[$index % count($cardAccents)]) ?>;">
                            <span class="essential-index" aria-hidden="true"><?= e(str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT)) ?></span>
                            <div class="feature-card-copy">
                                <h3 class="essential-title"><?= e($facility['title']) ?></h3>
                                <p class="essential-desc"><?= e($facility['description']) ?></p>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</section>

<section id="rooms" class="mx-auto max-w-7xl px-5 py-24" data-reveal>
    <div class="section-head">
        <div class="section-head-copy">
            <?php section_heading('Find Your', 'Space', 'Explore our rooms and discover the bedspace that suits your needs.', false); ?>
        </div>
        <?php if (count($rooms) > 1): ?>
            <div class="carousel-controls">
                <button type="button" data-room-move="-1" aria-label="Show previous rooms" class="carousel-button"><?php icon('chevron-left', 'h-5 w-5'); ?></button>
                <button type="button" data-room-move="1" aria-label="Show next rooms" class="carousel-button"><?php icon('chevron-right', 'h-5 w-5'); ?></button>
            </div>
        <?php endif; ?>
    </div>
    <?php if ($rooms === []): ?>
        <p class="mt-12 rounded-3xl border border-dashed border-border p-10 text-center text-muted-foreground">No rooms are listed right now. Please send us an inquiry.</p>
    <?php else: ?>
        <div id="room-carousel" class="mt-10 flex snap-x snap-mandatory gap-6 overflow-x-auto scroll-smooth px-1 pb-3">
            <?php foreach ($rooms as $room): $counts = occupancy($room); ?>
                <article class="group flex w-[88%] min-w-[88%] shrink-0 snap-start flex-col overflow-hidden rounded-3xl border border-border bg-card shadow-soft sm:w-[calc((100%-1.5rem)/2)] sm:min-w-[calc((100%-1.5rem)/2)] lg:w-[calc((100%-3rem)/3)] lg:min-w-[calc((100%-3rem)/3)]">
                    <div class="relative overflow-hidden">
                        <img src="<?= e(image_url($room['image'])) ?>" alt="<?= e($room['name']) ?>" loading="lazy" decoding="async" width="1024" height="768" class="aspect-[4/3] w-full object-cover">
                    </div>
                    <div class="flex flex-1 flex-col gap-5 p-5">
                        <div>
                            <h3 class="text-3xl"><?= e($room['name']) ?></h3>
                            <p class="mt-1 text-sm text-muted-foreground"><?= e($room['description']) ?></p>
                            <p class="mt-3 font-serif text-2xl text-primary"><?= e(rate_label($room['monthly_rate'])) ?><span class="font-sans text-xs text-muted-foreground"> / bedspace / month</span></p>
                        </div>
                        <div class="availability">
                            <p class="availability-label">
                                <?php if ($counts['available'] > 0): ?>
                                    <?= e($counts['available']) ?> of <?= e($counts['total']) ?> bedspaces available
                                <?php else: ?>
                                    All <?= e($counts['total']) ?> bedspaces are taken
                                <?php endif; ?>
                            </p>
                            <span class="availability-dots" aria-hidden="true">
                                <?php for ($dot = 0; $dot < $counts['total']; $dot++): ?>
                                    <span class="availability-dot<?= $dot < $counts['available'] ? ' is-open' : '' ?>"></span>
                                <?php endfor; ?>
                            </span>
                        </div>
                        <button type="button" data-open-room="<?= e($room['id']) ?>" class="btn-outline room-card-cta mt-auto">View Room Details <?php icon('arrow-right', 'h-4 w-4'); ?></button>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php if ($rooms !== []): ?>
    <section class="mx-auto max-w-7xl px-5" data-reveal>
        <div class="grid overflow-hidden rounded-[2rem] bg-primary-deep text-primary-foreground md:grid-cols-2">
            <div class="flex flex-col items-start justify-center gap-6 p-7 sm:p-9 md:p-10">
                <div>
                    <h2 class="max-w-md font-serif text-3xl leading-tight md:text-4xl">Take a little peek inside BAMStay, your cozy home away from home.</h2>
                    <p class="mt-4 max-w-sm text-sm text-primary-foreground/80">The living room and kitchen are shared by every resident.</p>
                </div>
                <a href="#gallery" class="btn-light">See the gallery <?php icon('arrow-right', 'h-4 w-4'); ?></a>
            </div>
            <div class="tour-video">
                <video
                    class="tour-video__media"
                    poster="<?= e(image_url('gallery-living-room-seating.webp')) ?>"
                    autoplay
                    muted
                    loop
                    playsinline
                    controls
                    preload="metadata"
                    aria-label="Video tour of the BAMStay living room and kitchen"
                >
                    <source src="<?= e('assets/videos/bamstay-tour.mp4') ?>" type="video/mp4">
                    Your browser does not support HTML video. <a href="<?= e('assets/videos/bamstay-tour.mp4') ?>">Download the BAMStay tour</a>.
                </video>
            </div>
        </div>
    </section>
<?php endif; ?>

<section id="gallery" class="mx-auto max-w-7xl px-5 py-24" data-reveal>
    <div class="section-head">
        <div class="section-head-copy">
            <?php section_heading('Take a Look', 'Around BAMStay', 'A glimpse of the spaces that make BAMStay feel like home.', false); ?>
        </div>
    </div>
    <?php if ($gallery !== []):
        // Mix the gallery photos with room photos, repeat them, then shuffle so
        // every visit shows a different drifting arrangement.
        $galleryPool = array_map(static fn (array $item): string => $item['src'], $gallery);
        foreach ($rooms as $room) {
            $galleryPool[] = $room['image'];
        }
        $wallImages = [];
        for ($round = 0; $round < 2; $round++) {
            foreach ($galleryPool as $src) {
                $wallImages[] = ['image' => image_url($src)];
            }
        }
        // Fixed order (no shuffle) so the wall stays stable while viewed.
        $galleryDrift = [
            'items' => $wallImages,
            'options' => [
                'columns' => 6, 'tileWidth' => 190, 'tileHeight' => 150, 'gap' => 14,
                'speed' => 38, 'tilt' => 12, 'turn' => -10, 'lift' => 58,
                'dim' => 0.62, 'fade' => 0, 'parallax' => 0.5,
                'overlayColor' => '#2a0f1c'
            ]
        ];
    ?>
        <script type="application/json" id="gallery-drift-data"><?= json_encode($galleryDrift, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
        <div id="gallery-drift-wall" class="drift-wall mt-10 rounded-[2rem]" style="height:540px" role="group" aria-label="Drifting photos of BAMStay"></div>
    <?php endif; ?>
</section>

<?php
$mapQuery = rawurlencode($business['map_query']);
$mapEmbedQuery = rawurlencode($business['map_embed_query']);
?>
<section id="location" class="relative isolate overflow-hidden bg-gradient-to-br from-cream via-background to-secondary/50 py-24" data-reveal>
    <div class="pointer-events-none absolute -right-24 -top-28 -z-10 h-80 w-80 rounded-full bg-primary/10 blur-3xl" aria-hidden="true"></div>
    <div class="pointer-events-none absolute -bottom-36 -left-24 -z-10 h-96 w-96 rounded-full bg-secondary blur-3xl" aria-hidden="true"></div>
    <div class="mx-auto max-w-7xl px-5">
        <div class="mb-12 max-w-2xl">
            <?php section_heading('A Cozy Stay,', 'Close to Everything', null, false); ?>
            <p class="mt-4 max-w-xl text-muted-foreground">Find BAMStay in a convenient spot in Nasugbu, with everyday essentials and local destinations nearby.</p>
        </div>
        <div class="grid items-stretch gap-6 lg:grid-cols-[0.85fr_1.15fr]">
            <div class="flex flex-col gap-5">
                <div class="address-card">
                    <div class="absolute -right-8 -top-12 h-44 w-44 rounded-full border border-primary-foreground/15" aria-hidden="true"></div>
                    <div class="absolute -right-1 -top-5 h-32 w-32 rounded-full border border-primary-foreground/10" aria-hidden="true"></div>
                    <div class="relative">
                        <p class="address-card-label">Our address</p>
                        <p class="address-card-value"><?php icon('pin', 'mt-1 h-5 w-5 shrink-0'); ?><span><?= e($business['address']) ?>, <?= e($business['municipality']) ?>, <?= e($business['province']) ?></span></p>
                        <a class="address-card-button" target="_blank" rel="noreferrer" href="https://www.google.com/maps/dir/?api=1&amp;destination=<?= e($mapQuery) ?>"><?php icon('navigation', 'h-4 w-4'); ?> Get directions</a>
                    </div>
                </div>
                <div class="rounded-[2rem] border border-border/70 bg-card/90 p-6 shadow-soft sm:p-7">
                    <div class="mb-5 flex items-end justify-between gap-3">
                        <h3 class="font-serif text-2xl">Around the neighborhood</h3>
                        <?php icon('pin', 'mb-1 h-5 w-5 text-primary/60'); ?>
                    </div>
                    <ul class="landmark-list grid gap-3 sm:grid-cols-2">
                        <?php foreach ($business['landmarks'] as $index => $landmark): ?>
                            <li class="flex min-h-14 items-center gap-3 rounded-2xl bg-cream/80 px-4 py-3 text-sm text-foreground/80">
                                <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-primary/10 text-xs font-semibold text-primary"><?= e(str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT)) ?></span>
                                <?= e($landmark) ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
            <div class="map-panel relative flex flex-col overflow-hidden rounded-[2rem] border border-border/70 shadow-soft sm:min-h-[34rem]">
                <div class="map-fallback" aria-hidden="true">
                    <span class="map-fallback-pin"><?php icon('pin', 'h-5 w-5'); ?></span>
                    <span>Nasugbu, Batangas</span>
                </div>
                <iframe title="Map showing BAMStay in Nasugbu, Batangas" loading="lazy" class="relative min-h-[15rem] w-full flex-1 rounded-[1.5rem] sm:min-h-[30rem]" src="https://maps.google.com/maps?q=<?= e($mapEmbedQuery) ?>&amp;z=16&amp;output=embed"></iframe>
                <a href="https://www.google.com/maps/search/?api=1&amp;query=<?= e($mapQuery) ?>" target="_blank" rel="noreferrer" class="map-caption">BAMStay, Nasugbu, Batangas <span class="map-caption-action">Open in Google Maps <?php icon('arrow-right', 'h-3.5 w-3.5'); ?></span></a>
            </div>
        </div>
    </div>
</section>

<?php if ($announcements !== []): ?>
    <section class="mx-auto max-w-5xl px-5 pb-24">
        <div>
            <?php section_heading('Latest', 'Notices'); ?>
        </div>
        <ul class="mt-10 space-y-4">
            <?php foreach ($announcements as $announcement): ?>
                <li class="rounded-2xl border bg-card p-5">
                    <p class="text-xs uppercase tracking-widest text-muted-foreground"><?= e($announcement['type']) ?> · <?= e($announcement['date']) ?></p>
                    <h3 class="text-xl"><?= e($announcement['title']) ?></h3>
                    <p class="text-sm text-muted-foreground"><?= e($announcement['body']) ?></p>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<section class="mx-auto max-w-7xl px-5 pb-24" data-reveal>
    <div class="grid items-center overflow-hidden rounded-[2rem] bg-primary-deep text-primary-foreground md:grid-cols-[1.2fr_1fr]">
        <div class="p-10 md:p-14">
            <h2 class="text-4xl md:text-5xl">Your Next Chapter <em>Starts Here.</em></h2>
            <p class="mt-4 max-w-md text-primary-foreground/80">Looking for a comfortable place to stay? Explore our rooms, then send your questions and registration details to the BAMStay team.</p>
            <a href="register.php" class="btn-light mt-7">Ask a Question or Register <?php icon('arrow-right', 'h-4 w-4'); ?></a>
        </div>
        <img src="<?= e(image_url('bamstay-exterior.webp')) ?>" width="1024" height="768" alt="BAMStay dormitory exterior" loading="lazy" decoding="async" class="h-full min-h-60 w-full object-cover md:rounded-l-[8rem]">
    </div>
</section>
