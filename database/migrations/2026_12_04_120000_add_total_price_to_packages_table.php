<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Mostly for custom packages: the quote for a whole group — "₹1,20,000 for 6 travellers". */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->unsignedSmallInteger('total_travellers')->nullable()->after('booking_amount');
            $table->decimal('total_price', 12, 2)->nullable()->after('total_travellers');
        });
    }

    public function down(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->dropColumn(['total_travellers', 'total_price']);
        });
    }
};
