<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The title (Mr, Mrs, Ms, Master, Miss) a guest was saved with from a review page. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_travellers', function (Blueprint $table) {
            $table->string('title', 10)->nullable()->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('user_travellers', function (Blueprint $table) {
            $table->dropColumn('title');
        });
    }
};
