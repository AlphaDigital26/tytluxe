// Moved from resources/views/pages/hotels.blade.php
(function () {

  /* ===== KEEP THE SCROLL POSITION ACROSS A FILTER / SORT RELOAD =====
     Filters and sorting reload the page; without this the guest lands back
     at the very top and has to find the list again. */
  const KEEP_SCROLL_KEY = 'htlKeepScroll';
  function rememberScroll() {
    try { sessionStorage.setItem(KEEP_SCROLL_KEY, JSON.stringify({ y: window.scrollY, path: location.pathname, at: Date.now() })); } catch (e) {}
  }
  (function restoreScroll() {
    let saved = null;
    try { saved = JSON.parse(sessionStorage.getItem(KEEP_SCROLL_KEY) || 'null'); sessionStorage.removeItem(KEEP_SCROLL_KEY); } catch (e) {}
    if (!saved || saved.path !== location.pathname || Date.now() - saved.at > 60000) return;
    if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
    const go = () => window.scrollTo(0, Math.min(saved.y, document.documentElement.scrollHeight - window.innerHeight));
    go();
    // Again once fonts and the first photos have settled the layout — unless
    // the guest has started scrolling themselves by then.
    let touched = false;
    ['wheel', 'touchstart', 'keydown'].forEach(ev => window.addEventListener(ev, () => { touched = true; }, { once: true, passive: true }));
    window.addEventListener('load', () => { if (!touched) go(); }, { once: true });
  })();

  /* ===== AFTER SEARCH, OR FROM A HOME PAGE COLLECTION (#htlResults): OPEN AT THE HOTEL LIST =====
     The browser jumps there at once; once photos and fonts have settled the
     layout, line it up again — unless the guest has scrolled by then, or came
     Back to this page (the browser puts them where they were). */
  (function landOnResults() {
    if (location.hash !== '#htlResults') return;
    const nav = performance.getEntriesByType ? performance.getEntriesByType('navigation')[0] : null;
    if (nav && nav.type === 'back_forward') return;
    const list = document.getElementById('htlResults');
    if (!list) return;
    let touched = false;
    ['wheel', 'touchstart', 'keydown'].forEach(ev => window.addEventListener(ev, () => { touched = true; }, { once: true, passive: true }));
    window.addEventListener('load', () => { if (!touched) list.scrollIntoView({ block: 'start' }); }, { once: true });
  })();

  /* ===== SEARCH BAR: ROOMS & GUESTS (multi-room blocks) ===== */
  const guestField = document.getElementById('htlGuestField');
  const guestPopover = document.getElementById('htlGuestPopover');
  const guestSummary = document.getElementById('htlGuestSummary');
  const roomBlocksEl = document.getElementById('htlRoomBlocks');
  const addRoomBtn = document.getElementById('htlAddRoomBtn');
  const applyBtn = document.getElementById('htlGuestApplyBtn');

  const initialRoomCount = parseInt(document.getElementById('htlRooms')?.value || '1', 10);
  const initialAdults = parseInt(document.getElementById('htlAdults')?.value || '2', 10);
  const initialChildren = parseInt(document.getElementById('htlChildren')?.value || '0', 10);
  const initialAgesPool = (document.getElementById('htlChildAges')?.value || '')
    .split(',').map(v => v.trim()).filter(v => v !== '').map(v => parseInt(v, 10));

  // Distribute the flat adults/children/rooms (and any server-provided ages,
  // e.g. from a prior search) across N room blocks for initial display.
  let rooms = [];
  // The guest's own per-room layout ("1-5.8|2") when there is one.
  const initialConfig = (document.getElementById('htlRoomConfig')?.value || '').trim();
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
      remA -= a; remC -= c;
    }
  }

  function ageOptions(selected) {
    let opts = '<option value="" disabled ' + (selected === null ? 'selected' : '') + '>Age</option>';
    for (let age = 0; age <= 17; age++) {
      opts += `<option value="${age}" ${selected === age ? 'selected' : ''}>${age} ${age === 1 ? 'yr' : 'yrs'}</option>`;
    }
    return opts;
  }

  function renderRoomBlocks() {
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
        renderRoomBlocks();
      });
    });
    roomBlocksEl.querySelectorAll('[data-remove]').forEach(btn => {
      btn.addEventListener('click', () => {
        rooms.splice(parseInt(btn.dataset.remove, 10), 1);
        renderRoomBlocks();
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
  renderRoomBlocks();

  if (addRoomBtn) {
    addRoomBtn.addEventListener('click', () => {
      if (rooms.length >= 9) return;
      rooms.push({ adults: 1, children: 0, childAges: [] });
      renderRoomBlocks();
    });
  }

  // Syncs the hidden form fields + summary text from current room state.
  // Only called on page load (to match server-rendered defaults) and when
  // Apply is clicked — never on individual stepper/room clicks, so nothing
  // is actually submitted/reflected in the summary until the user confirms.
  function syncGuestFields() {
    const totalAdults = rooms.reduce((s, r) => s + r.adults, 0);
    const totalChildren = rooms.reduce((s, r) => s + r.children, 0);
    const allAges = rooms.flatMap(r => r.childAges).filter(a => a !== null);
    document.getElementById('htlRooms').value = rooms.length;
    document.getElementById('htlAdults').value = totalAdults;
    document.getElementById('htlChildren').value = totalChildren;
    document.getElementById('htlChildAges').value = allAges.join(',');
    document.getElementById('htlRoomConfig').value = rooms.map(r => r.adults + (r.childAges.length ? '-' + r.childAges.join('.') : '')).join('|');
    let summary = rooms.length + (rooms.length === 1 ? ' Room, ' : ' Rooms, ') + totalAdults + (totalAdults === 1 ? ' Adult' : ' Adults');
    if (totalChildren > 0) summary += ', ' + totalChildren + (totalChildren === 1 ? ' Child' : ' Children');
    if (guestSummary) guestSummary.textContent = summary;
  }
  syncGuestFields();

  // Called only by the Apply button — this is where missing ages actually block.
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

      // Finishes a property selection made before dates/guests were picked
      // (see selectProperty()'s guided flow) — now that both are confirmed,
      // navigate to that hotel.
      if (window.htlPendingPropertyNav && window.htlNavigateToProperty) {
        const hotel = window.htlPendingPropertyNav;
        window.htlPendingPropertyNav = null;
        window.htlNavigateToProperty(hotel);
      }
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

  /* ===== CUSTOM DESTINATION DROPDOWN (destinations + live property search) ===== */
  (function () {
    const destField = document.getElementById('htlDestField');
    const destInput = document.getElementById('htlDestinationSearch');
    const destPopover = document.getElementById('htlDestPopover');
    const noResults = document.getElementById('htlDestNoResults');
    const destGroupLabel = document.getElementById('htlDestGroupLabel');
    const propGroupLabel = document.getElementById('htlDestPropGroupLabel');
    const propertyList = document.getElementById('htlDestPropertyList');
    if (!destField || !destInput || !destPopover) return;

    const destList = document.getElementById('htlDestList');
    const destSlugInput = document.getElementById('htlDestinationSlug');
    const recentLabel = document.getElementById('htlDestRecentLabel');
    const recentList = document.getElementById('htlDestRecentList');
    const searchMemory = window.HotelSearchMemory || null;
    // The popular few sent with the page, shown before anything is typed.
    const popularHtml = destList ? destList.innerHTML : '';

    // This page is the result of a real search: remember it on this device.
    if (searchMemory && window.hotelsPage.recentSearch) {
      searchMemory.saveRecent(window.hotelsPage.recentSearch, window.location.search);
    }
    let activeIdx = -1;
    let suggestFetchController = null;
    let suggestFetchTimer = null;
    let showingServerResults = false;

    // Like MakeMyTrip: typing alone should never be enough to search — the
    // guest must actually pick a destination (or property) from the list.
    // True only right after a real selection; any further typing re-arms
    // it so a stale pick can't silently ride along with edited text. A
    // value already in the box on page load (e.g. from a URL param) counts
    // as confirmed, so re-searching with the same destination still works.
    window.htlDestinationConfirmed = destInput.value.trim().length > 0;

    function destOptions() {
      return destList ? Array.from(destList.querySelectorAll('.htl-dest-option')) : [];
    }

    // Everything currently selectable via keyboard — destinations first,
    // then the hotels from the last search.
    function allVisibleOptions() {
      return [
        ...(recentList ? Array.from(recentList.querySelectorAll('.htl-dest-option')) : []),
        ...destOptions().filter(opt => opt.style.display !== 'none'),
        ...Array.from(propertyList.querySelectorAll('.htl-dest-option')),
      ];
    }

    function openDropdown() {
      destPopover.classList.add('open');
      destField.classList.add('open');
      filterOptions();
    }

    function closeDropdown() {
      destPopover.classList.remove('open');
      destField.classList.remove('open');
      activeIdx = -1;
      allVisibleOptions().forEach(opt => opt.classList.remove('highlighted'));
    }

    function setDestLabel(text, show) {
      if (!destGroupLabel) return;
      destGroupLabel.textContent = text;
      destGroupLabel.hidden = !show;
    }

    // Empty box: the popular destinations. One letter: those, filtered.
    // Two or more: every city and hotel searched on the server, best match
    // first (typing "Goa" puts Goa on top, its hotels below).
    function filterOptions() {
      const q = destInput.value.trim().toLowerCase();
      activeIdx = -1;
      renderRecent(q === '');
      if (q.length >= 2) {
        fetchSuggestions(q);
        return;
      }
      clearTimeout(suggestFetchTimer);
      if (suggestFetchController) suggestFetchController.abort();
      if (showingServerResults && destList) {
        destList.innerHTML = popularHtml;
        showingServerResults = false;
      }
      let matchCount = 0;
      destOptions().forEach(opt => {
        const val = (opt.dataset.search || opt.dataset.value || '').toLowerCase();
        const show = !q || val.includes(q);
        opt.style.display = show ? 'flex' : 'none';
        if (show) matchCount++; else opt.classList.remove('highlighted');
      });
      setDestLabel(destGroupLabel ? destGroupLabel.dataset.popular || 'Popular destinations' : '', matchCount > 0);
      propertyList.innerHTML = '';
      propGroupLabel.hidden = true;
      updateNoResults();
    }

    // The guest's last searches on this device, only while the box is empty.
    function renderRecent(show) {
      if (!recentList) return;
      const entries = show && searchMemory ? searchMemory.recent() : [];
      recentList.innerHTML = '';
      if (recentLabel) recentLabel.hidden = entries.length === 0;
      entries.forEach((entry, i) => {
        const row = document.createElement('div');
        row.className = 'htl-dest-option htl-dest-option-recent';
        row.style.display = 'flex';
        row.dataset.recent = String(i);
        row.dataset.value = entry.label;
        row.innerHTML = CLOCK_ICON
          + '<span class="htl-dest-option-property-text"><span>' + escapeHtml(entry.label) + '</span></span>';
        row.addEventListener('click', (e) => {
          e.stopPropagation();
          openRecent(entry);
        });
        recentList.appendChild(row);
      });
    }

    // Only fills the place in, the same as picking it from the list; the
    // dates and guests in the bar stay as they are.
    function openRecent(entry) {
      if (entry.kind !== 'hotel') {
        selectOption(entry.label, entry.slug);
        return;
      }
      destInput.value = entry.label;
      if (destSlugInput) destSlugInput.value = '';
      window.htlDestinationConfirmed = true;
      closeDropdown();
      // Search then goes to this hotel (see the form's submit handler).
      window.htlPendingPropertyNav = { title: entry.label, slug: entry.slug };
      const checkInIso = document.getElementById('htlCheckInIso');
      if (checkInIso && !checkInIso.value && window.hotelSearchFp) window.hotelSearchFp.open();
    }

    function updateNoResults() {
      const destVisible = destOptions().some(opt => opt.style.display !== 'none');
      const propVisible = propertyList.children.length > 0;
      const recentVisible = !!(recentList && recentList.children.length);
      if (noResults) noResults.style.display = (!destVisible && !propVisible && !recentVisible) ? 'block' : 'none';
    }

    const PIN_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>';
    const CLOCK_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>';
    const HOTEL_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 21h18M5 21V7l7-4 7 4v14M9 9h1m4 0h1m-6 4h1m4 0h1m-6 4h1m4 0h1"/></svg>';

    function renderDestinationResults(destinations) {
      if (!destList) return;
      destList.innerHTML = '';
      showingServerResults = true;
      destinations.forEach(d => {
        const row = document.createElement('div');
        row.className = 'htl-dest-option';
        row.style.display = 'flex';
        row.dataset.value = d.name;
        row.dataset.slug = d.slug;
        row.innerHTML = window.HotelSearchMemory
          ? window.HotelSearchMemory.destinationHtml(d, escapeHtml)
          : PIN_ICON
            + '<span class="htl-dest-option-property-text"><span>' + escapeHtml(d.name) + '</span>'
            + (d.subtitle ? '<span class="htl-dest-option-city">' + escapeHtml(d.subtitle) + '</span>' : '')
            + '</span>';
        destList.appendChild(row);
      });
      setDestLabel(destGroupLabel ? destGroupLabel.dataset.matches || 'Destinations' : '', destinations.length > 0);
    }

    function renderPropertyResults(hotels) {
      propertyList.innerHTML = '';
      if (!hotels.length) {
        propGroupLabel.hidden = true;
        updateNoResults();
        return;
      }
      propGroupLabel.hidden = false;
      hotels.forEach(hotel => {
        const row = document.createElement('div');
        row.className = 'htl-dest-option htl-dest-option-property';
        row.dataset.value = hotel.title;
        row.dataset.url = hotel.url;
        row.dataset.slug = hotel.slug;
        row.innerHTML = window.HotelSearchMemory
          ? window.HotelSearchMemory.hotelHtml(hotel, escapeHtml)
          : HOTEL_ICON
            + '<span class="htl-dest-option-property-text"><span>' + escapeHtml(hotel.title) + '</span>'
            + (hotel.city ? '<span class="htl-dest-option-city">' + escapeHtml(hotel.city) + '</span>' : '')
            + '</span>';
        row.addEventListener('click', (e) => {
          e.stopPropagation();
          selectProperty(hotel);
        });
        propertyList.appendChild(row);
      });
      updateNoResults();
    }

    function escapeHtml(str) {
      const div = document.createElement('div');
      div.textContent = str;
      return div.innerHTML;
    }

    function fetchSuggestions(q) {
      clearTimeout(suggestFetchTimer);
      // Asked lately in this tab: show the same answer at once.
      const remembered = searchMemory ? searchMemory.cached(q) : null;
      if (remembered) {
        if (suggestFetchController) suggestFetchController.abort();
        renderDestinationResults(remembered.destinations || []);
        renderPropertyResults(remembered.hotels || []);
        return;
      }
      // Straight away, show that a search is on instead of leaving the
      // Popular list (Dubai…) up, which looked like the place wasn't found.
      if (destList) {
        destList.innerHTML = '<div class="htl-dest-searching" role="status" style="padding:12px 16px;font-size:14px;opacity:.7">Searching…</div>';
        showingServerResults = true;
      }
      setDestLabel('', false);
      propertyList.innerHTML = '';
      propGroupLabel.hidden = true;
      if (noResults) noResults.style.display = 'none';
      suggestFetchTimer = setTimeout(() => {
        if (suggestFetchController) suggestFetchController.abort();
        suggestFetchController = new AbortController();
        const request = searchMemory
          ? searchMemory.suggestions(window.hotelsPage.suggestionsUrl, q, suggestFetchController.signal)
          : fetch(window.hotelsPage.suggestionsUrl + '?q=' + encodeURIComponent(q), { signal: suggestFetchController.signal })
            .then(res => res.ok ? res.json() : { destinations: [], hotels: [] });
        request
          .then(data => {
            renderDestinationResults(data.destinations || []);
            renderPropertyResults(data.hotels || []);
          })
          .catch(err => {
            if (err.name === 'AbortError') return;
            renderDestinationResults([]);
            renderPropertyResults([]);
          });
      }, 150);
    }

    function selectOption(val, slug) {
      destInput.value = val;
      if (destSlugInput) destSlugInput.value = slug || '';
      window.htlDestinationConfirmed = true;
      closeDropdown();
      // Picking a plain destination supersedes any earlier property pick —
      // don't let a stale pending property selection hijack this search.
      window.htlPendingPropertyNav = null;
      // Guided flow: if check-in date is not chosen, open datepicker
      const checkInIso = document.getElementById('htlCheckInIso');
      if (checkInIso && !checkInIso.value && window.hotelSearchFp) {
        window.hotelSearchFp.open();
      }
    }

    // Selecting a specific property skips the destination-filtered listing
    // entirely and takes the guest straight to that hotel, carrying over
    // whatever dates/guests they've already picked in this same search bar.
    function navigateToProperty(hotel) {
      // Lands on the listing page filtered to just this one property (a
      // real, clickable search result) rather than jumping straight to its
      // detail page — the guest should still choose to open it.
      const params = new URLSearchParams();
      params.set('hotel', hotel.slug);
      const checkIn = document.getElementById('htlCheckInIso');
      const checkOut = document.getElementById('htlCheckOutIso');
      const adults = document.getElementById('htlAdults');
      const children = document.getElementById('htlChildren');
      const rooms = document.getElementById('htlRooms');
      const childAges = document.getElementById('htlChildAges');
      if (checkIn && checkIn.value) params.set('check_in', checkIn.value);
      if (checkOut && checkOut.value) params.set('check_out', checkOut.value);
      if (adults && adults.value) params.set('adults', adults.value);
      if (children && children.value) params.set('children', children.value);
      if (rooms && rooms.value) params.set('rooms', rooms.value);
      if (childAges && childAges.value) params.set('child_ages', childAges.value);
      const roomConfig = document.getElementById('htlRoomConfig');
      if (roomConfig && roomConfig.value) params.set('room_config', roomConfig.value);
      const nationality = document.getElementById('htlNationalityInput');
      if (nationality && nationality.value) params.set('nationality', nationality.value);
      const residence = document.getElementById('htlResidenceInput');
      if (residence && residence.value) params.set('residence', residence.value);
      window.location.href = window.hotelsPage.hotelsUrl + '?' + params.toString() + '#htlResults';
    }
    // Shared with the guest-picker's Apply handler further down the page
    // (a separate closure), which finishes the navigation once dates AND
    // guests are both confirmed — see the guided flow below.
    window.htlNavigateToProperty = navigateToProperty;

    function selectProperty(hotel) {
      const checkIn = document.getElementById('htlCheckInIso');
      const checkOut = document.getElementById('htlCheckOutIso');

      window.htlDestinationConfirmed = true;

      // Dates already chosen — nothing left to collect, go straight there.
      if (checkIn && checkIn.value && checkOut && checkOut.value) {
        closeDropdown();
        navigateToProperty(hotel);
        return;
      }

      // No dates yet: don't jump to the hotel with a blank search context
      // (that's the bug this guards against). Show the property as picked,
      // then reuse the same check-in -> guests guided flow the destination
      // dropdown already uses, and finish navigating once the guest picker
      // is confirmed (see the Apply button handler).
      destInput.value = hotel.title;
      if (destSlugInput) destSlugInput.value = '';
      closeDropdown();
      window.htlPendingPropertyNav = hotel;
      if (window.hotelSearchFp) window.hotelSearchFp.open();
    }

    destInput.addEventListener('focus', openDropdown);
    destField.addEventListener('click', (e) => {
      if (e.target.closest('#htlDestPopover')) return;
      if (destPopover.classList.contains('open') && e.target !== destInput) {
        closeDropdown();
      } else {
        openDropdown();
        destInput.focus();
      }
    });

    destInput.addEventListener('input', () => {
      // Any manual edit invalidates a prior selection — including editing
      // text that still happens to spell a valid destination, since that's
      // no longer the option the guest actually clicked.
      window.htlDestinationConfirmed = false;
      if (destSlugInput) destSlugInput.value = '';
      if (!destPopover.classList.contains('open')) {
        openDropdown();
      } else {
        filterOptions();
      }
    });

    destInput.addEventListener('keydown', (e) => {
      const visibleOpts = allVisibleOptions();
      if (!destPopover.classList.contains('open')) {
        if (e.key === 'ArrowDown' || e.key === 'Enter') {
          openDropdown();
          e.preventDefault();
        }
        return;
      }

      if (e.key === 'ArrowDown') {
        e.preventDefault();
        activeIdx = (activeIdx + 1) % visibleOpts.length;
        visibleOpts.forEach((opt, idx) => opt.classList.toggle('highlighted', idx === activeIdx));
        if (visibleOpts[activeIdx]) visibleOpts[activeIdx].scrollIntoView({ block: 'nearest' });
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        activeIdx = (activeIdx - 1 + visibleOpts.length) % visibleOpts.length;
        visibleOpts.forEach((opt, idx) => opt.classList.toggle('highlighted', idx === activeIdx));
        if (visibleOpts[activeIdx]) visibleOpts[activeIdx].scrollIntoView({ block: 'nearest' });
      } else if (e.key === 'Enter') {
        e.preventDefault();
        const active = activeIdx >= 0 ? visibleOpts[activeIdx] : visibleOpts[0];
        if (active && active.dataset.recent !== undefined) {
          const entry = searchMemory.recent()[parseInt(active.dataset.recent, 10)];
          if (entry) openRecent(entry); else closeDropdown();
        } else if (active && active.dataset.url) {
          selectProperty({ title: active.dataset.value, url: active.dataset.url, slug: active.dataset.slug });
        } else if (active) {
          selectOption(active.dataset.value, active.dataset.slug);
        } else {
          closeDropdown();
        }
      } else if (e.key === 'Escape') {
        closeDropdown();
      }
    });

    // Destinations are redrawn as the guest types, so one listener on the list.
    if (destList) {
      destList.addEventListener('click', (e) => {
        const opt = e.target.closest('.htl-dest-option');
        if (!opt) return;
        e.stopPropagation();
        selectOption(opt.dataset.value, opt.dataset.slug);
      });
    }

    document.addEventListener('click', (e) => {
      if (!destField.contains(e.target)) {
        closeDropdown();
      }
    });
  })();

  /* ===== SEARCH BAR: DATE RANGE CALENDAR (flatpickr) ===== */
  function initHotelSearchDatePicker() {
    const rangeInput = document.getElementById('htlDateRangePicker');
    const checkInDisplay = document.getElementById('htlCheckIn');
    const checkOutDisplay = document.getElementById('htlCheckOut');
    const checkInIso = document.getElementById('htlCheckInIso');
    const checkOutIso = document.getElementById('htlCheckOutIso');
    const nightsBadge = document.getElementById('htlNightsBadge');
    if (!rangeInput || typeof flatpickr === 'undefined') return;

    const initialCheckIn = checkInIso.value || null;
    const initialCheckOut = checkOutIso.value || null;

    let editingField = null, rangeBeforeEdit = [], keepGuestsClosed = false, halfCheckIn = null;
    const fp = flatpickr(rangeInput, {
      mode: 'range',
      minDate: 'today',
      dateFormat: 'Y-m-d',
      showMonths: window.innerWidth > 768 ? 2 : 1,
      positionElement: document.getElementById('htlCheckInField'),
      // Clicking the Check-in / Check-out boxes isn't "clicking away":
      // otherwise flatpickr drops a check-in that has no check-out yet.
      ignoredFocusElements: [document.getElementById('htlCheckInField'), document.getElementById('htlCheckOutField')].filter(Boolean),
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
        // A hotel stay needs at least 1 night — clicking the same day twice
        // (a same-day "range") would otherwise submit check-in === check-out.
        // Nudge check-out to the next day instead of leaving a 0-night range.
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
          checkInDisplay.value = ''; checkInIso.value = '';
        }
        if (selectedDates.length === 2) {
          checkOutDisplay.value = instance.formatDate(selectedDates[1], 'D, j M Y');
          checkOutIso.value = instance.formatDate(selectedDates[1], 'Y-m-d');
          const nights = Math.round((selectedDates[1] - selectedDates[0]) / 86400000);
          nightsBadge.textContent = nights + 'N';
          nightsBadge.hidden = false;
        } else {
          checkOutDisplay.value = ''; checkOutIso.value = '';
          nightsBadge.hidden = true;
        }
      },
      onClose: function (selectedDates) {
        if (keepGuestsClosed) { keepGuestsClosed = false; return; }
        // Guided flow: once both check-in and check-out are picked (range
        // complete, calendar auto-closes), open Rooms & Guests next.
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

    // Guided flow: once a destination is entered/selected, open the date
    // picker automatically instead of making the user click it themselves.
    const destInput = document.getElementById('htlDestinationSearch');
    if (destInput) {
      destInput.addEventListener('change', () => {
        if (destInput.value.trim() && !checkInIso.value) fp.open();
      });
    }

    if (initialCheckIn && initialCheckOut) {
      const d1 = new Date(initialCheckIn);
      const d2 = new Date(initialCheckOut);
      checkInDisplay.value = fp.formatDate(d1, 'D, j M Y');
      checkOutDisplay.value = fp.formatDate(d2, 'D, j M Y');
      const nights = Math.round((d2 - d1) / 86400000);
      if (nights > 0) { nightsBadge.textContent = nights + 'N'; nightsBadge.hidden = false; }
    }
    window.hotelSearchFp = fp;
  }
  initHotelSearchDatePicker();

  /* ===== REQUIRE DESTINATION + DATES BEFORE SEARCH ===== */
  (function () {
    const form = document.getElementById('htlSearchForm');
    if (!form) return;

    function flagError(fieldEl) {
      if (!fieldEl) return;
      fieldEl.classList.add('htl-sb-error');
      fieldEl.addEventListener('animationend', () => fieldEl.classList.remove('htl-sb-error'), { once: true });
    }

    form.addEventListener('submit', function (e) {
      // A property was picked from the search dropdown before dates/guests
      // were chosen (see selectProperty()'s guided flow) — whichever way the
      // guest is finishing (Apply, then Search; or straight to Search), send
      // them to that property instead of running a plain text search for its
      // name as if it were a destination (which always finds nothing).
      if (window.htlPendingPropertyNav && window.htlNavigateToProperty) {
        e.preventDefault();
        const hotel = window.htlPendingPropertyNav;
        window.htlPendingPropertyNav = null;
        window.htlNavigateToProperty(hotel);
        return;
      }

      const destInput = document.getElementById('htlDestinationSearch');
      const checkInIso = document.getElementById('htlCheckInIso');
      const checkOutIso = document.getElementById('htlCheckOutIso');

      let firstInvalid = null;
      const missing = [];

      if (!destInput || !destInput.value.trim()) {
        flagError(destInput ? destInput.closest('.htl-sb-field') : null);
        firstInvalid = firstInvalid || destInput;
        missing.push('where you\'d like to go');
      } else if (!window.htlDestinationConfirmed) {
        // Text is present but was never actually picked from the dropdown
        // (typed freely, or edited after a pick) — same as MakeMyTrip,
        // require a real selection rather than searching raw typed text.
        flagError(destInput.closest('.htl-sb-field'));
        firstInvalid = firstInvalid || destInput;
        missing.push('a destination from the suggestions list');
      }
      if (!checkInIso || !checkInIso.value) {
        flagError(document.getElementById('htlCheckInField'));
        firstInvalid = firstInvalid || document.getElementById('htlCheckIn');
        missing.push('a check-in date');
      }
      if (!checkOutIso || !checkOutIso.value) {
        flagError(document.getElementById('htlCheckOutField'));
        firstInvalid = firstInvalid || document.getElementById('htlCheckOut');
        missing.push('a check-out date');
      }

      if (firstInvalid) {
        e.preventDefault();
        firstInvalid.focus();
        if (typeof showToast === 'function') {
          const list = missing.length > 1
            ? missing.slice(0, -1).join(', ') + ' and ' + missing[missing.length - 1]
            : missing[0];
          showToast('Almost there', `Let us know ${list} so we can find the best stays for you.`, 'error');
        }
        return;
      }

      // Live prices take a few seconds: show it straight away, so the page
      // never looks stuck (and nobody clicks Search again).
      showSearchingOverlay(destInput.value.trim());
    });

    function showSearchingOverlay(place) {
      if (document.getElementById('htlSearching')) return;
      // The skeleton-with-card screen (partials/hotel-search-skeleton), the
      // same one the server shows next, so the guest sees one screen from
      // click to results.
      const tpl = document.getElementById('htlSearchingTpl');
      if (!tpl) return;
      const frag = tpl.content.cloneNode(true);
      const root = frag.querySelector('.hsk');
      root.id = 'htlSearching';
      const name = place || 'your destination';
      frag.querySelectorAll('[data-hs="place"]').forEach(el => { el.textContent = name; });
      frag.querySelectorAll('[data-hs="summary"]').forEach(el => { el.textContent = searchSummary(); });
      frag.querySelectorAll('[data-hs="title"]').forEach(el => { el.textContent = 'Finding the best hotels in ' + name; });
      // The <style> travels with it; keep both so removing the overlay tidies up.
      const wrap = document.createElement('div');
      wrap.id = 'htlSearchingWrap';
      wrap.appendChild(frag);
      document.body.appendChild(wrap);
    }

    // "23 Jan – 24 Jan 2027 · 1 room, 2 adults", as on the server's screen.
    function searchSummary() {
      const val = id => (document.getElementById(id) || {}).value || '';
      const fmt = (iso, withYear) => {
        const p = iso.split('-');
        if (p.length !== 3) return '';
        const d = new Date(+p[0], +p[1] - 1, +p[2]);
        return d.toLocaleDateString('en-GB', withYear ? { day: '2-digit', month: 'short', year: 'numeric' } : { day: '2-digit', month: 'short' });
      };
      const plural = (n, w) => n + ' ' + w + (n === 1 ? '' : (w === 'child' ? 'ren' : 's'));
      const rooms = parseInt(val('htlRooms'), 10) || 1;
      const adults = parseInt(val('htlAdults'), 10) || 2;
      const children = parseInt(val('htlChildren'), 10) || 0;
      const dates = val('htlCheckInIso') && val('htlCheckOutIso') ? fmt(val('htlCheckInIso'), false) + ' – ' + fmt(val('htlCheckOutIso'), true) + ' · ' : '';
      return dates + plural(rooms, 'room') + ', ' + plural(adults, 'adult') + (children > 0 ? ', ' + plural(children, 'child') : '');
    }
    // Back button from the results: don't leave the overlay up.
    window.addEventListener('pageshow', () => { const o = document.getElementById('htlSearchingWrap'); if (o) o.remove(); });
  })();

  /* ===== FILTERS (server-side across the whole search result, TripJack-style) ===== */
  // Every filter reloads the results from the server, so it applies to all
  // matching hotels in the city rather than just the cards already loaded.
  const cards = document.querySelectorAll('.htl-card');
  const destinationSearch = document.getElementById('htlSidebarNameSearch');
  const ratingSelect = document.querySelector('select[name="min_rating"]');
  const ratingRadios = document.querySelectorAll('input[name="sidebar_rating"]');
  const anyRatingCheckbox = document.getElementById('sidebarRatingAny');
  const hiddenMinRating = document.getElementById('hiddenMinRating');
  const freeCancelCheckbox = document.getElementById('sidebar_free_cancellation');
  const tytSelectCheckbox = document.getElementById('sidebar_tyt_select');
  const priceSlider = document.getElementById('filterPriceSlider');
  const priceRadios = document.querySelectorAll('input[name="sidebar_price"]');
  const priceLabel = document.getElementById('filterPriceLabel');
  const mealCheckboxes = document.querySelectorAll('input[name="sidebar_meal"]');

  function formatPriceLabel(value) {
    return value == 250000 ? '₹250,000+' : 'Up to ₹' + parseInt(value, 10).toLocaleString();
  }

  // Multi-select: any number of star ratings can be checked at once. Only
  // the pre-search "More Options" pill (htlMinRatingInput/ratingSelect) is
  // still single-value — the post-search sidebar checkboxes support
  // multiple, so this always returns an array.
  function getSelectedRatings() {
    const minRatingInput = document.getElementById('htlMinRatingInput');
    if (minRatingInput) {
      const v = parseInt(minRatingInput.value, 10) || 0;
      return v > 0 ? [v] : [];
    }
    if (ratingSelect) {
      const v = parseInt(ratingSelect.value, 10) || 0;
      return v > 0 ? [v] : [];
    }
    return Array.from(ratingRadios)
      .filter(cb => cb.checked)
      .map(cb => parseInt(cb.value, 10))
      .filter(v => v > 0);
  }

  function applyFilters() {
    const url = new URL(window.location.href);
    const setOrDelete = (key, value) => {
      if (value) url.searchParams.set(key, value);
      else url.searchParams.delete(key);
    };
    const maxPrice = priceSlider ? parseInt(priceSlider.value, 10) : 250000;

    setOrDelete('min_rating', getSelectedRatings().join(','));
    setOrDelete('name', destinationSearch ? destinationSearch.value.trim() : '');
    setOrDelete('free_cancel', freeCancelCheckbox && freeCancelCheckbox.checked ? '1' : '');
    setOrDelete('tyt_select', tytSelectCheckbox && tytSelectCheckbox.checked ? '1' : '');
    setOrDelete('max_price', maxPrice < 250000 ? String(maxPrice) : '');
    setOrDelete('meal', Array.from(mealCheckboxes).filter(cb => cb.checked).map(cb => cb.value).join(','));
    url.searchParams.delete('page');
    url.hash = ''; // keep the guest's own scroll position, not a jump to the list top

    const grid = document.getElementById('htlGrid');
    if (grid) grid.classList.add('htl-grid-loading');
    rememberScroll();
    window.location.assign(url.toString());
  }

  // Lets a mobile guest see at a glance which filter categories are active
  // without opening each pill — badge on "More Filters" (Search +
  // Cancellation, which don't get their own pill), gold outline on the
  // Star Rating / Price / Meal pills that have a non-default selection.
  (function markActiveFilterPills() {
    const search = destinationSearch ? destinationSearch.value.trim() : '';
    const requireFreeCancel = freeCancelCheckbox ? freeCancelCheckbox.checked : false;
    const filterCountBadge = document.getElementById('htlFilterCountBadge');
    if (filterCountBadge) {
      const moreCount = (search ? 1 : 0) + (requireFreeCancel ? 1 : 0) + (tytSelectCheckbox && tytSelectCheckbox.checked ? 1 : 0);
      filterCountBadge.textContent = moreCount;
      filterCountBadge.hidden = moreCount === 0;
    }
    const pillSelection = {
      htlFilterGroupStars: getSelectedRatings().length > 0,
      htlFilterGroupPrice: priceSlider ? parseInt(priceSlider.value, 10) < 250000 : false,
      htlFilterGroupMeal: Array.from(mealCheckboxes).some(cb => cb.checked),
    };
    Object.entries(pillSelection).forEach(([target, hasSelection]) => {
      const pill = document.querySelector('.htl-filter-pill[data-target="' + target + '"]');
      if (pill) pill.classList.toggle('has-selection', hasSelection);
    });
    // Carry the star selection into a fresh search from the top search bar.
    if (hiddenMinRating) hiddenMinRating.value = getSelectedRatings().join(',');
  })();

  // Name search: apply on Enter, or once the guest pauses typing.
  if (destinationSearch) {
    let nameTimer = null;
    const initialName = destinationSearch.value.trim();
    destinationSearch.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') {
        e.preventDefault();
        clearTimeout(nameTimer);
        applyFilters();
      }
    });
    destinationSearch.addEventListener('input', () => {
      clearTimeout(nameTimer);
      nameTimer = setTimeout(() => {
        const value = destinationSearch.value.trim();
        if (value !== initialName && (value.length === 0 || value.length >= 3)) applyFilters();
      }, 900);
    });
  }

  if (ratingSelect) ratingSelect.addEventListener('change', applyFilters);

  ratingRadios.forEach(cb => {
    cb.addEventListener('change', () => {
      // Any specific star selected turns off "Any Rating"; clearing every
      // specific star falls back to "Any Rating" so the list isn't left
      // showing nothing selected at all.
      if (cb.checked && anyRatingCheckbox) {
        anyRatingCheckbox.checked = false;
      } else if (anyRatingCheckbox && ! Array.from(ratingRadios).some(r => r.checked)) {
        anyRatingCheckbox.checked = true;
      }
      applyFilters();
    });
  });
  if (anyRatingCheckbox) {
    anyRatingCheckbox.addEventListener('change', () => {
      if (anyRatingCheckbox.checked) {
        ratingRadios.forEach(cb => { cb.checked = false; });
      } else if (! Array.from(ratingRadios).some(r => r.checked)) {
        // Can't leave nothing checked — re-check "Any Rating".
        anyRatingCheckbox.checked = true;
      }
      applyFilters();
    });
  }

  priceRadios.forEach(radio => {
    radio.addEventListener('change', (e) => {
      if (priceSlider) priceSlider.value = e.target.value;
      if (priceLabel) priceLabel.textContent = formatPriceLabel(e.target.value);
      applyFilters();
    });
  });
  if (priceSlider) {
    // Label follows the slider live; the search only reloads once it's released.
    priceSlider.addEventListener('input', (e) => {
      if (priceLabel) priceLabel.textContent = formatPriceLabel(e.target.value);
      const matchingRadio = document.querySelector(`input[name="sidebar_price"][value="${e.target.value}"]`);
      if (matchingRadio) matchingRadio.checked = true;
      else {
        const anyChecked = document.querySelector('input[name="sidebar_price"]:checked');
        if (anyChecked) anyChecked.checked = false;
      }
    });
    priceSlider.addEventListener('change', applyFilters);
  }

  if (freeCancelCheckbox) freeCancelCheckbox.addEventListener('change', applyFilters);
  if (tytSelectCheckbox) tytSelectCheckbox.addEventListener('change', applyFilters);
  mealCheckboxes.forEach(cb => cb.addEventListener('change', applyFilters));

  const sortWrap = document.getElementById('htlSortWrap');
  const sortTrigger = document.getElementById('htlSortTrigger');
  const sortMenu = document.getElementById('htlSortMenu');
  if (sortWrap && sortTrigger && sortMenu) {
    const setSortOpen = (open) => {
      sortMenu.hidden = !open;
      sortTrigger.setAttribute('aria-expanded', open ? 'true' : 'false');
    };

    sortTrigger.addEventListener('click', (e) => {
      e.stopPropagation();
      const opening = sortMenu.hidden;
      setSortOpen(opening);
      if (opening) sortMenu.querySelector('.htl-sort-option.is-active, .htl-sort-option')?.focus();
    });

    sortMenu.querySelectorAll('.htl-sort-option').forEach(opt => {
      opt.addEventListener('click', () => {
        setSortOpen(false);
        if (opt.classList.contains('is-active')) return;
        const url = new URL(window.location.href);
        if (opt.dataset.sort === 'popular') url.searchParams.delete('sort');
        else url.searchParams.set('sort', opt.dataset.sort);
        url.searchParams.delete('page');
        url.hash = ''; // keep the guest's own scroll position, not a jump to the list top
        sortTrigger.querySelector('.htl-sort-current').textContent = opt.textContent;
        const grid = document.getElementById('htlGrid');
        if (grid) grid.classList.add('htl-grid-loading');
        rememberScroll();
        window.location.assign(url.toString());
      });
    });

    document.addEventListener('click', (e) => {
      if (!sortWrap.contains(e.target)) setSortOpen(false);
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && !sortMenu.hidden) {
        setSortOpen(false);
        sortTrigger.focus();
      }
    });
  }

  /* ===== MOBILE FILTER PILLS (MakeMyTrip pattern) ===== */
  // Tapping a pill shows just its filter group(s) inline below the pill
  // row; tapping the same pill again (or another one) hides it. Reuses the
  // exact same inputs desktop renders — no duplicated filter state.
  (function () {
    const pillRow = document.getElementById('htlFilterPillRow');
    if (!pillRow) return;

    const groupMap = {
      htlFilterGroupStars: ['htlFilterGroupStars'],
      htlFilterGroupPrice: ['htlFilterGroupPrice'],
      htlFilterGroupMeal: ['htlFilterGroupMeal'],
      htlFilterGroupMore: ['htlFilterGroupSelect', 'htlFilterGroupSearch', 'htlFilterGroupCancel'],
    };
    const pills = Array.from(pillRow.querySelectorAll('.htl-filter-pill'));

    pills.forEach(pill => {
      pill.addEventListener('click', () => {
        const wasActive = pill.classList.contains('active');

        pills.forEach(p => p.classList.remove('active'));
        document.querySelectorAll('.htl-sidebar .htl-filter-group').forEach(g => g.classList.remove('htl-filter-group-active'));

        if (!wasActive) {
          pill.classList.add('active');
          (groupMap[pill.dataset.target] || []).forEach(id => {
            const el = document.getElementById(id);
            if (el) el.classList.add('htl-filter-group-active');
          });
        }
      });
    });
  })();

  /* ===== FILTER ACCORDION SECTIONS (MakeMyTrip-style) ===== */
  // Each filter category expands/collapses independently, rather than the
  // whole panel being one long always-open list.
  document.querySelectorAll('.htl-accordion-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      const isOpen = btn.getAttribute('aria-expanded') === 'true';
      btn.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
    });
  });

  /* ===== CUSTOM RATING DROPDOWN ===== */
  const ratingWrap = document.getElementById('htlRatingDropdownWrap');
  const ratingTrigger = document.getElementById('htlRatingTrigger');
  const ratingVal = document.getElementById('htlRatingCurrentVal');
  const ratingInput = document.getElementById('htlMinRatingInput');
  const ratingOpts = document.querySelectorAll('.htl-mo-opt');

  if (ratingTrigger && ratingWrap) {
    ratingTrigger.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      const isOpen = ratingWrap.classList.toggle('open');
      ratingTrigger.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    });

    ratingOpts.forEach(opt => {
      opt.addEventListener('click', (e) => {
        e.stopPropagation();
        const val = opt.dataset.value;
        ratingOpts.forEach(o => o.classList.remove('selected'));
        opt.classList.add('selected');
        if (ratingVal) ratingVal.textContent = val === '0' ? 'Any' : val + ' Stars';
        if (ratingInput) ratingInput.value = val;
        ratingWrap.classList.remove('open');
        ratingTrigger.setAttribute('aria-expanded', 'false');
      });
    });

    document.addEventListener('click', (e) => {
      if (!ratingWrap.contains(e.target)) {
        ratingWrap.classList.remove('open');
        ratingTrigger.setAttribute('aria-expanded', 'false');
      }
    });
  }

  /* ===== SCROLL REVEAL ===== */
  const revealObs = new IntersectionObserver((entries) => {
    entries.forEach((e, i) => {
      if (e.isIntersecting) {
        e.target.style.animation = `htlCardIn 0.55s ease ${i * 70}ms both`;
        revealObs.unobserve(e.target);
      }
    });
  }, { threshold: 0.08 });
  cards.forEach(c => revealObs.observe(c));

  /* ===== ENQUIRY FORM ===== */
  const form    = document.getElementById('htlEnquiryForm');
  const success = document.getElementById('htlFormSuccess');

  if (form) {
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const submitBtn = form.querySelector('button[type="submit"]');
      const originalHtml = submitBtn.innerHTML;
      const name  = document.getElementById('htlName').value.trim();
      const phone = document.getElementById('htlPhone').value.trim();

      if (!name || !phone) {
        showToast('Validation Error', 'Please enter your name and phone number.', 'error');
        return;
      }

      submitBtn.innerHTML = 'Sending...';
      submitBtn.disabled = true;

      const dest    = document.getElementById('htlDestination').value || 'Not specified';
      const checkin = document.getElementById('htlCheckin').value || '';
      const guests  = document.getElementById('htlGuests').value || 'Not specified';
      const email   = document.getElementById('htlEmail').value.trim();
      const message = document.getElementById('htlMessage').value.trim();

      const wa = `Hi TYT Luxe! I'd like to enquire about a hotel stay.\n\nName: ${name}\nPhone: ${phone}${email ? '\nEmail: ' + email : ''}\nDestination: ${dest}\nCheck-in: ${checkin}\nGuests: ${guests}${message ? '\nRequirements: ' + message : ''}`;

      try {
          await postEnquiry(window.hotelsPage.enquiryUrl, {
              method: 'POST',
              headers: {
                  'Content-Type': 'application/json',
                  'X-CSRF-TOKEN': window.hotelsPage.csrfToken
              },
              body: JSON.stringify({
                  vertical: 'hotel',
                  reference_id: 0,
                  name: name,
                  phone: phone,
                  email: email,
                  checkin: checkin,
                  message: `Destination: ${dest}\nGuests: ${guests}\nRequirements: ${message}`
              })
          });

          window.open(window.hotelsPage.whatsappUrl + '?text=' + encodeURIComponent(wa), '_blank');

          form.reset();
          submitBtn.innerHTML = originalHtml;
          submitBtn.disabled = false;
          showToast('Enquiry Sent', 'Thank you! Our travel expert will contact you within 2 hours with personalised hotel recommendations.');
      } catch (error) {
          console.error(error);
          submitBtn.innerHTML = originalHtml;
          submitBtn.disabled = false;
          showToast('Error', error.message, 'error');
      }
    });
  }

