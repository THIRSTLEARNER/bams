<?php
declare(strict_types=1);

require_once __DIR__ . '/data/site.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/security.php';

bamstay_start_session();
$user = bamstay_require_portal_user();
if ($user['role'] === 'tenant' && !empty($_SESSION['portal_user']['must_change_password'])) {
    header('Location: change_password.php');
    exit;
}   

$roomCards = [];
foreach ($rooms as $room) {
    $roomCards[] = [
        'id' => $room['id'],
        'room_number' => $room['name'],
        'name' => $room['name'],
        'image' => room_image_url($room),
        'description' => $room['description'],
        'features' => $room['features'],
        'rate' => rate_label($room['monthly_rate']),
        'monthlyRate' => $room['monthly_rate'],
        'status' => 'active',
        'beds' => array_map(static fn (array $bed): array => $bed + ['tenantName' => null], $room['bedspaces']),
        'counts' => occupancy($room),
    ];
}
$initialRole = $user['role'];
$initial = mb_strtoupper(mb_substr($user['email'], 0, 1));

// Tenant profile photo (UI avatar), served from private storage via api/profile_photo.php.
$profilePhotoUrl = null;
$profilePhotoFilename = null;
if ($initialRole === 'tenant' && $user['tenant_id'] !== null) {
    try {
        $avatarQuery = bamstay_database()->prepare('SELECT profile_photo_path FROM tenants WHERE id = :id LIMIT 1');
        $avatarQuery->execute([':id' => $user['tenant_id']]);
        $profilePhotoPath = $avatarQuery->fetchColumn();
        if (is_string($profilePhotoPath) && preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D', $profilePhotoPath)) {
            $avatarFile = dirname(__FILE__) . '/private/profile-photos/' . $profilePhotoPath;
            if (is_file($avatarFile) && is_readable($avatarFile)) {
                $profilePhotoUrl = 'api/profile_photo.php?photo=1&v=' . filemtime($avatarFile);
                $profilePhotoFilename = $profilePhotoPath;
            }
        }
    } catch (Throwable $exception) {
        $profilePhotoUrl = null;
    }
}
// Tenant Digital ID card photo (UI flag only), served via api/digital_id_photo.php.
$hasDigitalIdPhoto = false;
if ($initialRole === 'tenant' && $user['tenant_id'] !== null) {
    try {
        $digitalIdPhotoQuery = bamstay_database()->prepare('SELECT digital_id_photo_path FROM tenants WHERE id = :id LIMIT 1');
        $digitalIdPhotoQuery->execute([':id' => $user['tenant_id']]);
        $digitalIdPhotoPath = $digitalIdPhotoQuery->fetchColumn();
        if (is_string($digitalIdPhotoPath) && preg_match('/^[a-f0-9]{32}\.(?:jpg|png|webp)$/D', $digitalIdPhotoPath)) {
            $digitalIdPhotoFile = dirname(__FILE__) . '/private/digital-id-photos/' . $digitalIdPhotoPath;
            $hasDigitalIdPhoto = is_file($digitalIdPhotoFile) && is_readable($digitalIdPhotoFile);
        }
    } catch (Throwable $exception) {
        $hasDigitalIdPhoto = false;
    }
}
$dashboardTailwindPath = __DIR__ . '/assets/css/dashboard-tailwind.css';
$dashboardCssVersion = is_file($dashboardTailwindPath)
    ? filemtime($dashboardTailwindPath)
    : max((int) filemtime(__DIR__ . '/assets/css/dashboard.css'), (int) filemtime(__DIR__ . '/assets/css/portal-theme.css'));
