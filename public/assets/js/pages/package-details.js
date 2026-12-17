// Moved from resources/views/pages/package-details.blade.php
function toggleReviewText(btn) {
  const textDiv = btn.previousElementSibling;
  if (textDiv.style.webkitLineClamp === 'unset') {
    textDiv.style.webkitLineClamp = '2';
    btn.innerText = 'Read more';
  } else {
    textDiv.style.webkitLineClamp = 'unset';
    btn.innerText = 'Read less';
  }
}

function openReviewImageModal(src) {
  const modal = document.getElementById('reviewImageModal');
  const modalImg = document.getElementById('reviewModalImage');
  modal.style.display = "flex";
  modalImg.src = src;
}

function closeReviewImageModal() {
  document.getElementById('reviewImageModal').style.display = "none";
}

// Close modal when clicking outside the image
document.getElementById('reviewImageModal').addEventListener('click', function(e) {
  if (e.target === this) {
    closeReviewImageModal();
  }
});

// Active nav highlight on scroll
const pdSections = document.querySelectorAll('[id]');
const pdNavLinks = document.querySelectorAll('.pd-nav-link');
const pdObserver = new IntersectionObserver((entries) => {
  entries.forEach(entry => {
    if (entry.isIntersecting) {
      pdNavLinks.forEach(l => l.classList.remove('active'));
      const active = document.querySelector(`.pd-nav-link[href="#${entry.target.id}"]`);
      if (active) active.classList.add('active');
    }
  });
}, { rootMargin: '-50% 0px -50% 0px' });
pdSections.forEach(s => pdObserver.observe(s));

/* ===== Package enquiry pop-up: saved in the admin, then sent on WhatsApp ===== */
(function () {
  var cfg = window.pdEnquiry;
  var modal = document.getElementById('pdEnqModal');
  if (!cfg || !modal) return;

  var form = document.getElementById('pdEnqForm');
  var formWrap = document.getElementById('pdEnqFormWrap');
  var done = document.getElementById('pdEnqDone');
  var errBox = document.getElementById('pdEnqError');
  var submit = document.getElementById('pdEnqSubmit');
  var dateField = document.getElementById('pdEnqDate');
  var lastFocus = null;

  // An offer code carried from an offer card (/packages?offer=CODE) is
  // remembered for this visit and filled into the enquiry.
  var offerField = document.getElementById('pdEnqOffer');
  try {
    var fromUrl = new URLSearchParams(location.search).get('offer');
    if (fromUrl && /^[A-Za-z0-9_-]{1,40}$/.test(fromUrl)) sessionStorage.setItem('tytPkgOffer', fromUrl.toUpperCase());
    var remembered = sessionStorage.getItem('tytPkgOffer');
    if (offerField && remembered) offerField.value = remembered;
  } catch (e) {}

  function open(date) {
    lastFocus = document.activeElement;
    formWrap.hidden = false;
    done.hidden = true;
    errBox.hidden = true;
    if (date && dateField) {
      if (dateField.tagName === 'SELECT') {
        var has = Array.prototype.some.call(dateField.options, function (o) { return o.value === date; });
        if (has) dateField.value = date;
      } else {
        dateField.value = date;
      }
    }
    modal.hidden = false;
    document.body.style.overflow = 'hidden';
    var first = form.querySelector('input[name="name"]');
    setTimeout(function () { (first.value ? form.querySelector('input[name="phone"]') : first).focus(); }, 30);
  }

  function close() {
    modal.hidden = true;
    document.body.style.overflow = '';
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }

  document.querySelectorAll('.js-pkg-enquire').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      open(btn.getAttribute('data-date'));
    });
  });
  document.getElementById('pdEnqClose').addEventListener('click', close);
  modal.addEventListener('click', function (e) { if (e.target === modal) close(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !modal.hidden) close(); });

  function showError(msg) {
    errBox.textContent = msg;
    errBox.hidden = false;
    errBox.scrollIntoView({ block: 'nearest' });
  }

  function niceDate(v) {
    if (!v) return 'Flexible';
    var d = new Date(v + 'T00:00:00');
    return isNaN(d) ? v : d.toLocaleDateString('en-GB', { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' });
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    errBox.hidden = true;

    var name = form.name.value.trim();
    var phone = form.phone.value.trim();
    var email = form.email.value.trim();
    var date = dateField ? dateField.value : '';
    var adults = Math.max(1, parseInt(form.adults.value, 10) || 1);
    var children = Math.max(0, parseInt(form.children.value, 10) || 0);
    var message = form.message.value.trim();

    if (name.length < 2) return showError('Please enter your name.');
    if (!/^\+?[\d\s-]{7,20}$/.test(phone)) return showError('Please enter a valid mobile number so we can call you back.');
    if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) return showError('Please enter a valid email address, or leave it empty.');

    var pax = adults + ' Adult' + (adults > 1 ? 's' : '') + (children ? ', ' + children + ' Child' + (children > 1 ? 'ren' : '') : '');
    var children_list = [];
    for (var i = 0; i < children; i++) children_list.push(null);

    var fd = new FormData();
    fd.append('_token', form.querySelector('input[name="_token"]').value);
    fd.append('vertical', 'package');
    fd.append('reference_id', form.reference_id.value);
    fd.append('name', name);
    fd.append('phone', phone);
    if (email) fd.append('email', email);
    if (date) fd.append('checkin', date);
    fd.append('guest_data', JSON.stringify([{ adults: adults, children: children_list }]));
    fd.append('rooms_summary', 'Travellers: ' + pax);
    if (message) fd.append('message', message);
    var offer = (form.offer_code.value || '').trim().toUpperCase();
    if (offer && !/^[A-Z0-9_-]{1,40}$/.test(offer)) { return showError('The offer code can only have letters, numbers, - and _.'); }
    if (offer) fd.append('offer_code', offer);
    if (form.website && form.website.value) fd.append('website', form.website.value);

    submit.disabled = true;
    var label = submit.innerHTML;
    submit.innerHTML = 'Sending…';

    fetch(cfg.url, { method: 'POST', body: fd, headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) {
        return r.json().catch(function () { return {}; }).then(function (data) {
          if (!r.ok) {
            var first = data && data.errors ? Object.values(data.errors)[0] : null;
            throw new Error((first && first[0]) || (r.status === 429 ? 'Too many enquiries — please wait a minute and try again.' : 'Sorry, we could not send your enquiry. Please try again.'));
          }
          return data;
        });
      })
      .then(function (data) {
        var ref = data.reference || '';
        var text = 'Hi TYT Luxe! I would like to enquire about a package.\n\n' +
          'Package: ' + cfg.title + '\n' +
          'Preferred date: ' + niceDate(date) + '\n' +
          'Travellers: ' + pax + '\n' +
          'Name: ' + name + '\n' +
          'Phone: ' + phone + (email ? '\nEmail: ' + email : '') +
          (offer ? '\nOffer code: ' + offer : '') +
          (message ? '\n\nNote: ' + message : '') +
          (ref ? '\n\nReference: ' + ref : '') +
          '\n' + cfg.link;
        var wa = cfg.whatsapp + '?text=' + encodeURIComponent(text);

        document.getElementById('pdEnqRef').textContent = ref;
        document.getElementById('pdEnqWa').href = wa;
        formWrap.hidden = true;
        done.hidden = false;
        form.message.value = '';
        // Try to open WhatsApp straight away; the button stays for blocked pop-ups.
        try { window.open(wa, '_blank', 'noopener'); } catch (err) {}
      })
      .catch(function (err) { showError(err.message); })
      .then(function () { submit.disabled = false; submit.innerHTML = label; });
  });
})();
