<?php

namespace App\Filament\Resources\Bookings;

use App\Filament\Resources\FlightBookings\Tables\FlightBookingsTable;
use App\Models\Booking;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The money breakup of hotel or flight bookings as an Excel file for the
 * accountant, in three tabs:
 *   Summary                — totals, and GST on our earnings by rate (B2B apart), for GSTR-1 / 3B
 *   Confirmed bookings     — one row per confirmed booking made in the period
 *   Cancelled & refunded   — paid bookings cancelled in the period (for credit notes)
 */
class HotelMoneyExport
{
    /** Excel number formats: rupees as ₹ 1,234.56, a GST rate as 5%. Both stay numbers. */
    public const RUPEES = '"₹" #,##0.00';

    public const PERCENT = '0"%"';

    /** Cell types: plain text, a rupee amount (added up in totals) or a rate. */
    private const T = 'text';

    private const M = 'money';

    private const P = 'percent';

    /* ---------------------------------------------------------------- columns */

    /** @return array<int, array{0: string, 1: string}> [heading, type] */
    public static function confirmedColumns(string $kind): array
    {
        $flight = $kind === 'flight';

        return [
            ['Booking No.', self::T], ['Invoice No.', self::T], ['Booked on', self::T],
            [$flight ? 'Passenger' : 'Guest', self::T], ['Phone', self::T], ['Email', self::T], ['Customer GST No.', self::T],
            ...($flight
                ? [['Journey', self::T], ['Trip type', self::T], ['Travel date', self::T], ['Return date', self::T], ['Airline PNR', self::T]]
                : [['Hotel', self::T], ['Room', self::T], ['Check-in', self::T], ['Check-out', self::T], ['Hotel confirmation no.', self::T]]),
            ['Guest paid', self::M],
            [$flight ? 'Airline ticket cost (TripJack wallet)' : 'Hotel cost (TripJack wallet)', self::M],
            ['Discount given', self::M],
            ['Your earning (after discount)', self::M], ['GST rate on earning', self::P], ['GST on your earning', self::M],
            ['Management fee', self::M], ['GST rate on management fee', self::P], ['GST on management fee', self::M],
            ['Online payment charge', self::M],
            ['Razorpay payment ID', self::T], ['TripJack booking ID', self::T],
        ];
    }

    /** @return array<int, string> */
    public static function headings(string $kind): array
    {
        return array_column(self::confirmedColumns($kind), 0);
    }

    /** @return array<int, array{0: string, 1: string}> */
    public static function cancelledColumns(string $kind): array
    {
        $flight = $kind === 'flight';

        return [
            ['Booking No.', self::T], ['Invoice No.', self::T], ['Booked on', self::T], ['Cancelled on', self::T], ['Status', self::T],
            [$flight ? 'Passenger' : 'Guest', self::T], ['Phone', self::T], ['Customer GST No.', self::T],
            [$flight ? 'Journey' : 'Hotel', self::T], [$flight ? 'Travel date' : 'Check-in', self::T],
            ['Guest paid', self::M], ['Refunded to guest', self::M], ['Kept (not refunded)', self::M],
            ['Your earning on the invoice', self::M], ['GST rate on earning', self::P], ['GST on the invoice', self::M],
            ['Razorpay payment ID', self::T], ['TripJack booking ID', self::T],
        ];
    }

    /* ------------------------------------------------------------------ rows */

    /** The figures of one booking, shared by every tab. */
    public static function figures(Booking $b): array
    {
        $paidPayments = $b->payments->whereIn('status', Booking::PAID_PAYMENT_STATUSES);
        $paid = (float) $paidPayments->sum('amount');
        // A discount comes out of our earning and its GST together (Booking::earningAfterPromo),
        // so both are shown after it; each rate is the booking's own (hotels 5% or 18%).
        $margin = (float) $b->margin_amount;
        $gst = (float) $b->gst_on_margin;
        $earning = $b->earningAfterPromo();
        $fee = (float) $b->management_fee;
        $feeGst = (float) $b->management_fee_gst;

        return [
            'paid' => round($paid > 0 ? $paid : (float) $b->total_amount, 2),
            'refunded' => round((float) $b->payments->sum('refund_amount'), 2),
            'margin' => round($margin, 2),
            'gst' => round($gst, 2),
            'earning' => $earning,
            'earningGst' => round($margin > 0 ? $gst * $earning / $margin : $gst, 2),
            'rate' => $margin > 0 ? (int) round($gst / $margin * 100) : null,
            'fee' => round($fee, 2),
            'feeGst' => round($feeGst, 2),
            'feeRate' => $fee > 0 ? (int) round($feeGst / $fee * 100) : null,
            'gstin' => $b->guestGst()['number'] ?? '',
            'paymentIds' => $paidPayments->pluck('razorpay_payment_id')->filter()->unique()->implode(', '),
        ];
    }

