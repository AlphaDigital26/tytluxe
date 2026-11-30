// Moved from resources/views/pages/wishlist.blade.php
var currentTab = 'hotel';

function initTabFromHash() {
  var hash = (window.location.hash || '').toLowerCase().replace('#', '');
  if (hash === 'packages' || hash === 'package') {
    currentTab = 'package';
  } else if (hash === 'flights' || hash === 'flight') {
    currentTab = 'flight';
  } else {
    currentTab = 'hotel';
  }
}

function switchWishlistTab(type) {
  currentTab = type;
  var targetHash = '#' + (type === 'package' ? 'packages' : (type === 'flight' ? 'flights' : 'hotels'));
  if (window.history && window.history.replaceState) {
    window.history.replaceState(null, null, targetHash);
  } else {
    window.location.hash = targetHash;
  }
  renderWishlistPage();
}

function renderWishlistPage() {
  if (typeof window.tytWishlist === 'undefined') return;

  var counts = window.tytWishlist.counts();
  var badgeH = document.getElementById('wlTabBadgeHotels');
  var badgeP = document.getElementById('wlTabBadgePackages');
  var badgeF = document.getElementById('wlTabBadgeFlights');
  if (badgeH) badgeH.textContent = counts.hotel;
  if (badgeP) badgeP.textContent = counts.package;
  if (badgeF) badgeF.textContent = counts.flight;

  // Update active tab buttons
  ['hotel', 'package', 'flight'].forEach(function(t) {
    var cap = t.charAt(0).toUpperCase() + t.slice(1);
    var btn = document.getElementById('wlTab' + cap + 's');
    if (btn) {
      if (t === currentTab) {
        btn.classList.add('active');
        btn.setAttribute('aria-selected', 'true');
      } else {
        btn.classList.remove('active');
        btn.setAttribute('aria-selected', 'false');
      }
    }
  });

  var items = window.tytWishlist.getByType(currentTab);
  var count = items.length;

  var grid = document.getElementById('wlGrid');
  var empty = document.getElementById('wlEmptyState');
  var toolbar = document.getElementById('wlToolbar');
  var statsLabel = document.getElementById('wlStatsLabel');
  var statsCount = document.getElementById('wlStatsCount');
  var clearBtnText = document.getElementById('wlClearBtnText');
  var exploreBtn = document.getElementById('wlExploreBtn');
  var exploreBtnText = document.getElementById('wlExploreBtnText');
  var modalTitle = document.getElementById('wlModalTitle');
  var modalDesc = document.getElementById('wlModalDesc');
  var modalConfirmBtn = document.getElementById('wlModalConfirmBtn');

  // Update toolbar text based on category
  if (currentTab === 'package') {
    if (statsLabel) statsLabel.textContent = 'Saved Packages:';
    if (clearBtnText) clearBtnText.textContent = 'Clear Packages';
    if (exploreBtn) exploreBtn.href = window.wishlistPage.packagesUrl;
    if (exploreBtnText) exploreBtnText.textContent = 'Explore Packages';
    if (modalTitle) modalTitle.textContent = 'Clear Saved Packages?';
    if (modalDesc) modalDesc.textContent = 'Are you sure you want to remove all saved packages from your wishlist?';
    if (modalConfirmBtn) modalConfirmBtn.textContent = 'Yes, Clear Packages';
  } else if (currentTab === 'flight') {
    if (statsLabel) statsLabel.textContent = 'Saved Flight Experiences:';
    if (clearBtnText) clearBtnText.textContent = 'Clear Flights';
    if (exploreBtn) exploreBtn.href = window.wishlistPage.flightsUrl;
    if (exploreBtnText) exploreBtnText.textContent = 'Explore Flights';
    if (modalTitle) modalTitle.textContent = 'Clear Saved Flights?';
    if (modalDesc) modalDesc.textContent = 'Are you sure you want to remove all saved flights from your wishlist?';
    if (modalConfirmBtn) modalConfirmBtn.textContent = 'Yes, Clear Flights';
  } else {
    if (statsLabel) statsLabel.textContent = 'Saved Properties:';
    if (clearBtnText) clearBtnText.textContent = 'Clear Hotels';
    if (exploreBtn) exploreBtn.href = window.wishlistPage.hotelsUrl;
    if (exploreBtnText) exploreBtnText.textContent = 'Explore More Hotels';
    if (modalTitle) modalTitle.textContent = 'Clear Saved Hotels?';
    if (modalDesc) modalDesc.textContent = 'Are you sure you want to remove all saved hotels from your wishlist?';
    if (modalConfirmBtn) modalConfirmBtn.textContent = 'Yes, Clear Hotels';
  }

  if (statsCount) statsCount.textContent = count;

  if (count === 0) {
    if (grid) {
      grid.style.display = 'none';
      grid.innerHTML = '';
    }
    if (toolbar) toolbar.style.display = 'none';
    if (empty) {
      empty.style.display = 'block';
      updateEmptyState(currentTab);
    }
    return;
  }

  if (grid) grid.style.display = 'grid';
  if (toolbar) toolbar.style.display = 'flex';
  if (empty) empty.style.display = 'none';

  if (grid) {
    grid.innerHTML = items.map(function(item) {
      var identifier = item.slug || item.id;
      var title = item.title || 'Luxury Journey';
      var dest = item.destination || (currentTab === 'flight' ? 'All Routes' : 'India');
      var price = item.price || (currentTab === 'flight' ? 'Best Fare on Enquiry' : 'Price on Request');
      var img = item.image || '';
      var itemType = window.tytWishlist.getItemType(item);

      var url = item.url;
      if (!url) {
        if (itemType === 'package') {
          url = item.slug ? '/packages/' + item.slug : '/packages';
        } else if (itemType === 'flight') {
          url = '/flights#tyt-book-flight';
        } else {
          url = item.slug ? '/hotels/' + item.slug : '/hotels';
        }
      }

      var badgeHtml = '';
      var pinIconSvg = '';
      var priceCaption = 'Starting From';
      var actionBtnText = 'View Stay';

      if (itemType === 'package') {
        var badgeText = item.badge || 'Holiday Package';
        badgeHtml = '<div class="wl-rating-pill" style="color:var(--wl-gold-light); font-weight:600;"><span style="color:var(--wl-gold)">✦</span> ' + badgeText + '</div>';
        pinIconSvg = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>';
        priceCaption = 'Package From';
        actionBtnText = 'View Package';
      } else if (itemType === 'flight') {
        var fBadgeText = item.badge || 'Flight Experience';
        badgeHtml = '<div class="wl-rating-pill" style="color:var(--wl-gold-light); font-weight:600;"><span style="color:var(--wl-gold)">✈</span> ' + fBadgeText + '</div>';
        pinIconSvg = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17.8 19.2 16 11l3.5-3.5C21 6 21.5 4 21 3c-1-.5-3 0-4.5 1.5L13 8 4.8 6.2c-.5-.1-.9.1-1.1.5l-.3.5c-.2.5-.1 1 .3 1.3L9 12l-2 3H4l-1 1 3 2 2 3 1-1v-3l3-2 3.5 5.3c.3.4.8.5 1.3.3l.5-.3c.4-.2.6-.6.5-1.1z"/></svg>';
        priceCaption = 'Fare Estimate';
        actionBtnText = 'Enquire Flight';
      } else {
        var stars = item.stars || 5;
        badgeHtml = '<div class="wl-rating-pill">★ ' + stars + '-Star</div>';
        pinIconSvg = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>';
        priceCaption = 'Starting From';
        actionBtnText = 'View Stay';
      }

      var imgHtml = img ?
        '<img src="' + img + '" alt="' + title + '" class="wl-card-img" loading="lazy" />' :
        '<div style="width:100%; height:100%; background:#1c1c1c; display:flex; align-items:center; justify-content:center; color:rgba(255,255,255,0.25); font-size:12px; text-transform:uppercase;">' + title + '</div>';

      return `
        <div class="wl-card" id="wl-item-${identifier}">
          <div class="wl-card-media">
            ${imgHtml}
            <div class="wl-card-gradient"></div>

            ${badgeHtml}

            <button type="button"
              class="wl-remove-btn"
              aria-label="Remove ${title} from wishlist"
              title="Remove from wishlist"
              onclick="removeFromWishlistPage('${identifier}', event)">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <line x1="18" y1="6" x2="6" y2="18"></line>
                <line x1="6" y1="6" x2="18" y2="18"></line>
              </svg>
            </button>
          </div>

          <div class="wl-card-body">
            <a href="${url}" class="wl-card-title">${title}</a>
            <div class="wl-card-loc">
              ${pinIconSvg}
              <span>${dest}</span>
            </div>

            <div class="wl-card-divider"></div>

            <div class="wl-card-footer">
              <div class="wl-price-group">
                <span class="wl-price-caption">${priceCaption}</span>
                <span class="wl-price-value">${price}</span>
              </div>
              <a href="${url}" class="wl-view-btn">
                ${actionBtnText}
              </a>
            </div>
          </div>
        </div>
      `;
    }).join('');
  }
}

