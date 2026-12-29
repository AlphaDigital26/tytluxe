<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hotels per city for the search box and the search engine ("is_active = 1
 * and star_rating in (...) group by destination_id"): with this index MySQL
 * counts from the index alone instead of reading all 880k hotel rows (7 s on
 * a quiet server, 20-50 s while regions synced, live 2026-12-29).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotels', function (Blueprint $table) {
            $table->index(['is_active', 'destination_id', 'star_rating'], 'hotels_active_destination_stars_index');
        });
    }

    public function down(): void
    {
        Schema::table('hotels', function (Blueprint $table) {
            $table->dropIndex('hotels_active_destination_stars_index');
        });
    }
};
