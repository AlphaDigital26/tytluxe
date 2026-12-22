<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Offer;
use App\Models\User;
use App\Services\PromoCodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Promo codes on the flight / hotel payment page, never beyond our markup. */
class PromoCheckoutTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    protected function offer(array $extra = []): Offer
    {
        return Offer::create(array_merge([
            'title' => 'Sale', 'category_key' => 'hotels', 'sort_order' => 1,
            'discount_type' => 'fixed', 'discount_value' => 500, 'promo_code' => 'SAVE500',
            'valid_from' => now()->subDay(), 'valid_to' => now()->addMonth(), 'is_active' => true, 'flight_scope' => 'all',
        ], $extra));
    }

    /** ₹10,000 hotel: TripJack 8,800, our markup 880 + 44 GST. */
    protected function booking(array $extra = []): Booking
    {
        return Booking::forceCreate(array_merge([
            'reference' => 'TYT'.strtoupper(substr(md5(uniqid()), 0, 8)), 'user_id' => $this->user->id,
            'vertical' => 'hotel', 'status' => 'pending_payment', 'lead_guest_name' => 'Asha Guest',
            'guest_email' => 'g@example.com', 'pax_adults' => 1, 'currency' => 'INR',
            'base_amount' => 8800, 'tripjack_total_price' => 8800, 'total_amount' => 10000, 'tax_amount' => 1200, 'razorpay_recovery' => 236,
            'margin_amount' => 880, 'gst_on_margin' => 44,
        ], $extra));
    }

    public function test_guest_applies_and_removes_a_code(): void
    {
        $offer = $this->offer();
        $booking = $this->booking();

        $this->actingAs($this->user)->post(route('booking.promo', $booking->reference), ['promo_code' => 'save500'])
            ->assertRedirect(route('hotel.payment.show', $booking->reference))
            ->assertSessionHas('promo_status');

        $booking->refresh();
        $this->assertSame($offer->id, $booking->offer_id);
        $this->assertEquals(500, $booking->discount_amount);
        // Razorpay takes 2.36% of what the guest pays, so ₹500 off also saves
        // 500 ÷ 0.9764 − 500 = ₹12.09 of payment charge (as the offline invoice).
        $this->assertEquals(9487.91, $booking->total_amount);
        $this->assertEquals(223.91, $booking->razorpay_recovery);
        // Invoice: base + taxes − discount = total.
        $this->assertEquals(1187.91, $booking->tax_amount);
        $this->assertEquals(10000, PromoCodeService::fullPrice($booking));

        $this->actingAs($this->user)->post(route('booking.promo', $booking->reference), ['remove' => 1]);
        $booking->refresh();
        $this->assertNull($booking->offer_id);
        $this->assertEquals(0, $booking->discount_amount);
        $this->assertEquals(10000, $booking->total_amount);
        $this->assertEquals(236, $booking->razorpay_recovery);
        $this->assertEquals(1200, $booking->tax_amount);
    }

    public function test_once_per_guest_code_is_dropped_from_an_old_booking_once_another_used_it(): void
    {
        $offer = $this->offer(['per_user_limit' => 1]);
        // An older unpaid booking still carrying the code (its hold window gone)…
        $old = $this->booking(['offer_id' => $offer->id, 'discount_amount' => 500, 'total_amount' => 9487.91, 'created_at' => now()->subDay()]);
        // …while a newer booking used the code and was paid.
        $this->booking(['offer_id' => $offer->id, 'discount_amount' => 500, 'total_amount' => 9487.91, 'status' => 'confirmed']);

        $message = app(\App\Services\PromoCodeService::class)->recheckApplied($old);

        $this->assertStringContainsString('already used it', $message);
        $old->refresh();
        $this->assertNull($old->offer_id);
        $this->assertEquals(10000, $old->total_amount);
    }

    public function test_domestic_only_code_is_not_given_when_the_route_is_unknown(): void
    {
        $offer = $this->offer(['category_key' => 'flights', 'flight_scope' => 'domestic']);

        $this->assertSame('This code is only for domestic flights.', $offer->rejectionReason($this->user, 'flight', 10000, null));
        $this->assertNull($offer->rejectionReason($this->user, 'flight', 10000, false));
    }

    public function test_recheck_keeps_a_code_this_booking_is_entitled_to(): void
    {
        $offer = $this->offer(['per_user_limit' => 1]);
        $booking = $this->booking(['offer_id' => $offer->id, 'discount_amount' => 500, 'total_amount' => 9487.91]);

        $this->assertNull(app(\App\Services\PromoCodeService::class)->recheckApplied($booking));
        $this->assertEquals(9487.91, $booking->fresh()->total_amount);
    }

    public function test_discount_never_goes_beyond_our_markup(): void
    {
        $this->offer(['discount_type' => 'percentage', 'discount_value' => 50, 'promo_code' => 'HALF']);
        $booking = $this->booking();

        $discount = app(PromoCodeService::class)->apply($booking, 'HALF', $this->user);

        $this->assertEquals(924, $discount); // markup 880 + 44 GST, not 50% of 10,000
        $this->assertEquals(9053.67, $booking->fresh()->total_amount); // − 924 − its ₹22.33 payment charge
    }

    public function test_changing_code_starts_from_the_full_price(): void
    {
        $this->offer();
        $this->offer(['promo_code' => 'SAVE200', 'discount_value' => 200]);
        $booking = $this->booking();
        $service = app(PromoCodeService::class);

        $service->apply($booking, 'SAVE500', $this->user);
        $service->apply($booking->fresh(), 'SAVE200', $this->user);

        $this->assertEquals(9795.17, $booking->fresh()->total_amount); // − 200 − ₹4.83 payment charge
    }

    /** The case from 2026-12-22: online was ₹19,245.35, the offline invoice ₹19,242.93. */
    public function test_online_price_after_a_code_matches_the_offline_invoice(): void
    {
        $this->offer(['discount_value' => 100, 'promo_code' => 'SAVE100']);
        $price = \App\Services\HotelPricingService::price(17093.94, 4);
        $booking = $this->booking([
            'base_amount' => 17089.74, 'tripjack_total_price' => 17093.94, 'total_amount' => $price['customer_price'],
            'tax_amount' => round($price['customer_price'] - 17089.74, 2), 'razorpay_recovery' => $price['razorpay_recovery'],
            'margin_amount' => $price['margin_amount'], 'gst_on_margin' => $price['gst_on_margin'],
        ]);

        app(PromoCodeService::class)->apply($booking, 'SAVE100', $this->user);

        $offline = \App\Models\OfflineInvoice::calculate('hotel', ['check_in' => '2027-01-04', 'check_out' => '2027-01-06', 'rooms' => 2], 17093.94, 0, 10, 0, 100, 2.36);
        $this->assertEquals(19242.93, $offline['total']);
        $this->assertEquals(19242.93, (float) $booking->fresh()->total_amount);
    }

    public function test_wrong_codes_are_refused_with_a_reason(): void
    {
        $this->offer(['promo_code' => 'FLYONLY', 'category_key' => 'flights']);
        $booking = $this->booking();

        $this->actingAs($this->user)->post(route('booking.promo', $booking->reference), ['promo_code' => 'NOPE'])
            ->assertSessionHas('promo_error', 'This promo code is not valid.');
        $this->actingAs($this->user)->post(route('booking.promo', $booking->reference), ['promo_code' => 'FLYONLY'])
            ->assertSessionHas('promo_error', 'This code is not valid for this booking.');

        $this->assertEquals(10000, $booking->fresh()->total_amount);
    }

    public function test_paid_bookings_and_other_guests_cannot_use_it(): void
    {
        $this->offer();
        $paid = $this->booking(['status' => 'confirmed']);

        $this->actingAs($this->user)->post(route('booking.promo', $paid->reference), ['promo_code' => 'SAVE500'])
            ->assertSessionHas('promo_error');
        $this->assertEquals(10000, $paid->fresh()->total_amount);

        $this->actingAs(User::factory()->create())->post(route('booking.promo', $this->booking()->reference), ['promo_code' => 'SAVE500'])
            ->assertForbidden();
    }

    public function test_after_a_reprice_the_code_is_applied_to_the_new_price(): void
    {
        $this->offer(['discount_type' => 'percentage', 'discount_value' => 5, 'promo_code' => 'FIVE']);
        $booking = $this->booking();
        $service = app(PromoCodeService::class);
        $service->apply($booking, 'FIVE', $this->user);

        // Reprice: full new price written over total_amount, as repriceBooking() does.
        $booking->refresh()->update(['total_amount' => 12000, 'tax_amount' => 1440, 'razorpay_recovery' => 283.2, 'margin_amount' => 1056, 'gst_on_margin' => 52.8]);
        $service->reapplyAfterReprice($booking);

        $this->assertEquals(600, $booking->fresh()->discount_amount);
        $this->assertEquals(11385.5, $booking->fresh()->total_amount); // − 600 − ₹14.50 payment charge
    }

    public function test_hotel_review_page_applies_a_code_without_reloading(): void
    {
        $this->offer();
        $hotel = \App\Models\Hotel::factory()->create(['is_active' => true]);
        $draft = [
            'hotel_id' => $hotel->id, 'bookingId' => 'HOLD123', 'check_in' => now()->addDays(10)->toDateString(),
            'check_out' => now()->addDays(11)->toDateString(), 'rooms' => 1,
            'option' => ['pricing' => ['totalPrice' => 8800, 'customerPrice' => 10000]],
        ];

        $this->actingAs($this->user)->withSession(['tripjack_booking_draft' => $draft])
            ->postJson(route('hotel.review.promo', $hotel->slug), ['code' => 'save500'])
            ->assertOk()
            ->assertJsonPath('applied.code', 'SAVE500')
            ->assertJsonPath('total', 9487.91)
            ->assertJsonPath('paymentSaving', 12.09);
        $this->assertSame('SAVE500', PromoCodeService::remembered('hotel'));

        $this->postJson(route('hotel.review.promo', $hotel->slug), ['code' => 'NOPE'])
            ->assertStatus(422)->assertJsonPath('error', 'This promo code is not valid.');

        $this->postJson(route('hotel.review.promo', $hotel->slug), ['code' => ''])
            ->assertOk()->assertJsonPath('applied', null)->assertJsonPath('total', 10000);
        $this->assertNull(PromoCodeService::remembered('hotel'));
    }

    public function test_code_chosen_on_review_is_applied_when_the_booking_is_made(): void
    {
        $this->offer();
        $this->actingAs($this->user);
        PromoCodeService::remember('hotel', 'SAVE500');
        $booking = $this->booking();

        $this->assertNull(app(PromoCodeService::class)->applyRemembered($booking, $this->user));
        $this->assertEquals(9487.91, $booking->fresh()->total_amount);
        $this->assertNull(PromoCodeService::remembered('hotel')); // used once
    }

    public function test_review_code_that_no_longer_applies_says_why(): void
    {
        $this->offer(['min_order_value' => 50000]);
        $this->actingAs($this->user);
        PromoCodeService::remember('hotel', 'SAVE500');

        $error = app(PromoCodeService::class)->applyRemembered($this->booking(), $this->user);

        $this->assertStringContainsString('could not be applied', $error);
    }

    public function test_abandoned_unpaid_bookings_free_the_code_again(): void
    {
        $offer = $this->offer(['usage_limit' => 1]);
        $old = $this->booking(['offer_id' => $offer->id]);
        $old->forceFill(['created_at' => now()->subHours(3)])->saveQuietly();

        $this->assertNull($offer->rejectionReason($this->user, 'hotel', 10000));

        $this->booking(['offer_id' => $offer->id]); // being paid right now
        $this->assertSame('This code has been fully used.', $offer->rejectionReason($this->user, 'hotel', 10000));
    }
}
