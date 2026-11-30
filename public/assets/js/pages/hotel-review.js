// Moved from resources/views/pages/hotel-review.blade.php
// Rate-hold countdown (TripJack best practice: show a session timer). The
// rate is re-confirmed with the hotel on Continue anyway, so running out
// only changes the message — it never lets a stale price through.
(function () {
  var box = document.getElementById('brRateTimer');
  if (!box) return;
  var left = document.getElementById('brRateTimerLeft');
  var text = document.getElementById('brRateTimerText');
  // Server-relative: the guest's clock may be off.
  var remaining = parseInt(box.dataset.expires, 10) - parseInt(box.dataset.now, 10);
  var start = Date.now();
  (function tick() {
    var secs = Math.max(0, Math.round(remaining - (Date.now() - start) / 1000));
    if (secs <= 0) {
      box.classList.add('urgent');
      text.textContent = 'The rate hold has run out — we’ll re-check the latest price with the hotel when you continue.';
      return;
    }
    left.textContent = Math.floor(secs / 60) + ':' + ('0' + (secs % 60)).slice(-2);
    box.classList.toggle('urgent', secs <= 120);
    setTimeout(tick, 1000);
  })();
})();

(function () {
  // Render the same cancellation-policy content used by the site-wide
  // modal (partials.cancellation-modal), but inline and always visible —
  // matching TripJack's own checkout page instead of hiding it behind a click.
  if (window.renderCancellationPolicyInto) {
    window.renderCancellationPolicyInto(window.hotelReviewPage.policy, {
      bullets: 'brCancelBullets',
      bar: 'brCancelBar',
      ticks: 'brCancelTicks',
      expl: 'brCancelExpl',
      tableBody: 'brCancelTableBody',
    });
  }

  var cancelToggle = document.getElementById('brCancelToggle');
  var cancelBody = document.getElementById('brCancelBody');
  if (cancelToggle && cancelBody) {
    cancelToggle.addEventListener('click', function () {
      cancelToggle.classList.toggle('collapsed');
      cancelBody.classList.toggle('collapsed');
    });
  }

  // ── PAN cards: add / remove, which guests each PAN covers, Personal vs Corporate.
  var panSection = document.getElementById('brPanSection');
  if (panSection) {
    var panList = document.getElementById('brPanList');
    var panTpl = document.getElementById('brPanTpl');
    var panAdd = document.getElementById('brPanAdd');
    var corpNote = panSection.querySelector('.br-pan-corp-note');
    var nextK = panList.children.length;

    // A guest's typed name, e.g. "Ankita Kumari", else "Adult 1 (lead guest)".
    function guestName(key) {
      var p = key.split('-');
      var f = document.querySelector('[name="rooms[' + p[0] + '][travelers][' + p[1] + '][first_name]"]');
      var l = document.querySelector('[name="rooms[' + p[0] + '][travelers][' + p[1] + '][last_name]"]');
      return ((f ? f.value : '') + ' ' + (l ? l.value : '')).trim();
    }
    function isCorporate() {
      var r = panSection.querySelector('input[name="pan_type"]:checked');
      return r && r.value === 'corporate';
    }
    function refresh() {
      var corp = isCorporate();
      var cards = panList.querySelectorAll('.br-pan-card');
      // "Room 2 · Adult 1", plus the name once it's typed: "Room 2 · Adult 1 (Jyoti Pal)".
      function who(key) {
        var el = panSection.querySelector('[data-guest="' + key + '"]');
        var n = guestName(key);
        return (el ? el.dataset.who : key) + (n ? ' (' + n + ')' : '');
      }
      panSection.querySelectorAll('[data-guest]').forEach(function (s) {
        var n = guestName(s.dataset.guest);
        s.textContent = n ? '— ' + n : '';
      });
      cards.forEach(function (card, i) {
        var chosen = Array.prototype.filter.call(card.querySelectorAll('.br-pan-guest input'), function (c) { return c.checked; });
        card.querySelector('.br-pan-guests-text').textContent = chosen.length
          ? chosen.length + (chosen.length === 1 ? ' guest' : ' guests') + ' · change'
          : 'None chosen';
        // One line per guest: "Room 1 · Adult 1 | Ankita Kumari | ABCPE1234F".
        var holders = card.querySelector('.br-pan-holders');
        if (holders) {
          var panNo = (card.querySelector('input[name$="[number]"]').value || '').toUpperCase();
          holders.innerHTML = '';
          chosen.forEach(function (c) {
            var li = document.createElement('li');
            var w = document.createElement('span'); w.className = 'br-pan-holder-who';
            w.textContent = panSection.querySelector('[data-guest="' + c.value + '"]').dataset.who;
            var n = document.createElement('span'); n.className = 'br-pan-holder-name';
            n.textContent = guestName(c.value) || 'Name not entered yet';
            var p = document.createElement('span'); p.className = 'br-pan-holder-pan';
            p.textContent = panNo || 'PAN —';
            li.append(w, n, p);
            holders.appendChild(li);
          });
          holders.hidden = corp || chosen.length === 0;
        }
        var whose = card.querySelector('.br-pan-whose');
        if (whose) {
          var first = chosen.length ? panSection.querySelector('[data-guest="' + chosen[0].value + '"]').dataset.who : '';
          whose.textContent = first ? '(' + first + (chosen.length > 1 ? ' + ' + (chosen.length - 1) + ' more' : '') + ')' : '';
        }
        // Name as per PAN follows the first chosen guest until the guest types it themselves.
        var nameInput = card.querySelector('.br-pan-name');
        if (chosen.length && (nameInput.value === '' || nameInput.dataset.auto === '1')) {
          var n = guestName(chosen[0].value);
          if (n) { nameInput.value = n; nameInput.dataset.auto = '1'; }
        }
        // Corporate: one company PAN for everyone, so only the first card and no guest picker.
        card.hidden = corp && i > 0;
        card.querySelectorAll('input').forEach(function (inp) { inp.disabled = corp && i > 0; });
        card.querySelector('.br-pan-guests').hidden = corp;
        card.querySelector('.br-pan-remove').hidden = cards.length < 2 || corp;
      });
      // Never more PANs than guests.
      if (panAdd) panAdd.hidden = corp || cards.length >= Number(panSection.dataset.guests || 0);
      if (corpNote) corpNote.hidden = !corp;
    }

    panSection.addEventListener('change', function (e) {
      var t = e.target;
      // A guest can be on one PAN only: ticking them here unticks them elsewhere.
      if (t.matches('.br-pan-guest input') && t.checked) {
        panList.querySelectorAll('.br-pan-guest input[value="' + t.value + '"]').forEach(function (o) { if (o !== t) o.checked = false; });
      }
      refresh();
    });
    panSection.addEventListener('input', function (e) {
      if (e.target.matches('.br-pan-name')) e.target.dataset.auto = '';
      if (e.target.matches('input[name$="[number]"]')) { e.target.value = e.target.value.toUpperCase(); refresh(); }
    });
    panSection.addEventListener('click', function (e) {
      var rm = e.target.closest('.br-pan-remove');
      if (rm && panList.children.length > 1) { rm.closest('.br-pan-card').remove(); refresh(); }
    });
    // A personal PAN must cover at least one guest (blocks the submit with a message on that card).
    var bookForm = document.getElementById('brBookForm');
    if (bookForm) bookForm.addEventListener('submit', function (e) {
      if (isCorporate()) return;
      var empty = Array.prototype.find.call(panList.querySelectorAll('.br-pan-card'), function (c) {
        return !c.querySelector('.br-pan-guest input:checked');
      });
      if (empty) {
        e.preventDefault(); e.stopImmediatePropagation();
        var d = empty.querySelector('.br-pan-guests'); d.open = true;
        empty.querySelector('.br-pan-guests-text').textContent = 'Choose at least one guest for this PAN, or remove it';
        empty.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    }, true);
    if (panAdd) panAdd.addEventListener('click', function () {
      var wrap = document.createElement('div');
      wrap.innerHTML = panTpl.innerHTML.replace(/__K__/g, String(nextK++));
      var card = wrap.firstElementChild;
      panList.appendChild(card);
      card.querySelector('.br-pan-guests').open = true;
      refresh();
      card.querySelector('.br-pan-name').focus();
    });
    // Guest names typed above show up on the PAN cards as they're typed.
    document.querySelectorAll('[name$="[first_name]"], [name$="[last_name]"]').forEach(function (inp) {
      inp.addEventListener('input', refresh);
      inp.addEventListener('change', refresh);
    });
    panList.querySelectorAll('.br-pan-name').forEach(function (n) { if (n.value === '') n.dataset.auto = '1'; });
    refresh();
  }

  var form = document.getElementById('brBookForm');
  var btn = document.getElementById('brSubmitBtn');
  if (!form || !btn) return;
  form.addEventListener('submit', function () {
    if (!form.checkValidity()) return;
    btn.classList.add('loading');
    btn.disabled = true;
  });

  // A bfcache restore (e.g. browser Back after this form redirected
  // elsewhere) would otherwise bring back the disabled/spinning button
  // with no way to submit again.
  window.addEventListener('pageshow', function () {
    btn.classList.remove('loading');
    btn.disabled = false;
  });

  document.querySelectorAll('.br-saved-picker').forEach(function (picker) {
    picker.addEventListener('change', function () {
      var traveler = picker.closest('.br-traveler');
      if (!traveler) return;
      var option = picker.options[picker.selectedIndex];
      if (!option || !option.value) return;

      var firstName = option.getAttribute('data-first-name') || '';
      var lastName = option.getAttribute('data-last-name') || '';
      var gender = option.getAttribute('data-gender') || '';
      var passport = option.getAttribute('data-passport') || '';
      var isChild = picker.getAttribute('data-is-child') === '1';

      var firstNameField = traveler.querySelector('[data-field="first_name"]');
      if (firstNameField) firstNameField.value = firstName;

      var lastNameField = traveler.querySelector('[data-field="last_name"]');
      if (lastNameField) lastNameField.value = lastName;

      var passportField = traveler.querySelector('[data-field="passport_number"]');
      if (passportField && passport) passportField.value = passport;

      var titleField = traveler.querySelector('[data-field="title"]');
      if (titleField && gender) {
        var title = '';
        if (gender === 'Male') title = isChild ? 'Master' : 'Mr';
        else if (gender === 'Female') title = isChild ? 'Miss' : 'Ms';
        if (title && Array.prototype.some.call(titleField.options, function (o) { return o.value === title; })) {
          titleField.value = title;
        }
      }
    });
  });
})();
