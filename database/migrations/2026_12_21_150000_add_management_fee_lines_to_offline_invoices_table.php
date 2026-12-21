<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offline_invoices', function (Blueprint $table) {
            // Typed by the team and printed as "incl. above" lines only:
            // never part of the price calculation.
            $table->decimal('management_fee_line', 12, 2)->nullable()->after('payment_charges');
            $table->decimal('management_fee_tax_line', 12, 2)->nullable()->after('management_fee_line');
        });
    }

    public function down(): void
    {
        Schema::table('offline_invoices', function (Blueprint $table) {
            $table->dropColumn(['management_fee_line', 'management_fee_tax_line']);
        });
    }
};
