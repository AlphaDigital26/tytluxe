// Moved from resources/views/pages/flight-results.blade.php
// The ?notice= message has been shown — drop it from the address bar so a
// refresh or a shared link doesn't repeat it.
(function () {
  try {
    var u = new URL(window.location.href);
    if (u.searchParams.has('notice')) { u.searchParams.delete('notice'); history.replaceState(null, '', u.toString()); }
  } catch (e) {}
})();

// "+N more fares": a card lists its first 4 visible fares (after the fare
// filters) and tucks the rest behind this button. Re-run whenever filters
// or the selected fare change — a selected fare is never tucked away.
// 4 per card; 3 on the narrower round-trip columns.
var FRX_FARES_SHOWN = parseInt((document.getElementById('frReviewForm') || { dataset: {} }).dataset.faresShown, 10) || 4;
window.frxSyncMoreFares = function (row) {
  var btn = row.querySelector('.frx-more-fares');
  if (!btn) return;
  var visible = Array.prototype.filter.call(row.querySelectorAll('.frx-opt-row'), function (opt) {
    return !opt.classList.contains('frx-opt-hidden');
  });
  var tucked = 0;
  visible.forEach(function (opt, i) {
    var extra = i >= FRX_FARES_SHOWN;
    opt.classList.toggle('frx-opt-extra', extra);
    if (extra && !opt.classList.contains('selected')) tucked++;
  });
  var open = row.classList.contains('frx-fares-open');
  var extras = Math.max(0, visible.length - FRX_FARES_SHOWN);
  btn.hidden = open ? extras === 0 : tucked === 0;
  btn.innerHTML = open ? 'Show fewer fares &#9652;' : '+' + tucked + ' more fare' + (tucked === 1 ? '' : 's') + ' &#9662;';
};
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('.frx-flight').forEach(window.frxSyncMoreFares);
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('.frx-more-fares');
    if (!btn) return;
    var row = btn.closest('.frx-flight');
    row.classList.toggle('frx-fares-open');
    window.frxSyncMoreFares(row);
  });
});
