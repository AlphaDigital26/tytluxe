<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('whatsapp_ticket_status', 255)->nullable();
            $table->timestamp('whatsapp_ticket_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['whatsapp_ticket_status', 'whatsapp_ticket_sent_at']);
        });
    }
};
