<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Booking;
use App\Models\Hotel;
use App\Models\Payment;
use App\Services\HotelPricingService;
use App\Services\Payment\RazorpayService;
use App\Services\TripJack\Exceptions\TripJackApiException;
use App\Services\TripJack\Exceptions\TripJackException;
use App\Services\TripJack\TripJackClient;
use App\Services\TripJack\TripJackErrorCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class HotelBookingController extends Controller
{
    use Concerns\HotelSearchContext;

    /** PAN: AAAAA9999A where the 4th letter is a valid holder type (TripJack error 1092 otherwise). */
    public const PAN_REGEX = 'regex:/^[A-Za-z]{3}[ABCFGHJLPTKEabcfghjlptke][A-Za-z][0-9]{4}[A-Za-z]$/';

    /**
     * A dialling code (digits only, e.g. "91", "44") that appears in
     * TripJack's Nationalities list; anything else falls back to India.
     */
    protected function dialCodeFromInput(string $dialCode): string
    {
        $dialCode = ltrim(preg_replace('/[^\d]/', '', $dialCode), '0');
        if ($dialCode === '91' || $dialCode === '') {
            return '91'; // the default — no list lookup needed
        }
        $known = collect($this->tripjackNationalities(app(TripJackClient::class)))
            ->pluck('dialCode')->filter()->map(fn ($c) => (string) $c);

        return $known->contains($dialCode) ? $dialCode : '91';
    }

    /**
     * Fills blanks on the logged-in guest's profile from freshly-validated
     * booking details — never overwrites anything they've already set
     * themselves, and never lets a profile hiccup (e.g. a duplicate phone
     * number already claimed by another account) break the booking itself.
     */
    protected function syncProfileFromBooking(\App\Models\User $user, array $validated, bool $panRequired): void
    {
        try {
            $dirty = false;

            if (empty($user->phone) && ! \App\Models\User::where('phone', $validated['contact_phone'])->where('id', '!=', $user->id)->exists()) {
                $user->phone = $validated['contact_phone'];
                $dirty = true;
            }

            if ($panRequired && ! empty($validated['pan_number'])) {
                $govtIds = $user->govt_ids ?? [];
                $hasPan = collect($govtIds)->contains(fn ($id) => ($id['type'] ?? null) === 'PAN Card');
                if (! $hasPan) {
                    $govtIds[] = ['type' => 'PAN Card', 'number' => strtoupper($validated['pan_number']), 'name' => $validated['pan_name'] ?? null];
                    $user->govt_ids = $govtIds;
                    $dirty = true;
                }
            }

            if ($dirty) {
                $user->save();
            }
        } catch (\Throwable $e) {
            Log::warning('profile_sync_from_booking_failed', ['user_id' => $user->id, 'message' => $e->getMessage()]);
        }
    }

    /**
     * Re-runs Review for the draft's option right before the guest is sent
     * to pay (TripJack: Review immediately before Book). Returns the
     * refreshed draft — with Review's NEW bookingId, which is what Book must
     * use — or a redirect:
     *  - sold out / expired / not found → back to the hotel to choose again;
     *  - price changed → back to the review page showing the new total, so
     *    the guest confirms it before paying (never charged a price they
     *    didn't see).
     * A TripJack outage doesn't block payment: Book re-validates after
     * payment anyway, and a failed Book is refunded automatically.
     */
    protected function refreshHotelReview(TripJackClient $client, Hotel $hotel, array $draft): array|\Illuminate\Http\RedirectResponse
    {
        // The Detail optionId the guest picked — not Review's, which can differ.
        $optionId = $draft['detail_option_id'] ?? $draft['option']['optionId'] ?? null;
        if (empty($draft['reviewHash']) || ! $optionId) {
            return $draft; // a draft from before this check existed
        }

        $backToHotel = fn (string $message) => redirect()
            ->route('hotel.details', $this->hotelDetailsParams($hotel->slug, $draft))
            ->with('booking_error', $message);

        try {
            $response = $client->review($draft['correlationId'], $optionId, $draft['reviewHash'], (string) $hotel->tripjack_hotel_id);
        } catch (TripJackApiException $e) {
            $described = TripJackErrorCatalog::describe($e->errorCode, 'This room is no longer available at this rate. Please choose again.');
            $this->logTripjackFailure($described['logLevel'], 'rereview_failed', ['hid' => $hotel->tripjack_hotel_id, 'optionId' => $optionId, 'errorCode' => $e->errorCode, 'message' => $e->getMessage()]);

            return $backToHotel($described['message']);
        } catch (TripJackException $e) {
            Log::channel('tripjack')->warning('rereview_skipped', ['hid' => $hotel->tripjack_hotel_id, 'message' => $e->getMessage()]);

            return $draft;
        }

        if (! ($response['status']['success'] ?? false) || empty($response['bookingId'])) {
            $described = TripJackErrorCatalog::describe(TripJackErrorCatalog::codeFromResponse($response), 'This room is no longer available at this rate. Please choose again.');

            return $backToHotel($described['message']);
        }

        $oldTotal = (float) ($draft['option']['pricing']['totalPrice'] ?? 0);
        $roomNights = HotelPricingService::roomNights($draft['check_in'] ?? null, $draft['check_out'] ?? null, $draft['rooms'] ?? 1);
        $oldCustomerPrice = (float) ($draft['option']['pricing']['customerPrice'] ?? HotelPricingService::price($oldTotal, $roomNights)['customer_price']);
        $option = $this->withCustomerPricing($response['option'] ?? [], $roomNights);
        $newTotal = (float) ($option['pricing']['totalPrice'] ?? 0);

        $draft['bookingId'] = $response['bookingId'];
        $draft['option'] = $option;
        $draft['reviewed_at'] = now()->timestamp;

        if (abs($newTotal - $oldTotal) >= 0.01) {
            $draft['price_change'] = [
                'old' => $oldCustomerPrice,
                'new' => $option['pricing']['customerPrice'],
            ];
            session(['tripjack_booking_draft' => $draft]);

            return redirect()->route('hotel.review.show', $hotel->slug)
                ->withInput()
                ->with('booking_error', sprintf('The hotel just changed this rate from ₹%s to ₹%s. Please check the new total and confirm again to continue.', number_format($draft['price_change']['old'], 2), number_format($draft['price_change']['new'], 2)));
        }

        session(['tripjack_booking_draft' => $draft]);

        return $draft;
    }

    /**
     * Query parameters that reproduce a hotel detail search — dates, guests,
     * child ages and nationality — so a "back to the hotel" redirect
     * re-prices the same guests instead of falling back to defaults.
     */
    protected function hotelDetailsParams(string $slug, array $context, ?Request $request = null): array
    {
        $params = [
            'slug' => $slug,
            'check_in' => $context['check_in'] ?? $request?->input('check_in'),
            'check_out' => $context['check_out'] ?? $request?->input('check_out'),
            'adults' => $context['adults'] ?? $request?->input('adults'),
            'children' => $context['children'] ?? $request?->input('children'),
            'rooms' => $context['rooms'] ?? $request?->input('rooms'),
            'child_ages' => ! empty($context['child_ages']) ? implode(',', $context['child_ages']) : $request?->input('child_ages'),
            'nationality' => $context['nationality'] ?? $request?->input('nationality'),
            'residence' => $context['residence'] ?? $request?->input('residence'),
            'room_config' => $context['room_config'] ?? $request?->input('room_config'),
        ];

        return array_filter($params, fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Phase 6 — Review: re-validates the selected option's price/availability
     * immediately before booking and hands back the bookingId Phase 7 needs.
     * Never book off stale listing/pricing data — this call is mandatory.
     */
    public function reviewRoom($slug, Request $request, TripJackClient $client)
    {
        $hotel = Hotel::visibleOnWebsite()->where('slug', $slug)->firstOrFail();

        if ($hotel->source !== 'tripjack' || ! $hotel->tripjack_hotel_id) {
            abort(404);
        }

        $request->validate(['option_id' => 'required|string']);
        $optionId = $request->input('option_id');

        $pricingContext = session("tripjack_pricing.{$hotel->tripjack_hotel_id}");
        $backToDetails = redirect()->route('hotel.details', $this->hotelDetailsParams($slug, $pricingContext ?? [], $request));
        if (! $pricingContext || empty($pricingContext['reviewHash'])) {
            return $backToDetails->with('booking_error', 'Your search session has expired. Please select your dates again.');
        }

        try {
            $response = $client->review(
                $pricingContext['correlationId'],
                $optionId,
                $pricingContext['reviewHash'],
                $hotel->tripjack_hotel_id
            );
        } catch (TripJackException $e) {
            $errorCode = $e instanceof TripJackApiException ? $e->errorCode : null;
            $described = TripJackErrorCatalog::describe($errorCode);
            $this->logTripjackFailure($described['logLevel'], 'review_failed', ['hid' => $hotel->tripjack_hotel_id, 'optionId' => $optionId, 'errorCode' => $errorCode, 'message' => $e->getMessage()]);

            return $backToDetails->with('booking_error', $described['message']);
        }

        if (! ($response['status']['success'] ?? false) || empty($response['bookingId'])) {
            $errorCode = TripJackErrorCatalog::codeFromResponse($response);
            $described = TripJackErrorCatalog::describe($errorCode, 'This room is no longer available. Please pick another option.');
            $this->logTripjackFailure($described['logLevel'], 'review_unsuccessful', ['hid' => $hotel->tripjack_hotel_id, 'optionId' => $optionId, 'errorCode' => $errorCode, 'response' => $response]);

            return $backToDetails->with('booking_error', $described['message']);
        }

        // onholdAllowed is irrelevant since Phase 8: we never request a HOLD
        // any more — Book is always called with paymentInfos (payment
        // happens first), so TripJack's HOLD_NOT_ALLOWED (6537) restriction
        // doesn't apply here. Rejecting on it was a leftover from the old
        // HOLD-only flow that incorrectly blocked perfectly payable options.

        // Review always returns a freshly re-validated totalPrice — the price
        // can have moved since the guest first saw it at Listing/Detail time.
        // Recalculate the TYTLUXE markup here, from this price, and never
        // reuse a markup figure computed at an earlier step (per founder's
        // pricing rules) — this recalculated value is what the guest sees on
        // the review/checkout page and what ultimately gets booked/charged.
        $roomNights = HotelPricingService::roomNights($pricingContext['check_in'] ?? null, $pricingContext['check_out'] ?? null, $pricingContext['rooms'] ?? 1);
        $option = $this->withCustomerPricing($response['option'] ?? [], $roomNights);

        // Detail → Review can move the price. The guest picked a room at the
        // Detail price, so tell them on the review page rather than silently
        // showing a different total.
        $pickedTotal = $pricingContext['option_prices'][$optionId] ?? null;
        $reviewedTotal = $option['pricing']['totalPrice'] ?? null;
        $priceChange = ($pickedTotal !== null && $reviewedTotal !== null && abs((float) $reviewedTotal - (float) $pickedTotal) >= 0.01)
            ? ['old' => HotelPricingService::price((float) $pickedTotal, $roomNights)['customer_price'], 'new' => $option['pricing']['customerPrice']]
            : null;

        session(['tripjack_booking_draft' => [
            'hotel_id' => $hotel->id,
            'hid' => $hotel->tripjack_hotel_id,
            'bookingId' => $response['bookingId'],
            'option' => $option,
            'correlationId' => $pricingContext['correlationId'],
            // Kept so the rate can be re-reviewed right before payment
            // (TripJack: call Review immediately before Book).
            'reviewHash' => $pricingContext['reviewHash'],
            // The optionId from Detail. Review can answer with a different
            // optionId (seen on multi-room rates), and a re-review must
            // reference the Detail one or TripJack rejects it with 6505.
            'detail_option_id' => $optionId,
            'reviewed_at' => now()->timestamp,
            'price_change' => $priceChange,
            'check_in' => $pricingContext['check_in'],
            'check_out' => $pricingContext['check_out'],
            'adults' => $pricingContext['adults'],
            'children' => $pricingContext['children'],
            'rooms' => $pricingContext['rooms'],
            'child_ages' => $pricingContext['child_ages'] ?? [],
            'room_config' => $pricingContext['room_config'] ?? null,
            'nationality' => $pricingContext['nationality'] ?? '106',
            'residence' => $pricingContext['residence'] ?? '106',
        ]]);

        // Post/Redirect/Get: never render this page as a direct POST response —
        // a refresh, bookmark, or revisit would otherwise re-send the POST body
        // (or 405, since only POST is routed) instead of just re-showing the
        // already-reviewed draft.
        return redirect()->route('hotel.review.show', $slug);
    }

    /**
     * GET counterpart of reviewRoom() — renders the confirmed option already
     * stored in session by the POST above. No TripJack call here; refreshing
     * this page is free and safe.
     */
    public function showReview($slug)
    {
        $hotel = Hotel::visibleOnWebsite()->where('slug', $slug)->firstOrFail();
        $draft = session('tripjack_booking_draft');

        if (! $draft || $draft['hotel_id'] !== $hotel->id) {
            return redirect()->route('hotel.details', $slug)->with('booking_error', 'Your booking session has expired. Please select a room again.');
        }

        $roomSlots = $this->roomSlotsFromDraft($draft);
        $option = $draft['option'] ?? [];
        $panRequired = $this->hotelPanRequired($hotel, $draft);
        $passportRequired = $option['compliance']['passportRequired'] ?? $option['ipm'] ?? false;

        // Same TripJack-room-id-first, name-fallback match used on the room
        // selection page (hotel-details.blade.php) so the photo the guest
        // picked a room by carries over to this confirm/pay step instead of
        // vanishing — this page previously showed no room photo at all.
        $localRoom = null;
        $optionRoomCodes = collect($option['roomInfo'] ?? [])->pluck('id')->filter()->unique();
        if ($optionRoomCodes->isNotEmpty()) {
            $localRoom = $hotel->roomTypes->firstWhere(fn ($rt) => $optionRoomCodes->contains($rt->tripjack_room_code));
        }
        if (! $localRoom) {
            $roomNameForMatch = collect($option['roomInfo'] ?? [])->pluck('name')->unique()->implode(' + ');
            $localRoom = $hotel->roomTypes->first(
                fn ($rt) => $roomNameForMatch && (str_contains(strtolower($roomNameForMatch), strtolower($rt->name)) || str_contains(strtolower($rt->name), strtolower($roomNameForMatch)))
            );
        }
        $roomImage = match (true) {
            ! empty($localRoom?->image_path) && Str::startsWith($localRoom->image_path, ['http://', 'https://']) => $localRoom->image_path,
            ! empty($localRoom?->image_path) => Storage::disk('public')->url($localRoom->image_path),
            default => $hotel->images->first()?->path,
        };
        if ($roomImage && ! Str::startsWith($roomImage, ['http://', 'https://'])) {
            $roomImage = Storage::disk('public')->url($roomImage);
        }

        return view('pages.hotel-review', [
            'hotel' => $hotel,
            'option' => $option,
            'bookingId' => $draft['bookingId'],
            'roomSlots' => $roomSlots,
            'panRequired' => $panRequired,
            'passportRequired' => $passportRequired,
            'roomImage' => $roomImage,
            'draft' => $draft,
            // Lets a returning guest pick a saved co-traveller instead of
            // retyping name/passport for every room — see the picker in the
            // traveler fields.
            'savedTravellers' => auth()->user()->savedTravellers,
            'gstRequired' => in_array($option['compliance']['gstType'] ?? null, ['PASSTHROUGH', 'RESELLER'], true),
            'dialCodes' => $this->dialCodeOptions(),
            'sessionSeconds' => self::HOTEL_SESSION_SECONDS,
        ]);
    }

    /**
     * Country-code picker options from TripJack's Nationalities list
     * (dialCode), India first: ["91" => "IN +91", ...].
     *
     * @return array<string, string>
     */
    protected function dialCodeOptions(): array
    {
        $options = ['91' => 'IN +91'];
        foreach ($this->tripjackNationalities(app(TripJackClient::class)) as $n) {
            $code = ltrim((string) ($n['dialCode'] ?? ''), '+');
            if ($code !== '' && ! isset($options[$code])) {
                $options[$code] = ($n['code'] ?? '').' +'.$code;
            }
        }

        return $options;
    }

    /**
     * Phase 8 — guest submits details; we create the local Booking +
     * Razorpay order and send them to pay. TripJack's Book API is NOT called
     * here — it's only called once payment is captured (see
     * HotelBookingService::confirmAfterPayment()), with paymentInfos, for a real/instant
     * booking rather than a HOLD.
     */
    public function submitBooking($slug, Request $request, RazorpayService $razorpay, TripJackClient $client)
    {
        $hotel = Hotel::visibleOnWebsite()->where('slug', $slug)->firstOrFail();
        $draft = session('tripjack_booking_draft');

        if (! $draft || $draft['hotel_id'] !== $hotel->id) {
            return redirect()->route('hotel.details', $slug)->with('booking_error', 'Your booking session has expired. Please select a room again.');
        }

        $option = $draft['option'] ?? [];
        // TripJack's docs are inconsistent about field naming across endpoints
        // (compliance.panRequired in Detail/Review vs. compact ipr/ipm in
        // Booking Details) — accept either so we're not blindsided again.
        $panRequired = $this->hotelPanRequired($hotel, $draft);
        $passportRequired = $option['compliance']['passportRequired'] ?? $option['ipm'] ?? false;
        // TripJack: for PASSTHROUGH / RESELLER GST rates, Book must carry
        // gstInfo {gstNumber, registeredName}. TripJack never returns those
        // details itself (only the gstType flag), so the guest provides them
        // on the review page — without them Book is rejected after payment.
        $gstType = $option['compliance']['gstType'] ?? null;
        $gstRequired = in_array($gstType, ['PASSTHROUGH', 'RESELLER'], true);
        $roomSlots = $this->roomSlotsFromDraft($draft);

        // A real PAN: 5 letters, 4 digits, 1 letter — and the 4th letter is
        // the holder type (P individual, C company, H HUF, F firm, A AOP,
        // T trust, B BOI, L local authority, J juridical person, G govt,
        // K/E). TripJack rejects anything else with 1092 "enter valid PAN"
        // — previously only AFTER the guest paid (every live attempt failed
        // this way with the shape-only check).
        $panRegex = self::PAN_REGEX;
        $nameRegex = "regex:/^[A-Za-z\\s.'-]+$/"; // letters/spaces/., ' and - only — rejects digits and stray symbols
        $dialCode = $this->dialCodeFromInput((string) $request->input('contact_dial_code', '91'));
        $phoneRule = function ($attribute, $value, $fail) use ($dialCode) {
            $digits = $this->localPhoneDigits((string) $value, $dialCode);
            // Indian numbers are 10 digits; other countries vary (E.164
            // allows up to 15 including the country code).
            $valid = $dialCode === '91'
                ? (bool) preg_match('/^\d{10}$/', $digits)
                : (bool) preg_match('/^\d{6,'.(15 - strlen($dialCode)).'}$/', $digits);
            if (! $valid) {
                $fail($dialCode === '91' ? 'Please enter a valid 10-digit mobile number.' : 'Please enter a valid mobile number for +'.$dialCode.'.');
            }
        };

        // The field only displays in capitals; a GSTIN typed in lower case
        // is still valid.
        if (filled($request->input('gst_number'))) {
            $request->merge(['gst_number' => strtoupper(trim((string) $request->input('gst_number')))]);
        }

        // PANs, as on TripJack's own form: one or more, each covering the
        // guests chosen for it. An older single "pan_number" post still works
        // (one PAN for every guest).
        if (! $request->has('pans') && filled($request->input('pan_number'))) {
            $everyone = [];
            foreach ($roomSlots as $ri => $slot) {
                for ($ti = 0; $ti < $slot['adults'] + ($slot['children'] ?? 0); $ti++) {
                    $everyone[] = "{$ri}-{$ti}";
                }
            }
            $request->merge(['pans' => [['name' => $request->input('pan_name'), 'number' => $request->input('pan_number'), 'guests' => $everyone]]]);
        }
        if (is_array($request->input('pans'))) {
            $request->merge(['pans' => array_values(array_map(fn ($p) => is_array($p)
                ? ['number' => strtoupper(trim((string) ($p['number'] ?? '')))] + $p
                : $p, $request->input('pans')))]);
        }

        $rules = [
            'contact_email' => ['required', 'max:255', new \App\Rules\BookableEmail],
            'contact_phone' => ['required', 'string', 'max:20', $phoneRule],
            'contact_dial_code' => 'nullable|string|max:6',
            'pan_type' => 'nullable|in:personal,corporate',
            'pans' => [$panRequired ? 'required' : 'nullable', 'array', 'max:20'],
            'pans.*.name' => ['required', 'string', 'max:255', $nameRegex],
            'pans.*.number' => ['required', 'string', $panRegex],
            'pans.*.guests' => 'nullable|array',
            'pans.*.guests.*' => ['string', 'regex:/^\d+-\d+$/'],
            // Optional otherwise (business travel, for our invoice) — but
            // once started, both fields.
            'gst_number' => [$gstRequired ? 'required' : 'nullable', 'required_with:gst_registered_name', 'string', new \App\Rules\Gstin],
            'gst_registered_name' => [$gstRequired ? 'required' : 'nullable', 'required_with:gst_number', 'string', 'max:100'],
            'special_requests' => 'nullable|string|max:500',
            'rooms' => 'required|array',
        ];
        foreach ($roomSlots as $ri => $slot) {
            $count = $slot['adults'] + ($slot['children'] ?? 0);
            for ($ti = 0; $ti < $count; $ti++) {
                // TripJack accepts Mr/Mrs/Ms/Miss/Master only; an adult can't
                // be "Master"/"Miss" or a child "Mr" (same split the form offers).
                $allowedTitles = $ti < $slot['adults'] ? 'Mr,Mrs,Ms' : 'Master,Miss';
                $rules["rooms.{$ri}.travelers.{$ti}.title"] = 'required|string|in:'.$allowedTitles;
                $rules["rooms.{$ri}.travelers.{$ti}.first_name"] = ['required', 'string', 'max:100', $nameRegex];
                $rules["rooms.{$ri}.travelers.{$ti}.last_name"] = ['required', 'string', 'max:100', $nameRegex];
                $rules["rooms.{$ri}.travelers.{$ti}.save_to_list"] = 'nullable|boolean';
                if ($passportRequired) {
                    $rules["rooms.{$ri}.travelers.{$ti}.passport_number"] = ['required', 'string', 'regex:/^[A-Za-z0-9]{6,20}$/'];
                }
            }
        }
        // Plain names in messages ("Room 1, guest 2: first name"), never the
        // raw field key ("rooms.0.travelers.1.first_name").
        $attributes = ['contact_email' => 'email', 'contact_phone' => 'mobile number', 'pans' => 'PAN',
            'pans.*.name' => 'name as per PAN', 'pans.*.number' => 'PAN', 'gst_number' => 'GSTIN', 'gst_registered_name' => 'registered company name', 'special_requests' => 'special requests'];
        foreach ($roomSlots as $ri => $slot) {
            for ($ti = 0; $ti < $slot['adults'] + ($slot['children'] ?? 0); $ti++) {
                $who = 'Room '.($ri + 1).', guest '.($ti + 1);
                foreach (['title' => 'title', 'first_name' => 'first name', 'last_name' => 'last name', 'passport_number' => 'passport number'] as $field => $label) {
                    $attributes["rooms.{$ri}.travelers.{$ti}.{$field}"] = "{$who}: {$label}";
                }
            }
        }
        $validated = $request->validate($rules, [
            'pans.*.number.regex' => 'Please enter a valid PAN, e.g. ABCPE1234F — the 4th letter is the holder type (P for an individual).',
            'pans.required' => 'Please add a PAN for this booking.',
            'gst_number.regex' => 'Please enter a valid 15-character GSTIN.',
            'rooms.*.travelers.*.first_name.regex' => ':attribute can only have letters, spaces, dots, apostrophes and hyphens.',
            'rooms.*.travelers.*.last_name.regex' => ':attribute can only have letters, spaces, dots, apostrophes and hyphens.',
            'rooms.*.travelers.*.title.in' => ':attribute must be Mr, Mrs or Ms for an adult, and Master or Miss for a child.',
            'rooms.*.travelers.*.passport_number.regex' => ':attribute must be 6 to 20 letters and numbers.',
            'rooms.*.travelers.*.*.required' => ':attribute is required.',
        ], $attributes);
        // Saved whenever given (it goes on our invoice); sent to TripJack
        // only for a rate that requires it (see HotelBookingService::confirmAfterPayment).
        $gstInfo = ! empty($validated['gst_number']) ? [
            'gstNumber' => strtoupper($validated['gst_number']),
            'registeredName' => $validated['gst_registered_name'],
        ] : null;

        // TripJack requires the lead (first) traveler's name to be unique
        // across rooms — reject before calling Book, not after it fails there.
        $leadNames = collect($validated['rooms'])->map(
            fn ($room) => strtolower(trim(($room['travelers'][0]['first_name'] ?? '').' '.($room['travelers'][0]['last_name'] ?? '')))
        );
        if ($leadNames->duplicates()->isNotEmpty()) {
            return back()->withInput()->withErrors(['rooms' => 'Each room\'s primary guest must have a different name. Please vary the lead guest name per room.']);
        }

        // Which PAN each guest travels on ("room-guest" => PAN). A company
        // PAN covers everyone; personal PANs cover the guests chosen for
        // them, and every room's lead guest needs one.
        $panFor = [];
        if ($panRequired) {
            $pans = array_values($validated['pans'] ?? []);
            $corporate = ($validated['pan_type'] ?? 'personal') === 'corporate';
            if ($corporate) {
                if (($pans[0]['number'][3] ?? '') === 'P') {
                    return back()->withInput()->withErrors(['pans' => 'A corporate PAN belongs to a company: its 4th letter is not P (e.g. AAACT1234F). For a person\'s PAN choose "Personal PAN".']);
                }
                foreach ($roomSlots as $ri => $slot) {
                    for ($ti = 0; $ti < $slot['adults'] + ($slot['children'] ?? 0); $ti++) {
                        $panFor["{$ri}-{$ti}"] = $pans[0];
                    }
                }
            } else {
                $guestCount = collect($roomSlots)->sum(fn ($s) => $s['adults'] + ($s['children'] ?? 0));
                if (count($pans) > $guestCount) {
                    return back()->withInput()->withErrors(['pans' => "There are {$guestCount} guests, so add at most {$guestCount} PANs."]);
                }
                foreach ($pans as $pan) {
                    if (empty($pan['guests'])) {
                        return back()->withInput()->withErrors(['pans' => 'Choose at least one guest for each PAN, or remove the PAN.']);
                    }
                    foreach ($pan['guests'] ?? [] as $key) {
                        if (isset($panFor[$key]) && $panFor[$key]['number'] !== $pan['number']) {
                            return back()->withInput()->withErrors(['pans' => 'A guest can be on only one PAN. Please choose each guest for one PAN only.']);
                        }
                        $panFor[$key] = $pan;
                    }
                }
                foreach ($roomSlots as $ri => $slot) {
                    if (! isset($panFor["{$ri}-0"])) {
                        return back()->withInput()->withErrors(['pans' => 'Room '.($ri + 1).': please add a PAN for the lead guest, or choose them on an existing PAN.']);
                    }
                }
            }
            // The profile and the booking record keep the first PAN.
            $validated['pan_number'] = $pans[0]['number'];
            $validated['pan_name'] = $pans[0]['name'];
        }

        $roomTravellerInfo = [];
        foreach ($roomSlots as $ri => $slot) {
            $travellerInfo = [];
            $adultCount = $slot['adults'];
            $totalCount = $adultCount + ($slot['children'] ?? 0);
            for ($ti = 0; $ti < $totalCount; $ti++) {
                $t = $validated['rooms'][$ri]['travelers'][$ti];
                $entry = [
                    'ti' => $t['title'],
                    'pt' => $ti < $adultCount ? 'ADULT' : 'CHILD',
                    'fN' => $t['first_name'],
                    'lN' => $t['last_name'],
                ];
                if (isset($panFor["{$ri}-{$ti}"])) {
                    $entry['pan'] = $panFor["{$ri}-{$ti}"]['number'];
                    $entry['panName'] = $panFor["{$ri}-{$ti}"]['name'];
                }
                if ($passportRequired) {
                    $entry['pNum'] = $t['passport_number'] ?? null;
                }
                $travellerInfo[] = $entry;
            }
            $roomTravellerInfo[] = ['travellerInfo' => $travellerInfo];
        }

        // A re-review (below) mints a new bookingId each time, so the unique
        // tripjack_hold_id no longer stops a double-submit on its own — this
        // short lock on the review the guest is completing does.
        if (! Cache::lock('hotel_submit:'.$draft['bookingId'], 60)->get()) {
            return redirect()->route('hotel.review.show', $slug)->with('booking_error', 'Your booking is already being processed — please wait a moment.');
        }

        // TripJack: "Always call Review immediately before Book." Book can
        // only run after payment, so the closest we can get is re-reviewing
        // right before sending the guest to pay: a sold-out or expired rate
        // is caught here instead of failing Book after the guest has paid.
        $refreshed = $this->refreshHotelReview($client, $hotel, $draft);
        if ($refreshed instanceof \Illuminate\Http\RedirectResponse) {
            return $refreshed;
        }
        $draft = $refreshed;
        $option = $draft['option'];

        $pricing = $option['pricing'] ?? [];
        // pricingBreakdown comes from the review just above — the exact rate
        // the guest is shown and charged (any change sent them back to
        // confirm the new total first).
        $breakdown = $pricing['pricingBreakdown'] ?? null;
        $customerPrice = $pricing['customerPrice'] ?? ($pricing['totalPrice'] ?? 0);
        $basePrice = $pricing['basePrice'] ?? 0;
        // No local RoomType row exists for a live TripJack option (that
        // catalog is only for the manually-added "Request Price" rooms), so
        // room_type_id stays null below — this is the only place the room
        // name is available at all, straight from TripJack's review response.
        $roomName = \App\Support\RoomLabel::forOption($option) ?: null;

        // No separate "Lead Guest" field is collected any more — the first
        // traveler on the first room stands in as the booking's primary
        // guest name (used on the invoice, admin panel, etc.).
        $leadGuestName = trim(
            ($validated['rooms'][0]['travelers'][0]['first_name'] ?? '').' '.($validated['rooms'][0]['travelers'][0]['last_name'] ?? '')
        );

        try {
            $booking = Booking::create([
                'reference' => 'TYT'.strtoupper(Str::random(8)),
                'user_id' => $request->user()->id,
                'guest_email' => $validated['contact_email'],
                // Local digits only + the country code separately — Book
                // sends them as contacts/code, and a number typed with its
                // code ("+91 98…") must not become "9198…" + "+91".
                'guest_phone' => $this->localPhoneDigits($validated['contact_phone'], $dialCode),
                'guest_phone_code' => $dialCode,
                'vertical' => 'hotel',
                'hotel_id' => $hotel->id,
                'room_name' => $roomName,
                'meal_basis' => $option['mealBasis'] ?? null,
                'tripjack_gst_type' => $gstType,
                'tripjack_gst_info' => $gstInfo,
                // tripjack_booking_id stays null until Book is actually called,
                // post-payment. tripjack_hold_id is Review's bookingId — the
                // identifier Book() itself needs, kept regardless of payment.
                // Unique-indexed at the DB level: it's one-per-Review, so it
                // doubles as an idempotency key against a double form-submit
                // racing this same request before the session draft is cleared.
                'tripjack_hold_id' => $draft['bookingId'],
                'tripjack_option_id' => $option['optionId'] ?? null,
                'tripjack_hold_expires_at' => $option['deadlineDateTime'] ?? null,
                // The exact Book-API payload, persisted so the post-payment Book
                // call — which may run from a Razorpay webhook with no session —
                // can reconstruct it from the DB alone.
                'tripjack_room_traveller_payload' => $roomTravellerInfo,
                'check_in' => $draft['check_in'],
                'check_out' => $draft['check_out'],
                'pax_adults' => $draft['adults'],
                'pax_children' => $draft['children'],
                'lead_guest_name' => $leadGuestName,
                'special_requests' => $validated['special_requests'] ?? null,
                'base_amount' => $basePrice,
                // Mirrors the customer-facing "Taxes & Fees" line on the review
                // page: everything between TripJack's base price and our final
                // customer price, so base_amount + tax_amount = total_amount.
                'tax_amount' => $customerPrice - $basePrice,
                'total_amount' => $customerPrice,
                'tripjack_total_price' => $breakdown['tripjack_total_price'] ?? ($pricing['totalPrice'] ?? null),
                'gst_slab' => $breakdown['gst_slab'] ?? null,
                'margin_amount' => $breakdown['margin_amount'] ?? null,
                'gst_on_margin' => $breakdown['gst_on_margin'] ?? null,
                'razorpay_recovery' => $breakdown['razorpay_recovery'] ?? null,
                'tripjack_mf' => $breakdown['tripjack_mf'] ?? null,
                'tripjack_mft' => $breakdown['tripjack_mft'] ?? null,
                'management_fee' => $breakdown['management_fee'] ?? null,
                'management_fee_gst' => $breakdown['management_fee_gst'] ?? null,
                'currency' => $pricing['currency'] ?? 'INR',
                'status' => 'pending_payment', // awaiting Razorpay payment — Book hasn't been called yet
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            // Unique constraint on tripjack_hold_id — a racing double-submit
            // already created this exact booking a moment ago. Send the guest
            // to its payment page rather than creating a second Booking +
            // Razorpay order for the same room hold.
            if ((int) $e->getCode() === 23000) {
                $existing = Booking::where('tripjack_hold_id', $draft['bookingId'])->first();
                if ($existing) {
                    session()->forget('tripjack_booking_draft');

                    return redirect()->route('hotel.payment.show', $existing->reference);
                }
            }

            throw $e;
        }

        foreach ($roomSlots as $ri => $slot) {
            $adultCount = $slot['adults'];
            $totalCount = $adultCount + ($slot['children'] ?? 0);
            for ($ti = 0; $ti < $totalCount; $ti++) {
                $t = $validated['rooms'][$ri]['travelers'][$ti];
                $booking->travelers()->create([
                    'title' => $t['title'],
                    'full_name' => trim($t['first_name'].' '.$t['last_name']),
                    'traveler_type' => $ti < $adultCount ? 'adult' : 'child',
                    'passport_number' => $t['passport_number'] ?? null,
                    'pan_number' => $panFor["{$ri}-{$ti}"]['number'] ?? null,
                    'pan_name' => $panFor["{$ri}-{$ti}"]['name'] ?? null,
                ]);

                // "Add this guest to my guest list" — save (or refresh) this
                // traveler as a UserTraveller so it shows up in the "Fill
                // From Saved Traveller" picker on a future booking.
                if (! empty($t['save_to_list'])) {
                    $request->user()->savedTravellers()->updateOrCreate(
                        ['first_name' => $t['first_name'], 'last_name' => $t['last_name']],
                        ['passport_number' => $t['passport_number'] ?? null]
                    );
                }
            }
        }

        $this->syncProfileFromBooking($request->user(), $validated, $panRequired);

        try {
            $order = $razorpay->createOrder((float) $booking->total_amount, $booking->reference);
        } catch (\App\Services\Payment\PaymentOrderException $e) {
            // Nothing was paid or booked: undo the unpaid booking so the
            // guest can change their choice, and keep their draft.
            $booking->travelers()->delete();
            $booking->delete();

            return redirect()->route('hotel.review.show', $slug)->withInput()->with('booking_error', $e->getMessage());
        }

        // Everything needed to complete the booking now lives on the Booking
        // row itself — the review draft has served its purpose.
        session()->forget('tripjack_booking_draft');

        Payment::create([
            'booking_id' => $booking->id,
            'razorpay_order_id' => $order['id'],
            'amount' => $booking->total_amount,
            'currency' => $booking->currency ?? 'INR',
            'status' => 'created',
        ]);

        return redirect()->route('hotel.payment.show', $booking->reference);
    }

    /**
     * Logs at the severity TripJackErrorCatalog assigned the error code, so
     * operationally-critical failures (wallet balance, suspended key) stand
     * out from routine ones (sold out, expired session) instead of all
     * flattening into the same "warning" bucket.
     */
    /**
     * PAN is needed when TripJack's Review says so, and always for an Indian
     * guest at a hotel outside India: TripJack's Book rejects those with 1163
     * "Mandatory pan information not available" even when Review returned
     * panRequired: false (Indian TCS rules on foreign travel need the PAN).
     */
    protected function hotelPanRequired(Hotel $hotel, array $draft): bool
    {
        $option = $draft['option'] ?? [];
        // Any of TripJack's spellings saying yes counts (v3 Review sends
        // compliance.panRequired; the docs and Booking Details use ipr).
        if (($option['compliance']['panRequired'] ?? false) || ($option['ipr'] ?? false) || ($option['isPanRequired'] ?? false)) {
            return true;
        }
        $country = trim((string) $hotel->destination?->country);
        $indianGuest = (string) ($draft['nationality'] ?? '106') === '106';

        return $indianGuest && $country !== '' && strcasecmp($country, 'India') !== 0;
    }
}
