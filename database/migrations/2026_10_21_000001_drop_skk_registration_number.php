<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SKK is now proven by the barcode/QR image only (certifications.barcode_path). The registration number is
 * no longer collected, so as data minimisation every stored value is NULLed first, then the column is dropped.
 * IRREVERSIBLE for the values: down() only re-adds an empty nullable column, the numbers cannot come back.
 *
 * Existing SKKs without a barcode image are kept (never deleted) but lose their verification: there is nothing
 * left to compare, so they show "Belum diverifikasi" until the talent uploads the barcode.
 * certifications.barcode_reminded_at only throttles the "unggah barcode" reminder of kabelota:remind-skk.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('certifications', 'barcode_reminded_at')) {
            Schema::table('certifications', fn (Blueprint $t) => $t->timestamp('barcode_reminded_at')->nullable());
        }

        DB::table('talents')->whereNotNull('skk_verified_at')
            ->whereIn('id', DB::table('certifications')->whereNull('barcode_path')->select('talent_id'))
            ->update(['skk_verified_at' => null]);

        if (Schema::hasColumn('certifications', 'registration_number')) {
            DB::table('certifications')->whereNotNull('registration_number')->update(['registration_number' => null]);
            Schema::table('certifications', fn (Blueprint $t) => $t->dropColumn('registration_number'));
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('certifications', 'registration_number')) {
            Schema::table('certifications', fn (Blueprint $t) => $t->text('registration_number')->nullable()->after('jenjang'));
        }
        if (Schema::hasColumn('certifications', 'barcode_reminded_at')) {
            Schema::table('certifications', fn (Blueprint $t) => $t->dropColumn('barcode_reminded_at'));
        }
    }
};
