// Moved from resources/views/partials/flight-session-timer.blade.php
(function () {
  var timer = document.getElementById('flrSessionTimer');
  if (!timer) return;
  var left = document.getElementById('flrSessionLeft');
  var expired = document.getElementById('flrSessionExpired');
  // Measured against the server's clock: the guest's device clock may be
  // off, so only the remaining duration is taken from the page.
  var remainingAtLoad = parseInt(timer.dataset.expires, 10) - parseInt(timer.dataset.now, 10);
  var loadedAt = Date.now();

  function tick() {
    var secs = Math.max(0, Math.round(remainingAtLoad - (Date.now() - loadedAt) / 1000));
    left.textContent = Math.floor(secs / 60) + ':' + ('0' + (secs % 60)).slice(-2);
    timer.classList.toggle('urgent', secs <= 120);
    if (secs <= 0) {
      expired.hidden = false;
      // Nothing behind the popup can be booked any more.
      document.querySelectorAll('form button[type="submit"], .flr-submit:not(.flt-expired .flr-submit)').forEach(function (b) {
        b.setAttribute('disabled', 'disabled');
        b.setAttribute('aria-disabled', 'true');
        if (b.tagName === 'A') b.style.pointerEvents = 'none';
      });
      return;
    }
    setTimeout(tick, 1000);
  }
  tick();
})();
