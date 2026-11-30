// Moved from resources/views/pages/blog.blade.php
document.addEventListener('DOMContentLoaded', () => {
  const filterTabs  = document.querySelectorAll('.filter-tab');
  const blogCards   = document.querySelectorAll('.blog-card');
  const sectionTitle = document.getElementById('sectionTitle');
  const grid        = document.getElementById('blogGrid');
  const searchInput = document.getElementById('blogSearchInput');

  // Category filtering is now server-rendered (filter tabs link to ?category=slug).

  // ── Search Bar ──────────────────────────────────────
  if (searchInput) {
    searchInput.addEventListener('input', (e) => {
      const term = e.target.value.toLowerCase().trim();
      filterTabs.forEach(t => t.classList.remove('active'));
      if (sectionTitle) {
        sectionTitle.textContent = term ? 'Search Results' : 'From Our Travel Journal';
      }
      blogCards.forEach(card => {
        card.style.display = card.textContent.toLowerCase().includes(term) ? 'flex' : 'none';
      });
    });
  }

  // ── Destination Cards ────────────────────────────────
  document.querySelectorAll('.dest-card').forEach(card => {
    card.addEventListener('click', () => {
      const destName = (card.dataset.dest || '').toLowerCase();
      if (sectionTitle) {
        sectionTitle.textContent = 'Showing results for: ' + card.dataset.dest;
      }

      filterTabs.forEach(t => t.classList.remove('active'));

      fadeGrid(() => {
        blogCards.forEach(bc => {
          bc.style.display = bc.textContent.toLowerCase().includes(destName) ? 'flex' : 'none';
        });
      });

      const titleEl = document.querySelector('.section-label');
      if (titleEl) {
        const y = titleEl.getBoundingClientRect().top + window.scrollY - 120;
        window.scrollTo({ top: y, behavior: 'smooth' });
      }
    });
  });

  // ── Hero Slider ──────────────────────────────────────
  const track  = document.querySelector('.blog-slider-track');
  const slides = document.querySelectorAll('.blog-hero-slide');
  const dots   = document.querySelectorAll('.blog-dot');
  let currentSlide = 0;
  let slideInterval;

  function goToSlide(n) {
    if (!dots[currentSlide]) return;
    dots[currentSlide].classList.remove('active');
    currentSlide = (n + slides.length) % slides.length;
    if (track) track.style.transform = `translateX(-${currentSlide * 100}%)`;
    if (dots[currentSlide]) dots[currentSlide].classList.add('active');
  }

  if (slides.length > 1) {
    slideInterval = setInterval(() => goToSlide(currentSlide + 1), 5000);
    dots.forEach((dot, i) => {
      dot.addEventListener('click', () => {
        clearInterval(slideInterval);
        goToSlide(i);
        slideInterval = setInterval(() => goToSlide(currentSlide + 1), 5000);
      });
    });
  }

  // ── Helpers ──────────────────────────────────────────
  function fadeGrid(cb) {
    if (grid) {
      grid.style.opacity = '0.2';
      setTimeout(() => { cb(); grid.style.opacity = '1'; }, 200);
    } else {
      cb();
    }
  }
});
