<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat pendidikan (up to 6 rows per talent). Talents had no education columns before, only the implied
 * "Jurusan Teknik Sipil, Universitas Tadulako" shown on every profile and talents.graduation_year (alumni).
 * Each existing talent gets that as one S1 row: the year for alumni, empty (sedang menempuh) for students.
 * talents.graduation_year stays: the search list, the profile header and the status switch still read it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('talent_educations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('talent_id')->constrained('talents')->cascadeOnDelete();
            $table->string('level', 4);
            $table->string('major', 120);
            $table->string('institution', 120)->nullable();
            $table->unsignedSmallInteger('graduation_year')->nullable();
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['talent_id', 'level']);
        });

        $now = now();
        DB::table('talents')->select(['id', 'type', 'graduation_year'])->orderBy('id')->chunk(500, function ($talents) use ($now) {
            DB::table('talent_educations')->insert($talents->map(fn ($t) => [
                'talent_id' => $t->id, 'level' => 'S1', 'major' => 'Teknik Sipil', 'institution' => 'Universitas Tadulako',
                'graduation_year' => $t->type === 'alumni' ? $t->graduation_year : null, 'sort_order' => 0,
                'created_at' => $now, 'updated_at' => $now,
            ])->all());
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('talent_educations');
    }
};
