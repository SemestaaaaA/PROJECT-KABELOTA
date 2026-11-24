<?php

namespace Tests\Feature;

use App\Models\Certification;
use App\Models\Talent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * UU PDP: one SKK per talent and no scans. The registration number and the admin LPJK check came back later
 * (SkkVerificationTest); what stays minimised is tested here.
 */
class SkkMinimisationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function payload(array $skk): array
    {
        return [
            'type' => 'alumni', 'name' => 'Sari Uji, S.T.', 'phone' => '081200000001', 'email' => 'sari@contoh.id', 'city' => 'Palu',
            'concentration' => 'Struktur', 'graduation_year' => 2018, 'experience_since' => 2018,
            'availability' => 'tersedia', 'preferred_locations' => ['Palu'], 'consent' => '1', 'skk' => $skk,
        ];
    }

    private function entry(int $jenjang = 7): array
    {
        return ['jabatan_kerja' => 'Ahli Teknik Jembatan', 'jenjang' => $jenjang, 'expires_at' => now()->addYears(2)->toDateString()];
    }

    public function test_profile_saves_one_skk_and_ignores_a_scan(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['role' => 'talenta']);

        $this->actingAs($user)->get(route('profile.edit'))->assertOk()
            ->assertSee('Tambah SKK')->assertDontSee('Scan SKK')
            ->assertDontSee('Hapus sertifikat ini')->assertSee('Jabatan kerja')->assertSee('Berlaku sampai');

        $this->post('/profil', $this->payload([$this->entry()]) + [
            'skk_barcode' => UploadedFile::fake()->image('qr.png', 200, 200),
            'skk_scan' => UploadedFile::fake()->create('skk.pdf', 100, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $talent = Talent::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(7, (int) $talent->certifications()->sole()->jenjang);
        $this->assertFalse(Schema::hasColumn('talents', 'skk_scan_path'));
        $this->assertSame([], Storage::disk('local')->allFiles('documents'));
        $this->get(route('talents.show', $talent))->assertOk()->assertDontSee('No. Reg')->assertDontSee('SKK-001')->assertDontSee('Scan SKK');
    }

    public function test_profile_rejects_more_than_five_skk(): void
    {
        $user = User::factory()->create(['role' => 'talenta']);

        $this->actingAs($user)->post('/profil', $this->payload(array_map(fn ($l) => $this->entry($l), [4, 5, 6, 7, 8, 9])))->assertSessionHasErrors(['skk' => 'SKK paling banyak 5.']);
        $this->assertNull(Talent::where('user_id', $user->id)->first());
    }

    public function test_migration_keeps_the_highest_skk_and_deletes_scans(): void
    {
        Storage::fake('local');
        (require database_path('migrations/2026_10_21_000001_drop_skk_registration_number.php'))->down();
        $restore = require database_path('migrations/2026_10_19_000007_restore_skk_verification.php');
        $restore->down();
        $migration = require database_path('migrations/2026_10_19_000005_minimise_skk_data.php');
        $migration->down();

        $talent = Talent::factory()->create();
        DB::table('talents')->where('id', $talent->id)->update(['skk_scan_path' => 'documents/skk_scan/a.pdf', 'skk_verified_at' => now(), 'skk_review_note' => 'Buram.']);
        Storage::disk('local')->put('documents/skk_scan/a.pdf', 'scan');
        Storage::disk('local')->put('documents/skk_scan/yatim.pdf', 'scan lama');
        Storage::disk('local')->put('documents/cv/cv.pdf', 'cv');
        $row = fn (int $jenjang, string $expires) => DB::table('certifications')->insertGetId([
            'talent_id' => $talent->id, 'jabatan_kerja' => 'Ahli Geoteknik', 'jenjang' => $jenjang, 'registration_number' => 'REG-'.$jenjang.$expires,
            'issued_at' => '2020-01-01', 'expires_at' => $expires, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $row(7, '2030-01-01');
        $row(8, '2027-01-01');
        $kept = $row(8, '2029-01-01');
        $other = Talent::factory()->create();
        $single = DB::table('certifications')->insertGetId([
            'talent_id' => $other->id, 'jabatan_kerja' => 'Ahli Teknik Jalan', 'jenjang' => 6, 'registration_number' => 'REG-X',
            'issued_at' => '2020-01-01', 'expires_at' => '2028-01-01', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $migration->up();

        $this->assertSame([$kept], Certification::where('talent_id', $talent->id)->pluck('id')->all());
        $this->assertTrue(Certification::whereKey($single)->exists());
        $this->assertFalse(Schema::hasColumn('certifications', 'registration_number'));
        foreach (['skk_scan_path', 'skk_verified_at', 'skk_review_note'] as $column) {
            $this->assertFalse(Schema::hasColumn('talents', $column));
        }
        Storage::disk('local')->assertMissing('documents/skk_scan/a.pdf');
        Storage::disk('local')->assertMissing('documents/skk_scan/yatim.pdf');
        Storage::disk('local')->assertExists('documents/cv/cv.pdf');

        $restore->up();
        $this->assertTrue(Schema::hasColumn('certifications', 'registration_number'));
        $this->assertSame([$kept], Certification::where('talent_id', $talent->id)->pluck('id')->all());
    }

    public function test_no_scan_files_are_served(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $talent = Talent::factory()->create();

        $this->actingAs($admin)->get(route('admin.file', ['skk', $talent->id]))->assertNotFound();
        $this->get(route('talents.document', [$talent, 'skk']))->assertNotFound();
        $this->get('/admin/talent')->assertOk()->assertDontSee('Scan SKK');
    }

    public function test_no_page_claims_numbers_are_listed_for_companies(): void
    {
        foreach (['home', 'companies', 'for-talents'] as $page) {
            $this->get(route($page))->assertOk()->assertDontSee('nomor registrasi SKK tercantum')->assertDontSee('siap dicek ke sistem LPJK');
        }
    }
}
