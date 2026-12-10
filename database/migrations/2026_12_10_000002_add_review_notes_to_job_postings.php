<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Admin feedback on a waiting posting: "Minta revisi" (company fixes and resends) or "Tolak" (final, with reason).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_postings', function (Blueprint $table) {
            $table->text('revision_note')->nullable()->after('status');
            $table->text('reject_reason')->nullable()->after('revision_note');
        });
    }

    public function down(): void
    {
        Schema::table('job_postings', function (Blueprint $table) {
            $table->dropColumn(['revision_note', 'reject_reason']);
        });
    }
};
