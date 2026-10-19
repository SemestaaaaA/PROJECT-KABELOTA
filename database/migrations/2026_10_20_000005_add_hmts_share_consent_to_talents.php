<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Optional, separate consent to share name, graduation year, concentration and HMTS status with HMTS alumni records. Off by default. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('talents', fn (Blueprint $t) => $t->boolean('hmts_share_consent')->default(false)->after('hmts_position'));
    }

    public function down(): void
    {
        Schema::table('talents', fn (Blueprint $t) => $t->dropColumn('hmts_share_consent'));
    }
};
