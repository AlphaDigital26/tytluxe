<?php

namespace App\Support;

use App\Models\BlogPost;
use App\Models\Hotel;
use App\Models\Package;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * schema.org JSON-LD for the pages search engines and AI assistants read
 * most: hotels, packages and blog posts, each with breadcrumbs. Only facts
 * the database holds are given; anything missing is left out, never guessed.
 */
class StructuredData
{
    /** <script> tags ready to print in @section('schema'). */
    public static function render(array ...$graphs): HtmlString
    {
        $html = '';
        foreach ($graphs as $graph) {
            $json = json_encode(['@context' => 'https://schema.org'] + self::prune($graph),
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
            $html .= '<script type="application/ld+json">'.$json.'</script>'."\n";
        }

        return new HtmlString($html);
    }

    /** @param array<int, array{0: string, 1: string}> $crumbs [name, url] pairs */
    public static function breadcrumbs(array $crumbs): array
    {
        return [
            '@type' => 'BreadcrumbList',
            'itemListElement' => collect($crumbs)->values()->map(fn ($c, $i) => [
                '@type' => 'ListItem', 'position' => $i + 1, 'name' => $c[0], 'item' => $c[1],
            ])->all(),
        ];
    }

    public static function hotel(Hotel $hotel): array
    {
        $destination = $hotel->destination;

        return [
            '@type' => 'Hotel',
            'name' => $hotel->title,
            'url' => route('hotel.details', $hotel->slug),
            'description' => self::text($hotel->description),
            'image' => $hotel->images->take(6)->map(fn ($img) => self::url($img->path))->filter()->values()->all(),
            'starRating' => $hotel->star_rating ? ['@type' => 'Rating', 'ratingValue' => (int) $hotel->star_rating] : null,
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => $hotel->address,
                'addressLocality' => $destination?->name,
                'addressRegion' => $destination?->state,
                'addressCountry' => $destination?->country,
            ],
            'geo' => $hotel->lat && $hotel->lng ? ['@type' => 'GeoCoordinates', 'latitude' => (float) $hotel->lat, 'longitude' => (float) $hotel->lng] : null,
            'checkinTime' => $hotel->check_in_time,
            'checkoutTime' => $hotel->check_out_time,
            'priceRange' => $hotel->price_from > 0 ? 'From ₹'.number_format((float) $hotel->price_from).' per night' : null,
            'amenityFeature' => $hotel->relationLoaded('amenities')
                ? $hotel->amenities->take(20)->map(fn ($a) => ['@type' => 'LocationFeatureSpecification', 'name' => $a->name, 'value' => true])->all()
                : null,
            // Guest rating from the supplier, only when it rests on real reviews.
            'aggregateRating' => $hotel->rating_score && $hotel->review_count
                ? ['@type' => 'AggregateRating', 'ratingValue' => (float) $hotel->rating_score, 'reviewCount' => (int) $hotel->review_count, 'bestRating' => 5]
                : null,
        ];
    }

    public static function package(Package $package): array
    {
        $url = route('package.details', $package->slug);
        $days = $package->relationLoaded('itineraryDays') ? $package->itineraryDays : collect();

        return [
            '@type' => ['TouristTrip', 'Product'],
            'name' => $package->title,
            'url' => $url,
            'description' => self::text($package->description),
            'image' => self::url($package->hero_image_url),
            'touristType' => $package->tour_type,
            'itinerary' => $days->isNotEmpty() ? [
                '@type' => 'ItemList',
                'itemListElement' => $days->values()->map(fn ($d, $i) => [
                    '@type' => 'ListItem', 'position' => $i + 1, 'name' => $d->title ?? ('Day '.($i + 1)),
                ])->all(),
            ] : null,
            'brand' => ['@type' => 'Organization', 'name' => 'TYT Luxe'],
            'offers' => $package->price_from > 0 ? [
                '@type' => 'Offer',
                'price' => (float) $package->price_from,
                'priceCurrency' => 'INR',
                'url' => $url,
                'availability' => 'https://schema.org/InStock',
            ] : null,
        ];
    }

    public static function blogPost(BlogPost $post): array
    {
        return [
            '@type' => 'BlogPosting',
            'headline' => Str::limit($post->title, 110, ''),
            'url' => route('blog.details', $post->slug),
            'mainEntityOfPage' => route('blog.details', $post->slug),
            'description' => self::text($post->excerpt ?: $post->body, 200),
            'image' => self::url($post->resolved_cover_image),
            'datePublished' => optional($post->published_at ?? $post->created_at)->toIso8601String(),
            'dateModified' => optional($post->updated_at)->toIso8601String(),
            'articleSection' => $post->category?->name,
            'author' => ['@type' => 'Organization', 'name' => 'TYT Luxe', 'url' => url('/')],
            'publisher' => [
                '@type' => 'Organization',
                'name' => 'TYT Luxe',
                'logo' => ['@type' => 'ImageObject', 'url' => asset('assets/images/favicon.png')],
            ],
        ];
    }

    /** Absolute URL for a stored path or an external link. */
    public static function url(?string $path): ?string
    {
        if (! $path) {
            return null;
        }
        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }
        if (Str::startsWith($path, '/')) {
            return url($path);
        }

        return url(Storage::disk('public')->url($path));
    }

    private static function text(?string $html, int $limit = 500): ?string
    {
        $text = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) $html))));

        return $text === '' ? null : Str::limit($text, $limit);
    }

    /** Drop empty values so the output never carries null/blank properties. */
    private static function prune(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $value = self::prune($value);
            }
            if ($value === null || $value === '' || $value === []) {
                unset($data[$key]);
            } else {
                $data[$key] = $value;
            }
        }

        return array_is_list($data) ? array_values($data) : $data;
    }
}