function truncateAmenityChips() {
    document.querySelectorAll('.htl-list-amenities').forEach(function (container) {
      var chips = Array.prototype.slice.call(container.querySelectorAll('.htl-amenity-chip'));
      var moreBadge = container.querySelector('.htl-amenity-more');
      if (!chips.length) return;

      chips.forEach(function (chip) { chip.style.display = ''; });
      if (moreBadge) moreBadge.style.display = 'none';

      var containerWidth = container.clientWidth;
      var reserved = 80; // space kept for the "+N more" badge
      var gap = 6;
      var used = 0;
      var hiddenCount = parseInt(container.getAttribute('data-extra-count'), 10) || 0;

      chips.forEach(function (chip, index) {
        var chipWidth = chip.offsetWidth + (index > 0 ? gap : 0);
        var budget = containerWidth - reserved;
        if (index > 0 && used + chipWidth > budget) {
          chip.style.display = 'none';
          hiddenCount++;
        } else {
          used += chipWidth;
        }
      });

      if (hiddenCount > 0 && moreBadge) {
        moreBadge.textContent = '+' + hiddenCount + ' more';
        moreBadge.style.display = 'inline-flex';
      }
    });
  }
  window.addEventListener('load', truncateAmenityChips);
  window.addEventListener('resize', truncateAmenityChips);

  /* ===== GRID / LIST SWITCH =====
     Grid is the default. The choice is kept in the browser; the blade sets
     data-htl-view="list" on <html> before the cards are drawn. */
  (function () {
    var buttons = document.querySelectorAll('.htl-view-btn');
    if (!buttons.length) return;
    var root = document.documentElement;

    function show(view) {
      if (view === 'list') root.setAttribute('data-htl-view', 'list');
      else root.removeAttribute('data-htl-view');
      buttons.forEach(function (btn) {
        btn.setAttribute('aria-pressed', btn.getAttribute('data-view') === view ? 'true' : 'false');
      });
    }

    show(root.getAttribute('data-htl-view') === 'list' ? 'list' : 'grid');

    buttons.forEach(function (btn) {
      btn.addEventListener('click', function () {
        var view = btn.getAttribute('data-view');
        show(view);
        try { localStorage.setItem('tyt.hotelView', view); } catch (e) {}
        truncateAmenityChips();
      });
    });
  })();

  /* ===== HOTEL CARD PHOTO SLIDER (listing thumbnails) ===== */
  function initGallery(gallery) {
    if (gallery.dataset.galleryReady) return;
    gallery.dataset.galleryReady = '1';
    var images = [];
    try { images = JSON.parse(gallery.dataset.images || '[]'); } catch (e) { images = []; }
    if (images.length < 2) return;

    var img = gallery.querySelector('.htl-thumb-gallery-img');
    var countLabel = gallery.querySelector('.htl-thumb-gallery-count');
    var index = 0;

    function render() {
      img.src = images[index];
      if (countLabel) countLabel.textContent = (index + 1) + ' / ' + images.length;
    }

    function prev(e) {
      if (e) { e.preventDefault(); e.stopPropagation(); }
      index = (index - 1 + images.length) % images.length;
      render();
    }

    function next(e) {
      if (e) { e.preventDefault(); e.stopPropagation(); }
      index = (index + 1) % images.length;
      render();
    }

    gallery.querySelector('.htl-thumb-gallery-prev')?.addEventListener('click', prev);
    gallery.querySelector('.htl-thumb-gallery-next')?.addEventListener('click', next);

    // Arrows only reveal on hover (desktop) — swipe covers touch devices,
    // where a hover-only control would otherwise be unreachable.
    var touchStartX = null;
    gallery.addEventListener('touchstart', function (e) {
      touchStartX = e.touches[0].clientX;
    }, { passive: true });
    gallery.addEventListener('touchend', function (e) {
      if (touchStartX === null) return;
      var deltaX = e.changedTouches[0].clientX - touchStartX;
      touchStartX = null;
      if (Math.abs(deltaX) < 30) return; // treat as a tap, not a swipe — let the card's link click through
      deltaX < 0 ? next() : prev();
    }, { passive: true });
  }
  document.querySelectorAll('.htl-thumb-gallery').forEach(initGallery);

  /* ===== INFINITE SCROLL (TripJack-style "Loading more hotels…") ===== */
  // Fetches the next server page and appends its cards to the list.
  (function () {
    var grid = document.getElementById('htlGrid');
    var sentinel = document.getElementById('htlLoadMore');
    if (!grid || !sentinel || !('IntersectionObserver' in window)) return;

    var nextUrl = sentinel.dataset.nextUrl || '';
    if (!nextUrl) return;

    var loading = false;
    var status = sentinel.querySelector('.htl-load-more-text');

    function done() {
      observer.disconnect();
      sentinel.hidden = true;
    }

    // Still on screen after a page was added (short page, tall screen)?
    // The observer won't fire again by itself, so load the next one now.
    function stillInView() {
      var r = sentinel.getBoundingClientRect();
      return r.top < window.innerHeight + 600 && r.bottom > -600;
    }

    function loadMore() {
      if (loading || !nextUrl) return;
      loading = true;
      sentinel.classList.remove('is-failed');
      sentinel.classList.add('is-loading');
      if (status) status.textContent = 'Loading more hotels…';

      // Give up after 25 s instead of spinning for ever on a bad connection.
      var ctrl = 'AbortController' in window ? new AbortController() : null;
      var timer = ctrl ? setTimeout(function () { ctrl.abort(); }, 25000) : null;

      fetch(nextUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', signal: ctrl ? ctrl.signal : undefined })
        .then(function (res) {
          if (timer) clearTimeout(timer);
          if (!res.ok) throw new Error('HTTP ' + res.status);
          return res.text();
        })
        .then(function (html) {
          var doc = new DOMParser().parseFromString(html, 'text/html');
          var newCards = doc.querySelectorAll('#htlGrid .htl-card');
          // New hotels always go after the last card on the page.
          var anchor = grid.querySelector(':scope > #htlNoFilterResults:last-child') || document.getElementById('htlNoFilterResults');
          if (anchor && anchor.parentNode !== grid) anchor = null;

          newCards.forEach(function (card) {
            var imported = document.importNode(card, true);
            grid.insertBefore(imported, anchor && anchor.parentNode === grid ? anchor : null);
            imported.querySelectorAll('.htl-thumb-gallery').forEach(initGallery);
            revealObs.observe(imported);
          });

          truncateAmenityChips();
          if (window.tytWishlist && typeof window.tytWishlist.syncButtons === 'function') {
            window.tytWishlist.syncButtons();
          }

          var nextSentinel = doc.getElementById('htlLoadMore');
          nextUrl = nextSentinel ? (nextSentinel.dataset.nextUrl || '') : '';

          loading = false;
          sentinel.classList.remove('is-loading');
          if (!nextUrl || newCards.length === 0) { done(); return; }
          requestAnimationFrame(function () { if (stillInView()) loadMore(); });
        })
        .catch(function () {
          if (timer) clearTimeout(timer);
          loading = false;
          sentinel.classList.remove('is-loading');
          sentinel.classList.add('is-failed');
          if (status) status.innerHTML = 'Couldn\'t load more hotels. <button type="button" class="htl-load-more-retry">Try again</button>';
        });
    }

    sentinel.addEventListener('click', function (e) {
      if (e.target.closest('.htl-load-more-retry')) loadMore();
    });

    var observer = new IntersectionObserver(function (entries) {
      if (entries.some(function (e) { return e.isIntersecting; })) loadMore();
    }, { rootMargin: '600px 0px' });
    observer.observe(sentinel);
  })();

})();
