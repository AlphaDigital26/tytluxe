<?php

namespace Tests\Feature;

use App\Filament\Resources\Bookings\HotelMoneyExport;
use App\Filament\Resources\Bookings\Pages\ListBookings;
use App\Models\Admin;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

/** Hotel bookings: the "Money" box of each booking downloads as Excel for accounting. */
class HotelMoneyExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = Admin::forceCreate(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => bcrypt('x'), 'role' => 'Super Admin', 'status' => 'Active']);
        $this->actingAs($admin, 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function booking(string $ref, float $paid, string $status = 'confirmed', string $vertical = 'hotel'): Booking
    {
        $b = Booking::forceCreate([
            'reference' => $ref, 'user_id' => User::factory()->create()->id, 'vertical' => $vertical, 'status' => $status,
            'guest_email' => 'g@example.com', 'guest_phone' => '9163168330', 'lead_guest_name' => 'Vedant Bhuwania',
            'check_in' => '2026-12-30', 'check_out' => '2026-12-31', 'pax_adults' => 5, 'pax_children' => 0, 'pax_infants' => 0,
            'base_amount' => 4524.47, 'total_amount' => $paid, 'tripjack_total_price' => 4524.47,
            'margin_amount' => 452.45, 'gst_on_margin' => 22.62, 'razorpay_recovery' => 120.84, 'currency' => 'INR',
        ]);
        Payment::create(['booking_id' => $b->id, 'razorpay_order_id' => 'o'.$ref, 'razorpay_payment_id' => 'p'.$ref,
            'amount' => $paid, 'currency' => 'INR', 'status' => 'captured', 'purpose' => 'booking']);

        return $b;
    }

    protected function readSheet(string $xlsx): array
    {
        $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        file_put_contents($path, $xlsx);
        $reader = new Reader;
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();

        return $rows;
    }

    protected function sheet(string $kind): array
    {
        $response = HotelMoneyExport::download(Booking::query()->where('vertical', $kind)->orderBy('id'), $kind);
        ob_start();
        $response->sendContent();

        return $this->readSheet(ob_get_clean());
    }

    public function test_money_breakup_has_only_confirmed_bookings_and_a_totals_row(): void
    {
        $this->booking('TYTA', 5120.38);
        $this->booking('TYTB', 5120.38);
        $this->booking('TYTX', 9999, 'cancelled');
        $this->booking('TYTY', 9999, 'pending_payment');

        $rows = $this->sheet('hotel');

        $this->assertSame(HotelMoneyExport::headings('hotel'), $rows[0]);
        $this->assertCount(4, $rows); // heading, 2 confirmed, total
        $this->assertSame(['TYTA', 'TYTB'], [$rows[1][0], $rows[2][0]]);
        $this->assertEquals(5120.38, $rows[1][10]);   // Guest paid
        $this->assertEquals(4524.47, $rows[1][11]);   // Hotel cost
        $this->assertEquals(452.45, $rows[1][13]);    // Your earning
        $this->assertEquals(5, $rows[1][14]);         // GST rate %
        $this->assertEquals(22.62, $rows[1][15]);     // GST
        $this->assertEquals(120.84, $rows[1][18]);    // Online payment charge
        $this->assertSame('', $rows[3][14]);          // the rate is not added up
        $this->assertSame('TOTAL (2 confirmed bookings)', $rows[3][0]);
        $this->assertEquals(10240.76, $rows[3][10]);
    }

    public function test_a_discount_lowers_earning_and_its_gst_in_one_column_each(): void
    {
        $b = $this->booking('TYTD', 5020.38);
        $b->forceFill(['margin_amount' => 5061.77, 'gst_on_margin' => 911.12, 'discount_amount' => 100])->save();

        $rows = $this->sheet('hotel');

        $this->assertNotContains('Your earning after discount', $rows[0]);
        $this->assertEquals(100, $rows[1][12]);
        $this->assertEquals($b->fresh()->earningAfterPromo(), $rows[1][13]);
        $this->assertEquals(18, $rows[1][14]);
        $this->assertEqualsWithDelta(911.12 * $b->fresh()->earningAfterPromo() / 5061.77, $rows[1][15], 0.01);
    }

    public function test_only_the_chosen_month_is_downloaded(): void
    {
        $this->booking('TYTNOW', 5120.38);
        $old = $this->booking('TYTOLD', 7000);
        $old->forceFill(['created_at' => now()->subYear()])->save();

        $response = HotelMoneyExport::download(Booking::query()->where('vertical', 'hotel'), 'hotel', now()->year, now()->month);
        ob_start();
        $response->sendContent();
        $rows = $this->readSheet(ob_get_clean());

        $this->assertSame(['TYTNOW'], array_column(array_slice($rows, 1, -1), 0));
    }

    public function test_flight_money_breakup_has_only_confirmed_flights(): void
    {
        $this->booking('TYTF', 7000, 'confirmed', 'flight');
        $this->booking('TYTR', 7000, 'refunded', 'flight');
        $this->booking('TYTH', 5120.38); // a hotel, not on the flight sheet

        $rows = $this->sheet('flight');

        $this->assertSame('Airline ticket cost (TripJack wallet)', $rows[0][11]);
        $this->assertCount(3, $rows);
        $this->assertSame('TYTF', $rows[1][0]);
        $this->assertSame('TOTAL (1 confirmed bookings)', $rows[2][0]);
    }

    public function test_the_flight_list_page_button_downloads_the_file(): void
    {
        $this->booking('TYTF', 7000, 'confirmed', 'flight');

        Livewire::test(\App\Filament\Resources\FlightBookings\Pages\ListFlightBookings::class)
            ->callAction('download_money', ['month' => 0, 'year' => now()->year])
            ->assertFileDownloaded('flight-bookings-money-'.now()->format('Y').'.xlsx');
    }

    public function test_the_list_page_button_downloads_the_file(): void
    {
        $this->booking('TYTA', 5120.38);

        Livewire::test(ListBookings::class)
            ->callAction('download_money', ['month' => now()->month, 'year' => now()->year])
            ->assertFileDownloaded('hotel-bookings-money-'.now()->format('Y-m').'.xlsx');
    }
}