$dormGlassPath = __DIR__ . '/assets/css/dorm-glass.css';
$dormGlassVersion = is_file($dormGlassPath) ? filemtime($dormGlassPath) : $dashboardCssVersion;
$dashboardJsVersion = filemtime(__DIR__ . '/assets/js/dashboard.js');
$gcashQrPath = __DIR__ . '/assets/images/gcash.jpg';
$gcashQrUrl = is_file($gcashQrPath)
    ? image_url('gcash.jpg') . '?v=' . filemtime($gcashQrPath)
    : '';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="BAMStay tenant and admin dashboard.">
    <title>BAMStay Portal â€” Dashboard</title>
    <link rel="icon" href="favicon.svg" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@500;600;700&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script>
        // The dashboard is dark-mode only for both admin and tenant roles.
        document.documentElement.dataset.theme = "dark";
        try {
            localStorage.removeItem("bamstay-theme");
            document.documentElement.dataset.sidebarCollapsed = localStorage.getItem("bamstay-sidebar-collapsed") === "true" ? "true" : "false";
        } catch {
            document.documentElement.dataset.sidebarCollapsed = "false";
        }
        // On phones the sidebar is a slide-in drawer — always show the full nav,
        // never the collapsed icon rail.
        if (window.matchMedia("(max-width: 900px)").matches) {
            document.documentElement.dataset.sidebarCollapsed = "false";
        }
    </script>
    <link rel="stylesheet" href="assets/css/dashboard-tailwind.css?v=<?= e((string) $dashboardCssVersion) ?>">
    <link rel="stylesheet" href="assets/css/dorm-glass.css?v=<?= e((string) $dormGlassVersion) ?>">
    <link rel="stylesheet" href="assets/css/reflective-card.css?v=<?= e((string) filemtime(__DIR__ . '/assets/css/reflective-card.css')) ?>">
