<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A one-line departure schedule for packages that run on a weekly basis
 * ("Every Friday from Delhi"). When filled, the website shows it instead of
 * the Travel Dates calendar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->string('departure_note', 255)->nullable()->after('departure_from');
        });
    }

    public function down(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->dropColumn('departure_note');
        });
    }
};
