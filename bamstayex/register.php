<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/notifications.php';
require_once __DIR__ . '/includes/registration_deposits.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/registration_catalog.php';
require_once __DIR__ . '/includes/registration_checkout.php';
require_once __DIR__ . '/includes/registration_submit.php';
require_once __DIR__ . '/data/site.php';
bamstay_start_session();

/** @var list<array{id:string,name:string,image:string,description:string,monthly_rate:?int,bedspaces:list<array{id:string,label:string,status:string,image?:string}>}> $rooms */
$seedRoomsCatalog = isset($rooms) && is_array($rooms) ? $rooms : [];

$form = [
    'request_type' => 'registration',
    'full_name' => '',
    'email' => '',
    'phone' => '',
    'preferred_room' => '',
    'preferred_bedspace' => '',
    'birth_date' => '',
    'gender' => '',
    'religion' => '',
    'permanent_address' => '',
    'school' => '',
    'course' => '',
    'school_year' => '',
    'facebook_account' => '',
    'guardian_name' => '',
    'guardian_birth_date' => '',
    'guardian_phone' => '',
    'guardian_occupation' => '',
    'move_in_date' => '',
    'gcash_account_name' => '',
    'gcash_number' => '',
    'message' => '',
];
$error = '';
$success = false;
$notificationSent = null;
$rulesAgreed = false;
$termsAgreed = false;
$checkout = null;
$checkoutError = '';
$paymentSubmitted = false;
$paymentReferenceInput = '';
$catalogError = '';
$registrationRooms = [];
$catalogIsLive = false;

$catalogResult = bamstay_registration_rooms($seedRoomsCatalog);
$registrationRooms = $catalogResult['rooms'];
$catalogError = $catalogResult['catalogError'];
$catalogIsLive = $catalogResult['catalogIsLive'];

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['application'], $_GET['token'])) {
    $checkoutResult = bamstay_registration_checkout_from_get();
    $checkout = $checkoutResult['checkout'];
    $checkoutError = $checkoutResult['checkoutError'];
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    bamstay_registration_apply_query_prefill($form, $registrationRooms);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['payment_action'] ?? '') === 'submit_deposit_payment') {
    $paymentResult = bamstay_registration_submit_deposit_payment();
    $checkout = $paymentResult['checkout'];
    $checkoutError = $paymentResult['checkoutError'];
    $paymentSubmitted = $paymentResult['paymentSubmitted'];
    $paymentReferenceInput = $paymentResult['paymentReferenceInput'];
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submitResult = bamstay_registration_submit($form, $registrationRooms);
    $error = $submitResult['error'];
    $success = $submitResult['success'];
    $rulesAgreed = $submitResult['rulesAgreed'];
    $termsAgreed = $submitResult['termsAgreed'];
    $notificationSent = $submitResult['notificationSent'];
    if ($submitResult['checkout'] !== null) {
        $checkout = $submitResult['checkout'];
    }
}

