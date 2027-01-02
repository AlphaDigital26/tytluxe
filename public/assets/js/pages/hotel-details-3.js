// Moved from resources/views/pages/hotel-details.blade.php
document.addEventListener('DOMContentLoaded', function() {
  const dateInput = document.getElementById('hdDates');
  const checkinInput = document.getElementById('hdCheckin');
  const checkoutInput = document.getElementById('hdCheckout');

  if(dateInput && checkinInput && checkoutInput) {
    let editingField = null, rangeBeforeEdit = [], keepGuestsClosed = false, halfCheckIn = null;
    // Only a check-in picked so far (opened from one of the two boxes):
    // from Check-out, a later date is the check-out, an earlier one a new
    // check-in; from Check-in, any date is the new check-in.
    const keepHalfPickedCheckIn = (instance, selectedDates) => {
      if (!editingField || rangeBeforeEdit.length !== 1 || selectedDates.length !== 2) return false;
      const oldIn = rangeBeforeEdit[0].getTime();
      const picked = selectedDates[0].getTime() === oldIn ? selectedDates[1] : selectedDates[0];
      if (editingField === 'out' && picked.getTime() > oldIn) return false;
      editingField = null;
      rangeBeforeEdit = [];
      instance.setDate([picked], true);
      return true;
    };
    const fp = flatpickr(dateInput, {
      mode: "range",
      minDate: "today",
      showMonths: window.innerWidth > 768 ? 2 : 1,
      positionElement: checkinInput,
      // Clicking the Check-in / Check-out boxes isn't "clicking away":
      // otherwise flatpickr drops a check-in that has no check-out yet.
      ignoredFocusElements: [checkinInput, checkoutInput],
      onChange: function(selectedDates, dateStr, instance) {
        if (keepHalfPickedCheckIn(instance, selectedDates)) return;
        halfCheckIn = selectedDates.length === 1 ? selectedDates[0] : null;
        // Opened from one box with a stay already picked, a click changes
        // only that date (range mode would otherwise start a new stay):
        // Check-out + a later date keeps the check-in; Check-in + a date
        // before the check-out keeps the check-out. Anything else (or a
        // stay over TripJack's 30 nights) starts a fresh selection.
        if (editingField && selectedDates.length === 1 && rangeBeforeEdit.length === 2) {
          const picked = selectedDates[0];
          const [oldIn, oldOut] = rangeBeforeEdit;
          const range = editingField === 'out' ? [oldIn, picked] : [picked, oldOut];
          if (range[1] > range[0] && (range[1] - range[0]) / 86400000 <= 30) {
            editingField = null;
            keepGuestsClosed = true;
            instance.setDate(range, true);
            instance.close();
            return;
          }
        }
        editingField = null;
        // A hotel stay needs at least 1 night — clicking the same day
        // twice (a same-day "range") would otherwise submit check-in ===
        // check-out. Nudge check-out to the next day instead.
        if (selectedDates.length === 2 && selectedDates[0].getTime() === selectedDates[1].getTime()) {
          const nextDay = new Date(selectedDates[0]);
          nextDay.setDate(nextDay.getDate() + 1);
          instance.setDate([selectedDates[0], nextDay], true);
          return;
        }
        // TripJack accepts at most 30 nights: once check-in is picked,
        // grey out check-out dates beyond that (cleared again after).
        if (selectedDates.length === 1) {
          const lastOut = new Date(selectedDates[0]);
          lastOut.setDate(lastOut.getDate() + 30);
          // set() redraws the calendar on the picked month: keep the months the guest is looking at.
          const shownMonth = instance.currentMonth, shownYear = instance.currentYear;
          instance.set('maxDate', lastOut);
          instance.currentMonth = shownMonth; instance.currentYear = shownYear; instance.redraw();
        } else {
          // set() redraws the calendar on the picked month: keep the months the guest is looking at.
          const shownMonth = instance.currentMonth, shownYear = instance.currentYear;
          instance.set('maxDate', null);
          instance.currentMonth = shownMonth; instance.currentYear = shownYear; instance.redraw();
        }
        if(selectedDates.length > 0) {
          checkinInput.value = instance.formatDate(selectedDates[0], "d M Y");
        } else {
          checkinInput.value = "";
        }
        if(selectedDates.length === 2) {
          checkoutInput.value = instance.formatDate(selectedDates[1], "d M Y");
        } else {
          checkoutInput.value = "";
        }
      }
    });

    const openFrom = (field) => {
      // The calendar was closed with only a check-in (flatpickr forgets it then): put it back.
      if (fp.selectedDates.length === 0 && halfCheckIn) {
        editingField = null;
        rangeBeforeEdit = [];
        fp.setDate([halfCheckIn], true);
      }
      editingField = field;
      rangeBeforeEdit = fp.selectedDates.slice();
      fp.open();
    };
    checkinInput.addEventListener('click', () => openFrom('in'));
    checkoutInput.addEventListener('click', () => openFrom('out'));
  }

  /* ===== HERO GALLERY SLIDESHOW & CONTROLS ===== */
  (function () {
    const main = document.getElementById('hdGalleryMain');
    if (!main) return;
    const slides = Array.from(main.querySelectorAll('.hd-carousel-slide'));
    const prevBtn = document.getElementById('hdGalleryPrev');
    const nextBtn = document.getElementById('hdGalleryNext');
    const counterIndex = document.getElementById('hdCounterIndex');
    const counterTotal = document.getElementById('hdCounterTotal');
    if (!slides.length) return;

    if (counterTotal) counterTotal.textContent = slides.length;

    let current = 0;
    let timer = null;

    function showSlide(index) {
      slides[current].classList.remove('active');
      current = (index + slides.length) % slides.length;
      slides[current].classList.add('active');
      if (counterIndex) counterIndex.textContent = current + 1;
    }

    function nextSlide() {
      showSlide(current + 1);
    }

    function prevSlide() {
      showSlide(current - 1);
    }

    if (prevBtn) prevBtn.addEventListener('click', (e) => { e.stopPropagation(); prevSlide(); restartTimer(); });
    if (nextBtn) nextBtn.addEventListener('click', (e) => { e.stopPropagation(); nextSlide(); restartTimer(); });

    // Auto-advance every 5 seconds
    function startTimer() {
      if (slides.length > 1 && !timer) {
        timer = setInterval(nextSlide, 5000);
      }
    }
    function stopTimer() {
      if (timer) {
        clearInterval(timer);
        timer = null;
      }
    }
    function restartTimer() {
      stopTimer();
      startTimer();
    }

    main.addEventListener('mouseenter', stopTimer);
    main.addEventListener('mouseleave', startTimer);
    startTimer();

    // Touch swipe for mobile devices
    let touchStartX = 0;
    let touchEndX = 0;
    main.addEventListener('touchstart', (e) => {
      touchStartX = e.changedTouches[0].screenX;
      stopTimer();
    }, { passive: true });
    main.addEventListener('touchend', (e) => {
      touchEndX = e.changedTouches[0].screenX;
      if (touchStartX - touchEndX > 45) {
        nextSlide();
      } else if (touchEndX - touchStartX > 45) {
        prevSlide();
      }
      startTimer();
    }, { passive: true });

    // Keyboard navigation when hovering
    document.addEventListener('keydown', (e) => {
      const lb = document.getElementById('hdLightbox');
      if (lb && lb.classList.contains('open')) return; // let lightbox handle keys if open
      if (e.key === 'ArrowLeft') prevSlide();
      if (e.key === 'ArrowRight') nextSlide();
    });
  })();

  /* ===== PHOTO LIGHTBOX ===== */
  (function () {
    const slideImgs = Array.from(document.querySelectorAll('#hdGalleryMain .hd-carousel-slide img'));
    const photoUrls = slideImgs.map(img => img.src);

    const lightbox = document.getElementById('hdLightbox');
    const lbImg = document.getElementById('hdLightboxImg');
    const lbCounter = document.getElementById('hdLightboxCounter');
    const lbClose = document.getElementById('hdLightboxClose');
    const lbPrev = document.getElementById('hdLightboxPrev');
    const lbNext = document.getElementById('hdLightboxNext');

    const lbGrid = document.getElementById('hdLightboxGrid');
    const lbSub = document.getElementById('hdLightboxSub');

    let lbIndex = 0;
    let lbUrls = photoUrls;
    let gridFor = null; // the photo list the grid was last built for

    // Grid of every photo under the large one; rebuilt only when the photo
    // list changes (hotel photos vs a room's photos).
    function buildGrid() {
      if (!lbGrid || gridFor === lbUrls) return;
      gridFor = lbUrls;
      lbGrid.innerHTML = '';
      lbUrls.forEach((url, i) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'hd-lightbox-thumb';
        btn.setAttribute('aria-label', 'Show photo ' + (i + 1));
        const img = document.createElement('img');
        img.src = url;
        img.alt = '';
        img.loading = 'lazy';
        btn.appendChild(img);
        btn.addEventListener('click', () => openLightbox(i));
        lbGrid.appendChild(btn);
      });
      if (lbSub) lbSub.textContent = lbUrls.length + (lbUrls.length === 1 ? ' photo' : ' photos') + ' · Click any photo to see it large';
    }

    function openLightbox(index, urls) {
      if (urls) lbUrls = urls;
      if (!lightbox || !lbImg || !lbUrls.length) return;
      lbIndex = (index + lbUrls.length) % lbUrls.length;
      lbImg.src = lbUrls[lbIndex];
      // Same photo, blurred, fills the space around it (no black bars).
      lbImg.parentElement?.style.setProperty('--lb-bg', 'url("' + String(lbUrls[lbIndex]).replace(/["\\]/g, '\\$&') + '")');
      if (lbCounter) lbCounter.textContent = (lbIndex + 1) + ' / ' + lbUrls.length;
      buildGrid();
      if (lbGrid) {
        Array.from(lbGrid.children).forEach((el, i) => el.classList.toggle('active', i === lbIndex));
        lbGrid.children[lbIndex]?.scrollIntoView({ block: 'nearest' });
      }
      lightbox.classList.add('open');
      document.body.style.overflow = 'hidden';
    }
    function closeLightbox() {
      if (!lightbox) return;
      lightbox.classList.remove('open');
      document.body.style.overflow = '';
      lbUrls = photoUrls; // restore the hotel gallery as the default set
    }

    window.openLightboxFromMain = openLightbox;
    // Opens the lightbox against an arbitrary photo list (e.g. a room's
    // own gallery) instead of the hotel's main gallery.
    window.openLightboxWithImages = (urls, index) => openLightbox(index || 0, urls);

    document.getElementById('hdViewAllPhotos')?.addEventListener('click', () => openLightbox(0));
    document.getElementById('hdSideTileTop')?.addEventListener('click', () => openLightbox(1));
    document.getElementById('hdSideTileExplore')?.addEventListener('click', () => openLightbox(2));
    lbClose?.addEventListener('click', closeLightbox);
    lbPrev?.addEventListener('click', () => openLightbox(lbIndex - 1));
    lbNext?.addEventListener('click', () => openLightbox(lbIndex + 1));
    lightbox?.addEventListener('click', (e) => { if (e.target === lightbox) closeLightbox(); });

    document.addEventListener('keydown', (e) => {
      if (!lightbox || !lightbox.classList.contains('open')) return;
      if (e.key === 'Escape') closeLightbox();
      if (e.key === 'ArrowLeft') openLightbox(lbIndex - 1);
      if (e.key === 'ArrowRight') openLightbox(lbIndex + 1);
    });
  })();

  // Move Favourite/Share into the stars row (right extreme) on mobile;
  // back into the top badges row on desktop. Same nodes are relocated
  // rather than duplicated, so ids/listeners stay intact either way.
  (function () {
    const actions = document.querySelector('.hd-header-actions');
    const row1 = document.querySelector('.hd-header-row-1');
    const starsWrap = document.querySelector('.hd-title-stars-wrap');
    if (!actions || !row1 || !starsWrap) return;
    const mq = window.matchMedia('(max-width: 900px)');
    const place = (m) => (m.matches ? starsWrap : row1).appendChild(actions);
    place(mq);
    mq.addEventListener('change', place);
  })();

  /* ===== FAVOURITE, SHARE & MAP ACTIONS ===== */
  (function () {
    // Favourite button — integrated with global tytWishlist
    const favBtn = document.getElementById('hdFavBtn');
    if (favBtn) {
      if (typeof window.tytWishlist !== 'undefined') {
        window.tytWishlist.syncButtons();
      }

      favBtn.addEventListener('click', (e) => {
        if (typeof window.tytWishlist !== 'undefined') {
          window.tytWishlist.toggleFromButton(favBtn, e);
        }
      });
    }

    // Share button
    const shareBtn = document.getElementById('hdShareBtn');
    if (shareBtn) {
      shareBtn.addEventListener('click', async () => {
        const title = shareBtn.getAttribute('data-share-title') || document.title;
        const url = shareBtn.getAttribute('data-share-url') || window.location.href;
        if (navigator.share) {
          try {
            await navigator.share({ title: title, url: url });
          } catch (err) {
            // User cancelled or share failed, silent fallback
          }
        } else if (navigator.clipboard) {
          try {
            await navigator.clipboard.writeText(url);
            if (typeof window.showToast === 'function') {
              window.showToast('Link Copied', 'Hotel link copied to clipboard.');
            }
          } catch (err) {
            prompt('Copy hotel link:', url);
          }
        } else {
          prompt('Copy hotel link:', url);
        }
      });
    }
  })();

  /* ===== SECTION NAV: ACTIVE LINK ON SCROLL ===== */
  (function () {
    const navLinks = Array.from(document.querySelectorAll('.hd-section-nav a'));
    if (!navLinks.length) return;
    const targets = navLinks
      .map(link => {
        const href = link.getAttribute('href');
        if (href && href.startsWith('#') && href.length > 1) {
          try { return document.querySelector(href); } catch (e) { return null; }
        }
        return null;
      })
      .filter(Boolean);
    if (!targets.length) return;

    const observer = new IntersectionObserver((entries) => {
      entries.forEach(entry => {
        if (!entry.isIntersecting) return;
        const id = '#' + entry.target.id;
        navLinks.forEach(link => link.classList.toggle('active', link.getAttribute('href') === id));
      });
    }, { rootMargin: '-120px 0px -70% 0px', threshold: 0 });

    targets.forEach(t => observer.observe(t));
  })();


  /* ===== AMENITY GROUP "READ MORE" TOGGLE ===== */
  document.addEventListener('click', (e) => {
    const btn = e.target.closest('.hd-readmore-btn');
    if (!btn) return;
    const list = btn.previousElementSibling;
    if (!list || !list.classList.contains('hd-collapsible')) return;
    const isCollapsed = list.classList.toggle('collapsed');
    btn.textContent = isCollapsed ? 'Read more' : 'Show less';
  });

  /* ===== LUXURY NEARBY ATTRACTIONS CONTROLS ===== */
  window.toggleNearbyPlaces = function () {
    const grid = document.getElementById('hdLuxPlacesGrid');
    const btn = document.getElementById('hdLuxToggleBtn');
    if (!grid || !btn) return;
    const isCollapsed = grid.classList.toggle('collapsed');
    const count = grid.querySelectorAll('.hd-lux-card').length;
    const textSpan = btn.querySelector('span');
    if (textSpan) textSpan.textContent = isCollapsed ? `Explore All ${count} Attractions` : 'Show Fewer';
    const arrow = btn.querySelector('.hd-lux-toggle-arrow');
    if (arrow) arrow.style.transform = isCollapsed ? 'rotate(0deg)' : 'rotate(180deg)';
  };

  window.filterNearby = function (category, btn) {
    const container = document.getElementById('hd-anchor-location');
    if (!container) return;
    container.querySelectorAll('.hd-lux-filter-btn').forEach(b => b.classList.remove('active'));
    if (btn) btn.classList.add('active');

    const grid = document.getElementById('hdLuxPlacesGrid');
    if (!grid) return;
    const cards = grid.querySelectorAll('.hd-lux-card');
    cards.forEach(card => {
      if (category === 'all' || card.dataset.cat === category) {
        card.style.display = 'flex';
      } else {
        card.style.display = 'none';
      }
    });

    // If user filtered, expand so they see all matching items
    if (category !== 'all' && grid.classList.contains('collapsed')) {
      window.toggleNearbyPlaces();
    }
  };

  /* ===== ATTRACTIONS SHOW MORE TOGGLE ===== */
  (function () {
    const wrappers = document.querySelectorAll('.hd-place-list-wrap');
    wrappers.forEach(wrap => {
      const list = wrap.querySelector('.hd-place-list');
      if (!list) return;
      const items = list.querySelectorAll('li');
      if (items.length <= 6) return;

      wrap.classList.add('collapsed');

      let btn = wrap.querySelector('.hd-attr-toggle-btn');
      if (!btn) {
        btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'hd-attr-toggle-btn';
        wrap.appendChild(btn);
      }

      const updateBtnText = () => {
        const isCollapsed = wrap.classList.contains('collapsed');
        btn.innerHTML = isCollapsed 
          ? `Show all ${items.length} attractions <span style="font-size:11px; margin-left:2px;">▼</span>`
          : `Show less <span style="font-size:11px; margin-left:2px;">▲</span>`;
      };

      updateBtnText();

      btn.addEventListener('click', function () {
        wrap.classList.toggle('collapsed');
        updateBtnText();
      });
    });
  })();

  /* ===== ROOM CARD INCLUSIONS "READ MORE" — opens the full list in a popup ===== */
  (function () {
    const modal = document.getElementById('hdAmenitiesModal');
    const listEl = document.getElementById('hdAmenitiesModalList');
    const titleEl = document.getElementById('hdAmenitiesModalTitle');
    const closeBtn = document.getElementById('hdAmenitiesModalClose');
    const imgWrap = document.getElementById('hdAmenitiesModalImgWrap');
    const imgEl = document.getElementById('hdAmenitiesModalImg');
    const imgPrevBtn = document.getElementById('hdAmenitiesModalImgPrev');
    const imgNextBtn = document.getElementById('hdAmenitiesModalImgNext');
    const imgCountEl = document.getElementById('hdAmenitiesModalImgCount');
    const metaEl = document.getElementById('hdAmenitiesModalMeta');
    if (!modal || !listEl || !titleEl) return;

    const bedIcon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 4v16M22 4v16M2 8h20M6 4v4M18 4v4"/></svg>';
    const sizeIcon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16v16H4z M4 9h16 M9 4v16"/></svg>';
    const guestIcon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2 M12 3a4 4 0 1 0 0 8 4 4 0 0 0 0-8z"/></svg>';

    let modalImages = [];
    let modalImageIndex = 0;

    function renderModalImage() {
      if (!modalImages.length) return;
      imgEl.src = modalImages[modalImageIndex];
      const multiple = modalImages.length > 1;
      imgPrevBtn.hidden = !multiple;
      imgNextBtn.hidden = !multiple;
      imgCountEl.hidden = !multiple;
      if (multiple) imgCountEl.textContent = (modalImageIndex + 1) + ' / ' + modalImages.length;
    }

    imgPrevBtn?.addEventListener('click', () => {
      if (!modalImages.length) return;
      modalImageIndex = (modalImageIndex - 1 + modalImages.length) % modalImages.length;
      renderModalImage();
    });
    imgNextBtn?.addEventListener('click', () => {
      if (!modalImages.length) return;
      modalImageIndex = (modalImageIndex + 1) % modalImages.length;
      renderModalImage();
    });

    function openAmenitiesModal({ items, title, image, images, bed, size, guests }) {
      titleEl.textContent = title || 'Room Amenities';

      modalImages = Array.isArray(images) && images.length ? images : (image ? [image] : []);
      modalImageIndex = 0;

      if (modalImages.length) {
        imgEl.alt = title || '';
        imgWrap.hidden = false;
        renderModalImage();
      } else {
        imgWrap.hidden = true;
      }

      const meta = [];
      if (guests) meta.push(guestIcon + 'Fits max. ' + guests + ' guests');
      if (bed) meta.push(bedIcon + bed);
      if (size) meta.push(sizeIcon + size);
      metaEl.innerHTML = meta.map(html => '<span>' + html + '</span>').join('');

      listEl.innerHTML = items.map(text => (
        '<div class="hd-point"><span class="hd-point-icon"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M20 6L9 17l-5-5"/></svg></span>' + text + '</div>'
      )).join('');

      modal.classList.add('open');
      document.body.style.overflow = 'hidden';
    }
    function closeAmenitiesModal() {
      modal.classList.remove('open');
      document.body.style.overflow = '';
    }
    closeBtn?.addEventListener('click', closeAmenitiesModal);
    modal.addEventListener('click', (e) => { if (e.target === modal) closeAmenitiesModal(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && modal.classList.contains('open')) closeAmenitiesModal(); });

    // Shared by the "Read more" button and the room-card thumbnail click —
    // both open the same modal for a given room card, gathering whatever
    // inclusions list happens to be on it (may be none).
    window.hdOpenRoomModalFor = function (roomCard) {
      if (!roomCard) return;
      const list = roomCard.querySelector('.hd-room-inc');
      const items = list ? Array.from(list.querySelectorAll('span')).map(s => s.textContent.trim()).filter(Boolean) : [];
      let roomImages = [];
      try { roomImages = JSON.parse(roomCard.dataset.roomImages || '[]'); } catch (e) { roomImages = []; }
      openAmenitiesModal({
        items,
        title: roomCard.dataset.roomTitle,
        image: roomCard.dataset.roomImage,
        images: roomImages,
        bed: roomCard.dataset.roomBed,
        size: roomCard.dataset.roomSize,
        guests: roomCard.dataset.roomGuests,
      });
    };

  })();

  /* ===== HOTEL INFO MODAL (Overview / Amenities / Policies) ===== */
  window.openHotelInfoModal = function (tabId) {
    const hiModal = document.getElementById('hdHotelInfoModal');
    if (!hiModal) return;

    const panelId = 'hdim-' + (tabId || 'overview');
    hiModal.querySelectorAll('.hdim-tab').forEach(t => t.classList.remove('active'));
    hiModal.querySelectorAll('.hdim-panel').forEach(p => p.classList.remove('active'));

    let targetTab = hiModal.querySelector('[data-hdim-tab="' + panelId + '"]');
    let targetPanel = document.getElementById(panelId);

    // Fallback to first available tab/panel if the requested one is not present
    if (!targetTab || !targetPanel) {
      targetTab = hiModal.querySelector('.hdim-tab');
      if (targetTab && targetTab.dataset.hdimTab) {
        targetPanel = document.getElementById(targetTab.dataset.hdimTab);
      }
    }

    if (targetTab)   targetTab.classList.add('active');
    if (targetPanel) targetPanel.classList.add('active');

    const body = hiModal.querySelector('.hdim-body');
    if (body) body.scrollTop = 0;

    hiModal.classList.add('open');
    document.body.style.overflow = 'hidden';
  };

  window.closeHotelInfoModal = function () {
    const hiModal = document.getElementById('hdHotelInfoModal');
    if (hiModal) hiModal.classList.remove('open');
    document.body.style.overflow = '';
  };

  (function () {
    const hiModal = document.getElementById('hdHotelInfoModal');
    if (!hiModal) return;

    // Tab switching via event delegation on tab container
    const tabsWrap = hiModal.querySelector('.hdim-tabs');
    if (tabsWrap) {
      tabsWrap.addEventListener('click', (e) => {
        const tab = e.target.closest('.hdim-tab');
        if (!tab || !tab.dataset.hdimTab) return;
        hiModal.querySelectorAll('.hdim-tab').forEach(t => t.classList.remove('active'));
        hiModal.querySelectorAll('.hdim-panel').forEach(p => p.classList.remove('active'));
        tab.classList.add('active');
        const target = document.getElementById(tab.dataset.hdimTab);
        if (target) target.classList.add('active');
        const body = hiModal.querySelector('.hdim-body');
        if (body) body.scrollTop = 0;
      });
    }

    const hiClose = document.getElementById('hdHotelInfoModalClose');
    hiClose?.addEventListener('click', window.closeHotelInfoModal);
    hiModal.addEventListener('click', e => { if (e.target === hiModal) window.closeHotelInfoModal(); });
    document.addEventListener('keydown', e => {
      if (e.key === 'Escape' && hiModal.classList.contains('open')) window.closeHotelInfoModal();
    });
  })();


  /* ===== LIVE ROOM LIST (handlers bound per container) ===== */
  // Called for the whole page now, and again for the rooms fetched after
  // the page opens (loader below).
  function initLiveRooms(root) {
    root.querySelectorAll('.hd-inc-readmore-btn').forEach(btn => {
      const roomCard = btn.closest('[data-room-title]');
      btn.addEventListener('click', () => window.hdOpenRoomModalFor(roomCard));
    });

    root.querySelectorAll('.hd-room-gallery').forEach(slider => {
      let isDown = false;
      let startX;
      let scrollLeft;

      slider.addEventListener('mousedown', (e) => {
        isDown = true;
        slider.style.scrollSnapType = 'none';
        startX = e.pageX - slider.offsetLeft;
        scrollLeft = slider.scrollLeft;
      });

      slider.addEventListener('mouseleave', () => {
        isDown = false;
        slider.style.scrollSnapType = 'x mandatory';
      });

      slider.addEventListener('mouseup', () => {
        isDown = false;
        slider.style.scrollSnapType = 'x mandatory';
      });

      slider.addEventListener('mousemove', (e) => {
        if (!isDown) return;
        e.preventDefault();
        const x = e.pageX - slider.offsetLeft;
        const walk = (x - startX) * 2; // Scroll-fast
        slider.scrollLeft = scrollLeft - walk;
      });
    });

    /* ===== ARROW BUTTONS FOR GALLERY ===== */
    root.querySelectorAll('.hd-room-gallery-wrap').forEach(wrap => {
      const slider = wrap.querySelector('.hd-room-gallery');
      const prevBtn = wrap.querySelector('.hd-rg-prev');
      const nextBtn = wrap.querySelector('.hd-rg-next');

      if (!slider || !prevBtn || !nextBtn) return;

      prevBtn.addEventListener('click', () => {
        const scrollAmount = slider.clientWidth; // Scroll one image width
        slider.scrollBy({ left: -scrollAmount, behavior: 'smooth' });
      });

      nextBtn.addEventListener('click', () => {
        const scrollAmount = slider.clientWidth;
        slider.scrollBy({ left: scrollAmount, behavior: 'smooth' });
      });
    });

    /* ===== MORE OPTIONS (same offer from other suppliers) ===== */
    root.querySelectorAll('.hd-rate-more-options').forEach(btn => {
      btn.addEventListener('click', () => {
        const list = document.getElementById(btn.dataset.more);
        if (!list) return;
        const open = list.hidden;
        list.hidden = !open;
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        btn.classList.toggle('is-open', open);
      });
    });

    /* ===== ROOM TYPES TOOLBAR (search + quick filters) ===== */
    (function () {
      const toolbar = document.getElementById('hdRoomToolbar');
      if (!toolbar) return;

      const searchInput = document.getElementById('hdRoomSearch');
      const chips = toolbar.querySelectorAll('.hd-room-chip[data-filter]');
      const mealWrap = document.getElementById('hdRoomMealWrap');
      const mealTrigger = document.getElementById('hdRoomMealTrigger');
      const mealMenu = document.getElementById('hdRoomMealMenu');
      const mealCount = document.getElementById('hdRoomMealCount');
      const mealBoxes = mealMenu ? mealMenu.querySelectorAll('input[type="checkbox"]') : [];
      const countLabel = document.getElementById('hdRoomCount');
      const emptyState = document.getElementById('hdRoomEmpty');
      const clearButtons = document.querySelectorAll('#hdRoomClear, #hdRoomEmpty [data-clear]');
      const total = countLabel ? parseInt(countLabel.dataset.total, 10) || 0 : 0;

      function apply() {
        const term = (searchInput?.value || '').trim().toLowerCase();
        const active = {};
        chips.forEach(chip => { active[chip.dataset.filter] = chip.getAttribute('aria-pressed') === 'true'; });
        const meals = Array.from(mealBoxes).filter(b => b.checked).map(b => b.value);
        let visible = 0;

        document.querySelectorAll('.hd-room-group-card').forEach(group => {
          let groupVisible = 0;
          group.querySelectorAll('.hd-rate-row').forEach(row => {
            const show = (!term || (row.dataset.search || '').includes(term))
              && (!active.refundable || row.dataset.refundable === '1')
              && (!active.breakfast || row.dataset.breakfast === '1')
              && (!active.pan || row.dataset.panRequired === '0')
              && (!meals.length || meals.includes(row.dataset.meal));
            row.classList.toggle('hd-filtered-out', !show);
            // A "More options" rate is the same offer as the one above it, so
            // it is not counted again (as on TripJack).
            if (show && !row.classList.contains('hd-rate-extra')) groupVisible++;
          });
          group.classList.toggle('hd-filtered-out', groupVisible === 0);
          visible += groupVisible;
        });

        if (countLabel) {
          countLabel.textContent = 'Showing results of ' + visible + ' of ' + total + ' room ' + (total === 1 ? 'option' : 'options');
        }
        if (emptyState) emptyState.hidden = visible > 0;
        if (mealCount) {
          mealCount.hidden = meals.length === 0;
          mealCount.textContent = meals.length;
        }
        mealTrigger?.classList.toggle('has-selection', meals.length > 0);
        const anyActive = !!term || meals.length > 0 || Object.values(active).some(Boolean);
        const toolbarClear = document.getElementById('hdRoomClear');
        if (toolbarClear) toolbarClear.hidden = !anyActive;
      }

      chips.forEach(chip => chip.addEventListener('click', () => {
        chip.setAttribute('aria-pressed', chip.getAttribute('aria-pressed') === 'true' ? 'false' : 'true');
        apply();
      }));
      searchInput?.addEventListener('input', apply);
      mealBoxes.forEach(box => box.addEventListener('change', apply));

      function setMealOpen(open) {
        if (!mealMenu) return;
        mealMenu.hidden = !open;
        mealTrigger?.setAttribute('aria-expanded', open ? 'true' : 'false');
      }
      mealTrigger?.addEventListener('click', (e) => {
        e.stopPropagation();
        setMealOpen(mealMenu.hidden);
      });
      document.addEventListener('click', (e) => {
        if (mealWrap && !mealWrap.contains(e.target)) setMealOpen(false);
      });
      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && mealMenu && !mealMenu.hidden) {
          setMealOpen(false);
          mealTrigger?.focus();
        }
      });

      clearButtons.forEach(btn => btn.addEventListener('click', () => {
        if (searchInput) searchInput.value = '';
        chips.forEach(chip => chip.setAttribute('aria-pressed', 'false'));
        mealBoxes.forEach(box => { box.checked = false; });
        apply();
      }));
    })();

    /* ===== ROOM CARD PHOTO GALLERY (Available Rooms list) ===== */
    // Photos are read from data-images on every click: the loader below can
    // fill them in after the page opens.
    root.querySelectorAll('.hd-room-card-gallery').forEach(gallery => {
      const img = gallery.querySelector('.hd-room-card-gallery-img');
      const countLabel = gallery.querySelector('.hd-room-card-gallery-count');
      const photos = () => { try { return JSON.parse(gallery.dataset.images || '[]'); } catch (e) { return []; } };
      const index = () => parseInt(gallery.dataset.index, 10) || 0;

      function show(i) {
        const images = photos();
        if (images.length < 2) return;
        const next = (i + images.length) % images.length;
        gallery.dataset.index = next;
        img.src = images[next];
        if (countLabel) countLabel.textContent = (next + 1) + ' / ' + images.length;
      }

      // Clicking the thumbnail opens just the photo in the full-screen
      // lightbox — room/booking details are a separate "View more details"
      // action, not this click.
      gallery.style.cursor = 'pointer';
      gallery.addEventListener('click', (e) => {
        if (e.target.closest('.hd-room-card-gallery-btn')) return;
        const images = photos();
        window.openLightboxWithImages?.(images.length ? images : [img.src], index());
      });
      gallery.querySelector('.hd-room-card-gallery-prev')?.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        show(index() - 1);
      });
      gallery.querySelector('.hd-room-card-gallery-next')?.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        show(index() + 1);
      });
    });

    /* ===== ROOM PHOTOS NOT SAVED YET ===== */
    // Rooms shown without a photo on a hotel not refreshed today: ask our
    // server, which reads the hotel's rooms from TripJack now, and swap the
    // photos in, so the first guest sees them too.
    (function () {
      const pending = root.querySelectorAll('.hd-room-photo-pending');
      const url = document.getElementById('htl-room-section')?.dataset.roomPhotosUrl;
      if (!pending.length || !url) return;

      fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
        .then(r => (r.ok ? r.json() : { rooms: {} }))
        .catch(() => ({ rooms: {} }))
        .then(data => {
          const rooms = (data && data.rooms) || {};
          pending.forEach(el => {
            el.classList.remove('hd-room-photo-pending');
            const codes = (el.dataset.roomCodes || '').split(',').filter(Boolean);
            const hit = codes.map(c => rooms[c]).find(r => r && r.images && r.images.length);
            if (!hit) return; // TripJack has no photo of this room either
            const images = hit.images;

            if (el.tagName === 'IMG') { el.src = images[0]; return; } // a Room Combo room

            el.dataset.images = JSON.stringify(images);
            el.dataset.index = 0;
            const img = el.querySelector('.hd-room-card-gallery-img');
            if (img) img.src = images[0];
            const many = images.length > 1;
            el.querySelectorAll('.hd-room-card-gallery-btn, .hd-room-card-gallery-count').forEach(b => { b.hidden = !many; });
            const count = el.querySelector('.hd-room-card-gallery-count');
            if (count) count.textContent = '1 / ' + images.length;
            const card = el.closest('.hd-room-group-card');
            if (card) {
              card.dataset.roomImage = images[0];
              card.dataset.roomImages = JSON.stringify(images);
            }
          });
        });
    })();
  }
  initLiveRooms(document);

  /* ===== LIVE ROOMS AND PRICES (fetched after the page opens) ===== */
  // The page opens without waiting for TripJack; the rooms and the booking
  // card's price are asked for here and dropped in (HotelController::hotelRooms).
  (function () {
    const section = document.getElementById('htl-room-section');
    const url = section?.dataset.roomsUrl;
    const target = document.getElementById('hdLiveRooms');
    if (!url || !target || !document.getElementById('hdRatesLoading')) return;

    const loadingHtml = '<span class="hd-rates-spinner" aria-hidden="true"></span><span>Checking live rooms and prices for your dates…</span>';

    function failed() {
      const box = document.getElementById('hdRatesLoading');
      if (box) {
        box.innerHTML = '<span>Live rates could not be loaded right now. <button type="button" class="hd-rates-retry">Try again</button></span>';
        box.querySelector('.hd-rates-retry').addEventListener('click', () => { box.innerHTML = loadingHtml; load(); });
      }
      const cardBox = document.querySelector('#hdBookCardPrice .hd-rates-loading');
      if (cardBox) cardBox.innerHTML = '<span>Live rates could not be loaded right now.</span>';
    }

    function load() {
      fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
        .then(r => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
        .then(data => {
          if (!data || typeof data.rooms !== 'string') throw new Error('bad reply');
          target.innerHTML = data.rooms;
          const card = document.getElementById('hdBookCardPrice');
          if (card && typeof data.card === 'string') card.outerHTML = data.card;
          window.hdInitRoomRows?.(target);
          initLiveRooms(target);
        })
        .catch(failed);
    }
    load();
  })();

  /* ===== STAY MODIFIER BAR (Change Dates, Guests, Place) ===== */
  (function () {
    const form = document.getElementById('hdSearchForm');
    const destInput = document.getElementById('hdModDestinationSearch');
    const checkInDisplay = document.getElementById('hdModCheckIn');
    const checkOutDisplay = document.getElementById('hdModCheckOut');
    const checkInIso = document.getElementById('hdModCheckInIso');
    const checkOutIso = document.getElementById('hdModCheckOutIso');
    const nightsBadge = document.getElementById('hdModNightsBadge');
    const rangeInput = document.getElementById('hdModRangePicker');
    const guestField = document.getElementById('hdModGuestField');
    const guestPopover = document.getElementById('hdModGuestPopover');
    const guestSummary = document.getElementById('hdModGuestSummary');
    const roomBlocksEl = document.getElementById('hdModRoomBlocks');
    const addRoomBtn = document.getElementById('hdModAddRoomBtn');
    const applyBtn = document.getElementById('hdModGuestApplyBtn');

    if (!form || !rangeInput || typeof flatpickr === 'undefined') return;

    // 0. Custom Destination Dropdown
    const destField = document.getElementById('hdModDestField');
    const destPopover = document.getElementById('hdModDestPopover');
    const noResults = document.getElementById('hdModDestNoResults');
    // Like MakeMyTrip: typing alone shouldn't be enough to re-search —
    // the guest must actually pick from the list. The pre-filled value
    // (this hotel's own destination) counts as already confirmed; any
    // typing invalidates it until a real selection is made again.
    let destConfirmed = true;
    if (destField && destInput && destPopover) {
      const destList = document.getElementById('hdModDestList');
      const popularHtml = destList ? destList.innerHTML : '';
      let showingServerResults = false;
      let suggestTimer = null;
      let suggestController = null;
      let pickedSlug = '';
      let destActiveIdx = -1;
      const destOptionsNow = () => destList ? Array.from(destList.querySelectorAll('.htl-dest-option')) : [];

      function openDestDropdown() {
        destPopover.classList.add('open');
        destField.classList.add('open');
        filterDestOptions();
      }

      function closeDestDropdown() {
        destPopover.classList.remove('open');
        destField.classList.remove('open');
        destActiveIdx = -1;
        destOptionsNow().forEach(opt => opt.classList.remove('highlighted'));
      }

      function escapeDestHtml(str) {
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML.replace(/"/g, '&quot;');
      }

      // Empty or one letter: the popular few sent with the page. Two or
      // more letters: every city searched on the server, best match first.
      function filterDestOptions() {
        const q = destInput.value.trim().toLowerCase();
        destActiveIdx = -1;
        if (q.length >= 2 && window.hotelPage.suggestionsUrl) {
          clearTimeout(suggestTimer);
          const memory = window.HotelSearchMemory || null;
          // Asked lately in this tab: no wait at all.
          const wait = memory && memory.cached(q) ? 0 : 150;
          suggestTimer = setTimeout(() => {
            if (suggestController) suggestController.abort();
            suggestController = new AbortController();
            const request = memory
              ? memory.suggestions(window.hotelPage.suggestionsUrl, q, suggestController.signal)
              : fetch(window.hotelPage.suggestionsUrl + '?q=' + encodeURIComponent(q), { signal: suggestController.signal })
                .then(res => res.ok ? res.json() : { destinations: [] });
            request
              .then(data => {
                const list = data.destinations || [];
                destList.innerHTML = list.map(d => '<div class="htl-dest-option" style="display:flex" data-value="' + escapeDestHtml(d.name) + '" data-slug="' + escapeDestHtml(d.slug) + '">'
                  + (memory
                    ? memory.destinationHtml(d, escapeDestHtml)
                    : '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>'
                      + '<span class="htl-dest-option-property-text"><span>' + escapeDestHtml(d.name) + '</span>'
                      + (d.subtitle ? '<span class="htl-dest-option-city">' + escapeDestHtml(d.subtitle) + '</span>' : '')
                      + '</span>')
                  + '</div>').join('');
                showingServerResults = true;
                if (noResults) noResults.style.display = list.length ? 'none' : 'block';
              })
              .catch(() => {});
          }, wait);
          return;
        }
        clearTimeout(suggestTimer);
        if (showingServerResults) {
          destList.innerHTML = popularHtml;
          showingServerResults = false;
        }
        let matchCount = 0;
        destOptionsNow().forEach(opt => {
          const val = (opt.dataset.search || opt.dataset.value || '').toLowerCase();
          const show = !q || val.includes(q);
          opt.style.display = show ? 'flex' : 'none';
          if (show) matchCount++; else opt.classList.remove('highlighted');
        });
        if (noResults) noResults.style.display = matchCount === 0 ? 'block' : 'none';
      }

      function selectDestOption(val, slug) {
        destInput.value = val;
        pickedSlug = slug || '';
        window.hdPickedDestSlug = pickedSlug;
        destConfirmed = true;
        closeDestDropdown();
        if (checkInIso && !checkInIso.value && typeof fp !== 'undefined') fp.open();
      }

      destInput.addEventListener('focus', openDestDropdown);
      destField.addEventListener('click', (e) => {
        if (e.target.closest('#hdModDestPopover')) return;
        if (destPopover.classList.contains('open') && e.target !== destInput) {
          closeDestDropdown();
        } else {
          openDestDropdown();
          destInput.focus();
        }
      });

      destInput.addEventListener('input', () => {
        destConfirmed = false;
        window.hdPickedDestSlug = '';
        if (!destPopover.classList.contains('open')) {
          openDestDropdown();
        } else {
          filterDestOptions();
        }
      });

      destInput.addEventListener('keydown', (e) => {
        const visibleOpts = destOptionsNow().filter(opt => opt.style.display !== 'none');
        if (!destPopover.classList.contains('open')) {
          if (e.key === 'ArrowDown' || e.key === 'Enter') {
            openDestDropdown();
            e.preventDefault();
          }
          return;
        }

        if (e.key === 'ArrowDown') {
          e.preventDefault();
          destActiveIdx = (destActiveIdx + 1) % visibleOpts.length;
          visibleOpts.forEach((opt, idx) => opt.classList.toggle('highlighted', idx === destActiveIdx));
          if (visibleOpts[destActiveIdx]) visibleOpts[destActiveIdx].scrollIntoView({ block: 'nearest' });
        } else if (e.key === 'ArrowUp') {
          e.preventDefault();
          destActiveIdx = (destActiveIdx - 1 + visibleOpts.length) % visibleOpts.length;
          visibleOpts.forEach((opt, idx) => opt.classList.toggle('highlighted', idx === destActiveIdx));
          if (visibleOpts[destActiveIdx]) visibleOpts[destActiveIdx].scrollIntoView({ block: 'nearest' });
        } else if (e.key === 'Enter') {
          e.preventDefault();
          if (destActiveIdx >= 0 && visibleOpts[destActiveIdx]) {
            selectDestOption(visibleOpts[destActiveIdx].dataset.value, visibleOpts[destActiveIdx].dataset.slug);
          } else if (visibleOpts.length > 0) {
            selectDestOption(visibleOpts[0].dataset.value, visibleOpts[0].dataset.slug);
          } else {
            closeDestDropdown();
          }
        } else if (e.key === 'Escape') {
          closeDestDropdown();
        }
      });

      // Options are redrawn as the guest types, so one listener on the list.
      if (destList) {
        destList.addEventListener('click', (e) => {
          const opt = e.target.closest('.htl-dest-option');
          if (!opt) return;
          e.stopPropagation();
          selectDestOption(opt.dataset.value, opt.dataset.slug);
        });
      }

      document.addEventListener('click', (e) => {
        if (!destField.contains(e.target)) {
          closeDestDropdown();
        }
      });
    }

    // 1. Initialize Flatpickr Date Range Picker
    const initialCheckIn = checkInIso?.value || null;
    const initialCheckOut = checkOutIso?.value || null;

    let editingField = null, rangeBeforeEdit = [], keepGuestsClosed = false, halfCheckIn = null;
    const fp = flatpickr(rangeInput, {
      mode: 'range',
      minDate: 'today',
      dateFormat: 'Y-m-d',
      showMonths: window.innerWidth > 768 ? 2 : 1,
      positionElement: document.getElementById('hdModCheckInField'),
      // Clicking the Check-in / Check-out boxes isn't "clicking away":
      // otherwise flatpickr drops a check-in that has no check-out yet.
      ignoredFocusElements: [document.getElementById('hdModCheckInField'), document.getElementById('hdModCheckOutField')].filter(Boolean),
      defaultDate: initialCheckIn && initialCheckOut ? [initialCheckIn, initialCheckOut] : null,
      onChange: function (selectedDates, dateStr, instance) {
        if (keepHalfPickedCheckIn(instance, selectedDates)) return;
        halfCheckIn = selectedDates.length === 1 ? selectedDates[0] : null;
        // Opened from one box with a stay already picked, a click changes
        // only that date (range mode would otherwise start a new stay):
        // Check-out + a later date keeps the check-in; Check-in + a date
        // before the check-out keeps the check-out. Anything else (or a
        // stay over TripJack's 30 nights) starts a fresh selection.
        if (editingField && selectedDates.length === 1 && rangeBeforeEdit.length === 2) {
          const picked = selectedDates[0];
          const [oldIn, oldOut] = rangeBeforeEdit;
          const range = editingField === 'out' ? [oldIn, picked] : [picked, oldOut];
          if (range[1] > range[0] && (range[1] - range[0]) / 86400000 <= 30) {
            editingField = null;
            keepGuestsClosed = true;
            instance.setDate(range, true);
            instance.close();
            return;
          }
        }
        editingField = null;
        // A hotel stay needs at least 1 night — clicking the same day
        // twice (a same-day "range") would otherwise submit check-in ===
        // check-out. Nudge check-out to the next day instead of leaving a
        // 0-night range (this is exactly the "1 Room, 2 Adults ... 0N"
        // bug — same-day search must never be reachable).
        if (selectedDates.length === 2 && selectedDates[0].getTime() === selectedDates[1].getTime()) {
          const nextDay = new Date(selectedDates[0]);
          nextDay.setDate(nextDay.getDate() + 1);
          instance.setDate([selectedDates[0], nextDay], true);
          return;
        }
        // TripJack accepts at most 30 nights: once check-in is picked,
        // grey out check-out dates beyond that (cleared again after).
        if (selectedDates.length === 1) {
          const lastOut = new Date(selectedDates[0]);
          lastOut.setDate(lastOut.getDate() + 30);
          // set() redraws the calendar on the picked month: keep the months the guest is looking at.
          const shownMonth = instance.currentMonth, shownYear = instance.currentYear;
          instance.set('maxDate', lastOut);
          instance.currentMonth = shownMonth; instance.currentYear = shownYear; instance.redraw();
        } else {
          // set() redraws the calendar on the picked month: keep the months the guest is looking at.
          const shownMonth = instance.currentMonth, shownYear = instance.currentYear;
          instance.set('maxDate', null);
          instance.currentMonth = shownMonth; instance.currentYear = shownYear; instance.redraw();
        }
        if (selectedDates.length >= 1) {
          checkInDisplay.value = instance.formatDate(selectedDates[0], 'D, j M Y');
          checkInIso.value = instance.formatDate(selectedDates[0], 'Y-m-d');
        } else {
          checkInDisplay.value = '';
          checkInIso.value = '';
        }
        if (selectedDates.length === 2) {
          checkOutDisplay.value = instance.formatDate(selectedDates[1], 'D, j M Y');
          checkOutIso.value = instance.formatDate(selectedDates[1], 'Y-m-d');
          const nights = Math.round((selectedDates[1] - selectedDates[0]) / 86400000);
          nightsBadge.textContent = nights + 'N';
          nightsBadge.hidden = false;
        } else {
          checkOutDisplay.value = '';
          checkOutIso.value = '';
          nightsBadge.hidden = true;
        }
      },
      onClose: function (selectedDates) {
        if (keepGuestsClosed) { keepGuestsClosed = false; return; }
        if (selectedDates.length === 2 && guestField && guestPopover) {
          guestPopover.classList.add('open');
          guestField.classList.add('open');
        }
      },
    });

    // Only a check-in picked so far (box opened from one of the two fields):
    // from Check-out, a later date is the check-out, an earlier one a new
    // check-in; from Check-in, any date is the new check-in.
    function keepHalfPickedCheckIn(instance, selectedDates) {
      if (!editingField || rangeBeforeEdit.length !== 1 || selectedDates.length !== 2) return false;
      const oldIn = rangeBeforeEdit[0].getTime();
      const picked = selectedDates[0].getTime() === oldIn ? selectedDates[1] : selectedDates[0];
      if (editingField === 'out' && picked.getTime() > oldIn) return false;
      editingField = null;
      rangeBeforeEdit = [];
      instance.setDate([picked], true);
      return true;
    }

    [checkInDisplay, checkOutDisplay].forEach(el => {
      if (el) el.addEventListener('click', (e) => {
        e.stopPropagation();
        // The calendar was closed with only a check-in (flatpickr forgets it then): put it back.
        if (fp.selectedDates.length === 0 && halfCheckIn) {
          editingField = null;
          rangeBeforeEdit = [];
          fp.setDate([halfCheckIn], true);
        }
        editingField = el === checkOutDisplay ? 'out' : 'in';
        rangeBeforeEdit = fp.selectedDates.slice();
        fp.open();
      });
    });

    if (initialCheckIn && initialCheckOut) {
      const d1 = new Date(initialCheckIn);
      const d2 = new Date(initialCheckOut);
      checkInDisplay.value = fp.formatDate(d1, 'D, j M Y');
      checkOutDisplay.value = fp.formatDate(d2, 'D, j M Y');
      const nights = Math.round((d2 - d1) / 86400000);
      if (nights > 0) {
        nightsBadge.textContent = nights + 'N';
        nightsBadge.hidden = false;
      }
    }

    // 2. Rooms & Guests State Management
    const initialRoomCount = parseInt(document.getElementById('hdModRooms')?.value || '1', 10);
    const initialAdults = parseInt(document.getElementById('hdModAdults')?.value || '2', 10);
    const initialChildren = parseInt(document.getElementById('hdModChildren')?.value || '0', 10);
    const initialAgesPool = (document.getElementById('hdModChildAges')?.value || '')
      .split(',').map(v => v.trim()).filter(v => v !== '').map(v => parseInt(v, 10));

    let rooms = [];
    // The guest's own per-room layout ("1-5.8|2") when there is one.
    const initialConfig = (document.getElementById('hdModRoomConfig')?.value || '').trim();
    if (initialConfig) {
      rooms = initialConfig.split('|').map(p => {
        const [a, ages] = p.split('-');
        const childAges = ages ? ages.split('.').map(v => parseInt(v, 10)) : [];
        return { adults: parseInt(a, 10), children: childAges.length, childAges };
      });
    } else {
      let remA = initialAdults, remC = initialChildren;
      let ageCursor = 0;
      for (let i = 0; i < initialRoomCount; i++) {
        const left = initialRoomCount - i;
        const a = Math.max(1, Math.ceil(remA / left));
        const c = Math.floor(remC / left);
        const ages = [];
        for (let k = 0; k < c; k++) {
          ages.push(ageCursor < initialAgesPool.length ? initialAgesPool[ageCursor++] : null);
        }
        rooms.push({ adults: a, children: c, childAges: ages });
        remA -= a;
        remC -= c;
      }
    }

    function ageOptions(selected) {
      let opts = '<option value="" disabled ' + (selected === null ? 'selected' : '') + '>Age</option>';
      for (let age = 0; age <= 17; age++) {
        opts += `<option value="${age}" ${selected === age ? 'selected' : ''}>${age} ${age === 1 ? 'yr' : 'yrs'}</option>`;
      }
      return opts;
    }

    function renderModRoomBlocks() {
      if (!roomBlocksEl) return;
      roomBlocksEl.innerHTML = '';
      rooms.forEach((room, i) => {
        const block = document.createElement('div');
        block.className = 'htl-room-block';
        const childAgeRows = room.children > 0 ? `
          <div class="htl-child-ages">
            ${room.childAges.map((age, ci) => `
              <div class="htl-child-age-row">
                <span class="htl-guest-row-label" style="font-size:12px;">Child ${ci + 1} Age</span>
                <select data-room="${i}" data-child="${ci}" class="htl-child-age-select" required>${ageOptions(age)}</select>
              </div>
            `).join('')}
          </div>` : '';
        block.innerHTML = `
          <div class="htl-room-block-header">
            <span class="htl-room-block-title">Room ${i + 1}</span>
            ${rooms.length > 1 ? `<button type="button" class="htl-room-block-remove" data-remove="${i}">Remove</button>` : ''}
          </div>
          <div class="htl-guest-row">
            <span class="htl-guest-row-label">Adults</span>
            <div class="htl-guest-ctrl">
              <button type="button" data-room="${i}" data-key="adults" data-dir="-1" ${room.adults <= 1 ? 'disabled' : ''}>&minus;</button>
              <span>${room.adults}</span>
              <button type="button" data-room="${i}" data-key="adults" data-dir="1" ${room.adults >= 6 ? 'disabled' : ''}>+</button>
            </div>
          </div>
          <div class="htl-guest-row">
            <span class="htl-guest-row-label">Children<small>0-17 years old</small></span>
            <div class="htl-guest-ctrl">
              <button type="button" data-room="${i}" data-key="children" data-dir="-1" ${room.children <= 0 ? 'disabled' : ''}>&minus;</button>
              <span>${room.children}</span>
              <button type="button" data-room="${i}" data-key="children" data-dir="1" ${room.children >= 4 ? 'disabled' : ''}>+</button>
            </div>
          </div>
          ${childAgeRows}
        `;
        roomBlocksEl.appendChild(block);
      });

      roomBlocksEl.querySelectorAll('[data-key]').forEach(btn => {
        btn.addEventListener('click', () => {
          const i = parseInt(btn.dataset.room, 10);
          const key = btn.dataset.key;
          const dir = parseInt(btn.dataset.dir, 10);
          const max = key === 'adults' ? 6 : 4;
          const min = key === 'adults' ? 1 : 0;
          rooms[i][key] = Math.min(max, Math.max(min, rooms[i][key] + dir));
          if (key === 'children') {
            const c = rooms[i].children;
            const ages = rooms[i].childAges;
            rooms[i].childAges = c > ages.length ? ages.concat(new Array(c - ages.length).fill(null)) : ages.slice(0, c);
          }
          renderModRoomBlocks();
        });
      });

      roomBlocksEl.querySelectorAll('[data-remove]').forEach(btn => {
        btn.addEventListener('click', () => {
          rooms.splice(parseInt(btn.dataset.remove, 10), 1);
          renderModRoomBlocks();
        });
      });

      roomBlocksEl.querySelectorAll('.htl-child-age-select').forEach(sel => {
        sel.addEventListener('change', () => {
          const i = parseInt(sel.dataset.room, 10);
          const ci = parseInt(sel.dataset.child, 10);
          rooms[i].childAges[ci] = sel.value === '' ? null : parseInt(sel.value, 10);
        });
      });
    }
    renderModRoomBlocks();

    if (addRoomBtn) {
      addRoomBtn.addEventListener('click', () => {
        if (rooms.length >= 9) return;
        rooms.push({ adults: 1, children: 0, childAges: [] });
        renderModRoomBlocks();
      });
    }

    function syncGuestFields() {
      const totalAdults = rooms.reduce((s, r) => s + r.adults, 0);
      const totalChildren = rooms.reduce((s, r) => s + r.children, 0);
      const allAges = rooms.flatMap(r => r.childAges).filter(a => a !== null);
      document.getElementById('hdModRooms').value = rooms.length;
      document.getElementById('hdModAdults').value = totalAdults;
      document.getElementById('hdModChildren').value = totalChildren;
      document.getElementById('hdModChildAges').value = allAges.join(',');
      document.getElementById('hdModRoomConfig').value = rooms.map(r => r.adults + (r.childAges.length ? '-' + r.childAges.join('.') : '')).join('|');
      let summary = rooms.length + (rooms.length === 1 ? ' Room, ' : ' Rooms, ') + totalAdults + (totalAdults === 1 ? ' Adult' : ' Adults');
      if (totalChildren > 0) summary += ', ' + totalChildren + (totalChildren === 1 ? ' Child' : ' Children');
      if (guestSummary) guestSummary.textContent = summary;
    }
    syncGuestFields();

    function applyGuestState() {
      const missingAge = rooms.some(r => r.childAges.some(a => a === null));
      if (missingAge) {
        alert('Please select an age for every child before applying.');
        return false;
      }
      syncGuestFields();
      return true;
    }

    if (applyBtn) {
      applyBtn.addEventListener('click', () => {
        if (!applyGuestState()) return;
        guestPopover.classList.remove('open');
        guestField.classList.remove('open');
      });
    }

    if (guestField) {
      guestField.addEventListener('click', (e) => {
        guestPopover.classList.toggle('open');
        guestField.classList.toggle('open');
      });
    }

    document.addEventListener('click', (e) => {
      if (guestPopover && !guestField.contains(e.target)) {
        guestPopover.classList.remove('open');
        guestField.classList.remove('open');
      }
    });

    // 3. Smart Form Submission
    form.addEventListener('submit', function (e) {
      e.preventDefault();

      const origDest = (destInput?.dataset.originalDest || '').trim().toLowerCase();
      const currDest = (destInput?.value || '').trim().toLowerCase();
      const inIso = checkInIso?.value || '';
      const outIso = checkOutIso?.value || '';

      if (!currDest) {
        destInput?.focus();
        alert('Please enter a destination or place.');
        return;
      }

      // Text was typed/edited but never actually picked from the dropdown
      // (and isn't just the untouched original value) — require a real
      // selection instead of searching raw typed text.
      if (currDest !== origDest && !destConfirmed) {
        destInput?.focus();
        if (typeof showToast === 'function') {
          showToast('Almost there', 'Please pick a destination from the suggestions list.', 'error');
        } else {
          alert('Please select a destination from the suggestions list.');
        }
        return;
      }

      if (!inIso || !outIso) {
        fp.open();
        return;
      }

      // If user changed destination, redirect to the main hotel search page
      if (currDest !== origDest) {
        const searchUrl = new URL(window.hotelPage.hotelsUrl, window.location.origin);
        searchUrl.searchParams.set('destination', destInput.value.trim());
        if (window.hdPickedDestSlug) searchUrl.searchParams.set('dest', window.hdPickedDestSlug);
        searchUrl.searchParams.set('check_in', inIso);
        searchUrl.searchParams.set('check_out', outIso);
        searchUrl.searchParams.set('adults', document.getElementById('hdModAdults').value);
        searchUrl.searchParams.set('children', document.getElementById('hdModChildren').value);
        searchUrl.searchParams.set('rooms', document.getElementById('hdModRooms').value);
        const ca = document.getElementById('hdModChildAges').value;
        if (ca) searchUrl.searchParams.set('child_ages', ca);
        searchUrl.searchParams.set('room_config', document.getElementById('hdModRoomConfig').value);
        searchUrl.searchParams.set('nationality', document.getElementById('hdModNationality').value);
        searchUrl.searchParams.set('residence', document.getElementById('hdModResidence').value);
        searchUrl.hash = 'htlResults'; // land on the hotel list, not the page top
        window.location.href = searchUrl.toString();
        return;
      }

      // If destination is the same, reload this hotel details page with new dates & guests
      const detailUrl = new URL(window.hotelPage.hotelUrl, window.location.origin);
      detailUrl.searchParams.set('check_in', inIso);
      detailUrl.searchParams.set('check_out', outIso);
      detailUrl.searchParams.set('adults', document.getElementById('hdModAdults').value);
      detailUrl.searchParams.set('children', document.getElementById('hdModChildren').value);
      detailUrl.searchParams.set('rooms', document.getElementById('hdModRooms').value);
      const childAgesVal = document.getElementById('hdModChildAges').value;
      if (childAgesVal) detailUrl.searchParams.set('child_ages', childAgesVal);
      detailUrl.searchParams.set('room_config', document.getElementById('hdModRoomConfig').value);
      detailUrl.searchParams.set('nationality', document.getElementById('hdModNationality').value);
      detailUrl.searchParams.set('residence', document.getElementById('hdModResidence').value);
      detailUrl.hash = window.hotelPage.roomsAnchor;

      window.location.href = detailUrl.toString();
    });
  })();
});
