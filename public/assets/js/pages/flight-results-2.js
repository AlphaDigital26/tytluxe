// Moved from resources/views/pages/flight-results.blade.php
(function () {
  var modifyBtn = document.getElementById('frxModifyToggle');
  var modifyPanel = document.getElementById('frxModifyPanel');
  if (modifyBtn) {
    var stickyBar = document.getElementById('frxSticky');
    var setModifyOpen = function (open) {
      modifyPanel.classList.toggle('open', open);
      modifyBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (stickyBar) {
        // Opening from further down the page: the bar un-pins and sits back
        // at the top, so bring the page up to it.
        var wasPinned = stickyBar.getBoundingClientRect().top <= 1 && window.scrollY > 0;
        stickyBar.classList.toggle('modify-open', open);
        document.documentElement.classList.toggle('frx-modify-open', open);
        if (open && wasPinned) stickyBar.scrollIntoView({ block: 'start' });
      }
    };
    modifyBtn.addEventListener('click', function () { setModifyOpen(!modifyPanel.classList.contains('open')); });
    if (modifyPanel.classList.contains('open') && stickyBar) {
      stickyBar.classList.add('modify-open');
      document.documentElement.classList.add('frx-modify-open');
    }
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && modifyPanel.classList.contains('open') && !document.querySelector('.tyt-sb-autocomplete.open, .tyt-sb-calendar.open, .tyt-sb-pax-panel.open')) setModifyOpen(false);
    });
  }

  // Pinned search bar: publish its height (the filter sidebar and scroll
  // targets sit just below it) and mark when it's actually pinned.
  // Two pinned layers: the search bar at the very top, and the Sort By bar
  // directly beneath it. Each has a 1px marker just above it; once a marker
  // has scrolled past the line its bar pins to, that bar is "stuck". The
  // browser reports this off the main thread, so no work runs per scroll
  // frame. Only the lower of the two stuck bars draws a shadow.
  var sticky = document.getElementById('frxSticky');
  var sortbar = document.getElementById('frxSortbar');
  if (sticky) {
    var topStuck = false, sortStuck = false, sortObserver = null;
    var paintShadows = function () {
      sticky.classList.toggle('stuck', topStuck && !sortStuck);
      if (sortbar) sortbar.classList.toggle('stuck', sortStuck);
    };
    var watch = function (marker, offset, onChange) {
      return new IntersectionObserver(function (entries) {
        onChange(!entries[0].isIntersecting && entries[0].boundingClientRect.top < offset);
      }, { rootMargin: (-offset) + 'px 0px 0px 0px' });
    };
    var sortSentinel = document.getElementById('frxSortSentinel');
    var setStickyH = function () {
      var h = sticky.offsetHeight;
      document.documentElement.style.setProperty('--frx-sticky-h', h + 'px');
      if (sortbar) document.documentElement.style.setProperty('--frx-sort-h', sortbar.offsetHeight + 'px');
      // The Sort By bar pins at the search bar's height, so re-arm its
      // watcher whenever that height changes (e.g. Modify Search opened).
      if (window.IntersectionObserver && sortSentinel) {
        if (sortObserver) sortObserver.disconnect();
        sortObserver = watch(sortSentinel, h, function (s) { sortStuck = s; paintShadows(); });
        sortObserver.observe(sortSentinel);
      }
    };
    setStickyH();
    if (window.ResizeObserver) new ResizeObserver(setStickyH).observe(sticky);
    else window.addEventListener('resize', setStickyH);

    var sentinel = document.getElementById('frxStickySentinel');
    if (window.IntersectionObserver && sentinel) {
      watch(sentinel, 0, function (s) { topStuck = s; paintShadows(); }).observe(sentinel);
    }
  }

  var flightRows = Array.prototype.slice.call(document.querySelectorAll('.frx-flight'));
  if (!flightRows.length) return;

  // ── Filters ────────────────────────────────────────────────────────
  // Every filter is an AND across sections and an OR within a section (two
  // airlines ticked = either airline). Fare-level filters (Fare Type,
  // Cancellation Type) hide individual fares inside a card; a card with no
  // fares left is hidden, and the price filter uses its cheapest remaining
  // fare.
  var activeStops = new Set();
  var priceMin = null, priceMax = null;
  var hideNearby = false;
  var maxDuration = null, maxLayover = null;
  var flightNos = [];
  // time[kind][group] = list of [from, to) minute ranges.
  var time = { dep: {}, arr: {} };

  function checkedSet(name) {
    return new Set(Array.prototype.map.call(document.querySelectorAll('input[data-filter="' + name + '"]:checked'), function (cb) { return cb.value; }));
  }

  function inRanges(minute, ranges) {
    if (!ranges || !ranges.length) return true;
    if (isNaN(minute)) return false;
    return ranges.some(function (r) { return minute >= r[0] && minute < r[1]; });
  }

  function matchesFlightNo(row) {
    if (!flightNos.length) return true;
    var own = (row.dataset.flightNos || '').toUpperCase().split(',');
    return flightNos.some(function (q) {
      var qp = q.split('-');
      return own.some(function (fn) {
        // "6E-123" must match airline and number; a bare "123" matches any
        // airline's 123. Numbers compare as numbers, so "0123" = "123".
        var fp = fn.split('-');
        var sameNo = parseInt(fp[1], 10) === parseInt(qp[qp.length - 1], 10);
        return qp.length === 2 ? sameNo && fp[0] === qp[0] : sameNo;
      });
    });
  }

  function applyFilters() {
    var airlines = checkedSet('airline');
    var fareGroups = checkedSet('fareGroup');
    var refundable = checkedSet('refundable');
    var depTerminals = checkedSet('depTerminal'), arrTerminals = checkedSet('arrTerminal');
    var depAirports = checkedSet('depAirport'), arrAirports = checkedSet('arrAirport');
    var vias = checkedSet('via');
    var visibleCount = 0, unchecked = false;

    flightRows.forEach(function (row) {
      var d = row.dataset;
      var ok = true;
      if (activeStops.size && !activeStops.has(parseInt(d.stops, 10))) ok = false;
      if (ok && airlines.size && !airlines.has(d.airline)) ok = false;
      if (ok && hideNearby && d.nearby === '1') ok = false;
      if (ok && !inRanges(parseInt(d.depMinute, 10), time.dep[d.group])) ok = false;
      if (ok && !inRanges(parseInt(d.arrMinute, 10), time.arr[d.group])) ok = false;
      if (ok && depTerminals.size && !depTerminals.has(d.depTerminal)) ok = false;
      if (ok && arrTerminals.size && !arrTerminals.has(d.arrTerminal)) ok = false;
      if (ok && depAirports.size && !depAirports.has(d.depAirport)) ok = false;
      if (ok && arrAirports.size && !arrAirports.has(d.arrAirport)) ok = false;
      if (ok && vias.size && !(d.via || '').split(',').some(function (v) { return vias.has(v); })) ok = false;
      if (ok && maxDuration !== null && parseInt(d.duration, 10) > maxDuration) ok = false;
      if (ok && maxLayover !== null && parseInt(d.layover, 10) > maxLayover) ok = false;
      if (ok && !matchesFlightNo(row)) ok = false;

      // Fare-level filters, then the price filter on what's left.
      var cheapest = Infinity;
      row.querySelectorAll('.frx-opt-row').forEach(function (opt) {
        var show = (!fareGroups.size || fareGroups.has(opt.dataset.fareGroup))
          && (!refundable.size || refundable.has(opt.dataset.refundable));
        opt.classList.toggle('frx-opt-hidden', !show);
        var radio = opt.querySelector('.frx-radio');
        if (!show && radio.checked) { radio.checked = false; unchecked = true; }
        if (show) cheapest = Math.min(cheapest, parseInt(radio.dataset.price, 10));
      });
      window.frxSyncMoreFares(row);
      if (cheapest === Infinity) ok = false;
      if (ok && priceMin !== null && cheapest < priceMin) ok = false;
      if (ok && priceMax !== null && cheapest > priceMax) ok = false;

      // Filters only decide which flights match; renderWindow() decides
      // how many of those are actually on screen.
      row.dataset.match = ok ? '1' : '0';
      if (ok) visibleCount++;
    });

    if (unchecked && typeof updateSelection === 'function' && typeof groupKeys !== 'undefined') updateSelection();
    document.getElementById('frxNoMatch').style.display = visibleCount ? 'none' : 'block';
    resetWindow();
    syncFilterUi();
    document.getElementById('frReviewForm').dispatchEvent(new Event('frx:filtered'));
  }

  // ── Load more on scroll ──────────────────────────────────────────
  // Every flight is already on the page (one TripJack search returns them
  // all), but only the first PAGE_SIZE matches of each list are displayed;
  // the rest stay display:none, so the browser doesn't lay out or paint
  // hundreds of cards up front. Reaching the end of a list reveals the next
  // PAGE_SIZE instantly — no server round-trip — and the loader starts
  // well before the guest actually hits the bottom so there's no wait.
  var PAGE_SIZE = window.flightResultsPage.pageSize;
  var limits = {};
  var loaders = Array.prototype.slice.call(document.querySelectorAll('.frx-load-more'));

  function renderWindow() {
    document.querySelectorAll('.frx-group-list').forEach(function (list) {
      var group = list.dataset.group, limit = limits[group] || PAGE_SIZE, shown = 0, remaining = 0;
      Array.prototype.forEach.call(list.children, function (row) {
        if (row.dataset.match === '0') { row.style.display = 'none'; return; }
        if (shown < limit) { row.style.display = ''; shown++; } else { row.style.display = 'none'; remaining++; }
      });
      var loader = document.querySelector('.frx-load-more[data-group="' + group + '"]');
      if (loader) loader.hidden = remaining === 0;
    });
  }

  function resetWindow() { limits = {}; renderWindow(); }

  var LOAD_AHEAD = 800; // px below the viewport at which the next page loads
  function loadMore(loader) {
    var group = loader.dataset.group;
    limits[group] = (limits[group] || PAGE_SIZE) + PAGE_SIZE;
    renderWindow();
    // On a tall screen the loader can still be in range after a page is
    // added; keep going until it's pushed out of range or runs out.
    requestAnimationFrame(function () {
      var box = scrollBox(loader);
      var bottom = box ? box.getBoundingClientRect().bottom : window.innerHeight;
      if (!loader.hidden && loader.getBoundingClientRect().top < bottom + LOAD_AHEAD) loadMore(loader);
    });
  }

  // Round trip: each column ends just above the bottom booking bar, so its
  // last flight is never hidden behind it — re-measured as the page scrolls.
  (function () {
    var grid = document.querySelector('.frx-rt-grid');
    var bar = document.getElementById('frxRtBar');
    if (!grid || !bar) return;
    var pending = false;
    function fit() {
      pending = false;
      var box = grid.querySelector('.frx-leg-scroll');
      if (!box || getComputedStyle(box).overflowY !== 'auto') return;
      var h = window.innerHeight - box.getBoundingClientRect().top - bar.offsetHeight - 12;
      grid.style.setProperty('--frx-leg-h', Math.max(420, Math.round(h)) + 'px');
    }
    function queue() { if (!pending) { pending = true; requestAnimationFrame(fit); } }
    window.addEventListener('scroll', queue, { passive: true });
    window.addEventListener('resize', queue);
    fit();
  })();

  // Round trip: a column that scrolls on its own is the loader's viewport
  // (null when it isn't scrollable, e.g. stacked on a phone).
  function scrollBox(loader) {
    var box = loader.closest('.frx-leg-scroll');
    return box && getComputedStyle(box).overflowY === 'auto' ? box : null;
  }

  if (window.IntersectionObserver) {
    var observers = new Map();
    loaders.forEach(function (l) {
      var root = scrollBox(l);
      if (!observers.has(root)) {
        observers.set(root, new IntersectionObserver(function (entries) {
          entries.forEach(function (e) { if (e.isIntersecting && !e.target.hidden) loadMore(e.target); });
        }, { root: root, rootMargin: '0px 0px ' + LOAD_AHEAD + 'px 0px' }));
      }
      observers.get(root).observe(l);
    });
  } else {
    // Very old browsers: just show everything.
    PAGE_SIZE = Infinity;
  }

  // Reflect filter state back onto the controls that mirror each other
  // (Popular Filters chips, the two "Clear" links).
  function syncFilterUi() {
    document.querySelectorAll('#frxPopular .frx-chip').forEach(function (chip) {
      var p = chip.dataset.popular.split(':'), on = false;
      if (p[0] === 'stops') on = activeStops.has(parseInt(p[1], 10));
      if (p[0] === 'airline') { var cb = document.querySelector('input[data-filter="airline"][value="' + p[1] + '"]'); on = !!(cb && cb.checked); }
      if (p[0] === 'dep') {
        on = Array.prototype.every.call(document.querySelectorAll('.frx-seg-btn[data-time="dep"][data-from="' + p[1] + '"]'), function (b) { return b.classList.contains('active'); });
      }
      chip.classList.toggle('active', on);
    });
    document.getElementById('frxAirlineClear').hidden = !document.querySelector('input[data-filter="airline"]:checked');
    document.getElementById('frxFlightNoClear').hidden = !flightNos.length;
  }

  // Stops: 0 / 1 / 2 / 3+
  document.querySelectorAll('#frxStopsFilter .frx-seg-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var val = parseInt(btn.dataset.stops, 10);
      if (activeStops.has(val)) activeStops.delete(val); else activeStops.add(val);
      btn.classList.toggle('active', activeStops.has(val));
      applyFilters();
    });
  });

  // Every checkbox facet (airline, fare type, cancellation, terminal,
  // airport, layover airport) just re-runs the filter.
  document.querySelectorAll('input[data-filter]').forEach(function (cb) {
    cb.addEventListener('change', applyFilters);
  });

  var hideNearbyEl = document.getElementById('frxHideNearby');
  if (hideNearbyEl) hideNearbyEl.addEventListener('change', function () { hideNearby = hideNearbyEl.checked; applyFilters(); });

  // "Show Check-in Baggage" is a display toggle: every fare on this route
  // includes some check-in allowance (confirmed live), so it reveals the
  // allowance on each fare rather than hiding anything.
  document.getElementById('frxShowCheckin').addEventListener('change', function (e) {
    document.getElementById('frReviewForm').classList.toggle('frx-show-bag', e.target.checked);
  });

  // Departure / Arrival time of day — the four buckets, or one custom
  // "Select Specific Timeframe" range instead of them.
  function rebuildTime(kind, group) {
    var panel = document.querySelector('.frx-timeframe[data-timeframe="' + kind + '"][data-group="' + group + '"]');
    var custom = panel && panel.dataset.active === '1'
      ? [[parseInt(panel.querySelector('[data-tf="from"]').value, 10), parseInt(panel.querySelector('[data-tf="to"]').value, 10)]]
      : null;
    time[kind][group] = custom || Array.prototype.filter.call(
      document.querySelectorAll('.frx-seg-btn[data-time="' + kind + '"][data-group="' + group + '"]'),
      function (b) { return b.classList.contains('active'); }
    ).map(function (b) { return [parseInt(b.dataset.from, 10), parseInt(b.dataset.to, 10)]; });
  }

  function setCustomTimeframe(panel, on) {
    panel.dataset.active = on ? '1' : '';
    panel.closest('.frx-side-body').querySelector('[data-timeframe-toggle]').classList.toggle('active', on);
  }

  document.querySelectorAll('.frx-seg-btn[data-time]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      btn.classList.toggle('active');
      // Picking a bucket replaces any custom range for that section.
      var panel = btn.closest('.frx-side-body').querySelector('.frx-timeframe');
      if (panel) setCustomTimeframe(panel, false);
      rebuildTime(btn.dataset.time, btn.dataset.group);
      applyFilters();
    });
  });

  document.querySelectorAll('[data-timeframe-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var panel = btn.nextElementSibling;
      panel.hidden = !panel.hidden;
    });
  });

  document.querySelectorAll('.frx-timeframe').forEach(function (panel) {
    var kind = panel.dataset.timeframe, group = panel.dataset.group;
    panel.querySelector('[data-tf-apply]').addEventListener('click', function () {
      var from = parseInt(panel.querySelector('[data-tf="from"]').value, 10);
      var toEl = panel.querySelector('[data-tf="to"]');
      if (parseInt(toEl.value, 10) <= from) toEl.value = Math.min(1440, from + 60);
      panel.closest('.frx-side-body').querySelectorAll('.frx-seg-btn.active').forEach(function (b) { b.classList.remove('active'); });
      setCustomTimeframe(panel, true);
      rebuildTime(kind, group);
      applyFilters();
    });
    panel.querySelector('[data-tf-clear]').addEventListener('click', function () {
      setCustomTimeframe(panel, false);
      panel.hidden = true;
      rebuildTime(kind, group);
      applyFilters();
    });
  });

  // Popular Filters are shortcuts that flip the matching control below.
  document.querySelectorAll('#frxPopular .frx-chip').forEach(function (chip) {
    chip.addEventListener('click', function () {
      var p = chip.dataset.popular.split(':');
      var turnOn = !chip.classList.contains('active');
      if (p[0] === 'stops') {
        var sb = document.querySelector('#frxStopsFilter .frx-seg-btn[data-stops="' + p[1] + '"]');
        if (activeStops.has(parseInt(p[1], 10)) !== turnOn) sb.click();
      } else if (p[0] === 'airline') {
        var cb = document.querySelector('input[data-filter="airline"][value="' + p[1] + '"]');
        if (cb && cb.checked !== turnOn) { cb.checked = turnOn; applyFilters(); }
      } else if (p[0] === 'dep') {
        // Applies to every leg's departure.
        document.querySelectorAll('.frx-seg-btn[data-time="dep"][data-from="' + p[1] + '"]').forEach(function (b) {
          if (b.classList.contains('active') !== turnOn) b.click();
        });
      }
    });
  });

  // Flight number: add one or more, e.g. "6E-123" or just "123".
  var flightNoInput = document.getElementById('frxFlightNoInput');
  var flightNoTags = document.getElementById('frxFlightNoTags');
  function renderFlightNos() {
    flightNoTags.innerHTML = '';
    flightNos.forEach(function (q) {
      var tag = document.createElement('span');
      tag.className = 'frx-tag';
      tag.textContent = q;
      var x = document.createElement('button');
      x.type = 'button';
      x.setAttribute('aria-label', 'Remove ' + q);
      x.innerHTML = '&times;';
      x.addEventListener('click', function () { flightNos = flightNos.filter(function (f) { return f !== q; }); renderFlightNos(); applyFilters(); });
      tag.appendChild(x);
      flightNoTags.appendChild(tag);
    });
  }
  function addFlightNo() {
    // "123" stays a bare number (any airline); "6E123" / "6e-123" becomes
    // "6E-123". Anything else is ignored.
    var raw = flightNoInput.value.trim().toUpperCase().replace(/\s+/g, '');
    var m = raw.match(/^([A-Z0-9]{2})-?(\d{1,5})$/);
    var q = /^\d{1,5}$/.test(raw) ? String(parseInt(raw, 10)) : (m ? m[1] + '-' + parseInt(m[2], 10) : null);
    if (q && flightNos.indexOf(q) === -1) flightNos.push(q);
    flightNoInput.value = '';
    renderFlightNos();
    applyFilters();
  }
  document.getElementById('frxFlightNoAdd').addEventListener('click', addFlightNo);
  flightNoInput.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); addFlightNo(); } });
  document.getElementById('frxFlightNoClear').addEventListener('click', function () { flightNos = []; renderFlightNos(); applyFilters(); });

  // Airlines: search the list, and Clear.
  document.getElementById('frxAirlineSearch').addEventListener('input', function (e) {
    var q = e.target.value.trim().toLowerCase();
    document.querySelectorAll('#frxAirlineFilter .frx-airline-opt').forEach(function (opt) {
      opt.style.display = !q || opt.dataset.name.indexOf(q) > -1 ? '' : 'none';
    });
  });
  document.getElementById('frxAirlineClear').addEventListener('click', function () {
    document.querySelectorAll('input[data-filter="airline"]:checked').forEach(function (cb) { cb.checked = false; });
    applyFilters();
  });

  // Duration / Layover Duration: "up to" sliders.
  function fmtMinutes(m) { return Math.floor(m / 60) + 'h ' + (m % 60) + 'm'; }
  [['frxDurationMax', 'frxDurationLabel', function (v) { maxDuration = v; }], ['frxLayoverMax', 'frxLayoverLabel', function (v) { maxLayover = v; }]].forEach(function (cfg) {
    var el = document.getElementById(cfg[0]);
    if (!el) return;
    el.addEventListener('input', function () { document.getElementById(cfg[1]).textContent = fmtMinutes(parseInt(el.value, 10)); });
    el.addEventListener('change', function () {
      var v = parseInt(el.value, 10);
      cfg[2](v >= parseInt(el.max, 10) ? null : v);
      applyFilters();
    });
  });

  // Price: a two-handle slider kept in step with the Min/Max boxes. Dragging
  // a handle filters as soon as it's released; typed values wait for Apply.
  var PRICE_FLOOR = window.flightResultsPage.minPrice, PRICE_CEIL = window.flightResultsPage.maxPrice;
  var rangeMin = document.getElementById('frxRangeMin');
  var rangeMax = document.getElementById('frxRangeMax');
  var rangeFill = document.getElementById('frxRangeFill');
  var priceMinEl = document.getElementById('frxPriceMin');
  var priceMaxEl = document.getElementById('frxPriceMax');

  function inr(n) { return '₹' + Math.round(n).toLocaleString('en-IN'); }

  function paintRange() {
    var lo = parseInt(rangeMin.value, 10), hi = parseInt(rangeMax.value, 10);
    var span = (PRICE_CEIL - PRICE_FLOOR) || 1;
    rangeFill.style.left = ((lo - PRICE_FLOOR) / span * 100) + '%';
    rangeFill.style.right = (100 - (hi - PRICE_FLOOR) / span * 100) + '%';
    document.getElementById('frxRangeMinLabel').textContent = inr(lo);
    document.getElementById('frxRangeMaxLabel').textContent = inr(hi);
    // Keep the lower handle reachable when both sit at the top end.
    rangeMin.style.zIndex = lo >= PRICE_CEIL - (span * 0.02) ? 3 : 2;
  }

  function applyPrice(lo, hi) {
    priceMin = lo > PRICE_FLOOR ? lo : null;
    priceMax = hi < PRICE_CEIL ? hi : null;
    applyFilters();
  }

  rangeMin.addEventListener('input', function () {
    if (parseInt(rangeMin.value, 10) > parseInt(rangeMax.value, 10)) rangeMin.value = rangeMax.value;
    priceMinEl.value = rangeMin.value;
    paintRange();
  });
  rangeMax.addEventListener('input', function () {
    if (parseInt(rangeMax.value, 10) < parseInt(rangeMin.value, 10)) rangeMax.value = rangeMin.value;
    priceMaxEl.value = rangeMax.value;
    paintRange();
  });
  [rangeMin, rangeMax].forEach(function (r) {
    r.addEventListener('change', function () { applyPrice(parseInt(rangeMin.value, 10), parseInt(rangeMax.value, 10)); });
  });

  function applyTypedPrice() {
    var lo = priceMinEl.value !== '' ? parseInt(priceMinEl.value, 10) : PRICE_FLOOR;
    var hi = priceMaxEl.value !== '' ? parseInt(priceMaxEl.value, 10) : PRICE_CEIL;
    if (lo > hi) { var t = lo; lo = hi; hi = t; }
    rangeMin.value = Math.max(PRICE_FLOOR, Math.min(PRICE_CEIL, lo));
    rangeMax.value = Math.max(PRICE_FLOOR, Math.min(PRICE_CEIL, hi));
    priceMinEl.value = lo;
    priceMaxEl.value = hi;
    paintRange();
    // Typed bounds are applied as entered, even outside the slider's range.
    priceMin = lo;
    priceMax = hi;
    applyFilters();
  }
  document.getElementById('frxPriceApply').addEventListener('click', applyTypedPrice);
  [priceMinEl, priceMaxEl].forEach(function (el) {
    el.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); applyTypedPrice(); } });
  });
  paintRange();

  document.getElementById('frxResetFilters').addEventListener('click', function () {
    activeStops.clear();
    priceMin = null;
    priceMax = null;
    hideNearby = false;
    maxDuration = maxLayover = null;
    flightNos = [];
    time = { dep: {}, arr: {} };
    renderFlightNos();
    document.querySelectorAll('.frx-seg-btn.active').forEach(function (c) { c.classList.remove('active'); });
    document.querySelectorAll('input[data-filter]:checked').forEach(function (c) { c.checked = false; });
    if (hideNearbyEl) hideNearbyEl.checked = false;
    document.querySelectorAll('.frx-timeframe').forEach(function (p) { setCustomTimeframe(p, false); p.hidden = true; });
    [['frxDurationMax', 'frxDurationLabel'], ['frxLayoverMax', 'frxLayoverLabel']].forEach(function (cfg) {
      var el = document.getElementById(cfg[0]);
      if (el) { el.value = el.max; document.getElementById(cfg[1]).textContent = fmtMinutes(parseInt(el.max, 10)); }
    });
    priceMinEl.value = rangeMin.value = PRICE_FLOOR;
    priceMaxEl.value = rangeMax.value = PRICE_CEIL;
    paintRange();
    applyFilters();
  });

  // Collapsible filter blocks (the "−" beside each filter title) and the
  // whole filter sidebar (the « button beside the date strip).
  document.querySelectorAll('.frx-block-toggle').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var block = btn.closest('.frx-side-block');
      var collapsed = block.classList.toggle('collapsed');
      btn.innerHTML = collapsed ? '+' : '&minus;';
      btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    });
  });

  var sideToggle = document.getElementById('frxSideToggle');
  var frxBody = document.getElementById('frxBody');
  var phoneSheet = window.matchMedia('(max-width: 900px)');
  function setSidebar(open) {
    frxBody.classList.toggle('side-collapsed', !open);
    sideToggle.innerHTML = open ? '&laquo; Filters' : 'Filters &raquo;';
    sideToggle.title = open ? 'Hide filters' : 'Show filters';
    sideToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    // Phones: the filters are a full-screen page, so the list behind it
    // must not scroll underneath.
    document.documentElement.classList.toggle('frx-sheet-open', open && phoneSheet.matches);
    if (open && phoneSheet.matches) {
      updateSheetCount();
      document.getElementById('frxSidebar').scrollTop = 0;
    }
  }
  sideToggle.addEventListener('click', function () { setSidebar(frxBody.classList.contains('side-collapsed')); });
  // On a phone the filters would fill the first screen, so start collapsed.
  if (phoneSheet.matches) setSidebar(false);
  phoneSheet.addEventListener('change', function () {
    document.documentElement.classList.toggle('frx-sheet-open', phoneSheet.matches && !frxBody.classList.contains('side-collapsed'));
  });

  // Filter page on phones: "X of Y flights", and back arrow / Apply close it
  // (filters already apply as they're ticked) and show the list from the top.
  function updateSheetCount() {
    var el = document.getElementById('frxSheetCount');
    if (!el) return;
    var shown = flightRows.filter(function (r) { return r.dataset.match !== '0'; }).length;
    el.textContent = shown + ' of ' + flightRows.length + ' flights';
  }
  function closeSheet() {
    setSidebar(false);
    var head = document.querySelector('.frx-main-head');
    if (head) head.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
  ['frxSheetClose', 'frxSheetApply'].forEach(function (id) {
    var btn = document.getElementById(id);
    if (btn) btn.addEventListener('click', closeSheet);
  });
  document.getElementById('frReviewForm').addEventListener('frx:filtered', updateSheetCount);
  updateSheetCount();

  // Sorting — reorders the rows inside each leg's list, so Onward and
  // Return flights stay under their own headings. Clicking the active key
  // again flips the direction; the Cheapest / Fastest cards are shortcuts
  // for Price ↑ and Duration ↑.
  // Round trip: each column (data-group) keeps its own sort, set from its
  // own sort row and Cheapest / Fastest cards.
  var sortState = { key: 'price', dir: 'asc' };
  var legSortState = {};
  var sortBtns = document.querySelectorAll('.frx-sort-btn');
  var pickBtns = document.querySelectorAll('.frx-pick');
  var legSortBtns = document.querySelectorAll('.frx-leg-sort-btn');
  var legPickBtns = document.querySelectorAll('.frx-leg-pick');

  function sortValue(row, key) {
    if (key === 'price' || key === 'duration') {
      var n = parseInt(row.dataset[key], 10);
      return isNaN(n) || n === 0 ? Infinity : n;
    }
    return row.dataset[key] || '￿';
  }

  function applySort(key, dir, group) {
    if (group) legSortState[group] = { key: key, dir: dir };
    else sortState = { key: key, dir: dir };
    var sign = dir === 'desc' ? -1 : 1;
    var lists = group
      ? document.querySelectorAll('.frx-group-list[data-group="' + group + '"]')
      : document.querySelectorAll('.frx-group-list');
    lists.forEach(function (list) {
      var rows = Array.prototype.slice.call(list.children);
      rows.sort(function (a, b) {
        var va = sortValue(a, key), vb = sortValue(b, key);
        if (va < vb) return -sign;
        if (va > vb) return sign;
        // Ties: cheaper first, then the original (price) order.
        var pa = parseInt(a.dataset.price, 10), pb = parseInt(b.dataset.price, 10);
        if (pa !== pb) return pa - pb;
        return parseInt(a.dataset.order, 10) - parseInt(b.dataset.order, 10);
      });
      rows.forEach(function (r) { list.appendChild(r); });
    });
    // A new order starts again from the top of the list.
    resetWindow();
    lists.forEach(function (list) {
      var box = list.closest('.frx-leg-scroll');
      if (box) box.scrollTop = 0;
    });

    function mark(btns) {
      btns.forEach(function (b) {
        if (group && b.dataset.group !== group) return;
        var on = b.dataset.sort === key;
        b.classList.toggle('active', on);
        b.classList.toggle('desc', on && dir === 'desc');
        b.setAttribute('aria-pressed', on ? 'true' : 'false');
      });
    }
    mark(group ? legSortBtns : sortBtns);
    legPickBtns.forEach(function (p) {
      if (!group || p.dataset.group === group) p.classList.toggle('active', p.dataset.sort === key && p.dataset.dir === dir);
    });
    if (group) return;
    // A whole-page sort also resets each column's own sort row.
    mark(legSortBtns);

    sortBtns.forEach(function (b) {
      var on = b.dataset.sort === key;
      b.classList.toggle('active', on);
      b.classList.toggle('desc', on && dir === 'desc');
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    pickBtns.forEach(function (p) {
      p.classList.toggle('active', p.dataset.sort === key && p.dataset.dir === dir);
    });
  }

  sortBtns.forEach(function (b) {
    b.addEventListener('click', function () {
      var dir = sortState.key === b.dataset.sort && sortState.dir === 'asc' ? 'desc' : 'asc';
      applySort(b.dataset.sort, dir);
    });
  });
  pickBtns.forEach(function (p) {
    p.addEventListener('click', function () { applySort(p.dataset.sort, p.dataset.dir); });
  });
  legSortBtns.forEach(function (b) {
    b.addEventListener('click', function () {
      var cur = legSortState[b.dataset.group] || { key: 'price', dir: 'asc' };
      var dir = cur.key === b.dataset.sort && cur.dir === 'asc' ? 'desc' : 'asc';
      applySort(b.dataset.sort, dir, b.dataset.group);
    });
  });
  legPickBtns.forEach(function (p) {
    p.addEventListener('click', function () { applySort(p.dataset.sort, p.dataset.dir, p.dataset.group); });
  });
  applySort('price', 'asc');
  applyFilters();

  // Share this search — the results URL already carries every search
  // parameter, so the link reopens the same search for whoever receives it.
  (function () {
    var url = window.location.href;
    var titleEl = document.querySelector('.frx-route-city');
    var text = 'Flight options on TYT Luxe' + (titleEl ? ' — ' + Array.prototype.map.call(document.querySelectorAll('.frx-route .frx-route-city'), function (e) { return e.textContent.trim(); }).join(' to ') : '');
    document.getElementById('frxShareWa').href = 'https://wa.me/?text=' + encodeURIComponent(text + '\n' + url);
    document.getElementById('frxShareMail').href = 'mailto:?subject=' + encodeURIComponent(text) + '&body=' + encodeURIComponent(text + '\n\n' + url);
    var copied = document.getElementById('frxShareCopied');
    document.getElementById('frxShareCopy').addEventListener('click', function () {
      function done() { copied.hidden = false; setTimeout(function () { copied.hidden = true; }, 1800); }
      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(url).then(done, function () { window.prompt('Copy this link:', url); });
      } else {
        window.prompt('Copy this link:', url);
      }
    });
  })();

  // Date strip — seven days at a time. Clicking a day runs the same search
  // for that date; "Fetch Fare" looks up that day's cheapest fare in place
  // (one TripJack search per click, cached server-side for 15 minutes).
  (function () {
    var strip = document.getElementById('frxDates');
    if (!strip) return;
    var track = document.getElementById('frxDatesTrack');
    var prevBtn = document.getElementById('frxDatesPrev');
    var nextBtn = document.getElementById('frxDatesNext');
    var baseQuery = window.flightResultsPage.baseQuery;
    var fareUrl = window.flightResultsPage.fareCalendarUrl;
    var searchUrl = window.flightResultsPage.searchUrl;
    var current = strip.dataset.current;
    var returnDate = strip.dataset.return;
    var today = strip.dataset.today;
    var fares = {};
    fares[current] = parseInt(strip.dataset.currentFare, 10) || null;
    var DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

    function parse(iso) { var p = iso.split('-'); return new Date(Date.UTC(+p[0], +p[1] - 1, +p[2])); }
    function iso(d) { return d.toISOString().slice(0, 10); }
    function addDays(isoDate, n) { var d = parse(isoDate); d.setUTCDate(d.getUTCDate() + n); return iso(d); }
    function label(isoDate) { var d = parse(isoDate); return DAYS[d.getUTCDay()] + ', ' + MONTHS[d.getUTCMonth()] + ' ' + d.getUTCDate(); }
    function query(extra) {
      var params = new URLSearchParams();
      Object.keys(baseQuery).forEach(function (k) {
        var v = baseQuery[k];
        if (v !== null && typeof v === 'object') return;
        params.set(k, v);
      });
      Object.keys(extra).forEach(function (k) { params.set(k, extra[k]); });
      if (!returnDate) params.delete('return_date');
      return params.toString();
    }
    // A day is unavailable before today, or after the return date on a
    // return trip (the outbound can't leave after the guest comes back).
    function unavailable(isoDate) { return isoDate < today || (returnDate && isoDate > returnDate); }

    // Start the window three days before the searched date where possible,
    // so the guest sees both earlier and later options.
    var windowStart = addDays(current, -3);
    if (windowStart < today) windowStart = today;

    function cheapestShown() {
      var vals = Object.keys(fares).map(function (k) { return fares[k]; }).filter(function (v) { return v; });
      return vals.length > 1 ? Math.min.apply(null, vals) : null;
    }

    function render() {
      var lowest = cheapestShown();
      track.innerHTML = '';
      for (var i = 0; i < 7; i++) {
        var day = addDays(windowStart, i);
        var cell = document.createElement('a');
        cell.className = 'frx-date' + (day === current ? ' active' : '') + (unavailable(day) ? ' disabled' : '');
        cell.href = day === current ? '#' : searchUrl + '?' + query({ depart_date: day });
        if (day === current) cell.setAttribute('aria-current', 'date');
        if (fares[day] && fares[day] === lowest) cell.classList.add('cheapest-day');

        var dayEl = document.createElement('span');
        dayEl.className = 'frx-date-day';
        dayEl.textContent = label(day);
        cell.appendChild(dayEl);

        var fareEl = document.createElement('button');
        fareEl.type = 'button';
        fareEl.dataset.day = day;
        if (fares[day]) {
          fareEl.className = 'frx-date-fare priced';
          fareEl.textContent = inr(fares[day]);
        } else if (fares[day] === 0) {
          fareEl.className = 'frx-date-fare muted';
          fareEl.textContent = 'No flights';
        } else if (unavailable(day)) {
          fareEl.className = 'frx-date-fare muted';
          fareEl.textContent = '—';
        } else {
          // The whole day is a link: tapping it lists that day's flights.
          fareEl.className = 'frx-date-fare view';
          fareEl.textContent = 'View flights';
          fareEl.tabIndex = -1;
        }
        cell.appendChild(fareEl);
        track.appendChild(cell);
      }
      prevBtn.disabled = windowStart <= today;
      // On a phone only ~3 days fit; keep the searched day in view.
      var active = track.querySelector('.frx-date.active');
      if (active && track.scrollWidth > track.clientWidth) {
        // Measured against the track itself (offsetLeft is relative to a
        // further-out parent, which left the searched day half cut off).
        var offset = active.getBoundingClientRect().left - track.getBoundingClientRect().left + track.scrollLeft;
        track.scrollLeft = offset - (track.clientWidth - active.offsetWidth) / 2;
      }
    }

    track.addEventListener('click', function (e) {
      var fareBtn = e.target.closest('.frx-date-fare');
      var cell = e.target.closest('.frx-date');
      if (cell && cell.classList.contains('active')) { e.preventDefault(); return; }
      if (cell && cell.classList.contains('disabled')) { e.preventDefault(); return; }
      if (!fareBtn || !fareBtn.classList.contains('fetch')) return; // otherwise the link opens that day
      // "Fetch Fare" prices the day without leaving the page.
      e.preventDefault();
      var day = fareBtn.dataset.day;
      fareBtn.classList.remove('fetch');
      fareBtn.classList.add('muted');
      fareBtn.textContent = 'Fetching…';
      fetch(fareUrl + '?' + query({ depart_date: day }), { headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.ok ? r.json() : { success: false }; })
        .then(function (data) {
          if (data.success) fares[day] = data.minPrice;
          else if (data.message === 'No flights') fares[day] = 0;
          render();
          if (!data.success && data.message !== 'No flights') {
            var again = track.querySelector('.frx-date-fare[data-day="' + day + '"]');
            if (again) again.textContent = 'Retry';
          }
        })
        .catch(function () {
          var again = track.querySelector('.frx-date-fare[data-day="' + day + '"]');
          if (again) { again.className = 'frx-date-fare fetch'; again.textContent = 'Retry'; }
        });
    });

    prevBtn.addEventListener('click', function () {
      windowStart = addDays(windowStart, -7);
      if (windowStart < today) windowStart = today;
      render();
    });
    nextBtn.addEventListener('click', function () {
      windowStart = addDays(windowStart, 7);
      render();
    });

    render();
  })();

  // Selection state — the per-row "Select & Continue" buttons submit the
  // form once every leg has a fare picked.
  var allRadios = Array.prototype.slice.call(document.querySelectorAll('.frx-radio'));
  var groupKeys = Array.from(new Set(allRadios.map(function (r) { return r.name; })));
  var frReviewForm = document.getElementById('frReviewForm');

  // ── Fare freshness (Search doc: priceIds valid for 15 minutes) ──────
  // After that, Review rejects the priceId — which a guest would otherwise
  // only discover as a misleading "sold out" error. Timed from when this
  // page's fares arrived; re-checked on a timer, whenever the tab becomes
  // visible again (background tabs pause timers), and on every attempt to
  // continue to Review.
  var PRICE_TTL_MS = 15 * 60 * 1000;
  window.frxPriceClock = { fetchedAt: Date.now() };
  var staleModal = document.getElementById('frxStale');
  var staleDismissed = false;
  function pricesStale() { return Date.now() - window.frxPriceClock.fetchedAt >= PRICE_TTL_MS; }
  function showStale() { if (staleModal) staleModal.hidden = false; }
  function checkStale() { if (!staleDismissed && pricesStale()) showStale(); }
  if (staleModal) {
    setInterval(checkStale, 30 * 1000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) checkStale(); });
    window.addEventListener('pageshow', checkStale);
    document.getElementById('frxStaleRefresh').addEventListener('click', function () { window.location.reload(); });
    document.getElementById('frxStaleDismiss').addEventListener('click', function () { staleDismissed = true; staleModal.hidden = true; });
    // Browsing on is fine; continuing to Review with an expired price isn't.
    frReviewForm.addEventListener('submit', function (e) {
      if (pricesStale()) { e.preventDefault(); showStale(); }
    });
  }
  var canSubmit = false;
  // Why Book is blocked right now (shown in the red bubble above Book).
  var frxBlockReason = '';

  // Red message above the Book button, like TripJack's, gone after 5 s.
  var frxBubbleTimer = null;
  function frxShowBlockBubble(message) {
    var bar = document.getElementById('frxRtBar');
    if (!bar || !message) return false;
    var bubble = document.getElementById('frxRtBubble');
    if (!bubble) {
      bubble = document.createElement('div');
      bubble.id = 'frxRtBubble';
      bubble.className = 'frx-rt-bubble';
      bubble.setAttribute('role', 'alert');
      bar.appendChild(bubble);
    }
    bubble.textContent = message;
    bubble.hidden = false;
    clearTimeout(frxBubbleTimer);
    frxBubbleTimer = setTimeout(function () { bubble.hidden = true; }, 5000);
    return true;
  }

  var specialReturnWarning = document.getElementById('frxSpecialReturnWarning');

  function updateSelection() {
    var specialFlags = [];
    var allSelected = groupKeys.every(function (name) {
      var checked = document.querySelector('input[name="' + name + '"]:checked');
      if (checked) specialFlags.push(checked.dataset.specialReturn === '1');
      return !!checked;
    });

    allRadios.forEach(function (r) {
      r.closest('.frx-opt-row').classList.toggle('selected', r.checked);
    });
    flightRows.forEach(function (row) {
      row.classList.toggle('has-selected', !!row.querySelector('.frx-radio:checked'));
      window.frxSyncMoreFares(row);
    });

    // Doc: "When fareIdentifier is SPECIAL_RETURN, both legs must be
    // SPECIAL_RETURN" — a mismatch (one leg Special Return, the other not)
    // is blocked here rather than left for TripJack's Review call to reject,
    // so the guest gets an explanation instead of a generic booking error.
    var mismatch = allSelected && specialFlags.length > 1 && specialFlags.some(function (f) { return f; }) && !specialFlags.every(function (f) { return f; });
    // Both legs Special Return but not a valid pair (normally prevented by
    // applySpecialReturnPairing below — this is the safety net).
    if (!mismatch && allSelected && groupKeys.length === 2 && specialFlags.every(function (f) { return f; })) {
      var picks = groupKeys.map(function (name) { return document.querySelector('input[name="' + name + '"]:checked'); });
      mismatch = !srPairs(picks[0], picks[1]);
    }
    specialReturnWarning.style.display = mismatch ? '' : 'none';

    // Like TripJack: each flight must leave at least 2 hours after the one
    // before it lands (round trip and multi-city lists, in order).
    var tooClose = false;
    if (allSelected && groupKeys.length > 1) {
      var rows = groupKeys.map(function (name) { return document.querySelector('input[name="' + name + '"]:checked').closest('.frx-flight'); });
      for (var i = 1; i < rows.length; i++) {
        var landed = Date.parse(rows[i - 1].dataset.arrival || '');
        var leaves = Date.parse(rows[i].dataset.departure || '');
        if (!isNaN(landed) && !isNaN(leaves) && leaves - landed < 2 * 60 * 60 * 1000) { tooClose = true; break; }
      }
    }

    var oneSpecial = mismatch && specialFlags.some(function (f) { return f; }) && !specialFlags.every(function (f) { return f; });
    var isMultiCity = !!document.querySelector('.frx-mc');
    frxBlockReason = mismatch
      ? (oneSpecial ? 'Both flights should be Special Return fares.' : 'These Special Return fares don’t go together. On the other flight, pick the fare marked “Pairs with your fare”.')
      : tooClose
        ? (isMultiCity ? 'Each flight must leave at least 2 hours after the previous flight lands.' : 'Your return flight must leave at least 2 hours after your onward flight lands.')
        : '';

    canSubmit = allSelected && !mismatch && !tooClose;
    if (window.frxRtSync) window.frxRtSync();
  }

  // ── Special Return pairing (domestic return, two legs) ─────────────
  // Confirmed live (BOM⇄DEL): Air India / H1 Special Return fares name
  // their one partner fare on the other leg — sri on one side appears in
  // the other's msri — and TripJack's Review rejects any other pair
  // ("All Segments Must be selected if Special Return fare"). IndiGo's
  // carry no ids and pair with any same-airline Special Return fare.
  function srIds(r) { return { sri: r.dataset.sri || '', msri: (r.dataset.msri || '').split(',').filter(Boolean) }; }
  function srPairs(a, b) {
    if (!a || !b) return false;
    var x = srIds(a), y = srIds(b);
    if (x.sri || y.sri) {
      return (!!x.sri && y.msri.indexOf(x.sri) > -1) || (!!y.sri && x.msri.indexOf(y.sri) > -1);
    }
    return !!a.dataset.airline && a.dataset.airline === b.dataset.airline;
  }

  var srLegs = groupKeys.length === 2 ? groupKeys : [];
  var srLegLabel = {};
  srLegs.forEach(function (name) {
    var key = name.replace(/^price_ids\[/, '').replace(/\]$/, '');
    srLegLabel[name] = key === 'RETURN' ? 'return' : 'onward';
  });

  // Restrict leg `name`'s Special Return fares to partners of `anchor` (a
  // checked Special Return radio on the other leg), or lift the restriction.
  function restrictLeg(name, anchor) {
    var partners = [];
    document.querySelectorAll('input.frx-radio[name="' + name + '"][data-special-return="1"]').forEach(function (r) {
      var row = r.closest('.frx-opt-row');
      var ok = !anchor || srPairs(anchor, r);
      var badge = row.querySelector('.frx-sr-badge');
      if (!badge) {
        badge = document.createElement('span');
        badge.className = 'frx-sr-badge';
        row.insertBefore(badge, row.querySelector('.frx-opt-price'));
      }
      // Dimmed, not disabled: the guest can still pick it, which then
      // clears the other leg's (no longer matching) pick instead.
      row.classList.toggle('frx-sr-blocked', !ok);
      row.classList.toggle('frx-sr-partner', !!anchor && ok);
      row.title = ok ? '' : 'Doesn’t pair with the Special Return fare selected on your ' + srLegLabel[anchor.name] + ' flight';
      badge.textContent = anchor && ok ? 'Pairs with your ' + srLegLabel[anchor.name] + ' fare' : '';
      if (!ok && r.checked) r.checked = false;
      if (anchor && ok) partners.push(r.closest('.frx-flight'));
    });
    // Bring the partner flight(s) to the top of that leg's list, so the
    // guest doesn't have to hunt through hundreds of flights for them.
    if (anchor && partners.length) {
      var list = partners[0].parentElement;
      partners.slice().reverse().forEach(function (row) { if (row.parentElement === list) list.insertBefore(row, list.firstChild); });
      if (typeof renderWindow === 'function') renderWindow();
    }
  }

  function applySpecialReturnPairing(changed) {
    if (srLegs.length !== 2 || !changed || srLegs.indexOf(changed.name) === -1) return;
    var other = srLegs[0] === changed.name ? srLegs[1] : srLegs[0];
    var anchor = changed.checked && changed.dataset.specialReturn === '1' ? changed : null;
    // The latest pick leads: the other leg is narrowed to its partners (an
    // existing pick there that doesn't pair is cleared), and the leg just
    // changed is left free so the guest can always change their mind.
    restrictLeg(other, anchor);
    restrictLeg(changed.name, null);
  }

  allRadios.forEach(function (r) {
    r.addEventListener('change', function () {
      applySpecialReturnPairing(r);
      updateSelection();
    });
  });
  updateSelection();

  // ── Multi-City tabs (domestic, one list per flight) ────────────────
  // Only the chosen flight's list is on screen; the tab bar and the picks
  // in the bottom bar both switch it.
  var mcTabs = Array.prototype.slice.call(document.querySelectorAll('.frx-mc-tab'));
  var mcLegs = mcTabs.map(function (t) { return t.dataset.leg; });
  function frxShowLeg(leg, scroll) {
    mcTabs.forEach(function (t) {
      var on = t.dataset.leg === leg;
      t.classList.toggle('active', on);
      t.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    document.querySelectorAll('.frx-mc .frx-group[data-leg]').forEach(function (s) { s.hidden = s.dataset.leg !== leg; });
    document.querySelectorAll('#frxRtBar .frx-rt-pick').forEach(function (p) { p.classList.toggle('active', p.dataset.leg === leg); });
    // "No fares match" is about the list on screen.
    var shown = document.querySelector('.frx-group-list[data-group="' + leg + '"] .frx-flight[data-match="1"]');
    document.getElementById('frxNoMatch').style.display = shown ? 'none' : 'block';
    renderWindow();
    if (scroll) document.getElementById('frxMcTabs').scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
  if (mcTabs.length) {
    mcTabs.forEach(function (t) { t.addEventListener('click', function () { frxShowLeg(t.dataset.leg, false); }); });
    frReviewForm.addEventListener('frx:filtered', function () {
      var active = mcTabs.find(function (t) { return t.classList.contains('active'); });
      if (active) frxShowLeg(active.dataset.leg, false);
    });
  }

  // Per-row "Select & Continue" — books the flight the guest is already
  // looking at instead of forcing a scroll to the shared bar at the very
  // bottom of a long results list. Oneway searches (the common case, one
  // group) submit immediately on click; Return/Multi-City searches (2+
  // groups) select this leg then smooth-scroll straight to the next leg
  // still needing a pick, so the guest never has to hunt for it manually.
  document.querySelectorAll('.frx-row-continue-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var flightRow = btn.closest('.frx-flight');
      var rowRadios = Array.prototype.slice.call(flightRow.querySelectorAll('.frx-radio'));
      var checked = rowRadios.find(function (r) { return r.checked; });
      if (!checked) {
        checked = rowRadios[0];
        checked.checked = true;
        checked.dispatchEvent(new Event('change'));
      }

      // Multi-City tabs: on to the next flight's tab; Book on the last one.
      if (mcTabs.length) {
        var at = mcLegs.indexOf(btn.dataset.group);
        if (at > -1 && at < mcLegs.length - 1) { frxShowLeg(mcLegs[at + 1], true); return; }
        document.getElementById('frxRtBook').click();
        return;
      }

      var nextGroup = groupKeys.find(function (name) {
        return name !== btn.dataset.group && !document.querySelector('input[name="' + name + '"]:checked');
      });

      if (!nextGroup) {
        if (canSubmit) {
          frReviewForm.requestSubmit();
          return;
        }
        // Flights too close together: nothing to pick elsewhere, just say why.
        if (frxBlockReason && frxBlockReason.indexOf('2 hours') > -1 && frxShowBlockBubble(frxBlockReason)) {
          return;
        }
        // An unmatched Special Return pair: take the guest to the other
        // flight's list, where the matching fare now sits at the top.
        nextGroup = groupKeys.find(function (name) { return name !== btn.dataset.group; });
        if (!nextGroup) {
          specialReturnWarning.scrollIntoView({ behavior: 'smooth', block: 'center' });
          return;
        }
      }

      var key = nextGroup.replace(/^price_ids\[/, '').replace(/\]$/, '');
      var target = document.getElementById('frxGroupTitle_' + key);
      if (target) {
        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        target.classList.remove('frx-group-title-nudge');
        void target.offsetWidth;
        target.classList.add('frx-group-title-nudge');
      }
    });
  });

  // ── Round-trip bottom bar (domestic return, side-by-side lists) ─────
  // Each column starts with its cheapest regular fare picked; the bar shows
  // both picks and their total, and Book submits once both are set. Prices
  // are for all travellers (the same marked-up totals as the cards).
  (function () {
    var bar = document.getElementById('frxRtBar');
    if (!bar) return;
    var picks = Array.prototype.slice.call(bar.querySelectorAll('.frx-rt-pick'));
    var totalEl = document.getElementById('frxRtTotal');
    var bookBtn = document.getElementById('frxRtBook');
    // Flight prices are whole rupees (see FlightMoney).
    var money = function (v) { return '₹' + Math.round(Number(v)).toLocaleString('en-IN'); };
    // Same fallback as the cards: airlines with no logo show their initials.
    picks.forEach(function (pick) {
      var img = pick.querySelector('img');
      img.addEventListener('error', function () {
        if (img.src.indexOf('ui-avatars.com') !== -1) { img.hidden = true; return; } // the fallback failed too
        img.src = 'https://ui-avatars.com/api/?name=' + encodeURIComponent(pick.dataset.airlineName || 'Airline') + '&background=1a1a1a&color=C9A84C&size=64';
      });
    });

    window.frxRtSync = function () {
      var total = 0, complete = true;
      picks.forEach(function (pick) {
        var r = document.querySelector('input[name="' + pick.dataset.group + '"]:checked');
        var img = pick.querySelector('img');
        if (!r) {
          complete = false;
          img.hidden = true;
          pick.querySelector('.frx-rt-pick-flight').textContent = 'Select a flight';
          pick.querySelector('.frx-rt-pick-times').textContent = '';
          pick.querySelector('.frx-rt-pick-price').textContent = '';
          return;
        }
        var row = r.closest('.frx-flight');
        var logo = row.querySelector('.frx-card-airline img');
        pick.dataset.airlineName = row.dataset.airlineName;
        if (logo) {
          var src = 'https://images.kiwi.com/airlines/64/' + row.dataset.airline + '.png';
          if (img.dataset.src !== src) { img.dataset.src = src; img.src = src; }
          img.hidden = false;
        }
        pick.querySelector('.frx-rt-pick-flight').textContent = row.dataset.airlineName + ' · ' + row.dataset.flightLabel;
        pick.querySelector('.frx-rt-pick-times').textContent = row.dataset.times;
        pick.querySelector('.frx-rt-pick-price').textContent = money(r.dataset.amount);
        total += parseFloat(r.dataset.amount) || 0;
      });
      totalEl.textContent = complete ? money(total) : '—';
      bookBtn.classList.toggle('frx-rt-book-wait', !canSubmit);
    };

    // Phones: Outbound | Return tabs show one list at a time.
    var rtTabs = Array.prototype.slice.call(document.querySelectorAll('.frx-rt-tab'));
    var narrow = window.matchMedia('(max-width: 900px)');
    var rtShow = function (leg, scroll) {
      rtTabs.forEach(function (t) { var on = t.dataset.leg === leg; t.classList.toggle('active', on); t.setAttribute('aria-selected', on ? 'true' : 'false'); });
      document.querySelectorAll('.frx-rt-grid > .frx-group').forEach(function (g) { g.classList.toggle('frx-rt-off', g.dataset.leg !== leg); });
      picks.forEach(function (p) { p.classList.toggle('active', p.dataset.leg === leg); });
      var tabs = document.querySelector('.frx-rt-tabs');
      if (scroll && tabs && tabs.getBoundingClientRect().top < 0) tabs.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };
    if (rtTabs.length) {
      rtShow(rtTabs[0].dataset.leg, false);
      rtTabs.forEach(function (t) { t.addEventListener('click', function () { rtShow(t.dataset.leg, true); }); });
      // Choosing an outbound flight (a real tap, not the cheapest pre-pick) moves on to Return.
      var firstGroup = picks[0] && picks[0].dataset.group;
      document.addEventListener('change', function (e) {
        if (!narrow.matches || !e.isTrusted || !e.target.name || e.target.name !== firstGroup || !rtTabs[1]) return;
        setTimeout(function () { rtShow(rtTabs[1].dataset.leg, true); }, 450);
      });
    }

    // A pick in the bar jumps to its list, to change it.
    picks.forEach(function (pick) {
      pick.addEventListener('click', function () {
        if (mcTabs.length) { frxShowLeg(pick.dataset.leg, true); return; }
        if (rtTabs.length && narrow.matches) { rtShow(pick.dataset.leg, true); return; }
        var title = document.getElementById(pick.dataset.title);
        if (title) title.scrollIntoView({ behavior: 'smooth', block: 'start' });
      });
    });

    bookBtn.addEventListener('click', function () {
      if (canSubmit) { frReviewForm.requestSubmit(); return; }
      var missing = picks.find(function (p) { return !document.querySelector('input[name="' + p.dataset.group + '"]:checked'); });
      if (missing) { missing.click(); return; }
      // Special Return mismatch or flights too close together: say why.
      frxShowBlockBubble(frxBlockReason);
    });

    // Cheapest regular fare in each list, picked up front (a Special Return
    // fare only books as a matched pair, so it's left to the guest).
    picks.forEach(function (pick) {
      if (document.querySelector('input[name="' + pick.dataset.group + '"]:checked')) return;
      var best = null;
      document.querySelectorAll('input[name="' + pick.dataset.group + '"]').forEach(function (r) {
        if (r.dataset.specialReturn === '1') return;
        if (!best || parseFloat(r.dataset.amount) < parseFloat(best.dataset.amount)) best = r;
      });
      if (best) { best.checked = true; best.dispatchEvent(new Event('change')); }
    });
    window.frxRtSync();

    // Multi-City: room under the list for the bar, however many rows it wraps to.
    if (mcTabs.length) {
      var padForBar = function () { frReviewForm.style.setProperty('--frx-bar-h', (bar.offsetHeight + 20) + 'px'); };
      window.addEventListener('resize', padForBar);
      padForBar();
      frxShowLeg(mcLegs[0], false);
    }
  })();

  // Expandable "View Details" panel (Flight Details / Fare Details / Fare
  // Rules tabs) — Fare Rules is lazy-loaded per row on first open, not
  // pre-fetched for every result (see FlightController::fareRuleAjax()).
  var flightData = {};
  try { flightData = JSON.parse(document.getElementById('frxFlightData').textContent) || {}; } catch (e) {}

  function esc(s) {
    return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  // Builds a flight's "View Details" panel (Flight Details / Fare Details /
  // Fare Rules tabs) from frxFlightData the first time it's opened.
  function buildDetails(details) {
    var d = flightData[details.id];
    if (!d) return;
    // p = [time, "DEL, Delhi", airport name, terminal]
    function point(p, right) {
      return '<div class="frx-fd-point' + (right ? ' frx-fd-point-right' : '') + '">'
        + '<div class="frx-fd-time">' + esc(p[0]) + '</div>'
        + '<div class="frx-fd-city">' + esc(p[1]) + '</div>'
        + '<div class="frx-fd-airport">' + esc(p[2]) + '</div>'
        + (p[3] ? '<div class="frx-fd-terminal">' + esc(p[3]) + '</div>' : '')
        + '</div>';
    }
    var first = true;
    // One flight of a leg: airline block | departure | duration | arrival.
    function segRow(s) {
      var html = '<div class="frx-fd-seg">'
        + '<div class="frx-fd-airline">'
        + '<img src="https://images.kiwi.com/airlines/64/' + encodeURIComponent(s.code) + '.png" width="30" height="30" loading="lazy" alt="" onerror="this.style.visibility=\'hidden\'">'
        + '<div><div class="frx-fd-airline-name">' + esc(s.airline) + '</div>'
        + '<div class="frx-fd-flightno">' + esc(s.flightNo)
        + (s.aircraft ? ' <span class="frx-fd-aircraft"><i class="fa-solid fa-plane"></i> ' + esc(s.aircraft) + '</span>' : '') + '</div>'
        + (d.fare ? '<div class="frx-fd-fare">' + esc(d.fare) + '</div>' : '')
        + '<div class="frx-fd-cb">' + esc(d.cb || '')
        + (first && d.seats ? ' <span class="frx-fd-seats">' + esc(d.seats) + '</span>' : '') + '</div>'
        + '</div></div>'
        + point(s.dep)
        + '<div class="frx-fd-mid"><div class="frx-fd-duration">' + esc(s.duration) + '</div><div class="frx-fd-line"><i class="fa-solid fa-plane"></i></div></div>'
        + point(s.arr, true)
        + '</div>';
      first = false;
      if (s.layover) html += '<div class="frx-fd-layover"><i class="fa-regular fa-clock"></i> ' + esc(s.layover) + '</div>';
      return html;
    }
    details.innerHTML =
      '<div class="frx-tabs">'
      + '<button type="button" class="frx-tab active" data-tab="flight">Flight Details</button>'
      + '<button type="button" class="frx-tab" data-tab="fare">Fare Details</button>'
      + '<button type="button" class="frx-tab" data-tab="rules" data-price-id="' + esc(d.rulesId) + '">Fare Rules</button>'
      + '</div>'
      + '<div class="frx-tab-panel active" data-panel="flight">'
      // legs[i] = {label, title, date, duration, segs: [...]}
      + d.legs.map(function (l) {
        return '<div class="frx-fd-leg">'
          + '<div class="frx-fd-head"><div>'
          + (l.label ? '<span class="frx-fd-label">' + esc(l.label) + '</span>' : '')
          + '<strong>' + esc(l.title) + '</strong>' + (l.date ? ' <span class="frx-fd-date">· ' + esc(l.date) + '</span>' : '')
          + '</div><div class="frx-fd-total"><i class="fa-regular fa-clock"></i> ' + esc(l.duration) + '</div></div>'
          + l.segs.map(segRow).join('')
          + '</div>';
      }).join('')
      + '<p class="frx-fd-baggage-title">Baggage Information</p>'
      + '<table class="frx-fare-table"><thead><tr><th>Pax Type</th><th>Check In</th><th>Cabin</th></tr></thead><tbody>'
      + d.bags.map(function (b) { return '<tr><td>' + esc(b[0]) + '</td><td>' + esc(b[1]) + '</td><td>' + esc(b[2]) + '</td></tr>'; }).join('')
      + '</tbody></table></div>'
      + '<div class="frx-tab-panel" data-panel="fare">'
      + '<table class="frx-fare-table"><thead><tr><th>Fare Type</th><th>Base Fare</th><th>Taxes &amp; Fees</th><th>Total</th></tr></thead><tbody>'
      + d.fares.map(function (f) { return '<tr class="total-row"><td>' + esc(f[0]) + '</td><td>&#8377;' + esc(f[1]) + '</td><td>&#8377;' + esc(f[2]) + '</td><td>&#8377;' + esc(f[3]) + '</td></tr>'; }).join('')
      + '</tbody></table>'
      + '<p class="frx-detail-line" style="border:none;margin-top:8px;"><span></span><span style="color:var(--white-30);font-size:11px;">For all travellers. Taxes, service fee and any applicable charges are included in Total.</span></p>'
      + '</div>'
      + '<div class="frx-tab-panel" data-panel="rules"><div class="frx-rules-content"><p class="frx-rules-loading">Click to load cancellation &amp; date-change fees…</p></div></div>';
    bindDetailTabs(details);
  }

  // [data-target] only — the Compare button shares this class but isn't a
  // details toggle.
  document.querySelectorAll('.frx-details-toggle[data-target]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var panel = document.getElementById(btn.dataset.target);
      if (!panel.firstChild) buildDetails(panel);
      var open = panel.classList.toggle('open');
      btn.classList.toggle('open', open);
      btn.firstChild.textContent = open ? 'Hide Details ' : 'View Details ';
      if (open) requestAnimationFrame(function () { revealDetails(panel); });
    });
  });

  // Bring opened details into view. Round trip: each column scrolls on its
  // own, so scroll that column (the page stays put). Otherwise the page
  // scrolls, stopping below the pinned search and sort bars (scroll-margin-top).
  function revealDetails(panel) {
    var behavior = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
    var column = panel.closest('.frx-leg-scroll');
    if (column && column.scrollHeight > column.clientHeight + 1 && getComputedStyle(column).overflowY !== 'visible') {
      var top = column.scrollTop + panel.getBoundingClientRect().top - column.getBoundingClientRect().top - 12;
      column.scrollTo({ top: Math.max(0, top), behavior: behavior });
      return;
    }
    panel.scrollIntoView({ block: 'start', behavior: behavior });
  }

  function bindDetailTabs(details) {
    var tabs = details.querySelectorAll('.frx-tab');
    var panels = details.querySelectorAll('.frx-tab-panel');

    tabs.forEach(function (tab) {
      tab.addEventListener('click', function () {
        tabs.forEach(function (t) { t.classList.remove('active'); });
        panels.forEach(function (p) { p.classList.remove('active'); });
        tab.classList.add('active');
        details.querySelector('.frx-tab-panel[data-panel="' + tab.dataset.tab + '"]').classList.add('active');

        if (tab.dataset.tab === 'rules' && !tab.dataset.loaded) {
          tab.dataset.loaded = '1';
          var contentEl = details.querySelector('.frx-tab-panel[data-panel="rules"] .frx-rules-content');
          fetch(window.flightResultsPage.fareRuleUrl + '?price_id=' + encodeURIComponent(tab.dataset.priceId))
            .then(function (r) { return r.json(); })
            .then(function (data) {
              if (!data.success || !data.fareRule) {
                contentEl.innerHTML = '<p class="frx-rules-empty">' + (data.message || 'No fare rules available for this fare.') + '</p>';
                return;
              }

              // One column per policy type (fixed order matching TripJack's
              // own reference layout), one row per unique time band found
              // across those policies — a policy with no band covering a
              // given row shows "—" rather than a blank cell.
              var POLICY_COLUMNS = [
                { key: 'CANCELLATION', label: 'Cancellation Fee' },
                { key: 'DATECHANGE', label: 'Date Change Fee' },
                { key: 'NO_SHOW', label: 'No Show Fee (Post Departure)' },
                { key: 'SEAT_CHARGEABLE', label: 'Seat Chargeable Fee' },
              ];

              function fmtBound(h) {
                h = parseInt(h, 10);
                if (isNaN(h)) return '';
                return h < 24 ? (h + ' hrs') : (Math.round(h / 24) + ' days');
              }

              // TripJack's raw policyInfo text uses a literal "__nls__" token
              // as a line-break placeholder — never render it as-is.
              function cleanPolicyInfo(text) {
                return (text || '').replace(/__nls__/g, ' ').replace(/\s+/g, ' ').trim();
              }

              function cellContent(band) {
                if (!band) return '<span style="color:var(--white-30)">—</span>';
                if (band.amount !== undefined) {
                  var amt = Math.round((band.amount || 0) + (band.additionalFee || 0));
                  var html = 'INR ' + amt.toLocaleString('en-IN');
                  var info = cleanPolicyInfo(band.policyInfo);
                  if (info) html += '<br><span style="color:var(--white-30);font-size:10.5px;">' + info + '</span>';
                  return html;
                }
                return cleanPolicyInfo(band.policyInfo) || '<span style="color:var(--white-30)">—</span>';
              }

              var PP_LABELS = { BEFORE_DEPARTURE: 'Before departure', AFTER_DEPARTURE: 'After departure', DEFAULT: 'Any time' };
              var PP_ORDER = { BEFORE_DEPARTURE: 0, AFTER_DEPARTURE: 1, DEFAULT: 2 };
              function bandKey(b) {
                if (!b) return null;
                if (b.st !== undefined && b.et !== undefined) return 't:' + b.st + '-' + b.et;
                if (b.pp) return 'p:' + b.pp;
                return null;
              }
              function bandRank(b) {
                return b.st !== undefined ? parseInt(b.st, 10) : 100000 + (PP_ORDER[b.pp] !== undefined ? PP_ORDER[b.pp] : 9);
              }
              function bandLabel(b) {
                return b.st !== undefined ? fmtBound(b.st) + ' to ' + fmtBound(b.et) : (PP_LABELS[b.pp] || String(b.pp).replace(/_/g, ' ').toLowerCase());
              }
              function escHtml(s) { return String(s).replace(/[&<>"']/g, function (ch) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]; }); }
              function miscText(m) {
                if (!m) return '';
                var parts = typeof m === 'string' ? [m] : (Array.isArray(m) ? m : Object.keys(m).map(function (k) { return m[k]; }));
                return parts.filter(function (p) { return typeof p === 'string' && p.trim(); })
                  .map(function (p) { return '<p>' + escHtml(cleanPolicyInfo(p)) + '</p>'; }).join('');
              }

              var html = '';
              Object.keys(data.fareRule).forEach(function (segKey) {
                html += '<div class="frx-rules-segment">' + segKey + '</div>';
                html += '<p class="frx-rules-hint">* Charges shown per time frame from first scheduled flight departure.</p>';

                var rule = data.fareRule[segKey] || {};
                var tfr = rule.tfr || {};
                var presentCols = POLICY_COLUMNS.filter(function (c) { return tfr[c.key] && tfr[c.key].length; });
                if (!presentCols.length) {
                  // Doc: with no mini-rule from the airline, a plain-text
                  // ("Cat 16") rule comes back under miscInfo instead.
                  var misc = miscText(rule.miscInfo);
                  html += misc
                    ? '<div class="frx-rules-misc">' + misc + '</div>'
                    : '<p class="frx-rules-empty">No time-banded policy available for this segment.</p>';
                  return;
                }

                // A band is either time-based (st/et, hours before
                // departure) or a policy period (pp) — never both, per the doc.
                var bandKeys = [];
                var bandMap = {};
                presentCols.forEach(function (c) {
                  tfr[c.key].forEach(function (b) {
                    var k = bandKey(b);
                    if (k && !bandMap[k]) { bandMap[k] = b; bandKeys.push(k); }
                  });
                });
                bandKeys.sort(function (a, b) { return bandRank(bandMap[a]) - bandRank(bandMap[b]); });

                html += '<table class="frx-rules-table"><thead><tr><th>Time Frame</th>';
                presentCols.forEach(function (c) { html += '<th>' + c.label + '</th>'; });
                html += '</tr></thead><tbody>';
                bandKeys.forEach(function (k) {
                  html += '<tr><td>' + bandLabel(bandMap[k]) + '</td>';
                  presentCols.forEach(function (c) {
                    var match = (tfr[c.key] || []).filter(function (x) { return bandKey(x) === k; })[0];
                    html += '<td>' + cellContent(match) + '</td>';
                  });
                  html += '</tr>';
                });
                html += '</tbody></table>';
              });

              html += '<div class="frx-rules-notes">'
                + '<p>The airline fee is indicative, which will depend upon the time of cancellation / re-issue as per the airline fare rules.</p>'
                + '<p>Mentioned fees are Per Pax Per Sector.</p>'
                + '<p>Apart from airline charges, GST + RAF + applicable charges if any, will be charged.</p>'
                + '</div>';

              contentEl.innerHTML = html || '<p class="frx-rules-empty">No fare rules available.</p>';
            })
            .catch(function () {
              contentEl.innerHTML = '<p class="frx-rules-empty">Couldn\'t load fare rules right now.</p>';
            });
        }
      });
    });
  }

  // Compare Fares modal — built entirely from data already on the page
  // (data-compare JSON on the button) except Cancellation/Date Change fees,
  // which are lazily fetched per option (same on-demand Fare Rule endpoint
  // as the "Fare Rules" tab) only when a guest actually opens Compare for
  // that specific flight, not pre-fetched for every option of every flight.
  var compareOverlay = document.getElementById('frxCompareOverlay');
  var compareTable = document.getElementById('frxCompareTable');
  var compareScrollTrack = document.getElementById('frxCompareScrollTrack');
  var compareFade = document.getElementById('frxCompareFade');
  var compareHint = document.getElementById('frxCompareHint');

  // Surfaces that there ARE more fare columns off-screen (an animated arrow
  // + hint text), since the browser's native scrollbar alone is too easy to
  // miss — hides itself once the guest has scrolled to the last column.
  function updateCompareScrollHint() {
    var hasOverflow = compareScrollTrack.scrollWidth > compareScrollTrack.clientWidth + 4;
    compareHint.style.display = hasOverflow ? '' : 'none';
    var atEnd = compareScrollTrack.scrollLeft + compareScrollTrack.clientWidth >= compareScrollTrack.scrollWidth - 4;
    compareFade.classList.toggle('visible', hasOverflow && !atEnd);
  }
  compareScrollTrack.addEventListener('scroll', updateCompareScrollHint);
  window.addEventListener('resize', updateCompareScrollHint);

  function closeCompare() { compareOverlay.classList.remove('open'); }
  document.getElementById('frxCompareClose').addEventListener('click', closeCompare);
  compareOverlay.addEventListener('click', function (e) { if (e.target === compareOverlay) closeCompare(); });

  // Cell content is built as a flat left-to-right, top-to-bottom sequence —
  // CSS Grid auto-places it into a matrix from `grid-template-columns`, so
  // there's no table/colspan bookkeeping to get out of sync, and no column
  // can blow out in width just because one cell's text is long (each cell
  // wraps/clamps independently instead of forcing nowrap on the whole row).
  function cmpLabelCell(label, sub) {
    return '<div class="frx-cmp-cell frx-cmp-label">' + label + (sub ? '<small>' + sub + '</small>' : '') + '</div>';
  }

  document.querySelectorAll('.frx-compare-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      // Rebuilt from the same frxFlightData block as the details panel:
      // fares[i] = [label, base, taxes, total, id, fareIdentifier, price, refundable, checkin, cabin, name].
      var options = ((flightData[btn.dataset.row] || {}).fares || []).map(function (f) {
        return { id: f[4], fareIdentifier: f[5], fareName: f[10] || String(f[5]).replace(/_/g, ' '), price: f[6], refundable: f[7], baggageCheckin: f[8], baggageCabin: f[9] };
      });
      if (!options.length) return;
      var groupName = btn.dataset.group;
      var cheapest = Math.min.apply(null, options.map(function (o) { return o.price; }));
      var n = options.length;

      document.getElementById('frxCompareSub').textContent = n + ' fare option' + (n === 1 ? '' : 's') + ' available for this flight';

      // Phones: the table doesn't fit, so Compare is a bottom sheet with one
      // row per fare (price + key facts); tapping a row opens its details
      // and Select button. Desktop keeps the table below.
      var mobile = window.matchMedia('(max-width: 640px)').matches;
      compareOverlay.classList.toggle('frx-cmp-mobile', mobile);
      if (mobile) {
        buildCompareList(options, groupName, cheapest);
      } else {
        buildCompareGrid(options, groupName, cheapest);
      }

      compareTable.querySelectorAll('.frx-compare-book').forEach(function (bookBtn) {
        bookBtn.addEventListener('click', function () {
          var radio = document.querySelector('input[name="price_ids[' + bookBtn.dataset.group + ']"][value="' + bookBtn.dataset.priceId + '"]');
          if (radio) {
            radio.checked = true;
            radio.dispatchEvent(new Event('change'));
            radio.closest('.frx-flight').scrollIntoView({ behavior: 'smooth', block: 'center' });
          }
          closeCompare();
        });
      });

      compareOverlay.classList.add('open');
      if (mobile) {
        compareHint.style.display = 'none';
        compareFade.classList.remove('visible');
      } else {
        updateCompareScrollHint();
      }
      loadCompareRules(options);
    });
  });

  // Phones: one expandable row per fare (see the click handler above).
  function buildCompareList(options, groupName, cheapest) {
    compareTable.className = 'frx-cmpl';
    compareTable.style.gridTemplateColumns = compareTable.style.minWidth = '';
    var money = function (v) { return Math.round(v).toLocaleString('en-IN'); };
    // Open the fare already picked on the card, else the first (cheapest).
    var checked = document.querySelector('input[name="price_ids[' + groupName + ']"]:checked');
    var openIdx = Math.max(0, options.findIndex(function (o) { return checked && String(o.id) === checked.value; }));
    var row = function (label, value, id) {
      return '<div class="frx-cmpl-row"><span class="frx-cmpl-lbl">' + label + '</span><span class="frx-cmpl-val"' + (id ? ' id="' + id + '"' : '') + '>' + value + '</span></div>';
    };
    compareTable.innerHTML = options.map(function (opt, i) {
      var best = opt.price === cheapest, open = i === openIdx;
      var perks = [opt.refundable ? 'Refundable' : 'Non-refundable', opt.baggageCheckin ? opt.baggageCheckin + ' check-in' : null].filter(Boolean).join(' · ');
      return '<div class="frx-cmpl-item' + (open ? ' open' : '') + '">'
        + '<button type="button" class="frx-cmpl-head" aria-expanded="' + open + '" aria-controls="frxCmpl_' + i + '">'
        + '<span class="frx-cmpl-radio" aria-hidden="true"></span>'
        + '<span class="frx-cmpl-main"><span class="frx-cmpl-name">' + esc(opt.fareName) + (best ? ' <span class="frx-cmp-badge">Cheapest</span>' : '') + '</span>'
        + '<span class="frx-cmpl-perks' + (opt.refundable ? ' yes' : '') + '">' + esc(perks) + '</span></span>'
        + '<span class="frx-cmpl-price"><b>&#8377;' + money(opt.price) + '</b><small>' + (best ? 'total' : '+&#8377;' + money(opt.price - cheapest)) + '</small></span>'
        + '<svg class="frx-cmpl-chev" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>'
        + '</button>'
        + '<div class="frx-cmpl-body" id="frxCmpl_' + i + '">'
        + row('Baggage', esc(opt.baggageCheckin || '—') + ' / ' + esc(opt.baggageCabin || '—') + ' cabin')
        + row('Cancellation fee', '<span class="frx-compare-loading">Loading…</span>', 'frxCmpCancel_' + i)
        + row('Date change fee', '<span class="frx-compare-loading">Loading…</span>', 'frxCmpDate_' + i)
        + row('Seats', 'Chargeable')
        + row('Meals', 'Available at booking')
        + '<button type="button" class="frx-compare-book" data-group="' + groupName + '" data-price-id="' + opt.id + '">Select ' + esc(opt.fareName) + ' &middot; &#8377;' + money(opt.price) + '</button>'
        + '</div></div>';
    }).join('');
  }

  // One fare open at a time.
  compareTable.addEventListener('click', function (e) {
    var head = e.target.closest('.frx-cmpl-head');
    if (!head) return;
    var item = head.parentNode;
    var opening = !item.classList.contains('open');
    compareTable.querySelectorAll('.frx-cmpl-item.open').forEach(function (it) {
      it.classList.remove('open');
      it.querySelector('.frx-cmpl-head').setAttribute('aria-expanded', 'false');
    });
    if (opening) {
      item.classList.add('open');
      head.setAttribute('aria-expanded', 'true');
      item.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }
  });

  // Desktop: the comparison table.
  function buildCompareGrid(options, groupName, cheapest) {
      var n = options.length;
      compareTable.className = 'frx-compare-grid';
      // Fill the modal when there are few fares, but never let a column grow
      // past its share just because it holds a long policy sentence; with
      // many fares, the min-width forces a sideways scroll instead of cramming.
      compareTable.style.gridTemplateColumns = '150px repeat(' + n + ', minmax(0, 1fr))';
      compareTable.style.minWidth = (150 + n * 190) + 'px';

      var cells = [];
      cells.push(cmpLabelCell('Fares'));
      options.forEach(function (opt) {
        var isBest = opt.price === cheapest;
        cells.push(
          '<div class="frx-cmp-cell frx-cmp-head' + (isBest ? ' best' : '') + '">'
          + '<div class="frx-cmp-fareid">' + esc(opt.fareName) + '</div>'
          + (isBest ? '<span class="frx-cmp-badge">Cheapest</span>' : '')
          + '</div>'
        );
      });

      cells.push(cmpLabelCell('Price'));
      options.forEach(function (opt) {
        cells.push('<div class="frx-cmp-cell frx-cmp-value"><span class="frx-cmp-price">&#8377;' + Math.round(opt.price).toLocaleString('en-IN') + '</span></div>');
      });

      cells.push(cmpLabelCell('Baggage', 'Check-in / Cabin'));
      options.forEach(function (opt) {
        cells.push('<div class="frx-cmp-cell frx-cmp-value">' + (opt.baggageCheckin || '—') + ' / ' + (opt.baggageCabin || '—') + '</div>');
      });

      cells.push(cmpLabelCell('Cancellation Fee'));
      options.forEach(function (opt, i) {
        cells.push('<div class="frx-cmp-cell frx-cmp-value" id="frxCmpCancel_' + i + '"><span class="frx-compare-loading">Loading…</span></div>');
      });

      cells.push(cmpLabelCell('Date Change Fee'));
      options.forEach(function (opt, i) {
        cells.push('<div class="frx-cmp-cell frx-cmp-value" id="frxCmpDate_' + i + '"><span class="frx-compare-loading">Loading…</span></div>');
      });

      cells.push(cmpLabelCell('Seat Charge'));
      options.forEach(function () {
        cells.push('<div class="frx-cmp-cell frx-cmp-value">Chargeable</div>');
      });

      cells.push(cmpLabelCell('Meals'));
      options.forEach(function () {
        cells.push('<div class="frx-cmp-cell frx-cmp-value">Available at booking</div>');
      });

      cells.push(cmpLabelCell(''));
      options.forEach(function (opt) {
        cells.push('<div class="frx-cmp-cell frx-cmp-value frx-cmp-book-cell"><button type="button" class="frx-compare-book" data-group="' + groupName + '" data-price-id="' + opt.id + '">Select This Fare</button></div>');
      });

      compareTable.innerHTML = cells.join('');
  }

  // Cancellation / date change fees, fetched per fare when Compare opens
  // (cells frxCmpCancel_i / frxCmpDate_i, in the table or the phone list).
  function loadCompareRules(options) {
      options.forEach(function (opt, i) {
        fetch(window.flightResultsPage.fareRuleUrl + '?price_id=' + encodeURIComponent(opt.id))
          .then(function (r) { return r.json(); })
          .then(function (data) {
            var cancelCell = document.getElementById('frxCmpCancel_' + i);
            var dateCell = document.getElementById('frxCmpDate_' + i);
            if (!data.success || !data.fareRule) {
              if (cancelCell) cancelCell.innerHTML = '—';
              if (dateCell) dateCell.innerHTML = '—';
              return;
            }
            var segKey = Object.keys(data.fareRule)[0];
            var tfr = (segKey && data.fareRule[segKey].tfr) || {};

            // TripJack's raw policyInfo text uses a literal "__nls__" token as
            // a line-break placeholder — clean it up before ever showing it.
            function cleanPolicyText(text) {
              return (text || '').replace(/__nls__/g, ' ').replace(/\s+/g, ' ').trim();
            }

            function firstBandCell(policyKey, cellId) {
              var bands = tfr[policyKey];
              if (!bands || !bands.length) return '—';
              var b = bands[0];
              if (b.amount === undefined) {
                var note = cleanPolicyText(b.policyInfo);
                if (!note) return '—';
                // TripJack appends a generic "Please Note: …" disclaimer to the
                // actual policy — show the policy itself as the headline and
                // tuck the disclaimer behind "See more".
                var split = note.search(/please note/i);
                var main = split > 0 ? note.slice(0, split).trim() : note;
                var extra = split > 0 ? note.slice(split).trim() : '';
                var html = '<span class="frx-cmp-policy">' + main + '</span>';
                if (extra) {
                  html += '<span class="frx-cmp-note" hidden>' + extra + '</span>'
                    + '<button type="button" class="frx-cmp-more">See more</button>';
                }
                return html;
              }
              var amt = Math.round((b.amount || 0) + (b.additionalFee || 0));
              var html = 'INR ' + amt.toLocaleString('en-IN') + (bands.length > 1 ? ' onwards' : '');
              if (b.policyInfo) html += '<span class="frx-cmp-subnote">' + cleanPolicyText(b.policyInfo) + '</span>';
              return html;
            }

            if (cancelCell) cancelCell.innerHTML = firstBandCell('CANCELLATION', 'frxCmpCancel_' + i);
            if (dateCell) dateCell.innerHTML = firstBandCell('DATECHANGE', 'frxCmpDate_' + i);
            [cancelCell, dateCell].forEach(function (cell) {
              if (!cell) return;
              var moreBtn = cell.querySelector('.frx-cmp-more');
              if (moreBtn) {
                moreBtn.addEventListener('click', function () {
                  var note = cell.querySelector('.frx-cmp-note');
                  note.hidden = !note.hidden;
                  moreBtn.textContent = note.hidden ? 'See more' : 'See less';
                });
              }
            });
          })
          .catch(function () {
            var cancelCell = document.getElementById('frxCmpCancel_' + i);
            var dateCell = document.getElementById('frxCmpDate_' + i);
            if (cancelCell) cancelCell.innerHTML = '—';
            if (dateCell) dateCell.innerHTML = '—';
          });
      });
  }
})();
