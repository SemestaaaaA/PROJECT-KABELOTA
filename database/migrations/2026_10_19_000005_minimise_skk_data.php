<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * UU PDP data minimisation: Kabelota no longer collects SKK scans or registration numbers, and the admin
 * SKK verification is gone. Each talent keeps one SKK (highest jenjang, then latest expiry).
 * Deleted rows, numbers and scan files cannot come back; down() only restores the empty columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        $keep = [];
        $drop = [];
        foreach (DB::table('certifications')->orderBy('talent_id')->orderByDesc('jenjang')->orderByDesc('expires_at')->orderByDesc('id')->cursor() as $c) {
            if (isset($keep[$c->talent_id])) {
                $drop[] = $c->id;
            } else {
                $keep[$c->talent_id] = $c->id;
            }
        }
        foreach (array_chunk($drop, 500) as $ids) {
            DB::table('certifications')->whereIn('id', $ids)->delete();
        }

        // The rejection log copied the admin's review note; the process is gone, so is its trail.
        DB::table('admin_activities')->whereIn('action', ['skk_verified', 'skk_rejected'])->delete();

        if (Schema::hasColumn('talents', 'skk_scan_path')) {
            $disk = Storage::disk('local');
            DB::table('talents')->whereNotNull('skk_scan_path')->orderBy('id')->pluck('skk_scan_path')
                ->chunk(200)->each(fn ($paths) => $disk->delete($paths->all()));
            // Files replaced by older uploads that no row points to any more.
            $disk->deleteDirectory('documents/skk_scan');

            Schema::table('talents', fn (Blueprint $t) => $t->dropColumn(['skk_scan_path', 'skk_verified_at', 'skk_review_note']));
        }

        if (Schema::hasColumn('certifications', 'registration_number')) {
            Schema::table('certifications', fn (Blueprint $t) => $t->dropColumn('registration_number'));
        }
    }

    public function down(): void
    {
        Schema::table('talents', function (Blueprint $t) {
            $t->string('skk_scan_path')->nullable()->after('cv_path');
            $t->timestamp('skk_verified_at')->nullable()->after('transcript_path');
            $t->string('skk_review_note')->nullable()->after('skk_verified_at');
        });
        Schema::table('certifications', fn (Blueprint $t) => $t->string('registration_number')->nullable()->after('jenjang'));
    }
};
