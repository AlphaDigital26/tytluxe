// Moved from resources/views/pages/home.blade.php
// Hero "Talk to us" card: "Available now" (and the green
// dot) during office hours — Mon–Sat, 10AM–7PM India time, whatever the
// visitor's own time zone. Outside them it shows the hours instead.
(function () {
  var card = document.getElementById('heroContact');
  if (!card) return;
  var now = new Date();
  var ist = new Date(now.getTime() + (now.getTimezoneOffset() + 330) * 60000);
  var open = ist.getDay() !== 0 && ist.getHours() >= 10 && ist.getHours() < 19;
  if (!open) return;
  var status = card.querySelector('.hero-contact-status');
  status.textContent = 'Available now';
  status.classList.add('is-open');
  card.querySelector('.hero-contact-dot').hidden = false;
})();

// Testimonials: side scroller with arrows and dots (no scrollbar).
(function () {
  var grid = document.getElementById('testGrid');
  if (!grid) return;
  var slider = grid.parentElement;
  var prev = slider.querySelector('.test-arrow.prev');
  var next = slider.querySelector('.test-arrow.next');
  var dotsBox = document.getElementById('testDots');
  var cards = Array.prototype.slice.call(grid.children);
  function step() { return cards.length > 1 ? cards[1].offsetLeft - cards[0].offsetLeft : grid.clientWidth; }
  function pages() { return Math.max(1, Math.round((grid.scrollWidth - grid.clientWidth) / step()) + 1); }
  function sync() {
    var max = grid.scrollWidth - grid.clientWidth;
    prev.hidden = grid.scrollLeft <= 4;
    next.hidden = grid.scrollLeft >= max - 4;
    var n = pages(), at = Math.round(grid.scrollLeft / step());
    if (dotsBox.children.length !== n) dotsBox.innerHTML = n > 1 ? new Array(n + 1).join('<span></span>') : '';
    Array.prototype.forEach.call(dotsBox.children, function (d, i) { d.classList.toggle('on', i === at); });
  }
  prev.addEventListener('click', function () { grid.scrollBy({ left: -step(), behavior: 'smooth' }); });
  next.addEventListener('click', function () { grid.scrollBy({ left: step(), behavior: 'smooth' }); });
  grid.addEventListener('scroll', sync, { passive: true });
  window.addEventListener('resize', sync);
  sync();
})();
