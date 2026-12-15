{{--
  Promo code box on the flight / hotel payment page (PromoCodeService).
  While it is shown, Razorpay opens from the Pay button instead of by
  itself, so the guest has time to add a code first.
--}}
@php
  $promoOffer = $booking->offer_id ? \App\Models\Offer::find($booking->offer_id) : null;
  $promoShown = \App\Services\PromoCodeService::canUseCodes($booking) && ($promoOffer || \App\Models\Offer::active()
      ->whereNotNull('promo_code')->where('coming_soon', false)
      ->where('category_key', $booking->vertical === 'flight' ? 'flights' : 'hotels')->exists());
@endphp
@if($promoShown)
<div id="promoBox" style="margin:0 0 22px; padding:16px 18px; border:1px dashed rgba(201,168,76,0.45); border-radius:14px; text-align:left; font-family:'Jost',sans-serif;">
  @if(session('promo_error'))
    <p role="alert" style="margin:0 0 10px; color:#f3a3a3; font-size:13px;">⚠️ {{ session('promo_error') }}</p>
  @elseif(session('promo_status'))
    <p role="status" style="margin:0 0 10px; color:#8fd19e; font-size:13px;">✓ {{ session('promo_status') }}</p>
  @endif

  @if($promoOffer && (float) $booking->discount_amount > 0)
    <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; color:#ddd; font-size:13px;">
      <span>Code <b style="color:#e8c96b; letter-spacing:.06em;">{{ $promoOffer->promo_code }}</b> applied<br>
        <span style="color:#aaa;">Was ₹{{ number_format(\App\Services\PromoCodeService::fullPrice($booking), 2) }} · you save <b style="color:#8fd19e;">₹{{ number_format((float) $booking->discount_amount, 2) }}</b></span></span>
      <form method="POST" action="{{ route('booking.promo', $booking->reference) }}">
        @csrf
        <input type="hidden" name="remove" value="1">
        <button type="submit" style="background:none; border:1px solid rgba(255,255,255,0.25); color:#ddd; border-radius:100px; padding:6px 14px; font-size:12px; cursor:pointer;">Remove</button>
      </form>
    </div>
  @else
    <form method="POST" action="{{ route('booking.promo', $booking->reference) }}" style="display:flex; gap:8px;">
      @csrf
      <label for="promoInput" style="position:absolute; left:-9999px;">Promo code</label>
      <input id="promoInput" name="promo_code" value="{{ old('promo_code') }}" placeholder="Have a promo code?" autocomplete="off" maxlength="40"
        style="flex:1; min-width:0; padding:11px 14px; border-radius:100px; border:1px solid rgba(255,255,255,0.2); background:rgba(255,255,255,0.04); color:#fff; font-size:14px; text-transform:uppercase;">
      <button type="submit" style="padding:11px 20px; border:none; border-radius:100px; background:#c9a84c; color:#111; font-weight:700; font-size:12px; letter-spacing:.08em; text-transform:uppercase; cursor:pointer;">Apply</button>
    </form>
    <p style="margin:8px 0 0; font-size:12px; color:#999;">See current codes on our <a href="{{ url('/offers') }}" target="_blank" style="color:#e8c96b;">Offers page</a>.</p>
  @endif
</div>
@endif
