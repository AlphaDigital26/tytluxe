<?php

namespace App\Services\TripJack;

use App\Models\Destination;
use App\Models\Hotel;
use App\Services\HotelPricingService;
use Illuminate\Support\Collection;

class TripJackListingSearch
{
    /** TripJack's hard cap on hotel IDs per listing request. */
    public const MAX_HIDS = 100;

    public function __construct(protected TripJackClient $client)
    {
    }

    /**
     * Live-price the TripJack hotels already synced locally for a destination.
     *
     * @param  array<int, array{adults:int, children?:int, childAge?:int[]}>  $rooms
     * @return array{correlationId: string, options: Collection<string, array>}
     */
    public function search(Destination $destination, string $checkIn, string $checkOut, array $rooms, string $currency = 'INR', string $nationality = '106'): array
    {
        $hids = Hotel::where('destination_id', $destination->id)
            ->where('source', 'tripjack')
            ->where('is_active', true)
            ->whereNotNull('tripjack_hotel_id')
            ->orderBy('id') // deterministic — otherwise which 100/189 hotels get priced is undefined
            ->limit(self::MAX_HIDS)
            ->pluck('tripjack_hotel_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        return $this->searchByHids($hids, $checkIn, $checkOut, $rooms, $currency, $nationality);
    }

    /**
     * Live-price a specific list of TripJack hotel IDs.
     *
     * @param  array<int>  $hids
     * @param  array<int, array{adults:int, children?:int, childAge?:int[]}>  $rooms
     * @return array{correlationId: string, options: Collection<string, array>}
     */
    public function searchByHids(array $hids, string $checkIn, string $checkOut, array $rooms, string $currency = 'INR', string $nationality = '106'): array
    {
        $correlationId = TripJackClient::newCorrelationId();

        if (empty($hids)) {
            return ['correlationId' => $correlationId, 'options' => collect()];
        }

        $hidsToPrice = collect($hids)->take(self::MAX_HIDS)->values()->all();

        $response = $this->client->listing($checkIn, $checkOut, $rooms, $hidsToPrice, $correlationId, $currency, $nationality);

        return ['correlationId' => $correlationId, 'options' => $this->mapOptions($response['hotels'] ?? [], $currency, HotelPricingService::roomNights($checkIn, $checkOut, count($rooms)))];
    }

    /**
     * Live-price every hid for a whole city, split into TripJack-sized batches
     * sent concurrently under one correlationId (the same id must carry through
     * to Detail/Review/Book for whichever hotel the guest picks).
     *
     * @param  array<int>  $hids
     * @param  array<int, array{adults:int, children?:int, childAge?:int[]}>  $rooms
     * @return array{correlationId: string, options: Collection<string, array>, batches: int, failedBatches: int, firstError: ?array}
     */
    public function searchCity(array $hids, string $checkIn, string $checkOut, array $rooms, string $currency = 'INR', string $nationality = '106'): array
    {
        $correlationId = TripJackClient::newCorrelationId();
        $batches = array_chunk(array_values(array_unique($hids)), self::MAX_HIDS);

        if (empty($batches)) {
            return ['correlationId' => $correlationId, 'options' => collect(), 'batches' => 0, 'failedBatches' => 0, 'firstError' => null];
        }

        $responses = $this->client->listingBatches($batches, $checkIn, $checkOut, $rooms, $correlationId, $currency, $nationality);

        $options = collect();
        $failed = 0;
        foreach ($responses as $response) {
            if ($response === null) {
                $failed++;

                continue;
            }
            $options = $options->union($this->mapOptions($response['hotels'] ?? [], $currency, HotelPricingService::roomNights($checkIn, $checkOut, count($rooms))));
        }

        $options = $this->recheckSuspiciousPrices($options, $checkIn, $checkOut, $rooms, $correlationId, $currency, $nationality);

        return ['correlationId' => $correlationId, 'options' => $options, 'batches' => count($batches), 'failedBatches' => $failed, 'firstError' => $this->client->lastBatchError];
    }

    /** Below this raw price per room-night a multi-hotel listing price is checked again. */
    public const SUSPICIOUS_PER_ROOM_NIGHT = 1500;

    /** At most this many hotels are re-asked one by one per search. */
    public const MAX_RECHECKS = 5;

    /**
     * TripJack's multi-hotel listing sometimes returns a far-too-low price
     * marked INR (seen: Taj Exotica Dubai at 850 INR in a 15-hotel batch,
     * 20,854 INR when asked alone). Very low prices are asked again for that
     * hotel alone; the single-hotel answer is used, and a hotel it cannot
     * price is left unpriced instead of showing a bait price.
     *
     * @param  Collection<string, array>  $options
     * @return Collection<string, array>
     */
    private function recheckSuspiciousPrices(Collection $options, string $checkIn, string $checkOut, array $rooms, string $correlationId, string $currency, string $nationality): Collection
    {
        $roomNights = max(1, HotelPricingService::roomNights($checkIn, $checkOut, count($rooms)));

        $suspicious = $options
            ->filter(fn ($o) => isset($o['totalPrice']) && (float) $o['totalPrice'] / $roomNights < self::SUSPICIOUS_PER_ROOM_NIGHT)
            ->keys()
            ->take(self::MAX_RECHECKS);

        foreach ($suspicious as $hid) {
            try {
                $response = $this->client->listing($checkIn, $checkOut, $rooms, [(int) $hid], $correlationId, $currency, $nationality);
                $solo = $this->mapOptions($response['hotels'] ?? [], $currency, $roomNights)->get((string) $hid);
            } catch (\Throwable $e) {
                $solo = null;
            }

            \Illuminate\Support\Facades\Log::channel('tripjack')->info('listing_price_rechecked', [
                'hid' => $hid,
                'batch_price' => $options[$hid]['totalPrice'] ?? null,
                'solo_price' => $solo['totalPrice'] ?? null,
            ]);

            $solo ? $options->put($hid, $solo) : $options->forget($hid);
        }

        return $options;
    }

    /**
     * Reduces each TripJack listing hotel to its cheapest option, keyed by hid.
     *
     * @return Collection<string, array>
     */
    private function mapOptions(array $hotels, string $currency, int $roomNights = 1): Collection
    {
        return collect($hotels)
            ->mapWithKeys(function ($hotel) use ($currency, $roomNights) {
                $tjHotelId = (string) ($hotel['hotelId'] ?? $hotel['tjHotelId'] ?? '');
                if ($tjHotelId === '' || empty($hotel['options'])) {
                    return [];
                }

                // Only prices in the currency asked for (INR). TripJack's live
                // Listing sometimes prices an overseas hotel in its local
                // currency (seen: a Dubai hotel at "962", i.e. AED, while
                // its Detail page was INR 23,813) — shown with a ₹ sign that
                // looked like a bait price. Such options are left out.
                $sameCurrency = collect($hotel['options'])->filter(fn ($o) => strtoupper((string) ($o['pricing']['currency'] ?? $currency)) === strtoupper($currency));
                if ($sameCurrency->isEmpty()) {
                    \Illuminate\Support\Facades\Log::channel('tripjack')->warning('listing_price_other_currency', [
                        'hid' => $tjHotelId,
                        'currencies' => collect($hotel['options'])->pluck('pricing.currency')->unique()->values()->all(),
                    ]);

                    return [];
                }
                $cheapest = $sameCurrency->sortBy('pricing.totalPrice')->first();
                $tripjackTotalPrice = $cheapest['pricing']['totalPrice'] ?? null;
                $pricing = $tripjackTotalPrice !== null ? HotelPricingService::price((float) $tripjackTotalPrice, $roomNights) : null;

                return [$tjHotelId => [
                    'optionId' => $cheapest['optionId'] ?? null,
                    // Raw TripJack price — internal/audit use only, never display this to the customer.
                    'totalPrice' => $tripjackTotalPrice,
                    // The actual customer-facing price — display this everywhere.
                    'customerPrice' => $pricing['customer_price'] ?? null,
                    'pricingBreakdown' => $pricing,
                    'currency' => $cheapest['pricing']['currency'] ?? $currency,
                    'mealBasis' => $cheapest['mealBasis'] ?? null,
                    'isRefundable' => $cheapest['cancellation']['isRefundable'] ?? null,
                    'cancellation' => $cheapest['cancellation'] ?? null,
                ]];
            });
    }
}
