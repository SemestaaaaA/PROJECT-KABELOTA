<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL DDL is not transactional: a rerun after a half-finished run skips what already exists.
        Schema::hasTable('partner_logos') || Schema::create('partner_logos', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('logo_path'); // disk "public" or a static path starting with /images/
            $table->string('logo_dark_path')->nullable(); // white version for dark mode
            $table->string('url', 255)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->timestamps();
            $table->index(['is_visible', 'sort_order']);
        });

        if (DB::table('partner_logos')->doesntExist()) {
            $now = now();
            foreach ([
                ['PT IKBATEK Kosong Empat', '/images/brand/ipbatek.png', '/images/brand/ipbatek-putih.png'],
                ['Universitas Tadulako', '/images/brand/untad.webp', null],
                ['HMTS Universitas Tadulako', '/images/brand/hmts.webp', null],
            ] as $i => [$name, $logo, $dark]) {
                DB::table('partner_logos')->insert([
                    'name' => $name, 'logo_path' => $logo, 'logo_dark_path' => $dark,
                    'sort_order' => $i + 1, 'is_visible' => true, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_logos');
    }
};
