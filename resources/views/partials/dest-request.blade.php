{{-- "Don't see your destination? Let us know" at the foot of a destination
     dropdown, as on TripJack. Sends what the guest typed in $input (the
     search box's id) to Admin → Destination requests. --}}
<div class="dest-request" data-dest-request data-input="{{ $input }}" data-url="{{ route('hotels.destination-request') }}" data-token="{{ csrf_token() }}">
  <span class="dest-request-ask">Don't see your destination? <button type="button" class="dest-request-btn">Let us know</button></span>
  <span class="dest-request-msg" hidden></span>
</div>

@once
@push('styles')
<style>
  .dest-request { border-top: 1px solid rgba(255,255,255,0.08); padding: 12px 14px; text-align: center; font-family: 'Jost', sans-serif; font-size: 13px; color: rgba(255,255,255,0.6); }
  .dest-request-btn { background: none; border: none; padding: 0; color: #c9a84c; font: inherit; font-weight: 600; cursor: pointer; text-decoration: underline; text-underline-offset: 3px; }
  .dest-request-btn:hover { color: #e8c96b; }
  .dest-request-msg { display: inline-flex; align-items: center; gap: 8px; color: #8fd19e; text-align: left; }
  .dest-request-msg.warn { color: #e8c96b; }
  .dest-request [hidden] { display: none !important; }
</style>
@endpush
@push('scripts')
<script>
  // Bound to each button: the dropdown stops clicks reaching the page.
  document.querySelectorAll('[data-dest-request] .dest-request-btn').forEach(function (btn) { btn.addEventListener('click', function (e) {
    e.preventDefault();
    const box = btn.closest('[data-dest-request]');
    const input = document.getElementById(box.dataset.input);
    const ask = box.querySelector('.dest-request-ask');
    const msg = box.querySelector('.dest-request-msg');
    const query = (input ? input.value : '').trim();
    const show = function (text, warn) { msg.textContent = text; msg.classList.toggle('warn', !!warn); msg.hidden = false; };

    if (query.length < 2) {
      show('Type the place you are looking for, then tap "Let us know".', true);
      if (input) input.focus();
      return;
    }
    btn.disabled = true;
    fetch(box.dataset.url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': box.dataset.token },
      body: JSON.stringify({ query: query }),
    }).then(function (r) { return r.ok ? r.json() : Promise.reject(r.status); })
      .then(function (data) { ask.hidden = true; show('✓ ' + data.message); })
      .catch(function (status) { show(status === 429 ? 'Too many requests — please try again in a minute.' : 'Sorry, that did not go through. Please try again.', true); })
      .finally(function () { btn.disabled = false; });
  }); });
  // Typing something new brings the question back.
  document.addEventListener('input', function (e) {
    document.querySelectorAll('[data-dest-request]').forEach(function (box) {
      if (box.dataset.input !== e.target.id) return;
      box.querySelector('.dest-request-ask').hidden = false;
      box.querySelector('.dest-request-msg').hidden = true;
    });
  });
</script>
@endpush
@endonce
