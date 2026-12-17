// Moved from resources/views/profile/history.blade.php
(function() {
  const backdrop = document.getElementById('bdModalBackdrop');
  if (!backdrop) return;

  var ICONS = {
    calendar: '<path d="M8 2v4M16 2v4M3 10h18"/><rect x="3" y="4" width="18" height="18" rx="2"/>',
    people: '<path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/>',
    seat: '<path d="M6 4v9a2 2 0 002 2h8M8 15l-2 6M16 15l2 6M6 11h10"/>',
    bed: '<path d="M2 20v-8a2 2 0 012-2h16a2 2 0 012 2v8M2 16h20M6 10V6h5v4"/>',
    moon: '<path d="M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z"/>'
  };
  var NOTICES = {
    pending_payment: 'Payment for this booking is not complete yet, so it is not confirmed.',
    payment_failed: 'The payment did not go through. No booking was made.',
    failed_needs_review: 'Something went wrong after payment. Our team is checking it and will contact you.'
  };

  function el(tag, cls, text) {
    var n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text != null) n.textContent = text;
    return n;
  }
  function show(id, on) { document.getElementById(id).hidden = !on; }
  function setText(id, v) { document.getElementById(id).textContent = v || ''; }

  function openModal(data) {
    var cur = data.currency || '₹';
    var img = document.getElementById('bdModalImg');
    img.src = data.imageUrl || '';
    setText('bdModalTitle', data.title);
    setText('bdModalLocation', data.location);
    show('bdModalLocation', !!data.location);

    var statusEl = document.getElementById('bdModalStatus');
    statusEl.textContent = data.status || '';
    statusEl.className = 'bd-modal-status';
    if (['cancelled', 'refunded', 'failed_needs_review', 'payment_failed'].includes(data.statusRaw)) statusEl.classList.add('bd-modal-status--bad');
    else if (['pending_payment', 'cancellation_pending'].includes(data.statusRaw)) statusEl.classList.add('bd-modal-status--neutral');

    // Reference + PNR, with one copy button for the reference.
    setText('bdModalRef', data.reference || '—');
    show('bdModalPnrWrap', !!data.pnr);
    setText('bdModalPnr', data.pnr);
    var copy = document.getElementById('bdModalCopy');
    copy.textContent = 'Copy';
    copy.onclick = function () {
      if (!navigator.clipboard || !data.reference) return;
      navigator.clipboard.writeText(data.reference).then(function () { copy.textContent = 'Copied'; });
    };

    // A plain-words note for anything that is not simply "booked".
    var notice = NOTICES[data.statusRaw] || data.cancellationReason || '';
    var noticeEl = document.getElementById('bdModalNotice');
    noticeEl.textContent = notice;
    noticeEl.hidden = !notice;
    noticeEl.classList.toggle('is-bad', ['payment_failed', 'failed_needs_review', 'cancelled', 'refunded'].includes(data.statusRaw));

    // Flight legs: DEL 06:10 ──✈── 08:25 CCU
    var flights = document.getElementById('bdModalFlights');
    flights.innerHTML = '';
    (data.flights || []).forEach(function (f) {
      var row = el('div', 'bd-flight');
      var top = el('div', 'bd-flight-top');
      top.appendChild(el('span', 'bd-flight-airline', f.airline));
      top.appendChild(el('span', 'bd-flight-no', [f.number, f.date].filter(Boolean).join(' · ')));
      row.appendChild(top);
      var line = el('div', 'bd-flight-line');
      var from = el('div', 'bd-flight-end');
      from.appendChild(el('b', null, f.departs || '—'));
      from.appendChild(el('span', null, f.from + (f.fromCity ? ' · ' + f.fromCity : '')));
      var to = el('div', 'bd-flight-end bd-flight-end--to');
      to.appendChild(el('b', null, f.arrives || '—'));
      to.appendChild(el('span', null, f.to + (f.toCity ? ' · ' + f.toCity : '')));
      line.appendChild(from);
      var path = el('div', 'bd-flight-path'); path.appendChild(el('i', null, '✈')); line.appendChild(path);
      line.appendChild(to);
      row.appendChild(line);
      flights.appendChild(row);
    });
    flights.hidden = !(data.flights || []).length;

    // Key facts as small tiles.
    var facts = document.getElementById('bdModalFacts');
    facts.innerHTML = '';
    (data.facts || []).forEach(function (f) {
      var tile = el('div', 'bd-modal-stat');
      var icon = el('div', 'bd-modal-stat-icon');
      icon.innerHTML = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + (ICONS[f[2]] || ICONS.calendar) + '</svg>';
      var txt = el('div');
      txt.appendChild(el('div', 'bd-modal-label', f[0]));
      txt.appendChild(el('div', 'bd-modal-value', f[1]));
      tile.appendChild(icon);
      tile.appendChild(txt);
      facts.appendChild(tile);
    });

    show('bdModalGuestSection', !!data.leadGuestName);
    setText('bdModalGuestName', data.leadGuestName);
    setText('bdModalGuestContact', [data.guestEmail, data.guestPhone].filter(Boolean).join('  ·  '));

    show('bdModalRequestSection', !!data.specialRequests);
    setText('bdModalRequestText', data.specialRequests);

    // Payment summary.
    var rows = document.getElementById('bdModalPriceRows');
    rows.innerHTML = '';
    [[data.baseLabel || 'Base price', data.baseAmount, ''], ['Taxes & fees', data.taxAmount, ''], ['Discount', data.discountAmount, 'bd-modal-price-discount']].forEach(function (r) {
      if (!r[1]) return;
      var row = el('div', 'bd-modal-price-row ' + r[2]);
      row.appendChild(el('span', null, r[0]));
      row.appendChild(el('span', null, (r[2] ? '− ' : '') + cur + r[1]));
      rows.appendChild(row);
    });
    var unpaid = ['pending_payment', 'payment_failed'].includes(data.statusRaw);
    show('bdModalTotalWrap', !!data.total);
    setText('bdModalTotalLabel', data.statusRaw === 'refunded' ? 'Total refunded' : (unpaid ? 'Amount due' : 'Total paid'));
    setText('bdModalTotal', data.total ? cur + data.total : '');
    show('bdModalPriceSection', rows.children.length > 0 || !!data.total);

    var eticket = document.getElementById('bdModalETicketLink');
    eticket.hidden = !data.eticketUrl;
    eticket.href = data.eticketUrl || '#';
    var invoice = document.getElementById('bdModalInvoiceLink');
    invoice.hidden = !data.invoiceUrl;
    invoice.href = data.invoiceUrl || '#';
    show('bdModalActions', !!(data.eticketUrl || data.invoiceUrl));

    document.querySelector('.bd-modal-card').scrollTop = 0;
    opener = document.activeElement;
    backdrop.inert = false;
    backdrop.classList.add('open');
    document.body.style.overflow = 'hidden';
    const closeBtn = document.getElementById('bdModalCloseBtn');
    if (closeBtn) closeBtn.focus({ preventScroll: true });
  }

  // What opened the modal, so focus can go back there on close.
  let opener = null;

  function closeModal() {
    if (!backdrop.classList.contains('open')) return;
    backdrop.classList.remove('open');
    backdrop.inert = true;
    document.body.style.overflow = '';
    if (opener && typeof opener.focus === 'function' && document.contains(opener)) opener.focus({ preventScroll: true });
    opener = null;
  }

  document.addEventListener('click', function(e) {
    const trigger = e.target.closest('.booking-details-trigger');
    if (trigger) {
      e.preventDefault();
      let data = {};
      try { data = JSON.parse(trigger.getAttribute('data-booking')); } catch (err) { /* leave empty */ }
      openModal(data);
      return;
    }
    if (e.target.id === 'bdModalCloseBtn' || e.target.closest('#bdModalCloseBtn') || e.target.id === 'bdModalBackdrop') {
      closeModal();
    }
  });

  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeModal();
  });
})();

