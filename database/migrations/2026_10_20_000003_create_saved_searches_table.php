<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Pencarian tersimpan (saved_searches add-on): filters of /talenta plus the daily digest cursor. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_searches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name', 60);
            $table->json('filters');
            $table->timestamp('last_notified_at')->nullable();
            $table->unsignedBigInteger('last_notified_talent_id')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['active', 'company_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_searches');
    }
};
