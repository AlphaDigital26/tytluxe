<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use App\Services\InsuranceBookingService;
use App\Services\Payment\RazorpayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Doubles\FakeRazorpayService;
use Tests\TestCase;

/** Travel insurance (TripJack TripSafe): search → plans → travellers → pay → policy issued → cancel. */
class InsuranceBookingTest extends TestCase
{
    use RefreshDatabase;

    protected FakeRazorpayService $razorpay;

    /** @var array<string, mixed> per-endpoint responses for the fake TripSafe API (a list = one per call) */
    protected array $tj = [];

    /** @var array<int, array{path: string, body: array}> */
    protected array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->razorpay = new FakeRazorpayService();
        $this->app->instance(RazorpayService::class, $this->razorpay);
        Mail::fake();
        config([
            'services.tripjack.insurance.base_url' => 'https://ins.test/insurance/v2',
            'services.tripjack.insurance.pay_user_id' => '614507',
            'services.tripjack.retry_times' => 1,
        ]);

        $this->tj = [
            'search' => $this->searchResponse('isid111', 1060.0),
            'booking' => ['success' => true, 'message' => 'Booking created successfully', 'data' => ['bookingId' => 'TJS70450001518080', 'status' => 'SUCCESS', 'paymentResult' => ['status' => 'SUCCESS']]],
            'detail' => $this->detailResponse(),
            'raise' => ['amendmentItems' => [['amendmentId' => 'TJSA1', 'amendmentType' => 'CANCELLATION', 'status' => 'REQUESTED', 'amount' => 676.2]], 'insuranceCancellationResponse' => ['totalAmountToRefund' => 676.2]],
            'confirm' => ['amendmentItems' => [['amendmentId' => 'TJSA1', 'amendmentType' => 'CANCELLATION', 'status' => 'SUCCESS', 'amount' => 676.2]]],
        ];
        Http::fake(function (Request $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            $key = match (true) {
                str_ends_with($path, '/search') => 'search',
                str_ends_with($path, '/booking') => 'booking',
                str_contains($path, '/booking/') => 'detail',
                str_ends_with($path, '/amendment/raise') => 'raise',
                str_ends_with($path, '/amendment/confirm') => 'confirm',
                default => null,
            };
            $this->sent[] = ['path' => $key, 'body' => $request->data()];
            $response = $this->tj[$key] ?? ['success' => false];
            if (is_array($response) && array_is_list($response)) { // one response per call
                $response = count($response) > 1 ? array_shift($this->tj[$key]) : $response[0];
            }
            if ($response === 'timeout') {
                throw new \Illuminate\Http\Client\ConnectionException('timed out');
            }

            return Http::response($response, ($response['success'] ?? true) ? 200 : 400);
        });
    }

    protected function searchResponse(string $searchId, float $totalFare): array
    {
        $benefits = [
            ['name' => '$50k Emergency Medical Expenses', 'type' => 'INSURANCE_BENEFIT', 'visibility' => 'BANNER', 'benefitProvider' => 'ABHI'],
            ['name' => 'Emergency Medical Expenses', 'type' => 'INSURANCE_BENEFIT', 'visibility' => 'POPUP', 'iconCategory' => 'Medical Covers', 'benefitProvider' => 'ABHI', 'description' => 'For availing immediate emergency medical assistance', 'sumInsured' => 'Upto $50,000'],
        ];

        return ['success' => true, 'data' => ['searchId' => $searchId, 'productInfo' => [
            ['productId' => 'ABHI-PLAN_250-WW-AAI-BOXX', 'planCoverage' => '$250,000', 'insuranceProvider' => 'ABHI', 'assistanceProviders' => ['AAI', 'BOXX'], 'regionName' => 'WORLDWIDE', 'planType' => 'REGULAR',
                'fareDetails' => ['totalFare' => 2400.0, 'agentCommission' => 900.0], 'productBenefits' => $benefits, 'paxFareDetails' => []],
            ['productId' => 'ABHI-PLAN_50-ASIA-AAI-BOXX', 'planCoverage' => '$50,000', 'insuranceProvider' => 'ABHI', 'assistanceProviders' => ['AAI', 'BOXX'], 'regionName' => 'ASIA', 'planType' => 'REGULAR',
                'fareDetails' => ['totalFare' => $totalFare, 'agentCommission' => 404.0], 'productBenefits' => $benefits, 'paxFareDetails' => []],
        ]]];
    }

    protected function detailResponse(): array
    {
        $traveller = fn (int $id, string $first) => ['id' => $id, 'firstName' => $first, 'lastName' => 'Sharma', 'policyId' => 'TSON1103476'.$id, 'coiFileName' => "COI_{$id}", 'coiUrl' => "https://static.test/coi-{$id}.pdf?sig=abc"];

        return ['success' => true, 'data' => [
            'status' => 'SUCCESS', 'bookingId' => 'TJS70450001518080', 'productIdentifier' => 'Silver Plus',
            'productInfo' => [
                'insuranceTravellerInfos' => [$traveller(1, 'Rahul'), $traveller(2, 'Priya')],
                'totalFareDetail' => ['fareComponents' => ['TF' => 1060.0, 'NF' => 676.2, 'AC' => 404.0, 'ACTDS' => 20.2]],
            ],
            'tnc' => ['insurance' => 'https://static.test/ABHI_TnC.pdf'],
        ]];
    }

    protected function query(array $overrides = []): array
    {
        return $overrides + [
            'plan' => 'single',
            'destinations' => ['TH', 'SG'],
            'start' => now()->addDays(10)->toDateString(),
            'end' => now()->addDays(16)->toDateString(),
            'dobs' => ['1990-05-14', '1992-11-02'],
        ];
    }

    /** Search, pick the $50,000 plan, fill both travellers: the booking awaiting payment. */
    protected function buyAsiaPlan(User $user): Booking
    {
        $this->actingAs($user);
        $page = $this->get(route('insurance.search', $this->query()))->assertOk()->assertSee('$50,000')->assertSee('View all benefits');
        preg_match('/travel-insurance\/review\?search=(\w+)&amp;plan=ABHI-PLAN_50-ASIA-AAI-BOXX/', $page->getContent(), $m);
        $this->assertNotEmpty($m, 'Select link for the plan not found on the plans page');

        $this->get(route('insurance.review', ['search' => $m[1], 'plan' => 'ABHI-PLAN_50-ASIA-AAI-BOXX']))->assertOk()->assertSee('Traveller 2')->assertSee('Born 14 May 1990')->assertSee('Net fare')->assertDontSee('Round off');

        $this->post(route('insurance.book'), [
            'search' => $m[1], 'plan' => 'ABHI-PLAN_50-ASIA-AAI-BOXX',
            'travellers' => [
                ['title' => 'Mr', 'first_name' => 'Rahul', 'last_name' => 'Sharma', 'gender' => 'Male', 'passport' => 'z1234567', 'nominee_name' => 'Asha Sharma', 'nominee_relation' => 'MOTHER'],
                ['title' => 'Mrs', 'first_name' => 'Priya', 'last_name' => 'Sharma', 'gender' => 'Female'],
            ],
            'email' => 'rahul@gmail.com', 'phone_code' => '91', 'phone' => '98765 43210', 'pin_code' => '110001', 'accept' => '1',
        ])->assertRedirect();

        return Booking::where('vertical', 'insurance')->latest('id')->firstOrFail();
    }

    protected function pay(Booking $booking): void
    {
        $this->get(route('hotel.payment.show', $booking->reference))->assertOk()->assertSee('Complete Your Purchase');
        $payment = $booking->payments()->where('status', 'created')->latest('id')->firstOrFail();

        $this->post('/payment/razorpay/callback', [
            'razorpay_payment_id' => 'pay_'.$payment->id,
            'razorpay_order_id' => $payment->razorpay_order_id,
            'razorpay_signature' => 'sig',
        ])->assertRedirect(route('hotel.booking.confirmation', $booking->reference));
    }

    protected function sentTo(string $key): array
    {
        return array_values(array_map(fn ($s) => $s['body'], array_filter($this->sent, fn ($s) => $s['path'] === $key)));
    }

    public function test_buying_a_policy_end_to_end(): void
    {
        $booking = $this->buyAsiaPlan(User::factory()->create());

        $this->assertSame('pending_payment', $booking->status);
        $this->assertSame(2, (int) $booking->pax_adults);
        $this->assertSame(1060.0, (float) $booking->tripjack_total_price);
        $this->assertGreaterThan(1060, (float) $booking->total_amount); // + online payment charge

        $search = $this->sentTo('search')[0];
        $this->assertSame(['1990-05-14', '1992-11-02'], $search['travellerDobs']);
        $this->assertSame([['key' => 'TH', 'type' => 'COUNTRY'], ['key' => 'SG', 'type' => 'COUNTRY']], $search['destinations']);
        $this->assertSame('STANDALONE', $search['funnelType']);
        $this->assertArrayHasKey('endDate', $search);

        $this->pay($booking);
        $booking->refresh();

        $book = $this->sentTo('booking')[0];
        $this->assertSame('isid111', $book['searchId']);
        $this->assertSame('ABHI-PLAN_50-ASIA-AAI-BOXX', $book['productId']);
        $this->assertSame(['payUserId' => '614507', 'paymentMedium' => 'WALLET'], $book['paymentOptions']);
        $this->assertCount(2, $book['travellerInfos']);
        $this->assertSame(['id' => 1, 'dob' => '1990-05-14', 'title' => 'Mr', 'firstName' => 'Rahul', 'lastName' => 'Sharma', 'emailId' => 'rahul@gmail.com', 'contactNumber' => '9876543210', 'pinCode' => '110001', 'gender' => 'Male', 'passportNumber' => 'Z1234567',
            'nomineeInfo' => [['nomineeName' => 'Asha Sharma', 'nomineeRelationship' => 'MOTHER']], 'isInsuranceOpted' => true], $book['travellerInfos'][0]);
        $this->assertArrayNotHasKey('nomineeInfo', $book['travellerInfos'][1]); // legal heir by default

        $this->assertSame('confirmed', $booking->status);
        $this->assertSame('TJS70450001518080', $booking->tripjack_booking_id);
        $this->assertSame(676.2, (float) $booking->tripjack_total_price); // what the wallet paid
        $this->assertSame('TSON11034761', $booking->insurance_details['live']['policies'][0]['policyId']);

        $this->get(route('hotel.booking.confirmation', $booking->reference))->assertOk()
            ->assertSee('You\'re covered')->assertSee('TSON11034762')->assertSee('Download certificate');
        $this->get(route('insurance.certificate', [$booking->reference, 2]))->assertRedirect('https://static.test/coi-2.pdf?sig=abc');
    }

    public function test_the_insurance_page_shows_the_search_box_or_the_paused_message(): void
    {
        $this->get(route('insurance'))->assertOk()->assertSee('Find Plans')->assertSee('Annual multi-trip');

        \App\Support\InsuranceSettings::save(['booking_enabled' => false]);
        $this->get(route('insurance'))->assertOk()->assertDontSee('Find Plans')->assertSee('Online travel insurance is paused');
        $this->get(route('insurance.search', $this->query()))->assertRedirect(route('insurance'));
    }

    public function test_hidden_insurance_page_is_gone_with_its_links(): void
    {
        \App\Support\InsuranceSettings::save(['page_visible' => false]);

        $this->get(route('insurance'))->assertNotFound();
        $this->get(route('insurance.search', $this->query()))->assertNotFound();
        $this->get(route('home'))->assertDontSee('/travel-insurance"', false);
        $this->get(route('sitemap'))->assertDontSee('/travel-insurance<', false);
        $this->get('/llms.txt')->assertDontSee('[Travel insurance]', false);

        \App\Support\InsuranceSettings::save(['page_visible' => true]);
        $this->get(route('insurance'))->assertOk();
        $this->get(route('home'))->assertSee('/travel-insurance"', false);
    }

    public function test_annual_and_student_searches_send_the_right_plan(): void
    {
        $this->get(route('insurance.search', $this->query(['plan' => 'annual', 'destinations' => ['EUR', 'SCH'], 'days' => 45])))->assertOk();
        $this->get(route('insurance.search', $this->query(['plan' => 'student', 'destinations' => ['MY'], 'days' => 180, 'dobs' => ['2004-01-01']])))->assertOk();

        [$annual, $student] = $this->sentTo('search');
        $this->assertSame('AMT', $annual['planType']);
        $this->assertSame(45, $annual['coverageDuration']);
        $this->assertSame([['key' => 'EUR', 'type' => 'POPULARREGION'], ['key' => 'SCH', 'type' => 'POPULARREGION']], $annual['destinations']);
        $this->assertArrayNotHasKey('endDate', $annual);
        $this->assertSame('STUDENT', $student['planType']);
        $this->assertSame(180, $student['coverageDuration']);
        $this->assertArrayNotHasKey('endDate', $student);
    }

    public function test_searches_tripjack_would_refuse_are_stopped_with_a_plain_message(): void
    {
        $this->get(route('insurance.search', $this->query(['plan' => 'student', 'destinations' => ['MY'], 'days' => 180, 'dobs' => ['1970-01-01']])))
            ->assertRedirect()->assertSessionHas('booking_error', 'Student cover is for travellers aged 18 to 45.');
        $this->get(route('insurance.search', $this->query(['plan' => 'annual', 'destinations' => ['US'], 'days' => 30])))
            ->assertSessionHas('booking_error', 'Annual multi-trip cover is sold by region. Please choose regions only.');
        $this->get(route('insurance.search', $this->query(['destinations' => ['IN'], 'end' => now()->addDays(60)->toDateString()])))
            ->assertSessionHas('booking_error', 'Cover for trips within India can be at most 30 days.');
        $this->get(route('insurance.search', $this->query(['dobs' => ['1940-01-01']])))
            ->assertSessionHas('booking_error');

        $this->assertSame([], $this->sentTo('search'));
    }

    public function test_an_invalid_annual_duration_reaches_tripjack_only_while_recording_insurance_uat(): void
    {
        $annual = ['plan' => 'annual', 'destinations' => ['EUR'], 'start' => now()->addDays(5)->toDateString(), 'days' => InsuranceBookingService::UAT_NEGATIVE_ANNUAL_DAYS, 'dobs' => ['1990-01-01']];
        $this->assertSame('Please choose the longest trip you\'ll take.', InsuranceBookingService::problem($annual));

        config(['services.tripjack.uat_path' => $dir = sys_get_temp_dir().'/uat-'.uniqid()]);
        try {
            \App\Support\UatRecorder::start('insurance', 'AMT negative');
            $this->assertNull(InsuranceBookingService::problem($annual));
            $this->assertSame('Please choose the longest trip you\'ll take.', InsuranceBookingService::problem(['days' => 50] + $annual));

            config(['services.tripjack.env' => 'production']);
            $this->assertNotNull(InsuranceBookingService::problem($annual)); // never against live TripJack
        } finally {
            \App\Support\UatRecorder::stop();
            \Illuminate\Support\Facades\File::deleteDirectory($dir);
        }
    }

    public function test_an_expired_search_is_run_again_and_the_same_plan_booked(): void
    {
        $booking = $this->buyAsiaPlan(User::factory()->create());
        $this->tj['booking'] = [
            ['success' => false, 'error' => ['code' => '879', 'message' => 'Id not found']],
            $this->tj['booking'],
        ];
        $this->tj['search'] = $this->searchResponse('isid222', 1060.0);

        $this->pay($booking);

        $this->assertSame('confirmed', $booking->fresh()->status);
        $this->assertSame(['isid111', 'isid222'], array_column($this->sentTo('booking'), 'searchId'));
    }

    public function test_an_expired_search_whose_price_went_up_is_refunded(): void
    {
        $booking = $this->buyAsiaPlan(User::factory()->create());
        $this->tj['booking'] = ['success' => false, 'error' => ['code' => 'SEARCH_ID_NOT_FOUND', 'message' => 'Id not found']];
        $this->tj['search'] = $this->searchResponse('isid222', 1300.0);

        $this->pay($booking);

        $booking->refresh();
        $this->assertSame('refunded', $booking->status);
        $this->assertStringContainsString('price changed', $booking->admin_note);
        $this->assertCount(1, $this->razorpay->refunds);
        $this->assertCount(1, $this->sentTo('booking'));
    }

    public function test_a_wallet_that_cannot_pay_refunds_the_guest(): void
    {
        $booking = $this->buyAsiaPlan(User::factory()->create());
        // TripJack's real UAT message: with our explanation it runs past 255 characters.
        $this->tj['booking'] = ['success' => true, 'data' => ['bookingId' => 'TJS70560003514123', 'status' => 'PAYMENT_PENDING', 'paymentResult' => ['status' => 'FAILED', 'errorCode' => '2064', 'errorMessage' => 'Unable to process payment.Please try again or contact administrator.']]];

        $this->pay($booking);

        $booking->refresh();
        $this->assertSame('refunded', $booking->status);
        $this->assertSame('We could not issue this policy, so your payment has been refunded in full.', $booking->cancellation_reason);
        $this->assertStringContainsString('Unable to process payment', $booking->admin_note);
        $this->assertStringContainsString('Unable to process payment', $booking->payments()->first()->refund_reason);
        $this->assertCount(1, $this->razorpay->refunds);
        $this->assertNull($booking->manual_refund_due_at); // refunded once, nothing for staff to refund again

        $admin = \App\Models\Admin::forceCreate(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => bcrypt('x'), 'role' => 'Super Admin', 'status' => 'Active']);
        $this->actingAs($admin, 'admin')
            ->get(\App\Filament\Resources\InsuranceBookings\InsuranceBookingResource::getUrl('view', ['record' => $booking]))
            ->assertOk()->assertSee('Unable to process payment');
    }

    public function test_the_staff_page_of_an_issued_policy_opens(): void
    {
        $booking = $this->buyAsiaPlan(User::factory()->create());
        $this->pay($booking);

        $admin = \App\Models\Admin::forceCreate(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => bcrypt('x'), 'role' => 'Super Admin', 'status' => 'Active']);
        $this->actingAs($admin, 'admin')
            ->get(\App\Filament\Resources\InsuranceBookings\InsuranceBookingResource::getUrl('view', ['record' => $booking->fresh()]))
            ->assertOk()->assertSee('cover · Silver Plus', false);
    }

    public function test_no_answer_from_tripjack_goes_to_staff_without_a_refund(): void
    {
        $booking = $this->buyAsiaPlan(User::factory()->create());
        $this->tj['booking'] = 'timeout';

        $this->pay($booking);

        $this->assertSame('failed_needs_review', $booking->fresh()->status);
        $this->assertSame([], $this->razorpay->refunds);
    }

    public function test_guest_cancels_and_gets_the_insurers_refund(): void
    {
        $booking = $this->buyAsiaPlan(User::factory()->create());
        $this->pay($booking);
        $booking->refresh();

        $this->get(route('hotel.booking.cancel.show', $booking->reference))->assertOk()->assertSee('Refund if you cancel now');
        $raise = $this->sentTo('raise')[0];
        $this->assertSame('CANCELLATION', $raise['type']);
        $this->assertSame(['isid111' => ['ABHI-PLAN_50-ASIA-AAI-BOXX' => [['id' => 1], ['id' => 2]]]], $raise['travellerKeys']);

        $this->post(route('hotel.booking.cancel', $booking->reference), ['confirm' => '1'])->assertRedirect();

        $booking->refresh();
        $this->assertSame('cancelled', $booking->status);
        $this->assertSame('TJSA1', $this->sentTo('confirm')[0]['amendmentId']);
        $this->assertCount(1, $this->sentTo('raise')); // the quote shown is the one confirmed
        // TripJack refunds everything our wallet paid → the guest gets all but the payment charge.
        $this->assertEqualsWithDelta(round((float) $booking->total_amount - (float) $booking->razorpay_recovery, 2) * 100, (float) $this->razorpay->refunds[0]['amount'], 0.5);
    }

    protected function upcomingFlight(User $user): Booking
    {
        return Booking::forceCreate([
            'reference' => 'TYTFLIGHT1', 'user_id' => $user->id, 'vertical' => 'flight', 'status' => 'confirmed',
            'flight_route' => 'DEL-DXB', 'flight_departure_date' => now()->addDays(12)->toDateString(), 'flight_return_date' => now()->addDays(18)->toDateString(),
            'flight_legs' => [['origin' => 'DEL', 'dest' => 'DXB']],
            'flight_itinerary' => ['segments' => [['from' => 'DEL', 'to' => 'DXB', 'toCountry' => 'United Arab Emirates', 'departs' => now()->addDays(12)->toIso8601String()]]],
            'flight_segments_payload' => ['travellerInfo' => [['ti' => 'Mr', 'fN' => 'Rahul', 'lN' => 'Sharma', 'pt' => 'ADULT', 'dob' => '1990-05-14'], ['ti' => 'Mrs', 'fN' => 'Priya', 'lN' => 'Sharma', 'pt' => 'ADULT']]],
            'pax_adults' => 2, 'lead_guest_name' => 'Rahul Sharma', 'guest_email' => 'rahul@gmail.com', 'guest_phone' => '9876543210',
            'base_amount' => 28000, 'tax_amount' => 2000, 'total_amount' => 30000, 'currency' => 'INR',
        ]);
    }

    public function test_insurance_for_an_upcoming_flight_is_prefilled_and_sent_as_embedded_cover(): void
    {
        $user = User::factory()->create();
        $flight = $this->upcomingFlight($user);
        $this->actingAs($user);

        $query = InsuranceBookingService::flightSearchQuery($flight);
        $this->assertSame(['AE'], $query['destinations']);
        $this->assertSame($flight->flight_departure_date->toDateString(), $query['start']);
        $this->assertSame($flight->flight_return_date->toDateString(), $query['end']);
        $this->assertSame(['1990-05-14', ''], $query['dobs']); // the second date of birth isn't on the flight: the guest fills it in

        $this->get(route('insurance'))->assertOk()->assertSee('Your upcoming flights')->assertSee('Add Insurance');

        $this->get(route('insurance.search', array_merge($query, ['dobs' => ['1990-05-14', '1992-11-02']])))->assertOk()->assertSee('for flight TYTFLIGHT1');
        $this->assertSame('EMBEDDED', $this->sentTo('search')[0]['funnelType']);
        $this->assertContains($this->sentTo('search')[0]['journeyType'], ['DOMESTIC', 'INTERNATIONAL']);

        // Someone else's flight reference is ignored: a plain single-trip search.
        $this->actingAs(User::factory()->create());
        $this->get(route('insurance.search', $this->query(['flight' => 'TYTFLIGHT1'])))->assertOk();
        $this->assertSame('STANDALONE', $this->sentTo('search')[1]['funnelType']);
    }

    public function test_staff_correct_a_travellers_name_on_an_issued_policy(): void
    {
        $booking = $this->buyAsiaPlan(User::factory()->create());
        $this->pay($booking);
        $this->tj['raise'] = ['amendmentItems' => [['amendmentId' => 'TJSA9', 'amendmentType' => 'CORRECTION', 'status' => 'REQUESTED', 'amount' => 0]]];
        $this->tj['confirm'] = ['amendmentItems' => [['amendmentId' => 'TJSA9', 'amendmentType' => 'CORRECTION', 'status' => 'SUCCESS', 'amount' => 0]]];

        $result = app(InsuranceBookingService::class)->correctTraveller($booking->fresh(), 2, ['lastName' => 'Verma'], 'by test');

        $this->assertTrue($result['ok'], $result['message']);
        $raise = $this->sentTo('raise')[0];
        $this->assertSame('CORRECTION', $raise['type']);
        $amended = $raise['insuranceUpdateRequest']['amendedTravellerInfos'][0];
        $this->assertSame(['id' => 2, 'firstName' => 'Priya', 'lastName' => 'Verma', 'policyId' => 'TSON11034762'], array_intersect_key($amended, array_flip(['id', 'firstName', 'lastName', 'policyId'])));
        $this->assertArrayNotHasKey('coiUrl', $amended);
        $this->assertSame('TJSA9', $this->sentTo('confirm')[0]['amendmentId']);
        $this->assertSame('Verma', $booking->fresh()->insurance_details['travellers'][1]['lastName']);
    }

    public function test_a_correction_that_costs_money_is_not_confirmed(): void
    {
        $booking = $this->buyAsiaPlan(User::factory()->create());
        $this->pay($booking);
        $this->tj['raise'] = ['amendmentItems' => [['amendmentId' => 'TJSA9', 'amendmentType' => 'CORRECTION', 'status' => 'REQUESTED', 'amount' => 280]]];

        $result = app(InsuranceBookingService::class)->correctTraveller($booking->fresh(), 1, ['gender' => 'Female'], 'by test');

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('₹280.00', $result['message']);
        $this->assertSame([], $this->sentTo('confirm'));
    }

    public function test_cancelling_online_stops_24_hours_before_cover_starts(): void
    {
        $booking = $this->buyAsiaPlan(User::factory()->create());
        $this->pay($booking);
        $booking->refresh()->update(['check_in' => now()->addHours(20)->toDateString()]);

        $this->assertFalse(InsuranceBookingService::guestCanCancel($booking->fresh()));
        $this->get(route('hotel.booking.cancel.show', $booking->reference))->assertRedirect(route('hotel.booking.confirmation', $booking->reference));
        $this->assertSame([], $this->sentTo('raise'));
    }

    public function test_searches_send_regions_as_popularregion_and_always_say_domestic_or_international(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get(route('insurance.search', $this->query(['destinations' => ['EUR']])))->assertOk();
        $this->get(route('insurance.search', $this->query(['destinations' => ['IN'], 'end' => now()->addDays(14)->toDateString()])))->assertOk();

        [$region, $india] = $this->sentTo('search');
        $this->assertSame([['key' => 'EUR', 'type' => 'POPULARREGION']], $region['destinations']);
        $this->assertSame('INTERNATIONAL', $region['journeyType']);
        $this->assertSame('DOMESTIC', $india['journeyType']);
    }

    public function test_staff_cancel_one_traveller_and_the_policy_stays_live_for_the_other(): void
    {
        $booking = $this->buyAsiaPlan(User::factory()->create());
        $this->pay($booking);
        $this->tj['raise'] = ['amendmentItems' => [['amendmentId' => 'TJSA5', 'status' => 'REQUESTED', 'amount' => 338.1]], 'insuranceCancellationResponse' => ['totalAmountToRefund' => 338.1]];
        $this->tj['confirm'] = ['amendmentItems' => [['amendmentId' => 'TJSA5', 'status' => 'SUCCESS', 'amount' => 338.1]]];

        $result = app(InsuranceBookingService::class)->cancel($booking->fresh(), 'by test', [2]);

        $this->assertTrue($result['ok'], $result['message']);
        $this->assertSame(['isid111' => ['ABHI-PLAN_50-ASIA-AAI-BOXX' => [['id' => 2]]]], $this->sentTo('raise')[0]['travellerKeys']);
        $booking->refresh();
        $this->assertSame('confirmed', $booking->status); // Rahul is still covered
        $this->assertNull($booking->cancellation_requested_at);
        $this->assertNotEmpty($booking->insurance_details['travellers'][1]['cancelled']);
        $this->assertSame([1], array_column(InsuranceBookingService::activeTravellers($booking), 'id'));
        // Half of what the wallet paid comes back → half the guest's share is refunded.
        $half = round(((float) $booking->total_amount - (float) $booking->razorpay_recovery) / 2, 2);
        $this->assertEqualsWithDelta($half * 100, (float) $this->razorpay->refunds[0]['amount'], 1);
        $this->assertSame('partially_refunded', $booking->payments()->where('purpose', 'booking')->first()->status);

        // TripJack's price for the policy now covers only Rahul; the status
        // check picks that up, but the next refund is still worked out
        // against the price first paid.
        $this->tj['detail']['data']['productInfo']['totalFareDetail']['fareComponents']['NF'] = 338.1;
        app(InsuranceBookingService::class)->refreshStatus($booking->fresh());
        $this->assertSame(338.1, (float) $booking->fresh()->tripjack_total_price);
        $this->assertSame(676.2, InsuranceBookingService::originalPremium($booking->fresh()));

        // Then the last traveller: the whole policy is now cancelled.
        $this->tj['raise'] = ['amendmentItems' => [['amendmentId' => 'TJSA6', 'status' => 'REQUESTED', 'amount' => 338.1]], 'insuranceCancellationResponse' => ['totalAmountToRefund' => 338.1]];
        $this->tj['confirm'] = ['amendmentItems' => [['amendmentId' => 'TJSA6', 'status' => 'SUCCESS', 'amount' => 338.1]]];
        $this->assertTrue(app(InsuranceBookingService::class)->cancel($booking->fresh(), 'by test')['ok']);
        $this->assertSame(['isid111' => ['ABHI-PLAN_50-ASIA-AAI-BOXX' => [['id' => 1]]]], $this->sentTo('raise')[1]['travellerKeys']);
        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertEqualsWithDelta($half * 100, (float) $this->razorpay->refunds[1]['amount'], 1); // half again, not the full amount
        $payment = $booking->payments()->where('purpose', 'booking')->first();
        $this->assertLessThanOrEqual((float) $payment->amount, (float) $payment->refund_amount);
    }

    public function test_a_refund_never_exceeds_what_the_guest_has_left_to_get_back(): void
    {
        $booking = $this->buyAsiaPlan(User::factory()->create());
        $this->pay($booking);
        $payment = $booking->payments()->where('purpose', 'booking')->first();
        // Staff already refunded most of it by hand.
        $payment->update(['status' => 'partially_refunded', 'refund_amount' => round((float) $payment->amount - 100, 2)]);

        $this->assertTrue(app(InsuranceBookingService::class)->cancel($booking->fresh(), 'by test')['ok']);

        $this->assertEqualsWithDelta(100 * 100, (float) $this->razorpay->refunds[0]['amount'], 0.5);
        $this->assertSame('refunded', $payment->fresh()->status);
    }

    public function test_a_policy_cancelled_at_tripjack_shows_as_cancelled_after_the_daily_sync(): void
    {
        $booking = $this->buyAsiaPlan(User::factory()->create());
        $this->pay($booking);
        $this->tj['detail']['data']['status'] = 'CANCELLED';

        $this->artisan('insurance:sync-policies')->assertSuccessful();

        $booking->refresh();
        $this->assertSame('cancelled', $booking->status);
        $this->assertStringContainsString('wasn\'t cancelled from this website', $booking->admin_note);
    }

    public function test_searches_are_capped_site_wide_to_stay_inside_tripjacks_limit(): void
    {
        \Illuminate\Support\Facades\RateLimiter::clear('tripjack-insurance-search');
        for ($i = 0; $i < \App\Services\TripJack\TripJackInsuranceClient::SEARCHES_PER_MINUTE; $i++) {
            \Illuminate\Support\Facades\RateLimiter::hit('tripjack-insurance-search', 60);
        }

        $this->actingAs(User::factory()->create());
        $this->get(route('insurance.search', $this->query()))->assertOk()->assertSee('try again');
        $this->assertSame([], $this->sentTo('search')); // TripJack not asked
    }

    public function test_staff_change_a_date_of_birth_that_costs_more_after_seeing_the_price(): void
    {
        $booking = $this->buyAsiaPlan(User::factory()->create());
        $this->pay($booking);
        $this->tj['raise'] = ['amendmentItems' => [['amendmentId' => 'TJSA7', 'amendmentType' => 'CORRECTION', 'status' => 'REQUESTED', 'amount' => 280]]];
        $this->tj['confirm'] = ['amendmentItems' => [['amendmentId' => 'TJSA7', 'amendmentType' => 'CORRECTION', 'status' => 'SUCCESS', 'amount' => 280]]];
        $service = app(InsuranceBookingService::class);

        $quote = $service->quoteDateCorrection($booking->fresh(), ['traveller' => 2, 'dob' => '1960-03-01'], 'by test');
        $this->assertTrue($quote['ok'], $quote['message']);
        $this->assertSame(280.0, $quote['amount']);
        $this->assertSame([], $this->sentTo('confirm')); // nothing changed yet
        $amended = $this->sentTo('raise')[0]['insuranceUpdateRequest']['amendedTravellerInfos'][0];
        $this->assertSame(['id' => 2, 'dob' => '1960-03-01'], array_intersect_key($amended, array_flip(['id', 'dob'])));

        $done = $service->confirmDateCorrection($booking->fresh(), 'by test');
        $this->assertTrue($done['ok'], $done['message']);
        $this->assertSame([['amount' => 280, 'paymentMedium' => 'WALLET']], $this->sentTo('confirm')[0]['paymentRequests']);
        $this->assertSame('1960-03-01', $booking->fresh()->insurance_details['travellers'][1]['dob']);
        $this->assertNull(InsuranceBookingService::pendingDateCorrection($booking->fresh()));
    }

    public function test_staff_change_trip_dates_at_no_extra_cost(): void
    {
        $booking = $this->buyAsiaPlan(User::factory()->create());
        $this->pay($booking);
        $this->tj['raise'] = ['amendmentItems' => [['amendmentId' => 'TJSA8', 'amendmentType' => 'CORRECTION', 'status' => 'REQUESTED', 'amount' => 0]]];
        $this->tj['confirm'] = ['amendmentItems' => [['amendmentId' => 'TJSA8', 'amendmentType' => 'CORRECTION', 'status' => 'SUCCESS', 'amount' => 0]]];
        $start = now()->addDays(11)->toDateString();
        $end = now()->addDays(17)->toDateString();
        $service = app(InsuranceBookingService::class);

        $this->assertTrue($service->quoteDateCorrection($booking->fresh(), ['startDate' => $start, 'endDate' => $end], 'by test')['ok']);
        $this->assertSame(['startDate' => $start, 'endDate' => $end], $this->sentTo('raise')[0]['insuranceUpdateRequest']);
        $this->assertTrue($service->confirmDateCorrection($booking->fresh(), 'by test')['ok']);
        $this->assertArrayNotHasKey('paymentRequests', $this->sentTo('confirm')[0]);
        $this->assertSame($start, \Illuminate\Support\Carbon::parse($booking->fresh()->check_in)->toDateString());
    }
}
