<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Shortlist perusahaan (shortlist add-on). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('talent_shortlists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('talent_id')->constrained('talents')->cascadeOnDelete();
            $table->string('note', 200)->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'talent_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('talent_shortlists');
    }
};
