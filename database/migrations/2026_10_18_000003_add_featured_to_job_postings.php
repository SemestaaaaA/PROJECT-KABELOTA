<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lowongan Disorot (featured_listing): paid at posting time, leads /lowongan until featured_until (= closes_at).
        Schema::table('job_postings', function (Blueprint $table) {
            $table->boolean('is_featured')->default(false)->after('days');
            $table->date('featured_until')->nullable()->after('is_featured');
            $table->index(['is_featured', 'featured_until']);
        });
    }

    public function down(): void
    {
        Schema::table('job_postings', function (Blueprint $table) {
            $table->dropIndex(['is_featured', 'featured_until']);
            $table->dropColumn(['is_featured', 'featured_until']);
        });
    }
};
