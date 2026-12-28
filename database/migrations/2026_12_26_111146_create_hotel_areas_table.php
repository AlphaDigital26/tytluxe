<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Areas and landmarks for the hotel search box ("Delhi Aerocity", "IGI
 * Airport", "India Gate"), found automatically from OpenStreetMap around
 * each city's hotels (php artisan hotels:sync-areas).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotel_areas', function (Blueprint $table) {
            $table->id();
            // OpenStreetMap's own ID ("node/123"), so a re-fetch updates instead of adding a copy.
            $table->string('osm_key', 40)->unique();
            // The city it was found for (shown as "Delhi Aerocity, New Delhi").
            $table->foreignId('destination_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            // area | airport | station | landmark | beach
            $table->string('kind', 20)->index();
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            // Hotels shown on the website within 5 km; suggested only from 5.
            $table->unsignedInteger('hotels_nearby')->default(0)->index();
            // Staff can hide a wrong or unwanted one (admin: Hotels → Areas & Landmarks).
            $table->boolean('is_hidden')->default(false);
            $table->timestamps();
            $table->index('name');
        });

        Schema::table('destinations', function (Blueprint $table) {
            // When its areas were last fetched from OpenStreetMap (null = never).
            $table->timestamp('areas_synced_at')->nullable();
        });

        // "Hotels within 5 km": first narrowed by latitude/longitude ranges.
        if (! Schema::hasIndex('hotels', 'hotels_lat_lng_index')) {
            Schema::table('hotels', fn (Blueprint $table) => $table->index(['lat', 'lng']));
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('hotels', 'hotels_lat_lng_index')) {
            Schema::table('hotels', fn (Blueprint $table) => $table->dropIndex(['lat', 'lng']));
        }
        Schema::table('destinations', fn (Blueprint $table) => $table->dropColumn('areas_synced_at'));
        Schema::dropIfExists('hotel_areas');
    }
};
