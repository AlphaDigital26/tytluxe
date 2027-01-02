// Moved from resources/views/partials/flight-search-widget.blade.php
(function () {
  // Custom themed date picker (native <input type=date> can't be
  // restyled cross-browser — this matches the tytluxe gold/dark theme).
  function tytSbPad(n) { return n < 10 ? '0' + n : '' + n; }
  function tytSbToIso(d) { return d.getFullYear() + '-' + tytSbPad(d.getMonth() + 1) + '-' + tytSbPad(d.getDate()); }
  // "Wed, 30 Sep 2026" — unambiguous, unlike 09/30/2026 vs 30/09/2026.
  var TYT_SB_DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
  var TYT_SB_MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  function tytSbToDisplay(d) { return TYT_SB_DAYS[d.getDay()] + ', ' + d.getDate() + ' ' + TYT_SB_MONTHS[d.getMonth()] + ' ' + d.getFullYear(); }
  function tytSbFromIso(iso) { var p = iso.split('-'); return new Date(parseInt(p[0], 10), parseInt(p[1], 10) - 1, parseInt(p[2], 10)); }

  function tytSbSetupDatePicker(displayId, hiddenId, calId, getMinDate, onChange) {
    var display = document.getElementById(displayId);
    var hidden = document.getElementById(hiddenId);
    var cal = document.getElementById(calId);
    var selected = null;
    var viewDate = new Date();
    var monthNames = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

    function setDate(d) {
      selected = d;
      hidden.value = tytSbToIso(d);
      display.value = tytSbToDisplay(d);
      if (onChange) onChange();
    }

    function render() {
      var year = viewDate.getFullYear();
      var month = viewDate.getMonth();
      var firstDay = new Date(year, month, 1).getDay();
      var daysInMonth = new Date(year, month + 1, 0).getDate();
      var minDate = getMinDate ? getMinDate() : null;
      var todayIso = tytSbToIso(new Date());

      var html = '<div class="tyt-sb-cal-header">'
        + '<button type="button" class="tyt-sb-cal-nav" data-dir="-1">&lsaquo;</button>'
        + '<span class="tyt-sb-cal-month">' + monthNames[month] + ' ' + year + '</span>'
        + '<button type="button" class="tyt-sb-cal-nav" data-dir="1">&rsaquo;</button></div>';
      html += '<div class="tyt-sb-cal-grid">';
      ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'].forEach(function (d) { html += '<div class="tyt-sb-cal-dow">' + d + '</div>'; });
      for (var i = 0; i < firstDay; i++) html += '<div></div>';
      for (var day = 1; day <= daysInMonth; day++) {
        var d = new Date(year, month, day);
        var iso = tytSbToIso(d);
        var classes = ['tyt-sb-cal-day'];
        if (iso === todayIso) classes.push('today');
        if (selected && iso === tytSbToIso(selected)) classes.push('selected');
        if (minDate && iso < minDate) classes.push('disabled');
        html += '<div class="' + classes.join(' ') + '" data-date="' + iso + '">' + day + '</div>';
      }
      html += '</div><div class="tyt-sb-cal-footer"><span class="tyt-sb-cal-clear">Clear</span><span class="tyt-sb-cal-today">Today</span></div>';
      cal.innerHTML = html;

      cal.querySelectorAll('.tyt-sb-cal-nav').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
          e.stopPropagation();
          viewDate.setMonth(viewDate.getMonth() + parseInt(btn.dataset.dir, 10));
          render();
        });
      });
      cal.querySelectorAll('.tyt-sb-cal-day[data-date]:not(.disabled)').forEach(function (el) {
        el.addEventListener('click', function (e) {
          e.stopPropagation();
          var p = el.dataset.date.split('-');
          setDate(new Date(parseInt(p[0], 10), parseInt(p[1], 10) - 1, parseInt(p[2], 10)));
          cal.classList.remove('open');
        });
      });
      var clearEl = cal.querySelector('.tyt-sb-cal-clear');
      if (clearEl) clearEl.addEventListener('click', function (e) {
        e.stopPropagation();
        selected = null;
        hidden.value = '';
        display.value = '';
        render();
      });
      var todayEl = cal.querySelector('.tyt-sb-cal-today');
      if (todayEl) todayEl.addEventListener('click', function (e) {
        e.stopPropagation();
        var t = new Date();
        viewDate = new Date(t);
        setDate(t);
        cal.classList.remove('open');
      });
    }

    display.addEventListener('click', function (e) {
      if (display.disabled) return;
      e.stopPropagation();
      document.querySelectorAll('.tyt-sb-calendar.open').forEach(function (el) { if (el !== cal) el.classList.remove('open'); });
      document.querySelectorAll('.tyt-sb-autocomplete.open').forEach(function (el) { el.classList.remove('open'); });
      if (selected) viewDate = new Date(selected.getFullYear(), selected.getMonth(), 1);
      render();
      cal.classList.add('open');
    });
    document.addEventListener('click', function (e) {
      if (!display.contains(e.target) && !cal.contains(e.target)) cal.classList.remove('open');
    });

    return { setDate: setDate, getDate: function () { return selected; }, getIso: function () { return selected ? tytSbToIso(selected) : null; } };
  }

  var todayDate = new Date();
  var departHidden = document.getElementById('tytSbDepart');
  var returnHidden = document.getElementById('tytSbReturn');

  var departPicker = tytSbSetupDatePicker('tytSbDepartDisplay', 'tytSbDepart', 'tytSbDepartCal', function () {
    return tytSbToIso(todayDate);
  }, function () { tytSbSyncMulti(); tytSbKeepReturnAfterDepart(); });

  // Round trip: picking a departure moves an empty return, or one before
  // it, to the same day (depart 9 Dec → return 9 Dec). A return the guest
  // already set later stays; either date can still be changed afterwards.
  function tytSbKeepReturnAfterDepart() {
    if (typeof returnPicker === 'undefined' || !returnPicker) return; // first setDate, before the return picker exists
    if (document.getElementById('tytSbTripType').value !== 'return') return;
    var depart = departPicker.getDate();
    if (!depart) return;
    if (!returnPicker.getDate() || returnPicker.getIso() < departPicker.getIso()) {
      returnPicker.setDate(new Date(depart.getFullYear(), depart.getMonth(), depart.getDate()));
    }
  }
  departPicker.setDate(departHidden.value ? tytSbFromIso(departHidden.value) : todayDate);

  var returnPicker = tytSbSetupDatePicker('tytSbReturnDisplay', 'tytSbReturn', 'tytSbReturnCal', function () {
    return departPicker.getIso() || tytSbToIso(todayDate);
  });
  if (returnHidden.value) returnPicker.setDate(tytSbFromIso(returnHidden.value));

  var ret = returnHidden;
  var retDisplay = document.getElementById('tytSbReturnDisplay');

  // On a one-way search, clicking the greyed-out Return field switches to
  // Round Trip and opens its calendar, instead of doing nothing.
  document.getElementById('tytSbReturnField').addEventListener('click', function (e) {
    if (!this.classList.contains('disabled')) return;
    e.stopPropagation();
    tytSbSetTrip('return', document.getElementById('tytSbTabRound'));
    retDisplay.click();
  });

  var multiWrap = document.getElementById('tytSbMultiWrap');
  var multiLegs = document.getElementById('tytSbMultiLegs');
  var multiAddBtn = document.getElementById('tytSbMultiAdd');
  var multiLegCounter = 0;
  var MULTI_MAX_LEGS = 6; // TripJack: Domestic Multi-City supports 2-6 legs total (leg 1 = the main From/To/Departure fields above)

  window.tytSbSetTrip = function (type, btn) {
    document.querySelectorAll('.tyt-sb-tab').forEach(function (t) { t.classList.remove('active'); });
    btn.classList.add('active');
    document.getElementById('tytSbTripType').value = type;
    document.getElementById('tytSbForm').classList.toggle('is-multi', type === 'multi');

    var returnField = document.getElementById('tytSbReturnField');
    if (type === 'return') {
      returnField.classList.remove('disabled');
      ret.disabled = false;
      ret.required = true;
      retDisplay.disabled = false;
      retDisplay.placeholder = 'Select date';
      // Default a new return date to the departure day, not today (which
      // could be before the outbound flight).
      if (!returnPicker.getDate() || (departPicker.getIso() && returnPicker.getIso() < departPicker.getIso())) {
        var base = departPicker.getDate() || todayDate;
        returnPicker.setDate(new Date(base.getFullYear(), base.getMonth(), base.getDate()));
      }
    } else {
      returnField.classList.add('disabled');
      ret.disabled = true;
      ret.required = false;
      retDisplay.disabled = true;
      retDisplay.placeholder = '+ Add return';
    }

    if (type === 'multi') {
      multiWrap.style.display = '';
      if (!multiLegs.children.length) {
        tytSbAddMultiLeg();
      }
    } else {
      multiWrap.style.display = 'none';
    }
  };

  function tytSbAddMultiLeg() {
    if (multiLegs.children.length >= MULTI_MAX_LEGS - 1) return;

    var n = ++multiLegCounter;
    var row = document.createElement('div');
    row.className = 'tyt-sb-multi-row';
    row.dataset.leg = n;
    row.innerHTML =
      '<div class="tyt-sb-field">' +
        '<label class="tyt-sb-flabel">From</label>' +
        '<input class="tyt-sb-input" type="text" id="tytSbMcFrom' + n + '" placeholder="Where From?" style="text-transform:uppercase" autocomplete="off">' +
        '<div class="tyt-sb-autocomplete" id="tytSbMcFromAc' + n + '"></div>' +
      '</div>' +
      '<div class="tyt-sb-field">' +
        '<label class="tyt-sb-flabel">To</label>' +
        '<input class="tyt-sb-input" type="text" id="tytSbMcTo' + n + '" placeholder="Where To?" style="text-transform:uppercase" autocomplete="off">' +
        '<div class="tyt-sb-autocomplete" id="tytSbMcToAc' + n + '"></div>' +
      '</div>' +
      '<div class="tyt-sb-field">' +
        '<label class="tyt-sb-flabel">Date</label>' +
        '<input class="tyt-sb-input" type="text" id="tytSbMcDateDisplay' + n + '" placeholder="Select date" autocomplete="off" readonly>' +
        '<input type="hidden" id="tytSbMcDate' + n + '">' +
        '<div class="tyt-sb-calendar" id="tytSbMcDateCal' + n + '"></div>' +
      '</div>' +
      '<button type="button" class="tyt-sb-multi-remove" title="Remove this flight" aria-label="Remove this flight"><span class="tyt-sb-multi-remove-x">&times;</span><span class="tyt-sb-multi-remove-txt">Remove</span></button>';

    multiLegs.appendChild(row);

    tytSbSetupAirportField('tytSbMcFrom' + n, 'tytSbMcFromAc' + n);
    tytSbSetupAirportField('tytSbMcTo' + n, 'tytSbMcToAc' + n);
    // A flight can't leave before the one before it.
    var legPicker = tytSbSetupDatePicker('tytSbMcDateDisplay' + n, 'tytSbMcDate' + n, 'tytSbMcDateCal' + n, function () {
      return tytSbPrevLeg(row).date() || tytSbToIso(todayDate);
    }, function () { tytSbSyncMulti(); });
    row._picker = legPicker;
    var prev = tytSbPrevLeg(row);
    legPicker.setDate(prev.date() ? tytSbFromIso(prev.date()) : todayDate);
    ['tytSbMcFrom' + n, 'tytSbMcTo' + n].forEach(function (id) {
      document.getElementById(id).addEventListener('change', tytSbSyncMulti);
    });

    row.querySelector('.tyt-sb-multi-remove').addEventListener('click', function () {
      row.remove();
      tytSbUpdateMultiAddState();
      tytSbSyncMulti();
    });

    tytSbUpdateMultiAddState();
    tytSbSyncMulti();
  }

  // The flight before a Multi-City row: the row above it, or the main
  // From / To / Departure fields for the first row.
  function tytSbPrevLeg(row) {
    var before = row.previousElementSibling;
    if (!before) {
      return { to: function () { return document.getElementById('tytSbTo').value.trim().toUpperCase(); },
               date: function () { return departPicker.getIso(); } };
    }
    var m = before.dataset.leg;
    return { to: function () { return document.getElementById('tytSbMcTo' + m).value.trim().toUpperCase(); },
             date: function () { return before._picker ? before._picker.getIso() : null; } };
  }

  // Each row starts where the flight before it lands (unless the guest typed
  // a different From), and a date earlier than the previous flight's moves
  // up to that date.
  function tytSbSyncMulti() {
    if (!multiLegs) return;
    Array.prototype.forEach.call(multiLegs.children, function (row) {
      var prev = tytSbPrevLeg(row);
      var from = document.getElementById('tytSbMcFrom' + row.dataset.leg);
      if (prev.to() && (!from.value.trim() || from.value === row.dataset.autoFrom)) {
        from.value = prev.to();
        row.dataset.autoFrom = from.value;
      }
      var min = prev.date();
      if (row._picker && min && (!row._picker.getIso() || row._picker.getIso() < min)) {
        row._picker.setDate(tytSbFromIso(min));
      }
    });
  }

  function tytSbUpdateMultiAddState() {
    multiAddBtn.disabled = multiLegs.children.length >= MULTI_MAX_LEGS - 1;
  }

  multiAddBtn.addEventListener('click', tytSbAddMultiLeg);

  // ── Phones, Multi City: compact rows + edit sheet ────────────────────
  // Each flight shows as one line ("1 · DEL → BOM", date). Tapping a line
  // moves that flight's real From / To / Date fields into a bottom sheet
  // (their listeners, pickers and names go with them) and moves them back on
  // Done, so the form submits exactly as on desktop.
  var mcForm = document.getElementById('tytSbForm');
  var mcPhone = window.matchMedia('(max-width: 640px)');
  var mcList = document.createElement('div');
  mcList.className = 'tyt-sb-mc-list';
  mcForm.insertBefore(mcList, mcForm.firstChild);
  var mcBackdrop = document.createElement('div');
  mcBackdrop.className = 'tyt-sb-mc-backdrop';
  var mcSheet = document.createElement('div');
  mcSheet.className = 'tyt-sb-mc-sheet';
  mcSheet.setAttribute('role', 'dialog');
  mcSheet.setAttribute('aria-modal', 'true');
  mcSheet.innerHTML =
    '<span class="tyt-sb-mc-grip" aria-hidden="true"></span>' +
    '<div class="tyt-sb-mc-head"><span class="tyt-sb-mc-title"></span>' +
    '<button type="button" class="tyt-sb-mc-remove">Remove flight</button></div>' +
    '<div class="tyt-sb-mc-fields"></div>' +
    '<button type="button" class="tyt-sb-mc-done">Done</button>';
  // On <body>, not inside the form: a parent with its own stacking (the hero,
  // the sticky bottom nav) would otherwise draw over the sheet and hide Done.
  // The fields are moved back into the form before every submit.
  document.body.appendChild(mcBackdrop);
  document.body.appendChild(mcSheet);
  var mcFields = mcSheet.querySelector('.tyt-sb-mc-fields');
  var mcOpenState = null; // { fields: [[el, placeholder]], row }

  function mcIsOn() { return mcPhone.matches && document.getElementById('tytSbTripType').value === 'multi'; }

  function mcFlights() {
    var out = [{
      row: null,
      from: document.getElementById('tytSbFrom'),
      to: document.getElementById('tytSbTo'),
      date: document.getElementById('tytSbDepartDisplay'),
      fields: [document.querySelector('#tytSbForm .tyt-sb-from'), document.querySelector('#tytSbForm .tyt-sb-to'), document.getElementById('tytSbDepartDisplay').closest('.tyt-sb-field')]
    }];
    Array.prototype.forEach.call(multiLegs.children, function (row) {
      var n = row.dataset.leg;
      var f = document.getElementById('tytSbMcFrom' + n), t = document.getElementById('tytSbMcTo' + n), d = document.getElementById('tytSbMcDateDisplay' + n);
      out.push({ row: row, from: f, to: t, date: d, fields: [f.closest('.tyt-sb-field'), t.closest('.tyt-sb-field'), d.closest('.tyt-sb-field')] });
    });
    return out;
  }

  function mcRender() {
    mcList.innerHTML = '';
    mcFlights().forEach(function (fl, i) {
      var from = (fl.from.value || '').trim().toUpperCase(), to = (fl.to.value || '').trim().toUpperCase();
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'tyt-sb-mc-item' + (from && to ? '' : ' is-empty');
      btn.innerHTML = '<span class="tyt-sb-mc-n"></span><span class="tyt-sb-mc-txt"><span class="tyt-sb-mc-route"></span><span class="tyt-sb-mc-date"></span></span><span class="tyt-sb-mc-edit">Edit</span>';
      btn.querySelector('.tyt-sb-mc-n').textContent = i + 1;
      btn.querySelector('.tyt-sb-mc-route').textContent = (from || 'From?') + ' → ' + (to || '?');
      btn.querySelector('.tyt-sb-mc-date').textContent = fl.date.value || 'Pick a date';
      btn.setAttribute('aria-label', 'Edit flight ' + (i + 1));
      btn.addEventListener('click', function () { mcOpen(i); });
      mcList.appendChild(btn);
    });
  }

  function mcOpen(i) {
    mcClose();
    var fl = mcFlights()[i];
    if (!fl) return;
    mcOpenState = { row: fl.row, fields: [] };
    fl.fields.forEach(function (el) {
      var ph = document.createComment('mc');
      el.parentNode.insertBefore(ph, el);
      mcFields.appendChild(el);
      mcOpenState.fields.push([el, ph]);
    });
    mcSheet.querySelector('.tyt-sb-mc-title').textContent = 'Flight ' + (i + 1);
    mcSheet.querySelector('.tyt-sb-mc-remove').style.display = fl.row ? '' : 'none';
    mcSheet.classList.add('open');
    mcBackdrop.classList.add('open');
    document.body.classList.add('tyt-sb-mc-lock');
    // Start on the first empty box: From, then To. Picking a From moves on to
    // To, and picking a To opens the calendar.
    if (!fl.from.dataset.mcFlow) {
      fl.from.dataset.mcFlow = '1';
      fl.from.addEventListener('change', function () {
        if (mcOpenState && fl.from.value.trim() && !fl.to.value.trim()) setTimeout(function () { fl.to.focus(); }, 30);
      });
      fl.to.addEventListener('change', function () {
        if (mcOpenState && fl.to.value.trim()) setTimeout(function () { fl.date.click(); }, 30);
      });
    }
    var firstEmpty = !(fl.from.value || '').trim() ? fl.from : (!(fl.to.value || '').trim() ? fl.to : null);
    mcSheet.scrollTop = 0;
    if (firstEmpty) setTimeout(function () { firstEmpty.focus(); }, 50);
  }

  function mcClose() {
    if (!mcOpenState) return;
    mcOpenState.fields.forEach(function (pair) {
      pair[1].parentNode.insertBefore(pair[0], pair[1]);
      pair[1].remove();
    });
    mcOpenState = null;
    mcSheet.classList.remove('open');
    mcBackdrop.classList.remove('open');
    document.body.classList.remove('tyt-sb-mc-lock');
    mcRender();
  }

  mcSheet.querySelector('.tyt-sb-mc-done').addEventListener('click', mcClose);
  mcBackdrop.addEventListener('click', mcClose);
  mcSheet.querySelector('.tyt-sb-mc-remove').addEventListener('click', function () {
    var row = mcOpenState && mcOpenState.row;
    mcClose();
    if (row) row.querySelector('.tyt-sb-multi-remove').click();
    mcRender();
  });
  // "+ Add Another Flight" on a phone: add the flight, then open it.
  multiAddBtn.addEventListener('click', function () {
    if (!mcIsOn()) return;
    mcRender();
    mcOpen(multiLegs.children.length);
  });
  // Typing / picking elsewhere keeps the lines current.
  mcForm.addEventListener('change', function () { if (!mcOpenState) mcRender(); });
  // An empty required From / To while its line is closed: open that flight.
  ['tytSbFrom', 'tytSbTo'].forEach(function (id) {
    document.getElementById(id).addEventListener('invalid', function () {
      if (mcIsOn() && !mcOpenState) mcOpen(0);
    });
  });
  mcForm.addEventListener('submit', mcClose, true);
  if (mcPhone.addEventListener) mcPhone.addEventListener('change', function () { mcClose(); mcRender(); });
  var mcSetTrip = window.tytSbSetTrip;
  window.tytSbSetTrip = function (type, btn) { mcClose(); mcSetTrip(type, btn); mcRender(); };
  mcRender();

  document.getElementById('tytSbSwap').addEventListener('click', function () {
    var from = document.getElementById('tytSbFrom');
    var to = document.getElementById('tytSbTo');
    var tmp = from.value;
    from.value = to.value;
    to.value = tmp;
    tytSbSyncMulti();
  });
  document.getElementById('tytSbTo').addEventListener('change', tytSbSyncMulti);

  // Airport autocomplete (From / To / Multi-City legs).
  //
  // tytAirports is a short list of popular airports, shown instantly when a
  // field is empty. Typed searches run against the full list in
  // public/data/airports.json — every airport with an IATA code and
  // scheduled passenger service (~4,000, from OurAirports), including
  // alternate names like Bombay / Bangalore / Madras. It's ~90 KB gzipped,
  // so it's fetched only when a guest first focuses an airport field, then
  // cached by the browser.
  var TYT_AIRPORTS_URL = window.flightSearchWidget.airportsUrl;
  var tytAllAirports = null;
  var tytAirportsLoading = null;

  function tytLoadAirports() {
    if (tytAllAirports) return Promise.resolve(tytAllAirports);
    if (tytAirportsLoading) return tytAirportsLoading;
    tytAirportsLoading = fetch(TYT_AIRPORTS_URL)
      .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
      .then(function (rows) {
        // Row: [code, city, airportName, country, sizeRank, keywords?]
        tytAllAirports = rows.map(function (r) {
          return { code: r[0], city: r[1], airport: r[2], country: r[3], rank: r[4], kw: r[5] || '',
            _code: r[0].toLowerCase(), _city: r[1].toLowerCase(), _name: r[2].toLowerCase(), _kw: (r[5] || '').toLowerCase() };
        });
        return tytAllAirports;
      })
      .catch(function () { tytAirportsLoading = null; return null; });
    return tytAirportsLoading;
  }

  // Lower score = better match; null = no match.
  function tytAirportScore(a, term) {
    // An exact code and a city-name start rank equally, so "goa" finds Goa
    // (GOI/GOX) before Genoa (whose code is GOA), and "sur" finds Surat
    // before Summer Beaver (SUR) — the India/size tie-breaks decide.
    if (a._code === term || a._city.indexOf(term) === 0) return 1;
    if (term.length <= 3 && a._code.indexOf(term) === 0) return 2;
    if ((' ' + a._kw).indexOf(' ' + term) !== -1 || (', ' + a._kw).indexOf(', ' + term) !== -1) return 3;
    if ((' ' + a._name).indexOf(' ' + term) !== -1 || (' ' + a._city).indexOf(' ' + term) !== -1) return 4;
    if (term.length >= 3 && (a._city.indexOf(term) !== -1 || a._name.indexOf(term) !== -1 || a._kw.indexOf(term) !== -1)) return 5;
    return null;
  }

  function tytSearchAllAirports(term) {
    var scored = [];
    tytAllAirports.forEach(function (a) {
      var s = tytAirportScore(a, term);
      if (s !== null) scored.push([s, a]);
    });
    scored.sort(function (x, y) {
      return x[0] - y[0]
        // This is an Indian travel site: Indian airports first on ties,
        // then bigger airports before smaller ones.
        || (x[1].country === 'India' ? 0 : 1) - (y[1].country === 'India' ? 0 : 1)
        || x[1].rank - y[1].rank
        // Among equals, the airports on the popular list (e.g. Heathrow
        // over Gatwick for "london").
        || (tytPopularCodes[x[1].code] ? 0 : 1) - (tytPopularCodes[y[1].code] ? 0 : 1)
        || x[1].city.localeCompare(y[1].city);
    });
    return scored.slice(0, 8).map(function (p) { return p[1]; });
  }

  function tytEsc(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  var tytAirports = [
    { code: 'DEL', city: 'Delhi', airport: 'Delhi Indira Gandhi Intl', country: 'India' },
    { code: 'BOM', city: 'Mumbai', airport: 'Chhatrapati Shivaji Maharaj Intl', country: 'India' },
    { code: 'BLR', city: 'Bengaluru', airport: 'Kempegowda Intl', country: 'India' },
    { code: 'MAA', city: 'Chennai', airport: 'Chennai Intl', country: 'India' },
    { code: 'CCU', city: 'Kolkata', airport: 'Netaji Subhas Chandra Bose Intl', country: 'India' },
    { code: 'HYD', city: 'Hyderabad', airport: 'Rajiv Gandhi Intl', country: 'India' },
    { code: 'COK', city: 'Kochi', airport: 'Cochin Intl', country: 'India' },
    { code: 'GOI', city: 'Goa', airport: 'Goa Intl (Dabolim)', country: 'India' },
    { code: 'GOX', city: 'Goa', airport: 'Manohar Intl (Mopa)', country: 'India' },
    { code: 'PNQ', city: 'Pune', airport: 'Pune Airport', country: 'India' },
    { code: 'AMD', city: 'Ahmedabad', airport: 'Sardar Vallabhbhai Patel Intl', country: 'India' },
    { code: 'JAI', city: 'Jaipur', airport: 'Jaipur Intl', country: 'India' },
    { code: 'LKO', city: 'Lucknow', airport: 'Chaudhary Charan Singh Intl', country: 'India' },
    { code: 'IXC', city: 'Chandigarh', airport: 'Chandigarh Airport', country: 'India' },
    { code: 'GAU', city: 'Guwahati', airport: 'Lokpriya Gopinath Bordoloi Intl', country: 'India' },
    { code: 'IXZ', city: 'Port Blair', airport: 'Veer Savarkar Intl', country: 'India' },
    { code: 'PAT', city: 'Patna', airport: 'Jay Prakash Narayan Airport', country: 'India' },
    { code: 'IXB', city: 'Bagdogra', airport: 'Bagdogra Airport', country: 'India' },
    { code: 'BBI', city: 'Bhubaneswar', airport: 'Biju Patnaik Intl', country: 'India' },
    { code: 'NAG', city: 'Nagpur', airport: 'Dr. Babasaheb Ambedkar Intl', country: 'India' },
    { code: 'SXR', city: 'Srinagar', airport: 'Srinagar Airport', country: 'India' },
    { code: 'IXJ', city: 'Jammu', airport: 'Jammu Airport', country: 'India' },
    { code: 'ATQ', city: 'Amritsar', airport: 'Sri Guru Ram Dass Jee Intl', country: 'India' },
    { code: 'VNS', city: 'Varanasi', airport: 'Lal Bahadur Shastri Airport', country: 'India' },
    { code: 'UDR', city: 'Udaipur', airport: 'Maharana Pratap Airport', country: 'India' },
    { code: 'DXB', city: 'Dubai', airport: 'Dubai Intl', country: 'UAE' },
    { code: 'AUH', city: 'Abu Dhabi', airport: 'Zayed Intl', country: 'UAE' },
    { code: 'DOH', city: 'Doha', airport: 'Hamad Intl', country: 'Qatar' },
    { code: 'SIN', city: 'Singapore', airport: 'Changi Airport', country: 'Singapore' },
    { code: 'BKK', city: 'Bangkok', airport: 'Suvarnabhumi Airport', country: 'Thailand' },
    { code: 'KUL', city: 'Kuala Lumpur', airport: 'Kuala Lumpur Intl', country: 'Malaysia' },
    { code: 'LHR', city: 'London', airport: 'Heathrow Airport', country: 'United Kingdom' },
    { code: 'JFK', city: 'New York', airport: 'John F. Kennedy Intl', country: 'USA' },
    { code: 'ORD', city: 'Chicago', airport: "O'Hare Intl", country: 'USA' },
    { code: 'SFO', city: 'San Francisco', airport: 'San Francisco Intl', country: 'USA' },
    { code: 'YYZ', city: 'Toronto', airport: 'Toronto Pearson Intl', country: 'Canada' },
    { code: 'CDG', city: 'Paris', airport: 'Charles de Gaulle Airport', country: 'France' },
    { code: 'FRA', city: 'Frankfurt', airport: 'Frankfurt Airport', country: 'Germany' },
    { code: 'IST', city: 'Istanbul', airport: 'Istanbul Airport', country: 'Turkey' },
    { code: 'HKG', city: 'Hong Kong', airport: 'Hong Kong Intl', country: 'Hong Kong' },
    { code: 'SYD', city: 'Sydney', airport: 'Sydney Kingsford Smith', country: 'Australia' },
    { code: 'KTM', city: 'Kathmandu', airport: 'Tribhuvan Intl', country: 'Nepal' },
    { code: 'CMB', city: 'Colombo', airport: 'Bandaranaike Intl', country: 'Sri Lanka' }
  ];
  var tytPopularCodes = {};
  tytAirports.forEach(function (a) { tytPopularCodes[a.code] = true; });

  function tytSbSetupAirportField(inputId, acId) {
    var input = document.getElementById(inputId);
    var ac = document.getElementById(acId);
    var hoverIdx = -1;
    var matches = [];

    function render(list, pending) {
      ac.innerHTML = '';
      if (!list.length) {
        ac.innerHTML = '<div class="tyt-sb-ac-empty">' + (pending ? 'Searching airports…' : 'No airports found') + '</div>';
        ac.classList.add('open');
        return;
      }
      list.forEach(function (a, idx) {
        var row = document.createElement('div');
        row.className = 'tyt-sb-ac-item' + (idx === hoverIdx ? ' hover' : '');
        row.innerHTML = '<div><div class="tyt-sb-ac-city">' + tytEsc(a.city) + ', <span class="tyt-sb-ac-code">' + tytEsc(a.code) + '</span></div>' +
          '<div class="tyt-sb-ac-airport">' + tytEsc(a.airport) + '</div></div>' +
          '<div class="tyt-sb-ac-country">' + tytEsc(a.country) + '</div>';
        row.addEventListener('mousedown', function (e) {
          e.preventDefault();
          input.value = a.code;
          ac.classList.remove('open');
          input.dispatchEvent(new Event('change'));
        });
        ac.appendChild(row);
      });
      ac.classList.add('open');
    }

    function search(rawTerm) {
      var term = rawTerm.trim().toLowerCase();
      hoverIdx = -1;
      if (!term) {
        matches = tytAirports.slice(0, 8);
        render(matches);
        return;
      }
      if (tytAllAirports) {
        matches = tytSearchAllAirports(term);
        render(matches);
        return;
      }
      // Full list still loading: show popular matches straight away, then
      // redo the search once it arrives (if the guest is still on this field
      // and hasn't typed something else).
      matches = tytAirports.filter(function (a) {
        return a.code.toLowerCase().indexOf(term) === 0
          || a.city.toLowerCase().indexOf(term) !== -1
          || a.airport.toLowerCase().indexOf(term) !== -1;
      }).slice(0, 8);
      render(matches, true);
      tytLoadAirports().then(function (all) {
        if (all && document.activeElement === input && input.value === rawTerm) search(rawTerm);
        else if (!all && !matches.length && input.value === rawTerm) render([]);
      });
    }

    input.addEventListener('focus', function () {
      tytLoadAirports();
      document.querySelectorAll('.tyt-sb-autocomplete.open').forEach(function (el) {
        if (el !== ac) el.classList.remove('open');
      });
      // Already filled in: select it, so typing replaces it at once (no
      // backspacing), and show the popular airports rather than only the
      // one already chosen. Leaving without typing keeps it as it was.
      if (input.value.trim()) {
        setTimeout(function () { if (document.activeElement === input) input.select(); }, 0);
        search('');
      } else {
        search(input.value);
      }
    });
    input.addEventListener('input', function () { search(input.value); });
    input.addEventListener('keydown', function (e) {
      if (!ac.classList.contains('open') || !matches.length) return;
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        hoverIdx = Math.min(hoverIdx + 1, matches.length - 1);
        render(matches);
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        hoverIdx = Math.max(hoverIdx - 1, 0);
        render(matches);
      } else if (e.key === 'Enter') {
        e.preventDefault();
        if (hoverIdx >= 0) {
          input.value = matches[hoverIdx].code;
          ac.classList.remove('open');
          input.dispatchEvent(new Event('change'));
        }
      } else if (e.key === 'Escape') {
        ac.classList.remove('open');
      }
    });
    document.addEventListener('click', function (e) {
      if (!input.contains(e.target) && !ac.contains(e.target)) ac.classList.remove('open');
    });
  }

  tytSbSetupAirportField('tytSbFrom', 'tytSbFromAc');
  tytSbSetupAirportField('tytSbTo', 'tytSbToAc');

  // Passengers & class dropdown
  var paxState = {
    adults: parseInt(document.getElementById('tytSbAdultsInput').value, 10) || 1,
    children: parseInt(document.getElementById('tytSbChildrenInput').value, 10) || 0,
    infants: parseInt(document.getElementById('tytSbInfantsInput').value, 10) || 0,
    cabinClass: document.getElementById('tytSbClassInput').value || 'ECONOMY'
  };
  var panel = document.getElementById('tytSbPaxPanel');
  var PAX_SEATED_MAX = 9;

  function updatePaxSummary() {
    var total = paxState.adults + paxState.children + paxState.infants;
    var classOpt = document.querySelector('.tyt-sb-class-opt[data-class="' + paxState.cabinClass + '"]');
    var classLabel = classOpt ? classOpt.textContent : 'Economy';
    document.getElementById('tytSbPaxSummary').textContent = total + ' Passenger' + (total > 1 ? 's' : '') + ' | ' + classLabel;
    document.getElementById('tytSbAdultsInput').value = paxState.adults;
    document.getElementById('tytSbChildrenInput').value = paxState.children;
    document.getElementById('tytSbInfantsInput').value = paxState.infants;
    document.getElementById('tytSbClassInput').value = paxState.cabinClass;
  }

  document.getElementById('tytSbPaxToggle').addEventListener('click', function (e) {
    e.stopPropagation();
    panel.classList.toggle('open');
  });
  document.getElementById('tytSbPaxDone').addEventListener('click', function () {
    panel.classList.remove('open');
  });
  document.addEventListener('click', function (e) {
    if (!document.getElementById('tytSbPaxWrap').contains(e.target)) panel.classList.remove('open');
  });

  panel.querySelectorAll('[data-pax]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var key = btn.dataset.pax;
      var dir = parseInt(btn.dataset.dir, 10);
      var next = paxState[key] + dir;
      // TripJack: adults + children together at most 9; one infant per adult.
      var max = key === 'infants' ? paxState.adults
        : PAX_SEATED_MAX - (key === 'adults' ? paxState.children : paxState.adults);
      var min = key === 'adults' ? 1 : 0;
      if (next < min || next > max) return;
      paxState[key] = next;
      if (paxState.infants > paxState.adults) paxState.infants = paxState.adults;
      ['adults', 'children', 'infants'].forEach(function (k) {
        document.getElementById('tytSb' + k.charAt(0).toUpperCase() + k.slice(1) + 'Val').textContent = paxState[k];
      });
      updatePaxSummary();
    });
  });

  document.querySelectorAll('.tyt-sb-class-opt').forEach(function (opt) {
    opt.addEventListener('click', function () {
      document.querySelectorAll('.tyt-sb-class-opt').forEach(function (o) { o.classList.remove('active'); });
      opt.classList.add('active');
      paxState.cabinClass = opt.dataset.class;
      updatePaxSummary();
    });
  });

  updatePaxSummary();

  // Preferred airlines: ticked boxes → one comma-separated hidden value.
  (function () {
    var wrap = document.getElementById('tytSbAirlines');
    var panel = document.getElementById('tytSbAirlinesPanel');
    var toggle = document.getElementById('tytSbAirlinesToggle');
    var summary = document.getElementById('tytSbAirlinesSummary');
    var input = document.getElementById('tytSbAirlinesInput');
    var opts = panel.querySelectorAll('.tyt-sb-airline-opt');
    var max = parseInt(panel.dataset.max, 10) || 10;

    function sync() {
      var picked = Array.prototype.filter.call(opts, function (o) { return o.checked; });
      input.value = picked.map(function (o) { return o.value; }).join(',');
      summary.textContent = picked.length === 0 ? 'Preferred Airlines'
        : picked.length <= 2 ? picked.map(function (o) { return o.dataset.name; }).join(', ')
        : picked.length + ' airlines';
      opts.forEach(function (o) { o.disabled = !o.checked && picked.length >= max; });
    }

    toggle.addEventListener('click', function () {
      var open = panel.classList.toggle('open');
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    document.addEventListener('click', function (e) {
      if (!wrap.contains(e.target)) { panel.classList.remove('open'); toggle.setAttribute('aria-expanded', 'false'); }
    });
    opts.forEach(function (o) { o.addEventListener('change', sync); });
    document.getElementById('tytSbAirlinesClear').addEventListener('click', function () {
      opts.forEach(function (o) { o.checked = false; });
      sync();
      panel.classList.remove('open');
    });
    sync();
  })();

  document.getElementById('tytSbForm').addEventListener('submit', function (e) {
    document.getElementById('tytSbFrom').value = document.getElementById('tytSbFrom').value.trim().toUpperCase();
    document.getElementById('tytSbTo').value = document.getElementById('tytSbTo').value.trim().toUpperCase();

    var form = e.target;
    form.querySelectorAll('input[data-mc-injected]').forEach(function (el) { el.remove(); });

    // Disabled fields aren't submitted, so this keeps empty values like
    // "preferred_airline=" out of the results URL.
    form.querySelectorAll('input[name], select[name]').forEach(function (el) {
      if (!el.disabled && el.type !== 'radio' && el.type !== 'checkbox' && el.value === '') {
        el.disabled = true;
        el.dataset.emptyOmitted = '1';
      }
    });

    if (document.getElementById('tytSbTripType').value !== 'multi') return;

    function addLeg(idx, from, to, date) {
      [['from', from], ['to', to], ['date', date]].forEach(function (pair) {
        var input = document.createElement('input');
        input.type = 'hidden';
        input.setAttribute('data-mc-injected', '1');
        input.name = 'legs[' + idx + '][' + pair[0] + ']';
        input.value = pair[1];
        form.appendChild(input);
      });
    }

    addLeg(0, document.getElementById('tytSbFrom').value, document.getElementById('tytSbTo').value, document.getElementById('tytSbDepart').value);

    var legRows = multiLegs.querySelectorAll('.tyt-sb-multi-row');
    legRows.forEach(function (row, i) {
      var n = row.dataset.leg;
      var from = (document.getElementById('tytSbMcFrom' + n).value || '').trim().toUpperCase();
      var to = (document.getElementById('tytSbMcTo' + n).value || '').trim().toUpperCase();
      var date = document.getElementById('tytSbMcDate' + n).value;
      if (from && to && date) addLeg(i + 1, from, to, date);
    });
  });

  // Searching feedback (like MMT / Agoda): once the search really goes ahead,
  // lock the button and show a full-screen "Searching flights" screen until
  // the results page loads, so the user can't keep tapping Search.
  var sbForm = document.getElementById('tytSbForm');
  var sbBtn = document.getElementById('tytSbSearchBtn');
  var sbBusy = false;
  sbForm.addEventListener('submit', function (e) {
    if (sbBusy) { e.preventDefault(); return; }
    setTimeout(function () {
      if (e.defaultPrevented) return;
      sbBusy = true;
      if (sbBtn) {
        sbBtn.dataset.label = sbBtn.dataset.label || sbBtn.innerHTML;
        sbBtn.innerHTML = '<span class="tyt-sb-spin"></span>Searching…';
        sbBtn.classList.add('is-busy');
        sbBtn.setAttribute('aria-busy', 'true');
      }
      var val = function (id) { var el = document.getElementById(id); return el ? (el.value || '').trim().toUpperCase() : ''; };
      var from = val('tytSbFrom'), to = val('tytSbTo');
      var multi = (document.getElementById('tytSbTripType') || {}).value === 'multi';
      var dateEl = document.querySelector('#tytSbForm [data-display-for="tytSbDepart"], #tytSbDepartLabel');
      var ov = document.createElement('div');
      ov.className = 'tyt-sb-loading';
      ov.setAttribute('role', 'status');
      ov.setAttribute('aria-live', 'polite');
      ov.innerHTML =
        '<div class="tyt-sb-loading-card">' +
          '<div class="tyt-sb-loading-route"><b></b><span class="tyt-sb-loading-plane">✈</span><b></b></div>' +
          '<p class="tyt-sb-loading-title">Searching the best flights for you</p>' +
          '<p class="tyt-sb-loading-sub">Comparing fares across airlines. This usually takes a few seconds.</p>' +
          '<div class="tyt-sb-loading-bar"><i></i></div>' +
        '</div>';
      var bs = ov.querySelectorAll('.tyt-sb-loading-route b');
      bs[0].textContent = from || '';
      bs[1].textContent = multi ? 'Multi-city' : (to || '');
      if (dateEl && dateEl.textContent.trim()) {
        ov.querySelector('.tyt-sb-loading-sub').textContent = dateEl.textContent.trim() + ' · Comparing fares across airlines…';
      }
      document.body.appendChild(ov);
      document.body.classList.add('tyt-sb-loading-open');
    }, 0);
  });

  // Back-button restores can bring the page back with those fields still disabled.
  window.addEventListener('pageshow', function () {
    sbBusy = false;
    if (sbBtn && sbBtn.dataset.label) {
      sbBtn.innerHTML = sbBtn.dataset.label;
      sbBtn.classList.remove('is-busy');
      sbBtn.removeAttribute('aria-busy');
    }
    document.querySelectorAll('.tyt-sb-loading').forEach(function (n) { n.remove(); });
    document.body.classList.remove('tyt-sb-loading-open');
    document.querySelectorAll('#tytSbForm [data-empty-omitted]').forEach(function (el) {
      el.disabled = false;
      delete el.dataset.emptyOmitted;
    });
  });
})();
