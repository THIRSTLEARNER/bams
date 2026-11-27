<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="description" content="Sign in to your BAMStay tenant or administrator account.">
    <title>Sign in — BAMStay</title>
    <script>
        try {
            const savedTheme = localStorage.getItem("bamstay-theme");
            document.documentElement.dataset.theme = savedTheme === "dark" || savedTheme === "light"
                ? savedTheme
                : (window.matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light");
        } catch {
            document.documentElement.dataset.theme = window.matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light";
        }
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,400;0,500;0,600;0,700;1,400;1,500&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        /* ═══════════════════════════════════════════
           BAMStay Login — Dynamic Theme Engine
           ═══════════════════════════════════════════ */

        /* Light Mode Defaults */
        :root,
        :root[data-theme="light"] {
            color-scheme: light;
            --bam-burgundy: #761839;
            --bam-burgundy-deep: #4a0f23;
            --bam-burgundy-light: #9c284e;
            --bam-burgundy-glow: #c44b78;

            /* Scene background */
            --bam-scene-bg:
                radial-gradient(ellipse 120% 80% at 20% 10%, rgba(250,233,239,.95) 0%, transparent 60%),
                radial-gradient(ellipse 100% 70% at 85% 90%, rgba(251,241,236,.95) 0%, transparent 55%),
                radial-gradient(ellipse 70% 50% at 50% 50%, rgba(247,219,228,.45) 0%, transparent 60%),
                linear-gradient(135deg, #fffcfd 0%, #faf3f5 40%, #f5e6eb 100%);
            --bam-orb-1: radial-gradient(circle, rgba(226,138,167,.35) 0%, transparent 70%);
            --bam-orb-2: radial-gradient(circle, rgba(247,191,208,.4) 0%, transparent 70%);

            /* Brand */
            --bam-brand-icon-bg: linear-gradient(135deg, #761839, #521127);
            --bam-brand-icon-stroke: #fff;
            --bam-brand-icon-border: rgba(118,24,57,.15);
            --bam-brand-title: #761839;
            --bam-brand-sub: #7a6e74;

            /* Headings & Text */
            --bam-heading-color: #2b121b;
            --bam-heading-accent: #8c1e42;
            --bam-text-muted: #6f6368;
            --bam-body-text: #2b121b;

            /* Card */
            --bam-card-bg: linear-gradient(160deg, rgba(255,255,255,.62) 0%, rgba(255,255,255,.38) 100%);
            --bam-card-border: rgba(255,255,255,.65);
            --bam-card-shadow: 0 32px 64px -24px rgba(74,28,44,.22), 0 2px 8px rgba(74,28,44,.04), inset 0 1px 0 rgba(255,255,255,.9), inset 0 -1px 0 rgba(255,255,255,.25);

            /* Inputs */
            --bam-field-label: #524249;
            --bam-input-bg: #fff;
            --bam-input-border: #dfd1d7;
            --bam-input-text: #282127;
            --bam-input-placeholder: #a4979e;
            --bam-input-focus-border: #761839;
            --bam-input-focus-ring: rgba(118,24,57,.14);
            --bam-input-focus-shadow: rgba(118,24,57,.08);

            /* Password toggle */
            --bam-pw-color: #7a6e74;
            --bam-pw-hover-bg: rgba(118,24,57,.08);
            --bam-pw-hover-color: #761839;

            /* Links & Checkbox */
            --bam-remember-text: #524249;
            --bam-link: #761839;
            --bam-link-hover: #4a0f23;
            --bam-checkbox-accent: #761839;

            /* Submit Button */
            --bam-btn-gradient: linear-gradient(135deg, #8c1e42 0%, #761839 50%, #521127 100%);
            --bam-btn-text: #fff;
            --bam-btn-shadow: 0 16px 32px -12px rgba(118,24,57,.45);
            --bam-btn-shadow-hover: 0 20px 40px -12px rgba(118,24,57,.55);
            --bam-btn-shimmer: rgba(255,255,255,.3);

            /* QR Launch Button & Divider */
            --bam-divider-line: rgba(118,24,57,.15);
            --bam-divider-text: #8c7b83;
            --bam-qr-btn-bg: rgba(255,255,255,.9);
            --bam-qr-btn-border: rgba(118,24,57,.22);
            --bam-qr-btn-color: #761839;
            --bam-qr-btn-hover-bg: #fae9ef;
            --bam-qr-btn-hover-border: #761839;
            --bam-qr-btn-shadow: 0 8px 20px -8px rgba(118,24,57,.18);

            /* Camera Scanner */
            --bam-camera-bg: rgba(255,255,255,.94);
            --bam-camera-border: rgba(232,218,224,.95);
            --bam-camera-shadow: 0 20px 48px -16px rgba(118,24,57,.15);

            /* Error */
            --bam-error-text: #b3261e;
            --bam-error-bg: #fde8e8;
            --bam-error-border: rgba(179,38,30,.25);

            /* Theme Toggle Button */
            --bam-theme-btn-bg: rgba(255,255,255,.55);
            --bam-theme-btn-border: rgba(255,255,255,.7);
            --bam-theme-btn-color: #761839;
            --bam-theme-btn-hover-bg: rgba(255,255,255,.75);
            --bam-theme-btn-shadow: 0 8px 24px -12px rgba(74,28,44,.28), inset 0 1px 0 rgba(255,255,255,.85);

            /* Right Showcase */
            --bam-showcase-overlay:
                linear-gradient(135deg, rgba(74,15,35,.72) 0%, rgba(118,24,57,.48) 50%, rgba(45,10,24,.68) 100%),
                linear-gradient(to top, rgba(0,0,0,.45) 0%, transparent 60%);
            --bam-showcase-quote: #fff;
            --bam-feature-bg: rgba(255,255,255,.16);
            --bam-feature-border: rgba(255,255,255,.28);
            --bam-feature-hover-bg: rgba(255,255,255,.26);
            --bam-feature-icon-bg: linear-gradient(135deg, rgba(250,233,239,.35), rgba(255,255,255,.2));
            --bam-feature-icon-border: rgba(255,255,255,.35);
            --bam-feature-icon-stroke: #fae9ef;
            --bam-feature-title: #fff;
            --bam-feature-sub: rgba(255,255,255,.88);
        }

        /* Dark Mode Theme */
        :root[data-theme="dark"] {
            color-scheme: dark;
            --bam-burgundy: #e28aa7;
            --bam-burgundy-deep: #f7bfd0;
            --bam-burgundy-light: #ea9db8;
            --bam-burgundy-glow: #c44b78;

            /* Scene background */
            --bam-scene-bg:
                radial-gradient(ellipse 120% 80% at 20% 10%, #681532 0%, transparent 50%),
                radial-gradient(ellipse 100% 70% at 80% 90%, #420d1e 0%, transparent 50%),
                radial-gradient(ellipse 60% 50% at 50% 50%, #260713 0%, transparent 60%),
                linear-gradient(135deg, #18050c 0%, #290915 35%, #15040a 100%);
            --bam-orb-1: radial-gradient(circle, rgba(196,75,120,.35) 0%, transparent 70%);
            --bam-orb-2: radial-gradient(circle, rgba(169,50,96,.3) 0%, transparent 70%);

            /* Brand */
            --bam-brand-icon-bg: rgba(255,255,255,.12);
            --bam-brand-icon-stroke: #fff;
            --bam-brand-icon-border: rgba(255,255,255,.2);
            --bam-brand-title: #f7bfd0;
            --bam-brand-sub: rgba(255,255,255,.65);

            /* Headings & Text */
            --bam-heading-color: #fff;
            --bam-heading-accent: #e28aa7;
            --bam-text-muted: rgba(255,255,255,.7);
            --bam-body-text: #f6f0f3;

            /* Card */
            --bam-card-bg: linear-gradient(160deg, rgba(52,28,38,.62) 0%, rgba(32,16,24,.48) 100%);
            --bam-card-border: rgba(255,255,255,.12);
            --bam-card-shadow: 0 32px 64px -24px rgba(0,0,0,.6), 0 2px 8px rgba(0,0,0,.2), inset 0 1px 0 rgba(255,255,255,.1), inset 0 -1px 0 rgba(255,255,255,.03);

            /* Inputs */
            --bam-field-label: rgba(255,255,255,.75);
            --bam-input-bg: rgba(18,7,12,.75);
            --bam-input-border: rgba(226,138,167,.22);
            --bam-input-text: #fff;
            --bam-input-placeholder: rgba(255,255,255,.38);
            --bam-input-focus-border: #e28aa7;
            --bam-input-focus-ring: rgba(226,138,167,.18);
            --bam-input-focus-shadow: rgba(196,75,120,.2);

            /* Password toggle */
            --bam-pw-color: rgba(255,255,255,.55);
            --bam-pw-hover-bg: rgba(255,255,255,.1);
            --bam-pw-hover-color: #fff;

            /* Links & Checkbox */
            --bam-remember-text: rgba(255,255,255,.7);
            --bam-link: #e28aa7;
            --bam-link-hover: #f7bfd0;
            --bam-checkbox-accent: #e28aa7;

            /* Submit Button */
            --bam-btn-gradient: linear-gradient(135deg, #d87496 0%, #ab5474 50%, #761839 100%);
            --bam-btn-text: #fff;
            --bam-btn-shadow: 0 18px 36px -12px rgba(0,0,0,.75);
            --bam-btn-shadow-hover: 0 22px 42px -12px rgba(0,0,0,.85);
            --bam-btn-shimmer: rgba(255,255,255,.2);

            /* QR Launch Button & Divider */
            --bam-divider-line: rgba(255,255,255,.15);
            --bam-divider-text: rgba(255,255,255,.5);
            --bam-qr-btn-bg: rgba(255,255,255,.08);
            --bam-qr-btn-border: rgba(226,138,167,.25);
            --bam-qr-btn-color: #f7bfd0;
            --bam-qr-btn-hover-bg: rgba(226,138,167,.16);
            --bam-qr-btn-hover-border: #e28aa7;
            --bam-qr-btn-shadow: 0 8px 20px -8px rgba(0,0,0,.4);

            /* Camera Scanner */
            --bam-camera-bg: rgba(38,14,24,.85);
            --bam-camera-border: rgba(226,138,167,.22);
            --bam-camera-shadow: 0 20px 48px -16px rgba(0,0,0,.8);

            /* Error */
            --bam-error-text: #ffd6d1;
            --bam-error-bg: rgba(179,38,30,.28);
            --bam-error-border: rgba(255,180,171,.25);

            /* Theme Toggle Button */
            --bam-theme-btn-bg: rgba(255,255,255,.1);
            --bam-theme-btn-border: rgba(255,255,255,.2);
            --bam-theme-btn-color: #fff;
            --bam-theme-btn-hover-bg: rgba(255,255,255,.18);
            --bam-theme-btn-shadow: 0 4px 16px rgba(0,0,0,.4);

            /* Right Showcase */
            --bam-showcase-overlay:
                linear-gradient(135deg, rgba(30,6,16,.82) 0%, rgba(55,12,27,.62) 50%, rgba(20,4,10,.82) 100%),
                linear-gradient(to top, rgba(0,0,0,.55) 0%, transparent 60%);
            --bam-showcase-quote: #fff;
            --bam-feature-bg: rgba(255,255,255,.08);
            --bam-feature-border: rgba(255,255,255,.12);
            --bam-feature-hover-bg: rgba(255,255,255,.14);
            --bam-feature-icon-bg: linear-gradient(135deg, rgba(250,233,239,.2), rgba(255,255,255,.1));
            --bam-feature-icon-border: rgba(255,255,255,.15);
            --bam-feature-icon-stroke: #f7bfd0;
            --bam-feature-title: #fff;
            --bam-feature-sub: rgba(255,255,255,.7);
        }

        *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}

        [hidden] {
            display: none !important;
        }

        #password-login-card:has(#password-login-form[hidden]),
        #password-login-card[hidden] {
            display: none !important;
        }

        #password-login-card:has(#password-login-form[hidden]) ~ #login-qr-section {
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

        .login-scene {
            position: fixed; inset: 0; z-index: 0;
            background: var(--bam-scene-bg);
            transition: background .4s ease;
        }
        .login-scene::before, .login-scene::after {
            content: ""; position: absolute; border-radius: 50%;
            filter: blur(80px); opacity: .6;
            animation: orbFloat 14s ease-in-out infinite alternate;
            transition: background .4s ease;
        }
        .login-scene::before {
            width: 600px; height: 600px; top: -15%; left: -10%;
            background: var(--bam-orb-1);
        }
        .login-scene::after {
            width: 500px; height: 500px; bottom: -15%; right: -8%;
            background: var(--bam-orb-2);
            animation-delay: -7s; animation-direction: alternate-reverse;
        }
        @keyframes orbFloat {
            0%{transform:translate(0,0) scale(1)}
            33%{transform:translate(30px,-20px) scale(1.05)}
            66%{transform:translate(-20px,15px) scale(.95)}
            100%{transform:translate(15px,-10px) scale(1.02)}
        }

        .login-noise {
            position: fixed; inset: 0; z-index: 1; opacity: .025; pointer-events: none;
            background-image: url("data:image/svg+xml,%3Csvg viewBox='0 0 256 256' xmlns='http://www.w3.org/2000/svg'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.9' numOctaves='4' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)'/%3E%3C/svg%3E");
            background-repeat: repeat; background-size: 128px;
        }

        .login-wrapper {
            position: relative; z-index: 2;
            display: grid; grid-template-columns: 1fr 1fr;
            min-height: 100vh; min-height: 100svh;
        }

        .login-panel {
            display: flex; flex-direction: column; justify-content: center;
            padding: clamp(2rem, 5vw, 4rem);
        }
        .login-panel-inner { width: 100%; max-width: 420px; margin: 0 auto; }

        .login-brand {
            display: inline-flex; align-items: center; gap: .85rem;
            text-decoration: none; color: inherit; margin-bottom: 2.2rem;
            transition: opacity .2s;
        }
        .login-brand:hover { opacity: .9; }
        .login-brand-icon {
            width: 3rem; height: 3rem; display: grid; place-items: center;
            border-radius: 14px; background: var(--bam-brand-icon-bg);
            backdrop-filter: blur(12px); border: 1px solid var(--bam-brand-icon-border);
            box-shadow: 0 4px 14px rgba(118,24,57,.15);
            transition: transform .3s ease, background .3s ease;
        }
        .login-brand:hover .login-brand-icon { transform: rotate(-5deg) scale(1.05); }
        .login-brand-icon svg {
            width: 1.3rem; height: 1.3rem; fill: none;
            stroke: var(--bam-brand-icon-stroke); stroke-width: 1.8;
            stroke-linecap: round; stroke-linejoin: round;
        }
        .login-brand-text { display: flex; flex-direction: column; line-height: 1.1; }
        .login-brand-text strong {
            font-family: "Playfair Display", Georgia, serif;
            font-size: 1.8rem; font-weight: 700; letter-spacing: -.02em;
            color: var(--bam-brand-title); transition: color .3s;
        }
        .login-brand-text small {
            font-size: .7rem; font-weight: 600; letter-spacing: .22em;
            text-transform: uppercase; color: var(--bam-brand-sub); transition: color .3s;
        }

        .login-heading {
            font-family: "Playfair Display", Georgia, serif;
            font-size: clamp(2rem, 4vw, 2.8rem); font-weight: 500;
            line-height: 1.12; letter-spacing: -.02em; margin-bottom: .6rem;
            color: var(--bam-heading-color); transition: color .3s;
        }
        .login-heading em { font-style: italic; color: var(--bam-heading-accent); transition: color .3s; }
        .login-subtext { color: var(--bam-text-muted); font-size: .95rem; margin-bottom: 2rem; transition: color .3s; }

        .login-card {
            padding: 2rem; border-radius: 1.5rem;
            background: var(--bam-card-bg);
            backdrop-filter: blur(28px) saturate(1.25); -webkit-backdrop-filter: blur(28px) saturate(1.25);
            border: 1px solid var(--bam-card-border);
            box-shadow: var(--bam-card-shadow);
            transition: background .35s, border-color .35s, box-shadow .35s;
        }
        .login-form { display: flex; flex-direction: column; gap: 1.25rem; }

        .login-field { display: flex; flex-direction: column; gap: .4rem; }
        .login-field label {
            font-size: .8rem; font-weight: 600; letter-spacing: .04em;
            text-transform: uppercase; color: var(--bam-field-label); transition: color .3s;
        }
        .login-field-wrap { position: relative; }
        .login-field input[type="email"],
        .login-field input[type="password"],
        .login-field input[type="text"] {
            width: 100%; min-height: 3.2rem; padding: .9rem 1.1rem;
            border: 1px solid var(--bam-input-border); border-radius: .85rem;
            background: var(--bam-input-bg); color: var(--bam-input-text);
            font: inherit; font-size: .95rem;
            transition: border-color .25s, box-shadow .25s, background-color .25s, color .25s;
        }
        .login-field input::placeholder { color: var(--bam-input-placeholder); transition: color .25s; }
        .login-field input:hover { border-color: var(--bam-input-focus-border); }
        .login-field input:focus {
            outline: none; border-color: var(--bam-input-focus-border);
            box-shadow: 0 0 0 4px var(--bam-input-focus-ring), 0 0 20px var(--bam-input-focus-shadow);
        }

        .login-pw-toggle {
            position: absolute; top: 50%; right: .5rem; transform: translateY(-50%);
            width: 2.2rem; height: 2.2rem; display: grid; place-items: center;
            border: 0; border-radius: .6rem; background: transparent;
            color: var(--bam-pw-color); cursor: pointer;
            transition: background .2s, color .2s;
        }
        .login-pw-toggle:hover { background: var(--bam-pw-hover-bg); color: var(--bam-pw-hover-color); }
        .login-pw-toggle svg { width: 1.2rem; height: 1.2rem; fill: none; stroke: currentColor; stroke-width: 1.7; stroke-linecap: round; stroke-linejoin: round; }
        .login-field input[type="password"],
        .login-field input[type="text"] { padding-right: 3.2rem; }

        .login-options { display: flex; align-items: center; justify-content: space-between; gap: 1rem; }
        .login-remember {
            display: inline-flex; align-items: center; gap: .5rem;
            font-size: .82rem; color: var(--bam-remember-text); cursor: pointer; transition: color .3s;
        }
        .login-remember input { width: 1.1rem; height: 1.1rem; accent-color: var(--bam-checkbox-accent); cursor: pointer; }
        .login-forgot {
            font-size: .82rem; color: var(--bam-link); text-decoration: none;
            border-bottom: 1px solid transparent; transition: border-color .2s, color .2s;
        }
        .login-forgot:hover { color: var(--bam-link-hover); border-bottom-color: currentColor; }

        .login-error {
            display: flex; align-items: flex-start; gap: .55rem;
            padding: .75rem 1rem; border-radius: .75rem;
            background: var(--bam-error-bg); border: 1px solid var(--bam-error-border);
            color: var(--bam-error-text); font-size: .85rem; line-height: 1.5;
            backdrop-filter: blur(8px);
            animation: errorShake .5s cubic-bezier(.36,.07,.19,.97) both;
            transition: background .3s, color .3s, border-color .3s;
        }
        .login-error svg {
            flex: none; width: 1.1rem; height: 1.1rem; margin-top: .1rem;
            stroke: currentColor; stroke-width: 1.8; stroke-linecap: round;
            stroke-linejoin: round; fill: none;
        }
        @keyframes errorShake {
            0%,100%{transform:translateX(0)}15%{transform:translateX(-6px)}30%{transform:translateX(5px)}
            45%{transform:translateX(-4px)}60%{transform:translateX(3px)}75%{transform:translateX(-2px)}
        }

        /* Invalid fields: pulsing wine border, tied to the error banner */
        .login-field-wrap input[aria-invalid="true"] {
            border-color: var(--bam-error-border);
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--bam-error-text) 12%, transparent);
            animation: loginFieldInvalid 1.6s ease-in-out 2;
        }
        @keyframes loginFieldInvalid {
            0%,100% { box-shadow: 0 0 0 3px color-mix(in srgb, var(--bam-error-text) 12%, transparent); }
            50% { box-shadow: 0 0 0 5px color-mix(in srgb, var(--bam-error-text) 22%, transparent); }
        }

        /* Caps Lock hint appears under the password field */
        .login-capslock {
            display: flex; align-items: center; gap: .45rem;
            margin: .35rem 0 0; padding: .4rem .65rem;
            border: 1px solid rgba(184,134,11,.35); border-radius: .65rem;
            background: rgba(255,251,235,.85); color: #8a6a0a;
            font-size: .78rem; line-height: 1.35;
            animation: capslockIn 220ms ease-out both;
        }
        :root[data-theme="dark"] .login-capslock {
            border-color: rgba(240,200,90,.35); background: rgba(240,200,90,.1); color: #f0d878;
        }
        .login-capslock svg { flex: none; width: 1rem; height: 1rem; fill: currentColor; }
        .login-capslock[hidden] { display: none; }
        @keyframes capslockIn {
            from { opacity: 0; transform: translateY(-4px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .login-submit {
            position: relative; width: 100%; min-height: 3.2rem; margin-top: .35rem;
            display: inline-flex; align-items: center; justify-content: center; gap: .55rem;
            border: 0; border-radius: .85rem; padding: .95rem 1.5rem;
            background: var(--bam-btn-gradient); background-size: 200% 200%;
            color: var(--bam-btn-text); font: inherit; font-size: .9rem; font-weight: 600;
            letter-spacing: .08em; text-transform: uppercase; cursor: pointer; overflow: hidden;
            box-shadow: var(--bam-btn-shadow), inset 0 1px 0 rgba(255,255,255,.15);
            transition: transform .25s, box-shadow .25s, background-position .4s;
            animation: btnGradient 4s ease infinite;
        }
        .login-submit-text { position: relative; z-index: 1; }
        .login-submit-loading { display: inline-flex; align-items: center; gap: .32rem; z-index: 1; }
        .login-submit-loading[hidden] { display: none; }
        .login-submit-loading span {
            width: .45rem; height: .45rem; border-radius: 9999px;
            background: currentColor; opacity: .45;
            animation: loginDotPulse 1.1s ease-in-out infinite;
        }
        .login-submit-loading span:nth-child(2) { animation-delay: .18s; }
        .login-submit-loading span:nth-child(3) { animation-delay: .36s; }
        @keyframes loginDotPulse {
            0%, 70%, 100% { transform: translateY(0); opacity: .45; }
            35% { transform: translateY(-.32rem); opacity: 1; }
        }
        .login-submit.is-loading { cursor: wait; pointer-events: none; }
        .login-submit.is-loading:hover { transform: none; }
        .login-submit.is-loading::after { animation: none; opacity: 0; }
        .login-submit:hover { transform: translateY(-2px); box-shadow: var(--bam-btn-shadow-hover), inset 0 1px 0 rgba(255,255,255,.25); }
        .login-submit:active { transform: translateY(0); }
        @keyframes btnGradient { 0%,100%{background-position:0% 50%} 50%{background-position:100% 50%} }
        .login-submit::after {
            content: ""; position: absolute; top: 0; left: -100%; width: 60%; height: 100%;
            background: linear-gradient(90deg, transparent 0%, var(--bam-btn-shimmer) 50%, transparent 100%);
            animation: shimmerSweep 3s ease-in-out infinite; pointer-events: none;
        }
        @keyframes shimmerSweep { 0%{left:-100%} 100%{left:200%} }

        /* ── Divider ── */
        .login-divider {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin: 1.5rem 0 .75rem;
            color: var(--bam-divider-text);
            font-size: .78rem;
            text-transform: uppercase;
            letter-spacing: .08em;
        }
        .login-divider::before,
        .login-divider::after {
            content: "";
            flex: 1;
            height: 1px;
            background: var(--bam-divider-line);
        }

        /* ── QR Launch Button ── */
        .login-qr-launch {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: .75rem;
            width: 100%;
            min-height: 3.1rem;
            padding: .85rem 1.4rem;
            border-radius: .85rem;
            border: 1px solid var(--bam-qr-btn-border);
            background: var(--bam-qr-btn-bg);
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
            color: var(--bam-qr-btn-color);
            font: inherit;
            font-size: .88rem;
            font-weight: 600;
            cursor: pointer;
            box-shadow: var(--bam-qr-btn-shadow);
            transition: background .25s ease, border-color .25s ease, color .25s ease, transform .25s ease, box-shadow .25s ease;
        }
        .login-qr-launch:hover {
            background: var(--bam-qr-btn-hover-bg);
            border-color: var(--bam-qr-btn-hover-border);
            transform: translateY(-1px);
            box-shadow: 0 12px 28px -10px rgba(118,24,57,.25);
        }
        .login-qr-launch:active {
            transform: translateY(0);
        }
        .login-qr-launch .qr-icon {
            width: 1.25rem;
            height: 1.25rem;
            fill: currentColor;
            flex-shrink: 0;
            transition: transform .25s ease;
        }
        .login-qr-launch:hover .qr-icon {
            transform: scale(1.1);
        }

        /* ── Camera Scanner Section ── */
        .login-camera-panel {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: .85rem;
            margin-top: 1rem;
            padding: 1.25rem;
            border-radius: 1.5rem;
            background: var(--bam-camera-bg);
            backdrop-filter: blur(24px);
            -webkit-backdrop-filter: blur(24px);
            border: 1px solid var(--bam-camera-border);
            box-shadow: var(--bam-camera-shadow);
            animation: scaleIn .35s cubic-bezier(.22,1,.36,1) both;
        }
        .camera-preview-wrap {
            position: relative;
            width: 100%;
            max-width: 320px;
            aspect-ratio: 4 / 3;
            border-radius: 1rem;
            overflow: hidden;
            background: #110e10;
            box-shadow: inset 0 0 0 1px rgba(255,255,255,.1);
        }
        .camera-preview-wrap video {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: cover;
            /* Mirror the preview horizontally (selfie-style). Scanning reads the
               raw video frames, so QR decoding is unaffected by the flip. */
            transform: scaleX(-1);
        }
        /* Scanner targeting overlay */
        .camera-scanner-frame {
            position: absolute;
            inset: 15%;
            pointer-events: none;
        }
        .scanner-corner {
            position: absolute;
            width: 18px;
            height: 18px;
            border-color: #f7bfd0;
            border-style: solid;
        }
        .corner-tl { top: 0; left: 0; border-width: 3px 0 0 3px; border-top-left-radius: 4px; }
        .corner-tr { top: 0; right: 0; border-width: 3px 3px 0 0; border-top-right-radius: 4px; }
        .corner-bl { bottom: 0; left: 0; border-width: 0 0 3px 3px; border-bottom-left-radius: 4px; }
        .corner-br { bottom: 0; right: 0; border-width: 0 3px 3px 0; border-bottom-right-radius: 4px; }
        .scanner-line {
            position: absolute;
            left: 0; right: 0;
            height: 2px;
            background: linear-gradient(90deg, transparent, #ff4081, #fff, #ff4081, transparent);
            box-shadow: 0 0 8px #ff4081;
            animation: scannerSweep 2.5s ease-in-out infinite;
        }
        @keyframes scannerSweep {
            0% { top: 0; opacity: 0; }
            10% { opacity: 1; }
            90% { opacity: 1; }
            100% { top: 100%; opacity: 0; }
        }
        .camera-status {
            margin: 0;
            font-size: .82rem;
            color: var(--bam-text-muted);
            text-align: center;
            max-width: 280px;
            line-height: 1.45;
        }
        .login-camera-stop {
            display: inline-flex;
            align-items: center;
            gap: .5rem;
            min-height: 2.4rem;
            padding: .45rem 1.15rem;
            border-radius: 999px;
            border: 1px solid var(--bam-input-border);
            background: var(--bam-card-bg);
            color: var(--bam-link);
            font: inherit;
            font-size: .8125rem;
            font-weight: 500;
            cursor: pointer;
            transition: all .2s ease;
        }
        .login-camera-stop:hover {
            border-color: var(--bam-burgundy);
            background: var(--bam-qr-btn-hover-bg);
        }
        .login-camera-stop svg {
            width: .95rem;
            height: .95rem;
            stroke: currentColor;
            stroke-width: 2;
            fill: none;
        }

        /* ── QR Consume Form Card ── */
        .qr-card {
            margin-top: 1rem;
            display: flex;
            flex-direction: column;
            gap: 1.1rem;
            animation: scaleIn .35s cubic-bezier(.22,1,.36,1) both;
        }
        .qr-badge-lead {
            display: inline-flex;
            align-items: center;
            gap: .5rem;
            padding: .5rem .85rem;
            border-radius: .65rem;
            background: rgba(46,139,105,.12);
            border: 1px solid rgba(46,139,105,.25);
            color: #2e8b69;
            font-size: .82rem;
            font-weight: 500;
            line-height: 1.4;
        }
        :root[data-theme="dark"] .qr-badge-lead {
            background: rgba(46,139,105,.2);
            border-color: rgba(46,139,105,.35);
            color: #7ee2b8;
        }
        .qr-back-btn {
            background: transparent;
            border: 0;
            color: var(--bam-text-muted);
            font: inherit;
            font-size: .82rem;
            cursor: pointer;
            text-align: center;
            text-decoration: underline;
            margin-top: .25rem;
            transition: color .2s ease;
        }
        .qr-back-btn:hover {
            color: var(--bam-link);
        }

        /* ── Footer ── */
        .login-footer { margin-top: 1.5rem; text-align: center; }
        .login-footer p { font-size: .85rem; color: var(--bam-text-muted); transition: color .3s; }
        .login-footer p+p { margin-top: .35rem; }
        .login-footer a { color: var(--bam-link); text-decoration: none; font-weight: 500; border-bottom: 1px solid transparent; transition: border-color .2s, color .2s; }
        .login-footer a:hover { color: var(--bam-link-hover); border-bottom-color: currentColor; }

        .login-showcase {
            position: relative; display: flex; align-items: center; justify-content: center;
            padding: clamp(2rem, 3vw, 3rem); overflow: hidden;
        }
        .login-slideshow { position: absolute; inset: 0; }
        .login-slideshow img {
            position: absolute; inset: 0; width: 100%; height: 100%;
            object-fit: cover; opacity: 0;
            transition: opacity 1.4s cubic-bezier(.22,1,.36,1);
            filter: brightness(.65) saturate(1.2);
        }
        .login-slideshow img.is-active { opacity: 1; }
        .login-showcase::before {
            content: ""; position: absolute; inset: 0; z-index: 1;
            background: var(--bam-showcase-overlay);
            pointer-events: none; transition: background .4s;
        }
        .login-showcase-content {
            position: relative; z-index: 2; width: 100%; max-width: 380px; text-align: center;
        }
        .showcase-quote {
            font-family: "Playfair Display", Georgia, serif;
            font-size: clamp(1.8rem, 2.8vw, 2.4rem); font-style: italic; font-weight: 400;
            line-height: 1.2; margin-bottom: 2.5rem; color: var(--bam-showcase-quote);
            text-shadow: 0 4px 20px rgba(0,0,0,.4); transition: color .3s;
        }
        .showcase-features { display: flex; flex-direction: column; gap: .75rem; list-style: none; }
        .showcase-features li {
            display: flex; align-items: center; gap: .85rem; padding: .85rem 1rem;
            border-radius: 1rem; background: var(--bam-feature-bg);
            backdrop-filter: blur(14px); border: 1px solid var(--bam-feature-border);
            transition: background .3s, transform .3s, border-color .3s;
        }
        .showcase-features li:hover { background: var(--bam-feature-hover-bg); transform: translateX(4px); }
        .feature-icon {
            width: 2.6rem; height: 2.6rem; flex: none; display: grid; place-items: center;
            border-radius: 50%; background: var(--bam-feature-icon-bg);
            border: 1px solid var(--bam-feature-icon-border); transition: background .3s;
        }
        .feature-icon svg { width: 1.15rem; height: 1.15rem; fill: none; stroke: var(--bam-feature-icon-stroke); stroke-width: 1.7; stroke-linecap: round; stroke-linejoin: round; transition: stroke .3s; }
        .feature-text strong {
            display: block; font-family: "Playfair Display", Georgia, serif;
            font-size: 1rem; font-weight: 600; color: var(--bam-feature-title); text-align: left; transition: color .3s;
        }
        .feature-text span { font-size: .78rem; color: var(--bam-feature-sub); text-align: left; display: block; transition: color .3s; }

        .login-theme-toggle {
            position: fixed; top: 1.25rem; right: 1.25rem; z-index: 10;
            display: inline-flex; align-items: center; justify-content: center;
            width: 2.75rem; height: 2.75rem;
            border: 1px solid var(--bam-theme-btn-border); border-radius: 50%;
            background: var(--bam-theme-btn-bg); backdrop-filter: blur(14px);
            color: var(--bam-theme-btn-color); box-shadow: var(--bam-theme-btn-shadow);
            cursor: pointer;
            transition: background .25s, transform .25s, border-color .25s, color .25s, box-shadow .25s;
        }
        .login-theme-toggle:hover { background: var(--bam-theme-btn-hover-bg); transform: rotate(15deg) scale(1.05); }
        .login-theme-toggle svg { width: 1.2rem; height: 1.2rem; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; fill: none; display: block; }
        .login-theme-toggle .theme-icon-moon { display: none; }
        .login-theme-toggle[aria-pressed="true"] .theme-icon-sun { display: none; }
        .login-theme-toggle[aria-pressed="true"] .theme-icon-moon { display: block; }

        :focus-visible { outline: 2px solid var(--bam-burgundy); outline-offset: 3px; }

        @keyframes fadeUp { from{opacity:0;transform:translateY(24px)} to{opacity:1;transform:translateY(0)} }
        @keyframes fadeIn { from{opacity:0} to{opacity:1} }
        @keyframes slideLeft { from{opacity:0;transform:translateX(30px)} to{opacity:1;transform:translateX(0)} }
        @keyframes scaleIn { from{opacity:0;transform:scale(.94)} to{opacity:1;transform:scale(1)} }
        .login-brand{animation:fadeUp .6s cubic-bezier(.22,1,.36,1) .1s both}
        .login-heading{animation:fadeUp .7s cubic-bezier(.22,1,.36,1) .2s both}
        .login-subtext{animation:fadeUp .6s cubic-bezier(.22,1,.36,1) .3s both}
        .login-card{animation:scaleIn .7s cubic-bezier(.22,1,.36,1) .35s both}
        .login-qr-section{animation:fadeUp .5s cubic-bezier(.22,1,.36,1) .45s both}
        .login-footer{animation:fadeUp .5s cubic-bezier(.22,1,.36,1) .55s both}
        .login-showcase-content{animation:fadeIn .8s ease .3s both}
        .showcase-features li:nth-child(1){animation:slideLeft .5s cubic-bezier(.22,1,.36,1) .5s both}
        .showcase-features li:nth-child(2){animation:slideLeft .5s cubic-bezier(.22,1,.36,1) .65s both}
        .showcase-features li:nth-child(3){animation:slideLeft .5s cubic-bezier(.22,1,.36,1) .8s both}

        @media(max-width:800px){
            .login-wrapper{grid-template-columns:1fr;min-height:100svh}
            .login-showcase{display:none}
            .login-panel{padding:2.5rem 1.5rem;min-height:100svh}
            .login-brand{margin-bottom:1.5rem}
            .login-heading{font-size:1.85rem}
        }
        @media(max-width:480px){
            .login-panel{padding:1.75rem 1.15rem}
            .login-card{padding:1.5rem;border-radius:1.25rem}
            .login-options{flex-direction:column;align-items:flex-start;gap:.5rem}
        }
        @media(prefers-reduced-motion:reduce){
            *,*::before,*::after{animation-duration:.01ms!important;animation-iteration-count:1!important;transition-duration:.01ms!important}
            .login-brand,.login-heading,.login-subtext,.login-card,.login-footer,.login-showcase-content,.showcase-features li,.login-error,.login-qr-section{opacity:1!important;transform:none!important}
        }
    </style>
</head>
<body>
    <div class="login-scene" aria-hidden="true"></div>
    <div class="login-noise" aria-hidden="true"></div>

    <button type="button" class="login-theme-toggle" data-theme-toggle aria-pressed="false" aria-label="Switch to dark mode">
        <svg class="theme-icon theme-icon-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4.25"/><path d="M12 2.75v2.5M12 18.75v2.5M4.75 12h-2.5M21.75 12h-2.5M6.17 6.17 4.4 4.4M19.6 19.6l-1.77-1.77M17.83 6.17l1.77-1.77M4.4 19.6l1.77-1.77"/></svg>
        <svg class="theme-icon theme-icon-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 14.2A8.25 8.25 0 1 1 9.8 4a6.6 6.6 0 0 0 10.2 10.2Z"/></svg>
    </button>

    <main class="login-wrapper">
        <section class="login-panel" aria-labelledby="login-title">
            <div class="login-panel-inner">
                <a class="login-brand" href="/index.php" aria-label="BAMStay Ladies' Dormitory, home">
                    <span class="login-brand-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24"><path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg>
                    </span>
                    <span class="login-brand-text"><strong>BAMStay</strong><small>Ladies' Dormitory</small></span>
                </a>

                <h1 id="login-title" class="login-heading">Welcome back,<br><em>your room is waiting.</em></h1>
                <p class="login-subtext" id="login-lead">Sign in to check your bills, payments, and room details.</p>

                <!-- Standard Password Login Card -->
                <div class="login-card" id="password-login-card">
                    <form class="login-form" id="password-login-form" method="post" action="{{ route('login') }}">
                        <input type="hidden" name="csrf_token" value="{{ $csrfToken }}">

                        <div class="login-field">
                            <label for="login-identifier">Username or email</label>
                            <div class="login-field-wrap">
                                <input id="login-identifier" type="text" name="identifier" autocomplete="username" placeholder="Your username or email" required value="{{ $identifier }}"@if($error !== '') aria-describedby="login-error" aria-invalid="true" @endif>
                            </div>
                        </div>

                        <div class="login-field">
                            <label for="login-password">Password</label>
                            <div class="login-field-wrap">
                                <input id="login-password" type="password" name="password" autocomplete="current-password" placeholder="Enter your password" required @if($error !== '') aria-describedby="login-error" aria-invalid="true" @endif>
                                <button type="button" class="login-pw-toggle" aria-label="Show password" aria-pressed="false" aria-controls="login-password">
                                    <svg class="eye-open" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <svg class="eye-closed" viewBox="0 0 24 24" aria-hidden="true" style="display:none"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                                </button>
                            </div>
                        </div>

                        <p class="login-capslock" id="login-capslock" hidden>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 4 8v2h16V8l-8-5zM4 12h16v2h-2v6h-3v-6h-6v6H6v-6H4z"/></svg>
                            <span>Caps Lock is on — your password may not match.</span>
                        </p>

                        <div class="login-options">
                            <label class="login-remember">
                                <input type="checkbox" name="remember" value="1" {{ $remember ? 'checked' : '' }}>
                                <span>Keep me signed in</span>
                            </label>
                            <a href="/forgot_password.php" class="login-forgot">Forgot password?</a>
                        </div>

                        @if($error !== '')
                            <p id="login-error" class="login-error" role="alert">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16.5h.01"/></svg>
                                <span>{{ $error }}</span>
                            </p>
                        @endif

                        <button type="submit" class="login-submit">
                            <span class="login-submit-text">Sign in</span>
                            <span class="login-submit-loading" hidden aria-hidden="true">
                                <span></span><span></span><span></span>
                            </span>
                        </button>
                    </form>
                </div>

                <!-- QR Sign-In Section -->
                <div class="login-qr-section" id="login-qr-section">
                    <div class="login-divider">
                        <span>or quick access</span>
                    </div>

                    <button class="login-qr-launch" id="qr-camera-start" type="button">
                        <svg class="qr-icon" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M3 3h7v7H3V3zm2 2v3h3V5H5zm9-2h7v7h-7V3zm2 2v3h3V5h-3zM3 14h7v7H3v-7zm2 2v3h3v-3H5zm9-2h2v2h-2v-2zm4 0h3v2h-3v-2zm-2 2h2v2h-2v-2zm4 0h1v4h-3v-2h2v-2zm-4 2h2v3h-4v-1h2v-2zm2 2h2v1h-2v-1z"/>
                        </svg>
                        <span>Sign in with tenant QR code</span>
                    </button>

                    <!-- Camera Scanner Container -->
                    <section class="login-camera-panel" id="qr-camera-panel" aria-label="Scan tenant sign-in QR code" hidden>
                        <div class="camera-preview-wrap">
                            <video id="qr-camera-video" playsinline muted aria-label="Camera preview for scanning a tenant QR code"></video>
                            <div class="camera-scanner-frame" aria-hidden="true">
                                <span class="scanner-corner corner-tl"></span>
                                <span class="scanner-corner corner-tr"></span>
                                <span class="scanner-corner corner-bl"></span>
                                <span class="scanner-corner corner-br"></span>
                                <span class="scanner-line"></span>
                            </div>
                        </div>
                        <p class="camera-status" id="qr-camera-status" role="status" aria-live="polite">Position the tenant QR code inside the camera view.</p>
                        <button class="login-camera-stop" id="qr-camera-stop" type="button" hidden>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
                            <span>Close Camera</span>
                        </button>
                    </section>
                </div>

                <!-- QR Verified / Password Form -->
                <form class="login-card qr-card" id="qr-login-form" method="post" action="{{ route('tenant.qr.consume') }}" @if(($qrToken ?? '') === '') hidden @endif>
                    <input type="hidden" name="csrf_token" value="{{ $csrfToken }}">
                    <input type="hidden" name="qr_login" value="{{ $qrToken ?? '' }}">
                    <div class="qr-badge-lead">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                        <span>QR verified! Enter your password to continue.</span>
                    </div>
                    <div class="login-field">
                        <label for="qr-login-password">Password</label>
                        <div class="login-field-wrap">
                            <input id="qr-login-password" type="password" name="password" autocomplete="current-password" placeholder="Enter your password" required>
                        </div>
                    </div>
                    <button type="submit" class="login-submit">
                        <span class="login-submit-text">Continue as tenant</span>
                        <span class="login-submit-loading" hidden aria-hidden="true">
                            <span></span><span></span><span></span>
                        </span>
                    </button>
                    <button type="button" class="qr-back-btn" id="qr-back-to-password">Back to standard sign-in</button>
                </form>

                @if($qrError !== '')
                    <p class="login-error" role="alert" style="margin-top:1rem;">{{ $qrError }}</p>
                @endif

                <div class="login-footer">
                    <p id="login-registration-link">Need a tenant account? <a href="/register.php">Request registration</a></p>
                    <p id="login-back-link"><a href="/index.php">← Back to BAMStay website</a></p>
                </div>
            </div>
        </section>

        <aside class="login-showcase" aria-label="BAMStay dormitory photo slideshow">
            <div class="login-slideshow portal-login__slideshow" aria-hidden="true">
                <img class="is-active" src="/assets/images/gallery-living-room-seating.webp" alt="" loading="eager">
                <img src="/assets/images/gallery-hallway.webp" alt="" loading="lazy">
                <img src="/assets/images/gallery-kitchen.webp" alt="" loading="lazy">
                <img src="/assets/images/gallery-balcony.webp" alt="" loading="lazy">
            </div>
            <div class="login-showcase-content">
                <p class="showcase-quote">"More than a room,<br>it's your home."</p>
                <ul class="showcase-features">
                    <li>
                        <span class="feature-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3 4 6v6c0 4.5 3.2 7.8 8 9 4.8-1.2 8-4.5 8-9V6z"/></svg></span>
                        <span class="feature-text"><strong>Safe &amp; Secure</strong><span>CCTV and secured gate</span></span>
                    </li>
                    <li>
                        <span class="feature-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M2 9a15 15 0 0 1 20 0M5 12.5a10 10 0 0 1 14 0M8.5 16a5 5 0 0 1 7 0"/><circle cx="12" cy="19.5" r=".8"/></svg></span>
                        <span class="feature-text"><strong>Free WiFi</strong><span>Stay connected for study</span></span>
                    </li>
                    <li>
                        <span class="feature-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M13 2 4 14h7l-1 8 9-12h-7z"/></svg></span>
                        <span class="feature-text"><strong>Unli-Electric</strong><span>Included in your rent</span></span>
                    </li>
                </ul>
            </div>
        </aside>
    </main>

    <script src="/assets/js/vendor/jsQR.js?v={{ filemtime(base_path('assets/js/vendor/jsQR.js')) }}" defer></script>
    <script src="/assets/js/login.js?v={{ filemtime(base_path('assets/js/login.js')) }}" defer></script>
    <script src="/assets/js/theme-toggle.js?v={{ filemtime(base_path('assets/js/theme-toggle.js')) }}" defer></script>
    <script>
    "use strict";
    document.addEventListener("DOMContentLoaded", () => {
        /* Password show/hide toggle */
        const pwToggle = document.querySelector(".login-pw-toggle");
        const pwInput = document.getElementById("login-password");
        if (pwToggle && pwInput) {
            pwToggle.addEventListener("click", () => {
                const shown = pwInput.type === "text";
                pwInput.type = shown ? "password" : "text";
                pwToggle.setAttribute("aria-pressed", String(!shown));
                pwToggle.setAttribute("aria-label", shown ? "Show password" : "Hide password");
                pwToggle.querySelector(".eye-open").style.display = shown ? "" : "none";
                pwToggle.querySelector(".eye-closed").style.display = shown ? "none" : "";
                pwInput.focus();
            });
        }

        /* Return to password login from QR mode */
        const qrBackBtn = document.getElementById("qr-back-to-password");
        const qrForm = document.getElementById("qr-login-form");
        const pwCard = document.getElementById("password-login-card");
        const qrSection = document.getElementById("login-qr-section");
        const qrStartBtn = document.getElementById("qr-camera-start");

        if (qrBackBtn) {
            qrBackBtn.addEventListener("click", () => {
                if (qrForm) qrForm.hidden = true;
                if (pwCard) pwCard.hidden = false;
                if (qrSection) qrSection.hidden = false;
                if (qrStartBtn) qrStartBtn.hidden = false;
                document.getElementById("login-registration-link")?.removeAttribute("hidden");
                document.getElementById("login-back-link")?.removeAttribute("hidden");
                const title = document.getElementById("login-title");
                if (title) title.innerHTML = "Welcome back,<br><em>your room is waiting.</em>";
                const lead = document.getElementById("login-lead");
                if (lead) lead.textContent = "Sign in to check your bills, payments, and room details.";
            });
        }
    });
    </script>
</body>
</html>
