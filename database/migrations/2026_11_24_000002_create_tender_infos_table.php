<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Papan Info Tender: paket pengadaan Sulawesi Tengah dari SIRUP LKPP, diisi admin (manual atau impor CSV).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tender_infos', function (Blueprint $table) {
            $table->id();
            $table->string('kode_rup', 40)->nullable()->unique();
            $table->string('nama_paket', 500);
            $table->string('instansi', 200);
            $table->string('satuan_kerja', 200)->nullable();
            $table->string('lokasi', 80);
            $table->unsignedBigInteger('pagu')->nullable();
            $table->string('jenis_pengadaan', 60)->nullable();
            $table->string('metode_pemilihan', 80)->nullable();
            $table->string('sumber_dana', 60)->nullable();
            $table->string('waktu_pemilihan', 60)->nullable();
            $table->unsignedSmallInteger('tahun_anggaran');
            $table->string('sirup_url', 500)->nullable();
            $table->text('catatan')->nullable();
            $table->boolean('is_published')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_published', 'tahun_anggaran']);
            $table->index('lokasi');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tender_infos');
    }
};
