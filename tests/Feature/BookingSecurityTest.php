<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Destination;
use App\Models\Hotel;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payment\RazorpayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Doubles\FakeRazorpayService;
use Tests\TestCase;

class BookingSecurityTest extends TestCase
{
    use RefreshDatabase;

    /** Stay dates relative to today, so the tests never go stale. */
    protected string $checkIn;

    protected string $checkOut;

    protected function setUp(): void
    {
        parent::setUp();
        $this->checkIn = now()->addDays(20)->toDateString();
        $this->checkOut = now()->addDays(23)->toDateString();
        $this->app->instance(RazorpayService::class, new FakeRazorpayService());
    }

    protected function makeHotel(string $slug, string $tjHotelId, string $country = 'India'): Hotel
    {
        $destination = Destination::create([
            'name' => 'Dubai', 'slug' => 'dubai-sec-'.$tjHotelId, 'country' => $country,
            'type' => 'city', 'for' => ['hotel'], 'is_active' => true,
        ]);

        return Hotel::create([
            'destination_id' => $destination->id,
            'title' => 'Security Test Hotel', 'slug' => $slug,
            'description' => 'x', 'category' => 'city_luxury', 'address' => 'Dubai',
            'star_rating' => 4, 'price_from' => 0, 'source' => 'tripjack',
            'tripjack_hotel_id' => $tjHotelId, 'is_active' => true,
        ]);
    }

    public function test_guest_details_browsing_stays_public(): void
    {
        Http::fake(['*/hotel/pricing' => Http::response(['options' => [], 'status' => ['success' => true]], 200)]);

        $hotel = $this->makeHotel('public-browse-hotel', '777000001');

        $this->get("/hotels/{$hotel->slug}?check_in={$this->checkIn}&check_out={$this->checkOut}&adults=2&rooms=1")
            ->assertStatus(200);
    }

    public function test_selecting_a_room_while_logged_out_redirects_to_login(): void
    {
        $hotel = $this->makeHotel('login-required-hotel', '777000002');

        $this->post("/hotels/{$hotel->slug}/review", [
            'option_id' => 'opt-x', 'check_in' => $this->checkIn, 'check_out' => $this->checkOut,
            'adults' => 2, 'children' => 0, 'rooms' => 1,
        ])->assertRedirect(route('login'));
    }

    public function test_viewing_review_page_while_logged_out_redirects_to_login(): void
    {
        $hotel = $this->makeHotel('login-required-review-hotel', '777000003');

        $this->get("/hotels/{$hotel->slug}/review")->assertRedirect(route('login'));
    }

    public function test_submitting_booking_while_logged_out_redirects_to_login(): void
    {
        $hotel = $this->makeHotel('login-required-book-hotel', '777000004');

        $this->post("/hotels/{$hotel->slug}/book", [
            'contact_email' => 'john@gmail.com', 'contact_phone' => '9876543210',
        ])->assertRedirect(route('login'));
    }

    public function test_booking_is_linked_to_the_authenticated_user(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $hotel = $this->makeHotel('linked-user-hotel', '777000005');

        session(['tripjack_booking_draft' => [
            'hotel_id' => $hotel->id, 'hid' => '777000005', 'bookingId' => 'TGS-SEC-1',
            'option' => ['optionId' => 'opt-1', 'compliance' => ['panRequired' => false, 'passportRequired' => false], 'pricing' => ['totalPrice' => 1000, 'currency' => 'INR']],
            'correlationId' => 'cid-1', 'check_in' => $this->checkIn, 'check_out' => $this->checkOut,
            'adults' => 1, 'children' => 0, 'rooms' => 1,
        ]]);

        $this->post("/hotels/{$hotel->slug}/book", [
            'contact_email' => 'john@gmail.com', 'contact_phone' => '9876543210',
            'rooms' => [0 => ['travelers' => [0 => ['title' => 'Mr', 'first_name' => 'John', 'last_name' => 'Doe']]]],
        ]);

        $booking = Booking::firstOrFail();
        $this->assertSame($user->id, $booking->user_id);
    }

