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

      seatGrid.style.gridTemplateColumns = '22px repeat(' + seg.rows + ', 32px)';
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
    var icon = { baggage: '🧳', meals: '🍽', fastforward: '⚡' }[kind];

    function render() {
      var group = groups.find(function (g) { return g.id === active; });
      var picks = sel[kind][active] || {};
      tabs.innerHTML = groups.length > 1 || kind === 'baggage' ? groups.map(function (g) {
        var count = Object.keys(sel[kind][g.id] || {}).length;
        return '<button type="button" class="flp-tab' + (g.id === active ? ' active' : '') + '" data-seg="' + g.id + '">' + esc(g.label) + (perPax ? '<small>' + count + '/' + eligible.length + '</small>' : '') + '</button>';
      }).join('') : '';

      cards.innerHTML = group.options.map(function (o) {
        var qty = Object.keys(picks).filter(function (i) { return picks[i] === o.code; }).length;
        var price = o.amount > 0 ? money(o.amount) : 'Free';
        var control;
        if (perPax) {
          var full = Object.keys(picks).length >= eligible.length;
          control = '<div class="flp-qty"><button type="button" data-act="minus" data-code="' + esc(o.code) + '" aria-label="Remove ' + esc(o.desc) + '"' + (qty ? '' : ' disabled') + '>−</button><output>' + qty + '</output><button type="button" data-act="plus" data-code="' + esc(o.code) + '" aria-label="Add ' + esc(o.desc) + '"' + (full ? ' disabled' : '') + '>+</button></div>';
        } else {
          control = '<div class="flp-qty"><button type="button" data-act="' + (qty ? 'minus' : 'plus') + '" data-code="' + esc(o.code) + '" aria-label="' + (qty ? 'Remove ' : 'Add ') + esc(o.desc) + '">' + (qty ? '✓' : '+') + '</button></div>';
        }
        return '<div class="flp-card' + (qty ? ' on' : '') + '"><span class="flp-card-ic">' + icon + '</span><div class="flp-card-main"><div class="flp-card-name">' + esc(o.desc) + (perPax ? '' : ' <small>(for all passengers)</small>') + '</div><div class="flp-card-price">' + price + (perPax ? '' : ' <small style="color:var(--white-30);font-weight:400;">per passenger</small>') + '</div></div>' + control + '</div>';
      }).join('');

      if (chips) {
        chips.innerHTML = eligible.map(function (t) {
          var code = picks[t.idx];
          var o = code ? group.options.find(function (x) { return x.code === code; }) : null;
          return '<div class="flp-paxchip' + (o ? ' filled' : '') + '"><b>' + t.chip + '</b><span>' + (o ? esc(o.desc) : 'Select ' + (kind === 'meals' ? 'meal' : 'baggage')) + '</span></div>';
        }).join('');
      }
    }

    tabs.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-seg]');
      if (!btn) return;
      active = btn.dataset.seg;
      render();
    });
    cards.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-act]');
      if (!btn) return;
      var picks = sel[kind][active] = sel[kind][active] || {};
      var code = btn.dataset.code;
      if (!perPax) {
        eligible.forEach(function (t) {
          if (btn.dataset.act === 'plus') picks[t.idx] = code; else delete picks[t.idx];
        });
      } else if (btn.dataset.act === 'plus') {
        var free = eligible.find(function (t) { return !picks[t.idx]; });
        if (free) picks[free.idx] = code;
      } else {
        var holder = eligible.slice().reverse().find(function (t) { return picks[t.idx] === code; });
        if (holder) delete picks[holder.idx];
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
