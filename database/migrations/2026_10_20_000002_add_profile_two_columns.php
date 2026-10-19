<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Profil talenta, bagian 2. Every new column is nullable or has a default, so existing rows stay valid:
 * - talents.preferred_location_other: the typed "Lainnya" placement (also kept in preferred_locations), for the filter.
 * - talents.linkedin_url / website_url: optional links, shown to signed-in companies only.
 * - talents.show_ring: the optional #OpenToWork / #InternForHired ring around the photo (off by default).
 * - certifications.barcode_path / barcode_mime: the SKK barcode/QR image, encrypted on the private disk.
 * - talent_educations.level widens from 4 to 10 characters for "Vokasi" (D4 fits already); values are unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('talents', function (Blueprint $t) {
            $t->string('preferred_location_other', 60)->nullable()->after('preferred_locations');
            $t->string('linkedin_url', 200)->nullable()->after('bio');
            $t->string('website_url', 200)->nullable()->after('linkedin_url');
            $t->boolean('show_ring')->default(false)->after('is_visible');
        });
        Schema::table('certifications', function (Blueprint $t) {
            $t->string('barcode_path')->nullable()->after('registration_number');
            $t->string('barcode_mime', 40)->nullable()->after('barcode_path');
        });
        Schema::table('talent_educations', fn (Blueprint $t) => $t->string('level', 10)->change());
    }

    public function down(): void
    {
        // talent_educations.level stays 10 wide: narrowing it again could cut stored "Vokasi" values.
        Schema::table('certifications', fn (Blueprint $t) => $t->dropColumn(['barcode_path', 'barcode_mime']));
        Schema::table('talents', fn (Blueprint $t) => $t->dropColumn(['preferred_location_other', 'linkedin_url', 'website_url', 'show_ring']));
    }
};