    /** TripJack's Book rejects these with 1163 even when Review said panRequired: false. */
    public function test_indian_guest_at_a_hotel_abroad_must_give_pan_even_if_review_says_not_required(): void
    {
        $this->actingAs(User::factory()->create());
        $hotel = $this->makeHotel('abroad-pan-hotel', '777000020', 'United Arab Emirates');
        $draft = [
            'hotel_id' => $hotel->id, 'hid' => '777000020', 'bookingId' => 'TGS-PAN-1',
            'option' => ['optionId' => 'opt-1', 'compliance' => ['panRequired' => false, 'passportRequired' => false], 'pricing' => ['totalPrice' => 1000, 'currency' => 'INR']],
            'correlationId' => 'cid-1', 'check_in' => $this->checkIn, 'check_out' => $this->checkOut,
            'adults' => 1, 'children' => 0, 'rooms' => 1, 'nationality' => '106',
        ];
        $guest = [
            'contact_email' => 'john@gmail.com', 'contact_phone' => '9876543210',
            'rooms' => [0 => ['travelers' => [0 => ['title' => 'Mr', 'first_name' => 'John', 'last_name' => 'Doe']]]],
        ];

        session(['tripjack_booking_draft' => $draft]);
        $this->post("/hotels/{$hotel->slug}/book", $guest)->assertSessionHasErrors(['pans']);
        $this->assertSame(0, Booking::count());

        session(['tripjack_booking_draft' => $draft]);
        $this->post("/hotels/{$hotel->slug}/book", $guest + ['pan_name' => 'John Doe', 'pan_number' => 'ABCPE1234F'])->assertSessionHasNoErrors();
        $traveller = Booking::firstOrFail()->tripjack_room_traveller_payload[0]['travellerInfo'][0];
        $this->assertSame('ABCPE1234F', $traveller['pan']);
        $this->assertSame('John Doe', $traveller['panName']);
    }

    public function test_pan_stays_optional_for_a_foreign_guest_abroad_and_an_indian_guest_in_india(): void
    {
        $this->actingAs(User::factory()->create());
        $guest = [
            'contact_email' => 'john@gmail.com', 'contact_phone' => '9876543210',
            'rooms' => [0 => ['travelers' => [0 => ['title' => 'Mr', 'first_name' => 'John', 'last_name' => 'Doe']]]],
        ];
        foreach ([['United Arab Emirates', '226', '777000021'], ['India', '106', '777000022']] as [$country, $nationality, $hid]) {
            $hotel = $this->makeHotel('pan-optional-'.$hid, $hid, $country);
            session(['tripjack_booking_draft' => [
                'hotel_id' => $hotel->id, 'hid' => $hid, 'bookingId' => 'TGS-PAN-'.$hid,
                'option' => ['optionId' => 'opt-1', 'compliance' => ['panRequired' => false, 'passportRequired' => false], 'pricing' => ['totalPrice' => 1000, 'currency' => 'INR']],
                'correlationId' => 'cid-1', 'check_in' => $this->checkIn, 'check_out' => $this->checkOut,
                'adults' => 1, 'children' => 0, 'rooms' => 1, 'nationality' => $nationality,
            ]]);

            $this->post("/hotels/{$hotel->slug}/book", $guest)->assertSessionHasNoErrors();
        }
        $this->assertSame(2, Booking::count());
    }

    public function test_a_user_cannot_view_another_users_booking_confirmation(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $hotel = $this->makeHotel('confirmation-owner-hotel', '777000006');

        $booking = Booking::create([
            'reference' => 'TYTOWNERTEST', 'user_id' => $owner->id, 'vertical' => 'hotel',
            'hotel_id' => $hotel->id, 'lead_guest_name' => 'Owner', 'base_amount' => 1000,
            'total_amount' => 1000, 'status' => 'pending_payment',
        ]);

        $this->actingAs($intruder);
        $this->get("/booking/{$booking->reference}")->assertForbidden();
    }

    public function test_a_user_cannot_view_another_users_payment_page(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $hotel = $this->makeHotel('payment-owner-hotel', '777000007');

        $booking = Booking::create([
            'reference' => 'TYTOWNERTEST2', 'user_id' => $owner->id, 'vertical' => 'hotel',
            'hotel_id' => $hotel->id, 'lead_guest_name' => 'Owner', 'base_amount' => 1000,
            'total_amount' => 1000, 'status' => 'pending_payment',
        ]);
        Payment::create(['booking_id' => $booking->id, 'razorpay_order_id' => 'order_owner_1', 'amount' => 1000, 'status' => 'created']);

        $this->actingAs($intruder);
        $this->get("/booking/{$booking->reference}/pay")->assertForbidden();
    }

