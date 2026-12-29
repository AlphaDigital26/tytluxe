<?php

namespace Tests\Feature;

use App\Jobs\SendBookingInvoiceWhatsApp;
use App\Models\Booking;
use App\Models\Destination;
use App\Models\Hotel;
use App\Models\Payment;
use App\Models\User;
use App\Services\WhatsApp\OnbbitsWhatsApp;
use App\Support\WhatsAppSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Website hotel and flight invoices go to the guest's WhatsApp (hotel_invoice / flight_invoice templates). */
class WhatsAppInvoiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    protected function setUpWhatsApp(bool $invoices = true): void
    {
        WhatsAppSettings::save([
            'enabled' => false, 'token' => 'secret-token', 'ticket_campaign' => 'Flight Ticket', 'sender_name' => 'TAKE YOUR TRIP',
            'invoices_enabled' => $invoices, 'hotel_invoice_campaign' => 'Hotel Invoice', 'flight_invoice_campaign' => 'Flight Invoice',
        ]);
    }

    protected function paid(Booking $booking, float $amount): Booking
    {
        Payment::create(['booking_id' => $booking->id, 'razorpay_order_id' => 'order_'.uniqid(), 'amount' => $amount, 'currency' => 'INR', 'status' => 'captured', 'method' => 'upi']);

        return $booking->fresh();
    }

    protected function hotelBooking(array $extra = []): Booking
    {
        $city = Destination::create(['name' => 'Goa', 'slug' => 'goa-wa', 'state' => 'Goa', 'country' => 'India', 'type' => 'city', 'for' => ['hotel'], 'is_active' => true]);
        $hotel = Hotel::create(['destination_id' => $city->id, 'title' => 'Taj Exotica Goa', 'slug' => 'taj-exotica-goa-wa', 'description' => 'x', 'category' => 'beach_resort',
            'address' => 'Benaulim, Goa', 'star_rating' => 5, 'price_from' => 0, 'is_active' => true]);

        return Booking::forceCreate(array_merge([
            'reference' => 'TYTHI'.strtoupper(substr(md5(uniqid()), 0, 5)),
            'user_id' => User::factory()->create()->id,
            'vertical' => 'hotel', 'status' => 'pending_payment', 'hotel_id' => $hotel->id,
            'guest_email' => 'guest@example.com', 'guest_phone' => '+919876543210',
            'check_in' => '2027-01-10', 'check_out' => '2027-01-12',
            'pax_adults' => 2, 'pax_children' => 0, 'pax_infants' => 0,
            'lead_guest_name' => 'Ankit Shah',
            'base_amount' => 20000, 'tax_amount' => 1500, 'total_amount' => 21500, 'currency' => 'INR',
        ], $extra));
    }

    protected function flightBooking(array $extra = []): Booking
    {
        return Booking::forceCreate(array_merge([
            'reference' => 'TYTFI'.strtoupper(substr(md5(uniqid()), 0, 5)),
            'user_id' => User::factory()->create()->id,
            'vertical' => 'flight', 'status' => 'confirmed',
            'guest_email' => 'guest@example.com', 'guest_phone' => '+919876543210',
            'flight_route' => 'DEL-IXC', 'flight_journey_type' => 'ONEWAY',
            'flight_legs' => [['src' => 'DEL', 'dest' => 'IXC', 'departureDate' => '2027-01-29']],
            'flight_departure_date' => '2027-01-29',
            'pax_adults' => 1, 'pax_children' => 0, 'pax_infants' => 0,
            'lead_guest_name' => 'Swati Lohariwal',
            'base_amount' => 5000, 'total_amount' => 5600, 'currency' => 'INR',
            'flight_segments_payload' => ['travellerInfo' => [['ti' => 'Mrs', 'pt' => 'ADULT', 'fN' => 'Swati', 'lN' => 'Lohariwal']]],
        ], $extra));
    }

    public function test_a_confirmed_hotel_and_a_ticketed_flight_queue_the_invoice(): void
    {
        Queue::fake();
        $this->setUpWhatsApp();

        $hotel = $this->paid($this->hotelBooking(), 21500);
        $hotel->update(['status' => 'confirmed']);
        Queue::assertPushed(SendBookingInvoiceWhatsApp::class, fn ($job) => $job->booking->is($hotel));

        $flight = $this->paid($this->flightBooking(), 5600);
        $flight->update(['tripjack_flight_pnr' => ['DEL-IXC' => 'SPSQWH']]);
        Queue::assertPushed(SendBookingInvoiceWhatsApp::class, fn ($job) => $job->booking->is($flight));
    }

    public function test_nothing_is_queued_while_invoices_are_switched_off(): void
    {
        Queue::fake();
        $this->setUpWhatsApp(false);

        $this->paid($this->hotelBooking(), 21500)->update(['status' => 'confirmed']);

        Queue::assertNotPushed(SendBookingInvoiceWhatsApp::class);
    }

    public function test_the_hotel_invoice_request_matches_the_template(): void
    {
        Http::fake(['api.onbbits.io/*' => Http::response(['success' => true])]);
        $this->setUpWhatsApp();
        $booking = $this->paid($this->hotelBooking(['status' => 'confirmed']), 21500);

        (new SendBookingInvoiceWhatsApp($booking))->handle(app(OnbbitsWhatsApp::class));

        Http::assertSent(function (Request $r) use ($booking) {
            $doc = $r['components'][0]['parameters'][0]['document'];
            $body = array_column($r['components'][1]['parameters'], 'text');

            return $r['campaignName'] === 'Hotel Invoice'
                && $r['destination'] === '+919876543210'
                && $doc['filename'] === $booking->invoiceFileName()
                && str_contains($doc['link'], '/w/invoice/'.$booking->reference)
                && $body === ['Ankit Shah', 'Taj Exotica Goa', $booking->reference, '10 Jan 2027', '12 Jan 2027', '21,500.00'];
        });
        $this->assertNotNull($booking->fresh()->whatsapp_invoice_sent_at);

        // Sent once: a second run does nothing.
        (new SendBookingInvoiceWhatsApp($booking))->handle(app(OnbbitsWhatsApp::class));
        Http::assertSentCount(1);
    }

    public function test_the_flight_invoice_request_matches_the_template(): void
    {
        Http::fake(['api.onbbits.io/*' => Http::response(['success' => true])]);
        $this->setUpWhatsApp();
        $booking = $this->paid($this->flightBooking(['tripjack_flight_pnr' => ['DEL-IXC' => 'SPSQWH']]), 5600);

        app(OnbbitsWhatsApp::class)->sendInvoice($booking);

        Http::assertSent(function (Request $r) use ($booking) {
            $body = array_column($r['components'][1]['parameters'], 'text');

            return $r['campaignName'] === 'Flight Invoice'
                && $body === ['Swati Lohariwal', $booking->reference, 'DEL', 'IXC', '29 Jan, 2027 - Friday', '5,600.00'];
        });
    }

    public function test_the_invoice_link_works_only_when_signed_and_paid(): void
    {
        $unpaid = $this->hotelBooking();
        $this->get(OnbbitsWhatsApp::invoiceLink($unpaid))->assertNotFound();

        $booking = $this->paid($unpaid, 21500);
        $this->get('/w/invoice/'.$booking->reference)->assertForbidden();
        $this->get(OnbbitsWhatsApp::invoiceLink($booking))->assertOk()->assertHeader('content-type', 'application/pdf');
    }
}
