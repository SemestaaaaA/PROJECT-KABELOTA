<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Tambahkan ke pengalaman" (hire_to_experience): when the talent copied a hire into their profile projects.
 * The marker lives on the hiring record, not on the project, because the profile builder rebuilds all project
 * rows on every save; this way a hire is never added twice.
 */
return new class extends Migration
{
    private const TABLES = ['recruitment_offers', 'job_applications'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->timestamp('experience_added_at')->nullable());
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('experience_added_at'));
        }
    }
};
