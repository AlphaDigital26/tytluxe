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
