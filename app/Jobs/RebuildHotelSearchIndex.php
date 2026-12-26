<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;

/**
 * Sends everything to the search engine again after a change that hides or
 * shows many hotels at once (a city or region switched on/off, star ratings
 * changed in Hotel Listing Settings). Several changes in a row: one rebuild.
 */
class RebuildHotelSearchIndex implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public int $tries = 2;

    public function handle(): void
    {
        Artisan::call('hotels:search-index', ['--fresh' => true]);
    }
}
