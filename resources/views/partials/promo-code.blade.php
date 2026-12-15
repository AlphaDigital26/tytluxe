{{--
  Payment page (flight / hotel): the promo code chosen on the review page,
  already taken off the amount — or why it could no longer be applied.
  Codes are chosen on the review page (partials/review-promo).
--}}
@php
  $promoOffer = $booking->offer_id && (float) $booking->discount_amount > 0 ? \App\Models\Offer::find($booking->offer_id) : null;
@endphp
@if(session('promo_error'))
  <p role="alert" style="margin:0 0 18px; color:#f3a3a3; font-size:13px; font-family:'Jost',sans-serif;">⚠️ {{ session('promo_error') }}</p>
@endif
@if($promoOffer)
  <p style="margin:-14px 0 22px; color:#aaa; font-size:13px; font-family:'Jost',sans-serif;">
    Promo code <b style="color:#e8c96b; letter-spacing:.06em;">{{ $promoOffer->promo_code }}</b> applied ·
    was ₹{{ number_format(\App\Services\PromoCodeService::fullPrice($booking), 2) }} ·
    <b style="color:#8fd19e;">you save ₹{{ number_format((float) $booking->discount_amount, 2) }}</b>
  </p>
@endif