$registrationRoomData = array_map(
    static fn (array $room): array => [
        'id' => $room['id'],
        'name' => $room['name'],
        'description' => $room['description'],
        'rate' => '₱' . number_format($room['monthly_rate']),
        'image' => $room['image'],
        'counts' => [
            'total' => count($room['beds']),
            'available' => count(array_filter($room['beds'], static fn (array $bed): bool => $bed['status'] === 'available')),
        ],
        'beds' => array_map(
            static fn (array $bed): array => [
                'id' => $bed['id'],
                'label' => $bed['label'],
                'status' => $bed['status'],
                'image' => $bed['image'],
            ],
            $room['beds']
        ),
    ],
    $registrationRooms
);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Ask a question or request registration — BAMStay Ladies' Dormitory</title>
    <meta name="description" content="Contact BAMStay Ladies' Dormitory and submit your secure room and bedspace registration request.">
    <script>
        try {
            const savedTheme = localStorage.getItem("bamstay-theme");
            document.documentElement.dataset.theme = savedTheme === "dark" || savedTheme === "light"
                ? savedTheme
                : "light";
        } catch {
            document.documentElement.dataset.theme = "light";
        }
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,500;0,600;0,700;1,400;1,500&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        /* ═══════════════════════════════════════════════════════════════
           BAMStay Register — Luxury Dynamic Burgundy Multi-Step Wizard
           ═══════════════════════════════════════════════════════════════ */

        :root,
        :root[data-theme="light"] {
            color-scheme: light;
            --bam-burgundy: #761839;
            --bam-burgundy-deep: #4a0f23;
            --bam-burgundy-light: #9c284e;
            --bam-burgundy-glow: #c44b78;
            --bam-burgundy-soft: #fcf4f7;
            --bam-gold: #c59341;
            --bam-gold-glow: #e8b96c;

            /* Scene Background */
            --bam-scene-bg:
                radial-gradient(ellipse 130% 90% at 15% 10%, rgba(252,238,243,.96) 0%, transparent 60%),
                radial-gradient(ellipse 110% 80% at 85% 90%, rgba(254,244,239,.95) 0%, transparent 55%),
                radial-gradient(ellipse 80% 60% at 50% 50%, rgba(248,225,233,.45) 0%, transparent 65%),
                linear-gradient(135deg, #fffcfd 0%, #faf3f5 40%, #f4e3ea 100%);
            --bam-orb-1: radial-gradient(circle, rgba(226,138,167,.32) 0%, transparent 70%);
            --bam-orb-2: radial-gradient(circle, rgba(247,191,208,.38) 0%, transparent 70%);

            /* Brand */
            --bam-brand-icon-bg: linear-gradient(135deg, #8c1e42 0%, #761839 60%, #4a0f23 100%);
            --bam-brand-icon-stroke: #fff;
            --bam-brand-icon-border: rgba(118,24,57,.18);
            --bam-brand-title: #761839;
            --bam-brand-sub: #7a6e74;

            /* Typography */
            --bam-heading-color: #2b121b;
            --bam-heading-accent: #8c1e42;
            --bam-text-muted: #6f6368;
            --bam-body-text: #282127;

            /* Surfaces & Glass */
            --bam-card-bg: rgba(255,255,255,.93);
            --bam-card-border: rgba(232,218,224,.92);
            --bam-card-shadow: 0 30px 70px -20px rgba(118,24,57,.15), 0 10px 30px -10px rgba(0,0,0,.04), inset 0 1px 0 rgba(255,255,255,.98);

            /* Section Boxes */
            --bam-subcard-bg: rgba(255,255,255,.82);
            --bam-subcard-border: #ebdde3;
            --bam-subcard-shadow: 0 4px 16px rgba(118,24,57,.04);

            /* Inputs */
            --bam-field-label: #4d3a43;
            --bam-input-bg: #ffffff;
            --bam-input-border: #dfd1d7;
            --bam-input-text: #241a20;
            --bam-input-placeholder: #a4979e;
            --bam-input-focus-border: #761839;
            --bam-input-focus-ring: rgba(118,24,57,.16);
            --bam-input-focus-shadow: 0 0 0 4px rgba(118,24,57,.12);

            /* Options / Cards */
            --bam-option-bg: #ffffff;
            --bam-option-border: #e8dee2;
            --bam-option-active-bg: #fdf5f8;
            --bam-option-active-border: #761839;
            --bam-link: #761839;
            --bam-link-hover: #4a0f23;
            --bam-checkbox-accent: #761839;

            /* Stepper */
            --bam-step-dot-bg: #eddde4;
            --bam-step-dot-active: #761839;
            --bam-step-line-bg: #eddde4;
            --bam-step-text: #7a6e74;
            --bam-step-text-active: #761839;

            /* Upload Dropzone */
            --bam-dropzone-bg: rgba(250,243,246,.75);
            --bam-dropzone-border: #d4bec7;
            --bam-dropzone-hover-bg: #fcf1f5;
            --bam-dropzone-hover-border: #761839;
            --bam-dropzone-icon: #761839;

            /* Badges & Trust */
            --bam-badge-bg: rgba(118,24,57,.08);
            --bam-badge-text: #761839;
            --bam-badge-border: rgba(118,24,57,.14);

            /* Buttons */
            --bam-btn-gradient: linear-gradient(135deg, #8c1e42 0%, #761839 50%, #4a0f23 100%);
            --bam-btn-text: #ffffff;
            --bam-btn-shadow: 0 16px 36px -12px rgba(118,24,57,.45);
            --bam-btn-shadow-hover: 0 22px 44px -12px rgba(118,24,57,.55);
            --bam-btn-shimmer: rgba(255,255,255,.32);

            /* Alerts */
            --bam-error-text: #b3261e;
            --bam-error-bg: #fde8e8;
            --bam-error-border: rgba(179,38,30,.25);
            --bam-success-text: #1e5b3a;
            --bam-success-bg: #edf8f1;
            --bam-success-border: #cde7d6;

            /* Theme Toggle Button */
            --bam-theme-btn-bg: rgba(255,255,255,.9);
            --bam-theme-btn-border: rgba(118,24,57,.18);
            --bam-theme-btn-color: #761839;
            --bam-theme-btn-hover-bg: #fae9ef;
            --bam-theme-btn-shadow: 0 4px 16px rgba(118,24,57,.12);
        }

        :root[data-theme="dark"] {
            color-scheme: dark;
            --bam-burgundy: #e28aa7;
            --bam-burgundy-deep: #f7bfd0;
            --bam-burgundy-light: #ea9db8;
            --bam-burgundy-glow: #c44b78;
            --bam-burgundy-soft: rgba(226,138,167,.1);
            --bam-gold: #e8b96c;
            --bam-gold-glow: #f7d598;

            /* Scene Background */
            --bam-scene-bg:
                radial-gradient(ellipse 130% 90% at 15% 10%, #681532 0%, transparent 50%),
                radial-gradient(ellipse 110% 80% at 85% 90%, #420d1e 0%, transparent 50%),
                radial-gradient(ellipse 70% 60% at 50% 50%, #290815 0%, transparent 60%),
                linear-gradient(135deg, #18050c 0%, #290915 35%, #15040a 100%);
            --bam-orb-1: radial-gradient(circle, rgba(196,75,120,.32) 0%, transparent 70%);
            --bam-orb-2: radial-gradient(circle, rgba(169,50,96,.28) 0%, transparent 70%);

            /* Brand */
            --bam-brand-icon-bg: rgba(255,255,255,.12);
            --bam-brand-icon-stroke: #ffffff;
            --bam-brand-icon-border: rgba(255,255,255,.2);
            --bam-brand-title: #f7bfd0;
            --bam-brand-sub: rgba(255,255,255,.65);

            /* Typography */
            --bam-heading-color: #ffffff;
            --bam-heading-accent: #f7bfd0;
            --bam-text-muted: rgba(255,255,255,.72);
            --bam-body-text: #f7f1f4;

            /* Surfaces & Glass */
            --bam-card-bg: rgba(38,14,24,.82);
            --bam-card-border: rgba(226,138,167,.22);
            --bam-card-shadow: 0 32px 70px -20px rgba(0,0,0,.85), inset 0 1px 0 rgba(255,255,255,.08);

            /* Section Boxes */
            --bam-subcard-bg: rgba(24,10,17,.68);
            --bam-subcard-border: rgba(226,138,167,.2);
            --bam-subcard-shadow: 0 4px 16px rgba(0,0,0,.35);

            /* Inputs */
            --bam-field-label: rgba(255,255,255,.82);
            --bam-input-bg: rgba(18,7,12,.78);
            --bam-input-border: rgba(226,138,167,.24);
            --bam-input-text: #ffffff;
            --bam-input-placeholder: rgba(255,255,255,.38);
            --bam-input-focus-border: #e28aa7;
            --bam-input-focus-ring: rgba(226,138,167,.18);
            --bam-input-focus-shadow: 0 0 0 4px rgba(226,138,167,.18);

            /* Options / Cards */
            --bam-option-bg: rgba(24,10,17,.72);
            --bam-option-border: rgba(226,138,167,.22);
            --bam-option-active-bg: rgba(118,24,57,.38);
            --bam-option-active-border: #e28aa7;
            --bam-link: #e28aa7;
            --bam-link-hover: #f7bfd0;
            --bam-checkbox-accent: #e28aa7;

            /* Stepper */
            --bam-step-dot-bg: rgba(255,255,255,.15);
            --bam-step-dot-active: #e28aa7;
            --bam-step-line-bg: rgba(255,255,255,.12);
            --bam-step-text: rgba(255,255,255,.6);
            --bam-step-text-active: #f7bfd0;

            /* Upload Dropzone */
            --bam-dropzone-bg: rgba(24,10,17,.65);
            --bam-dropzone-border: rgba(226,138,167,.3);
            --bam-dropzone-hover-bg: rgba(118,24,57,.3);
            --bam-dropzone-hover-border: #e28aa7;
            --bam-dropzone-icon: #f7bfd0;

            /* Badges & Trust */
            --bam-badge-bg: rgba(226,138,167,.12);
            --bam-badge-text: #f7bfd0;
            --bam-badge-border: rgba(226,138,167,.24);

            /* Buttons */
            --bam-btn-gradient: linear-gradient(135deg, #d87496 0%, #ab5474 50%, #761839 100%);
            --bam-btn-text: #ffffff;
            --bam-btn-shadow: 0 18px 40px -12px rgba(0,0,0,.75);
            --bam-btn-shadow-hover: 0 24px 46px -12px rgba(0,0,0,.85);
            --bam-btn-shimmer: rgba(255,255,255,.24);

            /* Alerts */
            --bam-error-text: #ffd6d1;
            --bam-error-bg: rgba(179,38,30,.28);
            --bam-error-border: rgba(255,180,171,.25);
            --bam-success-text: #c7efd7;
            --bam-success-bg: rgba(21,35,29,.85);
            --bam-success-border: #315240;

            /* Theme Toggle Button */
            --bam-theme-btn-bg: rgba(255,255,255,.1);
            --bam-theme-btn-border: rgba(255,255,255,.2);
            --bam-theme-btn-color: #ffffff;
            --bam-theme-btn-hover-bg: rgba(255,255,255,.18);
            --bam-theme-btn-shadow: 0 4px 16px rgba(0,0,0,.4);
        }

        *,*::before,*::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        [hidden] {
            display: none !important;
        }

        body {
            min-height: 100vh;
            font-family: "Poppins", system-ui, -apple-system, sans-serif;
            font-size: 1rem;
            line-height: 1.6;
            color: var(--bam-body-text);
            -webkit-font-smoothing: antialiased;
            overflow-x: hidden;
            transition: color .3s ease;
        }

        /* ── Dynamic Scene Background ── */
        .login-scene {
            position: fixed; inset: 0; z-index: 0;
            background: var(--bam-scene-bg);
            transition: background .4s ease;
        }
        .login-scene::before, .login-scene::after {
            content: ""; position: absolute; border-radius: 50%;
            filter: blur(80px); opacity: .65;
            animation: orbFloat 14s ease-in-out infinite alternate;
            transition: background .4s ease;
        }
        .login-scene::before {
            width: 650px; height: 650px; top: -18%; left: -12%;
            background: var(--bam-orb-1);
        }
        .login-scene::after {
            width: 550px; height: 550px; bottom: -15%; right: -10%;
            background: var(--bam-orb-2);
            animation-delay: -7s; animation-direction: alternate-reverse;
        }
        @keyframes orbFloat {
            0%{transform:translate(0,0) scale(1)}
            33%{transform:translate(35px,-25px) scale(1.06)}
            66%{transform:translate(-25px,18px) scale(.94)}
            100%{transform:translate(18px,-12px) scale(1.02)}
        }
        .login-noise {
            position: fixed; inset: 0; z-index: 1; opacity: .025; pointer-events: none;
            background-image: url("data:image/svg+xml,%3Csvg viewBox='0 0 256 256' xmlns='http://www.w3.org/2000/svg'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.9' numOctaves='4' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)'/%3E%3C/svg%3E");
            background-repeat: repeat; background-size: 128px;
        }

        /* ── Page Container ── */
        .register-container {
            position: relative; z-index: 2;
            width: 100%; max-width: 54rem;
            margin: 0 auto;
            padding: clamp(1.25rem, 3.5vw, 2.75rem) clamp(1rem, 3vw, 1.75rem) 4rem;
        }

        /* ── Topbar: Brand, Back, and Theme Toggle ── */
        .register-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            margin-bottom: 1.75rem;
        }

        .login-brand {
            display: inline-flex; align-items: center; gap: .85rem;
            text-decoration: none; color: inherit;
            transition: opacity .2s;
        }
        .login-brand:hover { opacity: .92; }
        .login-brand-icon {
            width: 2.85rem; height: 2.85rem;
            display: flex; align-items: center; justify-content: center;
            border-radius: 14px; background: var(--bam-brand-icon-bg);
            backdrop-filter: blur(12px); border: 1px solid var(--bam-brand-icon-border);
            box-shadow: 0 6px 18px rgba(118,24,57,.18);
            transition: transform .3s ease;
            flex-shrink: 0;
        }
        .login-brand:hover .login-brand-icon { transform: rotate(-5deg) scale(1.06); }
        .login-brand-icon svg {
            width: 1.35rem; height: 1.35rem; fill: none;
            stroke: var(--bam-brand-icon-stroke); stroke-width: 1.8;
            stroke-linecap: round; stroke-linejoin: round;
            display: block;
        }
        .login-brand-text { display: flex; flex-direction: column; line-height: 1.1; }
        .login-brand-text strong {
            font-family: "Playfair Display", Georgia, serif;
            font-size: 1.55rem; font-weight: 700; letter-spacing: -.02em;
            color: var(--bam-brand-title); transition: color .3s;
        }
        .login-brand-text small {
            font-size: .58rem; font-weight: 600; letter-spacing: .24em;
            text-transform: uppercase; color: var(--bam-brand-sub); transition: color .3s;
        }

        .register-nav-actions {
            display: flex;
            align-items: center;
            gap: .75rem;
        }

        .register-back-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: .5rem;
            min-height: 2.5rem;
            padding: .45rem 1.1rem .45rem .85rem;
            border-radius: 999px;
            border: 1px solid var(--bam-card-border);
            background: var(--bam-card-bg);
            backdrop-filter: blur(14px);
            color: var(--bam-link);
            font-size: .82rem;
            font-weight: 600;
            line-height: 1;
            text-decoration: none;
            box-shadow: 0 4px 14px rgba(118,24,57,.08);
            transition: all .25s ease;
        }
        .register-back-btn:hover {
            border-color: var(--bam-burgundy);
            transform: translateX(-3px);
            box-shadow: 0 6px 18px rgba(118,24,57,.14);
        }
        .register-back-btn svg {
            width: 1rem; height: 1rem;
            stroke: currentColor; stroke-width: 2.2; fill: none; display: block;
        }

        .login-theme-toggle {
            display: flex; align-items: center; justify-content: center;
            width: 2.5rem; height: 2.5rem;
            border: 1px solid var(--bam-theme-btn-border); border-radius: 50%;
            background: var(--bam-theme-btn-bg); backdrop-filter: blur(14px);
            color: var(--bam-theme-btn-color); box-shadow: var(--bam-theme-btn-shadow);
            cursor: pointer;
            transition: background .25s, transform .25s, border-color .25s, color .25s;
        }
        .login-theme-toggle:hover {
            background: var(--bam-theme-btn-hover-bg);
            transform: rotate(18deg) scale(1.08);
        }
        .login-theme-toggle svg {
            width: 1.15rem; height: 1.15rem; stroke: currentColor; stroke-width: 1.9;
            stroke-linecap: round; stroke-linejoin: round; fill: none; display: block;
        }
        .login-theme-toggle .theme-icon-moon { display: none; }
        .login-theme-toggle[aria-pressed="true"] .theme-icon-sun { display: none; }
        .login-theme-toggle[aria-pressed="true"] .theme-icon-moon { display: block; }

        /* ── Main Registration Card ── */
        .register-card {
            position: relative;
            padding: clamp(1.5rem, 4vw, 2.75rem);
            border-radius: 2rem;
            background: var(--bam-card-bg);
            backdrop-filter: blur(28px); -webkit-backdrop-filter: blur(28px);
            border: 1px solid var(--bam-card-border);
            box-shadow: var(--bam-card-shadow);
            transition: background .35s, border-color .35s, box-shadow .35s;
            overflow: hidden;
        }


        /* ── Interactive Form Stepper with Animated Progress Line ── */
        .register-stepper {
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: relative;
            margin-bottom: 2rem;
            padding: .85rem 1.25rem;
            border-radius: 1.25rem;
            background: var(--bam-subcard-bg);
            border: 1px solid var(--bam-subcard-border);
            border: none;
        }

        /* Animated Progress Line between steps */
        .stepper-progress-track {
            position: absolute; left: 2.5rem; right: 2.5rem; top: 50%;
            height: 4px; background: var(--bam-step-line-bg);
            transform: translateY(-50%); z-index: 0;
            border-radius: 999px;
            overflow: hidden;
        }
        .stepper-progress-fill {
            height: 100%; width: 25%;
            background: linear-gradient(90deg, #761839 0%, #e28aa7 25%, #c59341 50%, #9c284e 75%, #761839 100%);
            background-size: 200% 100%;
            animation: lineGlow 3s linear infinite;
            border-radius: 999px;
            transition: width .45s cubic-bezier(.34, 1.3, .64, 1);
            position: relative;
            box-shadow: 0 0 12px rgba(197, 147, 65, .5);
        }
        @keyframes lineGlow {
            0% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
            100% { background-position: 0% 50%; }
        }

        .stepper-step {
            position: relative; z-index: 1;
            display: flex; align-items: center; gap: .55rem;
            background: var(--bam-subcard-bg);
            padding: 0 .45rem;
            border: none;
            cursor: pointer;
            font: inherit;
            color: inherit;
            border-radius: 999px;
            transition: transform .2s ease;
        }
        .stepper-step:hover {
            transform: translateY(-1px);
        }
        .stepper-num {
            width: 2rem; height: 2rem;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: .8rem; font-weight: 700; line-height: 1; text-align: center;
            background: var(--bam-step-dot-bg); color: var(--bam-step-text);
            transition: all .3s ease;
            box-shadow: 0 2px 6px rgba(0,0,0,.04);
        }
        .stepper-step.is-active .stepper-num {
            background: var(--bam-step-dot-active); color: #fff;
            animation: stepNumPulse 2s ease-in-out infinite;
        }
        @keyframes stepNumPulse {
            0%, 100% { box-shadow: 0 0 0 3px var(--bam-input-focus-ring); transform: scale(1); }
            50% { box-shadow: 0 0 0 7px rgba(118, 24, 57, 0.25); transform: scale(1.08); }
        }
        .stepper-step.is-completed .stepper-num {
            background: #1e5b3a; color: #fff;
            box-shadow: 0 2px 8px rgba(30, 91, 58, .25);
        }
        .stepper-label {
            font-size: .78rem; font-weight: 600; color: var(--bam-step-text);
            transition: color .3s;
        }
        .stepper-step.is-active .stepper-label {
            color: var(--bam-step-text-active);
        }

        /* ── Header Area with Centered Badge ── */
        .register-header {
            margin-bottom: 1.85rem;
            text-align: center;
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        .register-pill-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: .5rem;
            padding: .4rem 1.1rem;
            border-radius: 999px;
            font-size: .75rem;
            font-weight: 600;
            letter-spacing: .05em;
            text-transform: uppercase;
            line-height: 1;
            background: var(--bam-badge-bg);
            color: var(--bam-badge-text);
            border: 1px solid var(--bam-badge-border);
            margin: 0 auto .85rem;
            box-shadow: 0 2px 8px rgba(118,24,57,.06);
        }
        .register-title {
            font-family: "Playfair Display", Georgia, serif;
            font-size: clamp(2.1rem, 4.5vw, 2.9rem); font-weight: 500;
            line-height: 1.15; letter-spacing: -.02em; margin-bottom: .6rem;
            color: var(--bam-heading-color); transition: color .3s;
        }
        .register-title em { font-style: italic; color: var(--bam-heading-accent); font-weight: 600; }
        .register-lead { color: var(--bam-text-muted); font-size: .95rem; line-height: 1.6; max-width: 44rem; margin: 0 auto; }

        /* Trust Badges Strip */
        .register-trust-strip {
            display: flex; flex-wrap: wrap; justify-content: center; gap: .75rem; margin-top: 1.25rem;
        }
        .trust-chip {
            display: inline-flex; align-items: center; justify-content: center; gap: .45rem;
            padding: .35rem .75rem; border-radius: .75rem;
            font-size: .74rem; font-weight: 500; line-height: 1;
            background: var(--bam-subcard-bg); border: 1px solid var(--bam-subcard-border);
            color: var(--bam-body-text);
        }
        .trust-chip svg { width: .95rem; height: .95rem; stroke: var(--bam-burgundy); fill: none; stroke-width: 2; flex-shrink: 0; display: block; }

        /* ── Multi-Step Wizard Panel Animations ── */
        .wizard-step {
            display: none;
            animation: stepFadeIn 0.35s cubic-bezier(0.16, 1, 0.3, 1);
        }
        .wizard-step.is-current {
            display: block;
        }
        @keyframes stepFadeIn {
            0% { opacity: 0; transform: translateY(14px); }
            100% { opacity: 1; transform: translateY(0); }
        }

        /* ── Step 1: Request Type Selector Cards ── */
        .register-type-selector {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.15rem;
            margin: 1.5rem 0 2rem;
            border: 0; padding: 0;
        }
        .register-type-option {
            position: relative;
            display: flex;
            align-items: flex-start;
            gap: 1rem;
            padding: 1.35rem 1.35rem;
            border-radius: 1.35rem;
            border: 1.8px solid var(--bam-option-border);
            background: var(--bam-option-bg);
            cursor: pointer;
            transition: all .25s ease;
            box-shadow: 0 4px 14px rgba(0,0,0,.03);
        }
        .register-type-option:hover {
            border-color: var(--bam-burgundy);
            transform: translateY(-2px);
            box-shadow: 0 8px 22px rgba(118,24,57,.1);
        }
        .register-type-option:has(input:checked) {
            border-color: var(--bam-option-active-border);
            background: var(--bam-option-active-bg);
            box-shadow: 0 8px 24px rgba(118,24,57,.15);
        }
        .register-type-option:has(input:checked)::after {
            content: ""; position: absolute; top: .85rem; right: .85rem;
            width: .7rem; height: .7rem; border-radius: 50%;
            background: var(--bam-burgundy);
            box-shadow: 0 0 0 3px var(--bam-input-focus-ring);
        }
        /* Icon centered in badge box */
        .register-type-icon {
            width: 3.2rem; height: 3.2rem; border-radius: 14px;
            display: flex; align-items: center; justify-content: center; flex-shrink: 0;
            background: var(--bam-badge-bg); color: var(--bam-burgundy);
            transition: transform .25s;
        }
        .register-type-option:hover .register-type-icon {
            transform: scale(1.08);
        }
        .register-type-icon svg {
            width: 1.5rem; height: 1.5rem; stroke: currentColor; stroke-width: 1.9; fill: none; display: block;
        }
        .register-type-option input {
            position: absolute; opacity: 0; pointer-events: none;
        }
        .register-type-content {
            display: flex; flex-direction: column; gap: .2rem;
        }
        .register-type-tag {
            font-size: .68rem; font-weight: 700; text-transform: uppercase; letter-spacing: .06em;
            color: var(--bam-burgundy);
        }
        .register-type-title {
            font-size: 1.05rem; font-weight: 600; color: var(--bam-body-text);
        }
        .register-type-sub {
            font-size: .8rem; color: var(--bam-text-muted); line-height: 1.45;
        }

        /* ── Section Dividers & Headers ── */
        .register-section-header {
            margin: 1.5rem 0 1.25rem;
            padding-bottom: .85rem;
            border-bottom: 1px solid var(--bam-subcard-border);
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        .section-icon-badge {
            width: 2.5rem; height: 2.5rem; border-radius: 12px;
            display: flex; align-items: center; justify-content: center; flex-shrink: 0;
            background: var(--bam-badge-bg); color: var(--bam-burgundy);
            border: 1px solid var(--bam-badge-border);
        }
        .section-icon-badge svg {
            width: 1.25rem; height: 1.25rem; stroke: currentColor; stroke-width: 2; fill: none; display: block;
        }
        .section-header-text h2 {
            font-family: "Playfair Display", Georgia, serif;
            font-size: 1.3rem; font-weight: 600;
            color: var(--bam-heading-color); line-height: 1.25;
        }
        .section-header-text p {
            font-size: .82rem; color: var(--bam-text-muted); margin-top: .2rem; line-height: 1.5;
        }

        /* ── Grid Layout & Field Inputs ── */
        .register-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.15rem 1.25rem;
        }
        .register-field-full {
            grid-column: 1 / -1;
        }

        .register-field {
            display: flex;
            flex-direction: column;
            gap: .45rem;
        }
        .register-field label {
            font-size: .84rem;
            font-weight: 600;
            color: var(--bam-field-label);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .5rem;
        }
        .register-field label span:not(.photo-upload-badge) {
            font-weight: 400;
            font-size: .76rem;
            color: var(--bam-text-muted);
        }
        .register-field label .photo-upload-badge {
            display: inline-flex;
            font-weight: 700;
            font-size: .72rem;
            color: #ffffff;
            -webkit-text-fill-color: #ffffff;
        }

        .register-field input,
        .register-field select,
        .register-field textarea {
            width: 100%;
            min-height: 3.1rem;
            padding: .75rem 1.1rem;
            border-radius: .95rem;
            border: 1.5px solid var(--bam-input-border);
            background: var(--bam-input-bg);
            color: var(--bam-input-text);
            font: inherit;
            font-size: .92rem;
            box-shadow: 0 2px 6px rgba(0,0,0,.02);
            transition: all .25s ease;
        }
        .register-field textarea {
            min-height: 6.5rem;
            resize: vertical;
        }
        .register-field input::placeholder,
        .register-field textarea::placeholder {
            color: var(--bam-input-placeholder);
            opacity: 1;
        }
        .register-field input:focus,
        .register-field select:focus,
        .register-field textarea:focus {
            outline: none;
            border-color: var(--bam-input-focus-border);
            box-shadow: var(--bam-input-focus-shadow);
        }

        /* Invalid field shake */
        @keyframes invalidShake {
            0%, 100% { transform: translateX(0); }
            20%, 60% { transform: translateX(-6px); }
            40%, 80% { transform: translateX(6px); }
        }
        .is-invalid-shake {
            animation: invalidShake 0.4s ease-in-out;
            border-color: var(--bam-error-text) !important;
            box-shadow: 0 0 0 4px var(--bam-error-border) !important;
        }

        .portal-login__field-help {
            font-size: .76rem;
            color: var(--bam-text-muted);
            line-height: 1.45;
        }
        .age-badge {
            display: inline-flex; align-items: center; justify-content: center; gap: .3rem;
            padding: .18rem .55rem; border-radius: 999px;
            font-size: .72rem; font-weight: 600; line-height: 1;
            background: var(--bam-badge-bg); color: var(--bam-burgundy);
        }

        /* ── Catchy Room Preview Showcase ── */
        .register-room-preview {
            grid-column: 1 / -1;
            display: grid;
            grid-template-columns: 280px 1fr;
            border-radius: 1.4rem;
            background: var(--bam-subcard-bg);
            border: 1px solid var(--bam-subcard-border);
            overflow: hidden;
            margin-top: .75rem;
            box-shadow: var(--bam-subcard-shadow);
            transition: transform .3s ease, box-shadow .3s ease;
        }
        .register-room-preview:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 30px rgba(118,24,57,.12);
        }
        .register-room-preview-image {
            position: relative;
            min-height: 200px;
            overflow: hidden;
            background: #111;
        }
        .register-room-preview-image img {
            width: 100%; height: 100%; object-fit: cover;
            display: block;
            transition: transform .4s ease;
        }
        .register-room-preview:hover .register-room-preview-image img {
            transform: scale(1.04);
        }
        .portal-login__room-badge {
            position: absolute; right: .85rem; top: .85rem;
            padding: .35rem .75rem; border-radius: 999px;
            font-size: .74rem; font-weight: 600; line-height: 1;
            display: inline-flex; align-items: center; justify-content: center;
            background: #e8f4eb; color: #1e5b3a;
            box-shadow: 0 4px 12px rgba(0,0,0,.2);
            backdrop-filter: blur(8px);
        }
        .portal-login__room-badge.is-occupied { background: #fde8e8; color: #b3261e; }
        .portal-login__room-badge.is-reserved,
        .portal-login__room-badge.is-maintenance { background: #fef3c7; color: #92400e; }

        .register-room-preview-body {
            padding: 1.35rem 1.6rem;
            display: flex; flex-direction: column; justify-content: space-between; gap: .75rem;
        }
        .register-room-preview-head {
            display: flex; align-items: baseline; justify-content: space-between; gap: 1rem;
        }
        .register-room-preview-head h3 {
            font-family: "Playfair Display", Georgia, serif;
            font-size: 1.3rem; font-weight: 600; color: var(--bam-heading-color);
        }
        .room-rate-badge {
            font-size: .95rem; font-weight: 700; color: var(--bam-burgundy);
            background: var(--bam-badge-bg); padding: .25rem .75rem; border-radius: 999px;
            border: 1px solid var(--bam-badge-border);
            display: inline-flex; align-items: center; justify-content: center; line-height: 1;
        }
        .register-room-preview-body p {
            font-size: .84rem; color: var(--bam-text-muted); line-height: 1.55;
        }
        .bed-selection-guide {
            font-size: .74rem; font-weight: 600; text-transform: uppercase; letter-spacing: .05em;
            color: var(--bam-field-label); margin-top: .4rem; display: block;
        }
        .portal-login__bed-status-list {
            display: flex; flex-wrap: wrap; gap: .5rem; margin-top: .35rem;
        }
        .portal-login__bed-status {
            display: inline-flex; align-items: center; justify-content: center; gap: .4rem;
            padding: .35rem .75rem; border-radius: 999px;
            font-size: .74rem; font-weight: 600; line-height: 1;
            background: #e8f4eb; color: #1e5b3a;
            cursor: pointer; border: 1.5px solid transparent;
            transition: all .2s ease;
        }
        .portal-login__bed-status:hover {
            transform: translateY(-1px);
            border-color: #1e5b3a;
        }
        .portal-login__bed-status.is-selected {
            background: var(--bam-burgundy); color: #fff;
            box-shadow: 0 4px 12px rgba(118,24,57,.3);
        }
        .portal-login__bed-status.is-occupied {
            background: #fde8e8; color: #b3261e; cursor: not-allowed; opacity: .75;
        }
        .portal-login__bed-status.is-reserved {
            background: #fef3c7; color: #92400e; cursor: not-allowed; opacity: .75;
        }
        .bed-dot {
            width: .45rem; height: .45rem; border-radius: 50%; background: currentColor;
            display: inline-block; vertical-align: middle;
        }

        /* ── PHOTO-ONLY UPLOAD DROPZONES (KEY REQUEST) ── */
        .photo-upload-container {
            position: relative;
        }
        .photo-upload-card {
            border: 2px dashed var(--bam-dropzone-border);
            border-radius: 1.35rem;
            background: var(--bam-dropzone-bg);
            padding: 1.85rem 1.35rem;
            text-align: center;
            cursor: pointer;
            position: relative;
            transition: all .25s ease;
            overflow: hidden;
        }
        .photo-upload-card:hover,
        .photo-upload-card.is-dragover {
            border-color: var(--bam-dropzone-hover-border);
            background: var(--bam-dropzone-hover-bg);
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(118,24,57,.12);
        }
        .photo-upload-card.is-dragover {
            border-style: solid;
            background: var(--bam-dropzone-hover-bg);
            box-shadow: 0 0 0 4px var(--bam-input-focus-ring);
        }
        .photo-upload-card input[type="file"] {
            position: absolute; inset: 0; width: 100%; height: 100%;
            opacity: 0; cursor: pointer; z-index: 5;
        }
        .photo-upload-content {
            display: flex; flex-direction: column; align-items: center; justify-content: center; gap: .65rem;
            pointer-events: none;
        }
        .photo-upload-icon {
            width: 3.6rem; height: 3.6rem;
            display: flex; align-items: center; justify-content: center;
            border-radius: 50%;
            background: var(--bam-badge-bg);
            color: var(--bam-dropzone-icon);
            transition: transform .25s ease;
            margin: 0 auto;
        }
        .photo-upload-card:hover .photo-upload-icon,
        .photo-upload-card.is-dragover .photo-upload-icon {
            transform: scale(1.12);
        }
        .photo-upload-icon svg {
            width: 1.75rem; height: 1.75rem; stroke: currentColor; stroke-width: 1.8; fill: none; display: block;
        }
        .photo-upload-title {
            font-size: .98rem; font-weight: 600; color: var(--bam-body-text);
        }
        .photo-upload-badge {
            display: inline-flex; align-items: center; justify-content: center; gap: .35rem;
            padding: .25rem .75rem; border-radius: 999px;
            font-size: .72rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; line-height: 1;
            background: linear-gradient(135deg, var(--bam-burgundy), var(--bam-burgundy-light));
            color: #ffffff;
            box-shadow: 0 2px 8px rgba(118,24,57,.2);
            vertical-align: middle;
        }
        .photo-upload-hint {
            font-size: .78rem; color: var(--bam-text-muted); line-height: 1.45; max-width: 25rem; margin: 0 auto;
        }

        /* Live Photo Thumbnail Previews Gallery */
        .photo-preview-grid {
            display: flex; flex-wrap: wrap; gap: .85rem;
            margin-top: 1rem;
        }
        .photo-preview-thumb {
            position: relative;
            width: 6.2rem; height: 6.2rem;
            border-radius: .95rem;
            overflow: hidden;
            border: 2px solid var(--bam-card-border);
            box-shadow: 0 6px 16px rgba(0,0,0,.12);
            background: #111;
            animation: popIn .3s cubic-bezier(.175, .885, .32, 1.275);
        }
        @keyframes popIn {
            0%{transform:scale(.6);opacity:0}
            100%{transform:scale(1);opacity:1}
        }
        .photo-preview-thumb img {
            width: 100%; height: 100%; object-fit: cover; display: block;
        }
        .thumb-badge {
            position: absolute; bottom: 0; left: 0; right: 0;
            padding: 3px 4px;
            background: linear-gradient(0deg, rgba(0,0,0,.85) 0%, transparent 100%);
            color: #fff;
            font-size: .62rem; font-weight: 600; text-align: center;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
        }
        .thumb-success-tag {
            position: absolute; top: .35rem; left: .35rem;
            width: 1.25rem; height: 1.25rem; border-radius: 50%;
            background: #1e5b3a; color: #fff;
            display: flex; align-items: center; justify-content: center;
            font-size: .7rem; font-weight: 700; line-height: 1;
        }
        .thumb-remove-btn {
            position: absolute; top: .35rem; right: .35rem;
            width: 1.4rem; height: 1.4rem; border-radius: 50%;
            background: rgba(0,0,0,.7); color: #fff; border: 0;
            display: flex; align-items: center; justify-content: center;
            cursor: pointer; font-size: .85rem; line-height: 1;
            transition: background .2s, transform .2s;
        }
        .thumb-remove-btn:hover {
            background: #b3261e; transform: scale(1.15);
        }

        /* ── Consent & Rules Checklist ── */
        .portal-login__consent {
            display: flex; align-items: flex-start; gap: .85rem;
            padding: 1rem 1.15rem; border-radius: 1rem;
            background: var(--bam-subcard-bg);
            border: 1px solid var(--bam-subcard-border);
            cursor: pointer; margin-top: .75rem;
            transition: all .2s ease;
        }
        .portal-login__consent:hover {
            border-color: var(--bam-burgundy);
            transform: translateX(2px);
        }
        .portal-login__consent input {
            width: 1.25rem; height: 1.25rem; margin-top: .15rem; flex-shrink: 0;
            accent-color: var(--bam-checkbox-accent);
        }
        .portal-login__consent span {
            font-size: .84rem; color: var(--bam-body-text); line-height: 1.5;
        }

        /* ── Wizard Navigation Buttons ── */
        .wizard-nav {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            margin-top: 2.25rem;
            padding-top: 1.25rem;
            border-top: 1px solid var(--bam-subcard-border);
        }
        .wizard-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: .55rem;
            min-height: 3.25rem;
            padding: .85rem 1.65rem;
            border-radius: 1rem;
            font: inherit;
            font-size: .92rem;
            font-weight: 600;
            cursor: pointer;
            transition: all .25s ease;
            text-decoration: none;
            line-height: 1;
        }
        .wizard-btn svg {
            width: 1.15rem; height: 1.15rem;
            stroke: currentColor; fill: none; stroke-width: 2.2;
            display: block; transition: transform .2s ease;
        }
        .wizard-btn-back {
            background: var(--bam-subcard-bg);
            border: 1.5px solid var(--bam-subcard-border);
            color: var(--bam-body-text);
        }
        .wizard-btn-back:hover {
            background: var(--bam-card-bg);
            border-color: var(--bam-burgundy);
            transform: translateX(-3px);
        }
        .wizard-btn-back:hover svg {
            transform: translateX(-3px);
        }
        .wizard-btn-next {
            background: var(--bam-btn-gradient);
            border: none;
            color: var(--bam-btn-text);
            box-shadow: var(--bam-btn-shadow);
            margin-left: auto;
        }
        .wizard-btn-next:hover {
            transform: translateY(-2px);
            box-shadow: var(--bam-btn-shadow-hover);
        }
        .wizard-btn-next:hover svg {
            transform: translateX(3px);
        }

        /* ── Submit Button ── */
        .portal-login__submit {
            position: relative; min-height: 3.5rem;
            border: 0; border-radius: 1.15rem; padding: 1.05rem 2rem;
            background: var(--bam-btn-gradient); background-size: 200% 200%;
            color: var(--bam-btn-text); font: inherit; font-size: .98rem; font-weight: 600;
            letter-spacing: .06em; text-transform: uppercase; cursor: pointer; overflow: hidden;
            box-shadow: var(--bam-btn-shadow), inset 0 1px 0 rgba(255,255,255,.2);
            transition: transform .25s, box-shadow .25s;
            animation: btnGradient 4s ease infinite;
            display: inline-flex; align-items: center; justify-content: center; gap: .6rem;
            margin-left: auto;
        }
        .portal-login__submit:hover {
            transform: translateY(-2px);
            box-shadow: var(--bam-btn-shadow-hover), inset 0 1px 0 rgba(255,255,255,.3);
        }
        .portal-login__submit:active { transform: translateY(0); }
        .portal-login__submit svg {
            width: 1.15rem; height: 1.15rem; stroke: currentColor; fill: none; stroke-width: 2.2;
            transition: transform .25s ease; display: block;
        }
        .portal-login__submit:hover svg {
            transform: translateX(4px);
        }
        @keyframes btnGradient {
            0%,100%{background-position:0% 50%}
            50%{background-position:100% 50%}
        }
        .portal-login__submit::after {
            content: ""; position: absolute; top: 0; left: -100%; width: 60%; height: 100%;
            background: linear-gradient(90deg, transparent 0%, var(--bam-btn-shimmer) 50%, transparent 100%);
            animation: shimmerSweep 3.2s ease-in-out infinite; pointer-events: none;
        }
        @keyframes shimmerSweep { 0%{left:-100%} 100%{left:200%} }

        /* ── Submit Button Sending State ── */
        .portal-login__submit .submit-spinner {
            display: none; width: 1.15rem; height: 1.15rem;
            stroke: currentColor; fill: none; stroke-width: 2.4; stroke-linecap: round;
            animation: submitSpin .75s linear infinite;
        }
        .portal-login__submit.is-sending {
            cursor: progress;
            box-shadow: var(--bam-btn-shadow), inset 0 1px 0 rgba(255,255,255,.2);
        }
        .portal-login__submit.is-sending::after { animation: none; opacity: 0; }
        .portal-login__submit.is-sending .submit-arrow { display: none; }
        .portal-login__submit.is-sending .submit-spinner { display: block; }
        .portal-login__submit:disabled { pointer-events: none; }
        @keyframes submitSpin { to { transform: rotate(360deg); } }

        /* ── Submission Success Moment ── */
        .submit-success { text-align: center; padding: 2rem 1rem; }
        .success-check {
            width: 4.5rem; height: 4.5rem; margin: 0 auto 1.25rem;
            filter: drop-shadow(0 10px 22px rgba(30,91,58,.28));
        }
        .success-check svg { width: 100%; height: 100%; display: block; overflow: visible; }
        .success-check-disc {
            fill: #e8f4eb; stroke: #1e5b3a; stroke-width: 2;
            transform-origin: 50% 50%;
            animation: successDiscIn .5s cubic-bezier(.16, 1, .3, 1) both;
        }
        .success-check-mark {
            fill: none; stroke: #1e5b3a; stroke-width: 3.2; stroke-linecap: round; stroke-linejoin: round;
            stroke-dasharray: 44; stroke-dashoffset: 0;
            animation: successMarkDraw .45s cubic-bezier(.16, 1, .3, 1) .3s both;
        }
        @keyframes successDiscIn {
            from { transform: scale(.35); opacity: 0; }
            to { transform: scale(1); opacity: 1; }
        }
        @keyframes successMarkDraw {
            from { stroke-dashoffset: 44; }
            to { stroke-dashoffset: 0; }
        }
        .success-title {
            font-family: 'Playfair Display', Georgia, serif; font-size: 1.8rem; margin-bottom: .5rem;
            animation: successRise .55s cubic-bezier(.16, 1, .3, 1) .38s both;
        }
        .submit-success .portal-login__success {
            animation: successRise .55s cubic-bezier(.16, 1, .3, 1) .48s both;
        }
        .submit-success .register-back-btn {
            animation: successRise .55s cubic-bezier(.16, 1, .3, 1) .58s both;
        }
        @keyframes successRise {
            from { opacity: 0; transform: translateY(14px); }
            to { opacity: 1; transform: translateY(0); }
        }
        @media (prefers-reduced-motion: reduce) {
            .success-check-disc, .success-check-mark,
            .success-title, .submit-success .portal-login__success, .submit-success .register-back-btn {
                animation: none;
            }
        }

        /* ── Step Validation Toast Notification ── */
        .step-toast {
            display: none;
            padding: .75rem 1.15rem;
            border-radius: .85rem;
            background: var(--bam-error-bg);
            border: 1px solid var(--bam-error-border);
            color: var(--bam-error-text);
            font-size: .84rem;
            font-weight: 600;
            margin-bottom: 1rem;
            animation: stepFadeIn 0.3s ease;
        }
        .step-toast.is-visible {
            display: block;
        }

        /* ── Alerts ── */
        .portal-login__error {
            margin: 1.25rem 0 0; padding: 1rem 1.25rem;
            border-radius: 1rem;
            background: var(--bam-error-bg); border: 1px solid var(--bam-error-border);
            color: var(--bam-error-text); font-size: .88rem; line-height: 1.5;
            backdrop-filter: blur(8px);
        }
        .portal-login__success {
            margin: 1.25rem 0 0; padding: 1.1rem 1.35rem;
            border-radius: 1rem;
            background: var(--bam-success-bg); border: 1px solid var(--bam-success-border);
            color: var(--bam-success-text); font-size: .92rem; line-height: 1.55;
        }

        /* ── Deposit / Checkout View ── */
        .portal-login__deposit {
            display: flex; flex-direction: column; align-items: center; gap: 1.15rem;
            padding: 2rem; border-radius: 1.5rem;
            background: var(--bam-subcard-bg); border: 1px solid var(--bam-subcard-border);
            text-align: center; margin-bottom: 1.75rem;
            box-shadow: var(--bam-subcard-shadow);
        }
        .portal-login__deposit h2 {
            font-family: "Playfair Display", Georgia, serif;
            font-size: 1.55rem; color: var(--bam-heading-color);
        }
        .deposit-code-card {
            display: flex; align-items: center; justify-content: center; gap: .75rem;
            background: var(--bam-card-bg); padding: .75rem 1.4rem; border-radius: 1rem;
            border: 1px solid var(--bam-card-border);
        }
        .copy-pill-btn {
            background: var(--bam-badge-bg); border: 1px solid var(--bam-badge-border);
            color: var(--bam-burgundy); border-radius: 999px; padding: .3rem .75rem;
            font-size: .75rem; font-weight: 600; cursor: pointer; transition: all .2s;
            display: inline-flex; align-items: center; justify-content: center; line-height: 1;
        }
        .copy-pill-btn:hover { background: var(--bam-burgundy); color: #fff; }
        .portal-login__deposit img {
            width: min(100%, 19rem); border-radius: 1rem; border: 1px solid var(--bam-card-border);
            box-shadow: 0 8px 24px rgba(0,0,0,.12);
        }

        .portal-login__honeypot { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0,0,0,0); }

        :focus-visible { outline: 2px solid var(--bam-burgundy); outline-offset: 3px; }

        @media (max-width: 720px) {
            .register-type-selector,
            .register-grid,
            .register-room-preview {
                grid-template-columns: 1fr;
            }
            .register-room-preview-image {
                min-height: 180px;
            }
            .register-card {
                padding: 1.5rem 1.15rem;
            }
            .register-topbar {
                flex-wrap: wrap;
            }
            .stepper-label {
                display: none;
            }
            .wizard-nav {
                flex-direction: column;
                gap: .75rem;
            }
            .wizard-btn, .portal-login__submit {
                width: 100%;
                justify-content: center;
                margin-left: 0;
            }
        }
        @media (prefers-reduced-motion: reduce) {
            *,*::before,*::after { animation: none !important; transition: none !important; }
        }
    </style>
</head>
<body class="portal-register">
    <div class="login-scene" aria-hidden="true"></div>
    <div class="login-noise" aria-hidden="true"></div>

    <main class="register-container">
        <!-- Top Navigation -->
        <header class="register-topbar">
            <a class="login-brand" href="index.php" aria-label="BAMStay Ladies' Dormitory, home">
                <span class="login-brand-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg>
                </span>
                <span class="login-brand-text"><strong>BAMStay</strong><small>Ladies' Dormitory</small></span>
            </a>

            <div class="register-nav-actions">
                <a class="register-back-btn" href="index.php" aria-label="Back to BAMStay website">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5m7 7-7-7 7-7"/></svg>
                    <span>Back to site</span>
                </a>
                <button type="button" class="login-theme-toggle" data-theme-toggle aria-pressed="false" aria-label="Switch to dark mode">
                    <svg class="theme-icon theme-icon-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4.25"/><path d="M12 2.75v2.5M12 18.75v2.5M4.75 12h-2.5M21.75 12h-2.5M6.17 6.17 4.4 4.4M19.6 19.6l-1.77-1.77M17.83 6.17l1.77-1.77M4.4 19.6l1.77-1.77"/></svg>
                    <svg class="theme-icon theme-icon-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 14.2A8.25 8.25 0 1 1 9.8 4a6.6 6.6 0 0 0 10.2 10.2Z"/></svg>
                </button>
            </div>
        </header>

        <!-- Main Form Card -->
        <div class="register-card">
            <!-- Header Area with Centered Badge -->
            <div class="register-header">
                <div class="register-pill-badge">BAMStay Ladies' Dormitory • Secure Registration</div>
                <h1 id="registration-title" class="register-title">Ask or apply,<br><em>all in one place.</em></h1>
                <p class="register-lead">Complete the 4 steps below. Submitting an application holds your bed for 24 hours upon availability verification. Verification photos remain strictly confidential to BAMStay administration.</p>

                <div class="register-trust-strip">
                    <span class="trust-chip"><svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg> Verified &amp; Confidential</span>
                    <span class="trust-chip"><svg viewBox="0 0 24 24"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 5L2 7"/></svg> Instant GCash Bed Hold</span>
                    <span class="trust-chip"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg> 24/7 Security &amp; Care</span>
                </div>
            </div>

            <!-- Progress Stepper with Animated Connecting Line -->
            <nav class="register-stepper" aria-label="Registration steps">
                <div class="stepper-progress-track">
                    <div class="stepper-progress-fill" id="stepper-progress-fill" style="width: 25%;"></div>
                </div>
                <button type="button" class="stepper-step is-active" id="step-node-1" data-step-target="1" aria-current="step">
                    <span class="stepper-num">1</span>
                    <span class="stepper-label">Type</span>
                </button>
                <button type="button" class="stepper-step" id="step-node-2" data-step-target="2">
                    <span class="stepper-num">2</span>
                    <span class="stepper-label">Contact</span>
                </button>
                <button type="button" class="stepper-step" id="step-node-3" data-step-target="3">
                    <span class="stepper-num">3</span>
                    <span class="stepper-label">Room &amp; Bed</span>
                </button>
                <button type="button" class="stepper-step" id="step-node-4" data-step-target="4">
                    <span class="stepper-num">4</span>
                    <span class="stepper-label" id="step-4-label">Details &amp; Photos</span>
                </button>
            </nav>

            <?php if ($checkout === null && $checkoutError !== ''): ?>
                <p class="portal-login__error" role="alert"><?= e($checkoutError) ?></p>
            <?php endif; ?>

            <?php if ($checkout !== null): ?>
                <?php if ($checkoutError !== ''): ?><p class="portal-login__error" role="alert"><?= e($checkoutError) ?></p><?php endif; ?>

                <?php if ($checkout['status'] === 'awaiting_deposit'): ?>
                    <section class="portal-login__deposit" aria-labelledby="registration-deposit-title">
                        <h2 id="registration-deposit-title">Your bed is available — pay the deposit</h2>
                        <p>Your selected bed, <strong><?= e(trim((string) ($checkout['preferred_room_name'] ?? '') . ' · ' . (string) ($checkout['preferred_bed_label'] ?? ''), ' ·')) ?></strong>, is held for 24 hours, until <?= e(bamstay_registration_hold_deadline_label((string) ($checkout['deposit_hold_expires_at'] ?? ''))) ?>. Pay ₱<?= e(number_format(BAMSTAY_REGISTRATION_DEPOSIT_AMOUNT, 2)) ?> and submit your GCash transaction reference before the hold expires.</p>
                        
                        <div class="deposit-code-card">
                            <p><strong>Payment code:</strong> <span style="color:var(--bam-burgundy); font-weight:700; font-size:1.15rem; letter-spacing:.05em;" id="deposit-code-val"><?= e($checkout['deposit_payment_code'] ?? '') ?></span></p>
                            <button type="button" class="copy-pill-btn" onclick="navigator.clipboard.writeText(document.getElementById('deposit-code-val').innerText); this.innerText='✓ Copied!'; setTimeout(()=>this.innerText='Copy Code', 2000);">Copy Code</button>
                        </div>
                        <p style="font-size:.85rem; color:var(--bam-text-muted);"><strong>GCash Name:</strong> <?= e(BAMSTAY_REGISTRATION_GCASH_ACCOUNT_NAME) ?> &bull; <strong>GCash No.:</strong> <?= e(BAMSTAY_REGISTRATION_GCASH_NUMBER) ?></p>
                        
                        <img src="assets/images/registration-deposit-qr.jpg" alt="InstaPay QR code for the BAMStay registration deposit" loading="lazy">
                    </section>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= e(bamstay_csrf_token()) ?>">
                        <input type="hidden" name="payment_action" value="submit_deposit_payment">
                        <input type="hidden" name="application_id" value="<?= e($checkout['id'] ?? '') ?>">
                        <input type="hidden" name="payment_token" value="<?= e($checkout['payment_token'] ?? '') ?>">
                        <div class="register-field">
                            <label for="registration-payment-reference">GCash transaction reference</label>
                            <input id="registration-payment-reference" name="payment_reference" maxlength="100" autocomplete="off" required value="<?= e($paymentReferenceInput) ?>" placeholder="e.g. 100234567890" aria-describedby="registration-payment-reference-help">
                            <small id="registration-payment-reference-help" class="portal-login__field-help">Enter the actual transaction reference shown in your GCash payment confirmation. No screenshot is needed.</small>
                        </div>
                        <button type="submit" class="portal-login__submit" style="width:100%; margin-top:1.5rem;">
                            <span>Submit payment reference</span>
                            <svg viewBox="0 0 24 24"><path d="M5 12h14m-7-7 7 7-7 7"/></svg>
                        </button>
                    </form>
                <?php elseif ($checkout['status'] === 'pending'): ?>
                    <?php if (!empty($checkout['deposit_verified_at'])): ?>
                        <p class="portal-login__success" role="status">Your ₱1,800 deposit was verified. Official receipt <?= e($checkout['deposit_receipt_number'] ?? '') ?> email status: <?= e($checkout['deposit_email_status'] ?? 'unknown') ?>.</p>
                    <?php else: ?>
                        <p class="portal-login__success" role="status">Your payment reference<?= $paymentSubmitted ? ' has been submitted' : ' was submitted' ?>. BAMStay will verify the payment and email your official ₱1,800 deposit receipt. The bed hold still expires at <?= e(bamstay_registration_hold_deadline_label((string) ($checkout['deposit_hold_expires_at'] ?? ''))) ?>.</p>
                    <?php endif; ?>
                    <div style="margin-top:1rem; padding:1.25rem; border-radius:1rem; background:var(--bam-subcard-bg); border:1px solid var(--bam-subcard-border);">
                        <p><strong>Payment code:</strong> <?= e($checkout['deposit_payment_code'] ?? '') ?><br><strong>GCash transaction reference:</strong> <?= e($checkout['deposit_payment_reference'] ?? '') ?></p>
                        <?php if (!empty($checkout['deposit_receipt_number'])): ?><p style="margin-top:.4rem;">Receipt no. <?= e($checkout['deposit_receipt_number']) ?> · <?= e($checkout['deposit_email_status'] ?? 'not_sent') ?></p><?php endif; ?>
                    </div>
                <?php elseif ($checkout['status'] === 'expired'): ?>
                    <p class="portal-login__error" role="alert">The 24-hour bed hold has expired. Submit a new registration request to check current availability.</p>
                <?php else: ?>
                    <p class="portal-login__success" role="status">This registration payment is no longer awaiting submission. Contact BAMStay if you need help with your application.</p>
                <?php endif; ?>

            <?php elseif ($success): ?>
                <div class="submit-success">
                    <div class="success-check" aria-hidden="true">
                        <svg viewBox="0 0 52 52"><circle class="success-check-disc" cx="26" cy="26" r="23"/><path class="success-check-mark" d="M15.5 27.5l7.5 7.5L37 20"/></svg>
                    </div>
                    <h2 class="success-title">Application Submitted!</h2>
                    <p class="portal-login__success" role="status" style="display:inline-block;">Thank you! Your submission has been saved for the BAMStay team to review.</p>
                    <div style="margin-top:2rem;">
                        <a href="index.php" class="register-back-btn">&larr; Back to home page</a>
                    </div>
                </div>
            <?php else: ?>

                <!-- Registration / Inquiry Form Multi-Step Wizard -->
                <form method="post" enctype="multipart/form-data" id="bamstay-register-form">
                    <input type="hidden" name="csrf_token" value="<?= e(bamstay_csrf_token()) ?>">
                    <div class="portal-login__honeypot" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>

                    <?php if ($error !== ''): ?>
                        <div id="server-error-banner" class="portal-login__error" role="alert" style="margin-bottom:1.5rem;"><?= e($error) ?></div>
                    <?php endif; ?>

                    <div id="step-toast" class="step-toast" role="alert"></div>

                    <!-- ═══════════════════════════════════════════
                         STEP 1: TYPE (Inquiry vs Registration)
                         ═══════════════════════════════════════════ -->
                    <section class="wizard-step is-current" id="step-panel-1" data-step="1" aria-labelledby="step-1-heading">
                        <div class="register-section-header">
                            <div class="section-icon-badge" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"/></svg>
                            </div>
                            <div class="section-header-text">
                                <h2 id="step-1-heading">Step 1 — Choose Request Type</h2>
                                <p>Select whether you are asking a question or submitting a bedspace application.</p>
                            </div>
                        </div>

                        <fieldset class="register-type-selector">
                            <label class="register-type-option">
                                <input type="radio" name="request_type" value="inquiry"<?= $form['request_type'] === 'inquiry' ? ' checked' : '' ?>>
                                <div class="register-type-icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M12 8v3m0 3.5h.01"/></svg>
                                </div>
                                <div class="register-type-content">
                                    <span class="register-type-tag">Quick &bull; No Photos</span>
                                    <span class="register-type-title">Ask a question</span>
                                    <span class="register-type-sub">General inquiries, rates, and visiting schedules.</span>
                                </div>
                            </label>
                            <label class="register-type-option">
                                <input type="radio" name="request_type" value="registration"<?= $form['request_type'] === 'registration' ? ' checked' : '' ?>>
                                <div class="register-type-icon" aria-hidden="true">
                                    <svg viewBox="0 0 24 24"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                                </div>
                                <div class="register-type-content">
                                    <span class="register-type-tag">Reserve Bed &bull; Full Application</span>
                                    <span class="register-type-title">Request registration</span>
                                    <span class="register-type-sub">Apply for a specific bedspace with photo verification.</span>
                                </div>
                            </label>
                        </fieldset>

                        <div class="wizard-nav">
                            <div></div>
                            <button type="button" class="wizard-btn wizard-btn-next" data-action="next" data-next="2">
                                <span>Continue to Contact</span>
                                <svg viewBox="0 0 24 24"><path d="M5 12h14m-7-7 7 7-7 7"/></svg>
                            </button>
                        </div>
                    </section>

                    <!-- ═══════════════════════════════════════════
                         STEP 2: CONTACT DETAILS
                         ═══════════════════════════════════════════ -->
                    <section class="wizard-step" id="step-panel-2" data-step="2" aria-labelledby="step-2-heading">
                        <div class="register-section-header">
                            <div class="section-icon-badge" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                            </div>
                            <div class="section-header-text">
                                <h2 id="step-2-heading">Step 2 — Contact Details</h2>
                                <p>How our administration can reach you for inquiries or registration updates.</p>
                            </div>
                        </div>

                        <div class="register-grid">
                            <div class="register-field">
                                <label for="registration-name">Full name <span style="color:var(--bam-burgundy)">*</span></label>
                                <input id="registration-name" name="full_name" autocomplete="name" maxlength="150" placeholder="e.g. Maria Clara Santos" value="<?= e($form['full_name']) ?>">
                            </div>
                            <div class="register-field">
                                <label for="registration-email">Email address <span style="color:var(--bam-burgundy)">*</span></label>
                                <input id="registration-email" type="email" name="email" autocomplete="email" maxlength="254" placeholder="e.g. maria@gmail.com" value="<?= e($form['email']) ?>">
                            </div>
                            <div class="register-field register-field-full">
                                <label for="registration-phone">Mobile number <span style="color:var(--bam-burgundy)">* (09XXXXXXXXX)</span></label>
                                <input id="registration-phone" type="tel" name="phone" autocomplete="tel" placeholder="09171234567" value="<?= e($form['phone']) ?>">
                            </div>
                        </div>

                        <div class="wizard-nav">
                            <button type="button" class="wizard-btn wizard-btn-back" data-action="prev" data-prev="1">
                                <svg viewBox="0 0 24 24"><path d="M19 12H5m7 7-7-7 7-7"/></svg>
                                <span>Back to Type</span>
                            </button>
                            <button type="button" class="wizard-btn wizard-btn-next" data-action="next" data-next="3">
                                <span>Continue to Room &amp; Bed</span>
                                <svg viewBox="0 0 24 24"><path d="M5 12h14m-7-7 7 7-7 7"/></svg>
                            </button>
                        </div>
                    </section>

                    <!-- ═══════════════════════════════════════════
                         STEP 3: ROOM & BEDSPACE
                         ═══════════════════════════════════════════ -->
                    <section class="wizard-step" id="step-panel-3" data-step="3" aria-labelledby="step-3-heading">
                        <div class="register-section-header">
                            <div class="section-icon-badge" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><path d="M2 4v16M2 8h18a2 2 0 0 1 2 2v10M2 17h20M6 8v9"/></svg>
                            </div>
                            <div class="section-header-text">
                                <h2 id="step-3-heading">Step 3 — Room &amp; Bedspace Preference</h2>
                                <p id="step-3-lead">Choose your room and available bedspace. Submitting a registration holds the bed for 24 hours.</p>
                            </div>
                        </div>

                        <?php if ($catalogError !== ''): ?>
                            <p class="portal-login__error" role="status"><?= e($catalogError) ?></p>
                        <?php endif; ?>

                        <div class="register-grid">
                            <div class="register-field">
                                <label for="registration-room">Room of interest <span id="room-required-badge" style="color:var(--bam-burgundy)">*</span></label>
                                <select id="registration-room" name="preferred_room">
                                    <option value="">No preference (General inquiry)</option>
                                    <?php foreach ($registrationRooms as $room): ?>
                                        <?php $availableCount = count(array_filter($room['beds'], static fn (array $bed): bool => $bed['status'] === 'available')); ?>
                                        <option value="<?= e($room['id']) ?>"<?= $form['preferred_room'] === $room['id'] ? ' selected' : '' ?>><?= e($room['name'] . ' · ' . $availableCount . ' available') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="register-field">
                                <label for="registration-bedspace">Preferred bedspace <span id="bed-required-badge" style="color:var(--bam-burgundy)">*</span></label>
                                <select id="registration-bedspace" name="preferred_bedspace">
                                    <option value="">No preference</option>
                                    <?php foreach ($registrationRooms as $room): ?>
                                        <?php foreach ($room['beds'] as $bed): ?>
                                            <option value="<?= e($bed['id']) ?>" data-room-id="<?= e($room['id']) ?>" data-status="<?= e($bed['status']) ?>"<?= $form['preferred_bedspace'] === $bed['id'] ? ' selected' : '' ?><?= $bed['status'] !== 'available' ? ' disabled' : '' ?>><?= e($room['name'] . ' · ' . $bed['label'] . ' — ' . ucfirst($bed['status'])) ?></option>
                                        <?php endforeach; ?>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <!-- Room Preview Showcase -->
                            <div class="register-room-preview" data-room-preview aria-live="polite"<?= $form['preferred_room'] === '' ? ' hidden' : '' ?>>
                                <div class="register-room-preview-image">
                                    <img data-room-preview-image src="<?= e($registrationRoomData[0]['image'] ?? '') ?>" alt="Selected room photo">
                                    <span data-room-preview-status class="portal-login__room-badge"></span>
                                </div>
                                <div class="register-room-preview-body">
                                    <div>
                                        <div class="register-room-preview-head">
                                            <h3 data-room-preview-title><?= e($registrationRoomData[0]['name'] ?? 'Choose a room') ?></h3>
                                            <span data-room-preview-rate class="room-rate-badge"><?= e($registrationRoomData[0]['rate'] ?? '') ?></span>
                                        </div>
                                        <p data-room-preview-description><?= e($registrationRoomData[0]['description'] ?? 'Select a room to view its photo and current bedspace status.') ?></p>
                                    </div>
                                    <div>
                                        <span class="bed-selection-guide">Available Beds (Click to Select):</span>
                                        <div class="portal-login__bed-status-list" data-room-preview-beds></div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="wizard-nav">
                            <button type="button" class="wizard-btn wizard-btn-back" data-action="prev" data-prev="2">
                                <svg viewBox="0 0 24 24"><path d="M19 12H5m7 7-7-7 7-7"/></svg>
                                <span>Back to Contact</span>
                            </button>
                            <button type="button" class="wizard-btn wizard-btn-next" data-action="next" data-next="4">
                                <span id="step-3-next-label">Continue to Details &amp; Photos</span>
                                <svg viewBox="0 0 24 24"><path d="M5 12h14m-7-7 7 7-7 7"/></svg>
                            </button>
                        </div>
                    </section>

                    <!-- ═══════════════════════════════════════════
                         STEP 4: DETAILS & PHOTOS (or INQUIRY MESSAGE)
                         ═══════════════════════════════════════════ -->
                    <section class="wizard-step" id="step-panel-4" data-step="4" aria-labelledby="step-4-heading">
                        <!-- Registration Only Sub-Sections -->
                        <div data-registration-only<?= $form['request_type'] !== 'registration' ? ' hidden' : '' ?>>
                            <!-- Personal Info -->
                            <div class="register-section-header">
                                <div class="section-icon-badge" aria-hidden="true">
                                    <svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="5"/><path d="M20 21a8 8 0 0 0-16 0"/></svg>
                                </div>
                                <div class="section-header-text">
                                    <h2 id="step-4-heading">Step 4 — Personal &amp; Resident Details</h2>
                                    <p>Provide resident details for the dormitory review. Age is calculated automatically.</p>
                                </div>
                            </div>

                            <div class="register-grid">
                                <div class="register-field">
                                    <label for="registration-birth-date">Birthday <span style="color:var(--bam-burgundy)">*</span></label>
                                    <input id="registration-birth-date" type="date" name="birth_date" data-age-birthday value="<?= e($form['birth_date']) ?>">
                                    <small class="portal-login__field-help" data-age-output>Age will be calculated from your birthday.</small>
                                </div>
                                <div class="register-field">
                                    <label for="registration-gender">Gender <span style="color:var(--bam-burgundy)">*</span></label>
                                    <select id="registration-gender" name="gender">
                                        <option value="">Choose an option</option>
                                        <?php foreach (['female' => 'Female', 'male' => 'Male', 'other' => 'Other', 'prefer_not_to_say' => 'Prefer not to say'] as $genderValue => $genderLabel): ?>
                                            <option value="<?= e($genderValue) ?>"<?= $form['gender'] === $genderValue ? ' selected' : '' ?>><?= e($genderLabel) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="register-field">
                                    <label for="registration-religion">Religion <span>(optional)</span></label>
                                    <input id="registration-religion" name="religion" maxlength="100" placeholder="e.g. Roman Catholic, Christian" value="<?= e($form['religion']) ?>">
                                </div>
                                <div class="register-field">
                                    <label for="registration-address">Permanent address <span style="color:var(--bam-burgundy)">*</span></label>
                                    <input id="registration-address" name="permanent_address" maxlength="500" autocomplete="street-address" placeholder="House No., Street, City, Province" value="<?= e($form['permanent_address']) ?>">
                                </div>
                                <div class="register-field">
                                    <label for="registration-school">School / University <span>(if student)</span></label>
                                    <input id="registration-school" name="school" maxlength="200" placeholder="e.g. University of the Philippines" value="<?= e($form['school']) ?>">
                                </div>
                                <div class="register-field">
                                    <label for="registration-course">Course / Degree <span>(if student)</span></label>
                                    <input id="registration-course" name="course" maxlength="150" placeholder="e.g. BS Nursing" value="<?= e($form['course']) ?>">
                                </div>
                                <div class="register-field">
                                    <label for="registration-school-year">Year level <span>(if student)</span></label>
                                    <input id="registration-school-year" name="school_year" maxlength="50" placeholder="e.g. 2nd Year College" value="<?= e($form['school_year']) ?>">
                                </div>
                                <div class="register-field">
                                    <label for="registration-facebook">Facebook account <span>(optional)</span></label>
                                    <input id="registration-facebook" name="facebook_account" maxlength="150" placeholder="Profile link or FB name" value="<?= e($form['facebook_account']) ?>">
                                </div>
                            </div>

                            <!-- Guardian Information -->
                            <div class="register-section-header">
                                <div class="section-icon-badge" aria-hidden="true">
                                    <svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                                </div>
                                <div class="section-header-text">
                                    <h2>Guardian Information</h2>
                                    <p>Emergency contact and dormitory consent representative.</p>
                                </div>
                            </div>

                            <div class="register-grid">
                                <div class="register-field">
                                    <label for="registration-guardian-name">Guardian full name <span style="color:var(--bam-burgundy)">*</span></label>
                                    <input id="registration-guardian-name" name="guardian_name" maxlength="150" placeholder="e.g. Maria Santos (Mother)" value="<?= e($form['guardian_name']) ?>">
                                </div>
                                <div class="register-field">
                                    <label for="registration-guardian-birthday">Guardian birthday <span style="color:var(--bam-burgundy)">*</span></label>
                                    <input id="registration-guardian-birthday" type="date" name="guardian_birth_date" data-age-birthday value="<?= e($form['guardian_birth_date']) ?>">
                                    <small class="portal-login__field-help" data-age-output>Age will be calculated from the birthday.</small>
                                </div>
                                <div class="register-field">
                                    <label for="registration-guardian-phone">Guardian mobile number <span style="color:var(--bam-burgundy)">*</span></label>
                                    <input id="registration-guardian-phone" type="tel" name="guardian_phone" autocomplete="tel" placeholder="09171234567" value="<?= e($form['guardian_phone']) ?>">
                                </div>
                                <div class="register-field">
                                    <label for="registration-guardian-occupation">Guardian occupation <span style="color:var(--bam-burgundy)">*</span></label>
                                    <input id="registration-guardian-occupation" name="guardian_occupation" maxlength="150" placeholder="e.g. Nurse, Teacher, Self-employed" value="<?= e($form['guardian_occupation']) ?>">
                                </div>
                            </div>

                            <!-- Target Move-in -->
                            <div class="register-section-header">
                                <div class="section-icon-badge" aria-hidden="true">
                                    <svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                                </div>
                                <div class="section-header-text">
                                    <h2>Target Schedule</h2>
                                    <p>When do you plan to move into your bedspace?</p>
                                </div>
                            </div>
                            <div class="register-grid">
                                <div class="register-field register-field-full">
                                    <label for="registration-move-in">Target date of move-in <span style="color:var(--bam-burgundy)">*</span></label>
                                    <input id="registration-move-in" type="date" name="move_in_date" value="<?= e($form['move_in_date']) ?>">
                                </div>
                            </div>

                            <!-- PHOTO-ONLY VERIFICATION SECTION (STRICT PHOTOS ONLY) -->
                            <div class="register-section-header">
                                <div class="section-icon-badge" aria-hidden="true">
                                    <svg viewBox="0 0 24 24"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
                                </div>
                                <div class="section-header-text">
                                    <h2>Verification Photos <span class="photo-upload-badge">Photos Only</span></h2>
                                    <p>Upload clear photos only (JPG, PNG, WebP). Strictly confidential to BAMStay administration.</p>
                                </div>
                            </div>

                            <div class="register-grid">
                                <!-- Document Photo Dropzone -->
                                <div class="register-field register-field-full photo-upload-container">
                                    <label>Required ID / Barangay Clearance Photo <span class="photo-upload-badge">Photos Only</span></label>
                                    <div class="photo-upload-card" id="doc-dropzone">
                                        <input id="registration-verification-images" type="file" name="verification_images[]" accept="image/*,image/jpeg,image/png,image/webp" multiple aria-describedby="registration-photo-help registration-photo-summary">
                                        <div class="photo-upload-content">
                                            <div class="photo-upload-icon" aria-hidden="true">
                                                <svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></svg>
                                            </div>
                                            <span class="photo-upload-title">Drop ID Photo(s) here or click to browse</span>
                                            <span class="photo-upload-hint">Upload 1–10 clear photos (front &amp; back if needed). JPG, PNG, or WebP up to 5 MB each.</span>
                                        </div>
                                    </div>
                                    <small id="registration-photo-summary" class="portal-login__field-help" data-photo-summary aria-live="polite" style="margin-top:.4rem; font-weight:500;">No photos selected.</small>
                                    <div class="photo-preview-grid" id="doc-preview-grid" aria-hidden="true"></div>
                                </div>

                                <!-- Selfie Photo Dropzone -->
                                <div class="register-field register-field-full photo-upload-container">
                                    <label>Required Portrait Selfie for Identity Verification <span class="photo-upload-badge">Photo Only</span></label>
                                    <div class="photo-upload-card" id="selfie-dropzone">
                                        <input id="registration-selfie" type="file" name="selfie_image" accept="image/*,image/jpeg,image/png,image/webp" capture="user" aria-describedby="registration-selfie-help registration-selfie-summary">
                                        <div class="photo-upload-content">
                                            <div class="photo-upload-icon" aria-hidden="true">
                                                <svg viewBox="0 0 24 24"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
                                            </div>
                                            <span class="photo-upload-title">Take a portrait selfie or choose photo</span>
                                            <span class="photo-upload-hint">Take a recent well-lit photo showing your face clearly. JPG, PNG, or WebP up to 5 MB.</span>
                                        </div>
                                    </div>
                                    <small id="registration-selfie-summary" class="portal-login__field-help" data-selfie-summary aria-live="polite" style="margin-top:.4rem; font-weight:500;">No selfie selected.</small>
                                    <div class="photo-preview-grid" id="selfie-preview-grid" aria-hidden="true"></div>
                                </div>
                            </div>

                            <!-- GCash Refund Protection -->
                            <div class="register-section-header">
                                <div class="section-icon-badge" aria-hidden="true">
                                    <svg viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                                </div>
                                <div class="section-header-text">
                                    <h2>GCash Refund Guarantee</h2>
                                    <p>In the rare event that your selected bed cannot be accommodated, your deposit will be returned here.</p>
                                </div>
                            </div>
                            <div class="register-grid">
                                <div class="register-field">
                                    <label for="registration-gcash-name">GCash account name <span style="color:var(--bam-burgundy)">*</span></label>
                                    <input id="registration-gcash-name" name="gcash_account_name" maxlength="150" autocomplete="name" placeholder="Registered GCash Name" value="<?= e($form['gcash_account_name']) ?>">
                                </div>
                                <div class="register-field">
                                    <label for="registration-gcash-number">GCash mobile number <span style="color:var(--bam-burgundy)">*</span></label>
                                    <input id="registration-gcash-number" type="tel" name="gcash_number" maxlength="13" autocomplete="tel" placeholder="09171234567" value="<?= e($form['gcash_number']) ?>">
                                </div>
                            </div>

                            <!-- Dorm Rules Agreement -->
                            <div class="register-section-header">
                                <div class="section-icon-badge" aria-hidden="true">
                                    <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
                                </div>
                                <div class="section-header-text">
                                    <h2>Dormitory Policies &amp; Stay Terms</h2>
                                    <p>Please review and confirm compliance with our community guidelines.</p>
                                </div>
                            </div>

                            <label class="portal-login__consent">
                                <input type="checkbox" id="rules-agreed" name="rules_agreed" value="1"<?= $rulesAgreed ? ' checked' : '' ?>>
                                <span><strong>I agree to abide by dormitory rules &amp; regulations</strong> including curfew hours, cleanliness, visitor policies, and timely payment terms. Non-compliance may result in eviction.</span>
                            </label>

                            <label class="portal-login__consent">
                                <input type="checkbox" id="terms-agreed" name="terms_agreed" value="1"<?= $termsAgreed ? ' checked' : '' ?>>
                                <span><strong>I understand the reservation and stay policy:</strong> A ₱1,800 registration deposit is required after bed availability confirmation. One month advance and 30-day notice prior to move-out. Strictly no smoking, alcohol, or unauthorized visitors in bedrooms.</span>
                            </label>
                        </div>

                        <!-- Inquiry Message Sub-Section -->
                        <div data-inquiry-only<?= $form['request_type'] === 'registration' ? ' hidden' : '' ?>>
                            <div class="register-section-header">
                                <div class="section-icon-badge" aria-hidden="true">
                                    <svg viewBox="0 0 24 24"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                                </div>
                                <div class="section-header-text">
                                    <h2>Your Question or Inquiry</h2>
                                    <p>Ask about room amenities, custom schedules, or any specific accommodation needs.</p>
                                </div>
                            </div>

                            <div class="register-field">
                                <label for="registration-message">Message <span style="color:var(--bam-burgundy)">*</span></label>
                                <textarea id="registration-message" name="inquiry_message" maxlength="1000" rows="5" placeholder="Write your question or tell us a little about your schedule or inquiries."<?= $form['request_type'] === 'registration' ? ' disabled' : '' ?>><?= e($form['message']) ?></textarea>
                            </div>
                        </div>

                        <!-- Optional Message for registration -->
                        <div data-registration-only<?= $form['request_type'] !== 'registration' ? ' hidden' : '' ?> style="margin-top:1.5rem;">
                            <div class="register-field">
                                <label for="registration-extra-message">Additional notes or special requests <span>(optional)</span></label>
                                <textarea id="registration-extra-message" name="message" maxlength="1000" rows="3" placeholder="Any special requests or instructions for BAMStay administration?"<?= $form['request_type'] !== 'registration' ? ' disabled' : '' ?>><?= e($form['message']) ?></textarea>
                            </div>
                        </div>

                        <div class="wizard-nav">
                            <button type="button" class="wizard-btn wizard-btn-back" data-action="prev" data-prev="3">
                                <svg viewBox="0 0 24 24"><path d="M19 12H5m7 7-7-7 7-7"/></svg>
                                <span>Back to Room &amp; Bed</span>
                            </button>
                            <button type="submit" class="portal-login__submit wizard-btn-submit" id="main-submit-btn">
                                <span id="submit-btn-text"><?= $form['request_type'] === 'registration' ? 'Submit Registration Application' : 'Send Inquiry' ?></span>
                                <svg class="submit-arrow" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m-7-7 7 7-7 7"/></svg>
                                <svg class="submit-spinner" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke-dasharray="42 15"/></svg>
                            </button>
                        </div>
                    </section>
                </form>
            <?php endif; ?>
        </div>
    </main>

    <script type="application/json" id="registration-room-data"><?= json_encode($registrationRoomData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
    <script src="assets/js/theme-toggle.js?v=<?= filemtime(__DIR__ . '/assets/js/theme-toggle.js') ?>" defer></script>
    <script>
        (() => {
            const form = document.getElementById("bamstay-register-form");
            const room = document.getElementById("registration-room");
            const bedspace = document.getElementById("registration-bedspace");
            const roomData = JSON.parse(document.getElementById("registration-room-data").textContent);
            const rooms = new Map(roomData.map((item) => [item.id, item]));
            const previewImage = document.querySelector("[data-room-preview-image]");
            const previewStatus = document.querySelector("[data-room-preview-status]");
            const previewTitle = document.querySelector("[data-room-preview-title]");
            const previewRate = document.querySelector("[data-room-preview-rate]");
            const previewDescription = document.querySelector("[data-room-preview-description]");
            const previewBeds = document.querySelector("[data-room-preview-beds]");
            const photos = document.getElementById("registration-verification-images");
            const summary = document.querySelector("[data-photo-summary]");
            const docPreviewGrid = document.getElementById("doc-preview-grid");
            const docDropzone = document.getElementById("doc-dropzone");
            const selfie = document.getElementById("registration-selfie");
            const selfieSummary = document.querySelector("[data-selfie-summary]");
            const selfiePreviewGrid = document.getElementById("selfie-preview-grid");
            const selfieDropzone = document.getElementById("selfie-dropzone");
            const submitText = document.getElementById("submit-btn-text");
            const stepProgressFill = document.getElementById("stepper-progress-fill");
            const stepToast = document.getElementById("step-toast");
            const step4Label = document.getElementById("step-4-label");
            const step3NextLabel = document.getElementById("step-3-next-label");
            const step3Lead = document.getElementById("step-3-lead");
            const roomReqBadge = document.getElementById("room-required-badge");
            const bedReqBadge = document.getElementById("bed-required-badge");

            let currentStep = 1;
            const maxPhotos = 10;
            const maxFileSize = 5 * 1024 * 1024;
            const maxTotalSize = 30 * 1024 * 1024;

            const isRegistration = () => {
                return (document.querySelector('input[name="request_type"]:checked')?.value || 'registration') === 'registration';
            };

            /* Show toast message helper */
            const showToast = (msg) => {
                if (!stepToast) return;
                stepToast.textContent = msg;
                stepToast.classList.add("is-visible");
                stepToast.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                setTimeout(() => {
                    stepToast.classList.remove("is-visible");
                }, 4000);
            };

            /* Shake invalid field helper */
            const highlightField = (el, msg) => {
                if (!el) return;
                el.classList.add("is-invalid-shake");
                el.focus();
                if (msg) showToast(msg);
                setTimeout(() => el.classList.remove("is-invalid-shake"), 600);
            };

            /* Update Stepper UI */
            const updateStepperUI = () => {
                const reg = isRegistration();
                if (step4Label) {
                    step4Label.textContent = reg ? "Details & Photos" : "Your Message";
                }
                if (step3NextLabel) {
                    step3NextLabel.textContent = reg ? "Continue to Details & Photos" : "Continue to Message";
                }
                if (step3Lead) {
                    step3Lead.textContent = reg
                        ? "Choose your room and available bedspace. Submitting a registration holds the bed for 24 hours."
                        : "Optional: If you have a room in mind, select it here. Otherwise, you can proceed to ask your question.";
                }
                if (roomReqBadge) roomReqBadge.style.display = reg ? 'inline' : 'none';
                if (bedReqBadge) bedReqBadge.style.display = reg ? 'inline' : 'none';

                // Stepper fill percentages
                const percentages = { 1: "25%", 2: "50%", 3: "75%", 4: "100%" };
                if (stepProgressFill) {
                    stepProgressFill.style.width = percentages[currentStep] || "25%";
                }

                // Update step nodes
                for (let i = 1; i <= 4; i++) {
                    const node = document.getElementById(`step-node-${i}`);
                    if (!node) continue;
                    const num = node.querySelector(".stepper-num");
                    if (i < currentStep) {
                        node.classList.add("is-completed");
                        node.classList.remove("is-active");
                        if (num) num.textContent = "✓";
                    } else if (i === currentStep) {
                        node.classList.add("is-active");
                        node.classList.remove("is-completed");
                        if (num) num.textContent = i;
                    } else {
                        node.classList.remove("is-active", "is-completed");
                        if (num) num.textContent = i;
                    }
                }

                // Show active step panel
                document.querySelectorAll(".wizard-step").forEach((panel) => {
                    const panelStep = Number(panel.dataset.step);
                    if (panelStep === currentStep) {
                        panel.classList.add("is-current");
                    } else {
                        panel.classList.remove("is-current");
                    }
                });

                // Scroll to top of card when changing step
                const card = document.querySelector(".register-card");
                if (card) {
                    card.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            };

            /* Step Validation */
            const validateStep = (step) => {
                if (stepToast) stepToast.classList.remove("is-visible");

                if (step === 1) {
                    // Type is always selected (radio)
                    return true;
                }

                if (step === 2) {
                    const name = document.getElementById("registration-name");
                    const email = document.getElementById("registration-email");
                    const phone = document.getElementById("registration-phone");

                    if (!name?.value.trim()) {
                        highlightField(name, "Please enter your full name.");
                        return false;
                    }
                    if (!email?.value.trim() || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value.trim())) {
                        highlightField(email, "Please enter a valid email address.");
                        return false;
                    }
                    if (!phone?.value.trim()) {
                        highlightField(phone, "Please enter your mobile phone number.");
                        return false;
                    }
                    return true;
                }

                if (step === 3) {
                    if (isRegistration()) {
                        if (!room?.value) {
                            highlightField(room, "Please select your room of interest to request registration.");
                            return false;
                        }
                        if (!bedspace?.value) {
                            highlightField(bedspace, "Please select an available bedspace to hold.");
                            return false;
                        }
                    }
                    return true;
                }

                return true;
            };

            /* Navigate to step */
            const goToStep = (targetStep) => {
                if (targetStep > currentStep) {
                    for (let s = currentStep; s < targetStep; s++) {
                        if (!validateStep(s)) return;
                    }
                }
                currentStep = targetStep;
                updateStepperUI();
            };

            /* Next / Back button clicks */
            document.querySelectorAll("[data-action='next']").forEach((btn) => {
                btn.addEventListener("click", () => {
                    const next = Number(btn.dataset.next);
                    if (validateStep(currentStep)) {
                        goToStep(next);
                    }
                });
            });

            document.querySelectorAll("[data-action='prev']").forEach((btn) => {
                btn.addEventListener("click", () => {
                    const prev = Number(btn.dataset.prev);
                    goToStep(prev);
                });
            });

            /* Stepper node clicks */
            document.querySelectorAll(".stepper-step").forEach((node) => {
                node.addEventListener("click", () => {
                    const target = Number(node.dataset.stepTarget);
                    if (target < currentStep) {
                        goToStep(target);
                    } else if (target > currentStep) {
                        goToStep(target);
                    }
                });
            });

            /* Birthday age computation */
            document.querySelectorAll("[data-age-birthday]").forEach((birthday) => {
                const output = birthday.closest(".register-field")?.querySelector("[data-age-output]");
                const updateAge = () => {
                    if (!output) return;
                    const [year, month, day] = birthday.value.split("-").map(Number);
                    if (!year || !month || !day) {
                        output.innerHTML = "Age will be calculated from birthday.";
                        return;
                    }
                    const today = new Date();
                    let age = today.getFullYear() - year;
                    if (today.getMonth() + 1 < month || (today.getMonth() + 1 === month && today.getDate() < day)) age -= 1;
                    output.innerHTML = age >= 0
                        ? `<span class="age-badge">✓ Age: ${age} years old</span>`
                        : "<span style='color:var(--bam-error-text)'>Please enter a valid birth date</span>";
                };
                birthday.addEventListener("change", updateAge);
                birthday.addEventListener("input", updateAge);
                updateAge();
            });

            /* Bedspace filtering */
            const filterBedspaces = () => {
                if (!room || !bedspace) return;
                [...bedspace.options].forEach((option) => {
                    if (!option.value) return;
                    option.hidden = room.value !== "" && option.dataset.roomId !== room.value;
                    option.disabled = option.hidden || option.dataset.status !== "available";
                });
                if (bedspace.selectedOptions[0]?.disabled) bedspace.value = "";
            };

            /* Room Preview & Interactive Bed Chips */
            const renderRoomPreview = () => {
                const selectedRoom = rooms.get(room?.value);
                const preview = document.querySelector("[data-room-preview]");
                if (!selectedRoom) {
                    if (preview) preview.hidden = true;
                    return;
                }
                if (preview) preview.hidden = false;
                const selectedBed = selectedRoom.beds.find((bed) => bed.id === bedspace?.value);
                const image = selectedBed?.image || selectedRoom.image;
                const counts = selectedRoom.counts;
                previewImage.src = image;
                previewImage.alt = `${selectedRoom.name}${selectedBed ? ` · ${selectedBed.label}` : ""} photo`;
                previewTitle.textContent = selectedRoom.name;
                previewRate.textContent = `${selectedRoom.rate} / month`;
                previewDescription.textContent = selectedRoom.description;
                previewStatus.textContent = selectedBed
                    ? selectedBed.status[0].toUpperCase() + selectedBed.status.slice(1)
                    : `${counts.available} of ${counts.total} beds available`;
                previewStatus.className = `portal-login__room-badge${selectedBed ? ` is-${selectedBed.status}` : ""}`;
                
                if (previewBeds) {
                    if (selectedRoom.beds.length === 0) {
                        previewBeds.innerHTML = '<span class="portal-login__field-help">No bedspaces listed.</span>';
                    } else {
                        previewBeds.innerHTML = selectedRoom.beds.map((bed) => {
                            const isCurrent = bed.id === bedspace?.value;
                            return `<button type="button" class="portal-login__bed-status is-${bed.status}${isCurrent ? ' is-selected' : ''}" data-bed-chip-id="${bed.id}" ${bed.status !== 'available' ? 'disabled' : ''}>
                                <span class="bed-dot"></span>
                                <span>${bed.label} &bull; ${bed.status[0].toUpperCase() + bed.status.slice(1)}</span>
                            </button>`;
                        }).join("");

                        previewBeds.querySelectorAll("[data-bed-chip-id]").forEach((btn) => {
                            btn.addEventListener("click", (e) => {
                                e.preventDefault();
                                const targetId = btn.dataset.bedChipId;
                                if (bedspace) {
                                    bedspace.value = targetId;
                                    bedspace.dispatchEvent(new Event('change'));
                                }
                            });
                        });
                    }
                }
            };

            room?.addEventListener("change", filterBedspaces);
            room?.addEventListener("change", renderRoomPreview);
            bedspace?.addEventListener("change", renderRoomPreview);
            filterBedspaces();
            renderRoomPreview();

            /* Request type toggle */
            const updateRequestType = () => {
                const reg = isRegistration();
                document.querySelectorAll("[data-registration-only]").forEach((section) => {
                    section.hidden = !reg;
                    section.querySelectorAll("input, select, textarea, button").forEach((el) => { el.disabled = !reg; });
                });
                document.querySelectorAll("[data-inquiry-only]").forEach((section) => {
                    section.hidden = reg;
                    section.querySelectorAll("input, select, textarea, button").forEach((el) => { el.disabled = reg; });
                });
                if (submitText) {
                    submitText.textContent = reg ? "Submit Registration Application" : "Send Inquiry";
                }
                updateStepperUI();
            };
            document.querySelectorAll('input[name="request_type"]').forEach((option) => {
                option.addEventListener("change", updateRequestType);
            });
            updateRequestType();

            /* Drag & Drop Visuals for Dropzones */
            [docDropzone, selfieDropzone].forEach(dropzone => {
                if (!dropzone) return;
                ['dragenter', 'dragover'].forEach(evt => {
                    dropzone.addEventListener(evt, (e) => {
                        e.preventDefault();
                        e.stopPropagation();
                        dropzone.classList.add('is-dragover');
                    });
                });
                ['dragleave', 'drop'].forEach(evt => {
                    dropzone.addEventListener(evt, (e) => {
                        e.preventDefault();
                        e.stopPropagation();
                        dropzone.classList.remove('is-dragover');
                    });
                });
            });

            /* STRICT PHOTO-ONLY VALIDATION & THUMBNAILS */
            const isPhoto = (file) => {
                if (file.type && file.type.startsWith("image/")) return true;
                return /\.(jpe?g|png|webp|heic|bmp)$/i.test(file.name);
            };

            const renderDocPreviews = (fileList) => {
                if (!docPreviewGrid) return;
                docPreviewGrid.innerHTML = "";
                if (fileList.length === 0) return;

                fileList.forEach((file) => {
                    const thumb = document.createElement("div");
                    thumb.className = "photo-preview-thumb";

                    const img = document.createElement("img");
                    img.src = URL.createObjectURL(file);
                    img.alt = file.name;
                    img.onload = () => URL.revokeObjectURL(img.src);

                    const badge = document.createElement("span");
                    badge.className = "thumb-badge";
                    badge.textContent = `${file.name.substring(0, 8)}... (${(file.size / 1024).toFixed(0)} KB)`;

                    const checkTag = document.createElement("span");
                    checkTag.className = "thumb-success-tag";
                    checkTag.textContent = "✓";

                    thumb.appendChild(img);
                    thumb.appendChild(badge);
                    thumb.appendChild(checkTag);
                    docPreviewGrid.appendChild(thumb);
                });
            };

            const renderSelfiePreview = (file) => {
                if (!selfiePreviewGrid) return;
                selfiePreviewGrid.innerHTML = "";
                if (!file) return;

                const thumb = document.createElement("div");
                thumb.className = "photo-preview-thumb";

                const img = document.createElement("img");
                img.src = URL.createObjectURL(file);
                img.alt = file.name;
                img.onload = () => URL.revokeObjectURL(img.src);

                const badge = document.createElement("span");
                badge.className = "thumb-badge";
                badge.textContent = `Selfie (${(file.size / 1024).toFixed(0)} KB)`;

                const checkTag = document.createElement("span");
                checkTag.className = "thumb-success-tag";
                checkTag.textContent = "✓";

                thumb.appendChild(img);
                thumb.appendChild(badge);
                thumb.appendChild(checkTag);
                selfiePreviewGrid.appendChild(thumb);
            };

            const validateSelectedPhotos = () => {
                const rawDocFiles = photos ? [...photos.files] : [];
                const selfieFile = selfie?.files[0] ?? null;

                const hasNonPhotoDocs = rawDocFiles.some((f) => !isPhoto(f));
                const hasNonPhotoSelfie = selfieFile !== null && !isPhoto(selfieFile);

                if (hasNonPhotoDocs) {
                    if (summary) {
                        summary.innerHTML = '<span style="color:var(--bam-error-text); font-weight:700;">Non-image file detected! Upload photos only (JPG, PNG, WebP).</span>';
                    }
                    if (photos) {
                        photos.setCustomValidity("Only photo files (JPG, PNG, WebP) are allowed.");
                    }
                    if (docPreviewGrid) docPreviewGrid.innerHTML = "";
                    return;
                }

                if (hasNonPhotoSelfie) {
                    if (selfieSummary) {
                        selfieSummary.innerHTML = '<span style="color:var(--bam-error-text); font-weight:700;">Non-image file! Upload a photo selfie only (JPG, PNG, WebP).</span>';
                    }
                    if (selfie) {
                        selfie.setCustomValidity("Only photo files (JPG, PNG, WebP) are allowed for selfie.");
                    }
                    if (selfiePreviewGrid) selfiePreviewGrid.innerHTML = "";
                    return;
                }

                renderDocPreviews(rawDocFiles);
                renderSelfiePreview(selfieFile);

                const totalSize = [...rawDocFiles, ...(selfieFile ? [selfieFile] : [])]
                    .reduce((total, file) => total + file.size, 0);
                const sizeMb = (bytes) => `${(bytes / (1024 * 1024)).toFixed(1)} MB`;

                if (summary) {
                    summary.innerHTML = rawDocFiles.length === 0
                        ? "No photos selected."
                        : `<span style="color:#1e5b3a; font-weight:600;">✓ ${rawDocFiles.length} photo${rawDocFiles.length === 1 ? "" : "s"} selected (${sizeMb(rawDocFiles.reduce((a,b)=>a+b.size,0))})</span>`;
                }
                if (selfieSummary) {
                    selfieSummary.innerHTML = selfieFile
                        ? `<span style="color:#1e5b3a; font-weight:600;">✓ Selfie attached (${sizeMb(selfieFile.size)})</span>`
                        : "No selfie selected.";
                }

                const invalidDocuments = rawDocFiles.length > maxPhotos
                    || rawDocFiles.some((file) => file.size > maxFileSize);
                const invalidSelfie = selfieFile !== null && selfieFile.size > maxFileSize;
                const invalidTotal = totalSize > maxTotalSize;

                if (photos) {
                    photos.setCustomValidity(invalidDocuments
                        ? "Choose up to 10 document photos, no larger than 5 MB each."
                        : invalidTotal ? "The combined document and selfie size must not exceed 30 MB." : "");
                }
                if (selfie) {
                    selfie.setCustomValidity(invalidSelfie
                        ? "The selfie must be no larger than 5 MB."
                        : invalidTotal ? "The combined document and selfie size must not exceed 30 MB." : "");
                }
            };

            photos?.addEventListener("change", validateSelectedPhotos);
            selfie?.addEventListener("change", validateSelectedPhotos);

            /* Final Form Submission Validation */
            form?.addEventListener("submit", (e) => {
                const submitBtn = document.getElementById("main-submit-btn");
                if (submitBtn?.classList.contains("is-sending")) {
                    e.preventDefault();
                    return;
                }
                if (isRegistration()) {
                    // Check Step 4 registration fields
                    const birth = document.getElementById("registration-birth-date");
                    const gender = document.getElementById("registration-gender");
                    const address = document.getElementById("registration-address");
                    const gName = document.getElementById("registration-guardian-name");
                    const gBirth = document.getElementById("registration-guardian-birthday");
                    const gPhone = document.getElementById("registration-guardian-phone");
                    const gOcc = document.getElementById("registration-guardian-occupation");
                    const moveIn = document.getElementById("registration-move-in");
                    const gcashName = document.getElementById("registration-gcash-name");
                    const gcashNum = document.getElementById("registration-gcash-number");
                    const rules = document.getElementById("rules-agreed");
                    const terms = document.getElementById("terms-agreed");

                    if (!birth?.value) {
                        e.preventDefault();
                        goToStep(4);
                        highlightField(birth, "Please enter your birth date.");
                        return;
                    }
                    if (!gender?.value) {
                        e.preventDefault();
                        goToStep(4);
                        highlightField(gender, "Please select your gender.");
                        return;
                    }
                    if (!address?.value.trim()) {
                        e.preventDefault();
                        goToStep(4);
                        highlightField(address, "Please enter your permanent address.");
                        return;
                    }
                    if (!gName?.value.trim()) {
                        e.preventDefault();
                        goToStep(4);
                        highlightField(gName, "Please provide your guardian's name.");
                        return;
                    }
                    if (!gBirth?.value) {
                        e.preventDefault();
                        goToStep(4);
                        highlightField(gBirth, "Please enter your guardian's birth date.");
                        return;
                    }
                    if (!gPhone?.value.trim()) {
                        e.preventDefault();
                        goToStep(4);
                        highlightField(gPhone, "Please enter your guardian's mobile number.");
                        return;
                    }
                    if (!gOcc?.value.trim()) {
                        e.preventDefault();
                        goToStep(4);
                        highlightField(gOcc, "Please enter your guardian's occupation.");
                        return;
                    }
                    if (!moveIn?.value) {
                        e.preventDefault();
                        goToStep(4);
                        highlightField(moveIn, "Please choose your target move-in date.");
                        return;
                    }

                    const rawDocFiles = photos ? [...photos.files] : [];
                    const selfieFile = selfie?.files[0] ?? null;

                    if (rawDocFiles.length === 0) {
                        e.preventDefault();
                        goToStep(4);
                        highlightField(docDropzone, "Please upload at least one valid ID photo.");
                        return;
                    }
                    if (!selfieFile) {
                        e.preventDefault();
                        goToStep(4);
                        highlightField(selfieDropzone, "Please take or upload a selfie for verification.");
                        return;
                    }
                    if (!gcashName?.value.trim()) {
                        e.preventDefault();
                        goToStep(4);
                        highlightField(gcashName, "Please enter your GCash account name for refund protection.");
                        return;
                    }
                    if (!gcashNum?.value.trim()) {
                        e.preventDefault();
                        goToStep(4);
                        highlightField(gcashNum, "Please enter your GCash mobile number.");
                        return;
                    }
                    if (!rules?.checked) {
                        e.preventDefault();
                        goToStep(4);
                        highlightField(rules.closest(".portal-login__consent"), "Please agree to the dormitory rules.");
                        return;
                    }
                    if (!terms?.checked) {
                        e.preventDefault();
                        goToStep(4);
                        highlightField(terms.closest(".portal-login__consent"), "Please agree to the reservation & deposit terms.");
                        return;
                    }
                } else {
                    // Check inquiry message
                    const msg = document.getElementById("registration-message");
                    if (!msg?.value.trim()) {
                        e.preventDefault();
                        goToStep(4);
                        highlightField(msg, "Please enter your question or inquiry message.");
                        return;
                    }
                }

                /* Validation passed — enter the sending state until the browser navigates */
                if (submitBtn) {
                    submitBtn.classList.add("is-sending");
                    submitBtn.disabled = true;
                    submitBtn.setAttribute("aria-busy", "true");
                    if (submitText) {
                        submitText.textContent = isRegistration()
                            ? "Submitting application…"
                            : "Sending inquiry…";
                    }
                }
            });

            /* Check server error on load to jump directly to problematic step */
            const serverError = document.getElementById("server-error-banner");
            if (serverError) {
                const errText = serverError.textContent.toLowerCase();
                if (errText.includes("name") || errText.includes("email") || errText.includes("phone")) {
                    goToStep(2);
                } else if (errText.includes("room") || errText.includes("bed")) {
                    goToStep(3);
                } else if (errText.includes("photo") || errText.includes("guardian") || errText.includes("birthday") || errText.includes("message") || errText.includes("rules") || errText.includes("terms")) {
                    goToStep(4);
                }
            } else {
                updateStepperUI();
            }
        })();
    </script>
</body>
</html>