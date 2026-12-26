<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A round-trip row also holds its return flight (day, number, times, stops),
 * and its own airports when the way back uses different ones (empty = the
 * outbound's cities reversed).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('package_flights', function (Blueprint $table) {
            $table->unsignedSmallInteger('return_day_number')->nullable()->after('checkin_bag');
            $table->string('return_flight_number', 20)->nullable()->after('return_day_number');
            $table->string('return_departs_at', 5)->nullable()->after('return_flight_number');
            $table->string('return_arrives_at', 5)->nullable()->after('return_departs_at');
            $table->boolean('return_arrives_next_day')->default(false)->after('return_arrives_at');
            $table->string('return_duration', 20)->nullable()->after('return_arrives_next_day');
            $table->string('return_stops', 100)->nullable()->after('return_duration');
            $table->string('return_from_city', 100)->nullable()->after('return_stops');
            $table->string('return_from_code', 5)->nullable()->after('return_from_city');
            $table->string('return_to_city', 100)->nullable()->after('return_from_code');
            $table->string('return_to_code', 5)->nullable()->after('return_to_city');
        });
    }

    public function down(): void
    {
        Schema::table('package_flights', function (Blueprint $table) {
            $table->dropColumn(['return_day_number', 'return_flight_number', 'return_departs_at', 'return_arrives_at', 'return_arrives_next_day', 'return_duration', 'return_stops', 'return_from_city', 'return_from_code', 'return_to_city', 'return_to_code']);
        });
    }
};
