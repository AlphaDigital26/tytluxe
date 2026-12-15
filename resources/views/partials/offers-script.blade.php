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
      var arrow = e.target.closest('[data-tyo-scroll]');
      if (arrow) {
        var track = document.getElementById(arrow.getAttribute('data-tyo-scroll'));
        if (track) track.scrollBy({ left: parseInt(arrow.getAttribute('data-dir'), 10) * track.clientWidth * 0.85, behavior: 'smooth' });
      }
    });
  })();
</script>
@endpush
@endonce
