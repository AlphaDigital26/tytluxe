// Moved from resources/views/pages/packages.blade.php
// --- Package Data ------------------------------------------------------------
const packages = window.packagesPage.packages;

// --- Tab Switching ------------------------------------------------------------
function switchTab(cat) {
  document.querySelectorAll('.cat-tab').forEach(t => {
    const active = t.id === 'tab-' + cat;
    t.classList.toggle('active', active);
    t.setAttribute('aria-selected', active);
  });
  document.querySelectorAll('.cat-panel').forEach(p => {
    p.classList.toggle('active', p.id === 'panel-' + cat);
  });
}

function filterState(category, stateSlug) {
  const panel = document.getElementById('panel-' + category);
  if (!panel) return;
  const gridWrap = document.getElementById('grid-' + category);

  // Update tabs
  panel.querySelectorAll('.state-tab').forEach(tab => {
    tab.classList.toggle('active', tab.dataset.state === stateSlug);
  });

  // Update state
  gridWrap.dataset.activeState = stateSlug;
  applyFilters(category);
}

function applyFilters(category) {
  const gridWrap = document.getElementById('grid-' + category);
  if (!gridWrap) return;

  const activeState = gridWrap.dataset.activeState || 'all';

  // Filter cards
  gridWrap.querySelectorAll('.dest-card').forEach(card => {
    const matchState = (activeState === 'all' || card.dataset.state === activeState);
    card.style.display = matchState ? '' : 'none';
  });

  // Hide empty sections
  gridWrap.querySelectorAll('.type-section-grid').forEach(grid => {
    const visibleCards = Array.from(grid.querySelectorAll('.dest-card')).filter(card => card.style.display !== 'none');
    const heading = grid.previousElementSibling;
    if (visibleCards.length === 0) {
      grid.style.display = 'none';
      if (heading) heading.style.display = 'none';
    } else {
      grid.style.display = 'grid'; // Restore grid layout
      if (heading) heading.style.display = '';
    }
  });
}

// --- Drawer Logic ------------------------------------------------------------
function openDrawer(id) {
  const pkg = packages.find(p => p.id == id);
  if (!pkg) return;

  // Populate fields
  document.getElementById('drawerImg').src       = pkg.image;
  document.getElementById('drawerImg').alt       = pkg.title;
  document.getElementById('drawerEyebrow').textContent = pkg.country;
  document.getElementById('drawerTitle').textContent   = pkg.title;
  document.getElementById('drawerDesc').textContent    = pkg.short_desc;
  // A custom tour may have no price or no fixed length — never show ₹0 / "nullN".
  const hasPrice  = pkg.price > 0;
  const hasNights = pkg.nights > 0;
  document.getElementById('drawerPriceBox').hidden   = !hasPrice;
  document.getElementById('drawerNoPriceBox').hidden = hasPrice;
  document.getElementById('drawerNoPriceLabel').textContent = pkg.custom ? 'Custom Package' : 'Price';
  if (hasPrice) document.getElementById('drawerPrice').textContent = Number(pkg.price).toLocaleString('en-IN');
  document.getElementById('drawerDuration').textContent = hasNights ? pkg.nights + 'N ' + (pkg.nights + 1) + 'D' : 'Flexible';

  // Pills
  const pillsEl = document.getElementById('drawerPills');
  pillsEl.innerHTML = `
    ${hasNights ? `<span class="pkg-drawer-pill"><i class="fa-regular fa-moon"></i> ${pkg.nights} Nights</span>
    <span class="pkg-drawer-pill"><i class="fa-solid fa-sun"></i> ${pkg.nights + 1} Days</span>` : ''}
    ${pkg.country ? `<span class="pkg-drawer-pill"><i class="fa-solid fa-location-dot"></i> ${pkg.country}</span>` : ''}
    ${hasPrice
      ? `<span class="pkg-drawer-pill gold"><i class="fa-solid fa-indian-rupee-sign"></i> From &#8377;${Number(pkg.price).toLocaleString('en-IN')}</span>`
      : `<span class="pkg-drawer-pill gold"><i class="fa-solid fa-wand-magic-sparkles"></i> ${pkg.custom ? 'Custom Package' : 'Price on Request'}</span>`}
  `;

  // Inclusions
  const incEl = document.getElementById('drawerInclusions');
  incEl.innerHTML = pkg.inclusions.map(inc =>
    `<li><i class="fa-solid fa-circle-check"></i> ${inc}</li>`
  ).join('');

  // Buttons
  document.getElementById('drawerViewBtn').href  = pkg.detailUrl;
  document.getElementById('drawerWhatsApp').href = `${window.packagesPage.whatsappUrl}?text=Hi!%20I'm%20interested%20in%20the%20${encodeURIComponent(pkg.title)}%20package.%20Please%20share%20details.`;

  // Open
  document.getElementById('drawerBackdrop').classList.add('open');
  document.getElementById('pkgDrawer').classList.add('open');
  document.body.style.overflow = 'hidden';
}