function updateEmptyState(type) {
  var emptyIcon = document.getElementById('wlEmptyIcon');
  var emptyTitle = document.getElementById('wlEmptyTitle');
  var emptySub = document.getElementById('wlEmptySub');
  var emptyCta = document.getElementById('wlEmptyCta');
  var emptyCtaText = document.getElementById('wlEmptyCtaText');
  var emptySugg = document.getElementById('wlEmptySuggestions');

  if (type === 'package') {
    if (emptyIcon) {
      emptyIcon.innerHTML = '<svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>';
    }
    if (emptyTitle) emptyTitle.textContent = 'No Saved Holiday Packages';
    if (emptySub) emptySub.textContent = "You haven't saved any vacation packages yet. Browse our handpicked itineraries across domestic sanctuaries and exotic global destinations to curate your dream journey.";
    if (emptyCta) emptyCta.href = window.wishlistPage.packagesUrl;
    if (emptyCtaText) emptyCtaText.textContent = 'Explore Holiday Packages';
    if (emptySugg) emptySugg.style.display = 'none';
  } else if (type === 'flight') {
    if (emptyIcon) {
      emptyIcon.innerHTML = '<svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M17.8 19.2 16 11l3.5-3.5C21 6 21.5 4 21 3c-1-.5-3 0-4.5 1.5L13 8 4.8 6.2c-.5-.1-.9.1-1.1.5l-.3.5c-.2.5-.1 1 .3 1.3L9 12l-2 3H4l-1 1 3 2 2 3 1-1v-3l3-2 3.5 5.3c.3.4.8.5 1.3.3l.5-.3c.4-.2.6-.6.5-1.1z"/></svg>';
    }
    if (emptyTitle) emptyTitle.textContent = 'No Saved Flight Experiences';
    if (emptySub) emptySub.textContent = "You haven't saved any flight routes yet. Explore our domestic, international, business class, and private charter experiences and save routes for your next travel enquiry.";
    if (emptyCta) emptyCta.href = window.wishlistPage.flightsUrl;
    if (emptyCtaText) emptyCtaText.textContent = 'Explore Flight Experiences';
    if (emptySugg) emptySugg.style.display = 'none';
  } else {
    if (emptyIcon) {
      emptyIcon.innerHTML = '<svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>';
    }
    if (emptyTitle) emptyTitle.textContent = 'Your Hotel Wishlist is Empty';
    if (emptySub) emptySub.textContent = "You haven't saved any sanctuaries yet. As you browse our curated hotels and suites, tap the heart icon to curate your personal collection of dream stays.";
    if (emptyCta) emptyCta.href = window.wishlistPage.hotelsUrl;
    if (emptyCtaText) emptyCtaText.textContent = 'Discover Luxury Hotels';
    if (emptySugg) emptySugg.style.display = 'block';
  }
}

