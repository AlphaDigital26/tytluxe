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

    protected function booking(string $ref, float $paid): Booking
    {
        $b = Booking::forceCreate([
            'reference' => $ref, 'user_id' => User::factory()->create()->id, 'vertical' => 'hotel', 'status' => 'confirmed',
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

    public function test_money_breakup_downloads_with_a_totals_row(): void
    {
        $this->booking('TYTA', 5120.38);
        $this->booking('TYTB', 5120.38);

        $response = HotelMoneyExport::download(Booking::query()->where('vertical', 'hotel')->orderBy('id'));
        ob_start();
        $response->sendContent();
        $rows = $this->readSheet(ob_get_clean());

        $this->assertSame(HotelMoneyExport::HEADINGS, $rows[0]);
        $this->assertSame('TYTA', $rows[1][0]);
        $this->assertEquals(5120.38, $rows[1][10]);   // Guest paid
        $this->assertEquals(4524.47, $rows[1][12]);   // Hotel cost
        $this->assertEquals(452.45, $rows[1][13]);    // Your earning
        $this->assertEquals(22.62, $rows[1][14]);     // GST
        $this->assertEquals(120.84, $rows[1][17]);    // Online payment charge
        $this->assertSame('TOTAL (2 bookings)', $rows[3][0]);
        $this->assertEquals(10240.76, $rows[3][10]);
    }

    public function test_the_list_page_button_downloads_the_file(): void
    {
        $this->booking('TYTA', 5120.38);

        Livewire::test(ListBookings::class)
            ->callAction('download_money')
            ->assertFileDownloaded('hotel-bookings-money-'.now()->format('Y-m-d').'.xlsx');
    }
}
