<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\BlogPost;
use App\Models\Destination;
use App\Models\Hotel;
use App\Models\Package;
use App\Support\StructuredData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StructuredDataAndAdminMfaTest extends TestCase
{
    use RefreshDatabase;

    private function jsonLd(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);

        return array_map(fn ($j) => json_decode($j, true, flags: JSON_THROW_ON_ERROR), $m[1]);
    }

    public function test_hotel_schema_uses_real_fields_and_leaves_out_missing_ones(): void
    {
        $dest = Destination::factory()->create(['name' => 'Goa', 'country' => 'India']);
        $hotel = Hotel::factory()->create([
            'title' => 'Taj Exotica', 'slug' => 'taj-exotica', 'destination_id' => $dest->id,
            'star_rating' => 5, 'rating_score' => null, 'review_count' => 0, 'lat' => null, 'lng' => null,
            'description' => '<p>Beach <b>resort</b></p>',
        ])->load('images', 'destination', 'amenities');

        $data = StructuredData::hotel($hotel);
        [$graph] = $this->jsonLd((string) StructuredData::render($data));

        $this->assertSame('Hotel', $graph['@type']);
        $this->assertSame('Taj Exotica', $graph['name']);
        $this->assertSame('Beach resort', $graph['description']);
        $this->assertSame('Goa', $graph['address']['addressLocality']);
        $this->assertArrayNotHasKey('aggregateRating', $graph); // no reviews → no made-up rating
        $this->assertArrayNotHasKey('geo', $graph);
    }

    public function test_script_closing_tags_in_data_cannot_break_out_of_the_json(): void
    {
        $html = (string) StructuredData::render(['@type' => 'Thing', 'name' => '</script><script>alert(1)</script>']);

        $this->assertSame(1, substr_count($html, '</script>'));
    }

    public function test_package_and_blog_pages_carry_schema_and_breadcrumbs(): void
    {
        $package = Package::factory()->create(['description' => 'Trip.', 'title' => 'Bali Escape', 'slug' => 'bali-escape', 'is_active' => true, 'price_from' => 55000]);
        $types = array_column($this->jsonLd($this->get(route('package.details', $package->slug))->assertOk()->getContent()), '@type');
        $this->assertContains(['TouristTrip', 'Product'], $types);
        $this->assertContains('BreadcrumbList', $types);

        DB::table('blog_posts')->insert(['title' => 'Monsoon in Kerala', 'slug' => 'monsoon-kerala', 'body' => '<p>Rain.</p>', 'is_active' => true, 'published_at' => now()->subDay(), 'created_at' => now(), 'updated_at' => now()]);
        $page = $this->get(route('blog.details', 'monsoon-kerala'))->assertOk();
        $graphs = $this->jsonLd($page->getContent());
        $this->assertSame('Monsoon in Kerala', collect($graphs)->firstWhere('@type', 'BlogPosting')['headline']);
        $page->assertSee('<meta property="og:type"        content="article">', false);
    }

    public function test_llms_txt_lists_the_business_and_live_content(): void
    {
        Package::factory()->create(['description' => 'Trip.', 'title' => 'Bali Escape', 'slug' => 'bali-escape', 'is_active' => true]);
        Package::factory()->create(['description' => 'Trip.', 'title' => 'Hidden Trip', 'slug' => 'hidden-trip', 'is_active' => false]);

        $this->get('/llms.txt')->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('# '.config('company.legal_name'), false)
            ->assertSee(route('package.details', 'bali-escape'), false)
            ->assertDontSee('hidden-trip');
    }

    public function test_admin_two_step_login_secret_is_stored_encrypted(): void
    {
        $admin = Admin::forceCreate(['name' => 'A', 'email' => 'a@example.com', 'password' => bcrypt('Right-pass-1'), 'role' => 'Super Admin', 'status' => 'Active']);
        $admin->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
        $admin->saveAppAuthenticationRecoveryCodes(['code-1']);

        $raw = DB::table('admins')->where('id', $admin->id)->first();
        $this->assertNotSame('JBSWY3DPEHPK3PXP', $raw->app_authentication_secret);
        $this->assertSame('JBSWY3DPEHPK3PXP', $admin->fresh()->getAppAuthenticationSecret());
        $this->assertTrue(filament()->getPanel('admin')->hasMultiFactorAuthentication());
    }
}
