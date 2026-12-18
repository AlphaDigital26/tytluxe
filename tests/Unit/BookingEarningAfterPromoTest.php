<?php

namespace Tests\Unit;

use App\Models\Booking;
use PHPUnit\Framework\TestCase;

/**
 * "Your earning" in the admin lists: a promo comes out of our whole markup,
 * its GST included, so what is left is split back into earning and GST.
 */
class BookingEarningAfterPromoTest extends TestCase
{
    private function booking(float $margin, float $gst, float $discount): Booking
    {
        return (new Booking)->forceFill(['margin_amount' => $margin, 'gst_on_margin' => $gst, 'discount_amount' => $discount]);
    }

    public function test_no_promo_shows_the_whole_margin(): void
    {
        $this->assertSame(1000.0, $this->booking(1000, 180, 0)->earningAfterPromo());
    }

    public function test_hotel_promo_reduces_the_gst_too(): void
    {
        // ₹1,000 + ₹180 GST, ₹500 off → ₹680 left, of which ₹576.27 is ours.
        $this->assertSame(576.27, $this->booking(1000, 180, 500)->earningAfterPromo());
    }

    public function test_flight_promo_on_a_markup_that_includes_gst(): void
    {
        // ₹250 markup = ₹238.10 + ₹11.90 GST, ₹100 off → ₹150 left, ₹142.86 ours.
        $this->assertSame(142.86, $this->booking(238.10, 11.90, 100)->earningAfterPromo());
    }

    public function test_promo_as_large_as_the_markup_leaves_nothing(): void
    {
        $this->assertSame(0.0, $this->booking(1000, 180, 1180)->earningAfterPromo());
        $this->assertSame(0.0, $this->booking(1000, 180, 1500)->earningAfterPromo());
    }
}
