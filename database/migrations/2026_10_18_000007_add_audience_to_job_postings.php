<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Who may apply: mahasiswa, alumni, or semua. Set by the server from the package when a posting is created.
        Schema::table('job_postings', function (Blueprint $table) {
            $table->string('audience', 10)->default('semua')->after('package');
        });

        // Existing postings follow their package: Magang for students, Tenaga Ahli for graduates, Reguler for both.
        DB::table('job_postings')->where('package', 'magang')->update(['audience' => 'mahasiswa']);
        DB::table('job_postings')->where('package', 'tenaga_ahli')->update(['audience' => 'alumni']);
        DB::table('job_postings')->where('package', 'reguler')->update(['audience' => 'semua']);
    }

    public function down(): void
    {
        Schema::table('job_postings', function (Blueprint $table) {
            $table->dropColumn('audience');
        });
    }
};
