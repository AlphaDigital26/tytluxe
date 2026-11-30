// Moved from resources/views/profile/edit.blade.php
function switchTab(tabId) {
    // Update active class on buttons
    document.querySelectorAll('.profile-tab-btn').forEach(btn => {
        btn.classList.remove('active');
    });
    const targetBtn = (typeof event !== 'undefined' && event && event.currentTarget) ? event.currentTarget : document.querySelector(`.profile-tab-btn[onclick*="'${tabId}'"]`);
    if (targetBtn) {
        targetBtn.classList.add('active');
    }

    // Update active class on panes
    document.querySelectorAll('.profile-tab-pane').forEach(pane => {
        pane.classList.remove('active');
    });
    const targetPane = document.getElementById('tab-' + tabId);
    if (targetPane) {
        targetPane.classList.add('active');
    }

    if (tabId === 'wishlist') {
        renderProfileWishlist();
    }
}

var currentPfWlCategory = 'hotel';

function filterProfileWishlist(category, btn) {
    currentPfWlCategory = category;
    document.querySelectorAll('.pf-wl-tab-btn').forEach(b => b.classList.remove('active'));
    if (btn) btn.classList.add('active');
    renderProfileWishlist();
}

function renderProfileWishlist() {
    if (typeof window.tytWishlist === 'undefined') return;

    const counts = window.tytWishlist.counts();
    const countH = document.getElementById('pfWlCountHotels');
    const countP = document.getElementById('pfWlCountPackages');
    const countF = document.getElementById('pfWlCountFlights');
    if (countH) countH.textContent = counts.hotel;
    if (countP) countP.textContent = counts.package;
    if (countF) countF.textContent = counts.flight;

    // Also update all sidebar and dropdown wishlist counts
    document.querySelectorAll('.tyt-wishlist-count, .mobile-wishlist-count').forEach(el => {
        el.textContent = counts.total;
    });

    const items = window.tytWishlist.getByType(currentPfWlCategory);
    const grid = document.getElementById('pfWishlistGrid');
    const empty = document.getElementById('pfWishlistEmpty');
    const emptyTitle = document.getElementById('pfWishlistEmptyTitle');
    const emptySub = document.getElementById('pfWishlistEmptySub');
    const emptyCta = document.getElementById('pfWishlistEmptyCta');

    if (!grid || !empty) return;

    if (items.length === 0) {
        grid.style.display = 'none';
        grid.innerHTML = '';
        empty.style.display = 'block';

        if (currentPfWlCategory === 'package') {
            emptyTitle.textContent = 'No Saved Packages';
            emptySub.textContent = "You haven't saved any holiday packages yet.";
            emptyCta.href = window.profilePage.packagesUrl;
            emptyCta.querySelector('span').textContent = 'Explore Packages';
        } else if (currentPfWlCategory === 'flight') {
            emptyTitle.textContent = 'No Saved Flight Experiences';
            emptySub.textContent = "You haven't saved any flight experiences yet.";
            emptyCta.href = window.profilePage.flightsUrl;
            emptyCta.querySelector('span').textContent = 'Explore Flights';
        } else {
            emptyTitle.textContent = 'No Saved Hotels';
            emptySub.textContent = "You haven't saved any hotels to your wishlist yet.";
            emptyCta.href = window.profilePage.hotelsUrl;
            emptyCta.querySelector('span').textContent = 'Discover Hotels';
        }
        return;
    }

    empty.style.display = 'none';
    grid.style.display = 'grid';

    grid.innerHTML = items.map(function(item) {
        const identifier = item.slug || item.id;
        const title = item.title || 'Luxury Item';
        const dest = item.destination || (currentPfWlCategory === 'flight' ? 'All Routes' : 'India');
        const price = item.price || (currentPfWlCategory === 'flight' ? 'Best Fare on Enquiry' : 'Price on Request');
        const img = item.image || '';
        const type = window.tytWishlist.getItemType(item);

        let url = item.url;
        if (!url) {
            if (type === 'package') url = item.slug ? '/packages/' + item.slug : '/packages';
            else if (type === 'flight') url = '/flights#tyt-book-flight';
            else url = item.slug ? '/hotels/' + item.slug : '/hotels';
        }

        let badge = '';
        let btnText = 'View Stay';
        let icon = '<i class="fa-solid fa-location-dot" style="color:var(--primary); font-size:11px;"></i>';

        if (type === 'package') {
            badge = item.badge || 'Package';
            btnText = 'View Package';
        } else if (type === 'flight') {
            badge = item.badge || 'Flight';
            btnText = 'Enquire Flight';
            icon = '<i class="fa-solid fa-plane" style="color:var(--primary); font-size:11px;"></i>';
        } else {
            badge = '★ ' + (item.stars || 5) + '-Star';
            btnText = 'View Stay';
        }

        const imgHtml = img ?
            `<img src="${img}" alt="${title}" class="pf-wl-img" loading="lazy">` :
            `<div style="width:100%; height:100%; background:#1a1a1a; display:flex; align-items:center; justify-content:center; color:rgba(255,255,255,0.3); font-size:11px; text-transform:uppercase;">${title}</div>`;

        return `
            <div class="pf-wl-card" id="pf-wl-item-${identifier}">
                <div class="pf-wl-media">
                    ${imgHtml}
                    <span class="pf-wl-badge">${badge}</span>
                    <button type="button" class="pf-wl-remove" title="Remove from wishlist" onclick="removeProfileWishlist('${identifier}', event)">
                        <i class="fa-solid fa-xmark" style="font-size:12px;"></i>
                    </button>
                </div>
                <div class="pf-wl-body">
                    <a href="${url}" class="pf-wl-title">${title}</a>
                    <div class="pf-wl-loc">
                        ${icon} <span>${dest}</span>
                    </div>
                    <div class="pf-wl-footer">
                        <span class="pf-wl-price">${price}</span>
                        <a href="${url}" class="pf-wl-btn">${btnText}</a>
                    </div>
                </div>
            </div>
        `;
    }).join('');
}

