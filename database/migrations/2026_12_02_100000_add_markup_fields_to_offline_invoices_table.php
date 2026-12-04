<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Offline invoices: the supplier's base and taxes entered separately, and
 * the markup as a % for hotels (₹ amount for flights stays in service_fee).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offline_invoices', function (Blueprint $table) {
            $table->decimal('supplier_taxes', 12, 2)->default(0)->after('supplier_amount');
            $table->decimal('markup_percent', 6, 2)->nullable()->after('supplier_taxes');
        });
    }

    public function down(): void
    {
        Schema::table('offline_invoices', function (Blueprint $table) {
            $table->dropColumn(['supplier_taxes', 'markup_percent']);
        });
    }
};