    public static function row(Booking $b, string $kind): array
    {
        $f = self::figures($b);
        $date = fn ($v) => $v ? Carbon::parse($v)->format('d-m-Y') : '';
        $info = $kind === 'flight'
            ? [FlightBookingsTable::journey($b), FlightBookingsTable::tripLabel($b), $date($b->flight_departure_date), $date($b->flight_return_date),
                collect($b->tripjack_flight_pnr ?? [])->unique()->implode(', ')]
            : [(string) ($b->hotel?->title ?? ''), (string) $b->room_name, $date($b->check_in), $date($b->check_out), (string) $b->hotel_confirmation_number];

        return [
            (string) $b->reference, $b->invoiceNumber(), $b->created_at?->format('d-m-Y H:i') ?? '',
            (string) $b->lead_guest_name, (string) $b->guest_phone, (string) $b->guest_email, $f['gstin'],
            ...$info,
            $f['paid'], round((float) $b->tripjack_total_price, 2), round((float) $b->discount_amount, 2),
            $f['earning'], $f['rate'] ?? '', $f['earningGst'],
            $f['fee'], $f['feeRate'] ?? '', $f['feeGst'],
            round((float) $b->razorpay_recovery, 2),
            $f['paymentIds'], (string) $b->tripjack_booking_id,
        ];
    }

    public static function cancelledRow(Booking $b, string $kind): array
    {
        $f = self::figures($b);
        $flight = $kind === 'flight';
        $travel = $flight ? $b->flight_departure_date : $b->check_in;

        return [
            (string) $b->reference, $b->invoiceNumber(), $b->created_at?->format('d-m-Y H:i') ?? '',
            self::cancelledOn($b)?->format('d-m-Y') ?? '', $b->status === 'refunded' ? 'Refunded' : 'Cancelled',
            (string) $b->lead_guest_name, (string) $b->guest_phone, $f['gstin'],
            $flight ? FlightBookingsTable::journey($b) : (string) ($b->hotel?->title ?? ''),
            $travel ? Carbon::parse($travel)->format('d-m-Y') : '',
            $f['paid'], $f['refunded'], round(max(0, $f['paid'] - $f['refunded']), 2),
            $f['margin'], $f['rate'] ?? '', $f['gst'],
            $f['paymentIds'], (string) $b->tripjack_booking_id,
        ];
    }

    /**
     * When a booking was cancelled: the cancellation request, else the last
     * refund recorded on its payments, else its last update. (No separate
     * cancelled-at date is stored.)
     */
    public static function cancelledOn(Booking $b): ?Carbon
    {
        if ($b->cancellation_requested_at) {
            return Carbon::parse($b->cancellation_requested_at);
        }
        $refund = $b->payments->filter(fn ($p) => (float) $p->refund_amount > 0)->max('updated_at');

        return $refund ? Carbon::parse($refund) : $b->updated_at;
    }

    /* --------------------------------------------------------------- queries */

    /** Only successful bookings: confirmed, not cancelled or refunded. */
    public static function confirmedOnly(Builder $query): Builder
    {
        return $query->where('status', 'confirmed');
    }

    /** @return \Illuminate\Support\Collection<int, Booking> paid bookings cancelled in the period */
    public static function cancelledIn(string $kind, ?int $year, int $month): \Illuminate\Support\Collection
    {
        return Booking::query()
            ->where('vertical', $kind)
            ->whereIn('status', ['cancelled', 'refunded'])
            ->whereHas('payments', fn ($q) => $q->whereIn('status', Booking::PAID_PAYMENT_STATUSES))
            ->with($kind === 'flight' ? ['payments'] : ['payments', 'hotel'])
            ->orderBy('id')
            ->get()
            ->filter(function (Booking $b) use ($year, $month) {
                $on = self::cancelledOn($b);

                return ! $year || ($on && $on->year === $year && (! $month || $on->month === $month));
            })
            ->values();
    }

    /* --------------------------------------------------------- admin button */

