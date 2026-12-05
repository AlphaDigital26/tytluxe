<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reasons often quote TripJack's own error message, which can run past 255
 * characters: saving one then failed (after the guest had been refunded).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->text('cancellation_reason')->nullable()->change();
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->text('refund_reason')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('cancellation_reason')->nullable()->change();
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->string('refund_reason')->nullable()->change();
        });
    }
};
