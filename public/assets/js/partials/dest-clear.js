/* Destination box (hotels page and the hotel page's "modify search"): a
   clear (x) button while the box has text, so a guest can start a new city
   without deleting it letter by letter. Clearing fires the box's own
   "input" event, so its existing code forgets the picked place and shows
   the list again. */
(function () {
  document.querySelectorAll('.htl-dest-input-wrap').forEach(function (wrap) {
    const input = wrap.querySelector('input[type="text"]');
    const btn = wrap.querySelector('.htl-dest-clear');
    if (!input || !btn) return;

    function sync() {
      const has = input.value.length > 0;
      btn.hidden = !has;
      wrap.classList.toggle('has-value', has);
    }

    input.addEventListener('input', sync);
    // A place picked from the list sets the value in code (no input event).
    input.addEventListener('change', sync);
    new MutationObserver(sync).observe(input, { attributes: true, attributeFilter: ['value'] });
    document.addEventListener('click', sync);
    sync();

    // Keep the cursor in the box while pressing the button.
    btn.addEventListener('mousedown', function (e) { e.preventDefault(); });
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      input.value = '';
      input.dispatchEvent(new Event('input', { bubbles: true }));
      input.focus();
      sync();
    });
  });
})();
