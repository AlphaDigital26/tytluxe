// Moved from resources/views/pages/offers.blade.php
/* ── Slider ── */
function slide(id, dir) {
  const t = document.getElementById(id);
  const card = t.querySelector('.offer-card');
  if (!card) return;
  t.scrollBy({ left: dir * (card.offsetWidth + 24), behavior: 'smooth' });
  setTimeout(() => updateDots(id), 380);
}
function scrollToDot(id, idx) {
  const t = document.getElementById(id);
  const card = t.querySelector('.offer-card');
  if (!card) return;
  t.scrollTo({ left: idx * (card.offsetWidth + 24), behavior: 'smooth' });
  setTimeout(() => updateDots(id), 380);
}
function updateDots(id) {
  const t = document.getElementById(id);
  const card = t.querySelector('.offer-card');
  if (!card) return;
  const idx = Math.round(t.scrollLeft / (card.offsetWidth + 24));
  const dotsEl = document.getElementById(id.replace('-track', '-dots'));
  if (dotsEl) dotsEl.querySelectorAll('.dot').forEach((d,i) => d.classList.toggle('active', i === idx));
}
document.querySelectorAll('.slider-track').forEach(t => {
  t.addEventListener('scroll', () => updateDots(t.id), { passive: true });
});

/* ── Filter ── */
function filterOffers(cat, btn) {
  document.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active'));
  if(btn) btn.classList.add('active');

  let visibleCount = 0;
  document.querySelectorAll('.slider-section').forEach(s => {
    if (cat === 'all' || s.dataset.category === cat) {
      s.style.display = '';
      visibleCount++;
    } else {
      s.style.display = 'none';
    }
  });

  document.querySelectorAll('.s-divider').forEach(d => d.style.display = cat === 'all' ? '' : 'none');
  // Back to the top of the list when switching tabs from further down.
  const bar = document.querySelector('.op-bar');
  if (bar && window.scrollY > bar.offsetTop) window.scrollTo({ top: bar.offsetTop, behavior: 'smooth' });

  const emptyState = document.getElementById('dynamicEmptyState');
  if(emptyState) {
    emptyState.style.display = visibleCount === 0 ? 'flex' : 'none';
  }
}

window.addEventListener('DOMContentLoaded', () => {
  const activeBtn = document.querySelector('.filter-btn.active');
  if (activeBtn) activeBtn.click();
});

/* ── Notify Me ── */
async function handleNotify(e) {
  e.preventDefault();
  const btn = e.target.querySelector('button');
  const orig = btn.textContent;
  btn.textContent = 'Sending…'; btn.disabled = true;
  try {
    await postEnquiry(window.offersPage.enquiryUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.offersPage.csrfToken },
      body: JSON.stringify({
        vertical: 'general', reference_id: 0,
        name: 'Guest (Notify Me)',
        phone: document.getElementById('notifyPhone').value,
        message: 'Requested to be notified about latest deals via WhatsApp.'
      })
    });
    e.target.reset();
    btn.textContent = '✓ You\'re on the list!';
    btn.style.background = '#27ae60';
    setTimeout(() => { btn.textContent = orig; btn.style.background = ''; btn.disabled = false; }, 4000);
  } catch (err) {
    btn.textContent = orig; btn.disabled = false;
    showToast?.('Error', err.message, 'error');
  }
}

/* ── Notify Modal ── */
function openNotifyModal() {
  const m = document.getElementById('notifyModal');
  if(m) {
    m.classList.add('active');
    setTimeout(() => { document.getElementById('notifyPhone')?.focus(); }, 100);
  }
}
function closeNotifyModal() {
  const m = document.getElementById('notifyModal');
  if(m) m.classList.remove('active');
}

/* ── Terms Modal ── */
function openTermsModal(contentId, title) {
  const content = document.getElementById(contentId).innerHTML;
  document.getElementById('termsContent').innerHTML = content;
  const heading = document.getElementById('tncTitle');
  if (heading) heading.textContent = title || 'Offer details';
  const scroller = document.querySelector('#termsModal .tnc-scroll');
  if (scroller) scroller.scrollTop = 0;
  const m = document.getElementById('termsModal');
  if(m) m.classList.add('active');
}
function closeTermsModal() {
  const m = document.getElementById('termsModal');
  if(m) m.classList.remove('active');
}

/* ── Copy Promo Code ── */
function copyCode(el, code) {
  navigator.clipboard.writeText(code).then(() => {
    const orig = el.innerHTML;
    el.innerHTML = '✓ Copied';
    el.classList.add('copied');
    window.showToast?.('Code copied', code + ' — paste it on the review page before payment.', 'info');
    setTimeout(() => { el.innerHTML = orig; el.classList.remove('copied'); }, 2000);
  });
}

/* ── Read More Toggle ── */
function toggleDesc(id, btn) {
  const el = document.getElementById(id);
  if (el.style.webkitLineClamp === '2' || el.style.webkitLineClamp === '') {
      el.style.webkitLineClamp = 'unset';
      btn.innerText = 'Read less';
  } else {
      el.style.webkitLineClamp = '2';
      btn.innerText = 'Read more';
  }
}

// Hide Read More if text doesn't overflow
window.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.coupon-desc').forEach(desc => {
    // Temporarily remove clamp to measure full height
    const originalClamp = desc.style.webkitLineClamp;
    desc.style.webkitLineClamp = 'unset';
    const fullHeight = desc.scrollHeight;
    desc.style.webkitLineClamp = originalClamp;

    // If it doesn't overflow, hide the button
    if (desc.scrollHeight <= desc.clientHeight + 2) {
       const btn = desc.nextElementSibling;
       if (btn && btn.classList.contains('read-more-btn')) {
           btn.style.display = 'none';
       }
    }
  });
});
