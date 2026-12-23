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
        'Guest paid', 'Hotel cost (TripJack wallet)', 'Discount given', 'Your earning (after discount)', 'GST rate on earning (%)',
        'GST on your earning', 'Management fee', 'GST on management fee', 'Online payment charge',
    ];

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
    private static function styledRow(array $values, Style $money, ?Style $plain = null): Row
    {
        $cells = [];
        foreach ($values as $i => $v) {
            $isMoney = is_float($v) || (is_int($v) && $i !== self::GST_RATE_COLUMN);
            $cells[] = \OpenSpout\Common\Entity\Cell::fromValue($v, $isMoney ? $money : $plain);
        }

        return new Row($cells);
    }

    /** Only successful bookings: confirmed, not cancelled or refunded. */
    public static function confirmedOnly(Builder $query): Builder
    {
        return $query->where('status', 'confirmed');
    }

    public static function download(Builder $query, string $kind = 'hotel'): StreamedResponse
    {
        $file = ($kind === 'flight' ? 'flight' : 'hotel').'-bookings-money-'.now()->format('Y-m-d').'.xlsx';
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
            $money = (new Style)->setFormat('#,##0.00');
            $boldMoney = (new Style)->setFontBold()->setFormat('#,##0.00');
            $headings = self::headings($kind);
            $writer->addRow(Row::fromValues($headings, $bold));

            $totals = array_fill_keys(self::moneyColumns(), 0.0);
            $count = 0;
            $query->with($kind === 'flight' ? ['payments'] : ['payments', 'hotel'])->chunk(200, function ($bookings) use ($writer, $kind, $money, &$totals, &$count) {
                foreach ($bookings as $b) {
                    $row = self::row($b, $kind);
                    foreach (array_keys($totals) as $i) {
                        $totals[$i] += $row[$i];
                    }
                    $count++;
                    $writer->addRow(self::styledRow($row, $money));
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
