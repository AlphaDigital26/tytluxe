<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offline_invoices', function (Blueprint $table) {
            // 2 = the website's rules (hotel markup on price + taxes, GST slab
            // on the hotel's own price, payment charges grossed up). Invoices
            // already issued stay on 1, so re-saving one (emailing,
            // cancelling) never changes its total.
            $table->unsignedTinyInteger('pricing_version')->default(2)->after('payment_charges');
        });
        DB::table('offline_invoices')->update(['pricing_version' => 1]);
    }

    public function down(): void
    {
        Schema::table('offline_invoices', function (Blueprint $table) {
            $table->dropColumn('pricing_version');
        });
    }
};
