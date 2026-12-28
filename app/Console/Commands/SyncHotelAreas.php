<?php

namespace App\Console\Commands;

use App\Models\Destination;
use App\Services\Search\HotelAreaSync;
use Illuminate\Console\Command;

/**
 * Fetches areas and landmarks from OpenStreetMap, a few cities per run
 * (runs every 10 minutes): new cities first, then each city again monthly.
 */
class SyncHotelAreas extends Command
{
    protected $signature = 'hotels:sync-areas
        {--city= : One city now (its ID or exact name), even if done lately}
        {--max-seconds=50 : Stop starting new cities after this long}';

    protected $description = 'Find areas and landmarks (OpenStreetMap) around each city\'s hotels for the search box';

    public function handle(HotelAreaSync $sync): int
    {
        if ($one = $this->option('city')) {
            $city = Destination::where('id', $one)->orWhere('name', $one)->first();
            if (! $city) {
                $this->error("No city \"{$one}\".");

                return self::FAILURE;
            }
            $cities = collect([$city]);
        } else {
            $cities = $sync->citiesDue(30);
        }

        $until = microtime(true) + max(5, (int) $this->option('max-seconds'));
        $done = 0;
        foreach ($cities as $i => $city) {
            if ($i > 0) {
                if (microtime(true) > $until) {
                    break;
                }
                sleep(2); // the free map service asks for few requests at a time
            }
            try {
                $found = $sync->syncCity($city);
            } catch (\Throwable $e) {
                // Busy or down: the rest are tried on the next run.
                $this->warn($city->name.': '.$e->getMessage());

                return $done > 0 ? self::SUCCESS : self::FAILURE;
            }
            $this->line("{$city->name}: {$found} areas and landmarks");
            $done++;
        }
        $this->info($done === 0 ? 'No city is due.' : "{$done} ".($done === 1 ? 'city' : 'cities').' done.');

        return self::SUCCESS;
    }
}
