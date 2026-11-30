// Moved from resources/views/pages/hotel-details.blade.php
// TripJack's image server (i.travelapi.com) often drops photo requests;
// show a hotel photo of our own instead of a blank tile. Capture phase,
// because image error events don't bubble.
(function () {
  var fallback = window.hotelPage.imageFallback;
  function swap(img) {
    if (img.tagName !== 'IMG' || img.dataset.fallbackDone) return;
    img.dataset.fallbackDone = '1';
    img.src = fallback;
  }
  document.addEventListener('error', function (e) { swap(e.target); }, true);
  // Photos that already failed before this script ran.
  window.addEventListener('load', function () {
    document.querySelectorAll('img').forEach(function (img) {
      if (img.complete && img.naturalWidth === 0 && img.currentSrc) swap(img);
    });
  });
})();
