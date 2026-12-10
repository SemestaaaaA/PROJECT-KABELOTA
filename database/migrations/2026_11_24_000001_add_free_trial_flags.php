<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Mode gratis (FreeMode): lowongan dan masa tayang profil yang dibuat tanpa bayar selama masa coba.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_postings', function (Blueprint $table) {
            $table->boolean('free_trial')->default(false)->after('paid_with_credit');
        });
        Schema::table('profile_listings', function (Blueprint $table) {
            $table->boolean('free_trial')->default(false)->after('ends_at');
        });
    }

    public function down(): void
    {
        Schema::table('job_postings', fn (Blueprint $table) => $table->dropColumn('free_trial'));
        Schema::table('profile_listings', fn (Blueprint $table) => $table->dropColumn('free_trial'));
    }
};
