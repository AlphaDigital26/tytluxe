<?php

namespace App\Console\Commands;

use App\Http\Controllers\SitemapController;
use Illuminate\Console\Command;

/** Rebuilds /sitemap.xml ahead of time (scheduled every 6 hours). */
class BuildSitemap extends Command
{
    protected $signature = 'sitemap:build';

    protected $description = 'Rebuild the sitemap in the background so search bots never wait for it';

    public function handle(SitemapController $sitemap): int
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost';
        $started = microtime(true);
        $parts = $sitemap->build($host);
        $this->info("Sitemap for {$host} built: {$parts} part(s) in ".round(microtime(true) - $started, 1).'s.');

        return self::SUCCESS;
    }
}
