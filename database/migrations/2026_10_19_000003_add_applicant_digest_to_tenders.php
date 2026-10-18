<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenders', function (Blueprint $table) {
            // Last "pelamar baru" digest sent to the company: at most one email per tender per 6 hours (TenderDigest).
            $table->timestamp('last_applicant_digest_at')->nullable()->after('closed_note');
        });
    }

    public function down(): void
    {
        Schema::table('tenders', function (Blueprint $table) {
            $table->dropColumn('last_applicant_digest_at');
        });
    }
};
