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
