// Moved from resources/views/pages/flight-confirm.blade.php
(function () {
  var form = document.getElementById('flcForm');
  var intent = document.getElementById('flcIntent');
  var submitting = false;

  document.querySelectorAll('[data-intent]').forEach(function (btn) {
    btn.addEventListener('click', function () { intent.value = btn.dataset.intent; });
  });

  // The agreement box must be ticked — our own message instead of the
  // browser's bubble (which the sidebar's Pay button would show far away).
  var agree = document.getElementById('flcAgree');
  var agreeBox = document.getElementById('flcAgreeBox');
  var agreeError = document.getElementById('flcAgreeError');
  agree.addEventListener('invalid', function (e) {
    e.preventDefault();
    agreeBox.classList.add('invalid');
    agreeError.hidden = false;
    agreeBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
    agree.focus({ preventScroll: true });
  });
  agree.addEventListener('change', function () {
    if (agree.checked) { agreeBox.classList.remove('invalid'); agreeError.hidden = true; }
  });

  // One click books once: the second click of a double-click is ignored.
  form.addEventListener('submit', function (e) {
    if (submitting) { e.preventDefault(); return; }
    submitting = true;
    document.querySelectorAll('[data-intent]').forEach(function (b) { b.disabled = true; });
    var active = document.querySelector('[data-intent="' + intent.value + '"]');
    if (active) active.textContent = 'Please wait…';
  });

  document.querySelectorAll('.flr-sum-toggle').forEach(function (t) {
    t.addEventListener('click', function () {
      var box = document.getElementById(t.getAttribute('aria-controls'));
      var open = t.getAttribute('aria-expanded') !== 'true';
      t.setAttribute('aria-expanded', open ? 'true' : 'false');
      box.hidden = !open;
    });
  });
})();
