<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Online hotel and flight bookings get a GST invoice number in the same series
 * as offline invoices (TYT/HTL/2026-27/0003, TYT/FLT/2026-27/0001), and one
 * counter per series keeps the two from ever giving out the same number.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('invoice_number', 30)->nullable()->unique()->after('reference');
        });

        Schema::create('invoice_number_series', function (Blueprint $table) {
            $table->id();
            $table->string('prefix', 30)->unique();
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_number_series');
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropUnique(['invoice_number']);
            $table->dropColumn('invoice_number');
        });
    }
};
