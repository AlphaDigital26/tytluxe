<?php

namespace App\Filament\Resources\Bookings;

use App\Filament\Resources\FlightBookings\Tables\FlightBookingsTable;
use App\Models\Booking;
use Illuminate\Database\Eloquent\Builder;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The "Money" box of each confirmed hotel or flight booking as an Excel
 * sheet, for accounting: one row per booking, with a totals row at the
 * bottom. Unpaid, failed, cancelled and refunded bookings are left out.
 */
class HotelMoneyExport
{
    public const MONEY_HEADINGS = [
        'Guest paid', 'Hotel cost (TripJack wallet)', 'Discount given', 'Your earning (after discount)', 'GST rate on earning',
        'GST on your earning', 'Management fee', 'GST on management fee', 'Online payment charge',
    ];

    /** Excel number format for rupee amounts. */
    public const RUPEES = '"₹" #,##0.00';

    /** Column (0-based) of the GST rate: a percentage, never added up. */
    public const GST_RATE_COLUMN = 14;

    /** @return array<int, string> */
    public static function headings(string $kind): array
    {
        $info = $kind === 'flight'
            ? ['Booking No.', 'Booked on', 'Passenger', 'Phone', 'Email', 'Journey', 'Trip type', 'Travel date', 'Return date', 'Airline PNR']
            : ['Booking No.', 'Booked on', 'Guest', 'Phone', 'Email', 'Hotel', 'Room', 'Check-in', 'Check-out', 'Hotel confirmation no.'];
        $money = self::MONEY_HEADINGS;
        if ($kind === 'flight') {
            $money[1] = 'Airline ticket cost (TripJack wallet)';
        }

        return [...$info, ...$money, 'TripJack booking ID'];
    }

    /** Columns (0-based) that hold money and are summed in the totals row. */
    public static function moneyColumns(): array
    {
        return array_values(array_diff(range(10, 10 + count(self::MONEY_HEADINGS) - 1), [self::GST_RATE_COLUMN]));
    }

    public static function row(Booking $b, string $kind): array
    {
        $date = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d-m-Y') : '';
        $paid = (float) $b->payments->whereIn('status', Booking::PAID_PAYMENT_STATUSES)->sum('amount');
        // A discount comes out of our earning and its GST together (Booking::earningAfterPromo),
        // so both are shown after it; the rate is the booking's own (hotels 5% or 18%).
        $margin = (float) $b->margin_amount;
        $gst = (float) $b->gst_on_margin;
        $earning = $b->earningAfterPromo();
        $kept = $margin > 0 ? $earning / $margin : 1.0;

        $info = $kind === 'flight'
            ? [FlightBookingsTable::journey($b), FlightBookingsTable::tripLabel($b), $date($b->flight_departure_date), $date($b->flight_return_date),
                collect($b->tripjack_flight_pnr ?? [])->unique()->implode(', ')]
            : [(string) ($b->hotel?->title ?? ''), (string) $b->room_name, $date($b->check_in), $date($b->check_out), (string) $b->hotel_confirmation_number];

        return [
            (string) $b->reference,
            $b->created_at?->format('d-m-Y H:i') ?? '',
            (string) $b->lead_guest_name,
            (string) $b->guest_phone,
            (string) $b->guest_email,
            ...$info,
            round($paid > 0 ? $paid : (float) $b->total_amount, 2),
            round((float) $b->tripjack_total_price, 2),
            round((float) $b->discount_amount, 2),
            $earning,
            $margin > 0 ? (int) round($gst / $margin * 100) : '',
            round($gst * $kept, 2),
            round((float) $b->management_fee, 2),
            round((float) $b->management_fee_gst, 2),
            round((float) $b->razorpay_recovery, 2),
            (string) $b->tripjack_booking_id,
        ];
    }

    /** Money columns as 1,234.56; the GST rate and text cells as they are. */
    private static function styledRow(array $values, Style $money, ?Style $plain = null, ?Style $percent = null): Row
    {
        $cells = [];
        foreach ($values as $i => $v) {
            $style = $i === self::GST_RATE_COLUMN && is_int($v) ? $percent
                : ((is_float($v) || is_int($v)) ? $money : $plain);
            $cells[] = \OpenSpout\Common\Entity\Cell::fromValue($v, $style);
        }

        return new Row($cells);
    }

