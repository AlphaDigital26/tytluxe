// Moved from resources/views/pages/flight-extras.blade.php
(function () {
  var form = document.getElementById('fxForm');
  if (!form) return;

  document.querySelectorAll('.fx-seatmap-toggle').forEach(function (t) {
    t.addEventListener('click', function () {
      document.getElementById(t.dataset.toggle).classList.toggle('open');
    });
  });

  var priceMap = {};
  document.querySelectorAll('.fx-field select').forEach(function (sel) {
    Array.prototype.slice.call(sel.options).forEach(function (opt) {
      var m = opt.textContent.match(/[₹]([\d,]+)/);
      if (opt.value) priceMap[sel.name + '::' + opt.value] = m ? parseInt(m[1].replace(/,/g, ''), 10) : 0;
    });
  });

  document.querySelectorAll('.fx-seat[data-seat]').forEach(function (seat) {
    if (seat.classList.contains('booked')) return;
    var price = (seat.title.match(/[₹]([\d,]+)/) || [])[1];
    priceMap[seat.dataset.target + '::' + seat.dataset.seat] = price ? parseInt(price.replace(/,/g, ''), 10) : 0;

    seat.addEventListener('click', function () {
      var input = document.querySelector('input[name="' + seat.dataset.target + '"]');
      var group = seat.closest('.fx-seatmap');
      if (seat.classList.contains('selected')) {
        seat.classList.remove('selected');
        input.value = '';
      } else {
        group.querySelectorAll('.fx-seat.selected').forEach(function (s) { s.classList.remove('selected'); });
        seat.classList.add('selected');
        input.value = seat.dataset.seat;
      }
      updateTotal();
    });
  });

  function updateTotal() {
    var total = 0;
    document.querySelectorAll('.fx-field select').forEach(function (sel) {
      if (sel.value) total += priceMap[sel.name + '::' + sel.value] || 0;
    });
    document.querySelectorAll('input[type="hidden"][id^="fxSeatInput_"]').forEach(function (input) {
      if (input.value) total += priceMap[input.name + '::' + input.value] || 0;
    });
    // Same as FlightPricingService::withGatewayFee(): the airline's price
    // plus the online payment charge.
    var el = document.getElementById('fxTotal');
    var withFee = total > 0 ? Math.round(total / (1 - parseFloat(el.dataset.gatewayRate)) * 100) / 100 : 0;
    el.innerHTML = '&#8377;' + withFee.toLocaleString('en-IN', { minimumFractionDigits: withFee ? 2 : 0, maximumFractionDigits: 2 });
  }

  document.querySelectorAll('.fx-field select').forEach(function (sel) {
    sel.addEventListener('change', updateTotal);
  });
})();
