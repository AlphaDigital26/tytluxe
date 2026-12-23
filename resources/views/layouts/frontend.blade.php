<!DOCTYPE html>
<html lang="en-IN">
    @include('partials.head')
<body>

    {{-- ══════════════════════════════════════
         SKIP TO MAIN CONTENT (Accessibility)
    ══════════════════════════════════════ --}}
    <a href="#main-content" class="skip-link">Skip to main content</a>
    <script>
      // Shown only while a keyboard user tabs onto it. The browser can hand
      // focus back to it after a reload or Back (it's the first link on the
      // page), which kept it showing over the header — drop that focus.
      (function () {
        var link = document.currentScript.previousElementSibling;
        function drop() { if (document.activeElement === link) link.blur(); }
        drop();
        window.addEventListener('pageshow', drop);
        window.addEventListener('load', drop);
        link.addEventListener('mousedown', function (e) { e.preventDefault(); });
      })();
    </script>

    @include('partials.header')

    <main id="main-content" tabindex="-1">
        @yield('content')
    </main>

    @include('partials.footer')

    @include('partials.mobile-tabbar')
    
    <!-- TOAST HTML -->
    <div
        id="tyt-global-toast"
        class="tyt-toast"
        role="alert"
        aria-live="polite"
        aria-atomic="true"
    >
        <div class="tyt-toast-icon"><i class="fa-solid fa-check-circle" aria-hidden="true"></i></div>
        <div class="tyt-toast-content">
            <div class="tyt-toast-title">Success</div>
            <div class="tyt-toast-message">Request received! Our team will WhatsApp you shortly.</div>
        </div>
        <button class="tyt-toast-close" onclick="hideToast()" aria-label="Close notification">&times;</button>
    </div>

    @include('partials.scripts')
    
    <script>
      function showToast(title = 'Success', message = 'Request received! Our team will WhatsApp you shortly.', type = 'success') {
          const toast = document.getElementById('tyt-global-toast');
          if(!toast) return;
          toast.querySelector('.tyt-toast-title').textContent = title;
          toast.querySelector('.tyt-toast-message').textContent = message;
          
          if(type === 'error') {
              toast.querySelector('.tyt-toast-icon i').className = 'fa-solid fa-circle-exclamation';
              toast.style.borderLeftColor = '#e74c3c';
              toast.querySelector('.tyt-toast-icon').style.color = '#e74c3c';
          } else if(type === 'info') {
              toast.querySelector('.tyt-toast-icon i').className = 'fa-solid fa-circle-info';
              toast.style.borderLeftColor = '#c9a84c';
              toast.querySelector('.tyt-toast-icon').style.color = '#c9a84c';
          } else {
              toast.querySelector('.tyt-toast-icon i').className = 'fa-solid fa-check-circle';
              toast.style.borderLeftColor = '#27ae60';
              toast.querySelector('.tyt-toast-icon').style.color = '#27ae60';
          }
      
          toast.classList.add('show');
          clearTimeout(window.__tytToastTimer);
          window.__tytToastTimer = setTimeout(hideToast, type === 'info' ? 10000 : 5000);
      }
      function hideToast() {
          const toast = document.getElementById('tyt-global-toast');
          if(toast) toast.classList.remove('show');
      }
    </script>

    @if(session('page_refreshed'))
    {{-- Set by the "page expired" handler in bootstrap/app.php. --}}
    <script>
      window.addEventListener('load', function () {
          showToast('Page refreshed', @json(session('page_refreshed')), 'info');
      });
    </script>
    @endif
    
    @include('partials.cancellation-modal')

    {{-- No offers on maintenance or error pages (404, 500, 503 …). --}}
    @unless(isset($exception) || app()->isDownForMaintenance())
      @include('partials.offers-popup')
      @include('partials.offers-corner')
    @endunless

    @stack('scripts')
</body>
</html>
