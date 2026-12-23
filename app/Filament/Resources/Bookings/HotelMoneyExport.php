<?php

namespace App\Filament\Resources\Bookings;

use App\Models\Booking;
use App\Support\HotelBookingStatus;
use Illuminate\Database\Eloquent\Builder;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The "Money" box of each hotel booking as an Excel sheet, for accounting:
 * one row per booking, with a totals row at the bottom.
 */
class HotelMoneyExport
{
    public const HEADINGS = [
        'Booking No.', 'Booked on', 'Guest', 'Phone', 'Email', 'Hotel', 'Room', 'Check-in', 'Check-out', 'Status',
        'Guest paid', 'Refunded to guest', 'Hotel cost (TripJack wallet)', 'Your earning', 'GST on your earning',
        'Management fee', 'GST on management fee', 'Online payment charge', 'Discount given', 'Your earning after discount',
        'TripJack booking ID', 'Hotel confirmation no.',
    ];

    /** Columns (0-based) that hold money and are summed in the totals row. */
    public const MONEY_COLUMNS = [10, 11, 12, 13, 14, 15, 16, 17, 18, 19];

    public static function row(Booking $b): array
    {
        $paid = (float) $b->payments->whereIn('status', Booking::PAID_PAYMENT_STATUSES)->sum('amount');

        return [
            (string) $b->reference,
            $b->created_at?->format('d-m-Y H:i') ?? '',
            (string) $b->lead_guest_name,
            (string) $b->guest_phone,
            (string) $b->guest_email,
            (string) ($b->hotel?->title ?? ''),
            (string) $b->room_name,
            $b->check_in ? \Illuminate\Support\Carbon::parse($b->check_in)->format('d-m-Y') : '',
            $b->check_out ? \Illuminate\Support\Carbon::parse($b->check_out)->format('d-m-Y') : '',
            HotelBookingStatus::for($b)['label'],
            round($paid, 2),
            round((float) $b->payments->sum('refund_amount'), 2),
            round((float) $b->tripjack_total_price, 2),
            round((float) $b->margin_amount, 2),
            round((float) $b->gst_on_margin, 2),
            round((float) $b->management_fee, 2),
            round((float) $b->management_fee_gst, 2),
            round((float) $b->razorpay_recovery, 2),
            round((float) $b->discount_amount, 2),
            $b->earningAfterPromo(),
            (string) $b->tripjack_booking_id,
            (string) $b->hotel_confirmation_number,
        ];
    }

    public static function download(Builder $query): StreamedResponse
    {
        $file = 'hotel-bookings-money-'.now()->format('Y-m-d').'.xlsx';

        return response()->streamDownload(function () use ($query) {
            $writer = new Writer;
            $writer->openToFile('php://output');
            $bold = (new Style)->setFontBold();
            $writer->addRow(Row::fromValues(self::HEADINGS, $bold));

            $totals = array_fill_keys(self::MONEY_COLUMNS, 0.0);
            $count = 0;
            $query->with(['payments', 'hotel'])->chunk(200, function ($bookings) use ($writer, &$totals, &$count) {
                foreach ($bookings as $b) {
                    $row = self::row($b);
                    foreach (self::MONEY_COLUMNS as $i) {
                        $totals[$i] += $row[$i];
                    }
                    $count++;
                    $writer->addRow(Row::fromValues($row));
                }
            });

            $last = array_fill(0, count(self::HEADINGS), '');
            $last[0] = 'TOTAL ('.$count.' bookings)';
            foreach ($totals as $i => $sum) {
                $last[$i] = round($sum, 2);
            }
            $writer->addRow(Row::fromValues($last, $bold));
            $writer->close();
        }, $file, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
