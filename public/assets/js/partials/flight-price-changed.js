// "Price updated" popup (partials/flight-price-changed): continuing just
// closes it — the page already shows the new price.
(function () {
  var popup = document.getElementById('fltPriceChanged');
  if (!popup) return;
  var button = popup.querySelector('[data-close-price-changed]');
  if (button) {
    button.addEventListener('click', function () { popup.hidden = true; });
    button.focus();
  }
})();
