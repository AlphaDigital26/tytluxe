<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Services\InsuranceBookingService;
use Illuminate\Console\Command;

/**
 * Once a day, asks TripJack for the latest state of every live insurance
 * policy, so a policy cancelled in TripJack's own portal (not from this
 * website) shows as cancelled here too. Spaced out to stay well inside
 * TripJack's 40 requests a minute.
 */
class SyncInsurancePolicies extends Command
{
    protected $signature = 'insurance:sync-policies';

    protected $description = 'Refresh every live insurance policy from TripJack (picks up cancellations made outside the website).';

    public function handle(InsuranceBookingService $insurance): int
    {
        $checked = 0;
        $cancelled = 0;

        Booking::where('vertical', 'insurance')->where('status', 'confirmed')
            ->whereNotNull('tripjack_booking_id')->whereDate('check_out', '>=', today())
            ->orderBy('id')->each(function (Booking $booking) use ($insurance, &$checked, &$cancelled) {
                $insurance->refreshStatus($booking);
                $checked++;
                if ($booking->fresh()->status === 'cancelled') {
                    $cancelled++;
                }
                usleep(2_000_000); // ~30 a minute at most
            });

        $this->info("Checked {$checked} policies; {$cancelled} found cancelled at TripJack.");

        return self::SUCCESS;
    }
}