function closeDrawer() {
  document.getElementById('drawerBackdrop').classList.remove('open');
  document.getElementById('pkgDrawer').classList.remove('open');
  document.body.style.overflow = '';
}

// Close on Escape
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeDrawer(); });

// --- Auto-activate tab from navbar dropdown or URL param ----------------------
(function() {
  // 1. Check sessionStorage (set by navbar dropdown click)
  let tab = sessionStorage.getItem('pkgActiveTab');
  if (tab) {
    sessionStorage.removeItem('pkgActiveTab');
  } else {
    // 2. Fall back to URL ?tab= param
    const urlParams = new URLSearchParams(window.location.search);
    tab = urlParams.get('tab');
  }
  if (tab === 'domestic' || tab === 'international' || tab === 'spiritual') {
    switchTab(tab);
  }
})();

// --- Drag to Scroll for State Filters -----------------------------------------
document.querySelectorAll('.state-filter-wrap').forEach(slider => {
  let isDown = false;
  let startX;
  let scrollLeft;

  slider.addEventListener('mousedown', (e) => {
    isDown = true;
    slider.style.cursor = 'grabbing';
    startX = e.pageX - slider.offsetLeft;
    scrollLeft = slider.scrollLeft;
  });
  slider.addEventListener('mouseleave', () => {
    isDown = false;
    slider.style.cursor = '';
  });
  slider.addEventListener('mouseup', () => {
    isDown = false;
    slider.style.cursor = '';
  });
  slider.addEventListener('mousemove', (e) => {
    if (!isDown) return;
    e.preventDefault();
    const x = e.pageX - slider.offsetLeft;
    const walk = (x - startX) * 2; // scroll speed multiplier
    slider.scrollLeft = scrollLeft - walk;
  });
});

// --- ‹ › Arrows for State Filters ---------------------------------------------
// Shown only when the pills don't all fit; greyed out at either end.
document.querySelectorAll('.state-filter-wrap').forEach(strip => {
  const box = document.createElement('div');
  box.className = 'state-slider';
  strip.parentNode.insertBefore(box, strip);

  const arrow = (dir) => {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'state-arrow';
    b.setAttribute('aria-label', dir < 0 ? 'Scroll destinations left' : 'Scroll destinations right');
    b.innerHTML = '<i class="fa-solid fa-chevron-' + (dir < 0 ? 'left' : 'right') + '" aria-hidden="true"></i>';
    b.addEventListener('click', () => strip.scrollBy({ left: dir * strip.clientWidth * 0.7 }));
    return b;
  };
  const prev = arrow(-1), next = arrow(1);
  box.append(prev, strip, next);

  const update = () => {
    const overflow = strip.scrollWidth > strip.clientWidth + 2;
    prev.hidden = next.hidden = !overflow;
    prev.disabled = strip.scrollLeft <= 2;
    next.disabled = strip.scrollLeft + strip.clientWidth >= strip.scrollWidth - 2;
  };
  strip.addEventListener('scroll', update, { passive: true });
  // Re-check when a hidden tab's panel is shown, the window resizes, or the
  // pills change width (the web font loading in makes them wider).
  if (window.ResizeObserver) {
    const ro = new ResizeObserver(update);
    ro.observe(strip);
    strip.querySelectorAll('.state-tab').forEach(t => ro.observe(t));
  }
  window.addEventListener('resize', update);
  if (document.fonts) document.fonts.ready.then(update);
  update();
});

// Arrived from a package offer card (/packages?offer=CODE): remember the
// code for this visit so the package's enquiry form fills it in.
(function () {
  try {
    var code = new URLSearchParams(location.search).get('offer');
    if (code && /^[A-Za-z0-9_-]{1,40}$/.test(code)) sessionStorage.setItem('tytPkgOffer', code.toUpperCase());
  } catch (e) {}
})();
