<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin SKK verification is back, without scans and with one SKK per talent: the talent enters the registration
 * number so the admin can check it on the LPJK site. The number is stored encrypted (Eloquent "encrypted" cast,
 * hence text) and is never shown to companies. Values removed by 2026_10_19_000005 do not come back.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('certifications', 'registration_number')) {
            Schema::table('certifications', fn (Blueprint $t) => $t->text('registration_number')->nullable()->after('jenjang'));
        }
        if (! Schema::hasColumn('talents', 'skk_verified_at')) {
            Schema::table('talents', function (Blueprint $t) {
                $t->timestamp('skk_verified_at')->nullable()->after('transcript_path');
                $t->string('skk_review_note', 300)->nullable()->after('skk_verified_at');
            });
        }
    }

    public function down(): void
    {
        Schema::table('talents', fn (Blueprint $t) => $t->dropColumn(['skk_verified_at', 'skk_review_note']));
        Schema::table('certifications', fn (Blueprint $t) => $t->dropColumn('registration_number'));
    }
};
