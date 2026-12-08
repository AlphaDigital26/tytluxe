<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Clears the test data before going live: every booking that is not a
 * package booking (hotels, flights, cabs, insurance) with its payments and
 * travellers, and every hotel with its photos, rooms and reviews.
 *
 * Kept: packages, package bookings and their payments, users, and any hotel
 * a package uses as a stay (deleting it would blank that package's hotel).
 *
 * With --with-destinations it also deletes destinations nothing uses any
 * more. Kept: ones a package, a cruise or a kept hotel uses, and ones marked
 * in the admin as package or cruise destinations.
 *
 * Without --force it only shows what would go.
 */
class ClearTestData extends Command
{
    protected $signature = 'site:clear-test-data
        {--force : Really delete (otherwise only shows the counts)}
        {--with-destinations : Also delete destinations nothing else uses}';

    protected $description = 'Delete all non-package bookings and all hotels not used by a package (dry run unless --force)';

    public function handle(): int
    {
        $bookingIds = DB::table('bookings')->where('vertical', '!=', 'package')->pluck('id');

        $keepHotelIds = DB::table('package_stays')->whereNotNull('hotel_id')->pluck('hotel_id')
            ->merge(DB::table('bookings')->where('vertical', 'package')->whereNotNull('hotel_id')->pluck('hotel_id'))
            ->unique();
        $hotelIds = DB::table('hotels')->whereNotIn('id', $keepHotelIds)->pluck('id');

        $destinationIds = $this->option('with-destinations') ? $this->unusedDestinations($keepHotelIds) : collect();

        $byVertical = DB::table('bookings')->whereIn('id', $bookingIds)
            ->selectRaw('vertical, count(*) as n')->groupBy('vertical')->pluck('n', 'vertical');

        $this->table(['What', 'Will be deleted'], [
            ...collect($byVertical)->map(fn ($n, $v) => [ucfirst($v).' bookings', $n])->values()->all(),
            ['Their payments', DB::table('payments')->whereIn('booking_id', $bookingIds)->count()],
            ['Their travellers', DB::table('booking_travelers')->whereIn('booking_id', $bookingIds)->count()],
            ['Hotels', $hotelIds->count()],
            ['Hotel photos', DB::table('hotel_images')->whereIn('hotel_id', $hotelIds)->count()],
            ['Hotel room types', DB::table('room_types')->whereIn('hotel_id', $hotelIds)->count()],
            ['Hotel reviews', DB::table('reviews')->where('vertical', 'hotel')->whereIn('reference_id', $hotelIds)->count()],
            ...($this->option('with-destinations') ? [['Destinations', $destinationIds->count()]] : []),
        ]);
        $this->line('Kept: '.DB::table('packages')->count().' packages, '
            .DB::table('bookings')->where('vertical', 'package')->count().' package bookings, '
            .$keepHotelIds->count().' hotels used by packages, all users'
            .($this->option('with-destinations') ? ', '.(DB::table('destinations')->count() - $destinationIds->count()).' destinations used by packages, cruises or kept hotels' : '').'.');

        if (! $this->option('force')) {
            $this->warn('Nothing deleted. Run again with --force to delete.');

            return self::SUCCESS;
        }

        if (! $this->confirm('Delete all of the above? This cannot be undone without a backup.')) {
            $this->info('Cancelled. Nothing deleted.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($bookingIds, $hotelIds, $destinationIds) {
            foreach ($bookingIds->chunk(500) as $ids) {
                DB::table('payments')->whereIn('booking_id', $ids)->delete();
                DB::table('booking_travelers')->whereIn('booking_id', $ids)->delete();
                DB::table('bookings')->whereIn('id', $ids)->delete();
            }
            foreach ($hotelIds->chunk(500) as $ids) {
                DB::table('reviews')->where('vertical', 'hotel')->whereIn('reference_id', $ids)->delete();
                DB::table('hotel_images')->whereIn('hotel_id', $ids)->delete();
                DB::table('room_types')->whereIn('hotel_id', $ids)->delete();
                DB::table('amenity_hotel')->whereIn('hotel_id', $ids)->delete();
                DB::table('hotels')->whereIn('id', $ids)->delete();
            }
            foreach ($destinationIds->chunk(500) as $ids) {
                DB::table('destinations')->whereIn('id', $ids)->delete();
            }
        });

        $this->info('Done. Test bookings and hotels deleted'.($destinationIds->isNotEmpty() ? ', and '.$destinationIds->count().' unused destinations' : '').'.');

        return self::SUCCESS;
    }

    /**
     * Destinations nothing will use once the test hotels are gone: not a
     * package's, a cruise's or a kept hotel's, and not marked in the admin
     * as a package or cruise destination.
     */
    protected function unusedDestinations(\Illuminate\Support\Collection $keepHotelIds)
    {
        $used = DB::table('packages')->whereNotNull('destination_id')->pluck('destination_id')
            ->merge(DB::table('cruises')->whereNotNull('destination_id')->pluck('destination_id'))
            ->merge(DB::table('hotels')->whereIn('id', $keepHotelIds)->pluck('destination_id'))
            ->map(fn ($id) => (int) $id)->unique()->flip();

        return DB::table('destinations')->get(['id', 'for'])
            ->reject(fn ($d) => isset($used[(int) $d->id])
                || array_intersect((array) json_decode((string) $d->for, true), ['package', 'cruise']) !== [])
            ->pluck('id');
    }
}
