// Moved from resources/views/pages/booking-confirmation.blade.php
// Caps each amenities row to its first 3 visually-rendered rows and puts
// a "+N more" chip at the end of row 3 — measured from actual offsetTop
// per chip (not a fixed count), since how many chips fit per row depends
// on their text width and the viewport, and a fixed PHP cutoff kept
// spilling the "+more" chip onto its own 4th row.
function fitAmenityRowToThreeLines(row) {
  const moreBtn = row.querySelector('[data-bd-amenity-toggle]');
  const chips = Array.from(row.querySelectorAll('.bd-chip')).filter(function (c) { return c !== moreBtn; });
  if (!chips.length) return;

  chips.forEach(function (c) { c.hidden = false; });
  if (moreBtn) moreBtn.hidden = true;

  const tops = chips.map(function (c) { return c.offsetTop; });
  const rowTops = tops.filter(function (t, i) { return tops.indexOf(t) === i; });
  if (rowTops.length <= 3) return; // already fits in 3 rows or fewer — nothing to hide

  const thirdRowTop = rowTops[2];
  let hiddenCount = 0;
  chips.forEach(function (c, i) {
    if (tops[i] > thirdRowTop) { c.hidden = true; hiddenCount++; }
  });
  if (!hiddenCount || !moreBtn) return;

  moreBtn.textContent = '+' + hiddenCount + ' more';
  moreBtn.hidden = false;

  // If the "+more" chip itself doesn't fit on row 3, free up room by
  // hiding trailing visible chips one at a time until it does.
  let guard = 0;
  while (moreBtn.offsetTop > thirdRowTop && guard < chips.length) {
    for (let i = chips.length - 1; i >= 0; i--) {
      if (!chips[i].hidden) { chips[i].hidden = true; hiddenCount++; break; }
    }
    moreBtn.textContent = '+' + hiddenCount + ' more';
    guard++;
  }
}

function fitAllAmenityRows() {
  document.querySelectorAll('[data-bd-amenity-row]').forEach(fitAmenityRowToThreeLines);
}

fitAllAmenityRows();
window.addEventListener('resize', (function () {
  let t;
  return function () { clearTimeout(t); t = setTimeout(fitAllAmenityRows, 150); };
})());

document.querySelectorAll('[data-bd-amenity-toggle]').forEach(function (btn) {
  btn.addEventListener('click', function () {
    const row = btn.closest('.bd-chip-row');
    row.querySelectorAll('.bd-chip').forEach(function (chip) {
      if (chip !== btn) chip.hidden = false;
    });
    btn.hidden = true;
  });
});
