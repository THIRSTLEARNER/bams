(() => {
  'use strict';

  const DEFAULTS = { swell: 0.2, barge: 6, shrink: 0.05, jelly: 1, stagger: 22 };

  function init(group) {
    const chips = [...group.querySelectorAll('[data-jelly-chip]')];
    if (!chips.length) return;
    const cfg = { ...DEFAULTS };
    ['swell', 'barge', 'shrink', 'jelly', 'stagger'].forEach((key) => {
      const value = Number(group.dataset[`jelly${key[0].toUpperCase()}${key.slice(1)}`]);
      if (Number.isFinite(value)) cfg[key] = value;
    });

    let active = 0;
    let widths = [];
    const measure = () => { widths = chips.map((chip) => chip.offsetWidth); };

    const apply = (instant) => {
      const activeWidth = widths[active] || 0;
      const push = (activeWidth * cfg.swell) / 2 + cfg.barge;
      chips.forEach((chip, i) => {
        const far = Math.abs(i - active);
        const dir = Math.sign(i - active);
        const on = i === active;
        const sx = on ? 1 + cfg.swell * (1 + 0.24 * cfg.jelly) : 1 - cfg.shrink;
        const sy = on ? 1 + cfg.swell * (1 - 0.14 * cfg.jelly) : 1 - cfg.shrink;
        chip.style.setProperty('--jx', `${dir * push}px`);
        chip.style.setProperty('--jsx', String(sx));
        chip.style.setProperty('--jsy', String(sy));
        chip.style.setProperty('--jdelay', `${far * cfg.stagger}ms`);
        chip.dataset.on = on ? 'true' : 'false';
        const link = chip.querySelector('a');
        if (on) link?.setAttribute('aria-current', 'true');
        else link?.removeAttribute('aria-current');
        if (instant) {
          chip.style.transition = 'none';
          void chip.offsetWidth;
          chip.style.transition = '';
        }
      });
    };

    const setActive = (index, instant = false) => {
      if (index < 0 || index >= chips.length || index === active) return;
      active = index;
      apply(instant);
    };

    chips.forEach((chip, i) => {
      chip.querySelector('a')?.addEventListener('click', () => setActive(i));
    });

    const sections = chips
      .map((chip) => document.getElementById(chip.dataset.section || ''))
      .filter(Boolean);

    if (sections.length && 'IntersectionObserver' in window) {
      const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
          if (!entry.isIntersecting) return;
          const index = sections.indexOf(entry.target);
          if (index !== -1) setActive(index);
        });
      }, { rootMargin: '-35% 0px -55% 0px', threshold: 0 });
      sections.forEach((section) => observer.observe(section));
    }

    const settle = () => { measure(); apply(true); };
    settle();
    if (typeof ResizeObserver !== 'undefined') new ResizeObserver(settle).observe(group);
    document.fonts?.ready.then(settle);

    return { setActive };
  }

  window.BamstayJellyNav = { init };
  document.querySelectorAll('[data-jelly-nav]').forEach(init);
})();
