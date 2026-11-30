// Moved from resources/views/pages/cab-results.blade.php
(function () {
  var list = document.querySelector('.cr-list[aria-label]');
  if (!list) return;
  var cards = Array.prototype.slice.call(list.querySelectorAll('.cr-card'));
  var count = document.getElementById('crCount');

  function apply() {
    var on = {};
    document.querySelectorAll('.cr-filter').forEach(function (f) {
      on[f.dataset.key] = on[f.dataset.key] || [];
      if (f.checked) on[f.dataset.key].push(f.value);
    });
    var shown = 0;
    cards.forEach(function (c) {
      var ok = (!on.type || on.type.indexOf(c.dataset.type) > -1) && (!on.category || on.category.indexOf(c.dataset.category) > -1);
      c.hidden = !ok;
      if (ok) shown++;
    });
    count.textContent = shown + (shown === 1 ? ' cab' : ' cabs') + ' found';
    var by = document.querySelector('input[name="crSort"]:checked').value;
    cards.slice().sort(function (a, b) {
      return by === 'seats' ? (b.dataset.seats - a.dataset.seats) || (a.dataset.price - b.dataset.price) : a.dataset.price - b.dataset.price;
    }).forEach(function (c) { list.appendChild(c); });
  }
  document.querySelectorAll('.cr-filter, input[name="crSort"]').forEach(function (el) { el.addEventListener('change', apply); });
  document.getElementById('crReset').addEventListener('click', function () {
    document.querySelectorAll('.cr-filter').forEach(function (f) { f.checked = true; });
    document.querySelector('input[name="crSort"][value="price"]').checked = true;
    apply();
  });
})();
