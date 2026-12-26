<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The flights a package includes (onward, internal, return), in trip
 * order: shown as "Your Flights" on the package page. All typed in by staff;
 * only from/to are required, the rest is filled in once tickets are known.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('package_flights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained()->cascadeOnDelete();
            $table->string('leg', 20)->default('onward');
            $table->unsignedSmallInteger('day_number')->nullable();
            $table->string('from_city', 100);
            $table->string('from_code', 5)->nullable();
            $table->string('to_city', 100);
            $table->string('to_code', 5)->nullable();
            $table->string('airline', 100)->nullable();
            $table->string('flight_number', 20)->nullable();
            $table->string('departs_at', 5)->nullable();
            $table->string('arrives_at', 5)->nullable();
            $table->boolean('arrives_next_day')->default(false);
            $table->string('duration', 20)->nullable();
            $table->string('stops', 100)->nullable();
            $table->string('cabin', 30)->nullable();
            $table->string('cabin_bag', 20)->nullable();
            $table->string('checkin_bag', 20)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('package_flights');
    }
};
