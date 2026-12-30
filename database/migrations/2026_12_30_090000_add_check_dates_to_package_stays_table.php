<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Real check-in / check-out dates for a package's hotels, picked from a calendar. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('package_stays', function (Blueprint $table) {
            $table->date('check_in_date')->nullable()->after('check_in_day');
            $table->date('check_out_date')->nullable()->after('check_in_date');
        });
    }

    public function down(): void
    {
        Schema::table('package_stays', function (Blueprint $table) {
            $table->dropColumn(['check_in_date', 'check_out_date']);
        });
    }
};