function removeProfileWishlist(identifier, e) {
    if (e) {
        e.preventDefault();
        e.stopPropagation();
    }
    if (typeof window.tytWishlist !== 'undefined') {
        window.tytWishlist.remove(identifier);
        renderProfileWishlist();
    }
}

// Check URL hash to open specific tab on load
document.addEventListener("DOMContentLoaded", function() {
    if(window.location.hash) {
        let tab = window.location.hash.substring(1);
        let btn = document.querySelector(`.profile-tab-btn[onclick*="'${tab}'"]`);
        if(btn) btn.click();
    }

    // Initialize wishlist counts in profile sidebar
    if (typeof window.tytWishlist !== 'undefined') {
        const counts = window.tytWishlist.counts();
        document.querySelectorAll('.profile-sidebar-wishlist-badge, .profile-dd-badge').forEach(el => {
            el.textContent = counts.total;
        });
    }
});

window.addEventListener('tyt:wishlist-updated', function() {
    if (typeof window.tytWishlist !== 'undefined') {
        const counts = window.tytWishlist.counts();
        document.querySelectorAll('.profile-sidebar-wishlist-badge, .profile-dd-badge').forEach(el => {
            el.textContent = counts.total;
        });
        const wishlistPane = document.getElementById('tab-wishlist');
        if (wishlistPane && wishlistPane.classList.contains('active')) {
            renderProfileWishlist();
        }
    }
});

    // Anniversary field toggle based on marital status
    const maritalSelect = document.getElementById('marital-status-select');
    const anniversaryField = document.getElementById('anniversary-field');
    if (maritalSelect && anniversaryField) {
        maritalSelect.addEventListener('change', function() {
            if (this.value === 'Married') {
                anniversaryField.style.opacity = '1';
                anniversaryField.style.pointerEvents = 'auto';
            } else {
                anniversaryField.style.opacity = '0.4';
                anniversaryField.style.pointerEvents = 'none';
                const annInput = anniversaryField.querySelector('input');
                if (annInput) annInput.value = '';
            }
        });
    }

let govtIdIndex = window.profilePage.govtIdCount;

function addGovtIdRow() {
    const container = document.getElementById('govt-ids-container');
    const row = document.createElement('div');
    row.className = 'govt-id-row';
    row.style.cssText = 'display:flex; gap:15px; align-items:flex-end; margin-bottom: 15px;';
    row.innerHTML = `
        <div style="flex:1;">
            <select name="govt_ids[${govtIdIndex}][type]" aria-label="ID type" class="pf-input pf-select govt-id-type" onchange="updateGovtIdValidation(this)">
                <option value="">Select ID Type</option>
                <option value="Aadhaar Card">Aadhaar Card</option>
                <option value="PAN Card">PAN Card</option>
                <option value="Driving License">Driving License</option>
            </select>
        </div>
        <div style="flex:2;">
            <input type="text" name="govt_ids[${govtIdIndex}][number]" class="pf-input govt-id-number" placeholder="ID Number" oninput="this.value = this.value.toUpperCase()">
        </div>
        <button type="button" class="btn btn-sm btn-outline-danger btn-remove-id" style="padding: 6px 12px; border-radius: 4px; background: transparent; border: 1px solid #dc3545; color: #dc3545;" onclick="removeGovtIdRow(this)">
            <i class="fa-solid fa-trash"></i>
        </button>
    `;
    container.appendChild(row);
    govtIdIndex++;
    updateRemoveButtons();
}