function removeFromWishlistPage(identifier, e) {
  if (e) {
    e.preventDefault();
    e.stopPropagation();
  }
  var card = document.getElementById('wl-item-' + identifier);
  if (card) {
    card.classList.add('removing');
    setTimeout(function() {
      if (typeof window.tytWishlist !== 'undefined') {
        window.tytWishlist.remove(identifier);
      }
      renderWishlistPage();
    }, 250);
  } else {
    if (typeof window.tytWishlist !== 'undefined') {
      window.tytWishlist.remove(identifier);
    }
    renderWishlistPage();
  }
}

function openClearModal() {
  var modal = document.getElementById('wlClearModal');
  if (modal) modal.classList.add('open');
}

function closeClearModal() {
  var modal = document.getElementById('wlClearModal');
  if (modal) modal.classList.remove('open');
}

function confirmClearWishlist() {
  if (typeof window.tytWishlist !== 'undefined') {
    window.tytWishlist.clearCategory(currentTab);
  }
  closeClearModal();
  renderWishlistPage();
}

// Close modal when clicking outside
document.addEventListener('click', function(e) {
  var modal = document.getElementById('wlClearModal');
  if (modal && e.target === modal) {
    closeClearModal();
  }
});

// Listen for storage / custom updates
window.addEventListener('tyt:wishlist-updated', function() {
  renderWishlistPage();
});

// Listen for hash change in case of browser back/forward
window.addEventListener('hashchange', function() {
  initTabFromHash();
  renderWishlistPage();
});

document.addEventListener('DOMContentLoaded', function() {
  initTabFromHash();
  renderWishlistPage();
});
