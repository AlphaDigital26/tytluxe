<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Invoices for hotels and flights the team books offline for a customer
 * (outside the website). Kept apart from `bookings`, so nothing here ever
 * talks to TripJack or sends website booking emails.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offline_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->enum('type', ['hotel', 'flight'])->index();
            $table->date('invoice_date');

            // Billed to
            $table->string('customer_name');
            $table->string('customer_email')->nullable();
            $table->string('customer_phone')->nullable();
            $table->string('customer_address', 500)->nullable();
            $table->string('company_name')->nullable();
            $table->string('company_gstin', 20)->nullable();

            // Hotel stay or flight details, and the travellers (name, type, ticket no.)
            $table->json('details')->nullable();
            $table->json('travellers')->nullable();
            $table->date('travel_date')->nullable()->index();

            // Charges (INR)
            $table->decimal('supplier_amount', 12, 2)->default(0);
            $table->decimal('service_fee', 12, 2)->default(0);
            $table->decimal('gst_rate', 5, 2)->default(18);
            $table->decimal('gst_amount', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);

            // Payment received
            $table->enum('payment_status', ['paid', 'partly_paid', 'unpaid'])->default('paid');
            $table->decimal('amount_paid', 12, 2)->default(0);
            $table->string('payment_mode')->nullable();
            $table->date('payment_date')->nullable();
            $table->string('payment_reference')->nullable();

            $table->text('notes')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamp('emailed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offline_invoices');
    }
};
