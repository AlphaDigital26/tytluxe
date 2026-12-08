<?php

namespace Tests\Feature;

use App\Filament\Pages\TripJackLiveSwitch;
use App\Models\Admin;
use App\Services\TripJack\TripJackClient;
use App\Services\TripJack\TripJackFlightClient;
use App\Support\TripJackMode;
use App\Support\UatRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Test or live TripJack, switched per product from the admin. */
class TripJackLiveSwitchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.tripjack.env' => 'test',
            'services.tripjack.api_key' => 'test-key',
            'services.tripjack.live.api_key' => 'live-key',
            'services.tripjack.hms_base_url' => 'https://apitest-hms.tripjack.com/hms/v3',
            'services.tripjack.flight.fms_base_url' => 'https://apitest.tripjack.com/fms/v1',
        ]);
    }

    protected function prop(object $client, string $name): mixed
    {
        return (new \ReflectionProperty($client, $name))->getValue($client);
    }

    public function test_only_the_switched_on_product_uses_live_tripjack(): void
    {
        TripJackMode::setSwitch('hotel', true);

        $hotel = app(TripJackClient::class);
        $this->assertSame('live-key', $this->prop($hotel, 'apiKey'));
        $this->assertSame('https://hms-search.tripjack.com/hms/v3', $this->prop($hotel, 'hmsBaseUrl'));

        $flight = app(TripJackFlightClient::class);
        $this->assertSame('test-key', $this->prop($flight, 'apiKey'));
        $this->assertSame('https://apitest.tripjack.com/fms/v1', $this->prop($flight, 'fmsBaseUrl'));
    }

    public function test_nothing_goes_live_without_the_live_key(): void
    {
        config(['services.tripjack.live.api_key' => null]);
        TripJackMode::setSwitch('hotel', true);

        $this->assertFalse(TripJackMode::isLive('hotel'));
        $this->assertSame('test-key', $this->prop(app(TripJackClient::class), 'apiKey'));
    }

    public function test_a_live_product_is_never_recorded_for_uat(): void
    {
        config(['services.tripjack.uat_path' => sys_get_temp_dir().'/tyt-uat-live-'.uniqid()]);
        UatRecorder::start('insurance', 'INSURANCE API TEST CASES/x');
        $this->assertNotNull(UatRecorder::active());

        TripJackMode::setSwitch('insurance', true);
        $this->assertNull(UatRecorder::active());
    }

    public function test_super_admin_switches_a_product_on_from_the_admin(): void
    {
        $admin = Admin::forceCreate(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => bcrypt('x'), 'role' => 'Super Admin', 'status' => 'Active']);
        $this->actingAs($admin, 'admin');

        $this->get(TripJackLiveSwitch::getUrl())->assertOk()->assertSee('Travel Insurance');

        Livewire::test(TripJackLiveSwitch::class)
            ->set('data.hotel', true)
            ->call('save')
            ->assertNotified();

        $this->assertTrue(TripJackMode::isLive('hotel'));
        $this->assertFalse(TripJackMode::isLive('flight'));
    }

    public function test_other_staff_cannot_open_the_switch(): void
    {
        $agent = Admin::forceCreate(['name' => 'Agent', 'email' => 'agent@example.com', 'password' => bcrypt('x'), 'role' => 'Agent', 'status' => 'Active']);

        $this->actingAs($agent, 'admin')->get(TripJackLiveSwitch::getUrl())->assertForbidden();
    }
}
