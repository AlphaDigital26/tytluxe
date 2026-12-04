<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Flight invoices: markup typed per passenger (incl. GST); the total lands in service_fee. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offline_invoices', function (Blueprint $table) {
            $table->decimal('markup_per_passenger', 12, 2)->nullable()->after('markup_percent');
        });
    }

    public function down(): void
    {
        Schema::table('offline_invoices', function (Blueprint $table) {
            $table->dropColumn('markup_per_passenger');
        });
    }
};
