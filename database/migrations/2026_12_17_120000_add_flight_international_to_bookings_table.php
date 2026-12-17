<?php

use App\Models\Booking;
use App\Services\PromoCodeService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Domestic / international for flight bookings, so the admin list can
 * filter on it. Older bookings are filled in from their saved fare.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->boolean('flight_international')->nullable()->after('flight_journey_type');
        });

        Booking::where('vertical', 'flight')->select(['id', 'vertical', 'flight_segments_payload'])
            ->chunkById(200, function ($bookings) {
                foreach ($bookings as $booking) {
                    $international = PromoCodeService::isInternational($booking);
                    if ($international !== null) {
                        Booking::whereKey($booking->id)->update(['flight_international' => $international]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('flight_international');
        });
    }
};
