<?php

namespace App\Jobs;

use App\Http\Controllers\HotelController;
use App\Models\Hotel;
use App\Services\TripJack\TripJackHotelSync;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Room photos for the hotels a guest was just shown in search results, so
 * they are saved by the time the guest opens one (the nightly refresh takes
 * several nights to reach every hotel). Each hotel at most once a day,
 * shared with the hotel page's own refresh (HotelController::roomPhotos).
 */
class PrefetchRoomPhotos implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Hotels whose rooms were refreshed more recently are left alone. */
    public const FRESH_DAYS = 7;

    public int $timeout = 600;

    public int $tries = 1;

    /** @param  array<int>  $hotelIds */
    public function __construct(protected array $hotelIds) {}

    /** Queue the hotels of a results page that need it (none → nothing queued). */
    public static function dispatchFor(Collection $hotels): void
    {
        $ids = $hotels
            ->filter(fn ($h) => $h->source === 'tripjack' && $h->tripjack_hotel_id)
            ->filter(fn ($h) => ! $h->rooms_synced_at || Carbon::parse($h->rooms_synced_at)->lt(now()->subDays(self::FRESH_DAYS)))
            ->reject(fn ($h) => Cache::has(HotelController::roomRefreshKey($h)))
            ->pluck('id')->values()->all();

        if ($ids !== []) {
            static::dispatch($ids);
        }
    }

    public function handle(TripJackHotelSync $sync): void
    {
        foreach (Hotel::whereIn('id', $this->hotelIds)->get() as $hotel) {
            // Taken at run time, not when queued: until this runs, the hotel
            // page may still refresh the hotel itself.
            if (! Cache::add(HotelController::roomRefreshKey($hotel), 1, now()->addDay())) {
                continue;
            }
            try {
                $sync->refreshRoomPhotos($hotel);
            } catch (\Throwable $e) {
                Log::channel('tripjack')->warning('room_photos_prefetch_failed', ['hotel_id' => $hotel->id, 'message' => $e->getMessage()]);
            }
        }
    }
}
