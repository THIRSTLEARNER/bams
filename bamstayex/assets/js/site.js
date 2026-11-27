(() => {
  'use strict';

  const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (!prefersReducedMotion) {
    document.body.classList.add('page-transition-ready');
    window.requestAnimationFrame(() => {
      document.body.classList.add('page-transition-in');
      document.body.classList.remove('page-transition-ready');
    });
    window.addEventListener('pageshow', (event) => {
      if (event.persisted) {
        document.body.classList.remove('page-transition-out', 'page-transition-ready');
        document.body.classList.add('page-transition-in');
      }
    });
    document.addEventListener('click', (event) => {
      if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
      if (!(link instanceof HTMLAnchorElement)) return;
      if (link.target && link.target !== '_self') return;
      if (link.hasAttribute('download')) return;
      const href = link.getAttribute('href') || '';
      if (href.startsWith('#') || href.startsWith('mailto:') || href.startsWith('tel:') || href.startsWith('javascript:')) return;
      const url = new URL(link.href, window.location.href);
      if (url.origin !== window.location.origin) return;
      if (url.pathname === window.location.pathname && url.search === window.location.search && url.hash) return;
      if (url.href === window.location.href) return;
      event.preventDefault();
      document.body.classList.remove('page-transition-in');
      document.body.classList.add('page-transition-out');
      window.setTimeout(() => { window.location.href = url.href; }, 180);
    });
  }

  // Respect reduced-motion: show the poster instead of auto-playing the tour.
  const tourVideo = document.querySelector('.tour-video video');
  if (tourVideo && prefersReducedMotion) {
    tourVideo.removeAttribute('autoplay');
    tourVideo.pause();
  }

  const imagePath = (filename) => `assets/images/${encodeURIComponent(filename)}`;
  const roomDataElement = document.getElementById('room-data');
  const rooms = roomDataElement ? JSON.parse(roomDataElement.textContent) : [];
  const roomById = new Map(rooms.map((room) => [room.id, room]));

  const menuToggle = document.getElementById('mobile-menu-toggle');
  const mobileMenu = document.getElementById('mobile-menu');
  if (menuToggle && mobileMenu) {
    const setMenuOpen = (isOpening) => {
      mobileMenu.classList.toggle('hidden', !isOpening);
      menuToggle.setAttribute('aria-expanded', String(isOpening));
      menuToggle.setAttribute('aria-label', isOpening ? 'Close menu' : 'Open menu');
      menuToggle.innerHTML = isOpening
        ? '<svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m18 6-12 12"/><path d="m6 6 12 12"/></svg>'
        : '<svg class="h-5 w-5" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16"/><path d="M4 12h16"/><path d="M4 18h16"/></svg>';
    };
    menuToggle.addEventListener('click', () => setMenuOpen(mobileMenu.classList.contains('hidden')));
    mobileMenu.querySelectorAll('a[href^="#"], a[href$=".php"], a[href*="register"], a[href*="login"]').forEach((link) => {
      link.addEventListener('click', () => setMenuOpen(false));
    });
    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && !mobileMenu.classList.contains('hidden')) {
        setMenuOpen(false);
        menuToggle.focus();
      }
    });
  }

  const carousel = document.getElementById('room-carousel');
  if (carousel) {
    document.querySelectorAll('[data-room-move]').forEach((button) => {
      button.addEventListener('click', () => {
        const firstCard = carousel.firstElementChild;
        if (!firstCard) return;
        const gap = Number.parseFloat(getComputedStyle(carousel).columnGap) || 0;
        const direction = Number(button.dataset.roomMove);
        carousel.scrollBy({
          left: direction * (firstCard.getBoundingClientRect().width + gap),
          behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth',
        });
      });
    });
  }

  const roomBackdrop = document.getElementById('room-modal-backdrop');
  const roomModal = document.getElementById('room-modal');
  const roomModalImage = document.getElementById('room-modal-image');
  const roomModalBadge = document.getElementById('room-modal-badge');
  const roomModalTitle = document.getElementById('room-modal-title');
  const roomModalDescription = document.getElementById('room-modal-description');
  const roomModalRate = document.getElementById('room-modal-rate');
  const roomModalCounts = document.getElementById('room-modal-counts');
  const roomModalBeds = document.getElementById('room-modal-beds');
  const roomModalBedImage = document.getElementById('room-modal-bed-image');
  const roomModalBedStatus = document.getElementById('room-modal-bed-status');
  const roomModalBedTitle = document.getElementById('room-modal-bed-title');
  const roomModalBedRate = document.getElementById('room-modal-bed-rate');
  const roomModalInquire = document.getElementById('room-modal-inquire');
  let activeRoom = null;
  let activeModalBed = null;
  let roomTrigger = null;
  let previousBodyOverflow = '';
  let roomModalCloseTimer = 0;

  const availableBeds = (room) => room.beds.filter((bed) => bed.status === 'available');
  const modalFocusable = () => roomModal.querySelectorAll('button:not([disabled]), [href], select, input, textarea, [tabindex]:not([tabindex="-1"])');

  function renderModalCounts(room) {
    roomModalCounts.innerHTML = '';
    const wrapper = document.createElement('div');
    wrapper.className = 'availability';
    const label = document.createElement('p');
    label.className = 'availability-label';
    label.textContent = room.counts.available > 0
      ? `${room.counts.available} of ${room.counts.total} bedspaces available`
      : `All ${room.counts.total} bedspaces are taken`;
    const dots = document.createElement('span');
    dots.className = 'availability-dots';
    dots.setAttribute('aria-hidden', 'true');
    for (let index = 0; index < room.counts.total; index += 1) {
      const dot = document.createElement('span');
      dot.className = `availability-dot${index < room.counts.available ? ' is-open' : ''}`;
      dots.append(dot);
    }
    wrapper.append(label, dots);
    roomModalCounts.append(wrapper);
  }

  function updateModalBed(bed) {
    activeModalBed = bed;
    roomModalBedImage.src = imagePath(bed.image || activeRoom.image);
    roomModalBedImage.alt = `${activeRoom.name} photo for ${bed.label}`;
    roomModalBedTitle.textContent = bed.label;
    roomModalBedRate.textContent = `${activeRoom.name} · ${activeRoom.rate}${activeRoom.monthlyRate === null ? '' : ' / month'}`;
    roomModalBedStatus.textContent = bed.status === 'available'
      ? 'Available bedspace'
      : bed.status === 'occupied' ? 'Currently occupied' : 'Under maintenance';
    roomModalBedStatus.className = `text-xs uppercase tracking-widest ${bed.status === 'available' ? 'text-success' : 'text-muted-foreground'}`;
    roomModalBeds.querySelectorAll('[data-bed-id]').forEach((button) => {
      const buttonBed = activeRoom.beds.find((item) => item.id === button.dataset.bedId);
      if (!buttonBed) return;
      const selected = button.dataset.bedId === bed.id;
      button.setAttribute('aria-pressed', String(selected));
      button.className = `rounded-xl border p-3 text-left text-sm transition-colors ${
        buttonBed.status === 'available' && selected
          ? 'border-primary bg-primary/10 text-primary'
          : buttonBed.status === 'available'
            ? 'border-border hover:border-primary'
            : buttonBed.status === 'occupied'
              ? 'border-border bg-muted text-muted-foreground hover:border-primary/50'
              : 'border-border bg-muted text-muted-foreground'
      }`;
    });
    roomModalInquire.textContent = bed.status === 'available'
      ? `Ask About ${bed.label}`
      : activeRoom.counts.available === 0 ? 'Ask About Waitlist' : 'Choose an Available Bedspace';
  }

  function openRoomModal(room, trigger) {
    if (!room || !roomBackdrop) return;
    activeRoom = room;
    roomTrigger = trigger;
    previousBodyOverflow = document.body.style.overflow;
    const freeBeds = availableBeds(room);
    roomModalBadge.textContent = room.counts.available > 0 ? 'Available' : 'Fully occupied';
    roomModalBadge.className = `rounded-full px-3 py-1 text-[0.65rem] font-medium uppercase tracking-widest text-primary-foreground ${room.counts.available > 0 ? 'bg-success' : 'bg-primary-deep'}`;
    roomModalTitle.textContent = room.name;
    roomModalDescription.textContent = room.description;
    roomModalRate.textContent = `${room.rate}${room.monthlyRate === null ? '' : ' / bedspace / month'}`;
    renderModalCounts(room);
    roomModalBeds.innerHTML = '';
    room.beds.forEach((bed) => {
      const button = document.createElement('button');
      button.type = 'button';
      button.dataset.bedId = bed.id;
      button.setAttribute('aria-pressed', 'false');
      button.className = 'rounded-xl border border-border p-3 text-left text-sm transition-colors';
      const label = document.createElement('span');
      label.className = 'block font-medium';
      label.textContent = bed.label;
      const status = document.createElement('span');
      status.className = 'text-xs capitalize';
      status.textContent = bed.status;
      button.append(label, status);
      button.addEventListener('click', () => updateModalBed(bed));
      roomModalBeds.append(button);
    });
    const initialBed = freeBeds[0] || room.beds[0];
    roomModalImage.src = imagePath(room.image);
    roomModalImage.alt = `${room.name} room photo`;
    if (initialBed) updateModalBed(initialBed);

    window.clearTimeout(roomModalCloseTimer);
    roomBackdrop.classList.remove('hidden', 'is-closing', 'is-visible');
    roomBackdrop.classList.add('grid');
    roomBackdrop.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
    window.requestAnimationFrame(() => {
      if (!roomBackdrop.classList.contains('hidden')) {
        roomBackdrop.classList.add('is-visible');
      }
    });
    document.getElementById('room-modal-close').focus();
  }

  function closeRoomModal() {
    if (!roomBackdrop || roomBackdrop.classList.contains('hidden') || roomBackdrop.classList.contains('is-closing')) return;
    roomBackdrop.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = previousBodyOverflow;
    activeRoom = null;
    if (roomTrigger) roomTrigger.focus();
    roomBackdrop.classList.remove('is-visible');
    roomBackdrop.classList.add('is-closing');
    roomModalCloseTimer = window.setTimeout(() => {
      roomBackdrop.classList.add('hidden');
      roomBackdrop.classList.remove('grid', 'is-closing');
    }, window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 190);
  }

  document.querySelectorAll('[data-open-room]').forEach((button) => {
    button.addEventListener('click', () => openRoomModal(roomById.get(button.dataset.openRoom), button));
  });
  document.getElementById('room-modal-close')?.addEventListener('click', closeRoomModal);
  roomBackdrop?.addEventListener('click', (event) => {
    if (event.target === roomBackdrop) closeRoomModal();
  });
  roomModal?.addEventListener('keydown', (event) => {
    if (event.key !== 'Tab') return;
    const focusable = [...modalFocusable()];
    if (focusable.length === 0) return;
    if (event.shiftKey && document.activeElement === focusable[0]) {
      event.preventDefault();
      focusable[focusable.length - 1].focus();
    } else if (!event.shiftKey && document.activeElement === focusable[focusable.length - 1]) {
      event.preventDefault();
      focusable[0].focus();
    }
  });
  roomModalInquire?.addEventListener('click', () => {
    if (!activeRoom) return;
    const bed = activeModalBed?.status === 'available'
      ? activeModalBed
      : availableBeds(activeRoom)[0];
    const registrationUrl = new URL('register.php', window.location.href);
    registrationUrl.searchParams.set('room', activeRoom.id);
    if (bed) registrationUrl.searchParams.set('bedspace', bed.id);
    window.location.href = registrationUrl.toString();
  });

  const galleryImages = [...document.querySelectorAll('[data-gallery-photo]')].map((button) => ({
    button,
    image: button.querySelector('img'),
  }));
  const galleryTrack = document.getElementById('gallery-track');
  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  // Touch devices cannot hover to pause, so their gallery stays still.
  const finePointer = window.matchMedia('(pointer: fine)');
  const galleryCanAutoScroll = () => !reducedMotion.matches && finePointer.matches;
  let galleryOffset = 0;
  let previousFrameTime = 0;
  let frameId = 0;
  let manualTransitionTimer = 0;
  let manualMoveUntil = 0;

  function galleryCycleWidth() {
    return galleryTrack?.firstElementChild?.getBoundingClientRect().width || 0;
  }

  function moveGallery(direction) {
    if (!galleryTrack || galleryImages.length === 0) return;
    const cycleWidth = galleryCycleWidth();
    const firstImage = galleryImages[0].button;
    const gap = Number.parseFloat(getComputedStyle(firstImage.parentElement).columnGap) || 0;
    const step = firstImage.getBoundingClientRect().width + gap;
    if (cycleWidth <= 0) return;
    galleryOffset = (galleryOffset + direction * step + cycleWidth) % cycleWidth;
    galleryTrack.style.transition = reducedMotion.matches
      ? 'none'
      : 'transform 450ms cubic-bezier(0.22, 1, 0.36, 1)';
    galleryTrack.style.transform = `translate3d(${-galleryOffset}px, 0, 0)`;
    manualMoveUntil = performance.now() + (reducedMotion.matches ? 0 : 470);
    window.clearTimeout(manualTransitionTimer);
    manualTransitionTimer = window.setTimeout(() => {
      if (galleryTrack) galleryTrack.style.transition = '';
    }, reducedMotion.matches ? 0 : 470);
  }

  if (galleryTrack) {
    const pauseGallery = () => {
      manualMoveUntil = Number.POSITIVE_INFINITY;
      previousFrameTime = 0;
    };
    const resumeGallery = () => {
      manualMoveUntil = 0;
      previousFrameTime = 0;
    };
    galleryTrack.addEventListener('pointerenter', pauseGallery);
    galleryTrack.addEventListener('pointerleave', resumeGallery);
    galleryTrack.addEventListener('focusin', pauseGallery);
    galleryTrack.addEventListener('focusout', (event) => {
      if (!galleryTrack.contains(event.relatedTarget)) resumeGallery();
    });
  }

  document.querySelectorAll('[data-gallery-move]').forEach((button) => {
    button.addEventListener('click', () => moveGallery(Number(button.dataset.galleryMove)));
  });

  if (galleryTrack && galleryImages.length > 1 && galleryCanAutoScroll()) {
    const animateGallery = (time) => {
      if (previousFrameTime && time >= manualMoveUntil) {
        const cycleWidth = galleryCycleWidth();
        if (cycleWidth > 0) {
          galleryOffset = (galleryOffset + ((time - previousFrameTime) / 1000) * 32) % cycleWidth;
          galleryTrack.style.transform = `translate3d(${-galleryOffset}px, 0, 0)`;
        }
      }
      previousFrameTime = time;
      frameId = window.requestAnimationFrame(animateGallery);
    };
    frameId = window.requestAnimationFrame(animateGallery);
  }
  reducedMotion.addEventListener?.('change', () => {
    if (reducedMotion.matches) {
      window.cancelAnimationFrame(frameId);
      galleryTrack && (galleryTrack.style.transition = 'none');
    } else if (galleryTrack && galleryImages.length > 1) {
      previousFrameTime = 0;
      frameId = window.requestAnimationFrame(function animate(time) {
        if (previousFrameTime) {
          const cycleWidth = galleryCycleWidth();
          if (cycleWidth > 0) {
            galleryOffset = (galleryOffset + ((time - previousFrameTime) / 1000) * 32) % cycleWidth;
            galleryTrack.style.transform = `translate3d(${-galleryOffset}px, 0, 0)`;
          }
        }
        previousFrameTime = time;
        frameId = window.requestAnimationFrame(animate);
      });
    }
  });

  const galleryModal = document.getElementById('gallery-modal');
  const galleryModalImage = document.getElementById('gallery-modal-image');
  const galleryModalCaption = document.getElementById('gallery-modal-caption');
  let galleryModalIndex = 0;
  let galleryTrigger = null;

  function setGalleryModal(index) {
    if (galleryImages.length === 0) return;
    galleryModalIndex = (index + galleryImages.length) % galleryImages.length;
    const item = galleryImages[galleryModalIndex];
    galleryModalImage.src = item.image.currentSrc || item.image.src;
    galleryModalImage.alt = item.image.alt;
    galleryModalCaption.textContent = item.button.textContent.trim();
  }

  function openGalleryModal(index, trigger) {
    galleryTrigger = trigger;
    setGalleryModal(index);
    galleryModal.classList.remove('hidden');
    galleryModal.classList.add('grid');
    galleryModal.setAttribute('aria-hidden', 'false');
    previousBodyOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    galleryModal.querySelector('[data-gallery-close]').focus();
  }

  function closeGalleryModal() {
    galleryModal.classList.add('hidden');
    galleryModal.classList.remove('grid');
    galleryModal.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = previousBodyOverflow;
    galleryTrigger?.focus();
  }

  galleryImages.forEach(({ button }) => {
    button.addEventListener('click', () => openGalleryModal(Number(button.dataset.galleryPhoto), button));
  });
  galleryModal?.querySelector('[data-gallery-close]')?.addEventListener('click', closeGalleryModal);
  galleryModal?.addEventListener('click', (event) => {
    if (event.target === galleryModal) closeGalleryModal();
  });
  galleryModal?.addEventListener('keydown', (event) => {
    if (event.key !== 'Tab') return;
    const focusable = [...galleryModal.querySelectorAll('button:not([disabled]), [tabindex]:not([tabindex="-1"])')];
    if (focusable.length === 0) return;
    if (event.shiftKey && document.activeElement === focusable[0]) {
      event.preventDefault();
      focusable[focusable.length - 1].focus();
    } else if (!event.shiftKey && document.activeElement === focusable[focusable.length - 1]) {
      event.preventDefault();
      focusable[0].focus();
    }
  });
  galleryModal?.querySelectorAll('[data-gallery-lightbox-move]').forEach((button) => {
    button.addEventListener('click', () => setGalleryModal(galleryModalIndex + Number(button.dataset.galleryLightboxMove)));
  });

  document.addEventListener('keydown', (event) => {
    if (!roomBackdrop?.classList.contains('hidden') && event.key === 'Escape') {
      closeRoomModal();
      return;
    }
    if (!galleryModal?.classList.contains('hidden')) {
      if (event.key === 'Escape') closeGalleryModal();
      if (event.key === 'ArrowLeft') setGalleryModal(galleryModalIndex - 1);
      if (event.key === 'ArrowRight') setGalleryModal(galleryModalIndex + 1);
    }
  });

  const heroSlides = [...document.querySelectorAll('.hero-slideshow .hero-slide')];
  if (heroSlides.length > 1 && !prefersReducedMotion) {
    let activeHeroSlide = 0;
    window.bamstayHeroFallbackTimer = window.setInterval(() => {
      heroSlides[activeHeroSlide].classList.remove('is-active');
      activeHeroSlide = (activeHeroSlide + 1) % heroSlides.length;
      heroSlides[activeHeroSlide].classList.add('is-active');
    }, 4000);
  }

  const textSlides = [...document.querySelectorAll('[data-text-slide]')];
  if (textSlides.length > 0) {
    if (prefersReducedMotion || !('IntersectionObserver' in window)) {
      textSlides.forEach((element) => element.classList.add('is-visible'));
    } else {
      const slideObserver = new IntersectionObserver((entries, obs) => {
        entries.forEach((entry) => {
          if (!entry.isIntersecting) return;
          entry.target.classList.add('is-visible');
          obs.unobserve(entry.target);
        });
      }, { threshold: 0.12, rootMargin: '0px 0px -8% 0px' });
      textSlides.forEach((element) => slideObserver.observe(element));
    }
  }

  const revealElements = [...document.querySelectorAll('[data-reveal]')];
  if (revealElements.length > 0) {
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (prefersReducedMotion || !('IntersectionObserver' in window)) {
      revealElements.forEach((element) => element.classList.add('is-revealed'));
    } else {
      document.documentElement.classList.add('reveal-ready');
      const observer = new IntersectionObserver((entries, obs) => {
        entries.forEach((entry) => {
          if (!entry.isIntersecting) return;
          entry.target.classList.add('is-revealed');
          obs.unobserve(entry.target);
        });
      }, {
        threshold: 0.12,
        rootMargin: '0px 0px -10% 0px',
      });
      revealElements.forEach((element) => observer.observe(element));
    }
  }
})();
