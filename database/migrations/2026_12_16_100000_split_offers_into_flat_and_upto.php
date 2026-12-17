<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Offers are now FLAT or UP TO. A percentage offer with a maximum discount
 * is an UP TO offer; any other offer is FLAT and has no maximum.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('offers')->where('discount_type', 'percentage')->where('max_discount', '>', 0)
            ->update(['is_upto' => true]);
        DB::table('offers')->where(fn ($q) => $q->where('discount_type', '!=', 'percentage')->orWhereNull('max_discount')->orWhere('max_discount', '<=', 0))
            ->update(['is_upto' => false]);
        DB::table('offers')->where('is_upto', false)->update(['max_discount' => null]);
    }

    public function down(): void
    {
        // Nothing to undo: the columns are unchanged.
    }
};
