<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="description" content="Verify your BAMStay sign-in with your authenticator app.">
    <title>Verify sign-in — BAMStay</title>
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
            --bam-card-bg: rgba(255,255,255,.88);
            --bam-card-border: rgba(232,218,224,.9);
            --bam-card-shadow: 0 24px 60px -20px rgba(118,24,57,.14), 0 8px 24px -8px rgba(0,0,0,.05), inset 0 1px 0 rgba(255,255,255,.95);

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

            /* Camera Scanner */
            --bam-camera-bg: rgba(255,255,255,.94);
            --bam-camera-border: rgba(232,218,224,.95);
            --bam-camera-shadow: 0 20px 48px -16px rgba(118,24,57,.15);

            /* Error */
            --bam-error-text: #b3261e;
            --bam-error-bg: #fde8e8;
            --bam-error-border: rgba(179,38,30,.25);

            /* Theme Toggle Button */
            --bam-theme-btn-bg: rgba(255,255,255,.9);
            --bam-theme-btn-border: rgba(118,24,57,.18);
            --bam-theme-btn-color: #761839;
            --bam-theme-btn-hover-bg: #fae9ef;
            --bam-theme-btn-shadow: 0 4px 16px rgba(118,24,57,.12);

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
            --bam-card-bg: rgba(38,14,24,.7);
            --bam-card-border: rgba(226,138,167,.22);
            --bam-card-shadow: 0 32px 64px -24px rgba(0,0,0,.75), inset 0 1px 0 rgba(255,255,255,.08);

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
            font-size: 1.6rem; font-weight: 700; letter-spacing: -.02em;
            color: var(--bam-brand-title); transition: color .3s;
        }
        .login-brand-text small {
            font-size: .6rem; font-weight: 600; letter-spacing: .22em;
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
            backdrop-filter: blur(24px); -webkit-backdrop-filter: blur(24px);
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

        .login-code-input {
            text-align: center;
            letter-spacing: .35em;
            font-size: 1.35rem !important;
            font-weight: 600 !important;
            padding-left: 1.5rem !important;
        }

        .login-error {
            padding: .75rem 1rem; border-radius: .75rem;
            background: var(--bam-error-bg); border: 1px solid var(--bam-error-border);
            color: var(--bam-error-text); font-size: .85rem; line-height: 1.5;
            backdrop-filter: blur(8px);
            animation: errorShake .5s cubic-bezier(.36,.07,.19,.97) both;
            transition: background .3s, color .3s, border-color .3s;
        }
        @keyframes errorShake {
            0%,100%{transform:translateX(0)}15%{transform:translateX(-6px)}30%{transform:translateX(5px)}
            45%{transform:translateX(-4px)}60%{transform:translateX(3px)}75%{transform:translateX(-2px)}
        }

        .login-submit {
            position: relative; width: 100%; min-height: 3.2rem; margin-top: .35rem;
            border: 0; border-radius: .85rem; padding: .95rem 1.5rem;
            background: var(--bam-btn-gradient); background-size: 200% 200%;
            color: var(--bam-btn-text); font: inherit; font-size: .9rem; font-weight: 600;
            letter-spacing: .08em; text-transform: uppercase; cursor: pointer; overflow: hidden;
            box-shadow: var(--bam-btn-shadow), inset 0 1px 0 rgba(255,255,255,.15);
            transition: transform .25s, box-shadow .25s, background-position .4s;
            animation: btnGradient 4s ease infinite;
        }
        .login-submit:hover { transform: translateY(-2px); box-shadow: var(--bam-btn-shadow-hover), inset 0 1px 0 rgba(255,255,255,.25); }
        .login-submit:active { transform: translateY(0); }
        @keyframes btnGradient { 0%,100%{background-position:0% 50%} 50%{background-position:100% 50%} }
        .login-submit::after {
            content: ""; position: absolute; top: 0; left: -100%; width: 60%; height: 100%;
            background: linear-gradient(90deg, transparent 0%, var(--bam-btn-shimmer) 50%, transparent 100%);
            animation: shimmerSweep 3s ease-in-out infinite; pointer-events: none;
        }
        @keyframes shimmerSweep { 0%{left:-100%} 100%{left:200%} }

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
        .login-theme-toggle svg { width: 1.15rem; height: 1.15rem; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; fill: none; }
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
        .login-footer{animation:fadeUp .5s cubic-bezier(.22,1,.36,1) .45s both}
        .login-showcase-content{animation:fadeIn .8s ease .3s both}
        .showcase-features li:nth-child(1){animation:slideLeft .5s cubic-bezier(.22,1,.36,1) .5s both}
        .showcase-features li:nth-child(2){animation:slideLeft .5s cubic-bezier(.22,1,.36,1) .65s both}
        .showcase-features li:nth-child(3){animation:slideLeft .5s cubic-bezier(.22,1,.36,1) .8s both}

        @media(max-width:800px){
            .login-wrapper{grid-template-columns:1fr}
            .login-showcase{min-height:320px;order:-1}
            .login-panel{padding:2.5rem 1.5rem}
            .login-brand{margin-bottom:1.5rem}
            .login-heading{font-size:1.85rem}
        }
        @media(max-width:480px){
            .login-panel{padding:1.75rem 1.15rem}
            .login-card{padding:1.5rem;border-radius:1.25rem}
        }
        @media(prefers-reduced-motion:reduce){
            *,*::before,*::after{animation-duration:.01ms!important;animation-iteration-count:1!important;transition-duration:.01ms!important}
            .login-brand,.login-heading,.login-subtext,.login-card,.login-footer,.login-showcase-content,.showcase-features li,.login-error{opacity:1!important;transform:none!important}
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
        <section class="login-panel" aria-labelledby="two-factor-title">
            <div class="login-panel-inner">
                <a class="login-brand" href="/index.php" aria-label="BAMStay Ladies' Dormitory, home">
                    <span class="login-brand-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24"><path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg>
                    </span>
                    <span class="login-brand-text"><strong>BAMStay</strong><small>Ladies' Dormitory</small></span>
                </a>

                <h1 id="two-factor-title" class="login-heading">Verify your<br><em>sign-in.</em></h1>
                <p class="login-subtext">Enter the six-digit code from your authenticator app. You may also use one unused recovery code.</p>

                <div class="login-card">
                    <form class="login-form" method="post" action="/two-factor/challenge">
                        <input type="hidden" name="csrf_token" value="{{ $csrfToken }}">
                        <div class="login-field">
                            <label for="two-factor-code">Authenticator or recovery code</label>
                            <div class="login-field-wrap">
                                <input class="login-code-input" id="two-factor-code" type="text" name="code" inputmode="text" autocomplete="one-time-code" maxlength="32" placeholder="••••••" required autofocus @if ($error !== '') aria-describedby="login-error" @endif>
                            </div>
                        </div>

                        @if ($error !== '')
                            <p id="login-error" class="login-error" role="alert">{{ $error }}</p>
                        @endif

                        <button class="login-submit" type="submit">Verify and sign in</button>
                    </form>
                </div>

                <div class="login-footer">
                    <p><a href="/login.php">← Cancel and return to sign in</a></p>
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

    <script src="/assets/js/login.js?v={{ filemtime(base_path('assets/js/login.js')) }}" defer></script>
    <script src="/assets/js/theme-toggle.js?v={{ filemtime(base_path('assets/js/theme-toggle.js')) }}" defer></script>
</body>
</html>
