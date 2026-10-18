<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_postings', function (Blueprint $table) {
            // Cascade, not nullOnDelete: a position whose tender is gone must never turn into a normal posting
            // (tender_id null) and show up in the public lists. Deleting a tender removes its positions and their
            // applications with it, the same way deleting a company removes its postings.
            $table->foreignId('tender_id')->nullable()->after('company_id')->constrained()->cascadeOnDelete();
            $table->string('group', 12)->nullable()->after('tender_id'); // ahli | sub_ahli | pendukung
            $table->string('education', 120)->nullable();
            $table->string('skk_field', 160)->nullable();
            $table->unsignedTinyInteger('skk_level')->nullable(); // 7 Muda, 8 Madya, 9 Utama; null = Non SKK
            $table->unsignedTinyInteger('experience_years')->nullable();
            $table->unsignedSmallInteger('quota')->default(1);
            $table->unsignedSmallInteger('filled_count')->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('job_postings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tender_id');
            $table->dropColumn(['group', 'education', 'skk_field', 'skk_level', 'experience_years', 'quota', 'filled_count', 'sort_order']);
        });
    }
};
