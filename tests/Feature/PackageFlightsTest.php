<?php

namespace Tests\Feature;

use App\Filament\Resources\Packages\Pages\EditPackage;
use App\Models\Admin;
use App\Models\Package;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** "Your Flights": the flights a package includes. */
class PackageFlightsTest extends TestCase
{
    use RefreshDatabase;

    protected function package(): Package
    {
        return Package::create([
            'title' => 'Bali Escape 5 Nights', 'slug' => 'bali-escape', 'description' => 'Beaches.',
            'region_type' => 'international', 'tour_type' => 'group', 'duration_nights' => 5, 'price_from' => 65000, 'is_active' => true,
        ]);
    }

    public function test_package_page_shows_its_flights_in_trip_order(): void
    {
        $package = $this->package();
        $this->get(route('package.details', $package->slug))->assertOk()
            ->assertDontSee('id="flights"', false);

        $package->flights()->create(['leg' => 'return', 'day_number' => 6, 'from_city' => 'Bali', 'from_code' => 'DPS', 'to_city' => 'New Delhi', 'to_code' => 'DEL', 'arrives_at' => '01:20', 'arrives_next_day' => true, 'sort_order' => 2]);
        $package->flights()->create(['leg' => 'onward', 'day_number' => 1, 'from_city' => 'New Delhi', 'from_code' => 'DEL', 'to_city' => 'Bali', 'to_code' => 'DPS', 'airline' => 'IndiGo', 'flight_number' => '6E 1601', 'departs_at' => '06:10', 'stops' => '1 stop · Kuala Lumpur', 'checkin_bag' => '20 kg', 'sort_order' => 1]);

        $this->get(route('package.details', $package->slug))->assertOk()
            ->assertSee('href="#flights"', false)
            ->assertSee('2 flights included')
            ->assertSeeInOrder(['ONWARD', 'IndiGo · 6E 1601', 'DEL', 'New Delhi', '06:10', '1 stop · Kuala Lumpur', 'Check-in 20 kg', 'RETURN', 'DPS'])
            ->assertSee('01:20<sup>+1</sup>', false)
            ->assertSeeInOrder(['Flights', 'Included']); // in the price box
    }

    public function test_admin_adds_flights_on_the_package_form(): void
    {
        $this->actingAs(Admin::create(['name' => 'Ops', 'email' => 'ops@example.com', 'password' => 'secret-pass', 'role' => 'Operations', 'status' => 'Active']), 'admin');
        $package = $this->package();

        Livewire::test(EditPackage::class, ['record' => $package->getRouteKey()])
            ->set('data.flights', [
                'a' => ['leg' => 'onward', 'from_city' => 'New Delhi', 'from_code' => 'del', 'to_city' => 'Bali', 'to_code' => 'dps', 'departs_at' => '06:10', 'arrives_next_day' => false],
                'b' => ['leg' => 'return', 'from_city' => 'Bali', 'to_city' => 'New Delhi', 'arrives_next_day' => true],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $flights = $package->flights()->get();
        $this->assertSame(['onward', 'return'], $flights->pluck('leg')->all());
        $this->assertSame('DEL', $flights[0]->from_code); // typed in lower case
        $this->assertSame('06:10', $flights[0]->departs_at);
        $this->assertTrue($flights[1]->arrives_next_day);
        $this->assertNull($flights[1]->from_code);
    }

    public function test_a_round_trip_can_return_from_and_to_other_airports(): void
    {
        $package = $this->package();
        $flight = $package->flights()->create([
            'leg' => 'round_trip', 'from_city' => 'New Delhi', 'from_code' => 'DEL', 'to_city' => 'Bali', 'to_code' => 'DPS',
            'return_to_city' => 'Mumbai', 'return_to_code' => 'bom',
        ]);
        $back = $flight->segments()[1];
        $this->assertSame(['DPS', 'Bali', 'BOM', 'Mumbai'], [$back['from'], $back['fromCity'], $back['to'], $back['toCity']]); // from: still reversed

        $flight->update(['return_from_city' => 'Jakarta', 'return_from_code' => 'CGK']);
        $this->assertSame(['CGK', 'BOM'], [$flight->segments()[1]['from'], $flight->segments()[1]['to']]);

        $this->get(route('package.details', $package->slug))->assertOk()->assertSeeInOrder(['DEL', 'DPS', 'CGK', 'Jakarta', 'BOM', 'Mumbai']);
    }

    public function test_a_round_trip_shows_both_directions_on_the_page_and_in_the_pdf(): void
    {
        $package = $this->package();
        $package->flights()->create([
            'leg' => 'round_trip', 'from_city' => 'New Delhi', 'from_code' => 'DEL', 'to_city' => 'Bali', 'to_code' => 'DPS', 'airline' => 'IndiGo',
            'day_number' => 1, 'flight_number' => '6E 1601', 'departs_at' => '06:10', 'arrives_at' => '17:35',
            'return_day_number' => 6, 'return_flight_number' => '6E 1602', 'return_departs_at' => '18:45', 'return_arrives_at' => '01:20', 'return_arrives_next_day' => true,
            'checkin_bag' => '20 kg',
        ]);
        $order = ['ROUND TRIP', 'DEL', '06:10', 'Day 1 · 6E 1601', 'DPS', '17:35', 'DPS', '18:45', 'Day 6 · 6E 1602', 'DEL', '01:20'];

        $this->get(route('package.details', $package->slug))->assertOk()->assertSeeInOrder($order);

        $pdf = view('pdf.sample-itinerary', ['package' => $package->fresh()])->render();
        $this->assertStringContainsString('Your Flights', $pdf);
        $this->assertMatchesRegularExpression('/'.implode('.*', array_map(fn ($s) => preg_quote($s, '/'), ['Round trip', 'DEL', '06:10', 'Day 1', '6E 1601', 'DPS', 'DPS', '18:45', 'Day 6', '6E 1602', 'DEL', '01:20', 'Check-in bag 20 kg'])).'/s', $pdf);
    }

    public function test_no_flights_section_in_the_pdf_without_flights_and_a_changed_flight_refreshes_the_saved_pdf(): void
    {
        $package = $this->package();
        $this->assertStringNotContainsString('Your Flights', view('pdf.sample-itinerary', ['package' => $package])->render());

        $package->forceFill(['updated_at' => now()->subDay()])->saveQuietly();
        $before = $package->fresh()->updated_at;
        $package->flights()->create(['from_city' => 'New Delhi', 'to_city' => 'Bali']);
        $this->assertTrue($package->fresh()->updated_at->gt($before)); // the saved PDF is older than the package now
    }

    public function test_from_and_to_are_required(): void
    {
        $this->actingAs(Admin::create(['name' => 'Ops', 'email' => 'ops@example.com', 'password' => 'secret-pass', 'role' => 'Operations', 'status' => 'Active']), 'admin');
        $package = $this->package();

        Livewire::test(EditPackage::class, ['record' => $package->getRouteKey()])
            ->set('data.flights', ['a' => ['leg' => 'onward', 'from_city' => '', 'to_city' => 'Bali']])
            ->call('save')
            ->assertHasFormErrors(['flights.a.from_city' => 'required']);
    }
}
