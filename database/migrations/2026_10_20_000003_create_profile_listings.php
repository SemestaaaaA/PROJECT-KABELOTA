<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tayang profil berbayar (paid_listing): a talent buys a package of listing credits by bank transfer.
        // MySQL DDL is not transactional: a rerun after a half-finished run skips what already exists.
        Schema::hasTable('profile_listing_purchases') || Schema::create('profile_listing_purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('talent_id')->constrained('talents')->cascadeOnDelete();
            $table->unsignedTinyInteger('quantity')->default(5);
            $table->unsignedInteger('price'); // what was paid, fixed when the purchase is sent
            $table->string('status', 20)->default('menunggu')->index(); // menunggu, disetujui, ditolak
            $table->string('proof_path')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->string('reject_reason', 300)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // One row per activated credit: the profile is boosted while starts_at <= now < ends_at.
        Schema::hasTable('profile_listings') || Schema::create('profile_listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('talent_id')->constrained('talents')->cascadeOnDelete();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('expired_notified_at')->nullable();
            $table->timestamps();
            $table->index(['talent_id', 'ends_at']);
        });

        // Balance, changed only by App\Support\PaidListing (approve adds, activate spends one with a guarded UPDATE).
        Schema::hasColumn('talents', 'listing_credits') || Schema::table('talents', function (Blueprint $table) {
            $table->unsignedInteger('listing_credits')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('talents', function (Blueprint $table) {
            $table->dropColumn('listing_credits');
        });
        Schema::dropIfExists('profile_listings');
        Schema::dropIfExists('profile_listing_purchases');
    }
};
