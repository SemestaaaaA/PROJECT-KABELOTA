<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** sha256 of the uploaded transfer slip on every paid flow (K-15), like profile_listing_purchases. Old rows stay NULL. */
    private const COLUMNS = ['job_postings' => 'payment_proof_hash', 'job_credit_purchases' => 'proof_hash', 'tenders' => 'payment_proof_hash'];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            Schema::hasColumn($table, $column) || Schema::table($table, function (Blueprint $t) use ($column) {
                $t->string($column, 64)->nullable()->unique();
            });
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            Schema::table($table, function (Blueprint $t) use ($column) {
                $t->dropUnique([$column]);
                $t->dropColumn($column);
            });
        }
    }
};
