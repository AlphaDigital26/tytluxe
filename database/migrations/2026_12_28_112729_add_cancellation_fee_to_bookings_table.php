<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hotels (founder, 2026-12-28): our cancellation fee, ₹50 + 18% GST per
     * room per night, saved with the booking when it is made. Null on older
     * bookings: they keep the refund rule they were sold with.
     */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->decimal('cancellation_fee', 10, 2)->nullable()->after('management_fee_gst');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('cancellation_fee');
        });
    }
};
