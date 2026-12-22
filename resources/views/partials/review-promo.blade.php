{{--
  Coupon box in the review page's Fare Summary (flights and hotels), like
  the big travel sites: type a code or tap one of the live codes. Applying
  doesn't reload the page (the hotel page holds the guest's typed details);
  the code is remembered and applied when the booking is made.
  Needs $promo (FlightController / HotelBookingController::reviewPromo) and
  an element with data-promo-total showing the Amount to Pay.
--}}
@php
  $promoApplied = $promo['applied'] ?? null;
  $promoCodes = $promo['available'] ?? [];
@endphp
@if($promoApplied || $promoCodes)
{{-- $wholeRupees (flights): amounts print without ".00", like the rest of the flight pages. --}}
<div class="rp-box" id="reviewPromo" data-url="{{ $promo['url'] }}" data-full="{{ $promo['full'] }}" data-min-digits="{{ ($wholeRupees ?? false) ? 0 : 2 }}">
  <style>
    .rp-box [hidden] { display: none !important; }
    .rp-box { margin-top: 18px; padding-top: 16px; border-top: 1px dashed rgba(201,168,76,.35); font-family: 'Jost', sans-serif; text-align: left; }
    .rp-head { display: flex; align-items: center; gap: 8px; margin: 0 0 10px; color: #e8c96b; font-size: 12px; font-weight: 700; letter-spacing: .14em; text-transform: uppercase; }
    .rp-form { display: flex; gap: 8px; }
    .rp-input { flex: 1; min-width: 0; padding: 10px 14px; border-radius: 100px; border: 1px solid rgba(255,255,255,.2); background: rgba(255,255,255,.04); color: #fff; font-size: 13.5px; text-transform: uppercase; letter-spacing: .05em; }
    .rp-input:focus { outline: 2px solid #c9a84c; outline-offset: 1px; }
    .rp-apply { padding: 10px 18px; border: none; border-radius: 100px; background: #c9a84c; color: #111; font-weight: 700; font-size: 11.5px; letter-spacing: .08em; text-transform: uppercase; cursor: pointer; }
    .rp-apply[disabled] { opacity: .6; cursor: wait; }
    .rp-msg { margin: 8px 0 0; font-size: 12.5px; }
    .rp-msg.err { color: #f3a3a3; }
    .rp-list { display: flex; flex-direction: column; gap: 8px; margin-top: 12px; }
    .rp-opt { display: flex; gap: 10px; align-items: flex-start; width: 100%; padding: 10px 12px; border: 1px solid rgba(255,255,255,.12); border-radius: 12px; background: rgba(255,255,255,.02); color: #ddd; text-align: left; cursor: pointer; font-family: inherit; }
    .rp-opt:hover:not([disabled]) { border-color: rgba(201,168,76,.6); }
    .rp-opt.on { border-color: #c9a84c; background: rgba(201,168,76,.1); }
    .rp-opt[disabled] { opacity: .55; cursor: not-allowed; }
    .rp-radio { flex: 0 0 16px; height: 16px; margin-top: 2px; border-radius: 50%; border: 2px solid rgba(255,255,255,.35); }
    .rp-opt.on .rp-radio { border-color: #c9a84c; background: radial-gradient(#c9a84c 45%, transparent 50%); }
    .rp-code { display: inline-block; padding: 1px 8px; border: 1px dashed #c9a84c; border-radius: 6px; color: #f3e6c2; font-size: 12px; font-weight: 700; letter-spacing: .08em; }
    .rp-desc { display: block; margin-top: 3px; font-size: 12px; color: #aaa; line-height: 1.4; }
    .rp-save { color: #8fd19e; font-weight: 600; }
    .rp-applied { display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 10px 12px; border-radius: 12px; background: rgba(143,209,158,.08); border: 1px solid rgba(143,209,158,.35); color: #ddd; font-size: 13px; }
    .rp-tag { display: none; margin-left: auto; flex: 0 0 auto; text-align: right; color: #8fd19e; font-size: 11.5px; font-weight: 600; line-height: 1.5; }
    .rp-tag u { color: #e8c96b; }
    .rp-opt.on .rp-tag { display: block; }
    .rp-remove { background: none; border: none; color: #e8c96b; font-size: 12px; font-weight: 600; text-decoration: underline; cursor: pointer; }
    .rp-discount-row { display: flex; justify-content: space-between; color: #8fd19e; font-size: 14px; margin: 0 0 6px; }
  </style>

  <p class="rp-head"><span aria-hidden="true">🏷</span> Offers &amp; Promo Codes</p>

  @php $appliedInList = $promoApplied && collect($promoCodes)->contains('code', $promoApplied['code']); @endphp
  {{-- A typed code that isn't in the list below; a listed code shows as its selected tile instead. --}}
  <div id="rpApplied" class="rp-applied" @if(! $promoApplied || $appliedInList) hidden @endif>
    <span>✓ <b id="rpAppliedCode" class="rp-code">{{ $promoApplied['code'] ?? '' }}</b> applied<br>
      <span class="rp-save">You save ₹<span id="rpAppliedSave">{{ ($wholeRupees ?? false) ? \App\Support\FlightMoney::format($promoApplied['discount'] ?? 0) : number_format((float) ($promoApplied['discount'] ?? 0), 2) }}</span></span></span>
    <button type="button" class="rp-remove" id="rpRemove">Remove</button>
  </div>

  <form class="rp-form" id="rpForm" @if($promoApplied) hidden @endif>
    <label for="rpInput" style="position:absolute;left:-9999px;">Promo code</label>
    <input class="rp-input" id="rpInput" placeholder="Enter promo code" autocomplete="off" maxlength="40">
    <button type="submit" class="rp-apply" id="rpApplyBtn">Apply</button>
  </form>
  <p class="rp-msg" id="rpMsg" role="status" aria-live="polite"></p>

  @if($promoCodes)
  <div class="rp-list" id="rpList">
    @foreach($promoCodes as $c)
      <button type="button" class="rp-opt {{ ($promoApplied['code'] ?? null) === $c['code'] ? 'on' : '' }}" data-code="{{ $c['code'] }}" @if($c['reason']) disabled @endif>
        <span class="rp-radio" aria-hidden="true"></span>
        <span>
          <span class="rp-code">{{ $c['code'] }}</span>
          @if(! $c['reason'] && $c['saving'] > 0)<span class="rp-save"> · Save ₹{{ number_format($c['saving'], 0) }}</span>@endif
          <span class="rp-desc">{{ $c['title'] }} — {{ $c['label'] }}@if($c['reason'])<br><em>{{ $c['reason'] }}</em>@endif</span>
        </span>
        <span class="rp-tag" aria-hidden="true">✓ Applied<br><u>Remove</u></span>
      </button>
    @endforeach
  </div>
  @endif
</div>

@push('scripts')
<script>
  (function () {
    var box = document.getElementById('reviewPromo');
    if (!box) return;
    var url = box.dataset.url;
    var form = document.getElementById('rpForm');
    var input = document.getElementById('rpInput');
    var btn = document.getElementById('rpApplyBtn');
    var msg = document.getElementById('rpMsg');
    var applied = document.getElementById('rpApplied');
    var token = { content: @json(csrf_token()) };
    var minDigits = parseInt(box.dataset.minDigits || '2', 10);
    var amount = function (n) { return Number(n).toLocaleString('en-IN', { minimumFractionDigits: minDigits, maximumFractionDigits: 2 }); };
    var money = function (n) { return '₹' + amount(n); };

    function render(data) {
      document.querySelectorAll('[data-promo-total]').forEach(function (el) { el.textContent = money(data.total); });
      // The payment charge on the discount comes off taxes & fees, so the lines still add up.
      document.querySelectorAll('[data-promo-taxes]').forEach(function (el) { el.textContent = money(Number(el.dataset.promoTaxes) - Number(data.paymentSaving || 0)); });
      document.querySelectorAll('[data-promo-row]').forEach(function (row) {
        row.style.display = data.applied ? '' : 'none';
        if (data.applied) row.querySelector('[data-promo-amount]').textContent = '− ' + money(data.applied.discount);
        if (data.applied) row.querySelector('[data-promo-code]').textContent = data.applied.code;
      });
      document.querySelectorAll('.rp-opt').forEach(function (o) { o.classList.toggle('on', !!data.applied && o.dataset.code === data.applied.code); });
      var listed = data.applied && box.querySelector('.rp-opt[data-code="' + data.applied.code + '"]');
      applied.hidden = !data.applied || !!listed;
      form.hidden = !!data.applied;
      if (data.applied) {
        document.getElementById('rpAppliedCode').textContent = data.applied.code;
        document.getElementById('rpAppliedSave').textContent = amount(data.applied.discount);
      }
    }

    function send(code) {
      btn.disabled = true;
      msg.className = 'rp-msg';
      msg.textContent = '';
      fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token ? token.content : '' },
        body: JSON.stringify({ code: code })
      }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
        .then(function (res) {
          btn.disabled = false;
          if (!res.ok) { msg.className = 'rp-msg err'; msg.textContent = '⚠️ ' + (res.d.error || 'This code could not be applied.'); return; }
          render(res.d);
          input.value = '';
          msg.textContent = '';
        })
        .catch(function () { btn.disabled = false; msg.className = 'rp-msg err'; msg.textContent = '⚠️ Could not reach the server. Please try again.'; });
    }

    form.addEventListener('submit', function (e) { e.preventDefault(); if (input.value.trim()) send(input.value.trim()); });
    document.getElementById('rpRemove').addEventListener('click', function () { send(''); });
    document.querySelectorAll('.rp-opt').forEach(function (o) {
      o.addEventListener('click', function () { if (!o.disabled) send(o.classList.contains('on') ? '' : o.dataset.code); });
    });
  })();
</script>
@endpush
@endif
