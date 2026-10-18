<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenders', function (Blueprint $table) {
            // Highest application id already summarised in a digest: the next digest starts after it, so an
            // applicant created in the same second as a digest is never skipped (TenderDigest).
            $table->unsignedBigInteger('last_digest_application_id')->nullable()->after('last_applicant_digest_at');
        });
    }

    public function down(): void
    {
        Schema::table('tenders', function (Blueprint $table) {
            $table->dropColumn('last_digest_application_id');
        });
    }
};
