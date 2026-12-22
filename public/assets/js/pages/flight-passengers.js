// Moved from resources/views/pages/flight-passengers.blade.php
(function () {
  var TRAVELLERS = window.flightPassengersPage.travellers;
  var SEAT_SEGMENTS = window.flightPassengersPage.seatSegments;
  var GROUPS = window.flightPassengersPage.groups;
  var SAVED = window.flightPassengersPage.saved;
  var OLD = window.flightPassengersPage.old;
  var PRICING = window.flightPassengersPage.pricing;
  var eligible = TRAVELLERS.filter(function (t) { return t.eligible; });

  // Flight prices are whole rupees everywhere.
  function money(v) { return '₹' + Math.round(v).toLocaleString('en-IN', { maximumFractionDigits: 0 }); }
  function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }

  // --- state: sel[kind][segId][paxIdx] = code ---
  var sel = { seats: {}, baggage: {}, meals: {}, fastforward: {} };
  Object.keys(sel).forEach(function (kind) {
    Object.keys(OLD || {}).forEach(function (i) {
      var picks = (OLD[i] || {})[kind] || {};
      Object.keys(picks).forEach(function (segId) {
        if (!picks[segId]) return;
        (sel[kind][segId] = sel[kind][segId] || {})[i] = picks[segId];
      });
    });
  });

  var seatPrice = {};
  SEAT_SEGMENTS.forEach(function (seg) {
    seatPrice[seg.id] = {};
    seg.seats.forEach(function (s) { if (!s.booked) seatPrice[seg.id][s.code] = s.amt; });
    // Drop restored picks that are no longer valid.
    Object.keys(sel.seats[seg.id] || {}).forEach(function (i) {
      if (!(sel.seats[seg.id][i] in seatPrice[seg.id])) delete sel.seats[seg.id][i];
    });
  });
  function optionOf(kind, segId, code) {
    var g = GROUPS[kind].find(function (g) { return g.id === segId; });
    return g ? g.options.find(function (o) { return o.code === code; }) : null;
  }

  function kindTotal(kind) {
    var total = 0;
    Object.keys(sel[kind]).forEach(function (segId) {
      Object.keys(sel[kind][segId]).forEach(function (i) {
        var code = sel[kind][segId][i];
        if (kind === 'seats') total += (seatPrice[segId] || {})[code] || 0;
        else { var o = optionOf(kind, segId, code); total += o ? o.amount : 0; }
      });
    });
    return total;
  }

  // Mirrors FlightPricingService::price() exactly, so the total shown here
  // is the amount charged.
  var MGMT = PRICING.managementFee + PRICING.managementFeeGst;
  function customerPrice(tf) {
    // A fixed ₹ amount for the booking, add-ons or not, already including its GST.
    var pre = tf + PRICING.markup;
    // Whole rupees, like the server.
    return Math.round(pre / (1 - PRICING.razorpayRate)) + MGMT;
  }

  var inputsBox = document.getElementById('flpAddonInputs');

  function refresh() {
    inputsBox.innerHTML = '';
    Object.keys(sel).forEach(function (kind) {
      Object.keys(sel[kind]).forEach(function (segId) {
        Object.keys(sel[kind][segId]).forEach(function (i) {
          var input = document.createElement('input');
          input.type = 'hidden';
          input.name = 'travellers[' + i + '][' + kind + '][' + segId + ']';
          input.value = sel[kind][segId][i];
          inputsBox.appendChild(input);
        });
      });
    });

    var totals = { seats: kindTotal('seats'), baggage: kindTotal('baggage'), meals: kindTotal('meals'), fastforward: kindTotal('fastforward') };
    var addons = totals.seats + totals.baggage + totals.meals + totals.fastforward;
    var tf = PRICING.tf + addons;
    var cust = customerPrice(tf);
    // Whole rupees that add up: base fare and add-ons rounded, taxes and
    // fees is whatever is left of the total.
    var base = Math.round(PRICING.tf - PRICING.taxes);
    document.getElementById('flpSumTaxes').textContent = money(cust - base - Math.round(addons));
    document.getElementById('flpSumTotal').textContent = money(cust);
    document.getElementById('flpSumAddonsRow').hidden = addons <= 0;
    document.getElementById('flpSumAddons').textContent = money(addons);
    var labels = { seats: 'Seats', baggage: 'Extra baggage', meals: 'Meals', fastforward: 'Other services' };
    document.getElementById('flpAddonBreakdown').innerHTML = Object.keys(totals).filter(function (k) { return totals[k] > 0; })
      .map(function (k) { return '<div><span>' + labels[k] + '</span><span>' + money(totals[k]) + '</span></div>'; }).join('');

    var seatTotalEl = document.getElementById('flpSeatTotal');
    if (seatTotalEl) seatTotalEl.textContent = money(totals.seats);
    document.querySelectorAll('.flp-addon[data-addon]').forEach(function (box) {
      box.querySelector('.flp-addon-total').textContent = money(totals[box.dataset.addon]);
    });
  }

  // --- seat picker ---
  if (SEAT_SEGMENTS.length) {
    var seatTabs = document.getElementById('flpSeatTabs');
    var seatGrid = document.getElementById('flpSeatGrid');
    var seatLegend = document.getElementById('flpSeatLegend');
    var seatPax = document.getElementById('flpSeatPax');
    var activeSeg = SEAT_SEGMENTS[0].id;
    var activePax = eligible.length ? eligible[0].idx : null;

    function bandsFor(seg) {
      var paid = Array.from(new Set(seg.seats.filter(function (s) { return s.amt > 0; }).map(function (s) { return s.amt; }))).sort(function (a, b) { return a - b; });
      var n = Math.min(4, paid.length);
      var bands = [];
      for (var b = 0; b < n; b++) {
        var slice = paid.slice(Math.floor(b * paid.length / n), Math.floor((b + 1) * paid.length / n));
        bands.push({ min: slice[0], max: slice[slice.length - 1] });
      }
      return bands;
    }
    function bandIndex(bands, amt) {
      if (amt <= 0) return 0;
      for (var b = 0; b < bands.length; b++) if (amt <= bands[b].max) return b + 1;
      return bands.length;
    }

    function renderSeats() {
      var seg = SEAT_SEGMENTS.find(function (s) { return s.id === activeSeg; });
      var picks = sel.seats[seg.id] || {};

      seatTabs.innerHTML = SEAT_SEGMENTS.map(function (s) {
        var count = Object.keys(sel.seats[s.id] || {}).length;
        return '<button type="button" class="flp-tab' + (s.id === activeSeg ? ' active' : '') + '" data-seg="' + s.id + '">' + esc(s.label) + '<small>' + count + '/' + eligible.length + (s.mandatory ? ' · required' : '') + '</small></button>';
      }).join('');

      var bands = bandsFor(seg);
      var legend = '<span><i class="flp-band-0"></i>Free</span>';
      bands.forEach(function (b, k) {
        legend += '<span><i class="flp-band-' + (k + 1) + '"></i>' + (b.min === b.max ? money(b.min) : money(b.min) + ' – ' + money(b.max)) + '</span>';
      });
      legend += '<span><i style="background:#2a2a2a"></i>Booked</span><span><i style="background:var(--gold)"></i>Selected</span><span><i style="background:transparent;border-top:2px solid #7fd6a0;border-radius:0;height:8px"></i>Extra legroom</span>';
      seatLegend.innerHTML = legend;

      var byPos = {};
      var usedCols = {};
      seg.seats.forEach(function (s) { byPos[s.r + '-' + s.c] = s; usedCols[s.c] = true; });
      var letters = {};
      seg.seats.forEach(function (s) { letters[s.c] = String(s.no).replace(/\d+/g, ''); });
      var paxByCode = {};
      Object.keys(picks).forEach(function (i) { paxByCode[picks[i]] = +i; });

      // Phones: 44 px seats, a size a finger hits reliably (the map scrolls sideways).
      var seatPx = window.matchMedia('(max-width: 560px)').matches ? 44 : 32;
      seatGrid.style.gridTemplateColumns = '22px repeat(' + seg.rows + ', ' + seatPx + 'px)';
      var html = '';
      for (var c = seg.cols; c >= 1; c--) {
        html += '<span class="flp-seat-letter">' + (usedCols[c] ? esc(letters[c]) : '') + '</span>';
        for (var r = 1; r <= seg.rows; r++) {
          if (!usedCols[c]) { html += '<span class="flp-seat-rownum">' + r + '</span>'; continue; }
          var s = byPos[r + '-' + c];
          if (!s) { html += '<span></span>'; continue; }
          var mine = paxByCode[s.code];
          var cls = 'flp-seat flp-band-' + bandIndex(bands, s.amt) + (s.legroom ? ' legroom' : '') + (mine !== undefined ? ' selected' : '');
          var tip = s.no + ' · ' + (s.amt > 0 ? money(s.amt) : 'Free') + (s.legroom ? ' · Extra legroom' : '') + (s.exit ? ' · Exit row' : '') + (s.window ? ' · Window' : '') + (s.aisle ? ' · Aisle' : '') + (s.booked ? ' · Booked' : '');
          var label = mine !== undefined ? (TRAVELLERS[mine].chip.split('-')[0][0] + TRAVELLERS[mine].chip.split('-')[1]) : (s.booked ? '✕' : esc(s.no));
          html += '<button type="button" class="' + cls + '" data-code="' + esc(s.code) + '" title="' + esc(tip) + '" aria-label="' + esc(tip) + '"' + (s.booked ? ' disabled' : '') + '>' + label + '</button>';
        }
      }
      seatGrid.innerHTML = html;

      seatPax.innerHTML = eligible.map(function (t) {
        var code = picks[t.idx];
        var amt = code ? seatPrice[seg.id][code] : 0;
        return '<button type="button" class="flp-paxchip' + (t.idx === activePax ? ' active' : '') + (code ? ' filled' : '') + '" data-pax="' + t.idx + '"><b>' + t.chip + '</b><span>' + (code ? esc(code) + ' · ' + (amt > 0 ? money(amt) : 'Free') : 'Select seat') + '</span></button>';
      }).join('');
    }

    seatTabs.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-seg]');
      if (!btn) return;
      activeSeg = btn.dataset.seg;
      activePax = eligible.length ? eligible[0].idx : null;
      renderSeats();
    });
    seatPax.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-pax]');
      if (!btn) return;
      activePax = +btn.dataset.pax;
      renderSeats();
    });
    seatGrid.addEventListener('click', function (e) {
      var btn = e.target.closest('.flp-seat');
      if (!btn || btn.disabled || activePax === null) return;
      var picks = sel.seats[activeSeg] = sel.seats[activeSeg] || {};
      var code = btn.dataset.code;
      var holder = Object.keys(picks).find(function (i) { return picks[i] === code; });
      if (holder !== undefined && +holder !== activePax) { activePax = +holder; renderSeats(); return; }
      if (picks[activePax] === code) {
        delete picks[activePax];
      } else {
        picks[activePax] = code;
        var next = eligible.find(function (t) { return !picks[t.idx]; });
        if (next) activePax = next.idx;
      }
      renderSeats();
      refresh();
    });
    renderSeats();

    // Seat map scroller: arrows, edge fades, and drag-to-scroll with a mouse
    // (a small drag never counts as a seat click).
    var seatShell = document.getElementById('flpSeatShell');
    var seatWrap = document.getElementById('flpSeatWrap');
    var seatPrev = document.getElementById('flpSeatPrev');
    var seatNext = document.getElementById('flpSeatNext');
    if (seatShell && seatWrap) {
      var syncEdges = function () {
        var max = seatWrap.scrollWidth - seatWrap.clientWidth;
        var canPrev = seatWrap.scrollLeft > 4, canNext = seatWrap.scrollLeft < max - 4;
        seatShell.classList.toggle('can-prev', canPrev);
        seatShell.classList.toggle('can-next', canNext);
        seatPrev.hidden = !canPrev;
        seatNext.hidden = !canNext;
      };
      var step = function (dir) { seatWrap.scrollBy({ left: dir * seatWrap.clientWidth * 0.7, behavior: 'smooth' }); };
      seatPrev.addEventListener('click', function () { step(-1); });
      seatNext.addEventListener('click', function () { step(1); });
      seatWrap.addEventListener('scroll', syncEdges, { passive: true });
      window.addEventListener('resize', syncEdges);
      seatTabs.addEventListener('click', function () { seatWrap.scrollLeft = 0; setTimeout(syncEdges, 0); });

      var drag = null, dragged = false;
      seatWrap.addEventListener('mousedown', function (e) {
        if (e.button !== 0) return;
        drag = { x: e.clientX, left: seatWrap.scrollLeft };
        dragged = false;
      });
      window.addEventListener('mousemove', function (e) {
        if (!drag) return;
        var dx = e.clientX - drag.x;
        if (!dragged && Math.abs(dx) < 6) return;
        dragged = true;
        seatWrap.classList.add('dragging');
        seatWrap.scrollLeft = drag.left - dx;
      });
      window.addEventListener('mouseup', function () {
        if (!drag) return;
        drag = null;
        seatWrap.classList.remove('dragging');
      });
      seatWrap.addEventListener('click', function (e) {
        if (dragged) { e.stopPropagation(); e.preventDefault(); dragged = false; }
      }, true);
      // The section may open later (or the map may re-render wider).
      if (window.ResizeObserver) { var ro = new ResizeObserver(syncEdges); ro.observe(seatWrap); ro.observe(seatGrid); }
      syncEdges();
    }
  }

  // --- baggage / meals / other services ---
  document.querySelectorAll('.flp-addon[data-addon]').forEach(function (box) {
    var kind = box.dataset.addon;
    var groups = GROUPS[kind];
    var perPax = kind !== 'fastforward';
    var active = groups[0].id;
    var tabs = box.querySelector('.flp-tabs');
    var cards = box.querySelector('.flp-cards');
    var chips = box.querySelector('.flp-paxchips');
    var icon = { baggage: '🧳', meals: '🍽️', fastforward: '⚡' }[kind];
    var tools = box.querySelector('.flp-tools');
    var more = box.querySelector('.flp-more');
    var filter = 'all', query = '', showAll = false;
    var SHOW = 8;
    var single = perPax && eligible.length === 1;
    // Several travellers: like the seat picker, the guest picks a traveller
    // chip, then adds for that traveller (any order, not Adult 1 first).
    var multi = perPax && !single;
    var activePax = eligible.length ? eligible[0].idx : null;

    // Veg / non-veg from the airline's meal name (Indian menu dots).
    function diet(o) {
      var d = String(o.desc || '');
      if (/non[\s-]*veg|chicken|mutton|lamb|fish|prawn|egg|meat|keema|seafood|tuna|ham\b/i.test(d)) return 'nonveg';
      if (/veg|jain|fruit|salad|paneer|vegan|dal|daal/i.test(d)) return 'veg';
      return '';
    }
    function matches(o) {
      if (filter === 'free' && o.amount > 0) return false;
      if ((filter === 'veg' || filter === 'nonveg') && diet(o) !== filter) return false;
      return !query || String(o.desc).toLowerCase().indexOf(query) !== -1;
    }

    function renderTools(group) {
      if (!tools) return;
      if (kind !== 'meals' || group.options.length <= 6) { tools.innerHTML = ''; return; }
      var count = function (f) { var keep = filter; filter = f; var q = query; query = ''; var n = group.options.filter(matches).length; filter = keep; query = q; return n; };
      var pills = [['all', 'All'], ['free', 'Free'], ['veg', 'Veg'], ['nonveg', 'Non-veg']].filter(function (p) { return p[0] === 'all' || count(p[0]) > 0; });
      tools.innerHTML = '<div class="flp-filters">' + pills.map(function (p) {
        return '<button type="button" class="flp-filter' + (filter === p[0] ? ' active' : '') + '" data-filter="' + p[0] + '">' + (p[0] === 'veg' ? '<i class="flp-diet veg"></i>' : p[0] === 'nonveg' ? '<i class="flp-diet nonveg"></i>' : '') + p[1] + ' <small>' + count(p[0]) + '</small></button>';
      }).join('') + '</div><label class="flp-search"><span aria-hidden="true">🔍</span><input type="search" placeholder="Search meals" value="' + esc(query) + '" aria-label="Search meals"></label>';
    }

    function render() {
      var group = groups.find(function (g) { return g.id === active; });
      var picks = sel[kind][active] || {};
      tabs.innerHTML = groups.length > 1 || kind === 'baggage' ? groups.map(function (g) {
        var count = Object.keys(sel[kind][g.id] || {}).length;
        return '<button type="button" class="flp-tab' + (g.id === active ? ' active' : '') + '" data-seg="' + g.id + '">' + esc(g.label) + (perPax ? '<small>' + count + '/' + eligible.length + '</small>' : '') + '</button>';
      }).join('') : '';

      if (!tools || !tools.contains(document.activeElement)) renderTools(group);

      // Free first, then paid — in the airline's order. A chosen meal stays
      // where it is (cards never jump around when picked).
      var list = group.options.filter(matches).map(function (o, i) {
        var qty = Object.keys(picks).filter(function (k) { return picks[k] === o.code; }).length;
        return { o: o, qty: qty, rank: (o.amount > 0 ? 1 : 0) * 1000 + i };
      }).sort(function (a, b) { return a.rank - b.rank; });
      var shown = showAll || query ? list : list.slice(0, SHOW);
      var full = Object.keys(picks).length >= eligible.length;

      cards.innerHTML = shown.length ? shown.map(function (it) {
        var o = it.o, qty = it.qty;
        var price = o.amount > 0 ? money(o.amount) : 'Free';
        var name = esc(o.desc);
        var control, whoHtml = '';
        if (single || !perPax) {
          // One traveller (or one choice for all): a plain Add / Added button.
          var act = qty ? 'minus' : 'plus';
          control = '<button type="button" class="flp-add' + (qty ? ' on' : '') + '" data-act="' + act + '" data-code="' + esc(o.code) + '" aria-pressed="' + (qty ? 'true' : 'false') + '">' + (qty ? '✓ Added' : (single && full ? 'Choose' : '+ Add')) + '</button>';
        } else {
          // For the chosen traveller: Add, or Added (click again to remove).
          var mineNow = picks[activePax] === o.code;
          var who = eligible.filter(function (t) { return picks[t.idx] === o.code; }).map(function (t) { return t.chip; });
          var activeChip = (eligible.find(function (t) { return t.idx === activePax; }) || {}).chip || '';
          control = '<button type="button" class="flp-add' + (mineNow ? ' on' : '') + '" data-act="' + (mineNow ? 'minus' : 'plus') + '" data-code="' + esc(o.code) + '" aria-pressed="' + (mineNow ? 'true' : 'false') + '" aria-label="' + (mineNow ? 'Remove for ' : 'Add for ') + esc(activeChip) + '">' + (mineNow ? '✓ Added' : '+ Add') + '</button>';
          if (who.length) whoHtml = '<small class="flp-card-who">' + esc(who.join(', ')) + '</small>';
        }
        var d = kind === 'meals' ? diet(o) : '';
        return '<div class="flp-card' + (qty ? ' on' : '') + '">'
          + '<div class="flp-card-top">' + (d ? '<i class="flp-diet ' + d + '" title="' + (d === 'veg' ? 'Vegetarian' : 'Non-vegetarian') + '"></i>' : '<span class="flp-card-ic" aria-hidden="true">' + icon + '</span>')
          + '<div class="flp-card-name" title="' + name + '">' + name + (perPax ? '' : ' <small>(for all passengers)</small>') + whoHtml + '</div></div>'
          + '<div class="flp-card-foot"><span class="flp-card-price' + (o.amount > 0 ? '' : ' free') + '">' + price + (perPax ? '' : ' <small>per passenger</small>') + '</span>' + control + '</div></div>';
      }).join('') : '<p class="flp-empty">No meals match. <button type="button" data-clear>Show all meals</button></p>';

      if (more) {
        var hiddenCount = list.length - shown.length;
        more.innerHTML = hiddenCount > 0 ? '<button type="button" data-more>Show ' + hiddenCount + ' more ' + (kind === 'meals' ? 'meals' : 'options') + ' ▾</button>'
          : (showAll && !query && list.length > SHOW ? '<button type="button" data-more>Show fewer ▴</button>' : '');
      }

      if (chips) {
        chips.innerHTML = (eligible.length > 1 ? '<span class="flp-chips-label">' + (kind === 'meals' ? 'Meal' : 'Baggage') + ' per traveller</span>' : '') + eligible.map(function (t) {
          var code = picks[t.idx];
          var o = code ? group.options.find(function (x) { return x.code === code; }) : null;
          var isActive = multi && t.idx === activePax;
          return '<div class="flp-paxchip' + (o ? ' filled' : '') + (isActive ? ' active' : '') + (multi ? ' pickable' : '') + '"' + (multi ? ' data-pax="' + t.idx + '" role="button" tabindex="0" aria-pressed="' + (isActive ? 'true' : 'false') + '"' : '') + '><b>' + t.chip + '</b><span>' + (o ? esc(o.desc) + ' · ' + (o.amount > 0 ? money(o.amount) : 'Free') : (multi ? (isActive ? 'Choose ' + (kind === 'meals' ? 'a meal' : 'baggage') + ' below' : 'Tap to choose') : 'No ' + (kind === 'meals' ? 'meal' : 'extra baggage') + ' yet')) + '</span>'
            + (o ? '<button type="button" class="flp-chip-x" data-unpick="' + t.idx + '" aria-label="Remove for ' + t.chip + '">×</button>' : '') + '</div>';
        }).join('');
      }
    }

    tabs.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-seg]');
      if (!btn) return;
      active = btn.dataset.seg;
      var segPicks = sel[kind][active] || {};
      var firstOpen = eligible.find(function (t) { return !segPicks[t.idx]; });
      activePax = (firstOpen || eligible[0] || {}).idx;
      render();
    });
    if (tools) {
      tools.addEventListener('click', function (e) {
        var f = e.target.closest('[data-filter]');
        if (!f) return;
        filter = f.dataset.filter;
        tools.querySelectorAll('[data-filter]').forEach(function (b) { b.classList.toggle('active', b === f); });
        render();
      });
      tools.addEventListener('input', function (e) {
        if (e.target.type !== 'search') return;
        query = e.target.value.trim().toLowerCase();
        render();
      });
    }
    if (more) more.addEventListener('click', function (e) {
      if (!e.target.closest('[data-more]')) return;
      showAll = !showAll;
      render();
    });
    if (chips) chips.addEventListener('click', function (e) {
      var x = e.target.closest('[data-unpick]');
      if (x) {
        delete (sel[kind][active] || {})[x.dataset.unpick];
        if (multi) activePax = +x.dataset.unpick;
        render();
        refresh();
        return;
      }
      var chip = e.target.closest('[data-pax]');
      if (!chip) return;
      activePax = +chip.dataset.pax;
      render();
    });
    if (chips) chips.addEventListener('keydown', function (e) {
      var chip = e.target.closest('[data-pax]');
      if (!chip || (e.key !== 'Enter' && e.key !== ' ')) return;
      e.preventDefault();
      activePax = +chip.dataset.pax;
      render();
      var again = chips.querySelector('[data-pax="' + activePax + '"]');
      if (again) again.focus();
    });
    cards.addEventListener('click', function (e) {
      if (e.target.closest('[data-clear]')) {
        filter = 'all'; query = '';
        if (tools) renderTools(groups.find(function (g) { return g.id === active; }));
        render();
        return;
      }
      var btn = e.target.closest('[data-act]');
      if (!btn) return;
      if (single && btn.dataset.act === 'plus') {
        // One traveller: picking another meal swaps it.
        var only = sel[kind][active] = sel[kind][active] || {};
        only[eligible[0].idx] = btn.dataset.code;
        render();
        refresh();
        return;
      }
      var picks = sel[kind][active] = sel[kind][active] || {};
      var code = btn.dataset.code;
      if (!perPax) {
        eligible.forEach(function (t) {
          if (btn.dataset.act === 'plus') picks[t.idx] = code; else delete picks[t.idx];
        });
      } else if (btn.dataset.act === 'plus') {
        // For the chosen traveller (replaces their pick), then move on to
        // the next traveller who has nothing yet.
        if (activePax === null) return;
        picks[activePax] = code;
        var next = eligible.find(function (t) { return !picks[t.idx]; });
        if (next) activePax = next.idx;
      } else {
        delete picks[activePax];
      }
      render();
      refresh();
    });
    render();
  });

  // --- traveller cards ---
  document.querySelectorAll('.flp-pax-head, .flp-ff-toggle, .flp-extra-btn, .flr-sum-toggle').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var panel = document.getElementById(btn.getAttribute('aria-controls'));
      var open = btn.getAttribute('aria-expanded') !== 'true';
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      panel.hidden = !open;
    });
  });

  document.querySelectorAll('.flp-count').forEach(function (counter) {
    var input = document.getElementById(counter.dataset.countFor);
    var max = input.maxLength;
    function update() { counter.textContent = input.value.length + '/' + max; }
    input.addEventListener('input', update);
    update();
  });

  function titleFor(type, gender) {
    var male = String(gender || '').toLowerCase() === 'male';
    if (type === 'ADULT') return male ? 'Mr' : 'Ms';
    return male ? 'Master' : 'Ms';
  }

  document.querySelectorAll('.flp-pax').forEach(function (card) {
    var input = card.querySelector('.flp-lookup-input');
    if (!input) return;
    var list = card.querySelector('.flp-lookup-list');
    var i = card.dataset.pax;
    var type = card.dataset.type;

    function show() {
      var q = input.value.trim().toLowerCase();
      var matches = SAVED.filter(function (s) { return (s.first + ' ' + s.last).toLowerCase().indexOf(q) !== -1; });
      list.innerHTML = matches.length ? matches.map(function (s) {
        var idx = SAVED.indexOf(s);
        return '<button type="button" class="flp-lookup-item" role="option" data-saved="' + idx + '">' + esc(s.first + ' ' + s.last) + (s.dob ? '<small>DOB ' + esc(s.dob) + '</small>' : '') + '</button>';
      }).join('') : '<div class="flp-lookup-empty">No saved traveller matches “' + esc(input.value) + '”.</div>';
      list.hidden = false;
      input.setAttribute('aria-expanded', 'true');
    }
    function hide() { list.hidden = true; input.setAttribute('aria-expanded', 'false'); }
    function set(id, value) { var el = document.getElementById(id); if (el && value) { el.value = value; el.dispatchEvent(new Event('input')); } }

    input.addEventListener('focus', show);
    input.addEventListener('input', show);
    input.addEventListener('keydown', function (e) { if (e.key === 'Escape') hide(); });
    document.addEventListener('click', function (e) { if (!card.querySelector('.flp-lookup').contains(e.target)) hide(); });
    list.addEventListener('click', function (e) {
      var item = e.target.closest('[data-saved]');
      if (!item) return;
      var s = SAVED[+item.dataset.saved];
      // The title the guest was saved with; older entries: from their gender.
      var titleSelect = document.getElementById('flpTitle' + i);
      var savedTitle = s.title === 'Miss' ? 'Ms' : s.title;
      titleSelect.value = savedTitle && Array.prototype.some.call(titleSelect.options, function (o) { return o.value === savedTitle; })
        ? savedTitle : titleFor(type, s.gender);
      set('flpFirst' + i, s.first);
      set('flpLast' + i, s.last);
      set('flpDob' + i, s.dob);
      set('flpPass' + i, s.passport);
      set('flpPassExp' + i, s.passportExpiry);
      if (s.ffNumber && document.getElementById('flpFfNo' + i)) {
        set('flpFfNo' + i, s.ffNumber);
        var ffGrid = document.getElementById('flpFf' + i);
        ffGrid.hidden = false;
        card.querySelector('.flp-ff-toggle').setAttribute('aria-expanded', 'true');
      }
      input.value = s.first + ' ' + s.last;
      hide();
    });
  });

  // --- submit ---
  var form = document.getElementById('flrForm');
  document.querySelectorAll('[data-intent]').forEach(function (btn) {
    btn.addEventListener('click', function () { document.getElementById('flrIntent').value = btn.dataset.intent; });
  });
  form.addEventListener('submit', function (e) {
    // Required seats must be picked before paying — otherwise the airline
    // rejects the booking after payment.
    var missing = SEAT_SEGMENTS.filter(function (seg) {
      return seg.mandatory && eligible.some(function (t) { return !(sel.seats[seg.id] || {})[t.idx]; });
    });
    if (missing.length) {
      e.preventDefault();
      var block = document.getElementById('flpSeatBlock');
      block.scrollIntoView({ behavior: 'smooth', block: 'start' });
      alert('Please select a seat for every traveller on ' + missing.map(function (s) { return s.label; }).join(', ') + ' — the airline requires it for this fare.');
      return;
    }
    if (!form.checkValidity()) {
      e.preventDefault();
      var bad = form.querySelector(':invalid');
      var body = bad.closest('.flp-pax-body, #flpNotes, #flpGst');
      if (body && body.hidden) {
        body.hidden = false;
        var head = document.querySelector('[aria-controls="' + body.id + '"]');
        if (head) head.setAttribute('aria-expanded', 'true');
      }
      bad.reportValidity();
    }
  });

  refresh();
})();

// Passport under 6 months from departure: a warning, not a block (the
// server only refuses one that expires before the trip ends).
(function () {
  document.querySelectorAll('.flp-pass-exp[data-warn-before]').forEach(function (input) {
    var warn = document.getElementById(input.getAttribute('aria-describedby'));
    function check() { warn.hidden = !(input.value && input.value < input.dataset.warnBefore); }
    input.addEventListener('input', check);
    input.addEventListener('change', check);
    check();
  });
})();
