// Moved from resources/views/partials/cab-search-widget.blade.php
(function () {
  var form = document.getElementById('cabSearchForm');
  if (!form) return;
  var placesUrl = window.cabSearchWidget.placesUrl;
  var errorBox = form.querySelector('.cab-sb-error');

  // Round trip: shown once "Add return" is clicked.
  var returnField = form.querySelector('.cab-sb-return');
  var returnInput = form.querySelector('#cabReturn');
  var tripInput = form.querySelector('input[name="trip"]');
  // ── Date & time picker ───────────────────────────────────────────
  var MONTHS = ['January','February','March','April','May','June','July','August','September','October','November','December'];
  var pad = function (n) { return (n < 10 ? '0' : '') + n; };
  var parse = function (v) { var m = /^(\d{4})-(\d\d)-(\d\d)T(\d\d):(\d\d)/.exec(v || ''); return m ? new Date(+m[1], m[2] - 1, +m[3], +m[4], +m[5]) : null; };
  var fmt = function (d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes()); };
  var label = function (d) {
    var h = d.getHours() % 12 || 12;
    return d.toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' }) + ' · ' + h + ':' + pad(d.getMinutes()) + ' ' + (d.getHours() < 12 ? 'AM' : 'PM');
  };
  var pickers = [];

  form.querySelectorAll('.cab-dt').forEach(function (field) {
    var btn = field.querySelector('.cab-dt-btn');
    var input = field.querySelector('input[type="hidden"]');
    var after = field.dataset.after ? document.getElementById(field.dataset.after) : null;
    var pop = document.createElement('div');
    pop.className = 'cab-dt-pop';
    pop.setAttribute('role', 'dialog');
    pop.setAttribute('aria-label', 'Choose date and time');
    field.appendChild(pop);
    var view, draft;

    function minDate() {
      var min = parse(field.dataset.min);
      var a = after && parse(after.value);
      if (a) { a = new Date(a.getTime() + 30 * 60000); if (!min || a > min) min = a; }
      return min;
    }
    function show() {
      var d = parse(input.value);
      btn.textContent = d ? label(d) : 'Select date & time';
      btn.classList.toggle('is-empty', !d);
    }
    function render() {
      var min = minDate(), y = view.getFullYear(), m = view.getMonth();
      var first = new Date(y, m, 1).getDay(), days = new Date(y, m + 1, 0).getDate();
      var today = new Date(); today.setHours(0, 0, 0, 0);
      var minDay = min ? new Date(min.getFullYear(), min.getMonth(), min.getDate()) : today;
      var html = '<div class="cab-dt-head"><button type="button" class="cab-dt-nav" data-nav="-1" aria-label="Previous month"' + (new Date(y, m, 1) <= new Date(minDay.getFullYear(), minDay.getMonth(), 1) ? ' disabled' : '') + '>‹</button>'
        + '<span class="cab-dt-month">' + MONTHS[m] + ' ' + y + '</span><button type="button" class="cab-dt-nav" data-nav="1" aria-label="Next month">›</button></div><div class="cab-dt-grid">';
      ['Su','Mo','Tu','We','Th','Fr','Sa'].forEach(function (w) { html += '<span class="cab-dt-dow">' + w + '</span>'; });
      for (var i = 0; i < first; i++) html += '<span></span>';
      for (var dd = 1; dd <= days; dd++) {
        var day = new Date(y, m, dd);
        var cls = 'cab-dt-day' + (+day === +today ? ' today' : '') + (draft && draft.getFullYear() === y && draft.getMonth() === m && draft.getDate() === dd ? ' sel' : '');
        html += '<button type="button" class="' + cls + '" data-day="' + dd + '"' + (day < minDay ? ' disabled' : '') + '>' + dd + '</button>';
      }
      var h = draft.getHours(), h12 = h % 12 || 12, pm = h >= 12;
      html += '</div><div class="cab-dt-time"><span class="cab-dt-time-lbl">Time</span><select data-h aria-label="Hour">';
      for (var hh = 1; hh <= 12; hh++) html += '<option' + (hh === h12 ? ' selected' : '') + '>' + hh + '</option>';
      html += '</select><select data-mi aria-label="Minutes">';
      for (var mi = 0; mi < 60; mi += 15) html += '<option value="' + mi + '"' + (mi === draft.getMinutes() - draft.getMinutes() % 15 ? ' selected' : '') + '>' + pad(mi) + '</option>';
      html += '</select><span class="cab-dt-ampm"><button type="button" data-ap="am" class="' + (pm ? '' : 'on') + '">AM</button><button type="button" data-ap="pm" class="' + (pm ? 'on' : '') + '">PM</button></span></div>'
        + '<div class="cab-dt-foot"><span class="cab-dt-note">' + (min ? 'Earliest: ' + label(min) : '') + '</span><button type="button" class="cab-dt-done">Done</button></div>';
      pop.innerHTML = html;
    }
    function setTime() {
      var h = +pop.querySelector('[data-h]').value % 12 + (pop.querySelector('[data-ap="pm"]').classList.contains('on') ? 12 : 0);
      draft.setHours(h, +pop.querySelector('[data-mi]').value, 0, 0);
    }
    function open() {
      pickers.forEach(function (p) { if (p !== api) p.close(); });
      var min = minDate();
      draft = parse(input.value) || new Date((min || new Date()).getTime());
      if (min && draft < min) draft = new Date(min.getTime());
      draft.setMinutes(Math.ceil(draft.getMinutes() / 15) * 15, 0, 0);
      view = new Date(draft.getFullYear(), draft.getMonth(), 1);
      render();
      pop.classList.add('open');
      btn.setAttribute('aria-expanded', 'true');
    }
    function close() { pop.classList.remove('open'); btn.setAttribute('aria-expanded', 'false'); }
    function commit() {
      setTime();
      var min = minDate();
      if (min && draft < min) { draft = new Date(min.getTime()); draft.setMinutes(Math.ceil(draft.getMinutes() / 15) * 15, 0, 0); }
      input.value = fmt(draft);
      show();
      close();
      // A pickup moved past the return pushes the return on too.
      pickers.forEach(function (p) { if (p.after === input) p.check(); });
    }

    pop.addEventListener('click', function (e) {
      e.stopPropagation();
      var t = e.target.closest('button');
      if (!t || t.disabled) return;
      if (t.dataset.nav) { view.setMonth(view.getMonth() + +t.dataset.nav); setTime(); render(); }
      else if (t.dataset.day) { setTime(); draft.setFullYear(view.getFullYear(), view.getMonth(), +t.dataset.day); render(); }
      else if (t.dataset.ap) { pop.querySelectorAll('[data-ap]').forEach(function (b) { b.classList.toggle('on', b === t); }); }
      else if (t.classList.contains('cab-dt-done')) { commit(); btn.focus(); }
    });
    pop.addEventListener('keydown', function (e) { if (e.key === 'Escape') { close(); btn.focus(); } });
    btn.addEventListener('click', function (e) { e.stopPropagation(); pop.classList.contains('open') ? close() : open(); });

    var api = {
      close: close, open: open, after: after,
      check: function () { var d = parse(input.value), min = minDate(); if (d && min && d < min) { input.value = fmt(min); show(); } },
    };
    pickers.push(api);
    field.cabPicker = api;
    show();
  });
  document.addEventListener('click', function (e) { if (!e.target.closest('.cab-dt')) pickers.forEach(function (p) { p.close(); }); });

  // ── Swap pickup and drop ─────────────────────────────────────────
  form.querySelector('.cab-sb-swap').addEventListener('click', function () {
    [['from', 'to'], ['from_id', 'to_id']].forEach(function (pair) {
      var a = form.elements[pair[0]], b = form.elements[pair[1]], t = a.value;
      a.value = b.value; b.value = t;
    });
  });

  // ── Passengers & bags ────────────────────────────────────────────
  var paxField = form.querySelector('.cab-sb-pax');
  var paxBtn = paxField.querySelector('.cab-pax-btn');
  var paxPop = paxField.querySelector('.cab-pax-pop');
  function paxShow() {
    var p = +form.elements.passengers.value, b = +form.elements.bags.value;
    paxBtn.textContent = p + (p === 1 ? ' Passenger' : ' Passengers') + ', ' + b + (b === 1 ? ' Bag' : ' Bags');
    paxPop.querySelectorAll('.cab-pax-row').forEach(function (row) {
      var v = +form.elements[row.dataset.key].value;
      row.querySelector('span').textContent = v;
      row.querySelector('[data-step="-1"]').disabled = v <= +row.dataset.min;
      row.querySelector('[data-step="1"]').disabled = v >= +row.dataset.max;
    });
  }
  function paxClose() { paxPop.classList.remove('open'); paxBtn.setAttribute('aria-expanded', 'false'); }
  paxBtn.addEventListener('click', function (e) {
    e.stopPropagation();
    pickers.forEach(function (p) { p.close(); });
    var open = !paxPop.classList.contains('open');
    paxPop.classList.toggle('open', open);
    paxBtn.setAttribute('aria-expanded', String(open));
  });
  paxPop.addEventListener('click', function (e) {
    e.stopPropagation();
    var t = e.target.closest('button');
    if (!t) return;
    if (t.dataset.step) {
      var row = t.closest('.cab-pax-row'), input = form.elements[row.dataset.key];
      input.value = Math.max(+row.dataset.min, Math.min(+row.dataset.max, +input.value + +t.dataset.step));
      paxShow();
    } else if (t.classList.contains('cab-pax-done')) { paxClose(); paxBtn.focus(); }
  });
  paxPop.addEventListener('keydown', function (e) { if (e.key === 'Escape') { paxClose(); paxBtn.focus(); } });
  document.addEventListener('click', function (e) { if (!e.target.closest('.cab-sb-pax')) paxClose(); });
  paxShow();

  form.querySelector('.cab-sb-addreturn').addEventListener('click', function (e) {
    e.stopPropagation();
    returnField.classList.remove('is-off');
    returnInput.disabled = false;
    this.hidden = true;
    tripInput.value = 'roundtrip';
    returnField.cabPicker.open();
  });

  // Place suggestions (TripJack Location Search API) — a place counts only once picked from the list.
  var placeCache = {}; // shared by the pickup and drop boxes for this visit
  form.querySelectorAll('.cab-sb-place').forEach(function (field) {
    var input = field.querySelector('.cab-sb-input');
    var hidden = field.querySelector('input[type="hidden"]');
    var list = field.querySelector('.cab-sb-ac');
    var timer, active = -1, lastQuery = '';

    function close() { list.classList.remove('open'); active = -1; }
    function render(places) {
      list.innerHTML = '';
      if (!places.length) {
        list.innerHTML = '<div class="cab-sb-ac-empty">No places found. Try another name.</div>';
      }
      places.forEach(function (p) {
        var b = document.createElement('button');
        b.type = 'button';
        b.setAttribute('role', 'option');
        b.textContent = p.label;
        b.addEventListener('mousedown', function (e) { e.preventDefault(); pick(p); });
        list.appendChild(b);
      });
      list.classList.add('open');
    }
    function pick(p) { input.value = p.label; hidden.value = p.id; close(); }

    var controller = null;
    function status(text) {
      list.innerHTML = '<div class="cab-sb-ac-empty cab-sb-ac-loading"><span class="cab-sb-ac-spin" aria-hidden="true"></span>' + text + '</div>';
      list.classList.add('open');
    }

    input.addEventListener('input', function () {
      hidden.value = '';
      var q = input.value.trim();
      var key = q.toLowerCase().replace(/\s+/g, ' ');
      clearTimeout(timer);
      if (q.length < 3) { close(); return; }
      lastQuery = key;

      // Already looked up during this visit: show at once.
      if (placeCache[key]) { render(placeCache[key]); return; }

      // Show that something is happening straight away, not a blank box.
      status('Searching places…');
      timer = setTimeout(function () {
        if (controller) controller.abort(); // a reply to older letters is no longer needed
        controller = window.AbortController ? new AbortController() : null;
        fetch(placesUrl + '?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' }, signal: controller ? controller.signal : undefined })
          .then(function (r) { return r.json(); })
          .then(function (d) {
            var places = d.places || [];
            if (places.length) placeCache[key] = places;
            if (key !== lastQuery) return;
            if (!places.length && d.message) { status(d.message); return; }
            render(places);
          })
          .catch(function (err) { if (!err || err.name !== 'AbortError') { if (key === lastQuery) status('Couldn\'t load places. Please type again.'); } });
      }, 200);
    });
    input.addEventListener('keydown', function (e) {
      var items = list.querySelectorAll('button');
      if (!list.classList.contains('open') || !items.length) return;
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        active = (active + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
        items.forEach(function (it, i) { it.classList.toggle('hover', i === active); });
      } else if (e.key === 'Enter' && active >= 0) {
        e.preventDefault();
        items[active].dispatchEvent(new MouseEvent('mousedown'));
      } else if (e.key === 'Escape') {
        close();
      }
    });
    input.addEventListener('blur', function () { setTimeout(close, 150); });

    // Prefilled by name only (e.g. "Add Cab" for a flight): show the matching
    // places so the guest picks the exact one with one click.
    if (form.dataset.suggest === '1' && !hidden.value && input.value.trim().length >= 3) {
      input.focus({ preventScroll: true });
      input.dispatchEvent(new Event('input'));
    }
  });

  form.addEventListener('submit', function (e) {
    var msg = '';
    if (!form.from_id.value) msg = 'Please choose your pickup place from the suggestions.';
    else if (!form.to_id.value) msg = 'Please choose your drop place from the suggestions.';
    else if (!form.pickup.value) msg = 'Please choose a pickup date and time.';
    else if (tripInput.value === 'roundtrip' && !returnInput.value) msg = 'Please choose a return date and time.';
    if (msg) {
      e.preventDefault();
      errorBox.textContent = msg;
      errorBox.hidden = false;
      return;
    }
    // Recent searches (this browser only), newest first, 6 kept.
    try {
      var keys = ['journey', 'trip', 'from', 'from_id', 'to', 'to_id', 'pickup', 'return', 'passengers', 'bags'];
      var entry = {};
      keys.forEach(function (k) { var el = form.elements[k]; if (el && !el.disabled && el.value) entry[k] = el.value; });
      var list = JSON.parse(localStorage.getItem('tytCabRecent') || '[]').filter(function (r) {
        return !(r.from_id === entry.from_id && r.to_id === entry.to_id && r.pickup === entry.pickup);
      });
      list.unshift(entry);
      localStorage.setItem('tytCabRecent', JSON.stringify(list.slice(0, 6)));
    } catch (err) { /* storage off: nothing to remember */ }

    form.querySelector('.cab-sb-search-btn').disabled = true;
    form.querySelector('.cab-sb-search-btn').textContent = 'Searching…';
  });
})();
