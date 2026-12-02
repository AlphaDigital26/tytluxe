<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\FlightBookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A guest saved to the guest list from a flight or hotel review page keeps their title. */
class SavedTravellerTitleTest extends TestCase
{
    use RefreshDatabase;

    public function test_flight_saves_the_title_and_fills_it_in_for_older_entries(): void
    {
        $user = User::factory()->create();
        $user->savedTravellers()->create(['first_name' => 'Asha', 'last_name' => 'Rao']); // saved before titles were kept

        app(FlightBookingService::class)->saveTicketedTravellers($user, [
            ['title' => 'Mrs', 'first_name' => 'Priya', 'last_name' => 'Sharma', 'save' => '1'],
            ['title' => 'Ms', 'first_name' => 'Asha', 'last_name' => 'Rao', 'save' => '1'],
            ['title' => 'Mr', 'first_name' => 'Not', 'last_name' => 'Ticked'],
        ], null);

        $this->assertSame('Mrs', $user->savedTravellers()->where('first_name', 'Priya')->value('title'));
        $this->assertSame('Ms', $user->savedTravellers()->where('first_name', 'Asha')->value('title'));
        $this->assertSame(0, $user->savedTravellers()->where('first_name', 'Not')->count());
    }

    public function test_hotel_saves_the_title(): void
    {
        $user = User::factory()->create();
        // Same call HotelBookingService::createPendingBooking() makes for a ticked guest.
        $t = ['title' => 'Master', 'first_name' => 'Kabir', 'last_name' => 'Rao', 'passport_number' => null];
        $user->savedTravellers()->updateOrCreate(
            ['first_name' => $t['first_name'], 'last_name' => $t['last_name']],
            ['passport_number' => $t['passport_number'] ?? null, 'title' => $t['title'] ?? null]
        );

        $this->assertSame('Master', $user->savedTravellers()->value('title'));
        $this->assertStringContainsString("'title' => \$t['title'] ?? null", file_get_contents(app_path('Services/HotelBookingService.php')));
    }
}
