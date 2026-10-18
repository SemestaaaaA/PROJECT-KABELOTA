<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // War Tender (war_tender): one paid tender with many positions. Each position is a job_postings row with
        // tender_id (see the next migration), so applying, job offers, contact and history reuse the posting flow.
        Schema::create('tenders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->string('project_name', 200);
            $table->text('description');
            $table->string('location');
            // draf, menunggu, perlu_revisi, aktif, ditutup, kedaluwarsa, dibatalkan, ditolak (App\Models\Tender::STATUSES)
            $table->string('status', 20)->default('draf')->index();
            // A draft holds the current estimate; submitting stores what the company pays (never recomputed after).
            $table->unsignedInteger('price')->default(0);
            $table->unsignedSmallInteger('days')->default(30);
            // Positions (people) the payment covers: whole blocks of tender_max_positions. A revision stays within it.
            $table->unsignedSmallInteger('paid_positions')->nullable();
            $table->string('payment_proof_path')->nullable(); // private disk
            $table->string('document_path')->nullable();      // private disk, PDF
            $table->unsignedInteger('queue_number')->nullable();
            $table->text('revision_note')->nullable();
            $table->text('reject_reason')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->date('closes_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->text('closed_note')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenders');
    }
};
