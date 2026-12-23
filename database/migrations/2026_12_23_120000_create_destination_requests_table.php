<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Don't see your destination? Let us know" in the hotel search dropdown:
 * one row per place guests asked for, counted, so the team can add it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('destination_requests', function (Blueprint $table) {
            $table->id();
            $table->string('query', 100);
            $table->string('query_key', 100)->unique(); // lowercased, single spaces
            $table->unsignedInteger('times_requested')->default(1);
            $table->foreignId('last_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_requested_at')->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('destination_requests');
    }
};
