// Travel insurance plans (pages/insurance-results): benefits popups, insurer filter, sorting.
(function () {
  document.querySelectorAll('.ir-benefits-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var d = document.getElementById(btn.dataset.dialog);
      if (d && d.showModal) d.showModal();
    });
  });
  document.querySelectorAll('.ir-dialog').forEach(function (d) {
    d.querySelectorAll('[data-close]').forEach(function (x) { x.addEventListener('click', function () { d.close(); }); });
    d.addEventListener('click', function (e) { if (e.target === d) d.close(); });
  });

  var list = document.querySelector('.ir-list');
  if (!list || !document.querySelector('.ir-card')) return;
  var cards = Array.prototype.slice.call(document.querySelectorAll('.ir-card'));
  var count = document.getElementById('irCount');

  function apply() {
    var on = Array.prototype.filter.call(document.querySelectorAll('.ir-filter'), function (c) { return c.checked; }).map(function (c) { return c.value; });
    var useFilter = document.querySelectorAll('.ir-filter').length > 0;
    var sort = (document.querySelector('input[name="irSort"]:checked') || {}).value || 'price';
    cards.sort(function (a, b) {
      return sort === 'cover'
        ? (parseFloat(b.dataset.cover) || 0) - (parseFloat(a.dataset.cover) || 0) || parseFloat(a.dataset.price) - parseFloat(b.dataset.price)
        : parseFloat(a.dataset.price) - parseFloat(b.dataset.price);
    });
    var shown = 0;
    cards.forEach(function (c) {
      var visible = !useFilter || on.indexOf(c.dataset.insurer) !== -1;
      c.hidden = !visible;
      if (visible) shown++;
      list.appendChild(c);
    });
    count.textContent = shown + (shown === 1 ? ' plan' : ' plans') + ' found';
  }

  document.querySelectorAll('.ir-filter, input[name="irSort"]').forEach(function (el) { el.addEventListener('change', apply); });
  var reset = document.getElementById('irReset');
  if (reset) reset.addEventListener('click', function () {
    document.querySelectorAll('.ir-filter').forEach(function (c) { c.checked = true; });
    var p = document.querySelector('input[name="irSort"][value="price"]'); if (p) p.checked = true;
    apply();
  });
})();
