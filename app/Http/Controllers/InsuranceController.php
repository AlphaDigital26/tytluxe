<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Services\InsuranceBookingService;
use App\Services\Payment\PaymentOrderException;
use App\Services\TripJack\Exceptions\TripJackApiException;
use App\Services\TripJack\Exceptions\TripJackException;
use App\Support\InsuranceDestinations;
use App\Support\InsuranceSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Travel insurance pages: search → plans → travellers → book. Payment,
 * confirmation and cancellation are reached through the shared
 * /booking/{reference}/* routes — BookingController hands insurance bookings
 * to the methods at the bottom of this class.
 *
 * A search and its plans are kept in the session (insurance_search.{id})
 * for QUOTE_MINUTES, so the traveller and book steps use exactly the plan
 * and price the guest saw.
 */
class InsuranceController extends Controller
{
    public const QUOTE_MINUTES = 30;

    public const TITLES = ['Mr', 'Mrs', 'Ms', 'Miss', 'Master'];

    public function __construct(protected InsuranceBookingService $insurance)
    {
    }

    public function index()
    {
        abort_unless(InsuranceSettings::pageVisible(), 404);

        return view('pages.insurance', [
            'bookingEnabled' => InsuranceSettings::bookingEnabled(),
            'disabledMessage' => InsuranceSettings::disabledMessage(),
            'upcomingFlights' => auth()->check() ? InsuranceBookingService::upcomingFlights(auth()->id()) : [],
        ]);
    }

    public function search(Request $request)
    {
        $data = $request->validate([
            'plan' => 'required|in:'.implode(',', array_keys(InsuranceBookingService::PLANS)),
            'destinations' => 'required|array|min:1|max:10',
            'destinations.*' => 'required|string|max:3',
            'start' => 'required|date',
            'end' => 'nullable|required_if:plan,single|date',
            'days' => 'nullable|required_unless:plan,single|integer',
            'dobs' => 'required|array|min:1|max:'.InsuranceBookingService::MAX_TRAVELLERS,
            'dobs.*' => 'required|date|before:today|after:1900-01-01',
            'flight' => 'nullable|string|max:20',
        ], [
            'destinations.required' => 'Please choose where you are travelling.',
            'end.required_if' => 'Please choose when your trip ends.',
            'days.required_unless' => 'Please choose how long the cover should run.',
            'dobs.*.required' => 'Please enter every traveller\'s date of birth.',
            'dobs.*.before' => 'A date of birth must be in the past.',
        ]);

        $search = [
            'plan' => $data['plan'],
            'destinations' => array_values(array_unique(array_map('strtoupper', $data['destinations']))),
            'start' => Carbon::parse($data['start'])->toDateString(),
            'end' => $data['plan'] === 'single' ? Carbon::parse($data['end'])->toDateString() : null,
            'days' => $data['plan'] === 'single' ? null : (int) $data['days'],
            'dobs' => array_values(array_map(fn ($d) => Carbon::parse($d)->toDateString(), $data['dobs'])),
            // "Add insurance" for one of the guest's own flights: TripJack's embedded cover.
            'flight' => $data['plan'] === 'single' && $request->user()
                ? InsuranceBookingService::ownUpcomingFlight($request->user()->id, $data['flight'] ?? null)?->reference
                : null,
        ];

        if ($problem = InsuranceBookingService::problem($search)) {
            return redirect()->route('insurance', $request->query())->with('booking_error', $problem);
        }

        try {
            $result = $this->insurance->search($search);
        } catch (TripJackException $e) {
            Log::channel('tripjack')->warning('insurance_search_failed', ['message' => $e->getMessage()]);
            $noPlans = $e instanceof TripJackApiException && in_array((string) $e->errorCode, ['INS_8353'], true);

            return view('pages.insurance-results', ['search' => $search, 'options' => [], 'searchId' => null, 'query' => $request->query(),
                'error' => $noPlans ? null : 'We couldn\'t fetch insurance plans right now. Please try again in a moment.']);
        }

        $searchId = Str::random(12);
        $this->forgetOldSearches();
        session()->put("insurance_search.$searchId", ['search' => $search, 'searchId' => $result['searchId'], 'options' => $result['options'], 'at' => now()->timestamp]);

        return view('pages.insurance-results', [
            'search' => $search,
            'options' => $result['options'],
            'searchId' => $searchId,
            'query' => $request->query(),
            'error' => null,
        ]);
    }

