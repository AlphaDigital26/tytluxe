// Moved from resources/views/partials/cancellation-modal.blade.php
(function() {
  function formatOrdinalDate(dateInput) {
    if (!dateInput) return '';
    const d = new Date(dateInput);
    if (isNaN(d.getTime())) return String(dateInput);
    const day = d.getDate();
    const suffix = (day === 1 || day === 21 || day === 31) ? 'st' :
                   (day === 2 || day === 22) ? 'nd' :
                   (day === 3 || day === 23) ? 'rd' : 'th';
    const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
    const month = months[d.getMonth()];
    const year = d.getFullYear();
    let hours = d.getHours();
    const minutes = d.getMinutes().toString().padStart(2, '0');
    const ampm = hours >= 12 ? 'PM' : 'AM';
    hours = hours % 12;
    hours = hours ? hours : 12;
    return `${day}${suffix} ${month}, ${year}, ${hours}:${minutes} ${ampm}`;
  }

  function formatShortDate(dateInput) {
    if (!dateInput) return '';
    const d = new Date(dateInput);
    if (isNaN(d.getTime())) return String(dateInput);
    const day = d.getDate();
    const suffix = (day === 1 || day === 21 || day === 31) ? 'st' :
                   (day === 2 || day === 22) ? 'nd' :
                   (day === 3 || day === 23) ? 'rd' : 'th';
    const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
    const month = months[d.getMonth()];
    let hours = d.getHours();
    const minutes = d.getMinutes().toString().padStart(2, '0');
    const ampm = hours >= 12 ? 'PM' : 'AM';
    hours = hours % 12;
    hours = hours ? hours : 12;
    return `${day}${suffix} ${month} ${hours}:${minutes} ${ampm}`;
  }

  function formatTableDate(dateInput, opts) {
    if (!dateInput) return '—';
    const d = new Date(dateInput);
    if (isNaN(d.getTime())) return String(dateInput);
    const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
    const day = d.getDate().toString().padStart(2, '0');
    const dateStr = `${day}-${months[d.getMonth()]}`;
    if (opts && opts.now) return `${dateStr}, Now`;
    let hours = d.getHours();
    const minutes = d.getMinutes().toString().padStart(2, '0');
    const ampm = hours >= 12 ? 'PM' : 'AM';
    hours = hours % 12;
    hours = hours ? hours : 12;
    return `${dateStr}, ${hours}:${minutes} ${ampm}`;
  }

  // Hotels (founder, 2026-12-28): every cancellation keeps our fee of ₹59 per
  // room per night (₹50 + 18% GST) and the online payment charge
  // (RefundPolicy::hotelRefund — keep this text in step with it).
  const TYT_FREE_REFUND_TEXT = 'refund less ₹59 per room per night and the online payment charge';

  function formatCurrency(amount) {
    const num = Number(amount);
    if (isNaN(num) || num === 0) return '₹0.00';
    return '₹' + num.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  // Shared renderer: builds the bullets/timeline/table markup used both by
  // the modal (any page with a .htl-cancel-policy-trigger) and by an inline
  // always-visible copy (the booking review page) — same data, different
  // target element ids, so neither call site duplicates this logic.
  window.renderCancellationPolicyInto = function(data, ids) {
    ids = ids || {};
    const bulletsContainer = document.getElementById(ids.bullets || 'tytCancelPolicyBullets');
    const barContainer = document.getElementById(ids.bar || 'tytCancelBarContainer');
    const ticksContainer = document.getElementById(ids.ticks || 'tytCancelTimelineTicks');
    const explNoteEl = document.getElementById(ids.expl || 'tytCancelExplNote');
    const tableBody = document.getElementById(ids.tableBody || 'tytCancelTableBody');
    if (!bulletsContainer || !barContainer || !ticksContainer || !explNoteEl || !tableBody) return;

    let cancellation = data.cancellation;
    if (typeof cancellation === 'string') {
      try { cancellation = JSON.parse(cancellation); } catch(e) { cancellation = null; }
    }
    cancellation = cancellation || {};

    const checkIn = data.checkIn || data.checkin || '';
    const customerPrice = data.price || data.customerPrice || 0;

    const isRefundable = cancellation.isRefundable ?? (data.isRefundable ?? true);
    const penalties = Array.isArray(cancellation.penalties) ? cancellation.penalties : [];

    // Find 0 penalty (free cancellation window)
    const freeTier = penalties.find(p => Number(p.amount) === 0);
    // Find last penalty (non-refundable tier)
    const lastPenalty = penalties.length > 0 ? penalties[penalties.length - 1] : null;

    if (!isRefundable || (penalties.length > 0 && !freeTier)) {
      // Non-Refundable
      bulletsContainer.innerHTML = `
        <div class="tyt-cancel-bullet-item">
          <span class="tyt-cancel-bullet-icon danger">✕</span>
          <span><strong>Non-Refundable Rate</strong>: This booking cannot be cancelled or modified for free.</span>
        </div>
      `;

      barContainer.innerHTML = `
        <div class="tyt-cancellation-bar-seg seg-none" style="flex: 1;">Non Refundable</div>
      `;

      ticksContainer.innerHTML = `
        <div class="tyt-cancel-tick start">Now</div>
        <div class="tyt-cancel-tick end">
          ${checkIn ? formatShortDate(checkIn) : 'Check-In'}
          <span class="tyt-cancel-tick-sub">Check-In</span>
        </div>
      `;

      explNoteEl.innerHTML = `• 100% cancellation charges apply if you cancel, amend, or fail to arrive.`;

      tableBody.innerHTML = `
        <tr>
          <td>${formatTableDate(new Date(), { now: true })}</td>
          <td>${checkIn ? formatTableDate(checkIn) : 'Check-In Date'}</td>
          <td style="text-align:right; font-weight:600; color:#f87171;">${customerPrice ? formatCurrency(customerPrice) : '100% Charge'}</td>
        </tr>
      `;
    } else {
      // Refundable with free cancellation
      const freeUntilStr = freeTier ? formatOrdinalDate(freeTier.to) : '';
      const noRefundStr = lastPenalty ? formatOrdinalDate(lastPenalty.from) : '';

      if (freeUntilStr || noRefundStr) {
        bulletsContainer.innerHTML = `
          ${freeUntilStr ? `
          <div class="tyt-cancel-bullet-item">
            <span class="tyt-cancel-bullet-icon success">✓</span>
            <span>Free Cancellation till <strong>${freeUntilStr}</strong> (${TYT_FREE_REFUND_TEXT})</span>
          </div>` : ''}
          ${noRefundStr && noRefundStr !== freeUntilStr ? `
          <div class="tyt-cancel-bullet-item">
            <span class="tyt-cancel-bullet-icon warning">✓</span>
            <span>No Refund if canceled after <strong>${noRefundStr}</strong></span>
          </div>` : ''}
        `;
      } else {
        // TripJack sent no penalty tiers at all (rare, but happens) — rather
        // than leaving this list blank while the table/bar below still show
        // a generic policy, say so plainly instead of implying no policy exists.
        bulletsContainer.innerHTML = `
          <div class="tyt-cancel-bullet-item">
            <span class="tyt-cancel-bullet-icon success">✓</span>
            <span>Free Cancellation (${TYT_FREE_REFUND_TEXT}) until <strong>48 hours before check-in</strong></span>
          </div>
        `;
      }

      // Build Segments & Ticks
      if (penalties.length >= 3) {
        // 3 segments: 100% refund, partial, non-refundable
        barContainer.innerHTML = `
          <div class="tyt-cancellation-bar-seg seg-full" style="flex: 1.2;">Free Cancellation</div>
          <div class="tyt-cancellation-bar-seg seg-partial" style="flex: 1;"></div>
          <div class="tyt-cancellation-bar-seg seg-none" style="flex: 1.2;">Non Refundable</div>
        `;

        ticksContainer.innerHTML = `
          <div class="tyt-cancel-tick start">Now</div>
          <div class="tyt-cancel-tick mid">${formatShortDate(penalties[0].to)}</div>
          <div class="tyt-cancel-tick mid">${formatShortDate(penalties[1].to)}</div>
          <div class="tyt-cancel-tick end">
            ${penalties[2].to ? formatShortDate(penalties[2].to) : (checkIn ? formatShortDate(checkIn) : 'Check-In')}
            <span class="tyt-cancel-tick-sub">Check-In</span>
          </div>
        `;
      } else if (penalties.length === 2) {
        // 2 segments: 100% refund, non-refundable
        barContainer.innerHTML = `
          <div class="tyt-cancellation-bar-seg seg-full" style="flex: 1;">Free Cancellation</div>
          <div class="tyt-cancellation-bar-seg seg-none" style="flex: 1;">Non Refundable</div>
        `;

        ticksContainer.innerHTML = `
          <div class="tyt-cancel-tick start">Now</div>
          <div class="tyt-cancel-tick mid">${formatShortDate(penalties[0].to)}</div>
          <div class="tyt-cancel-tick end">
            ${penalties[1].to ? formatShortDate(penalties[1].to) : (checkIn ? formatShortDate(checkIn) : 'Check-In')}
            <span class="tyt-cancel-tick-sub">Check-In</span>
          </div>
        `;
      } else {
        // 1 segment: 100% refund
        barContainer.innerHTML = `
          <div class="tyt-cancellation-bar-seg seg-full" style="flex: 1;">Free Cancellation</div>
        `;

        ticksContainer.innerHTML = `
          <div class="tyt-cancel-tick start">Now</div>
          <div class="tyt-cancel-tick end">
            ${freeTier && freeTier.to ? formatShortDate(freeTier.to) : (checkIn ? formatShortDate(checkIn) : 'Check-In')}
            <span class="tyt-cancel-tick-sub">Free Until</span>
          </div>
        `;
      }

      explNoteEl.innerHTML = freeUntilStr 
        ? `• Free Cancellation (${TYT_FREE_REFUND_TEXT}) if you cancel this booking before ${freeUntilStr}`
        : `• Free Cancellation (${TYT_FREE_REFUND_TEXT}) is available for this room option.`;

      // Table rows
      if (penalties.length > 0) {
        tableBody.innerHTML = penalties.map((p, i) => `
          <tr>
            <td>${formatTableDate(p.from, { now: i === 0 })}</td>
            <td>${formatTableDate(p.to)}</td>
            <td style="text-align: right; font-weight: 600; color: ${Number(p.amount) === 0 ? '#4ade80' : '#ffffff'};">
              ${Number(p.amount) === 0 ? 'Free' : formatCurrency(p.amount)}
            </td>
          </tr>
        `).join('');
      } else {
        tableBody.innerHTML = `
          <tr>
            <td>Now</td>
            <td>48 hours before check-in</td>
            <td style="text-align: right; font-weight: 600; color: #4ade80;">Free</td>
          </tr>
          <tr>
            <td>48 hours before check-in</td>
            <td>Check-In</td>
            <td style="text-align: right; font-weight: 600; color: #f87171;">100% Charge</td>
          </tr>
        `;
      }
    }
  };

  window.openCancellationPolicyModal = function(data) {
    const backdrop = document.getElementById('tytCancellationModalBackdrop');
    if (!backdrop) return;

    const roomName = data.roomName || data.room_name || '';
    const hotelTitle = data.hotelTitle || data.hotel_title || '';

    const subtitleEl = document.getElementById('tytCancelModalSubtitle');
    const parts = [];
    if (roomName) parts.push(roomName);
    if (hotelTitle) parts.push(hotelTitle);
    subtitleEl.textContent = parts.join(' · ');

    window.renderCancellationPolicyInto(data, {
      bullets: 'tytCancelPolicyBullets',
      bar: 'tytCancelBarContainer',
      ticks: 'tytCancelTimelineTicks',
      expl: 'tytCancelExplNote',
      tableBody: 'tytCancelTableBody',
    });

    // Remember what opened the modal so focus can go back there on close.
    window.tytCancelModalOpener = document.activeElement;
    backdrop.inert = false;
    backdrop.classList.add('open');
    document.body.style.overflow = 'hidden';
    const closeBtn = document.getElementById('tytCancelModalCloseBtn');
    if (closeBtn) closeBtn.focus({ preventScroll: true });
  };

  window.closeCancellationPolicyModal = function() {
    const backdrop = document.getElementById('tytCancellationModalBackdrop');
    if (!backdrop) return;
    backdrop.classList.remove('open');
    backdrop.inert = true;
    document.body.style.overflow = '';
    const opener = window.tytCancelModalOpener;
    window.tytCancelModalOpener = null;
    if (opener && typeof opener.focus === 'function' && document.contains(opener)) opener.focus({ preventScroll: true });
  };

  // Close triggers
  document.addEventListener('click', function(e) {
    if (e.target && (e.target.id === 'tytCancelModalCloseBtn' || e.target.closest('#tytCancelModalCloseBtn'))) {
      e.preventDefault();
      closeCancellationPolicyModal();
      return;
    }
    if (e.target && e.target.id === 'tytCancellationModalBackdrop') {
      closeCancellationPolicyModal();
      return;
    }

    // Auto trigger listener on any element with .htl-cancel-policy-trigger or data-open-cancel-modal
    const trigger = e.target.closest('.htl-cancel-policy-trigger, [data-open-cancel-modal]');
    if (trigger) {
      e.preventDefault();
      e.stopPropagation();

      let cancellationData = trigger.getAttribute('data-cancellation');
      if (cancellationData) {
        try {
          cancellationData = JSON.parse(cancellationData);
        } catch(err) {
          console.warn('Could not parse data-cancellation JSON', err);
        }
      }

      window.openCancellationPolicyModal({
        cancellation: cancellationData,
        isRefundable: trigger.getAttribute('data-refundable') !== 'false',
        roomName: trigger.getAttribute('data-room-name') || '',
        hotelTitle: trigger.getAttribute('data-hotel-title') || '',
        checkIn: trigger.getAttribute('data-checkin') || '',
        checkOut: trigger.getAttribute('data-checkout') || '',
        price: trigger.getAttribute('data-price') || 0
      });
    }
  });

  // Close on ESC
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      closeCancellationPolicyModal();
    }
  });
})();
