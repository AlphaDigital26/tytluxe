<?php

namespace App\Http\Controllers;

use App\Models\BlogPost;
use App\Models\Hotel;
use App\Models\Package;
use App\Support\CabSettings;
use App\Support\InsuranceSettings;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * /sitemap.xml, built from the database so every hotel, package and blog
 * post the website shows is listed, with the date it last changed (Google
 * uses that to decide what to re-crawl). Cached for an hour.
 */
class SitemapController extends Controller
{
    /** Date the fixed pages (about, terms…) last changed in a meaningful way. */
    protected const STATIC_PAGES_UPDATED = '2026-10-15';

    public function index(): Response
    {
        // Built ahead of time by `sitemap:build` (scheduled every 6 hours) so
        // a search bot never waits for 500,000+ links to be put together.
        // Built here only if that hasn't run yet. Each part is stored on its
        // own, so serving one part doesn't load the whole sitemap.
        $key = self::cacheKey(request()->getHost());
        $parts = Cache::get($key.':parts');
        if ($parts === null) {
            // Never more than one build at a time. After a deploy clears the
            // cache, several bots asked at once and each started its own
            // 900,000-hotel build: the database jammed and the site went down.
            // Everyone else is told to come back shortly.
            $lock = Cache::lock('sitemap.xml:building', 600);
            if (! $lock->get()) {
                return response('Sitemap is being built, please retry shortly.', 503, ['Retry-After' => '300']);
            }
            try {
                @set_time_limit(600);
                $parts = $this->build(request()->getHost());
            } finally {
                $lock->release();
            }
        }

        $part = (int) request()->query('part', 0);
        if ($parts > 1 && $part === 0) {
            $body = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
            for ($i = 1; $i <= $parts; $i++) {
                $body .= '  <sitemap><loc>'.e(route('sitemap', ['part' => $i])).'</loc></sitemap>'."\n";
            }

            return response($body.'</sitemapindex>', 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
        }
        $chunk = Cache::get($key.':'.max($part, 1));
        abort_if($chunk === null, 404);

        return response('<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n"
            .$chunk."\n</urlset>", 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /** Per host, so a visit via another address (www., an IP) can't fill the cache with links on that address. */
    protected static function cacheKey(string $host): string
    {
        return 'sitemap.xml:v3:'.$host.self::visibilityKey();
    }

    /**
     * Builds the sitemap from raw rows (no models, no Blade loop: the old
     * model-per-row build timed out on the live site) and stores it in parts
     * of 45,000 links (Google/Bing accept at most 50,000 per file).
     *
     * @return int number of parts
     */
    public function build(string $host): int
    {
        $urls = [];
        foreach ($this->staticPages() as $page) {
            $urls[] = self::urlTag($page['url'], $page['lastmod']);
        }
        $hotelBase = rtrim(route('hotel.details', '__S__'), '/');
        Hotel::visibleOnWebsite()->whereNotNull('slug')->select(['id', 'slug', 'updated_at'])->toBase()
            ->lazyById(5000)->each(function ($h) use (&$urls, $hotelBase) {
                $urls[] = self::urlTag(str_replace('__S__', rawurlencode($h->slug), $hotelBase), $h->updated_at);
            });
        foreach (Package::where('is_active', true)->whereNotNull('slug')->orderBy('id')->toBase()->get(['slug', 'updated_at']) as $p) {
            $urls[] = self::urlTag(route('package.details', $p->slug), $p->updated_at);
        }
        foreach (BlogPost::live()->whereNotNull('slug')->orderBy('id')->toBase()->get(['slug', 'updated_at']) as $b) {
            $urls[] = self::urlTag(route('blog.details', $b->slug), $b->updated_at);
        }

        $key = self::cacheKey($host);
        $chunks = array_chunk($urls, 45000);
        foreach ($chunks as $i => $chunk) {
            Cache::put($key.':'.($i + 1), implode("\n", $chunk), now()->addDay());
        }
        // Kept a day; the 6-hourly rebuild replaces it long before then.
        Cache::put($key.':parts', count($chunks), now()->addDay());

        return count($chunks);
    }

    protected static function urlTag(string $url, mixed $lastmod): string
    {
        $date = $lastmod ? substr((string) $lastmod, 0, 10) : null;

        return '  <url><loc>'.e($url).'</loc>'.($date ? '<lastmod>'.$date.'</lastmod>' : '').'</url>';
    }

    /**
     * /llms.txt (llmstxt.org): a short plain-text guide for AI assistants —
     * who we are, what can be booked, and the pages worth reading. Built from
     * the database like the sitemap, cached for an hour.
     */
    public function llms(): Response
    {
        $text = Cache::remember('llms.txt:'.request()->getHost().self::visibilityKey(), now()->addHour(), function () {
            $c = config('company');
            $lines = [
                '# '.$c['legal_name'],
                '',
                '> Take Your Trip, also known as TYT Luxe (tytluxe), is a luxury travel company based in Surat, Gujarat, India, founded in 2020. Book handpicked luxury hotels, flights, cabs, travel insurance and curated group holiday packages online, or plan a trip with a personal travel expert on WhatsApp. Prices are in Indian Rupees (INR).',
                '',
                'Also known as: Take Your Trip, TYT Luxe, TYTLuxe, tytluxe, tytluxe.in, Take Your Trip Luxe. Official website: https://tytluxe.in',
                '',
                'Contact: phone '.$c['phone'].', WhatsApp '.$c['whatsapp'].', email '.$c['email'].'. Office: '.$c['address'].'. Hours: '.$c['hours'].'.',
                '',
                '## Book online',
                '- [Luxury hotels]('.route('hotels').'): hotels in India and abroad with live prices',
                '- [Flights]('.route('flights').'): domestic and international flights',
                ...(CabSettings::pageVisible() ? ['- [Cabs]('.route('cabs').'): airport transfers, outstation and local cabs'] : []),
                ...(InsuranceSettings::pageVisible() ? ['- [Travel insurance]('.route('insurance').'): trip insurance for Indian travellers'] : []),
                '- [Holiday packages]('.route('packages').'): curated group tours with fixed departures',
                '- [Cruises]('.route('cruises').'): cruise holidays',
                '- [Offers]('.route('offers').'): current deals',
                '',
                '## Policies and help',
                '- [FAQs]('.route('faqs').')',
                '- [Cancellation policy]('.route('cancellation').')',
                '- [Terms and conditions]('.route('terms').')',
                '- [Privacy policy]('.route('privacy').')',
                '- [Help center]('.route('help').')',
                '- [Contact]('.route('contact').')',
                '- [About us]('.route('about').')',
            ];

            $packages = Package::where('is_active', true)->whereNotNull('slug')->latest('updated_at')->limit(30)->get(['title', 'slug', 'duration_nights', 'price_from']);
            if ($packages->isNotEmpty()) {
                $lines[] = '';
                $lines[] = '## Holiday packages';
                foreach ($packages as $p) {
                    $facts = array_filter([
                        $p->duration_nights ? $p->duration_nights.' nights' : null,
                        $p->price_from > 0 ? 'from ₹'.number_format((float) $p->price_from).' per person' : null,
                    ]);
                    $lines[] = '- ['.$p->title.']('.route('package.details', $p->slug).')'.($facts ? ': '.implode(', ', $facts) : '');
                }
            }

            $posts = BlogPost::live()->whereNotNull('slug')->latest('updated_at')->limit(20)->get(['title', 'slug']);
            if ($posts->isNotEmpty()) {
                $lines[] = '';
                $lines[] = '## Travel guides';
                foreach ($posts as $post) {
                    $lines[] = '- ['.$post->title.']('.route('blog.details', $post->slug).')';
                }
            }

            $lines[] = '';
            $lines[] = '## Optional';
            $lines[] = '- [Sitemap]('.route('sitemap').'): every hotel, package and article';

            return implode("\n", $lines)."\n";
        });

        return response($text, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /** Part of the cache key, so hiding or showing Cabs or Insurance updates both files at once. */
    protected static function visibilityKey(): string
    {
        return ':c'.(int) CabSettings::pageVisible().'i'.(int) InsuranceSettings::pageVisible();
    }

    /** @return array<int, array{url: string, lastmod: string}> */
    protected function staticPages(): array
    {
        $listUpdated = fn (string $model) => optional($model::max('updated_at'), fn ($d) => \Carbon\Carbon::parse($d)->toDateString()) ?? self::STATIC_PAGES_UPDATED;

        return [
            ['url' => route('home'), 'lastmod' => self::STATIC_PAGES_UPDATED],
            ['url' => route('hotels'), 'lastmod' => $listUpdated(Hotel::class)],
            ['url' => route('packages'), 'lastmod' => $listUpdated(Package::class)],
            ['url' => route('flights'), 'lastmod' => self::STATIC_PAGES_UPDATED],
            ...(CabSettings::pageVisible() ? [['url' => route('cabs'), 'lastmod' => self::STATIC_PAGES_UPDATED]] : []),
            ...(InsuranceSettings::pageVisible() ? [['url' => route('insurance'), 'lastmod' => self::STATIC_PAGES_UPDATED]] : []),
            ['url' => route('cruises'), 'lastmod' => $listUpdated(\App\Models\Cruise::class)],
            ['url' => route('offers'), 'lastmod' => $listUpdated(\App\Models\Offer::class)],
            ['url' => route('blog'), 'lastmod' => $listUpdated(BlogPost::class)],
            ['url' => route('about'), 'lastmod' => self::STATIC_PAGES_UPDATED],
            ['url' => route('contact'), 'lastmod' => self::STATIC_PAGES_UPDATED],
            ['url' => route('faqs'), 'lastmod' => self::STATIC_PAGES_UPDATED],
            ['url' => route('help'), 'lastmod' => self::STATIC_PAGES_UPDATED],
            ['url' => route('cancellation'), 'lastmod' => self::STATIC_PAGES_UPDATED],
            ['url' => route('terms'), 'lastmod' => self::STATIC_PAGES_UPDATED],
            ['url' => route('privacy'), 'lastmod' => self::STATIC_PAGES_UPDATED],
        ];
    }
}
