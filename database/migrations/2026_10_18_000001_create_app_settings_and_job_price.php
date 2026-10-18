<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Admin overrides of config values (e.g. 'job_prices'); a missing key means "use config/kabelota.php".
        Schema::create('app_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80)->unique();
            $table->json('value');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // The amount the company paid, fixed when the posting is created: later price changes never rewrite history.
        Schema::table('job_postings', function (Blueprint $table) {
            $table->unsignedInteger('price')->nullable()->after('package');
        });

        // Postings made before this column were charged the config price of their package.
        foreach (config('kabelota.packages') as $package => $data) {
            DB::table('job_postings')->where('package', $package)->whereNull('price')->update(['price' => $data['price']]);
        }
    }

    public function down(): void
    {
        Schema::table('job_postings', function (Blueprint $table) {
            $table->dropColumn('price');
        });
        Schema::dropIfExists('app_settings');
    }
};