    public function review(Request $request)
    {
        [$saved, $option] = $this->chosen((string) $request->query('search'), (string) $request->query('plan'));
        if (! $option) {
            return redirect()->route('insurance')->with('booking_error', 'Prices for that search have expired. Please search again.');
        }

        return view('pages.insurance-review', [
            'searchId' => $request->query('search'),
            'search' => $saved['search'],
            'option' => $option,
            'user' => $request->user(),
            'travellers' => $request->user()->savedTravellers()->orderBy('first_name')->get(['id', 'title', 'first_name', 'last_name', 'dob', 'gender', 'passport_number']),
            'configured' => InsuranceBookingService::configured(),
        ]);
    }

    public function book(Request $request)
    {
        $saved = session("insurance_search.{$request->input('search')}");
        $count = count($saved['search']['dobs'] ?? []);
        $name = ['required', 'string', 'max:50', 'regex:/^[\pL .\'-]+$/u'];

        $data = $request->validate([
            'search' => 'required|string',
            'plan' => 'required|string',
            'travellers' => "required|array|size:{$count}",
            'travellers.*.title' => ['required', Rule::in(self::TITLES)],
            'travellers.*.first_name' => $name,
            'travellers.*.last_name' => $name,
            'travellers.*.gender' => 'required|in:Male,Female',
            'travellers.*.passport' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9]+$/'],
            'travellers.*.nominee_name' => ['nullable', 'string', 'max:80', 'regex:/^[\pL .\'-]+$/u'],
            'travellers.*.nominee_relation' => ['nullable', Rule::in(array_keys(InsuranceBookingService::NOMINEE_RELATIONS))],
            'email' => 'required|email:rfc|max:120',
            'phone_code' => 'nullable|string|max:5',
            'phone' => 'required|string|min:7|max:20',
            'pin_code' => ['nullable', 'digits:6'],
            'accept' => 'accepted',
        ], [
            'travellers.*.first_name.regex' => 'Please enter names using letters only.',
            'travellers.*.last_name.regex' => 'Please enter names using letters only.',
            'travellers.*.passport.regex' => 'Please enter the passport number using letters and digits only.',
            'travellers.*.gender.required' => 'Please choose each traveller\'s gender.',
            'accept.accepted' => 'Please accept the policy terms.',
        ]);

        [$saved, $option] = $this->chosen($data['search'], $data['plan']);
        if (! $option) {
            return redirect()->route('insurance')->with('booking_error', 'Prices for that search have expired. Please search again.');
        }
        if (! InsuranceBookingService::configured()) {
            Log::channel('tripjack')->critical('insurance_pay_user_not_configured');

            return back()->withInput()->with('booking_error', InsuranceSettings::disabledMessage());
        }
        if (Carbon::parse($saved['search']['start'])->lt(today())) {
            return redirect()->route('insurance')->with('booking_error', 'The cover start date has passed. Please search again.');
        }

        $travellers = [];
        foreach (array_values($data['travellers']) as $i => $t) {
            $travellers[] = [
                'title' => $t['title'],
                'firstName' => trim($t['first_name']),
                'lastName' => trim($t['last_name']),
                // Fixed by the search: TripJack prices each traveller by age.
                'dob' => $saved['search']['dobs'][$i],
                'gender' => $t['gender'],
                'passport' => filled($t['passport'] ?? null) ? strtoupper(trim($t['passport'])) : null,
                'nomineeName' => filled($t['nominee_name'] ?? null) ? trim($t['nominee_name']) : null,
                'nomineeRelation' => filled($t['nominee_name'] ?? null) ? ($t['nominee_relation'] ?? 'LEGAL_HEIR') : null,
            ];
        }

        $booking = $this->insurance->createBooking($request->user()->id, $saved['search'], $saved['searchId'], $option, $travellers, [
            'email' => $data['email'],
            'phone' => preg_replace('/[^\d+]/', '', $data['phone']),
            'phoneCode' => ltrim((string) ($data['phone_code'] ?? '91'), '+') ?: '91',
            'pinCode' => $data['pin_code'] ?? null,
        ]);
        session()->forget("insurance_search.{$data['search']}");

