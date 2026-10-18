<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Resources\Talent\Pages\ListTalent;
use App\Filament\Resources\Talent\Widgets\TalentStats;
use App\Filament\Widgets\ActionQueue;
use App\Models\Certification;
use App\Models\Talent;
use App\Models\User;
use App\Notifications\SkkReviewed;
use App\Support\AdminAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** UU PDP: one self-declared SKK per talent, no scans, no registration numbers, no admin verification. */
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

    public function test_profile_saves_one_skk_and_ignores_number_and_scan(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['role' => 'talenta']);

        $this->actingAs($user)->get(route('profile.edit'))->assertOk()
            ->assertDontSee('Tambah SKK')->assertDontSee('Nomor registrasi')->assertDontSee('Scan SKK')
            ->assertDontSee('Hapus sertifikat ini')->assertSee('Jabatan kerja')->assertSee('Berlaku sampai');

        $this->post('/profil', $this->payload([$this->entry() + ['registration_number' => 'SKK-001']]) + [
            'skk_scan' => UploadedFile::fake()->create('skk.pdf', 100, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $talent = Talent::where('user_id', $user->id)->firstOrFail();
        $cert = $talent->certifications()->sole();
        $this->assertSame(7, (int) $cert->jenjang);
        $this->assertArrayNotHasKey('registration_number', $cert->getAttributes());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame(0, $user->fresh()->notifications()->count());
        $this->get(route('talents.show', $talent))->assertOk()->assertDontSee('No. Reg')->assertDontSee('SKK Terverifikasi')
            ->assertSee('Diisi sendiri oleh talenta');
    }

    public function test_profile_rejects_more_than_one_skk(): void
    {
        $user = User::factory()->create(['role' => 'talenta']);

        $this->actingAs($user)->post('/profil', $this->payload([$this->entry(7), $this->entry(8)]))->assertSessionHasErrors('skk');
        $this->assertNull(Talent::where('user_id', $user->id)->first());
    }

    public function test_migration_keeps_the_highest_skk_and_deletes_scans(): void
    {
        Storage::fake('local');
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
    }

    public function test_admin_has_no_skk_verification_left(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $talent = Talent::factory()->create();

        $this->actingAs($admin)->get(route('admin.file', ['skk', $talent->id]))->assertNotFound();
        $this->get(route('talents.document', [$talent, 'skk']))->assertNotFound();
        $this->get('/admin/talent')->assertOk()->assertDontSee('Verifikasi SKK')->assertDontSee('Perlu dicek');
        $list = Livewire::test(ListTalent::class)->assertTableActionDoesNotExist('verifikasi_skk')->assertTableActionDoesNotExist('tolak_skk');
        $this->assertNull($list->instance()->getTable()->getFilter('skk_queue'));
        $this->assertNull($list->instance()->getTable()->getColumn('skk'));
        Livewire::test(ActionQueue::class)->assertDontSee('Scan SKK perlu dicek');
        Livewire::test(TalentStats::class)->assertDontSee('SKK perlu dicek');
        Livewire::test(EditProfile::class)->assertDontSee('SKK perlu dicek');
        $this->assertArrayNotHasKey('skk_review', AdminAlerts::EVENTS);
        $this->assertArrayNotHasKey('skk_verification', config('kabelota.features'));
        $this->assertFalse(class_exists(SkkReviewed::class));
    }

    public function test_search_page_has_no_verified_filter_and_honest_copy(): void
    {
        $this->get(route('talents.index', ['terverifikasi' => 1]))->assertOk()
            ->assertDontSee('Hanya SKK terverifikasi')->assertDontSee('SKK terverifikasi')->assertDontSee('verified-mark', false);
        $this->get(route('privacy'))->assertOk()->assertSee('tidak mengumpulkan scan SKK');
        foreach (['home', 'companies', 'for-talents'] as $page) {
            // The FAQ may say numbers are not collected; no page may claim they are listed or checked.
            $this->get(route($page))->assertOk()->assertDontSee('nomor registrasi SKK tercantum')->assertDontSee('SKK terverifikasi')
                ->assertDontSee('siap dicek ke sistem LPJK');
        }
    }
}
