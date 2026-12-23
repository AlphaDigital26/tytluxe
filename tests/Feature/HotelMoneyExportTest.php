<?php

namespace Tests\Feature;

use App\Filament\Resources\Bookings\HotelMoneyExport;
use App\Filament\Resources\Bookings\Pages\ListBookings;
use App\Filament\Resources\FlightBookings\Pages\ListFlightBookings;
use App\Models\Admin;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

/**
 * Hotel and flight bookings download as an Excel file for the accountant:
 * a Summary (GST by rate, B2B apart), the confirmed bookings, and the paid
 * bookings cancelled in the period.
 */
class HotelMoneyExportTest extends TestCase
{
    use RefreshDatabase;

    // Confirmed bookings tab, 0-based.
    private const GSTIN = 6, PAID = 12, COST = 13, DISCOUNT = 14, EARNING = 15, RATE = 16, GST = 17,
        FEE = 18, FEE_RATE = 19, FEE_GST = 20, PAY_CHARGE = 21, RZP = 22;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = Admin::forceCreate(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => bcrypt('x'), 'role' => 'Super Admin', 'status' => 'Active']);
        $this->actingAs($admin, 'admin');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function booking(string $ref, float $paid, string $status = 'confirmed', string $vertical = 'hotel', array $extra = []): Booking
    {
        $b = Booking::forceCreate(array_merge([
            'reference' => $ref, 'user_id' => User::factory()->create()->id, 'vertical' => $vertical, 'status' => $status,
            'guest_email' => 'g@example.com', 'guest_phone' => '9163168330', 'lead_guest_name' => 'Vedant Bhuwania',
            'check_in' => '2026-12-30', 'check_out' => '2026-12-31', 'pax_adults' => 5, 'pax_children' => 0, 'pax_infants' => 0,
            'base_amount' => 4524.47, 'total_amount' => $paid, 'tripjack_total_price' => 4524.47,
            'margin_amount' => 452.45, 'gst_on_margin' => 22.62, 'razorpay_recovery' => 120.84, 'currency' => 'INR',
        ], $extra));
        Payment::create(['booking_id' => $b->id, 'razorpay_order_id' => 'o'.$ref, 'razorpay_payment_id' => 'pay_'.$ref,
            'amount' => $paid, 'currency' => 'INR', 'status' => 'captured', 'purpose' => 'booking']);

        return $b;
    }

    /** @return array<string, array<int, array>> rows of each tab, by tab name */
    protected function workbook(string $kind = 'hotel', ?int $year = null, int $month = 0): array
    {
        $response = HotelMoneyExport::download(Booking::query()->where('vertical', $kind)->orderBy('id'), $kind, $year, $month);
        ob_start();
        $response->sendContent();
        $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        file_put_contents($path, ob_get_clean());

        $reader = new Reader;
        $reader->open($path);
        $tabs = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $tabs[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();

        return $tabs;
    }

    /** The Summary row whose first cell is $label. */
    protected function summaryRow(array $tabs, string $label): array
    {
        foreach ($tabs['Summary'] as $row) {
            if (($row[0] ?? null) === $label) {
                return $row;
            }
        }
        $this->fail("No summary row \"$label\"");
    }

    public function test_three_tabs_in_order(): void
    {
        $this->booking('TYTA', 5120.38);

        $this->assertSame(['Summary', 'Confirmed bookings', 'Cancelled & refunded'], array_keys($this->workbook()));
    }

    public function test_confirmed_tab_has_only_confirmed_bookings_and_a_totals_row(): void
    {
        $this->booking('TYTA', 5120.38);
        $this->booking('TYTB', 5120.38);
        $this->booking('TYTX', 9999, 'cancelled');
        $this->booking('TYTY', 9999, 'pending_payment');

        $rows = $this->workbook()['Confirmed bookings'];

        $this->assertSame(HotelMoneyExport::headings('hotel'), $rows[0]);
        $this->assertCount(4, $rows); // heading, 2 confirmed, total
        $this->assertSame(['TYTA', 'TYTB'], [$rows[1][0], $rows[2][0]]);
        $this->assertMatchesRegularExpression('~^TYT/HTL/\d{4}-\d{2}/\d+$~', $rows[1][1]); // GST invoice no., given when paid
        $this->assertEquals(5120.38, $rows[1][self::PAID]);
        $this->assertEquals(4524.47, $rows[1][self::COST]);
        $this->assertEquals(452.45, $rows[1][self::EARNING]);
        $this->assertEquals(5, $rows[1][self::RATE]);
        $this->assertEquals(22.62, $rows[1][self::GST]);
        $this->assertEquals(120.84, $rows[1][self::PAY_CHARGE]);
        $this->assertSame('pay_TYTA', $rows[1][self::RZP]);
        $this->assertSame('TOTAL (2 confirmed bookings)', $rows[3][0]);
        $this->assertEquals(10240.76, $rows[3][self::PAID]);
        $this->assertSame('', $rows[3][self::RATE]); // rates are not added up
    }

    public function test_customer_gst_number_and_management_fee_rate(): void
    {
        $this->booking('TYTG', 6000, extra: [
            'tripjack_gst_info' => ['gstNumber' => '24ABCDE1234F1Z5', 'registeredName' => 'Acme Pvt Ltd'],
            'management_fee' => 200, 'management_fee_gst' => 36,
        ]);

        $row = $this->workbook()['Confirmed bookings'][1];

        $this->assertSame('24ABCDE1234F1Z5', $row[self::GSTIN]);
        $this->assertEquals(200, $row[self::FEE]);
        $this->assertEquals(18, $row[self::FEE_RATE]);
        $this->assertEquals(36, $row[self::FEE_GST]);
    }

    public function test_a_discount_lowers_earning_and_its_gst(): void
    {
        $b = $this->booking('TYTD', 5020.38, extra: ['margin_amount' => 5061.77, 'gst_on_margin' => 911.12, 'discount_amount' => 100]);

        $row = $this->workbook()['Confirmed bookings'][1];

        $this->assertEquals(100, $row[self::DISCOUNT]);
        $this->assertEquals($b->earningAfterPromo(), $row[self::EARNING]);
        $this->assertEquals(18, $row[self::RATE]);
        $this->assertEqualsWithDelta(911.12 * $b->earningAfterPromo() / 5061.77, $row[self::GST], 0.01);
    }

    public function test_summary_gives_gst_by_rate_with_b2b_apart(): void
    {
        $this->booking('TYT5A', 5120.38);                                                        // 5%: 452.45 + 22.62
        $this->booking('TYT5B', 5120.38, extra: ['tripjack_gst_info' => ['gstNumber' => '24ABCDE1234F1Z5']]); // 5%, B2B
        $this->booking('TYT18', 9000, extra: ['margin_amount' => 1000, 'gst_on_margin' => 180]); // 18%

        $tabs = $this->workbook();

        $five = $this->summaryRow($tabs, 'Your earning @ 5%');
        $this->assertEquals(2, $five[1]);
        $this->assertEquals(904.90, $five[2]);
        $this->assertEquals(45.24, $five[3]);
        $this->assertEquals(452.45, $five[4]); // B2B taxable
        $this->assertEquals(22.62, $five[5]);  // B2B GST
        $eighteen = $this->summaryRow($tabs, 'Your earning @ 18%');
        $this->assertEquals([1, 1000, 180], [$eighteen[1], $eighteen[2], $eighteen[3]]);
        $this->assertEquals(225.24, $this->summaryRow($tabs, 'Total')[3]);
        $this->assertEquals(19240.76, $this->summaryRow($tabs, 'Guest paid (total collected)')[2]);
    }

    public function test_cancelled_tab_lists_paid_bookings_cancelled_in_the_month(): void
    {
        $this->booking('TYTOK', 5120.38);
        $c = $this->booking('TYTCAN', 7000, 'refunded', extra: ['cancellation_requested_at' => now()]);
        $c->payments()->update(['refund_amount' => 6500, 'status' => 'partially_refunded']);
        $this->booking('TYTOLD', 7000, 'cancelled', extra: ['cancellation_requested_at' => now()->subYear()]);

        $tabs = $this->workbook('hotel', now()->year, now()->month);
        $rows = $tabs['Cancelled & refunded'];

        $this->assertCount(3, $rows); // heading, 1 cancelled this month, total
        $this->assertSame('TYTCAN', $rows[1][0]);
        $this->assertSame('Refunded', $rows[1][4]);
        $this->assertEquals([7000, 6500, 500], [$rows[1][10], $rows[1][11], $rows[1][12]]);
        $this->assertEquals(6500, $this->summaryRow($tabs, 'Refunded to guests')[2]);
    }

    public function test_only_the_chosen_month_is_downloaded(): void
    {
        $this->booking('TYTNOW', 5120.38);
        $this->booking('TYTOLD', 7000)->forceFill(['created_at' => now()->subYear()])->save();

        $rows = $this->workbook('hotel', now()->year, now()->month)['Confirmed bookings'];

        $this->assertSame(['TYTNOW'], array_column(array_slice($rows, 1, -1), 0));
    }

    public function test_flight_file_has_only_confirmed_flights(): void
    {
        $this->booking('TYTF', 7000, 'confirmed', 'flight');
        $this->booking('TYTR', 7000, 'refunded', 'flight');
        $this->booking('TYTH', 5120.38); // a hotel, not in the flight file

        $rows = $this->workbook('flight')['Confirmed bookings'];

        $this->assertSame('Airline ticket cost (TripJack wallet)', $rows[0][self::COST]);
        $this->assertCount(3, $rows);
        $this->assertSame('TYTF', $rows[1][0]);
    }

    public function test_the_list_page_buttons_download_the_file(): void
    {
        $this->booking('TYTA', 5120.38);
        $this->booking('TYTF', 7000, 'confirmed', 'flight');

        Livewire::test(ListBookings::class)
            ->callAction('download_money', ['month' => now()->month, 'year' => now()->year])
            ->assertFileDownloaded('hotel-bookings-money-'.now()->format('Y-m').'.xlsx');
        Livewire::test(ListFlightBookings::class)
            ->callAction('download_money', ['month' => 0, 'year' => now()->year])
            ->assertFileDownloaded('flight-bookings-money-'.now()->format('Y').'.xlsx');
    }
}
