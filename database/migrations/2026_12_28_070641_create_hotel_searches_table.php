<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What guests search in the hotel search box: one row per typed text and
     * what it opened (a city, state, area, landmark or hotel), counted. An
     * empty target means it found nothing.
     */
    public function up(): void
    {
        Schema::create('hotel_searches', function (Blueprint $table) {
            $table->id();
            $table->string('term', 100);
            $table->string('target', 150)->default('');
            $table->string('label', 150)->nullable();
            $table->unsignedInteger('searches')->default(0);
            $table->timestamp('last_searched_at')->nullable()->index();
            $table->timestamps();

            $table->unique(['term', 'target']);
            $table->index('target');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_searches');
    }
};
