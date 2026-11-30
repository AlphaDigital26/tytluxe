// Moved from resources/views/partials/hotel-country-pill.blade.php
document.addEventListener('DOMContentLoaded', function () {
  const wraps = document.querySelectorAll('.htl-cc-wrap');
  const closeAll = (except) => wraps.forEach(w => {
    if (w !== except) { w.classList.remove('open'); w.querySelector('.htl-cc-trigger').setAttribute('aria-expanded', 'false'); }
  });
  wraps.forEach(function (wrap) {
    const trigger = wrap.querySelector('.htl-cc-trigger');
    const input = wrap.querySelector('.htl-cc-input');
    const current = wrap.querySelector('.htl-cc-current');
    const search = wrap.querySelector('.htl-cc-search');
    const opts = wrap.querySelectorAll('.htl-cc-opt');
    const empty = wrap.querySelector('.htl-cc-empty');

    trigger.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      closeAll(wrap);
      const open = wrap.classList.toggle('open');
      trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (open) {
        search.value = '';
        search.dispatchEvent(new Event('input'));
        search.focus();
        const sel = wrap.querySelector('.htl-cc-opt.selected');
        if (sel) sel.scrollIntoView({ block: 'nearest' });
      }
    });
    search.addEventListener('input', function () {
      const q = search.value.trim().toLowerCase();
      let shown = 0;
      opts.forEach(o => { const hit = o.dataset.name.toLowerCase().includes(q); o.hidden = !hit; if (hit) shown++; });
      empty.hidden = shown > 0;
    });
    search.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') {
        e.preventDefault(); // never submit the search form from here
        const first = Array.from(opts).find(o => !o.hidden);
        if (first) first.click();
      } else if (e.key === 'Escape') {
        wrap.classList.remove('open');
        trigger.setAttribute('aria-expanded', 'false');
        trigger.focus();
      }
    });
    opts.forEach(function (opt) {
      opt.addEventListener('click', function () {
        opts.forEach(o => o.classList.remove('selected'));
        opt.classList.add('selected');
        input.value = opt.dataset.value;
        current.textContent = opt.dataset.name;
        wrap.classList.remove('open');
        trigger.setAttribute('aria-expanded', 'false');
      });
    });
  });
  document.addEventListener('click', function (e) {
    wraps.forEach(w => { if (!w.contains(e.target)) { w.classList.remove('open'); w.querySelector('.htl-cc-trigger').setAttribute('aria-expanded', 'false'); } });
  });
});