function removeGovtIdRow(btn) {
    const row = btn.closest('.govt-id-row');
    row.remove();
    updateRemoveButtons();
}

function updateRemoveButtons() {
    const rows = document.querySelectorAll('.govt-id-row');
    const buttons = document.querySelectorAll('.btn-remove-id');
    if (rows.length <= 1) {
        buttons.forEach(btn => btn.style.display = 'none');
    } else {
        buttons.forEach(btn => btn.style.display = 'block');
    }
}

function updateGovtIdValidation(selectEl) {
    const row = selectEl.closest('.govt-id-row');
    const inputEl = row.querySelector('.govt-id-number');
    const type = selectEl.value;

    inputEl.value = ''; // clear value on change

    if (type === 'Aadhaar Card') {
        inputEl.setAttribute('maxlength', '12');
        inputEl.setAttribute('placeholder', '12 Digit Aadhaar Number');
        inputEl.oninput = function() {
            this.value = this.value.replace(/[^0-9]/g, '');
        };
    } else if (type === 'PAN Card') {
        inputEl.setAttribute('maxlength', '10');
        inputEl.setAttribute('placeholder', '10 Character PAN');
        inputEl.oninput = function() {
            this.value = this.value.replace(/[^A-Za-z0-9]/g, '').toUpperCase();
        };
    } else if (type === 'Driving License') {
        inputEl.setAttribute('maxlength', '16');
        inputEl.setAttribute('placeholder', 'e.g. MH04 2010 0034761');
        inputEl.oninput = function() {
            this.value = this.value.toUpperCase();
        };
    } else {
        inputEl.removeAttribute('maxlength');
        inputEl.setAttribute('placeholder', 'ID Number');
        inputEl.oninput = function() {
            this.value = this.value.toUpperCase();
        };
    }
}

// Initialize formatting for existing rows
document.addEventListener("DOMContentLoaded", function() {
    document.querySelectorAll('.govt-id-type').forEach(select => {
        if (select.value) {
            const row = select.closest('.govt-id-row');
            const inputEl = row.querySelector('.govt-id-number');
            const type = select.value;
            if (type === 'Aadhaar Card') {
                inputEl.setAttribute('maxlength', '12');
                inputEl.setAttribute('placeholder', '12 Digit Aadhaar Number');
                inputEl.oninput = function() { this.value = this.value.replace(/[^0-9]/g, ''); };
            } else if (type === 'PAN Card') {
                inputEl.setAttribute('maxlength', '10');
                inputEl.setAttribute('placeholder', '10 Character PAN');
                inputEl.oninput = function() { this.value = this.value.replace(/[^A-Za-z0-9]/g, '').toUpperCase(); };
            } else if (type === 'Driving License') {
                inputEl.setAttribute('maxlength', '16');
                inputEl.setAttribute('placeholder', 'e.g. MH04 2010 0034761');
                inputEl.oninput = function() { this.value = this.value.toUpperCase(); };
            }
        }
    });

    // Initialize existing phone numbers in edit mode
    const existingPhone = document.getElementById('profilePhoneHiddenEdit')?.value;
    if (existingPhone) {
        const parts = existingPhone.split(' ');
        if (parts.length > 1) {
            document.getElementById('profilePhoneCodeEdit').value = parts[0];
            document.getElementById('profilePhoneNumberEdit').value = parts.slice(1).join(' ');
        } else {
            document.getElementById('profilePhoneNumberEdit').value = existingPhone;
        }
    }
});

function mergePhone(type) {
    let code = document.getElementById('profilePhoneCode' + type).value;
    let number = document.getElementById('profilePhoneNumber' + type).value;

    // Restrict to digits only for formatting
    number = number.replace(/[^0-9]/g, '');
    document.getElementById('profilePhoneNumber' + type).value = number;

    if (number) {
        document.getElementById('profilePhoneHidden' + type).value = code + ' ' + number;
    } else {
        document.getElementById('profilePhoneHidden' + type).value = '';
    }
}
