<?php

namespace Tests\Feature;

use App\Filament\Resources\DestinationRequests\Pages\ListDestinationRequests;
use App\Models\Admin;
use App\Models\DestinationRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** "Don't see your destination? Let us know" in the hotel search dropdown. */
class DestinationRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_can_ask_for_a_place_and_repeats_are_counted(): void
    {
        $this->get(route('hotels'))->assertOk()->assertSee("Don't see your destination?", false)->assertSee('Let us know');

        $this->postJson(route('hotels.destination-request'), ['query' => 'Aerocity'])
            ->assertOk()->assertJson(['ok' => true]);

        $user = User::factory()->create();
        $this->actingAs($user)->postJson(route('hotels.destination-request'), ['query' => '  aerocity '])->assertOk();

        $request = DestinationRequest::sole();
        $this->assertSame('Aerocity', $request->query);
        $this->assertSame(2, $request->times_requested);
        $this->assertSame($user->id, $request->last_user_id);

        // Done, then asked again: back on the team's list.
        $request->update(['handled_at' => now()]);
        $this->postJson(route('hotels.destination-request'), ['query' => 'AEROCITY'])->assertOk();
        $this->assertNull($request->fresh()->handled_at);

        $this->postJson(route('hotels.destination-request'), ['query' => 'x'])->assertUnprocessable();
    }

    public function test_team_sees_the_requests_most_asked_first(): void
    {
        DestinationRequest::record('Aerocity');
        DestinationRequest::record('Aerocity');
        DestinationRequest::record('Lansdowne');

        $admin = Admin::create(['name' => 'Ops', 'email' => 'ops@example.com', 'password' => 'secret-pass', 'role' => 'Operations', 'status' => 'Active']);
        $this->actingAs($admin, 'admin');

        Livewire::test(ListDestinationRequests::class)
            ->assertCanSeeTableRecords(DestinationRequest::orderByDesc('times_requested')->get(), inOrder: true)
            ->callTableAction('done', DestinationRequest::where('query', 'Lansdowne')->first());

        $this->assertNotNull(DestinationRequest::where('query', 'Lansdowne')->first()->handled_at);
    }
}