    /** Only successful bookings: confirmed, not cancelled or refunded. */
    public static function confirmedOnly(Builder $query): Builder
    {
        return $query->where('status', 'confirmed');
    }

    /**
     * The list page's "Download money breakup (Excel)" button: asks for a
     * month (or the whole year) and a year, by the date each booking was made.
     *
     * @param  \Closure(): Builder  $query  the list's current query (tab, filters, search)
     */
    public static function action(string $kind, \Closure $query): \Filament\Actions\Action
    {
        $months = [0 => 'Whole year'] + collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => \Illuminate\Support\Carbon::create(2000, $m, 1)->format('F')])->all();
        $oldest = Booking::where('vertical', $kind)->min('created_at');
        $first = $oldest ? \Illuminate\Support\Carbon::parse($oldest)->year : now()->year;
        $years = collect(range(now()->year, min($first, now()->year)))->mapWithKeys(fn ($y) => [$y => (string) $y])->all();

        return \Filament\Actions\Action::make('download_money')
            ->label('Download money breakup (Excel)')
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->modalHeading('Download money breakup')
            ->modalDescription('Confirmed bookings made in the month you pick, with the list\'s current filters and search. Cancelled, refunded and unpaid bookings are left out.')
            ->modalSubmitActionLabel('Download Excel')
            ->modalWidth('md')
            ->schema([
                \Filament\Forms\Components\Select::make('month')->label('Month')->options($months)->default(now()->month)->required()->native(false),
                \Filament\Forms\Components\Select::make('year')->label('Year')->options($years)->default(now()->year)->required()->native(false),
            ])
            ->action(fn (array $data) => self::download($query(), $kind, (int) $data['year'], (int) $data['month']));
    }

    public static function download(Builder $query, string $kind = 'hotel', ?int $year = null, int $month = 0): StreamedResponse
    {
        $period = $year ? ($month ? sprintf('%d-%02d', $year, $month) : (string) $year) : now()->format('Y-m-d');
        $file = ($kind === 'flight' ? 'flight' : 'hotel').'-bookings-money-'.$period.'.xlsx';
        if ($year) {
            $query->whereYear('created_at', $year)->when($month, fn ($q) => $q->whereMonth('created_at', $month));
        }
        $query = self::confirmedOnly($query);

        return response()->streamDownload(function () use ($query, $kind) {
            // Wide enough to read every column without dragging it open.
            $options = new \OpenSpout\Writer\XLSX\Options;
            foreach ([14, 17, 22, 14, 28, 34, 24, 12, 12, 22] as $i => $w) {
                $options->setColumnWidth($w, $i + 1);
            }
            $options->setColumnWidthForRange(16, 11, 19);
            $options->setColumnWidth(18, 20);
            $writer = new Writer($options);
            $writer->openToFile('php://output');
            $bold = (new Style)->setFontBold();
            // Rupees as ₹ 1,234.56 and the GST rate as 5%: still numbers, so Excel can add them up.
            $money = (new Style)->setFormat(self::RUPEES);
            $boldMoney = (new Style)->setFontBold()->setFormat(self::RUPEES);
            $percent = (new Style)->setFormat('0"%"');
            $headings = self::headings($kind);
            $writer->addRow(Row::fromValues($headings, $bold));

            $totals = array_fill_keys(self::moneyColumns(), 0.0);
            $count = 0;
            $query->with($kind === 'flight' ? ['payments'] : ['payments', 'hotel'])->chunk(200, function ($bookings) use ($writer, $kind, $money, $percent, &$totals, &$count) {
                foreach ($bookings as $b) {
                    $row = self::row($b, $kind);
                    foreach (array_keys($totals) as $i) {
                        $totals[$i] += $row[$i];
                    }
                    $count++;
                    $writer->addRow(self::styledRow($row, $money, null, $percent));
                }
            });

            $last = array_fill(0, count($headings), '');
            $last[0] = 'TOTAL ('.$count.' confirmed bookings)';
            foreach ($totals as $i => $sum) {
                $last[$i] = round($sum, 2);
            }
            $writer->addRow(self::styledRow($last, $boldMoney, $bold));
            $writer->close();
        }, $file, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
