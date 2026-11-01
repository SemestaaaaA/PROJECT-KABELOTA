<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // sha256 of the uploaded transfer slip: the same file cannot pay for two packages. Old rows stay NULL.
        Schema::hasColumn('profile_listing_purchases', 'proof_hash') || Schema::table('profile_listing_purchases', function (Blueprint $table) {
            $table->string('proof_hash', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('profile_listing_purchases', function (Blueprint $table) {
            $table->dropUnique(['proof_hash']);
            $table->dropColumn('proof_hash');
        });
    }
};
