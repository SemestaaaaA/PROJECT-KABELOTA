<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Set when the credit of a rejected or deleted waiting posting goes back to the company: at most once.
        Schema::table('job_postings', function (Blueprint $table) {
            $table->timestamp('credit_refunded_at')->nullable()->after('paid_with_credit');
        });
    }

    public function down(): void
    {
        Schema::table('job_postings', function (Blueprint $table) {
            $table->dropColumn('credit_refunded_at');
        });
    }
};
