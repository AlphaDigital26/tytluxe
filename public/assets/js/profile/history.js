// Moved from resources/views/profile/history.blade.php
(function() {
  const backdrop = document.getElementById('bdModalBackdrop');
  if (!backdrop) return;

  function openModal(data) {
    document.getElementById('bdModalImg').src = data.imageUrl || '';
    document.getElementById('bdModalImg').alt = data.title || '';
    document.getElementById('bdModalTitle').textContent = data.title || '';
    document.getElementById('bdModalLocation').textContent = data.location || '';
    const statusEl = document.getElementById('bdModalStatus');
    statusEl.textContent = data.status || '';
    statusEl.classList.remove('bd-modal-status--bad', 'bd-modal-status--neutral');
    const badStatuses = ['cancelled', 'refunded', 'failed_needs_review', 'payment_failed'];
    const neutralStatuses = ['pending_payment', 'cancellation_pending'];
    if (badStatuses.includes(data.statusRaw)) {
      statusEl.classList.add('bd-modal-status--bad');
    } else if (neutralStatuses.includes(data.statusRaw)) {
      statusEl.classList.add('bd-modal-status--neutral');
    }

    // Flights use flight wording; everything else keeps the hotel wording.
    const isFlight = data.vertical === 'flight';
    document.getElementById('bdModalCheckinLabel').textContent = isFlight ? 'Departure' : 'Check-in';
    document.getElementById('bdModalCheckoutLabel').textContent = isFlight ? 'Return' : 'Check-out';
    document.getElementById('bdModalGuestsLabel').textContent = isFlight ? 'Travellers' : 'Guests';
    document.getElementById('bdModalRoomLabel').textContent = isFlight ? 'Class' : 'Room Type';
    document.getElementById('bdModalBaseLabel').textContent = isFlight ? 'Air Fare' : 'Room Charges';

    document.getElementById('bdModalCheckin').textContent = data.checkIn || '—';
    document.getElementById('bdModalCheckout').textContent = data.checkOut || '—';
    // A one-way flight has no return date: hide that box instead of showing "—".
    document.getElementById('bdModalCheckoutWrap').hidden = isFlight && !data.checkOut;
    document.getElementById('bdModalGuests').textContent = data.guests || '—';

    const roomWrap = document.getElementById('bdModalRoomWrap');
    if (data.roomType) {
      roomWrap.hidden = false;
      document.getElementById('bdModalRoom').textContent = data.roomType;
    } else {
      roomWrap.hidden = true;
    }

    const guestSection = document.getElementById('bdModalGuestSection');
    if (data.leadGuestName) {
      guestSection.hidden = false;
      document.getElementById('bdModalGuestName').textContent = data.leadGuestName;
      const contactParts = [data.guestEmail, data.guestPhone].filter(Boolean);
      document.getElementById('bdModalGuestContact').textContent = contactParts.join(' • ');
    } else {
      guestSection.hidden = true;
    }

    const requestSection = document.getElementById('bdModalRequestSection');
    if (data.specialRequests) {
      requestSection.hidden = false;
      document.getElementById('bdModalRequestText').textContent = data.specialRequests;
    } else {
      requestSection.hidden = true;
    }

    const cancelSection = document.getElementById('bdModalCancelSection');
    if (data.cancellationReason) {
      cancelSection.hidden = false;
      document.getElementById('bdModalCancelText').textContent = data.cancellationReason;
    } else {
      cancelSection.hidden = true;
    }

    const priceSection = document.getElementById('bdModalPriceSection');
    const baseRow = document.getElementById('bdModalBaseRow');
    const taxRow = document.getElementById('bdModalTaxRow');
    const discountRow = document.getElementById('bdModalDiscountRow');
    let hasPriceRow = false;

    if (data.baseAmount) {
      baseRow.hidden = false;
      document.getElementById('bdModalBaseValue').textContent = (data.currency || 'INR') + ' ' + data.baseAmount;
      hasPriceRow = true;
    } else {
      baseRow.hidden = true;
    }
    if (data.taxAmount) {
      taxRow.hidden = false;
      document.getElementById('bdModalTaxValue').textContent = (data.currency || 'INR') + ' ' + data.taxAmount;
      hasPriceRow = true;
    } else {
      taxRow.hidden = true;
    }
    if (data.discountAmount) {
      discountRow.hidden = false;
      document.getElementById('bdModalDiscountValue').textContent = '− ' + (data.currency || 'INR') + ' ' + data.discountAmount;
      hasPriceRow = true;
    } else {
      discountRow.hidden = true;
    }
    priceSection.hidden = !hasPriceRow;

    const totalWrap = document.getElementById('bdModalTotalWrap');
    if (data.total) {
      totalWrap.hidden = false;
      document.getElementById('bdModalTotalLabel').textContent = data.statusRaw === 'refunded' ? 'Total Refunded'
        : (['pending_payment', 'payment_failed'].includes(data.statusRaw) ? 'Amount Due' : 'Total Paid');
      document.getElementById('bdModalTotal').textContent = (data.currency || 'INR') + ' ' + data.total;
    } else {
      totalWrap.hidden = true;
    }

    const eticketLink = document.getElementById('bdModalETicketLink');
    eticketLink.hidden = ! data.eticketUrl;
    eticketLink.href = data.eticketUrl || '#';

    const invoiceLink = document.getElementById('bdModalInvoiceLink');
    if (data.invoiceUrl) {
      invoiceLink.hidden = false;
      invoiceLink.href = data.invoiceUrl;
    } else {
      invoiceLink.hidden = true;
    }

    document.getElementById('bdModalRef').textContent = data.reference ? ('Booking Reference: ' + data.reference) : '';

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
