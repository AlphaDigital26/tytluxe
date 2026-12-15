<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Offer rules a promo code is checked against: a ₹ cap on percentage
 * discounts, how many times it can be used (in all and per guest), first
 * booking only, and domestic / international for flights.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->decimal('max_discount', 10, 2)->nullable()->after('min_order_value');
            $table->unsignedInteger('usage_limit')->nullable()->after('max_discount');
            $table->unsignedInteger('per_user_limit')->nullable()->after('usage_limit');
            $table->boolean('first_booking_only')->default(false)->after('per_user_limit');
            $table->string('flight_scope', 20)->default('all')->after('first_booking_only'); // all | domestic | international
        });
    }

    public function down(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->dropColumn(['max_discount', 'usage_limit', 'per_user_limit', 'first_booking_only', 'flight_scope']);
        });
    }
};
