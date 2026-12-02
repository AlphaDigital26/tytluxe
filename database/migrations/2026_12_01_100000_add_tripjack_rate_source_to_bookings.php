<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A hotel booking's search and room (HotelBookingService::rateSource()), so
 * the payment page can find the same room at its latest price when
 * TripJack's pricing session runs out before the guest pays.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->json('tripjack_rate_source')->nullable()->after('tripjack_room_traveller_payload');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('tripjack_rate_source');
        });
    }
};
