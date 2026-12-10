<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Not every student is from civil engineering: "Mahasiswa Teknik Sipil, konsentrasi X" becomes "Mahasiswa, konsentrasi X".
return new class extends Migration
{
    public function up(): void
    {
        DB::table('talents')->where('headline', 'like', 'Mahasiswa Teknik Sipil%')->orderBy('id')->each(function ($t) {
            DB::table('talents')->where('id', $t->id)->update(['headline' => 'Mahasiswa'.substr($t->headline, strlen('Mahasiswa Teknik Sipil'))]);
        });
    }

    public function down(): void {}
};
