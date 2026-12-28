<?php

namespace App\Console\Commands;

use App\Models\Hotel;
use App\Models\HotelRegion;
use App\Services\TripJack\HotelRegionSync;
use App\Services\TripJack\TripJackClient;
use Illuminate\Console\Command;

/**
 * Moves TripJack hotels that were filed under the wrong city (TripJack's
 * city list for Bomdila included a Shillong hotel) to the city in their own
 * address. Only moves a hotel when TripJack lists that address city as a
 * city of the same country. Shows the list first; --apply makes the change.
 */
class FixHotelCities extends Command
{
    protected $signature = 'tripjack:fix-hotel-cities {--apply : Move the hotels (without it, only lists them)} {--city= : Only check hotels saved under this city, e.g. Bomdila} {--from= : Only re-check the hotels listed in an earlier run\'s output file, e.g. storage/logs/fix-cities.txt}';

    protected $description = 'Find (and with --apply, move) hotels filed under a different city than their TripJack address';

    public function handle(TripJackClient $client, HotelRegionSync $regionSync): int
    {
        $apply = (bool) $this->option('apply');
        $rows = [];
        $moved = 0;

        // First pass is local only: a hotel whose stored address already
        // names its city is fine. Only the rest are checked with TripJack
        // (the live site has 500,000+ hotels; asking TripJack about all of
        // them would take hours).
        $suspectIds = [];
        // Re-check only the hotels an earlier run listed (minutes, not hours).
        if (filled($from = $this->option('from'))) {
            $file = str_starts_with($from, '/') ? $from : base_path($from);
            if (! is_readable($file)) {
                $this->error("Cannot read {$file}.");

                return self::FAILURE;
            }
            preg_match_all('/^\|\s*(\d+)\s*\|/m', (string) file_get_contents($file), $m);
            $suspectIds = array_values(array_unique(array_map('intval', $m[1])));
            $this->info(count($suspectIds).' hotels listed in '.$from.'. Checking them with TripJack...');
        }
        $city = trim((string) $this->option('city'));
        if (blank($this->option('from'))) {
            $base = fn () => Hotel::where('hotels.source', 'tripjack')->whereNotNull('hotels.tripjack_hotel_id')
                ->when($city !== '', fn ($q) => $q->whereHas('destination', fn ($d) => $d->whereRaw('LOWER(name) = ?', [strtolower($city)])));
            $total = $base()->count();
            $this->info("Checking {$total} hotels' saved addresses...");
            $bar = $this->output->createProgressBar($total);
            $base()
                ->join('destinations', 'destinations.id', '=', 'hotels.destination_id')
                ->select(['hotels.id', 'hotels.address', 'destinations.name as city'])
                ->toBase()
                ->chunkById(5000, function ($hotels) use (&$suspectIds, $bar) {
                    foreach ($hotels as $h) {
                        if (! str_contains(mb_strtolower((string) $h->address), mb_strtolower(trim((string) $h->city)))) {
                            $suspectIds[] = $h->id;
                        }
                    }
                    $bar->advance(count($hotels));
                }, 'hotels.id', 'id');
            $bar->finish();
            $this->newLine();
            $this->info(count($suspectIds).' hotels have an address that does not name their city. Checking them with TripJack...');
        }
        $bar = $this->output->createProgressBar(count($suspectIds));

        // 100 at a time: TripJack's per-call limit, and a short IN list for
        // the database (one list of every ID broke MySQL's placeholder limit).
        foreach (array_chunk($suspectIds, 100) as $ids) {
            $hotels = Hotel::whereIn('id', $ids)->with('destination')
                ->get(['id', 'title', 'tripjack_hotel_id', 'destination_id']);
            (function ($hotels) use ($client, $regionSync, $apply, &$rows, &$moved, $bar) {
                $bar->advance(count($hotels));
                try {
                    $details = collect($client->fetchHotelContent($hotels->pluck('tripjack_hotel_id')->map('strval')->all())['hotels'] ?? [])
                        ->keyBy(fn ($d) => (string) ($d['tjHotelId'] ?? ''));
                } catch (\Throwable $e) {
                    $this->warn('Skipped 100 hotels: '.$e->getMessage());

                    return;
                }

                foreach ($hotels as $hotel) {
                    $destination = $hotel->destination;
                    $address = $details->get((string) $hotel->tripjack_hotel_id)['locale']['address'] ?? null;
                    if (! $destination || ! $address || ! $destination->country) {
                        continue;
                    }
                    $own = $regionSync->addressCity($destination->country, $address, $destination->name);
                    // TripJack's city field can itself be wrong; then read the
                    // full address (only across a state line, see cityFromFullAddress).
                    $own ??= $regionSync->cityFromFullAddress($destination->country, (string) ($address['fulladdr'] ?? ''), $regionSync->stateOf($destination));
                    if (! $own) {
                        continue;
                    }
                    // Only real mistakes (Bomdila -> Shillong) cross a state
                    // line. Same-state moves (Nainital -> Bhimtal) would split
                    // good destinations into many small ones, so they stay.
                    $from = mb_strtoupper(trim((string) $regionSync->stateOf($destination)));
                    $to = mb_strtoupper(trim((string) ($own['state'] ?? $regionSync->stateOfCity($own['id']))));
                    if ($from === '' || $to === '' || $from === $to) {
                        continue;
                    }

                    $rows[] = [$hotel->id, $hotel->title, $destination->name, $own['name']];
                    $region = $destination->hotel_region_id ? HotelRegion::find($destination->hotel_region_id) : null;
                    if ($apply && $region) {
                        $state = $own['state'] ?? $address['state'] ?? $address['statename'] ?? null;
                        $target = $regionSync->destinationFor($region, $own['name'], is_string($state) ? $state : null, $own['id']);
                        $hotel->update(['destination_id' => $target->id]);
                        $moved++;
                    }
                }
            })($hotels);
        }

        $bar->finish();
        $this->newLine(2);

        if ($rows === []) {
            $this->info('No hotels are filed under the wrong city.');

            return self::SUCCESS;
        }

        $this->table(['Hotel ID', 'Hotel', 'Filed under', 'Address city'], $rows);
        $this->info($apply
            ? "Moved {$moved} of ".count($rows).' hotels.'
            : count($rows).' hotels to move. Run again with --apply to move them.');

        return self::SUCCESS;
    }
}
