<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Destination;
use App\Models\Hotel;
use App\Models\Package;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Before going live: test bookings and hotels go, packages stay. */
class ClearTestDataTest extends TestCase
{
    use RefreshDatabase;

    protected Hotel $usedByPackage;
    protected Hotel $plainHotel;
    protected Booking $packageBooking;

    protected function setUp(): void
    {
        parent::setUp();

        $goa = Destination::create(['slug' => 'goa', 'name' => 'Goa', 'country' => 'India']);
        $hotel = fn (string $slug) => Hotel::create([
            'destination_id' => $goa->id, 'title' => $slug, 'slug' => $slug, 'description' => 'x',
            'category' => 'city_luxury', 'address' => 'Goa', 'star_rating' => 4, 'price_from' => 0, 'is_active' => true,
        ]);
        $this->usedByPackage = $hotel('beach-resort');
        $this->plainHotel = $hotel('test-hotel');

        $package = Package::create(['title' => 'Goa', 'slug' => 'goa-3n', 'description' => 'x', 'tour_type' => 'group', 'duration_nights' => 3, 'price_from' => 1, 'is_active' => true]);
        $package->stays()->create(['hotel_id' => $this->usedByPackage->id, 'nights' => 3]);

        $user = User::factory()->create();
        $make = fn (string $ref, string $vertical, array $extra = []) => Booking::create($extra + [
            'reference' => $ref, 'user_id' => $user->id, 'vertical' => $vertical, 'pax_adults' => 1,
            'lead_guest_name' => 'Test', 'base_amount' => 100, 'total_amount' => 100, 'status' => 'confirmed',
        ]);
        $this->packageBooking = $make('TYTPKG', 'package', ['package_id' => $package->id]);
        $make('TYTHTL', 'hotel', ['hotel_id' => $this->plainHotel->id]);
        $make('TYTFLT', 'flight');
        $make('TYTCAB', 'cab');

        foreach (Booking::all() as $b) {
            Payment::create(['booking_id' => $b->id, 'razorpay_order_id' => uniqid('order_'), 'amount' => 100, 'currency' => 'INR', 'status' => 'captured']);
        }
    }

    public function test_without_force_nothing_is_deleted(): void
    {
        $this->artisan('site:clear-test-data')->assertSuccessful();

        $this->assertSame(4, Booking::count());
        $this->assertSame(2, Hotel::count());
    }

    public function test_it_deletes_test_bookings_and_hotels_but_keeps_packages(): void
    {
        $this->artisan('site:clear-test-data', ['--force' => true])
            ->expectsConfirmation('Delete all of the above? This cannot be undone without a backup.', 'yes')
            ->assertSuccessful();

        $this->assertSame([$this->packageBooking->id], Booking::pluck('id')->all());
        $this->assertSame(1, Payment::count());
        $this->assertSame(1, Package::count());
        $this->assertSame([$this->usedByPackage->id], Hotel::pluck('id')->all());
        $this->assertSame(1, User::count());
    }

    public function test_with_destinations_it_deletes_only_unused_destinations(): void
    {
        $dubai = Destination::create(['slug' => 'dubai', 'name' => 'Dubai', 'country' => 'UAE', 'for' => ['hotel']]);
        Hotel::create(['destination_id' => $dubai->id, 'title' => 'Dubai Test', 'slug' => 'dubai-test', 'description' => 'x',
            'category' => 'city_luxury', 'address' => 'Dubai', 'star_rating' => 4, 'price_from' => 0, 'is_active' => true]);
        $manali = Destination::create(['slug' => 'manali', 'name' => 'Manali', 'country' => 'India', 'for' => ['package']]);
        $bali = Destination::create(['slug' => 'bali', 'name' => 'Bali', 'country' => 'Indonesia', 'for' => ['hotel']]);
        Package::create(['title' => 'Bali', 'slug' => 'bali-4n', 'description' => 'x', 'tour_type' => 'group', 'duration_nights' => 4, 'price_from' => 1, 'is_active' => true, 'destination_id' => $bali->id]);

        $this->artisan('site:clear-test-data', ['--force' => true, '--with-destinations' => true])
            ->expectsConfirmation('Delete all of the above? This cannot be undone without a backup.', 'yes')
            ->assertSuccessful();

        // Goa (the package's hotel), Manali (a package destination) and Bali (a package uses it) stay.
        $this->assertEqualsCanonicalizing(['goa', 'manali', 'bali'], Destination::pluck('slug')->all());
        $this->assertSame([$this->usedByPackage->id], Hotel::pluck('id')->all());
    }
}
