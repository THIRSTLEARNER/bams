(() => {
    "use strict";

    const buttons = document.querySelectorAll("[data-theme-toggle]");
    const root = document.documentElement;
    const reduceMotionQuery = window.matchMedia("(prefers-reduced-motion: reduce)");

    const STYLE_ID = "bamstay-liquid-theme-style";
    const DURATION = 860;
    const STEPS = 14;
    const BLOB_POINTS = 10;
    const DROPLETS = 5;
    const QUARTER = 0.5522847498;

    let serial = 0;
    let activeTransition = null;

    const supportsPathClip = typeof CSS !== "undefined"
        && typeof CSS.supports === "function"
        && CSS.supports("clip-path", 'path("M0 0L1 1Z")');

    function styleElement() {
        let style = document.getElementById(STYLE_ID);
        if (!style) {
            style = document.createElement("style");
            style.id = STYLE_ID;
            document.head.appendChild(style);
        }
        return style;
    }

    const round = (n) => String(Math.round(n * 10) / 10);

    function easeInOutCubic(t) {
        return t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
    }

    // A closed, wobbly ring built from Catmull-Rom -> cubic Bezier segments.
    // Point count and command order never change, so keyframes interpolate.
    function blobPath(cx, cy, radius, t, seed) {
        const phase = t * Math.PI * 4.4 + seed;
        const wobble = 0.28 * Math.pow(1 - t, 0.7) + 0.02;
        const points = [];

        for (let i = 0; i < BLOB_POINTS; i++) {
            const angle = (i / BLOB_POINTS) * Math.PI * 2;
            const wave = Math.sin(angle * 3 + phase) * 0.62
                + Math.sin(angle * 5 - phase * 1.35 + seed) * 0.38;
            const r = radius * (1 + wobble * wave);
            points.push({ x: cx + Math.cos(angle) * r, y: cy + Math.sin(angle) * r });
        }

        let d = `M${round(points[0].x)} ${round(points[0].y)}`;
        for (let i = 0; i < BLOB_POINTS; i++) {
            const p0 = points[(i - 1 + BLOB_POINTS) % BLOB_POINTS];
            const p1 = points[i];
            const p2 = points[(i + 1) % BLOB_POINTS];
            const p3 = points[(i + 2) % BLOB_POINTS];
            const c1x = p1.x + (p2.x - p0.x) / 6;
            const c1y = p1.y + (p2.y - p0.y) / 6;
            const c2x = p2.x - (p3.x - p1.x) / 6;
            const c2y = p2.y - (p3.y - p1.y) / 6;
            d += `C${round(c1x)} ${round(c1y)} ${round(c2x)} ${round(c2y)} ${round(p2.x)} ${round(p2.y)}`;
        }
        return d + "Z";
    }

    // Circle as four cubics. Always the same four segments — even at r = 0 —
    // so a satellite can shrink away and still interpolate cleanly.
    function dropletPath(cx, cy, r) {
        const k = QUARTER * r;
        const top = `${round(cx)} ${round(cy - r)}`;
        const right = `${round(cx + r)} ${round(cy)}`;
        const bottom = `${round(cx)} ${round(cy + r)}`;
        const left = `${round(cx - r)} ${round(cy)}`;
        return `M${top}`
            + `C${round(cx + k)} ${round(cy - r)} ${round(cx + r)} ${round(cy - k)} ${right}`
            + `C${round(cx + r)} ${round(cy + k)} ${round(cx + k)} ${round(cy + r)} ${bottom}`
            + `C${round(cx - k)} ${round(cy + r)} ${round(cx - r)} ${round(cy + k)} ${left}`
            + `C${round(cx - r)} ${round(cy - k)} ${round(cx - k)} ${round(cy - r)} ${top}Z`;
    }

    function liquidPath(t, origin) {
        const { x, y, radius, seed } = origin;
        const mainRadius = radius * (0.03 + 0.97 * easeInOutCubic(Math.min(1, t * 1.04)));
        let d = blobPath(x, y, mainRadius, t, seed);

        for (let i = 0; i < DROPLETS; i++) {
            const angle = seed + (i / DROPLETS) * Math.PI * 2 + Math.sin(seed + i) * 0.35;
            const distance = mainRadius * (1.12 + (i % 3) * 0.12) + 16 + radius * 0.02 * i;
            const size = 22 + (i % 3) * 13;
            const r = size * Math.sin(Math.PI * Math.pow(t, 0.62));
            d += dropletPath(x + Math.cos(angle) * distance, y + Math.sin(angle) * distance, r);
        }
        return d;
    }

    function writeLiquidStyle(origin) {
        const fade = `bamstay-liquid-fade-${++serial}`;
        const base = `
            :root::view-transition-old(root),
            :root::view-transition-new(root){animation:none;mix-blend-mode:normal;}
            @keyframes ${fade}{from{opacity:0}to{opacity:1}}
        `;

        if (reduceMotionQuery.matches || !supportsPathClip) {
            styleElement().textContent = base
                + `:root::view-transition-new(root){animation:${fade} 180ms ease-out both;}`;
            return;
        }

        const reveal = `bamstay-liquid-reveal-${serial}`;
        let frames = "";
        for (let i = 0; i <= STEPS; i++) {
            const t = i / STEPS;
            frames += `${round(t * 100)}%{clip-path:path("${liquidPath(t, origin)}")}`;
        }

        styleElement().textContent = base
            + `:root::view-transition-new(root){animation:${reveal} ${DURATION}ms linear both;will-change:clip-path;}`
            + `@keyframes ${reveal}{${frames}}`;
    }

    function updateButtons(theme) {
        const isDark = theme === "dark";
        for (const button of buttons) {
            button.setAttribute("aria-pressed", String(isDark));
            button.setAttribute("aria-label", `Switch to ${isDark ? "light" : "dark"} mode`);
            button.title = `Switch to ${isDark ? "light" : "dark"} mode`;
            const label = button.querySelector("[data-theme-label]");
            if (label) label.textContent = `${isDark ? "Light" : "Dark"} mode`;
        }
    }

    function applyTheme(theme) {
        root.dataset.theme = theme;
        updateButtons(theme);
        try {
            localStorage.setItem("bamstay-theme", theme);
        } catch {}
    }

    function getOrigin(trigger) {
        let x = window.innerWidth / 2;
        let y = window.innerHeight / 2;

        if (trigger && typeof trigger.clientX === "number" && typeof trigger.clientY === "number" && (trigger.clientX || trigger.clientY)) {
            x = trigger.clientX;
            y = trigger.clientY;
        } else if (trigger && trigger.currentTarget instanceof Element) {
            const rect = trigger.currentTarget.getBoundingClientRect();
            x = rect.left + rect.width / 2;
            y = rect.top + rect.height / 2;
        } else if (trigger instanceof Element) {
            const rect = trigger.getBoundingClientRect();
            x = rect.left + rect.width / 2;
            y = rect.top + rect.height / 2;
        }

        const maxX = Math.max(x, window.innerWidth - x);
        const maxY = Math.max(y, window.innerHeight - y);
        return {
            x,
            y,
            radius: Math.hypot(maxX, maxY) * 1.06,
            seed: (x * 0.017 + y * 0.029) % (Math.PI * 2),
        };
    }

    updateButtons(root.dataset.theme === "dark" ? "dark" : "light");

    for (const button of buttons) {
        button.addEventListener("click", (event) => {
            const nextTheme = root.dataset.theme === "dark" ? "light" : "dark";

            if (activeTransition) {
                try { activeTransition.skipTransition(); } catch {}
                activeTransition = null;
            }

            if (typeof document.startViewTransition !== "function") {
                applyTheme(nextTheme);
                return;
            }

            writeLiquidStyle(getOrigin(event));
            try {
                const transition = document.startViewTransition(() => applyTheme(nextTheme));
                activeTransition = transition;
                transition.finished.catch(() => {}).finally(() => {
                    if (activeTransition === transition) activeTransition = null;
                });
            } catch {
                applyTheme(nextTheme);
            }
        });
    }
})();
