// Moved from resources/views/pages/about.blade.php
// Founders & Associates: "Read full profile" opens the card's full bio
// in a popup. Esc, the × button or a click outside it closes it.
(function () {
  var dialog = document.getElementById('taProfile');
  if (!dialog || typeof dialog.showModal !== 'function') return;
  var photo = document.getElementById('taProfilePhoto');
  var lastButton = null;

  document.querySelectorAll('.ta-team-more').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var card = btn.closest('.ta-team-card');
      photo.innerHTML = '';
      var pic = card.querySelector('.ta-team-card-photo > *');
      if (pic) {
        var copy = pic.cloneNode(true);
        if (copy.tagName === 'IMG') copy.removeAttribute('loading');
        photo.appendChild(copy);
      }
      document.getElementById('taProfileRole').textContent = card.querySelector('.ta-team-role').textContent;
      document.getElementById('taProfileName').textContent = card.querySelector('h3').textContent;
      var text = document.getElementById('taProfileText');
      text.innerHTML = '';
      card.querySelectorAll('.ta-team-full > p').forEach(function (p) { text.appendChild(p.cloneNode(true)); });
      lastButton = btn;
      dialog.showModal();
      document.body.style.overflow = 'hidden';
    });
  });

  document.getElementById('taProfileClose').addEventListener('click', function () { dialog.close(); });
  dialog.addEventListener('click', function (e) { if (e.target === dialog) dialog.close(); });
  dialog.addEventListener('close', function () {
    document.body.style.overflow = '';
    if (lastButton) lastButton.focus();
  });
})();
