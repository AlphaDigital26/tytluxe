<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A room's guest limit as TripJack's site shows it ("Fits max. 3 guests"):
 * TripJack's occupancy total, not adults + children (3 + 2 showed 5). Empty
 * when TripJack's number is clearly wrong (250), so no badge is shown.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('room_types', function (Blueprint $table) {
            $table->unsignedSmallInteger('max_guests')->nullable()->after('occupancy_children');
        });
    }

    public function down(): void
    {
        Schema::table('room_types', function (Blueprint $table) {
            $table->dropColumn('max_guests');
        });
    }
};