    #[DataProvider('invalidGuestDetailsProvider')]
    public function test_malformed_guest_details_are_rejected(string $field, string $value): void
    {
        $this->actingAs(User::factory()->create());
        $hotel = $this->makeHotel('validation-hotel-'.\Illuminate\Support\Str::slug($field), '777000008'.crc32($field.$value));

        session(['tripjack_booking_draft' => [
            'hotel_id' => $hotel->id, 'hid' => (string) $hotel->tripjack_hotel_id, 'bookingId' => 'TGS-VAL-1',
            'option' => ['optionId' => 'opt-1', 'compliance' => ['panRequired' => true, 'passportRequired' => false], 'pricing' => ['totalPrice' => 1000, 'currency' => 'INR']],
            'correlationId' => 'cid-1', 'check_in' => $this->checkIn, 'check_out' => $this->checkOut,
            'adults' => 1, 'children' => 0, 'rooms' => 1,
        ]]);

        $payload = [
            'contact_email' => 'john@gmail.com', 'contact_phone' => '9876543210',
            'pan_name' => 'John Doe', 'pan_number' => 'ABCPE1234F',
            'rooms' => [0 => ['travelers' => [0 => ['title' => 'Mr', 'first_name' => 'John', 'last_name' => 'Doe']]]],
        ];
        data_set($payload, $field, $value);

        $this->post("/hotels/{$hotel->slug}/book", $payload)->assertSessionHasErrors();
        $this->assertSame(0, Booking::count());
    }

    public static function invalidGuestDetailsProvider(): array
    {
        return [
            'PAN with wrong format' => ['pan_number', 'NOTAPAN123'],
            'phone with too few digits' => ['contact_phone', '12345'],
            'PAN name containing digits' => ['pan_name', 'John123'],
            'traveler first name containing digits' => ['rooms.0.travelers.0.first_name', 'John1'],
        ];
    }

    public function test_missing_profile_phone_is_filled_from_booking(): void
    {
        $user = User::factory()->create(['phone' => null]);
        $this->actingAs($user);
        $hotel = $this->makeHotel('profile-phone-sync-hotel', '777000099');

        session(['tripjack_booking_draft' => [
            'hotel_id' => $hotel->id, 'hid' => '777000099', 'bookingId' => 'TGS-SYNC-1',
            'option' => ['optionId' => 'opt-1', 'compliance' => ['panRequired' => false, 'passportRequired' => false], 'pricing' => ['totalPrice' => 1000, 'currency' => 'INR']],
            'correlationId' => 'cid-1', 'check_in' => $this->checkIn, 'check_out' => $this->checkOut,
            'adults' => 1, 'children' => 0, 'rooms' => 1,
        ]]);

        $this->post("/hotels/{$hotel->slug}/book", [
            'contact_email' => 'john@gmail.com', 'contact_phone' => '9876543210',
            'rooms' => [0 => ['travelers' => [0 => ['title' => 'Mr', 'first_name' => 'John', 'last_name' => 'Doe']]]],
        ]);

        $this->assertSame('9876543210', $user->fresh()->phone);
    }

    public function test_profile_phone_already_set_is_never_overwritten(): void
    {
        $user = User::factory()->create(['phone' => '9111111111']);
        $this->actingAs($user);
        $hotel = $this->makeHotel('profile-phone-keep-hotel', '777000098');

        session(['tripjack_booking_draft' => [
            'hotel_id' => $hotel->id, 'hid' => '777000098', 'bookingId' => 'TGS-SYNC-2',
            'option' => ['optionId' => 'opt-1', 'compliance' => ['panRequired' => false, 'passportRequired' => false], 'pricing' => ['totalPrice' => 1000, 'currency' => 'INR']],
            'correlationId' => 'cid-1', 'check_in' => $this->checkIn, 'check_out' => $this->checkOut,
            'adults' => 1, 'children' => 0, 'rooms' => 1,
        ]]);

        $this->post("/hotels/{$hotel->slug}/book", [
            'contact_email' => 'john@gmail.com', 'contact_phone' => '9222222222',
            'rooms' => [0 => ['travelers' => [0 => ['title' => 'Mr', 'first_name' => 'John', 'last_name' => 'Doe']]]],
        ]);

        $this->assertSame('9111111111', $user->fresh()->phone);
    }

    public function test_package_booking_page_is_only_for_the_guest_who_booked_it(): void
    {
        $owner = User::factory()->create();
        $package = \App\Models\Package::create(['title' => 'Kerala Escape', 'slug' => 'kerala-sec', 'description' => 'x', 'tour_type' => 'group', 'duration_nights' => 5, 'price_from' => 1000, 'is_active' => true]);
        Booking::create(['reference' => 'TYTPKGSEC01', 'user_id' => $owner->id, 'vertical' => 'package', 'package_id' => $package->id, 'pax_adults' => 2, 'lead_guest_name' => 'G', 'base_amount' => 1, 'total_amount' => 1, 'status' => 'confirmed', 'check_in' => today()->addDays(20)->toDateString()]);

        $this->get('/booking/TYTPKGSEC01')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/booking/TYTPKGSEC01')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/booking/TYTPKGSEC01/invoice')->assertForbidden();
        $this->actingAs($owner)->get('/booking/TYTPKGSEC01')->assertOk();
    }
}
