<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageSpeedAndAccessibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_closed_cancellation_modal_is_inert_not_aria_hidden(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        // aria-hidden on a container whose buttons can still take focus is an
        // accessibility-tree error; inert hides it and blocks focus together.
        $this->assertMatchesRegularExpression('/id="tytCancellationModalBackdrop"[^>]*\binert\b/', $html);
        $this->assertDoesNotMatchRegularExpression('/id="tytCancellationModalBackdrop"[^>]*aria-hidden/', $html);
        $this->assertStringContainsString('aria-modal="true" aria-labelledby="tytCancelModalTitle"', $html);
    }

    public function test_home_preloads_the_hero_image_per_screen_size(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('Carousel-mobile.webp" media="(max-width: 768px)" fetchpriority="high"', $html);
        $this->assertStringContainsString('Carousel.webp" media="(min-width: 769px)" fetchpriority="high"', $html);
        $this->assertFileExists(public_path('assets/images/Carousel-mobile.webp'));
    }

    public function test_no_render_blocking_third_party_or_tiny_css_requests(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        // Font Awesome is self-hosted (font-display: swap), not from cdnjs.
        $this->assertStringNotContainsString('cdnjs.cloudflare.com', $html);
        $this->assertStringContainsString('assets/vendor/fontawesome/css/all.min.css', $html);
        $this->assertStringNotContainsString('font-display:block', file_get_contents(public_path('assets/vendor/fontawesome/css/all.min.css')));

        // The two small stylesheets are inlined, not separate requests.
        $this->assertStringNotContainsString('assets/css/responsive.css', $html);
        $this->assertStringNotContainsString('partials/mobile-readability.css', $html);

        // Every local stylesheet/script link carries a version, so a year-long cache is safe.
        // Vite files under /build/ already have a content hash in the name.
        preg_match_all('#(?:href|src)="([^"]*/assets/[^"]+\.(?:css|js)[^"]*)"#', $html, $m);
        foreach (array_filter($m[1], fn ($url) => ! str_contains($url, '/build/assets/')) as $url) {
            $this->assertStringContainsString('?v=', $url, "$url has no version for cache busting");
        }
    }
}
