<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Offer discounts are predictable and promo codes follow the admin's rules. */
class OfferRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function offer(array $extra = []): Offer
    {
        return Offer::create(array_merge([
            'title' => 'Flight sale', 'category_key' => 'flights', 'sort_order' => 1,
            'discount_type' => 'percentage', 'discount_value' => 10,
            'promo_code' => 'fly10', 'valid_from' => now()->subDay(), 'valid_to' => now()->addMonth(),
            'is_active' => true, 'flight_scope' => 'all',
        ], $extra));
    }

    protected function used(Offer $offer, User $user, string $status = 'confirmed'): void
    {
        Booking::forceCreate([
            'reference' => 'TYT'.strtoupper(substr(md5(uniqid()), 0, 8)), 'user_id' => $user->id, 'vertical' => 'flight',
            'status' => $status, 'offer_id' => $offer->id, 'total_amount' => 5000, 'base_amount' => 5000, 'currency' => 'INR',
            'lead_guest_name' => 'Test Guest', 'guest_email' => 'g@example.com', 'pax_adults' => 1,
        ]);
    }

    public function test_discount_is_the_same_every_time_and_capped(): void
    {
        $offer = $this->offer(['max_discount' => 2000, 'is_upto' => true, 'upto_options' => [5, 50]]);

        $this->assertSame(1000.0, $offer->calculateAppliedDiscount(10000));
        $this->assertSame(1000.0, $offer->calculateAppliedDiscount(10000));
        $this->assertSame(2000.0, $offer->calculateAppliedDiscount(50000));
        $this->assertSame('UP TO ₹2,000 OFF', $offer->discount_label);
        $this->assertSame('10% off, max ₹2,000', $offer->discount_detail);
    }

    public function test_flat_percentage_has_no_ceiling_and_upto_is_always_a_percentage(): void
    {
        // A cap left over on a FLAT offer is dropped when it is saved.
        $flat = $this->offer(['is_upto' => false, 'max_discount' => 500]);
        $this->assertNull($flat->fresh()->max_discount);
        $this->assertSame(5000.0, $flat->fresh()->calculateAppliedDiscount(50000));
        $this->assertSame('FLAT 10% OFF', $flat->discount_label);

        $upto = $this->offer(['promo_code' => 'UPTO', 'is_upto' => true, 'max_discount' => 1500]);
        $this->assertSame('percentage', $upto->fresh()->discount_type);
        $this->assertSame(500.0, $upto->fresh()->calculateAppliedDiscount(5000));
        $this->assertSame(1500.0, $upto->fresh()->calculateAppliedDiscount(50000));
    }

    public function test_upto_amount_shows_the_maximum_and_gives_the_set_amount(): void
    {
        $offer = $this->offer(['promo_code' => 'UPTO100', 'is_upto' => true, 'discount_type' => 'fixed', 'discount_value' => 80, 'max_discount' => 100])->fresh();

        $this->assertSame('fixed', $offer->discount_type);
        $this->assertSame('UP TO ₹100 OFF', $offer->discount_label);
        $this->assertNull($offer->discount_detail);
        $this->assertSame(80.0, $offer->calculateAppliedDiscount(5000));
        $this->assertSame(80.0, $offer->calculateAppliedDiscount(50000));
    }

    public function test_fixed_discount_never_exceeds_the_order_and_respects_minimum(): void
    {
        $offer = $this->offer(['discount_type' => 'fixed', 'discount_value' => 1500, 'min_order_value' => 1000]);

        $this->assertSame(0.0, $offer->calculateAppliedDiscount(900));
        $this->assertSame(1200.0, $offer->calculateAppliedDiscount(1200));
        $this->assertSame('FLAT ₹1,500 OFF', $offer->discount_label);
    }

    public function test_code_is_saved_in_capitals_and_found_either_way(): void
    {
        $offer = $this->offer();

        $this->assertSame('FLY10', $offer->fresh()->promo_code);
        $this->assertTrue($offer->is(Offer::findByCode(' fly10 ')));
    }

    public function test_rules_are_checked(): void
    {
        $user = User::factory()->create();

        $this->assertNull($this->offer()->rejectionReason($user, 'flight', 5000, false));
        $this->assertSame('This code is not valid for this booking.', $this->offer(['promo_code' => 'A1'])->rejectionReason($user, 'hotel', 5000));
        $this->assertSame('This code is only for international flights.', $this->offer(['promo_code' => 'A2', 'flight_scope' => 'international'])->rejectionReason($user, 'flight', 5000, false));
        $this->assertStringContainsString('starts on', $this->offer(['promo_code' => 'A3', 'valid_from' => now()->addWeek()])->rejectionReason($user, 'flight', 5000));
        $this->assertStringContainsString('at least', $this->offer(['promo_code' => 'A4', 'min_order_value' => 9000])->rejectionReason($user, 'flight', 5000));
        $this->assertSame('This code is not valid for this booking.', $this->offer(['promo_code' => 'A5', 'category_key' => 'cruises'])->rejectionReason($user, 'flight', 5000));
    }

    public function test_usage_limits_and_first_booking(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $perUser = $this->offer(['per_user_limit' => 1]);
        $this->used($perUser, $user);
        $this->assertSame('You have already used this code.', $perUser->rejectionReason($user, 'flight', 5000));
        $this->assertNull($perUser->rejectionReason($other, 'flight', 5000));

        $total = $this->offer(['promo_code' => 'ONCE', 'usage_limit' => 1]);
        $this->used($total, $other, 'cancelled'); // never paid: doesn't count
        $this->assertNull($total->rejectionReason($user, 'flight', 5000));
        $this->used($total, $other);
        $this->assertSame('This code has been fully used.', $total->rejectionReason($user, 'flight', 5000));

        $first = $this->offer(['promo_code' => 'FIRST', 'first_booking_only' => true]);
        $this->assertSame('This code is only for your first booking.', $first->rejectionReason($user, 'flight', 5000));
    }

    public function test_offers_page_hides_future_and_used_up_offers(): void
    {
        $this->offer(['title' => 'Live now offer']);
        $this->offer(['title' => 'Next week offer', 'promo_code' => 'NEXT', 'valid_from' => now()->addWeek()]);
        $gone = $this->offer(['title' => 'Used up offer', 'promo_code' => 'GONE', 'usage_limit' => 1]);
        $this->used($gone, User::factory()->create());

        $this->get('/offers')->assertOk()
            ->assertSee('Live now offer')
            ->assertDontSee('Next week offer')
            ->assertDontSee('Used up offer');
    }
}
