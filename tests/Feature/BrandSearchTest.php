<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Every way people type the brand must reach search engines and AI answer engines. */
class BrandSearchTest extends TestCase
{
    use RefreshDatabase;

    private function schemas(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);

        return array_map(fn ($json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR), $m[1]);
    }

    public function test_every_page_describes_the_company_with_all_brand_names(): void
    {
        foreach (['/', '/about', '/contact', '/faqs', '/hotels', '/flights'] as $path) {
            $org = collect($this->schemas($this->get($path)->assertOk()->getContent()))
                ->firstWhere('@id', 'https://tytluxe.in/#organization');

            $this->assertNotNull($org, "$path has no company schema");
            $this->assertSame('Take Your Trip Luxe', $org['name']);
            foreach (['Take Your Trip', 'TYT Luxe', 'TYTLuxe', 'tytluxe', 'tyt luxe'] as $name) {
                $this->assertContains($name, $org['alternateName'], "$path is missing $name");
            }
            $this->assertSame('Surat', $org['address']['addressLocality']);
        }
    }

    public function test_home_names_the_site_and_points_to_the_company(): void
    {
        $html = $this->get('/')->getContent();
        $site = collect($this->schemas($html))->firstWhere('@type', 'WebSite');

        $this->assertSame('Take Your Trip Luxe', $site['name']);
        $this->assertSame('https://tytluxe.in/#organization', $site['publisher']['@id']);
        $this->assertStringContainsString('<title>Take Your Trip Luxe', $html);
    }

    public function test_faqs_answer_who_the_company_is_on_the_page_and_in_schema(): void
    {
        $html = $this->get('/faqs')->getContent();
        $faq = collect($this->schemas($html))->firstWhere('@type', 'FAQPage');
        $questions = array_column($faq['mainEntity'], 'name');

        $this->assertContains('What is Take Your Trip (TYT Luxe)?', $questions);
        $this->assertContains('Are Take Your Trip and TYT Luxe the same company?', $questions);
        $this->assertStringContainsString('Are Take Your Trip and TYT Luxe the same company?', strip_tags($html));
    }

    public function test_llms_txt_lists_the_brand_names(): void
    {
        $this->get('/llms.txt')->assertOk()
            ->assertSee('Also known as: Take Your Trip, TYT Luxe, TYTLuxe, tytluxe', false);
    }
}