    /**
     * The list page's "Download money breakup (Excel)" button: asks for a
     * month (or the whole year) and a year.
     *
     * @param  \Closure(): Builder  $query  the list's current query (tab, filters, search)
     */
    public static function action(string $kind, \Closure $query): \Filament\Actions\Action
    {
        $months = [0 => 'Whole year'] + collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => Carbon::create(2000, $m, 1)->format('F')])->all();
        $oldest = Booking::where('vertical', $kind)->min('created_at');
        $first = $oldest ? Carbon::parse($oldest)->year : now()->year;
        $years = collect(range(now()->year, min($first, now()->year)))->mapWithKeys(fn ($y) => [$y => (string) $y])->all();

        return \Filament\Actions\Action::make('download_money')
            ->label('Download money breakup (Excel)')
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->modalHeading('Download money breakup')
            ->modalDescription('Three tabs: a Summary with GST by rate, the confirmed bookings made in the month (with the list\'s current filters and search), and the paid bookings cancelled or refunded in the month.')
            ->modalSubmitActionLabel('Download Excel')
            ->modalWidth('md')
            ->schema([
                \Filament\Forms\Components\Select::make('month')->label('Month')->options($months)->default(now()->month)->required()->native(false),
                \Filament\Forms\Components\Select::make('year')->label('Year')->options($years)->default(now()->year)->required()->native(false),
            ])
            ->action(fn (array $data) => self::download($query(), $kind, (int) $data['year'], (int) $data['month']));
    }

    /* ------------------------------------------------------------- the file */

    public static function download(Builder $query, string $kind = 'hotel', ?int $year = null, int $month = 0): StreamedResponse
    {
        $period = $year ? ($month ? sprintf('%d-%02d', $year, $month) : (string) $year) : now()->format('Y-m-d');
        $file = ($kind === 'flight' ? 'flight' : 'hotel').'-bookings-money-'.$period.'.xlsx';
        if ($year) {
            $query->whereYear('created_at', $year)->when($month, fn ($q) => $q->whereMonth('created_at', $month));
        }
        $query = self::confirmedOnly($query);

        return response()->streamDownload(function () use ($query, $kind, $year, $month) {
            $confirmed = $query->with($kind === 'flight' ? ['payments'] : ['payments', 'hotel'])->get();
            $cancelled = self::cancelledIn($kind, $year, $month);

            $writer = new Writer;
            $writer->openToFile('php://output');

            self::writeSummary($writer, $kind, $year, $month, $confirmed, $cancelled);

            $writer->addNewSheetAndMakeItCurrent();
            self::writeTable($writer, 'Confirmed bookings', self::confirmedColumns($kind),
                $confirmed->map(fn ($b) => self::row($b, $kind))->all(), 'confirmed bookings');

            $writer->addNewSheetAndMakeItCurrent();
            self::writeTable($writer, 'Cancelled & refunded', self::cancelledColumns($kind),
                $cancelled->map(fn ($b) => self::cancelledRow($b, $kind))->all(), 'cancelled bookings');

            $writer->close();
        }, $file, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** A tab: bold headings (frozen), one row per booking, and a bold TOTAL row. */
    private static function writeTable(Writer $writer, string $name, array $columns, array $rows, string $noun): void
    {
        $sheet = $writer->getCurrentSheet();
        $sheet->setName($name);
        $sheet->setSheetView((new SheetView)->setFreezeRow(2));
        foreach ($columns as $i => [$heading, $type]) {
            $sheet->setColumnWidth($type === self::T ? max(14, min(34, mb_strlen($heading) + 4)) : max(16, mb_strlen($heading) + 2), $i + 1);
        }
        $types = array_column($columns, 1);

        $writer->addRow(Row::fromValues(array_column($columns, 0), (new Style)->setFontBold()->setShouldWrapText()));
        $totals = [];
        foreach ($rows as $row) {
            foreach ($types as $i => $type) {
                if ($type === self::M) {
                    $totals[$i] = ($totals[$i] ?? 0) + (float) $row[$i];
                }
            }
            $writer->addRow(self::typedRow($row, $types));
        }

        $last = array_fill(0, count($columns), '');
        $last[0] = 'TOTAL ('.count($rows).' '.$noun.')';
        foreach ($totals as $i => $sum) {
            $last[$i] = round($sum, 2);
        }
        $writer->addRow(self::typedRow($last, $types, bold: true));
    }

    private static function writeSummary(Writer $writer, string $kind, ?int $year, int $month, $confirmed, $cancelled): void
    {
        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Summary');
        foreach ([46, 14, 26, 20, 26, 20] as $i => $w) {
            $sheet->setColumnWidth($w, $i + 1);
        }
        $T = self::T;
        $M = self::M;
        $P = self::P;
        $line = fn (array $values, array $types = [], bool $bold = false) => $writer->addRow(self::typedRow($values, $types, $bold));
        $blank = fn () => $writer->addRow(Row::fromValues(['']));

        $what = $kind === 'flight' ? 'Flight' : 'Hotel';
        $periodLabel = ! $year ? 'All dates' : ($month ? Carbon::create($year, $month, 1)->format('F Y') : 'Year '.$year);
        $writer->addRow(Row::fromValues([$what.' bookings — money summary'], (new Style)->setFontBold()->setFontSize(14)));
        $line(['Period: '.$periodLabel.' (confirmed bookings by the date booked; cancellations by the date cancelled)']);
        $line(['Downloaded on '.now()->format('d-m-Y H:i')]);
        $blank();

        $f = $confirmed->map(fn ($b) => self::figures($b));
        $sum = fn ($rows, string $key) => round((float) $rows->sum($key), 2);
        $line(['CONFIRMED BOOKINGS', 'Bookings', 'Amount'], [], true);
        $line(['Guest paid (total collected)', $confirmed->count(), $sum($f, 'paid')], [$T, $T, $M]);
        $line([($kind === 'flight' ? 'Airline ticket cost' : 'Hotel cost').' (paid from TripJack wallet)', '', round((float) $confirmed->sum('tripjack_total_price'), 2)], [$T, $T, $M]);
        $line(['Discounts given', '', round((float) $confirmed->sum('discount_amount'), 2)], [$T, $T, $M]);
        $line(['Online payment charges collected', '', round((float) $confirmed->sum('razorpay_recovery'), 2)], [$T, $T, $M]);
        $blank();

        // GST by rate, B2B (customer gave a GST number) shown apart for GSTR-1.
        $line(['GST ON YOUR EARNINGS (BY RATE)', 'Bookings', 'Taxable value (your earning)', 'GST', 'of which B2B taxable value', 'B2B GST'], [], true);
        $gstRows = [];
        foreach ($f->groupBy(fn ($x) => (string) ($x['rate'] ?? '')) as $rate => $group) {
            if ($rate === '') {
                continue;
            }
            $b2b = $group->filter(fn ($x) => $x['gstin'] !== '');
            $gstRows[] = ['Your earning @ '.$rate.'%', $group->count(), $sum($group, 'earning'), $sum($group, 'earningGst'), $sum($b2b, 'earning'), $sum($b2b, 'earningGst'), (int) $rate];
        }
        foreach ($f->filter(fn ($x) => $x['feeRate'] !== null)->groupBy('feeRate') as $rate => $group) {
            $b2b = $group->filter(fn ($x) => $x['gstin'] !== '');
            $gstRows[] = ['Management fee @ '.$rate.'%', $group->count(), $sum($group, 'fee'), $sum($group, 'feeGst'), $sum($b2b, 'fee'), $sum($b2b, 'feeGst'), 1000 + (int) $rate];
        }
        usort($gstRows, fn ($a, $b) => $a[6] <=> $b[6]);
        foreach ($gstRows as $r) {
            $line(array_slice($r, 0, 6), [$T, $T, $M, $M, $M, $M]);
        }
        $line(['Total', '', round(array_sum(array_column($gstRows, 2)), 2), round(array_sum(array_column($gstRows, 3)), 2), round(array_sum(array_column($gstRows, 4)), 2), round(array_sum(array_column($gstRows, 5)), 2)], [$T, $T, $M, $M, $M, $M], true);
        $line(['B2B = the customer gave a GST number (listed in "Customer GST No.").']);
        $blank();

        $c = $cancelled->map(fn ($b) => self::figures($b));
        $refunded = $sum($c, 'refunded');
        $line(['CANCELLED & REFUNDED IN THIS PERIOD', 'Bookings', 'Amount'], [], true);
        $line(['Guest had paid', $cancelled->count(), $sum($c, 'paid')], [$T, $T, $M]);
        $line(['Refunded to guests', '', $refunded], [$T, $T, $M]);
        $line(['Kept (not refunded)', '', round($sum($c, 'paid') - $refunded, 2)], [$T, $T, $M]);
        $line(['GST that was on their invoices', '', $sum($c, 'gst')], [$T, $T, $M]);
        $line(['Details in the "Cancelled & refunded" tab, for credit notes.']);
        $blank();

        $line(['NOTES'], [], true);
        $line(['• Guest paid = cost + your earning + GST on it + management fee + its GST + online payment charge (earning and GST after any discount).']);
        $line(['• CGST/SGST vs IGST is not split: the customer\'s state is not recorded. Treat as advised by your accountant.']);
        $line(['• Amounts are in ₹ and rates in %, stored as numbers so formulas work.']);
    }

    /** One row; each cell formatted by its column type. */
    private static function typedRow(array $values, array $types, bool $bold = false): Row
    {
        static $styles = [];
        $style = function (string $type) use ($bold, &$styles) {
            $key = $type.($bold ? 'b' : '');
            if (! isset($styles[$key])) {
                $s = new Style;
                if ($bold) {
                    $s->setFontBold();
                }
                if ($type === self::M) {
                    $s->setFormat(self::RUPEES);
                } elseif ($type === self::P) {
                    $s->setFormat(self::PERCENT);
                }
                $styles[$key] = $s;
            }

            return $styles[$key];
        };

        $cells = [];
        foreach ($values as $i => $v) {
            $type = $types[$i] ?? self::T;
            $cells[] = Cell::fromValue($v, ($v === '' || $v === null) ? ($bold ? $style(self::T) : null) : $style($type));
        }

        return new Row($cells);
    }
}
