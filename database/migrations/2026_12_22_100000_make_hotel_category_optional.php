<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A hotel's category is now its home page collection ("Find Your Perfect
 * Stay" tiles), picked by the admin — and a hotel may be in none. TripJack
 * hotels were all saved as City Luxury automatically (nobody chose it), so
 * they start in no collection; hotels added by hand keep their category.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotels', function (Blueprint $table) {
            $table->enum('category', ['beach_resort', 'city_luxury', 'honeymoon', 'family_friendly'])->nullable()->change();
        });

        DB::table('hotels')->where('source', 'tripjack')->update(['category' => null]);
    }

    public function down(): void
    {
        DB::table('hotels')->whereNull('category')->update(['category' => 'city_luxury']);

        Schema::table('hotels', function (Blueprint $table) {
            $table->enum('category', ['beach_resort', 'city_luxury', 'honeymoon', 'family_friendly'])->nullable(false)->change();
        });
    }
};
