<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The hotel's cancellation policy as the guest saw it on the review page
 * (refundable or not, free-cancellation deadline, charge slabs), so My Trips
 * can show it later without asking TripJack again; once booked, replaced by
 * the voucher's own slabs from Booking Details. hotel_instructions: the
 * hotel's rules, check-in instructions and fees from Booking Details.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->json('cancellation_policy')->nullable()->after('tripjack_rate_source');
            $table->json('hotel_instructions')->nullable()->after('cancellation_policy');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['cancellation_policy', 'hotel_instructions']);
        });
    }
};
