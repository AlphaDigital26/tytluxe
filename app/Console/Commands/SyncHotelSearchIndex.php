<?php

namespace App\Console\Commands;

use App\Services\Search\HotelSearchIndex;
use Illuminate\Console\Command;

/**
 * Sends places and hotels to the search box's search engine (Meilisearch).
 * Runs every 5 minutes (hotels changed since the last run) and once a night
 * with --fresh (everything again). Does nothing when MEILISEARCH_HOST is not set.
 */
class SyncHotelSearchIndex extends Command
{
    protected $signature = 'hotels:search-index {--fresh : Send every hotel again and remove anything not sent}';

    protected $description = 'Bring the hotel search box\'s search engine (Meilisearch) up to date';

    public function handle(HotelSearchIndex $index): int
    {
        if (! HotelSearchIndex::configured()) {
            $this->line('Meilisearch is not set up (MEILISEARCH_HOST is empty): nothing to do.');

            return self::SUCCESS;
        }

        try {
            // --fresh, or a city / region / star rating was switched on or off (Hotel::bumpVisibilityVersion()).
            $result = $index->sync((bool) $this->option('fresh') || HotelSearchIndex::rebuildDue(), fn (int $sent) => $this->line('  '.number_format($sent).' hotels sent…'));
        } catch (\Throwable $e) {
            $this->error('Could not update Meilisearch: '.$e->getMessage());
            report($e);
            // A rebuild that failed half-way is tried again on the next run.
            HotelSearchIndex::requestRebuild();

            return self::FAILURE;
        }

        $this->info(sprintf(
            '%s: %d places, %d hotels sent, %d hotels removed.',
            $result['fresh'] ? 'Everything sent again' : 'Changes sent',
            $result['places'], $result['hotels'], $result['removed'],
        ));

        return self::SUCCESS;
    }
}
