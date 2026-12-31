<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Whether the invoice went out on WhatsApp (hotel_invoice / flight_invoice templates). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('whatsapp_invoice_status', 255)->nullable();
            $table->timestamp('whatsapp_invoice_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['whatsapp_invoice_status', 'whatsapp_invoice_sent_at']);
        });
    }
};
