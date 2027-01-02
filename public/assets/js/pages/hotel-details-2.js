// Moved from resources/views/pages/hotel-details.blade.php
(function () {

  // Room rows can arrive after the page opens (live rates are fetched then,
  // hotel-details-3.js), so their handlers are bound per container.
  window.hdInitRoomRows = function (root) {
    /* ===== SELECT ROOM: LOADING STATE ===== */
    root.querySelectorAll('.hd-select-room-form').forEach(function (form) {
      form.addEventListener('submit', function () {
        const btn = form.querySelector('.hd-room-btn');
        if (!btn) return;
        btn.classList.add('loading');
        btn.disabled = true;
      });
    });

    /* ===== RATE PLAN "VIEW MORE" TOGGLE (inline expand, not a modal) ===== */
    root.querySelectorAll('.hd-rate-more[data-toggle]').forEach(btn => {
      btn.addEventListener('click', (e) => {
        e.preventDefault();
        const target = document.getElementById(btn.getAttribute('data-toggle'));
        if (!target) return;
        const isOpen = target.style.display !== 'none';
        target.style.display = isOpen ? 'none' : 'block';
        btn.textContent = isOpen ? 'View more' : 'View less';
      });
    });
  };
  window.hdInitRoomRows(document);

  // Returning to this page via the browser's Back button can restore it from
  // bfcache instead of a fresh load — the "loading" spinner/disabled state
  // set right before navigating away gets restored too, leaving the button
  // stuck spinning forever with no way to click it again. Reset every
  // Select Room button whenever the page is (re)shown.
  window.addEventListener('pageshow', function () {
    document.querySelectorAll('.hd-select-room-form .hd-room-btn').forEach(function (btn) {
      btn.classList.remove('loading');
      btn.disabled = false;
    });
  });



  /* ===== ENQUIRY MODAL ===== */
  const modal     = document.getElementById('hdEnquiryModal');
  const openBtn   = document.getElementById('hdEnquireBtn');
  const closeBtn  = document.getElementById('hdModalClose');
  const mForm     = document.getElementById('hdEnquiryForm');
  const mSuccess  = document.getElementById('hdMFormSuccess');

  function openModal()  { modal.classList.add('open'); document.body.style.overflow = 'hidden'; }
  function closeModal() { modal.classList.remove('open'); document.body.style.overflow = ''; }

  if (openBtn)  openBtn.addEventListener('click', openModal);
  if (closeBtn) closeBtn.addEventListener('click', closeModal);
  modal?.addEventListener('click', (e) => { if (e.target === modal) closeModal(); });

  /* ===== ROOM DETAILS MODALS ===== */
  const roomMoreBtns = document.querySelectorAll('.hd-room-more-btn');
  const roomModalCloses = document.querySelectorAll('.hd-room-modal-close');

  roomMoreBtns.forEach(btn => {
    btn.addEventListener('click', (e) => {
      e.preventDefault();
      const targetId = btn.getAttribute('data-modal');
      const targetModal = document.getElementById(targetId);
      if(targetModal) {
        targetModal.classList.add('open');
        document.body.style.overflow = 'hidden';
      }
    });
  });

  roomModalCloses.forEach(btn => {
    btn.addEventListener('click', (e) => {
      e.preventDefault();
      const modalBox = btn.closest('.hd-modal-backdrop');
      if(modalBox) {
        modalBox.classList.remove('open');
        document.body.style.overflow = '';
      }
    });
  });

  document.querySelectorAll('.hd-room-details-modal').forEach(modBox => {
    modBox.addEventListener('click', (e) => {
      if (e.target === modBox) {
        modBox.classList.remove('open');
        document.body.style.overflow = '';
      }
    });
  });

  // Global escape key
  document.addEventListener('keydown', (e) => { 
    if (e.key === 'Escape') {
      closeModal(); 
      document.querySelectorAll('.hd-room-details-modal.open').forEach(m => m.classList.remove('open'));
      document.body.style.overflow = '';
    } 
  });

  /* ===== MODAL FORM SUBMIT → WHATSAPP & DB ===== */
  if (mForm) {
    mForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const submitBtn = mForm.querySelector('button[type="submit"]');
      const originalBtnText = submitBtn.innerHTML;

      const name    = document.getElementById('hdName').value.trim();
      const phone   = document.getElementById('hdPhone').value.trim();

      if (!name || !phone) {
        showToast('Validation Error', 'Please enter your name and phone number.', 'error');
        return;
      }

      submitBtn.innerHTML = 'Sending...';
      submitBtn.disabled = true;

      const email   = document.getElementById('hdEmail').value.trim();
      const checkin = document.getElementById('hdCheckin').value || '';
      const checkout= document.getElementById('hdCheckout').value || '';
      const message = document.getElementById('hdMessage').value.trim();
      const hotel   = mForm.querySelector('[name="hotel_name"]').value;
      const dest    = mForm.querySelector('[name="hotel_destination"]').value;
      const vertical = mForm.querySelector('[name="vertical"]').value;
      const refId    = mForm.querySelector('[name="reference_id"]').value;
      const guestData = document.getElementById('hdGuestData')?.value || '';

      let roomsStr = window.hdRoomsData ? window.hdRoomsData.map((r, i) => {
        let str = `Room ${i+1}: ${r.adults} Adult${r.adults > 1 ? 's' : ''}`;
        if (r.children.length > 0) {
           let ages = r.children.map(a => a ? `${a} yrs` : 'Unknown').join(', ');
           str += `, ${r.children.length} Child${r.children.length > 1 ? 'ren' : ''} (${ages})`;
        }
        return str;
      }).join('\n') : (guestData || 'Not specified');

      // 1. Save to DB via AJAX
      try {
          const csrfToken = mForm.querySelector('input[name="_token"]').value;
          const formData = new FormData();
          formData.append('_token', csrfToken);
          formData.append('vertical', vertical);
          formData.append('reference_id', refId);
          formData.append('name', name);
          formData.append('phone', phone);
          formData.append('email', email);
          formData.append('checkin', checkin);
          formData.append('checkout', checkout);
          formData.append('message', message);
          formData.append('rooms_summary', roomsStr);
          if (window.hdRoomsData) formData.append('guest_data', JSON.stringify(window.hdRoomsData));
          else formData.append('guest_data', guestData);

          await postEnquiry(window.hotelPage.enquiryUrl, {
              method: 'POST',
              body: formData
          });
      } catch (err) {
          // Not saved (e.g. an invalid phone number): say why and stay on the
          // form, instead of claiming the enquiry was sent.
          showToast('Please check your details', err.message, 'error');
          submitBtn.innerHTML = originalBtnText;
          submitBtn.disabled = false;
          return;
      }

      // 2. Open WhatsApp
      const wa = `Hi TYT Luxe! I'd like to enquire about a stay.\n\nHotel: ${hotel} (${dest})\nName: ${name}\nPhone: ${phone}${email ? '\nEmail: ' + email : ''}\nCheck-in: ${checkin || 'Flexible'}\nCheck-out: ${checkout || 'Flexible'}\n\nGuests & Rooms:\n${roomsStr}${message ? '\n\nRequirements: ' + message : ''}`;

      window.open(window.hotelPage.whatsappUrl + '?text=' + encodeURIComponent(wa), '_blank');

      mForm.reset();
      closeModal();
      showToast('Enquiry Sent', 'Thank you! Our travel expert will contact you within 2 hours with personalised hotel recommendations.');

      submitBtn.innerHTML = originalBtnText;
      submitBtn.disabled = false;
    });
  }

  /* ===== DYNAMIC GUEST SELECTOR ===== */
  const guestBtn = document.getElementById('hdGuestBtn');
  const guestPopover = document.getElementById('hdGuestPopover');
  const guestList = document.getElementById('hdGuestList');
  const guestAddBtn = document.getElementById('hdGuestAddBtn');
  const guestDoneBtn = document.getElementById('hdGuestDoneBtn');
  const guestDataInput = document.getElementById('hdGuestData');

  window.hdRoomsData = [ { adults: 2, children: [] } ];

  function renderGuestList() {
    if(!guestList) return;
    guestList.innerHTML = '';

    window.hdRoomsData.forEach((room, rIndex) => {
      const roomDiv = document.createElement('div');
      roomDiv.className = 'hd-guest-room';

      let childHtml = '';
      if(room.children.length > 0) {
        let selects = '';
        room.children.forEach((age, cIndex) => {
          let options = '<option value="" disabled selected>Age</option>';
          options += `<option value="<1" ${age === '<1' ? 'selected' : ''}>Under 1</option>`;
          for(let i=1; i<=12; i++) {
             options += `<option value="${i}" ${age == i ? 'selected' : ''}>${i} yrs</option>`;
          }
          selects += `<select onchange="window.updateChildAge(${rIndex}, ${cIndex}, this.value)">${options}</select>`;
        });
        childHtml = `
          <div class="hd-guest-label" style="margin-top:10px;">Age of Child</div>
          <div class="hd-guest-child-ages">${selects}</div>
        `;
      }

      roomDiv.innerHTML = `
        <div class="hd-guest-room-header">
          <span>Room ${rIndex + 1}</span>
          ${window.hdRoomsData.length > 1 ? `<button type="button" class="hd-guest-room-del" onclick="window.removeRoom(${rIndex})">✕</button>` : ''}
        </div>
        <div class="hd-guest-row">
          <div class="hd-guest-label">Adults <small>12+ Years</small></div>
          <div class="hd-guest-ctrl">
            <button type="button" onclick="window.updateAdults(${rIndex}, -1)">-</button>
            <span>${room.adults}</span>
            <button type="button" onclick="window.updateAdults(${rIndex}, 1)">+</button>
          </div>
        </div>
        <div class="hd-guest-row" style="margin-bottom:0;">
          <div class="hd-guest-label">Children <small>0 - 12 Years</small></div>
          <div class="hd-guest-ctrl">
            <button type="button" onclick="window.updateChildren(${rIndex}, -1)">-</button>
            <span>${room.children.length}</span>
            <button type="button" onclick="window.updateChildren(${rIndex}, 1)">+</button>
          </div>
        </div>
        ${childHtml}
      `;
      guestList.appendChild(roomDiv);
    });

    updateGuestSummary();
  }

  function updateGuestSummary() {
    let totalAdults = 0;
    let totalChildren = 0;
    window.hdRoomsData.forEach(r => {
      totalAdults += r.adults;
      totalChildren += r.children.length;
    });
    const txt = `${window.hdRoomsData.length} Room${window.hdRoomsData.length > 1 ? 's' : ''}, ${totalAdults} Adult${totalAdults > 1 ? 's' : ''}${totalChildren > 0 ? `, ${totalChildren} Child${totalChildren > 1 ? 'ren' : ''}` : ''}`;
    if(guestBtn) guestBtn.textContent = txt;
    if(guestDataInput) guestDataInput.value = txt;
  }

  window.updateAdults = function(rIndex, delta) {
    let newA = window.hdRoomsData[rIndex].adults + delta;
    if(newA >= 1 && newA <= 6) {
      window.hdRoomsData[rIndex].adults = newA;
      renderGuestList();
    }
  }

  window.updateChildren = function(rIndex, delta) {
    if(delta > 0 && window.hdRoomsData[rIndex].children.length < 4) {
      window.hdRoomsData[rIndex].children.push('');
      renderGuestList();
    } else if(delta < 0 && window.hdRoomsData[rIndex].children.length > 0) {
      window.hdRoomsData[rIndex].children.pop();
      renderGuestList();
    }
  }

  window.updateChildAge = function(rIndex, cIndex, age) {
    window.hdRoomsData[rIndex].children[cIndex] = age;
  }

  window.removeRoom = function(rIndex) {
    window.hdRoomsData.splice(rIndex, 1);
    renderGuestList();
  }

  if(guestAddBtn) {
    guestAddBtn.addEventListener('click', () => {
      if(window.hdRoomsData.length < 6) {
        window.hdRoomsData.push({ adults: 1, children: [] });
        renderGuestList();
      }
    });
  }

  if(guestBtn) {
    guestBtn.addEventListener('click', (e) => {
      e.stopPropagation();
      guestPopover.classList.toggle('open');
    });
  }

  if(guestDoneBtn) {
    guestDoneBtn.addEventListener('click', () => {
      guestPopover.classList.remove('open');
    });
  }

  if(guestPopover) {
    guestPopover.addEventListener('click', (e) => { e.stopPropagation(); });
    document.addEventListener('click', () => { guestPopover.classList.remove('open'); });
  }

  renderGuestList();

})();
