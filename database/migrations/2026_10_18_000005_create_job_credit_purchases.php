<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bundel lowongan prabayar (job_bundle): a company buys 5 or 10 credits by bank transfer; an admin approves.
        Schema::create('job_credit_purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('quantity');
            $table->unsignedInteger('price');
            $table->unsignedTinyInteger('discount_percent')->default(0);
            $table->string('status', 20)->default('menunggu')->index(); // menunggu, disetujui, ditolak
            $table->string('proof_path')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Balance, changed only by JobCredits (approve adds, a posting spends one, rejecting that posting refunds it).
        Schema::table('companies', function (Blueprint $table) {
            $table->unsignedInteger('job_credits')->default(0);
        });

        Schema::table('job_postings', function (Blueprint $table) {
            $table->boolean('paid_with_credit')->default(false)->after('price');
        });
    }

    public function down(): void
    {
        Schema::table('job_postings', function (Blueprint $table) {
            $table->dropColumn('paid_with_credit');
        });
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('job_credits');
        });
        Schema::dropIfExists('job_credit_purchases');
    }
};
