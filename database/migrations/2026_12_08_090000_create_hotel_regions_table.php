<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hotel regions: an Indian state or a country the admin adds, whose hotels
 * (and their cities, as destinations) are pulled in from TripJack
 * automatically. Each destination remembers the region it came from and its
 * TripJack city ID, so the same city is never created twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotel_regions', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['state', 'country']);
            $table->string('name');                       // TripJack's spelling, e.g. RAJASTHAN or THAILAND
            $table->string('country_name');               // e.g. INDIA or THAILAND
            $table->unsignedBigInteger('tripjack_region_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('sync_status')->default('pending'); // pending, syncing, done, failed
            $table->unsignedInteger('hotels_found')->default(0);
            $table->unsignedInteger('hotels_synced')->default(0);
            $table->json('progress')->nullable();          // where a sync stopped, so it carries on from there
            $table->text('last_error')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
            $table->unique(['type', 'name', 'country_name']);
        });

        Schema::table('destinations', function (Blueprint $table) {
            $table->foreignId('hotel_region_id')->nullable()->after('is_active')->constrained('hotel_regions')->nullOnDelete();
            $table->unsignedBigInteger('tripjack_region_id')->nullable()->after('hotel_region_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('destinations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('hotel_region_id');
            $table->dropColumn('tripjack_region_id');
        });
        Schema::dropIfExists('hotel_regions');
    }
};
