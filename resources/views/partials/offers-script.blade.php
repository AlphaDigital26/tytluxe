@once
@push('scripts')
<script>
  (function () {
    // Copy a promo code (strip and pop-up).
    document.addEventListener('click', function (e) {
      var btn = e.target.closest('.tyo-copy');
      if (btn) {
        var code = btn.getAttribute('data-code');
        var done = function () {
          btn.textContent = 'COPIED';
          btn.classList.add('copied');
          setTimeout(function () { btn.textContent = 'COPY'; btn.classList.remove('copied'); }, 1800);
          if (window.showToast) showToast('Code copied', code + ' — paste it on the payment page to get your discount.', 'info');
        };
        if (navigator.clipboard) { navigator.clipboard.writeText(code).then(done, done); } else { done(); }
        return;
      }
      // Category tabs above an offers strip.
      var tab = e.target.closest('[data-tyo-tabs] .tyo-tab');
      if (tab) {
        var bar = tab.closest('[data-tyo-tabs]');
        var strip = document.getElementById(bar.getAttribute('data-tyo-tabs'));
        bar.querySelectorAll('.tyo-tab').forEach(function (t) { var on = t === tab; t.classList.toggle('active', on); t.setAttribute('aria-selected', on ? 'true' : 'false'); });
        strip.querySelectorAll('.tyo-card').forEach(function (c) { c.hidden = tab.dataset.cat !== 'all' && c.dataset.cat !== tab.dataset.cat; });
        strip.scrollTo({ left: 0 });
        return;
      }
      var arrow = e.target.closest('[data-tyo-scroll]');
      if (arrow) {
        var track = document.getElementById(arrow.getAttribute('data-tyo-scroll'));
        if (track) track.scrollBy({ left: parseInt(arrow.getAttribute('data-dir'), 10) * track.clientWidth * 0.85, behavior: 'smooth' });
      }
    });

    // Arrows grey out at the ends; a fade shows there is more to the right.
    function syncTrack(track) {
      var wrap = track.parentElement;
      var max = track.scrollWidth - track.clientWidth - 2;
      wrap.classList.toggle('tyo-more', track.scrollLeft < max);
      document.querySelectorAll('[data-tyo-scroll="' + track.id + '"]').forEach(function (b) {
        b.disabled = b.dataset.dir === '-1' ? track.scrollLeft <= 2 : track.scrollLeft >= max;
      });
    }
    document.querySelectorAll('.tyo-track').forEach(function (track) {
      track.addEventListener('scroll', function () { syncTrack(track); }, { passive: true });
      window.addEventListener('resize', function () { syncTrack(track); });
      syncTrack(track);
    });
    document.addEventListener('click', function (e) {
      if (e.target.closest('[data-tyo-tabs] .tyo-tab')) setTimeout(function () { document.querySelectorAll('.tyo-track').forEach(syncTrack); }, 50);
    });
  })();
</script>
@endpush
@endonce
