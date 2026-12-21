<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offline_invoices', function (Blueprint $table) {
            // Card / UPI / payment-link charges passed on to the customer;
            // printed inside "Taxes & Fees".
            // Typed as a % (Razorpay's rate) of what the customer pays;
            // the ₹ amount is worked out and saved beside it.
            $table->decimal('payment_charges_percent', 5, 2)->default(0)->after('supplier_taxes');
            $table->decimal('payment_charges', 12, 2)->default(0)->after('payment_charges_percent');
        });
    }

    public function down(): void
    {
        Schema::table('offline_invoices', function (Blueprint $table) {
            $table->dropColumn(['payment_charges_percent', 'payment_charges']);
        });
    }
};
