(() => {
  'use strict';

  const DEFAULTS = {
    columns: 5, tileWidth: 200, tileHeight: 132, gap: 18, radius: 14,
    tilt: 16, turn: -14, roll: 0, perspective: 1200, depth: 120,
    speed: 42, direction: 'up', variance: 0.45, parallax: 0.6,
    pauseOnHover: false, lift: 64, fade: 0.6, dim: 0.55,
    grayscale: false, overlayColor: '#060010'
  };

  const prefersReducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  const columnFactor = (index, variance) => {
    const pseudo = ((index * 0.6180339887 + 0.35) % 1) * 2 - 1;
    return 1 + variance * pseudo;
  };

  function build(root, options, items) {
    const o = { ...DEFAULTS, ...options };
    const reduced = prefersReducedMotion();

    root.style.setProperty('--dw-tile-w', `${o.tileWidth}px`);
    root.style.setProperty('--dw-tile-h', `${o.tileHeight}px`);
    root.style.setProperty('--dw-gap', `${o.gap}px`);
    root.style.setProperty('--dw-radius', `${o.radius}px`);
    root.style.setProperty('--dw-perspective', `${o.perspective}px`);
    root.style.setProperty('--dw-lift', `${o.lift}px`);
    root.style.setProperty('--dw-dim', String(o.dim));
    root.style.setProperty('--dw-gray', o.grayscale ? '1' : '0');
    root.style.setProperty('--dw-overlay', o.overlayColor);
    root.style.setProperty('--dw-edge', `${Math.max(0, (1 - o.fade) * 100)}%`);

    let height = root.getBoundingClientRect().height || 600;
    const plane = document.createElement('div');
    plane.className = 'drift-wall__plane';
    root.appendChild(plane);

    const cols = Array.from({ length: Math.max(1, o.columns) }, () => []);
    items.forEach((item, i) => cols[i % cols.length].push(item));
    if (!cols.every((c) => c.length)) cols.forEach((c) => { if (!c.length) c.push(items[0]); });

    // The plane is sized by the tallest column. Padding every column to that
    // same length keeps all tracks tall enough to cover the wall at every
    // offset, so no column can scroll out of view and leave a black gap.
    const longest = Math.max(...cols.map((c) => c.length));
    cols.forEach((col) => {
      let i = 0;
      while (col.length < longest) {
        col.push(col[i % col.length]);
        i++;
      }
    });

    const tracks = [];
    const meta = [];
    const unit = o.tileHeight + o.gap;

    cols.forEach((col) => {
      const colEl = document.createElement('div');
      colEl.className = 'drift-wall__col';
      const track = document.createElement('div');
      track.className = 'drift-wall__track';
      colEl.appendChild(track);
      plane.appendChild(colEl);
      tracks.push(track);

      const copyHeight = Math.max(unit, col.length * unit);
      const copies = Math.max(2, Math.ceil((height * 1.6) / copyHeight) + 1);
      meta.push({ copyHeight, copies });

      for (let copyIndex = 0; copyIndex < copies; copyIndex++) {
        col.forEach((item) => {
          const tile = document.createElement('button');
          tile.type = 'button';
          tile.className = 'drift-wall__tile';
          tile.dataset.tileId = `${copyIndex}-${item.id || item.image}`;
          if (item.id) tile.dataset.openRoom = item.id;
          if (item.title) tile.setAttribute('aria-label', item.title);
          const inner = document.createElement('span');
          inner.className = 'drift-wall__inner';
          const img = document.createElement('img');
          img.src = item.image;
          img.dataset.originalSrc = item.image;
          img.alt = item.title || '';
          // Eager: lazy loading never fires for tiles parked outside the masked
          // 3D plane, which leaves random holes in the wall.
          img.loading = 'eager';
          img.draggable = false;
          // One failed request used to leave a tile permanently blank (often
          // after the page idled and the browser re-fetched an evicted image).
          // Retry once with a cache-buster, then fall back to a known photo.
          img.addEventListener('error', () => {
            if (!img.dataset.retried) {
              img.dataset.retried = '1';
              img.src = item.image + (item.image.includes('?') ? '&' : '?') + 'retry=' + Date.now();
              return;
            }
            if (!img.dataset.fallback) {
              img.dataset.fallback = '1';
              img.src = new URL('assets/images/gallery-hallway.webp', document.baseURI).href;
            }
          });
          const overlay = document.createElement('span');
          overlay.className = 'drift-wall__overlay';
          overlay.setAttribute('aria-hidden', 'true');
          inner.appendChild(img);
          inner.appendChild(overlay);
          if (item.title) {
            const label = document.createElement('span');
            label.className = 'drift-wall__title';
            label.textContent = item.title;
            inner.appendChild(label);
          }
          tile.appendChild(inner);
          track.appendChild(tile);
        });
      }
    });

    const dirSign = o.direction === 'up' ? 1 : -1;
    const baseVelocities = cols.map((_, c) => {
      const altSign = c % 2 === 0 ? 1 : -1;
      return o.speed * columnFactor(c, o.variance) * dirSign * altSign;
    });
    const offsets = meta.map((m, c) => m.copyHeight * ((c * 0.37) % 1));
    const velocities = cols.map(() => 0);

    let hoveredCol = -1;
    let wallHovered = false;
    const pointer = { x: 0, y: 0 };
    const damped = { x: 0, y: 0 };
    let lastTs = null;
    let raf = null;

    function applyPlane(px, py) {
      plane.style.transform =
        `translate(-50%, -50%) scale(1.18) ` +
        `rotateX(${o.tilt + py}deg) rotateY(${o.turn + px}deg) rotateZ(${o.roll}deg) ` +
        `translateZ(${-o.depth}px)`;
    }

    function frame(ts) {
      if (lastTs === null) lastTs = ts;
      const dt = Math.min(0.05, Math.max(0, ts - lastTs) / 1000);
      lastTs = ts;

      const maxTilt = o.parallax * 8;
      const damp = 1 - Math.exp(-dt / 0.12);
      damped.x += (pointer.x * maxTilt - damped.x) * damp;
      damped.y += (-pointer.y * maxTilt - damped.y) * damp;
      applyPlane(damped.x, damped.y);

      for (let c = 0; c < tracks.length; c++) {
        const m = meta[c];
        if (!m) continue;
        const paused = wallHovered && o.pauseOnHover;
        const factor = paused || hoveredCol === c ? 0 : 1;
        const target = reduced ? 0 : baseVelocities[c] * factor;
        const ease = 1 - Math.exp(-dt / (target === 0 ? 0.16 : 0.28));
        velocities[c] += (target - velocities[c]) * ease;
        let next = offsets[c] + velocities[c] * dt;
        next = ((next % m.copyHeight) + m.copyHeight) % m.copyHeight;
        offsets[c] = next;
        tracks[c].style.transform = `translate3d(0, ${-next}px, 0)`;
      }
      raf = requestAnimationFrame(frame);
    }

    function setActive(tile) {
      root.querySelectorAll('.drift-wall__tile.is-active').forEach((el) => el.classList.remove('is-active'));
      if (tile) {
        tile.classList.add('is-active');
        hoveredCol = Number(tile.dataset.col || -1);
      } else {
        hoveredCol = -1;
      }
    }

    root.addEventListener('pointermove', (event) => {
      const rect = root.getBoundingClientRect();
      if (o.parallax > 0 && !reduced) {
        pointer.x = (event.clientX - rect.left) / rect.width - 0.5;
        pointer.y = (event.clientY - rect.top) / rect.height - 0.5;
      }
      const hit = document.elementFromPoint(event.clientX, event.clientY);
      const tile = hit && hit.closest ? hit.closest('.drift-wall__tile') : null;
      if (tile) {
        const col = Math.floor(Array.from(tracks).indexOf(tile.closest('.drift-wall__track')));
        tile.dataset.col = String(col);
        if (!tile.classList.contains('is-active')) setActive(tile);
      } else if (hoveredCol !== -1) {
        setActive(null);
      }
    });

    root.addEventListener('pointerenter', () => { wallHovered = true; });
    root.addEventListener('pointerleave', () => {
      wallHovered = false;
      pointer.x = 0;
      pointer.y = 0;
      setActive(null);
    });
    root.addEventListener('focusin', (event) => {
      const tile = event.target.closest('.drift-wall__tile');
      if (tile) setActive(tile);
    });
    root.addEventListener('focusout', () => setActive(null));

    if (typeof ResizeObserver !== 'undefined') {
      const ro = new ResizeObserver(([entry]) => { height = entry.contentRect.height || height; });
      ro.observe(root);
    }

    // After a long idle the browser can drop decoded images without firing an
    // error event, leaving one or two dark tiles. Heal any tile whose image is
    // finished but has no pixels, and re-check when the tab becomes visible.
    function healBlankTiles() {
      if (document.hidden) return;
      root.querySelectorAll('.drift-wall__tile img').forEach((img) => {
        if (!img.complete || img.naturalWidth > 0 || img.dataset.healing) return;
        img.dataset.healing = '1';
        const original = img.dataset.originalSrc || img.src;
        img.src = original + (original.includes('?') ? '&' : '?') + 'heal=' + Date.now();
      });
    }
    const healTimer = window.setInterval(healBlankTiles, 2500);
    document.addEventListener('visibilitychange', healBlankTiles);

    raf = requestAnimationFrame(frame);

    return {
      destroy() {
        if (raf) cancelAnimationFrame(raf);
        window.clearInterval(healTimer);
        document.removeEventListener('visibilitychange', healBlankTiles);
        plane.remove();
      }
    };
  }

  window.BamstayDriftWall = { init: build, defaults: DEFAULTS };

  const root = document.getElementById('gallery-drift-wall');
  const dataNode = document.getElementById('gallery-drift-data');
  if (root && dataNode) {
    try {
      const config = JSON.parse(dataNode.textContent) || {};
      build(root, config.options || {}, config.items || []);
    } catch (error) {
      console.error('DriftWall init failed', error);
    }
  }
})();
