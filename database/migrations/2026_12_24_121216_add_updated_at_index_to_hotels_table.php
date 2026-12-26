<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every 5 minutes hotels:search-index asks for "hotels changed since the last
 * run"; without this index that reads the whole hotels table each time.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('hotels', 'hotels_updated_at_index')) {
            Schema::table('hotels', fn (Blueprint $table) => $table->index('updated_at'));
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('hotels', 'hotels_updated_at_index')) {
            Schema::table('hotels', fn (Blueprint $table) => $table->dropIndex(['updated_at']));
        }
    }
};
