<?php

namespace App\Console\Commands;

use App\Models\Hotel;
use App\Services\TripJack\TripJackHotelSync;
use Illuminate\Console\Command;

/**
 * Re-reads hotels' rooms and room photos from TripJack. With --since, every
 * hotel whose rooms were refreshed from that date on (puts back the photos the
 * room refresh of 30-31 Dec 2026 emptied).
 */
class RefreshRoomPhotos extends Command
{
    protected $signature = 'hotels:refresh-room-photos {hids?* : TripJack hotel ids} {--since= : every hotel whose rooms were refreshed on/after this date}';

    protected $description = 'Refresh hotels\' room photos from TripJack';

    public function handle(TripJackHotelSync $sync): int
    {
        $query = Hotel::query()->where('source', 'tripjack')->whereNotNull('tripjack_hotel_id');
        if ($hids = $this->argument('hids')) {
            $query->whereIn('tripjack_hotel_id', $hids);
        } elseif ($since = $this->option('since')) {
            $query->where('rooms_synced_at', '>=', $since);
        } else {
            $this->error('Give TripJack hotel ids, or --since=YYYY-MM-DD.');

            return self::FAILURE;
        }

        $hotels = $query->get();
        $this->info($hotels->count().' hotel(s)');
        foreach ($hotels as $hotel) {
            $r = $sync->refreshRoomPhotos($hotel);
            $this->line("{$hotel->tripjack_hotel_id}  {$hotel->title}: {$r['with_photos']} of {$r['rooms']} rooms with photos".($r['error'] ? "  ({$r['error']})" : ''));
            usleep(300000); // gentle on TripJack
        }

        return self::SUCCESS;
    }
}