// Category tabs: show only the chosen type in every section, with a
// matching "no … yet" line when a section has none of it.
(function () {
  var tabs = document.querySelectorAll('.history-tab');
  var words = { all: '', hotel: 'hotel ', flight: 'flight ', package: 'package ', cruise: 'cruise ' };

  // A frequent traveller can have dozens of trips: each section shows
  // PAGE_SIZE at a time, with page buttons under it. Works with the tabs:
  // pages count only the cards of the chosen type.
  var PAGE_SIZE = 10;

  function pager(group, matches, page) {
    var pages = Math.ceil(matches.length / PAGE_SIZE);
    var nav = group.nextElementSibling && group.nextElementSibling.classList.contains('history-pager') ? group.nextElementSibling : null;
    if (pages <= 1) { if (nav) nav.remove(); return; }
    if (!nav) {
      nav = document.createElement('nav');
      nav.className = 'history-pager';
      nav.setAttribute('aria-label', 'More bookings');
      group.after(nav);
    }
    var html = '<button type="button" data-page="' + (page - 1) + '"' + (page === 1 ? ' disabled' : '') + ' aria-label="Previous page">&lsaquo;</button>';
    for (var p = 1; p <= pages; p++) {
      html += '<button type="button" data-page="' + p + '"' + (p === page ? ' class="active" aria-current="page"' : '') + '>' + p + '</button>';
    }
    html += '<button type="button" data-page="' + (page + 1) + '"' + (page === pages ? ' disabled' : '') + ' aria-label="Next page">&rsaquo;</button>';
    nav.innerHTML = html;
    nav.onclick = function (e) {
      var b = e.target.closest('button[data-page]');
      if (!b || b.disabled) return;
      showPage(group, matches, parseInt(b.dataset.page, 10));
      var heading = group.previousElementSibling || group;
      heading.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };
  }

  function showPage(group, matches, page) {
    matches.forEach(function (card, i) {
      card.classList.toggle('is-paged-out', i < (page - 1) * PAGE_SIZE || i >= page * PAGE_SIZE);
    });
    pager(group, matches, page);
  }

  function apply(filter) {
    tabs.forEach(function (t) {
      var on = t.dataset.filter === filter;
      t.classList.toggle('active', on);
      t.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    document.querySelectorAll('.history-filter-group').forEach(function (group) {
      var shown = 0, matches = [];
      group.querySelectorAll('[data-vertical]').forEach(function (card) {
        var match = filter === 'all' || card.dataset.vertical === filter;
        card.classList.toggle('is-hidden', !match);
        if (match) { shown++; matches.push(card); }
      });
      showPage(group, matches, 1);
      var empty = group.querySelector('.history-empty');
      if (empty) {
        empty.style.display = shown ? 'none' : '';
        var type = empty.querySelector('.history-empty-type');
        if (type) {
          // Enquiries: "no hotel enquiries yet"; trips: "no upcoming hotel bookings".
          type.textContent = group.classList.contains('concierge-list')
            ? words[filter]
            : (filter === 'all' ? 'journeys' : words[filter] + 'bookings');
        }
      }
    });
    try { sessionStorage.setItem('historyFilter', filter); } catch (e) {}
  }

  tabs.forEach(function (t) { t.addEventListener('click', function () { apply(t.dataset.filter); }); });
  var saved = null;
  try { saved = sessionStorage.getItem('historyFilter'); } catch (e) {}
  apply(saved && document.querySelector('.history-tab[data-filter="' + saved + '"]') ? saved : 'all');
})();
