<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL DDL is not transactional: a rerun after a half-finished run skips what already exists.
        Schema::hasTable('testimonials') || Schema::create('testimonials', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('role', 160);
            $table->string('kind', 20)->default('alumni'); // alumni, mahasiswa, perusahaan
            $table->string('photo_path')->nullable();
            $table->decimal('rating', 2, 1);
            $table->string('quote', 280);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->boolean('is_sample')->default(false); // contoh awal, ganti dengan testimoni asli
            $table->string('status', 20)->default('disetujui')->index(); // menunggu, disetujui, ditolak
            $table->foreignId('submitted_by_user_id')->nullable()->unique()->constrained('users')->cascadeOnDelete();
            $table->string('reject_reason', 300)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'is_visible', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('testimonials');
    }
};
