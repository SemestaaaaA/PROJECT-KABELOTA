<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Rekomendasi HMTS (endorsement): set by an admin; the note is the public quote shown on the profile.
        Schema::table('talents', function (Blueprint $table) {
            $table->string('endorsed_by', 120)->nullable()->after('skk_review_note');
            $table->string('endorsement_note', 300)->nullable()->after('endorsed_by');
            $table->timestamp('endorsed_at')->nullable()->after('endorsement_note')->index();
        });
    }

    public function down(): void
    {
        Schema::table('talents', function (Blueprint $table) {
            $table->dropIndex(['endorsed_at']);
            $table->dropColumn(['endorsed_by', 'endorsement_note', 'endorsed_at']);
        });
    }
};
