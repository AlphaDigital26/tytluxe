<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Speeds up the hotel search box on half a million hotels:
 * - (is_active, destination_id): hotels per city are counted from the index alone.
 * - (destination_id, star_rating): a city's best-rated hotels without sorting them all.
 * - FULLTEXT(title, address): finds hotels by name or address in milliseconds
 *   instead of reading every row with LIKE '%…%' (~1.5 s).
 * The full-text index is MySQL only; tests (sqlite) keep using LIKE.
 * On a large table, building it takes a few minutes: run it at a quiet time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotels', function ($table) {
            $table->index(['is_active', 'destination_id'], 'hotels_active_destination_index');
            $table->index(['destination_id', 'star_rating'], 'hotels_destination_stars_index');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE hotels ADD FULLTEXT INDEX hotels_title_address_fulltext (title, address)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE hotels DROP INDEX hotels_title_address_fulltext');
        }

        Schema::table('hotels', function ($table) {
            $table->dropIndex('hotels_active_destination_index');
            $table->dropIndex('hotels_destination_stars_index');
        });
    }
};