        return redirect()->route('hotel.payment.show', $booking->reference);
    }

    /** Downloads one traveller's certificate of insurance (a fresh TripJack link each time). */
    public function certificate(string $reference, int $traveller)
    {
        $booking = Booking::where('reference', $reference)->where('vertical', 'insurance')->firstOrFail();
        abort_unless($booking->user_id === auth()->id(), 403);
        abort_unless(in_array($booking->status, ['confirmed'], true), 404);

        $url = $this->insurance->certificateUrl($booking, $traveller);
        if (! $url) {
            return redirect()->route('hotel.booking.confirmation', $booking->reference)
                ->with('booking_error', 'The certificate isn\'t ready yet. Please try again in a few minutes.');
        }

        return redirect()->away($url);
    }

    // ── Shared /booking/{reference}/* pages, for insurance bookings ───────

    public function payment(Booking $booking)
    {
        if (! in_array($booking->status, ['pending_payment', 'payment_failed'], true)) {
            return redirect()->route('hotel.booking.confirmation', $booking->reference);
        }

        // The cover start date passed while the payment page was left open.
        $tooLate = $booking->check_in && Carbon::parse($booking->check_in)->lt(today());
        $payment = null;
        if (! $tooLate) {
            try {
                $payment = $this->insurance->paymentFor($booking);
            } catch (PaymentOrderException $e) {
                return redirect()->route('insurance')->with('booking_error', $e->getMessage());
            }
        }

        return view('pages.insurance-payment', [
            'booking' => $booking,
            'payment' => $payment,
            'razorpayKeyId' => config('services.razorpay.key_id'),
        ]);
    }

    public function confirmation(Booking $booking)
    {
        $live = $booking->insurance_details['live'] ?? null;
        $missingPolicies = collect($live['policies'] ?? [])->contains(fn ($p) => empty($p['policyId']));
        $stale = ! $live || $missingPolicies || Carbon::parse($live['checkedAt'] ?? '2000-01-01')->lt(now()->subMinutes(10));
        if ($stale && in_array($booking->status, ['confirmed', 'failed_needs_review'], true) && $booking->tripjack_booking_id) {
            $this->insurance->refreshStatus($booking);
            $booking->refresh();
        }

        return view('pages.insurance-booking-confirmation', [
            'booking' => $booking,
            'canCancel' => InsuranceBookingService::guestCanCancel($booking),
        ]);
    }

    public function showCancellation(Booking $booking)
    {
        if (! InsuranceBookingService::guestCanCancel($booking)) {
            return redirect()->route('hotel.booking.confirmation', $booking->reference)
                ->with('booking_error', $booking->status === 'confirmed' && $booking->cancellation_requested_at === null
                    ? 'This policy can no longer be cancelled online. Please contact us and we\'ll help.' : null);
        }

        return view('pages.insurance-booking-cancel', [
            'booking' => $booking,
            'quote' => $this->insurance->cancellationQuote($booking),
        ]);
    }

    public function submitCancellation(Booking $booking, Request $request)
    {
        if (! InsuranceBookingService::guestCanCancel($booking)) {
            return redirect()->route('hotel.booking.confirmation', $booking->reference);
        }
        $request->validate(['confirm' => 'accepted'], ['confirm.accepted' => 'Please tick the box to confirm you want to cancel.']);

        $result = $this->insurance->cancel($booking, 'by guest');

        return redirect()->route('hotel.booking.confirmation', $booking->reference)
            ->with($result['ok'] ? 'booking_success' : 'booking_error', $result['message']);
    }

    /** @return array{0: array|null, 1: array|null} the saved search and the chosen plan, if still valid */
    protected function chosen(string $searchId, string $key): array
    {
        $saved = session("insurance_search.$searchId");
        if (! $saved || ($saved['at'] ?? 0) < now()->subMinutes(self::QUOTE_MINUTES)->timestamp) {
            return [null, null];
        }

        return [$saved, collect($saved['options'] ?? [])->firstWhere('key', $key)];
    }

    protected function forgetOldSearches(): void
    {
        foreach (array_keys((array) session('insurance_search', [])) as $id) {
            if ((session("insurance_search.$id.at") ?? 0) < now()->subMinutes(self::QUOTE_MINUTES)->timestamp) {
                session()->forget("insurance_search.$id");
            }
        }
    }

    /** Destination options for the search form: regions first, then countries A–Z. */
    public static function destinationOptions(): array
    {
        $countries = array_diff_key(InsuranceDestinations::COUNTRIES, array_flip(InsuranceDestinations::BLOCKED));
        asort($countries);

        return ['regions' => InsuranceDestinations::REGIONS, 'countries' => $countries];
    }
}
