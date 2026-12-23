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
        // Per host, so a visit via another address (www., an IP) can't fill
        // the cache with links on that address.
        $xml = Cache::remember('sitemap.xml:'.request()->getHost().self::visibilityKey(), now()->addHour(), fn () => view('sitemap', [
            'pages' => $this->staticPages(),
            'hotels' => Hotel::visibleOnWebsite()->whereNotNull('slug')->orderBy('id')->get(['slug', 'updated_at']),
            'packages' => Package::where('is_active', true)->whereNotNull('slug')->orderBy('id')->get(['slug', 'updated_at']),
            'posts' => BlogPost::live()->whereNotNull('slug')->orderBy('id')->get(['slug', 'updated_at']),
        ])->render());

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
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
