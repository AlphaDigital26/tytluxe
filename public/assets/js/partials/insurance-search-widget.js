// Travel insurance search bar (partials/insurance-search-widget): plan tabs,
// destination picker with chips, and the travellers' dates of birth.
(function () {
  var form = document.getElementById('insSearchForm');
  if (!form) return;
  var cfg = window.insSearchWidget || {};
  var regions = cfg.regions || {};
  var countries = cfg.countries || {};
  var errorBox = form.querySelector('.ins-sb-error');

  // ── Plan tabs: show the fields each plan needs ──────────────────────
  function plan() { var r = form.querySelector('input[name="plan"]:checked'); return r ? r.value : 'single'; }
  function applyPlan() {
    var p = plan();
    form.querySelectorAll('[data-plan-only]').forEach(function (el) {
      var on = el.dataset.planOnly === p;
      el.hidden = !on;
      el.querySelectorAll('input,select').forEach(function (i) { i.disabled = !on; });
    });
    form.querySelectorAll('[data-plan-note]').forEach(function (el) { el.hidden = el.dataset.planNote !== p; });
    // Annual cover is sold by region; student cover is one country.
    chips().forEach(function (c) {
      var k = c.dataset.key;
      if ((p === 'annual' && !regions[k]) || (p === 'student' && regions[k])) c.remove();
    });
    if (p === 'student') chips().slice(1).forEach(function (c) { c.remove(); });
    updatePlaceholder();
  }
  form.querySelectorAll('input[name="plan"]').forEach(function (r) { r.addEventListener('change', applyPlan); });

  // ── Destinations ───────────────────────────────────────────────────
  var chipBox = document.getElementById('insChips');
  var input = document.getElementById('insDestInput');
  var list = document.getElementById('insDestList');
  var active = -1;

  function chips() { return Array.prototype.slice.call(chipBox.querySelectorAll('.ins-chip')); }
  function chosen() { return chips().map(function (c) { return c.dataset.key; }); }
  function updatePlaceholder() {
    var p = plan();
    input.placeholder = chosen().length ? (p === 'student' ? '' : 'Add another') : (p === 'annual' ? 'Choose a region' : (p === 'student' ? 'Country of study' : 'Country or region'));
    input.disabled = p === 'student' && chosen().length >= 1;
  }

  function addChip(key, name) {
    if (chosen().indexOf(key) !== -1) return;
    if (plan() === 'student') chips().forEach(function (c) { c.remove(); });
    var chip = document.createElement('span');
    chip.className = 'ins-chip';
    chip.dataset.key = key;
    chip.appendChild(document.createTextNode(name));
    var x = document.createElement('button');
    x.type = 'button'; x.setAttribute('aria-label', 'Remove ' + name); x.innerHTML = '&times;';
    var hidden = document.createElement('input');
    hidden.type = 'hidden'; hidden.name = 'destinations[]'; hidden.value = key;
    chip.appendChild(x); chip.appendChild(hidden);
    chipBox.insertBefore(chip, input);
    input.value = '';
    closeList();
    updatePlaceholder();
    if (!input.disabled) input.focus();
  }

  chipBox.addEventListener('click', function (e) {
    var x = e.target.closest('.ins-chip button');
    if (x) { x.closest('.ins-chip').remove(); updatePlaceholder(); input.focus(); }
  });

  function matches(q) {
    q = q.trim().toLowerCase();
    var p = plan(), taken = chosen(), out = [];
    var add = function (group, map) {
      Object.keys(map).forEach(function (k) {
        var n = map[k];
        if (taken.indexOf(k) !== -1) return;
        if (!q || n.toLowerCase().indexOf(q) !== -1 || k.toLowerCase() === q) out.push({ key: k, name: n, group: group });
      });
    };
    if (p !== 'student') add('Regions', regions);
    if (p !== 'annual' && q) add('Countries', countries);
    return out.slice(0, 40);
  }

  function render() {
    var items = matches(input.value);
    list.innerHTML = '';
    active = -1;
    if (!items.length) {
      if (!input.value.trim()) { closeList(); return; }
      var none = document.createElement('div'); none.className = 'ins-ac-empty';
      none.textContent = plan() === 'annual' ? 'Annual cover is sold by region: Asia, Europe, Schengen, Middle East or USA & Canada.' : 'No matching country or region.';
      list.appendChild(none);
    }
    var lastGroup = null;
    items.forEach(function (it, i) {
      if (it.group !== lastGroup) {
        var g = document.createElement('div'); g.className = 'ins-ac-group'; g.textContent = it.group; list.appendChild(g); lastGroup = it.group;
      }
      var row = document.createElement('div');
      row.className = 'ins-ac-item'; row.setAttribute('role', 'option'); row.id = 'insDestOpt' + i;
      row.dataset.key = it.key; row.dataset.name = it.name;
      row.appendChild(document.createTextNode(it.name));
      var code = document.createElement('small'); code.textContent = it.key; row.appendChild(code);
      row.addEventListener('mousedown', function (e) { e.preventDefault(); addChip(it.key, it.name); });
      list.appendChild(row);
    });
    list.classList.add('open');
    input.setAttribute('aria-expanded', 'true');
  }
  function closeList() { list.classList.remove('open'); input.setAttribute('aria-expanded', 'false'); input.removeAttribute('aria-activedescendant'); }
  function move(step) {
    var rows = list.querySelectorAll('.ins-ac-item');
    if (!rows.length) return;
    if (active >= 0) rows[active].classList.remove('active');
    active = (active + step + rows.length) % rows.length;
    rows[active].classList.add('active');
    rows[active].scrollIntoView({ block: 'nearest' });
    input.setAttribute('aria-activedescendant', rows[active].id);
  }

  input.addEventListener('input', render);
  input.addEventListener('focus', render);
  input.addEventListener('blur', function () { setTimeout(closeList, 120); });
  input.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowDown') { e.preventDefault(); move(1); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); move(-1); }
    else if (e.key === 'Enter') {
      var rows = list.querySelectorAll('.ins-ac-item');
      var pick = rows[active >= 0 ? active : 0];
      if (list.classList.contains('open') && pick) { e.preventDefault(); addChip(pick.dataset.key, pick.dataset.name); }
    } else if (e.key === 'Escape') { closeList(); }
    else if (e.key === 'Backspace' && !input.value) { var c = chips().pop(); if (c) { c.remove(); updatePlaceholder(); } }
  });

  // ── Dates: the end can't be before the start ───────────────────────
  var start = document.getElementById('insStart');
  var end = document.getElementById('insEnd');
  start.addEventListener('change', function () {
    end.min = start.value;
    if (end.value && end.value < start.value) end.value = start.value;
  });
  if (start.value) end.min = start.value;

  // ── Travellers ─────────────────────────────────────────────────────
  var paxBtn = form.querySelector('.ins-pax-btn');
  var paxText = document.getElementById('insPaxBtnText');
  var pop = form.querySelector('.ins-pax-pop');
  var paxList = document.getElementById('insPaxList');
  var addBtn = form.querySelector('.ins-pax-add');
  var max = cfg.maxTravellers || 10;

  function rows() { return paxList.querySelectorAll('li'); }
  function relabel() {
    rows().forEach(function (li, i) {
      li.querySelector('label span').textContent = 'Traveller ' + (i + 1);
      li.querySelector('.ins-pax-remove').setAttribute('aria-label', 'Remove traveller ' + (i + 1));
    });
    var n = rows().length;
    var missing = Array.prototype.filter.call(paxList.querySelectorAll('input'), function (i) { return !i.value; }).length;
    paxText.textContent = n + (n === 1 ? ' traveller' : ' travellers') + (missing ? ' · add dates of birth' : '');
    paxText.classList.toggle('is-missing', missing > 0);
    addBtn.disabled = n >= max;
  }
  function openPop(open) {
    pop.classList.toggle('open', open);
    paxBtn.setAttribute('aria-expanded', String(open));
    if (open) { var first = Array.prototype.find.call(paxList.querySelectorAll('input'), function (i) { return !i.value; }); (first || paxList.querySelector('input')).focus(); }
  }
  paxBtn.addEventListener('click', function () { openPop(!pop.classList.contains('open')); });
  form.querySelector('.ins-pax-done').addEventListener('click', function () { openPop(false); paxBtn.focus(); });
  addBtn.addEventListener('click', function () {
    if (rows().length >= max) return;
    var li = rows()[0].cloneNode(true);
    li.querySelector('input').value = '';
    paxList.appendChild(li);
    relabel();
    li.querySelector('input').focus();
  });
  paxList.addEventListener('click', function (e) {
    var x = e.target.closest('.ins-pax-remove');
    if (x && rows().length > 1) { x.closest('li').remove(); relabel(); }
  });
  paxList.addEventListener('change', relabel);
  document.addEventListener('click', function (e) { if (!e.target.closest('.ins-sb-pax')) openPop(false); });
  pop.addEventListener('keydown', function (e) { if (e.key === 'Escape') { openPop(false); paxBtn.focus(); } });

  // ── Submit: catch the obvious mistakes before asking TripJack ──────
  form.addEventListener('submit', function (e) {
    var msg = null;
    var dobs = Array.prototype.map.call(paxList.querySelectorAll('input'), function (i) { return i.value; });
    if (!chosen().length) msg = 'Please choose where you are travelling.';
    else if (!start.value) msg = 'Please choose when the cover starts.';
    else if (plan() === 'single' && (!end.value || end.value < start.value)) msg = 'Please choose an end date on or after the start date.';
    else if (dobs.some(function (d) { return !d; })) { msg = 'Please enter every traveller\'s date of birth.'; openPop(true); }
    if (msg) {
      e.preventDefault();
      errorBox.textContent = msg; errorBox.hidden = false;
      return;
    }
    errorBox.hidden = true;
    form.querySelector('.ins-sb-search-btn').disabled = true;
    form.querySelector('.ins-sb-search-btn').textContent = 'Finding plans…';
  });
  // Back/forward cache: re-enable the button.
  window.addEventListener('pageshow', function () { var b = form.querySelector('.ins-sb-search-btn'); b.disabled = false; b.textContent = 'Find Plans'; });

  applyPlan();
  relabel();
})();
