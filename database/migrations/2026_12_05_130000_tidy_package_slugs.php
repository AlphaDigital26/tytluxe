<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Packages whose web address was typed as the title ("Thailand Escape —
 * … 4N/5D") gave a 404 page: turn each into a proper slug, kept unique.
 * Proper slugs are left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        $taken = DB::table('packages')->pluck('slug')->all();

        foreach (DB::table('packages')->select('id', 'slug', 'title')->orderBy('id')->get() as $p) {
            $clean = Str::slug((string) $p->slug) ?: Str::slug((string) $p->title) ?: 'package-'.$p->id;
            if ($clean === $p->slug) {
                continue;
            }
            $slug = $clean;
            for ($n = 2; in_array($slug, $taken, true); $n++) {
                $slug = $clean.'-'.$n;
            }
            DB::table('packages')->where('id', $p->id)->update(['slug' => $slug]);
            $taken[] = $slug;
        }
    }

    public function down(): void
    {
        // Old addresses were broken; nothing to restore.
    }
};
