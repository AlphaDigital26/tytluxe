<?php

namespace App\Jobs;

use App\Models\HotelRegion;
use App\Services\TripJack\HotelRegionSync;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Syncs a hotel region in ~45-second runs (the queue worker runs a minute at
 * a time), queueing itself again until every hotel is in. A big state or
 * country takes a few hours, all in the background.
 */
class SyncHotelRegion implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public int $tries = 1;

    public function __construct(public int $regionId)
    {
        // Low priority: the worker runs "default" (booking emails…) first.
        $this->onQueue('hotel-sync');
    }

    public function handle(HotelRegionSync $sync): void
    {
        $region = HotelRegion::find($this->regionId);
        if (! $region || $region->sync_status === 'done') {
            return;
        }

        // Only one run per region at a time (a resumed copy simply stops here).
        $lock = Cache::lock('hotel-region-sync:'.$region->id, $this->timeout);
        if (! $lock->get()) {
            return;
        }

        try {
            $finished = $sync->run($region);
        } catch (\Throwable $e) {
            Log::channel('tripjack')->error('hotel_region_sync_failed', ['region' => $region->id, 'message' => $e->getMessage()]);
            // Keeps its place: "Sync again" or the nightly check carries on from here.
            // Admins see a plain sentence; the technical detail is in the log above.
            $region->update(['sync_status' => 'failed', 'last_error' => HotelRegionSync::STOPPED_MESSAGE]);

            return;
        } finally {
            $lock->release();
        }

        if (! $finished) {
            self::dispatch($region->id)->delay(now()->addSeconds(5));
        }
    }
}
