// Moved from resources/views/pages/cab-review.blade.php
// Policies pop-up (closes on ×, "Got it", Esc or a click outside).
var policies = document.getElementById('ckPolicies');
if (policies) {
  document.querySelectorAll('[data-open-policies]').forEach(function (b) { b.addEventListener('click', function () { policies.showModal(); }); });
  policies.querySelectorAll('[data-close-policies]').forEach(function (b) { b.addEventListener('click', function () { policies.close(); }); });
  policies.addEventListener('click', function (e) { if (e.target === policies) policies.close(); });
  // Sidebar: one section at a time.
  policies.querySelectorAll('.ck-tab').forEach(function (tab) {
    tab.addEventListener('click', function () {
      policies.querySelectorAll('.ck-tab').forEach(function (t) {
        var on = t === tab;
        t.classList.toggle('on', on);
        t.setAttribute('aria-selected', on ? 'true' : 'false');
        document.getElementById('ckPane-' + t.dataset.tab).hidden = !on;
      });
    });
  });
}

// Pick a saved traveller: fills the name, email and phone.
var saved = document.getElementById('cbSaved');
if (saved) saved.addEventListener('change', function () {
  var o = saved.selectedOptions[0];
  if (!o || !o.value) return;
  document.getElementById('cbFirst').value = o.dataset.first || '';
  document.getElementById('cbLast').value = o.dataset.last || '';
  if (o.dataset.email) document.getElementById('cbEmail').value = o.dataset.email;
  var phone = (o.dataset.phone || '').replace(/[^\d+]/g, '');
  if (phone) {
    var codeSel = document.querySelector('select[name="phone_code"]');
    var match = Array.prototype.find.call(codeSel.options, function (opt) { return phone.indexOf('+' + opt.value) === 0; });
    if (match) { codeSel.value = match.value; phone = phone.slice(match.value.length + 1); }
    document.getElementById('cbPhone').value = phone.replace(/^\+/, '');
  }
});

document.getElementById('cabBookForm').addEventListener('submit', function () {
  var b = this.querySelector('.br-submit');
  setTimeout(function () { b.disabled = true; b.textContent = 'Please wait…'; }, 0);
});
