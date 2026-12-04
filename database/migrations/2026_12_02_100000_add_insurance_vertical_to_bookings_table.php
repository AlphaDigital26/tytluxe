<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Travel insurance bookings (TripJack TripSafe API): a new "insurance"
 * booking type and one JSON column holding the search, the chosen plan, the
 * travellers and TripJack's latest booking details (policy numbers).
 * Cover dates use check_in / check_out.
 */
return new class extends Migration
{
    protected array $verticals = ['hotel', 'flight', 'package', 'cab', 'insurance'];

    protected array $previousVerticals = ['hotel', 'flight', 'package', 'cab'];

    public function up(): void
    {
        $this->setVerticalEnum($this->verticals);

        Schema::table('bookings', function (Blueprint $table) {
            $table->json('insurance_details')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('insurance_details');
        });

        DB::table('bookings')->where('vertical', 'insurance')->delete();
        $this->setVerticalEnum($this->previousVerticals);
    }

    protected function setVerticalEnum(array $verticals): void
    {
        $quoted = collect($verticals)->map(fn ($v) => "'{$v}'")->implode(', ');

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE bookings MODIFY vertical ENUM({$quoted}) NOT NULL");

            return;
        }

        // SQLite (tests): keep each row's value while the column is rebuilt.
        Schema::table('bookings', fn (Blueprint $table) => $table->string('vertical_tmp')->nullable());
        DB::table('bookings')->update(['vertical_tmp' => DB::raw('vertical')]);
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex(['vertical']);
            $table->dropColumn('vertical');
        });
        Schema::table('bookings', fn (Blueprint $table) => $table->enum('vertical', $verticals)->default('hotel')->index());
        DB::table('bookings')->update(['vertical' => DB::raw('vertical_tmp')]);
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn('vertical_tmp'));
    }
};
