<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * GST invoice numbers, shared by offline invoices and online bookings:
 * TYT/HTL/2026-27/0001 (hotels), TYT/FLT/2026-27/0001 (flights), restarting
 * at 0001 each financial year (April to March).
 *
 * One counter row per series, locked while a number is taken, so an offline
 * invoice and an online payment at the same moment never get the same number.
 */
class InvoiceNumber
{
    /** Indian financial year of a date, e.g. 2026-27. */
    public static function financialYear(Carbon|\DateTimeInterface|string $date): string
    {
        $d = Carbon::parse($date);
        $start = $d->month >= 4 ? $d->year : $d->year - 1;

        return $start.'-'.substr((string) ($start + 1), -2);
    }

    public static function prefix(Carbon|\DateTimeInterface|string $date, ?string $type): string
    {
        return 'TYT/'.($type === 'flight' ? 'FLT' : 'HTL').'/'.self::financialYear($date).'/';
    }

    /** Takes the next number in the series (it is used up even if the caller then fails). */
    public static function next(Carbon|\DateTimeInterface|string $date, ?string $type = 'hotel'): string
    {
        $prefix = self::prefix($date, $type);

        return DB::transaction(function () use ($prefix) {
            // First number of a series: start after anything already issued
            // under it (offline invoices made before this counter existed).
            DB::table('invoice_number_series')->insertOrIgnore([
                'prefix' => $prefix,
                'last_number' => self::highestIssued($prefix),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $row = DB::table('invoice_number_series')->where('prefix', $prefix)->lockForUpdate()->first();
            $n = (int) $row->last_number + 1;
            DB::table('invoice_number_series')->where('id', $row->id)->update(['last_number' => $n, 'updated_at' => now()]);

            return $prefix.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
        });
    }

    private static function highestIssued(string $prefix): int
    {
        $numbers = DB::table('offline_invoices')->where('number', 'like', $prefix.'%')->pluck('number')
            ->merge(DB::table('bookings')->where('invoice_number', 'like', $prefix.'%')->pluck('invoice_number'));

        return (int) $numbers->map(fn ($n) => (int) substr($n, strlen($prefix)))->max();
    }
}
