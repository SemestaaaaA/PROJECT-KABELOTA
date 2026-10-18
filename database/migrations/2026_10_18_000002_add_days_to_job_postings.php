<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Days on air the company paid for (custom_duration). Approval counts closes_at from this, not from config.
        Schema::table('job_postings', function (Blueprint $table) {
            $table->unsignedSmallInteger('days')->nullable()->after('price');
        });

        foreach (config('kabelota.packages') as $package => $data) {
            DB::table('job_postings')->where('package', $package)->whereNull('days')->update(['days' => $data['days']]);
        }
    }

    public function down(): void
    {
        Schema::table('job_postings', function (Blueprint $table) {
            $table->dropColumn('days');
        });
    }
};
