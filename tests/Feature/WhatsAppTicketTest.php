<?php

namespace Tests\Feature;

use App\Jobs\SendFlightTicketWhatsApp;
use App\Models\Booking;
use App\Models\User;
use App\Services\WhatsApp\OnbbitsWhatsApp;
use App\Support\WhatsAppSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** The e-ticket goes to the passenger's WhatsApp through ONBBITS once ticketed. */
class WhatsAppTicketTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    protected function booking(array $extra = []): Booking
    {
        return Booking::forceCreate(array_merge([
            'reference' => 'TYTWA'.strtoupper(substr(md5(uniqid()), 0, 5)),
            'user_id' => User::factory()->create()->id,
            'vertical' => 'flight',
            'status' => 'confirmed',
            'guest_email' => 'guest@example.com',
            'guest_phone' => '+919876543210',
            'flight_route' => 'DEL-IXC',
            'flight_journey_type' => 'ONEWAY',
            'flight_legs' => [['src' => 'DEL', 'dest' => 'IXC', 'departureDate' => '2027-01-29']],
            'flight_departure_date' => '2027-01-29',
            'pax_adults' => 1, 'pax_children' => 0, 'pax_infants' => 0,
            'lead_guest_name' => 'Swati Lohariwal',
            'base_amount' => 5000, 'total_amount' => 5600, 'currency' => 'INR',
            'flight_segments_payload' => ['travellerInfo' => [['ti' => 'Mrs', 'pt' => 'ADULT', 'fN' => 'Swati', 'lN' => 'Lohariwal']]],
        ], $extra));
    }

    protected function setUpWhatsApp(bool $on = true): void
    {
        WhatsAppSettings::save(['enabled' => $on, 'token' => 'secret-token', 'ticket_campaign' => 'Flight Ticket', 'sender_name' => 'TAKE YOUR TRIP']);
    }

    public function test_ticketing_queues_the_whatsapp_message_when_switched_on(): void
    {
        Queue::fake();
        $this->setUpWhatsApp();
        $booking = $this->booking();

        $booking->update(['tripjack_flight_pnr' => ['DEL-IXC' => 'SPSQWH']]);

        Queue::assertPushed(SendFlightTicketWhatsApp::class, fn ($job) => $job->booking->is($booking));
    }

    public function test_nothing_is_queued_while_switched_off(): void
    {
        Queue::fake();
        $this->setUpWhatsApp(false);
        $booking = $this->booking();

        $booking->update(['tripjack_flight_pnr' => ['DEL-IXC' => 'SPSQWH']]);

        Queue::assertNotPushed(SendFlightTicketWhatsApp::class);
    }

    public function test_the_request_matches_the_onbbits_campaign_format(): void
    {
        Http::fake(['api.onbbits.io/*' => Http::response(['success' => true])]);
        $this->setUpWhatsApp();
        $booking = $this->booking(['tripjack_flight_pnr' => ['DEL-IXC' => 'SPSQWH']]);

        (new SendFlightTicketWhatsApp($booking))->handle(app(OnbbitsWhatsApp::class));

        Http::assertSent(function (Request $r) use ($booking) {
            $doc = $r['components'][0]['parameters'][0]['document'];
            $body = array_column($r['components'][1]['parameters'], 'text');

            return $r->url() === OnbbitsWhatsApp::ENDPOINT
                && $r['token'] === 'secret-token'
                && $r['campaignName'] === 'Flight Ticket'
                && $r['destination'] === '+919876543210'
                && $r['userName'] === 'TAKE YOUR TRIP'
                && $doc['filename'] === "e-ticket-{$booking->reference}.pdf"
                && str_contains($doc['link'], '/w/e-ticket/'.$booking->reference)
                && $body === ['Swati Lohariwal', 'SPSQWH', 'DEL', 'IXC', '29 Jan, 2027 - Friday'];
        });
        $this->assertSame('sent', $booking->fresh()->whatsapp_ticket_status);
    }

    public function test_the_pdf_link_works_only_when_signed(): void
    {
        $booking = $this->booking(['tripjack_flight_pnr' => ['DEL-IXC' => 'SPSQWH']]);

        $this->get('/w/e-ticket/'.$booking->reference)->assertForbidden();
        $this->get(OnbbitsWhatsApp::eTicketLink($booking))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_onbbits_refusal_raises_an_error(): void
    {
        Http::fake(['api.onbbits.io/*' => Http::response(['success' => false, 'message' => 'Invalid token'], 401)]);
        $this->setUpWhatsApp();
        $booking = $this->booking(['tripjack_flight_pnr' => ['DEL-IXC' => 'SPSQWH']]);

        $this->expectExceptionMessage('ONBBITS: Invalid token');
        app(OnbbitsWhatsApp::class)->sendFlightTicket($booking);
    }

    public function test_the_token_is_stored_encrypted(): void
    {
        $this->setUpWhatsApp();

        $this->assertNotSame('secret-token', \App\Models\Setting::get('whatsapp.token'));
        $this->assertSame('secret-token', WhatsAppSettings::token());
    }
}
