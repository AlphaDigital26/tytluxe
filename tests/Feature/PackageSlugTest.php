<?php

namespace Tests\Feature;

use App\Models\Package;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A package's web address is always one that opens, whatever staff typed. */
class PackageSlugTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_title_typed_as_the_web_address_becomes_a_working_slug(): void
    {
        $package = Package::create([
            'title' => 'Thailand Escape — Where Paradise Meets Luxury 4N/5D',
            'slug' => 'Thailand Escape — Where Paradise Meets Luxury 4N/5D',
            'description' => 'Beaches.', 'tour_type' => 'group', 'duration_nights' => 4, 'price_from' => 45000, 'is_active' => true,
        ]);

        $this->assertSame('thailand-escape-where-paradise-meets-luxury-4n5d', $package->slug);
        $this->get(route('package.details', $package->slug))->assertOk()->assertSee('Thailand Escape');
    }

    public function test_existing_broken_addresses_are_tidied_and_kept_unique(): void
    {
        $good = Package::create(['title' => 'Bali', 'slug' => 'bali-4n-5d', 'description' => 'x', 'tour_type' => 'group', 'duration_nights' => 4, 'price_from' => 1, 'is_active' => true]);
        $bad = Package::create(['title' => 'Bali', 'slug' => 'tmp', 'description' => 'x', 'tour_type' => 'group', 'duration_nights' => 4, 'price_from' => 1, 'is_active' => true]);
        \DB::table('packages')->where('id', $bad->id)->update(['slug' => 'Bali 4N/5D']); // as saved before the fix

        (require database_path('migrations/2026_12_05_130000_tidy_package_slugs.php'))->up();

        $this->assertSame('bali-4n-5d', $good->fresh()->slug);
        $this->assertSame('bali-4n5d', $bad->fresh()->slug);
    }
}
