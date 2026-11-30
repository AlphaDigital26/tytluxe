// Moved from resources/views/partials/header.blade.php
function toggleProfileDropdown(e) {
    e.stopPropagation();
    const dropdown = document.getElementById('profileDropdown');
    const btn = e.currentTarget;
    const isOpen = dropdown && dropdown.classList.contains('show');
    if (dropdown) dropdown.classList.toggle('show');
    if (btn) btn.setAttribute('aria-expanded', String(!isOpen));
}

// Close dropdown when clicking outside
document.addEventListener('click', function(e) {
    let dropdown = document.getElementById('profileDropdown');
    if (dropdown && dropdown.classList.contains('show')) {
        dropdown.classList.remove('show');
        const btn = document.querySelector('[aria-controls="profileDropdown"]');
        if (btn) btn.setAttribute('aria-expanded', 'false');
    }
});

// Store chosen package category tab before navigating
function setPackageTab(tab) {
    sessionStorage.setItem('pkgActiveTab', tab);
}


// Mobile: toggle dropdown accordion for Packages nav item
document.addEventListener('DOMContentLoaded', function() {
    var dropdownLi = document.querySelector('.nav-has-dropdown');
    if (dropdownLi) {
        var dropdownLink = dropdownLi.querySelector(':scope > a');
        if (dropdownLink) {
            dropdownLink.addEventListener('click', function(e) {
                // Only intercept on mobile
                if (window.innerWidth <= 768) {
                    e.preventDefault();
                    var isOpen = dropdownLi.classList.toggle('mobile-open');
                    var arrow = dropdownLi.querySelector('.nav-arrow');
                    if (arrow) arrow.style.transform = isOpen ? 'rotate(180deg)' : 'rotate(0deg)';
                    dropdownLink.setAttribute('aria-expanded', String(isOpen));
                }
            });
        }
    }
});