</head>
<body id="dorm-portal" class="macos-portal min-h-screen overflow-hidden font-sans antialiased" style="--portal-wallpaper: url('../<?= e(preg_replace('#^assets/#', '', image_url('bamstay-exterior.webp'))) ?>')">
    <div class="portal-scene portal-scene--macos pointer-events-none fixed inset-0" aria-hidden="true"></div>
    <div class="portal-noise pointer-events-none fixed inset-0" aria-hidden="true"></div>
    <div class="macos-desktop relative z-[1] flex min-h-screen items-center justify-center p-7">
        <div class="macos-window flex h-[min(860px,calc(100vh-56px))] w-[min(1280px,100%)] flex-col overflow-hidden rounded-[16px]" role="application" aria-label="BAMStay dashboard window">
            <!-- Painted on the very first frame of every dashboard load (admin or tenant),
                 then dismissed by dashboard.js as soon as the shell is rendered. -->
            <div class="boot-loader" id="boot-loader" role="status" aria-live="polite" aria-label="Opening your BAMStay dashboard">
                <div class="boot-loader__card">
                    <img class="boot-loader__mark" src="favicon.svg" alt="" width="44" height="44">
                    <span class="boot-loader__name">BAMStay</span>
                    <p class="boot-loader__status">Opening your dashboard&#8230;</p>
                    <div class="boot-loader__track" aria-hidden="true"><span class="boot-loader__bar"></span></div>
                </div>
            </div>
            <div class="macos-titlebar grid h-11 shrink-0 grid-cols-[1fr_auto_1fr] items-center px-4">
                <div class="macos-titlebar-left flex items-center gap-2">
                    <div class="macos-traffic flex items-center gap-2" aria-hidden="true">
                        <span class="dot dot-close inline-block h-3 w-3 rounded-full"></span>
                        <span class="dot dot-min inline-block h-3 w-3 rounded-full"></span>
                        <span class="dot dot-max inline-block h-3 w-3 rounded-full"></span>
                    </div>
                    <button class="icon-button mobile-menu inline-flex h-7 w-7 items-center justify-center rounded-lg" type="button" aria-label="Open menu" aria-expanded="false" aria-controls="sidebar" id="menu-toggle">☰</button>
                </div>
                <div class="macos-window-title" id="window-title">BAMStay — <?= $initialRole === 'admin' ? 'Overview' : 'Home' ?></div>
                <div class="macos-titlebar-search flex min-w-0 justify-end">
                    <?php if ($initialRole === 'admin'): ?>
                    <button class="icon-button notification-button global-notification-button inline-flex h-8 w-8 items-center justify-center rounded-lg" type="button" data-action="open-notifications" aria-label="Notifications" title="Notifications">
                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12h4"></path></svg>
                        <span class="notification-count global-bell-count" data-bell-count hidden></span>
                    </button>
                    <?php endif; ?>
                    <button class="quick-search-trigger inline-flex h-8 items-center gap-2 rounded-[9px] px-2.5 text-[12px]" id="quick-search-trigger" type="button" aria-label="Open quick actions" title="Quick actions">
                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-3.5 w-3.5 shrink-0"><circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="1.7"/><path d="M20 20l-3.5-3.5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
                        <span class="quick-search-label">Search</span>
                        <kbd class="quick-search-kbd" id="quick-search-kbd">⌘K</kbd>
                    </button>
                </div>
            </div>
            <div class="portal-shell grid min-h-0 flex-1 grid-cols-[240px_minmax(0,1fr)] bg-transparent" id="portal" data-initial-role="<?= e($initialRole) ?>" data-csrf-token="<?= e(bamstay_csrf_token()) ?>" data-payment-api="api/payments.php" data-tenant-api="api/tenants.php" data-tenant-worksheet-api="api/tenant_worksheet.php" data-registration-requests-api="api/registration_requests.php" data-tenant-portal-api="api/tenant_portal.php" data-tenant-qr-login-api="api/tenant/qr-login" data-digital-id-photo-api="api/digital_id_photo.php" data-digital-id-photo="<?= $hasDigitalIdPhoto ? '1' : '' ?>" data-tenant-profile-photo-api="api/profile_photo.php" data-profile-photo-url="<?= e($profilePhotoUrl ?? '') ?>" data-rooms-api="api/rooms.php" data-room-photo-api="api/room_photo.php" data-property-features-api="api/property_features.php" data-gcash-qr-url="<?= e($gcashQrUrl) ?>">
                <aside class="sidebar relative flex min-h-0 flex-col px-3.5 pb-3.5 pt-[18px]" id="sidebar">
                    <div class="sidebar-brand-row flex items-center justify-between gap-2 px-1.5 pb-3.5">
                        <a class="brand inline-flex items-center gap-2.5" href="index.php" aria-label="BAMStay home">
                            <span class="brand-mark brand-mark--k inline-grid h-7 w-7 place-items-center rounded-[7px]" aria-hidden="true">B</span>
                            <span class="brand-copy"><strong class="block font-serif text-[18px] leading-none font-semibold tracking-[-0.01em]">BAMStay</strong></span>
                        </a>
                        <button class="sidebar-collapse-toggle inline-flex h-7 w-7 items-center justify-center rounded-lg" id="sidebar-collapse-toggle" type="button" aria-label="Collapse sidebar" aria-expanded="true" title="Collapse sidebar">
                            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-4 w-4"><path d="m14.5 5-7 7 7 7M20 5v14" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </button>
                    </div>
                    <nav class="side-nav grid gap-3 overflow-auto px-0.5 pb-2.5 pt-1" id="side-nav" aria-label="Dashboard navigation"></nav>
                    <div class="sidebar-bottom mt-auto grid gap-2 px-1 pt-2">
                        <div class="sidebar-utility-links grid gap-1 pb-2" id="sidebar-utility-links">
                            <div class="account-menu-wrap" id="account-menu-wrap">
                                <button class="side-link sidebar-utility-link account-menu-trigger" id="account-menu-trigger" type="button" aria-haspopup="true" aria-expanded="false" aria-controls="account-menu" data-label="Settings" aria-label="Settings">
                                    <span class="nav-icon">⚙</span>
                                    <span class="side-link-label">Settings</span>
                                </button>
                                <div class="account-menu" id="account-menu" role="menu" hidden>
                                    <div class="account-menu-user">
                                        <span class="avatar inline-flex h-[34px] w-[34px] shrink-0 items-center justify-center overflow-hidden rounded-full" data-avatar-slot data-avatar-initial="<?= e($initial) ?>"><?php if ($profilePhotoUrl !== null): ?><img class="avatar-image h-full w-full object-cover" src="<?= e($profilePhotoUrl) ?>" alt="Your profile photo"><?php else: ?><?= e($initial) ?><?php endif; ?></span>
                                        <span class="account-menu-copy"><strong class="block truncate text-[12px] leading-tight"><?= e($user['email']) ?></strong><small class="block text-[11px] leading-tight"><?= e(ucfirst($initialRole)) ?></small></span>
                                    </div>
                                    <?php if ($initialRole === 'tenant'): ?>
                                    <button class="account-menu-signout" type="button" role="menuitem" data-action="change-profile-photo">Change profile picture</button>
                                    <button class="account-menu-signout" type="button" role="menuitem" data-action="show-qr">Show QR code</button>
                                    <?php endif; ?>
                                    <form method="post" action="logout.php" class="m-0">
                                        <input type="hidden" name="csrf_token" value="<?= e(bamstay_csrf_token()) ?>">
                                        <button class="account-menu-signout" type="submit" role="menuitem">Sign out</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                        <div class="user-mini flex items-center gap-2.5 px-2 pb-0.5 pt-3" title="<?= e($user['email']) ?>"><span class="avatar inline-flex h-[34px] w-[34px] shrink-0 items-center justify-center overflow-hidden rounded-full" id="mini-avatar" data-avatar-slot data-avatar-initial="<?= e($initial) ?>"><?php if ($profilePhotoUrl !== null): ?><img class="avatar-image h-full w-full object-cover" src="<?= e($profilePhotoUrl) ?>" alt="Your profile photo"><?php else: ?><?= e($initial) ?><?php endif; ?></span><span class="user-mini-copy flex min-w-0 flex-1 flex-col gap-0.5"><strong id="mini-name" class="block truncate text-[12px] leading-tight"><?= e($user['email']) ?></strong><small id="mini-role" class="block text-[11px] leading-tight"><?= e(ucfirst($initialRole)) ?></small></span></div>
                    </div>
                </aside>
                <div class="sidebar-overlay" id="sidebar-overlay" hidden aria-hidden="true"></div>
                <div class="workspace flex min-h-0 min-w-0 flex-col bg-transparent">
                    <main class="page-content min-h-0 flex-1 overflow-auto px-5 pb-[22px] pt-2" id="page-content"></main>
                </div>
            </div>
        </div>
    </div>
    <div class="modal-backdrop" id="modal-backdrop" hidden>
        <section class="modal-panel" role="dialog" aria-modal="true" aria-labelledby="modal-title">
            <button type="button" class="modal-close" aria-label="Close dialog">&times;</button>
            <div id="modal-content"></div>
        </section>
    </div>
    <div class="quick-palette-backdrop" id="quick-palette" hidden>
        <div class="quick-palette" role="dialog" aria-modal="true" aria-label="Quick actions">
            <div class="quick-palette-input-row">
                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" class="h-4 w-4 shrink-0"><circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="1.7"/><path d="M20 20l-3.5-3.5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
                <input id="quick-palette-input" type="text" placeholder="Type a command or search pages…" autocomplete="off" spellcheck="false" aria-label="Search commands">
                <kbd class="quick-palette-esc">ESC</kbd>
            </div>
            <div class="quick-palette-list" id="quick-palette-list"></div>
            <div class="quick-palette-foot"><span>↑↓ to navigate</span><span>↵ to select</span><span>esc to close</span></div>
        </div>
    </div>
    <div class="toast" id="toast" role="status" aria-live="polite"></div>
    <script type="application/json" id="room-data"><?= json_encode($roomCards, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
    <script>
    (function () {
      var loader = document.getElementById('boot-loader');
      window.bamstayDismissBootLoader = function () {
        if (!loader || loader.classList.contains('is-done')) return;
        loader.classList.add('is-done');
        loader.setAttribute('aria-hidden', 'true');
        window.setTimeout(function () { loader.hidden = true; }, 320);
      };
      window.addEventListener('error', function () {
        window.bamstayDismissBootLoader();
      });
      // Failsafe: never leave the loader covering the page if the bundle cannot run.
      window.setTimeout(window.bamstayDismissBootLoader, 6000);
    })();
    </script>
    <script src="assets/js/dashboard.js?v=<?= e((string) $dashboardJsVersion) ?>" defer></script>
    <script src="assets/js/reflective-card.js?v=<?= e((string) filemtime(__DIR__ . '/assets/js/reflective-card.js')) ?>" defer></script>
</body>
</html>
