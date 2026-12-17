<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Booking;
use App\Models\Destination;
use App\Models\Hotel;
use App\Models\Cruise;
use App\Models\Setting;
use App\Models\Offer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PageController extends Controller
{
    public function index()
    {
        return view('pages.home');
    }

    public function cruises()
    {
        // ── Page-level text settings ───────────────────────────────────────
        $s = function (string $key, mixed $default = '') {
            return Setting::get($key, $default);
        };
        $j = function (string $key, mixed $default = []) {
            return Setting::getJson($key, $default);
        };

        // Hero
        $heroEyebrow  = $s('cruise_page.hero_eyebrow',  "Cordelia Cruises · India's Premium Cruise Line");
        $heroTitle    = $s('cruise_page.hero_title',    'Destination of <br><em>Your Dreams</em>');
        $heroSubtitle = $s('cruise_page.hero_subtitle', 'Mumbai &bull; Goa &bull; Kochi &bull; Lakshadweep &bull; Chennai &bull; Sri Lanka');
        $heroCtaText  = $s('cruise_page.hero_cta_text', 'Enquire Now');

        // Ship stats
        $shipStats = $j('cruise_page.ship_stats', [
            ['value' => 'All-Inclusive', 'label' => 'Dining & Entertainment'],
            ['value' => '48,563 GT',     'label' => 'Gross Tonnage'],
            ['value' => '6 Ports',       'label' => 'Mumbai to Sri Lanka'],
            ['value' => '24/7',          'label' => 'Onboard Support'],
        ]);

        // Destinations
        $destinationsLabel   = $s('cruise_page.destinations_label',   'Where We Sail');
        $destinationsHeading = $s('cruise_page.destinations_heading', 'Six Stunning Destinations');
        $destinationCards    = $j('cruise_page.destination_cards', []);

        // Resolve destination card images (uploaded file takes priority)
        $destinationCards = array_map(function ($card) {
            $card['resolved_image'] = $this->settingImageUrl($card);
            return $card;
        }, $destinationCards);

        // Experience Tabs
        $diningIntro        = $s('cruise_page.dining_intro');
        $diningItems        = $j('cruise_page.dining_items', []);
        $entertainmentIntro = $s('cruise_page.entertainment_intro');
        $entertainmentItems = $j('cruise_page.entertainment_items', []);
        $barsIntro          = $s('cruise_page.bars_intro');
        $barsItems          = $j('cruise_page.bars_items', []);
        $indulgenceIntro    = $s('cruise_page.indulgence_intro');
        $indulgenceItems    = $j('cruise_page.indulgence_items', []);
        $eventsItems        = $j('cruise_page.events_items', []);

        // Resolve dining item images
        $diningItems = array_map(function ($item) {
            $item['resolved_image'] = $this->settingImageUrl($item);
            return $item;
        }, $diningItems);

        // Trust strip
        $trustItems = $j('cruise_page.trust_items', []);

        // Booking form options
        $bookingPorts        = array_filter(array_map('trim', explode("\n", $s('cruise_page.booking_ports', "Mumbai\nChennai\nKochi"))));
        $bookingDestinations = array_filter(array_map('trim', explode("\n", $s('cruise_page.booking_destinations', "Goa\nLakshadweep\nSri Lanka"))));

        // ── Cruise record — cabin types from the featured active cruise ───
        $cruise    = Cruise::where('is_active', true)->with(['cabinTypes', 'images'])->first();
        $cabinTypes = $cruise ? $cruise->cabinTypes->map(function ($c) { $c->resolved_image = $c->resolved_image; return $c; }) : collect([]);

        // Hero carousel images from the cruise's images relation
        $heroImages = [];
        if ($cruise && $cruise->images->isNotEmpty()) {
            $heroImages = $cruise->images->sortBy('sort_order')->map(fn($img) => $img->resolved_image)->filter()->values()->toArray();
        }
        // Fallback to hardcoded Unsplash images if none set in DB
        if (empty($heroImages)) {
            $heroImages = [
                '/assets/images/stock/photo-1507525428034-b723cf961d3e-1440.webp',
                '/assets/images/stock/photo-1512100356356-de1b84283e18-1440.webp',
                '/assets/images/stock/photo-1500375592092-40eb2168fd21-1440.webp',
                '/assets/images/stock/photo-1520250497591-112f2f40a3f4-1440.webp',
            ];
        }

        return view('pages.cruises', compact(
            'heroEyebrow', 'heroTitle', 'heroSubtitle', 'heroCtaText', 'heroImages',
            'shipStats',
            'destinationsLabel', 'destinationsHeading', 'destinationCards',
            'diningIntro', 'diningItems',
            'entertainmentIntro', 'entertainmentItems',
            'barsIntro', 'barsItems',
            'indulgenceIntro', 'indulgenceItems',
            'eventsItems',
            'trustItems',
            'bookingPorts', 'bookingDestinations',
            'cabinTypes'
        ));
    }

    /**
     * Image for an item saved from a page-settings screen: the uploaded file
     * when it exists, else the image link. The admin's upload field can save
     * the path as a list (["uuid" => "path"]) instead of a plain string.
     */
    protected function settingImageUrl(array $item): ?string
    {
        $path = $item['image_path'] ?? null;
        if (is_array($path)) {
            $path = collect($path)->flatten()->first(fn ($p) => is_string($p) && $p !== '');
        }

        if (is_string($path) && $path !== '' && Storage::disk('public')->exists($path)) {
            return Storage::disk('public')->url($path);
        }

        return is_string($item['image_url'] ?? null) && $item['image_url'] !== '' ? $item['image_url'] : null;
    }

    public function offers()
    {
        $s = fn (string $key, mixed $default = '') => Setting::get($key, $default);
        $j = fn (string $key, mixed $default = []) => Setting::getJson($key, $default);

        if ($s('offers_page.is_visible', '1') !== '1') {
            abort(404);
        }

        // ── Hero ──────────────────────────────────────────────────────────
        $heroEyebrow  = $s('offers_page.hero_eyebrow',  'Limited Time Deals');
        $heroTitle    = $s('offers_page.hero_title',    'Exclusive Deals. <em>Unforgettable</em> Experiences.');
        $heroSubtitle = $s('offers_page.hero_subtitle', 'Handpicked offers on flights, hotels, cruises & packages — updated regularly');

        $heroImages = array_values(array_filter(array_map(
            fn ($img) => $this->settingImageUrl((array) $img),
            $j('offers_page.hero_images', [])
        )));

        if (empty($heroImages)) {
            $heroImages = [
                '/assets/images/stock/photo-1436491865332-7a61a109cc05-1400.webp',
                '/assets/images/stock/photo-1542314831-068cd1dbfeeb-1400.webp',
                '/assets/images/stock/photo-1566073771259-6a8506099945-1400.webp',
                '/assets/images/stock/photo-1548574505-5e239809ee19-1400.webp',
            ];
        }

        // ── 4 Canonical Filter Tabs (always fixed for a travel agency) ───
        $filterTabs = [
            ['key' => 'all',      'label' => 'All Offers'],
            ['key' => 'flights',  'label' => 'Flights'],
            ['key' => 'hotels',   'label' => 'Hotels'],
            ['key' => 'cruises',  'label' => 'Cruises'],
            ['key' => 'packages', 'label' => 'Packages'],
        ];

        // ── Auto section headings per category ──────────────────────
        // Admin no longer needs to fill slider_label/slider_title — they
        // are derived automatically from the offer's category.
        $categoryMeta = [
            'flights'  => ['slider_label' => 'Flight Deals',     'slider_title' => 'Exclusive <em>Flight Offers</em>',  'order' => 1],
            'hotels'   => ['slider_label' => 'Hotel Deals',      'slider_title' => 'Luxury <em>Hotel Escapes</em>',      'order' => 2],
            'cruises'  => ['slider_label' => 'Cruise Deals',     'slider_title' => 'Sail in <em>Style</em>',             'order' => 3],
            'packages' => ['slider_label' => 'Holiday Packages', 'slider_title' => 'Handpicked <em>Journeys</em>',       'order' => 4],
        ];

        // ── Offer Cards from Database ───────────────────────────────
        // Codes used up (usage limit reached) no longer show.
        $dbOffers = Offer::active()
            ->withCount(['bookings' => fn ($q) => Offer::countsAsUse($q)])
            ->orderBy('sort_order')
            ->orderBy('created_at')
            ->get()
            ->reject(fn (Offer $o) => $o->usage_limit && $o->bookings_count >= $o->usage_limit);

        $categories = $dbOffers
            ->groupBy('category_key')
            ->map(function ($offers, $catKey) use ($categoryMeta) {
                $meta = $categoryMeta[$catKey] ?? [
                    'slider_label' => ucfirst($catKey) . ' Deals',
                    'slider_title' => 'Special <em>' . ucfirst($catKey) . ' Offers</em>',
                    'order'        => 99,
                ];

                $cards = $offers->map(fn ($offer) => [
                    'name'           => $offer->title,
                    'destination'    => $offer->destination,
                    'duration'       => $offer->duration,
                    'subtitle'       => $offer->subtitle,
                    'description'    => $offer->description,
                    'terms'          => $offer->terms_and_conditions,
                    'price'          => $offer->display_price,
                    'enquire_link'   => $offer->enquire_link,
                    'badge_label'    => $offer->badge_label,
                    'badge_type'     => $offer->badge_type ?? 'badge-gold',
                    'coming_soon'    => (bool) $offer->coming_soon,
                    'resolved_image' => $offer->resolvedImage,
                    'promo_code'     => $offer->promo_code,
                    'discount_label' => $offer->discount_value ? $offer->discountLabel : null,
                    'min_order'      => (float) $offer->min_order_value > 0 ? '₹'.number_format((float) $offer->min_order_value, 0) : null,
                    'first_booking'  => (bool) $offer->first_booking_only,
                    'flight_scope'   => in_array($offer->flight_scope, ['domestic', 'international'], true) && $offer->category_key === 'flights' ? ucfirst($offer->flight_scope).' flights only' : null,
                    'valid_to'       => $offer->valid_to?->format('d M Y'),
                    'ends_soon'      => $offer->valid_to && now()->startOfDay()->diffInDays($offer->valid_to, false) <= 3,
                    'category'       => $catKey,
                ])->values()->toArray();

                return [
                    'category_key' => $catKey,
                    'slider_label' => $meta['slider_label'],
                    'slider_title' => $meta['slider_title'],
                    'order'        => $meta['order'],
                    'cards'        => $cards,
                ];
            })
            ->sortBy('order')
            ->values()
            ->toArray();

        // ── Bottom CTA ────────────────────────────────────────────────
        $ctaTag        = $s('offers_page.cta_tag',         'Stay Ahead');
        $ctaHeading    = $s('offers_page.cta_heading',     'Be the First to <em>Know</em>');
        $ctaBody       = $s('offers_page.cta_body',        "Drop your WhatsApp number and we'll notify you the moment a new deal goes live — no spam, ever.");
        $ctaNotifyNote = $s('offers_page.cta_notify_note', "WhatsApp only. We won't call unless you ask.");
        $ctaWhatsapp   = $s('offers_page.cta_whatsapp',    config('company.whatsapp'));
        $ctaWaLabel    = $s('offers_page.cta_wa_label',    'Ask for Latest Deals on WhatsApp');

        return view('pages.offers', compact(
            'heroEyebrow', 'heroTitle', 'heroSubtitle', 'heroImages',
            'filterTabs', 'categories',
            'ctaTag', 'ctaHeading', 'ctaBody', 'ctaNotifyNote', 'ctaWhatsapp', 'ctaWaLabel'
        ));
    }

    public function blog(\Illuminate\Http\Request $request)
    {
        $categories = \App\Models\BlogCategory::where('is_active', true)->orderBy('sort_order')->get();
        $trendingPosts = \App\Models\BlogPost::with('category')->live()->where('is_trending', true)->inListOrder()->get();

        $activeCategory = $request->query('category');

        $postsQuery = \App\Models\BlogPost::with('category')->live()->inListOrder();
        if ($activeCategory) {
            $postsQuery->whereHas('category', fn ($q) => $q->where('slug', $activeCategory));
        }
        $posts = $postsQuery->paginate(9)->withQueryString();

        $destinations = \App\Models\FeaturedBlogDestination::orderBy('sort_order')->take(4)->get();

        return view('pages.blog', compact('categories', 'trendingPosts', 'posts', 'destinations', 'activeCategory'));
    }

    public function blogDetails($slug)
    {
        $post = \App\Models\BlogPost::with('category')->where('slug', $slug)->live()->firstOrFail();

        $relatedPosts = \App\Models\BlogPost::with('category')
            ->live()
            ->where('id', '!=', $post->id)
            ->when($post->blog_category_id, fn ($q) => $q->where('blog_category_id', $post->blog_category_id))
            ->inListOrder()
            ->take(3)
            ->get();

        return view('pages.blog-details', compact('post', 'relatedPosts'));
    }

    public function storeEnquiry(Request $request)
    {
        $request->validate([
            'vertical'     => 'required|in:hotel,flight,package,cruise,general',
            'reference_id' => 'required|integer',
            'name'         => 'required|string|max:255',
            // 7–15 digits, optionally with +, spaces or dashes — usable for a call-back.
            'phone'        => ['required', 'max:20', 'regex:/^\+?[\d\s-]{7,20}$/'],
            'email'        => 'nullable|email|max:255',
            'checkin'      => 'nullable|string',
            'checkout'     => 'nullable|string',
            'guest_data'   => 'nullable|string',
            'message'      => 'nullable|string|max:1000',
            'offer_code'   => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'rooms_summary'=> 'nullable|string|max:1000',
        ], [
            'phone.regex' => 'Please enter a valid phone number so we can call you back.',
            'vertical.in' => 'Please choose what your enquiry is about.',
        ]);

        // Spam trap: a hidden field people never see. Bots that fill it get
        // a normal-looking reply and nothing is saved or emailed.
        if (filled($request->input('website'))) {
            return response()->json(['success' => true, 'reference' => null]);
        }

        // A package enquiry must be about a real package that is on the website.
        if ($request->vertical === 'package'
            && ! \App\Models\Package::whereKey($request->reference_id)->where('is_active', true)->exists()) {
            return response()->json(['message' => 'This package is no longer available. Please choose another package.', 'errors' => ['reference_id' => ['This package is no longer available.']]], 422);
        }

        // The same phone can send a few enquiries an hour, not flood the team.
        $digits = preg_replace('/\D/', '', (string) $request->phone);
        $recent = \App\Models\Enquiry::where('created_at', '>=', now()->subHour())
            ->get(['phone'])
            ->filter(fn ($e) => substr(preg_replace('/\D/', '', (string) $e->phone), -10) === substr($digits, -10))
            ->count();
        if ($recent >= 5) {
            return response()->json(['message' => 'We already have your recent enquiries — our team will contact you shortly.', 'errors' => ['phone' => ['We already have your recent enquiries — our team will contact you shortly.']]], 429);
        }

        $travelDateFrom = null;
        $travelDateTo = null;
        
        // Basic parsing for dates if they are in 'Y-m-d' format or we can just leave it if they are text
        if (!empty($request->checkin) && strtotime($request->checkin)) {
            $travelDateFrom = date('Y-m-d', strtotime($request->checkin));
        }
        if (!empty($request->checkout) && strtotime($request->checkout)) {
            $travelDateTo = date('Y-m-d', strtotime($request->checkout));
        }

        // Parse pax_adults and pax_children from guest_data JSON if possible
        $paxAdults = 2;
        $paxChildren = 0;
        $guestNotes = [];
        if (!empty($request->guest_data)) {
            $guestData = json_decode($request->guest_data, true);
            if (is_array($guestData)) {
                $paxAdults = array_sum(array_column($guestData, 'adults'));
                $paxChildren = array_reduce($guestData, function($carry, $room) {
                    return $carry + count($room['children'] ?? []);
                }, 0);
            }
        }

        // Build notes field — lead with the per-room breakdown so admins see
        // the same detail the WhatsApp message shows, even when the guest
        // leaves "Additional Requirements" blank.
        $notesParts = [];
        if (!empty($request->rooms_summary)) {
            $notesParts[] = 'Rooms: ' . trim($request->rooms_summary);
        }
        if (!empty($request->message)) {
            $notesParts[] = trim($request->message);
        }
        if (filled($request->offer_code)) {
            // First, so the 500-character limit below never cuts it off.
            array_unshift($notesParts, 'Offer code: ' . strtoupper(trim($request->offer_code)));
        }
        $notesStr = !empty($notesParts) ? implode("\n", $notesParts) : null;
        if ($notesStr && strlen($notesStr) > 500) $notesStr = substr($notesStr, 0, 497) . '...';

        $enquiry = \App\Models\Enquiry::create([
            'user_id'          => auth()->id(),
            'vertical'         => $request->vertical,
            'reference_id'     => $request->reference_id,
            'name'             => $request->name,
            'phone'            => $request->phone,
            // Email is optional on some forms (e.g. "Notify me" takes only a
            // phone), but the column is NOT NULL.
            'email'            => $request->email ?? '',
            'travel_date_from' => $travelDateFrom,
            'travel_date_to'   => $travelDateTo,
            'pax_adults'       => $paxAdults,
            'pax_children'     => $paxChildren,
            'notes'            => $notesStr,
            'source'           => 'web',
            'status'           => 'new'
        ]);

        // Packages are booked offline from enquiries, so the team gets an
        // email for each one (the guest also sends it on WhatsApp).
        if ($enquiry->vertical === 'package' && filled($team = config('services.booking_emails.team_copy'))) {
            try {
                \Illuminate\Support\Facades\Mail::to($team)->queue(new \App\Mail\PackageEnquiryMail($enquiry));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('package_enquiry_mail_failed', ['enquiry_id' => $enquiry->id, 'message' => $e->getMessage()]);
            }
        }

        return response()->json(['success' => true, 'reference' => 'ENQ-'.$enquiry->id]);
    }
}
