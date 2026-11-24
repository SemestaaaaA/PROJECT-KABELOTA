<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Resources\Talent\Pages\ListTalent;
use App\Filament\Resources\Talent\Widgets\TalentStats;
use App\Filament\Widgets\ActionQueue;
use App\Models\AdminActivity;
use App\Models\Certification;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\Talent;
use App\Models\User;
use App\Notifications\SkkReviewed;
use App\Support\AdminAlerts;
use App\Support\SkkReview;
use App\Support\TenderFit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * One SKK per talent, proven by its barcode/QR image only (no registration number). Admin compares the image with the LPJK site;
 * until then the SKK is labelled "Belum diverifikasi" and does not count in jenjang filters or TenderFit.
 */
class SkkVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /** $barcode false: repeat a save without a new image (the stored one is kept). */
    private function payload(array $skk = [], bool $barcode = true): array
    {
        return ($barcode && $skk ? ['skk_barcode' => UploadedFile::fake()->image('qr.png', 200, 200)] : []) + [
            'type' => 'alumni', 'name' => 'Sari Uji, S.T.', 'phone' => '081200000001', 'email' => 'sari@contoh.id', 'city' => 'Palu',
            'concentration' => 'Struktur', 'graduation_year' => 2018, 'experience_since' => 2018,
            'availability' => 'tersedia', 'preferred_locations' => ['Palu'], 'consent' => '1', 'skk' => $skk,
        ];
    }

    private function entry(array $over = []): array
    {
        return $over + ['jabatan_kerja' => 'Ahli Teknik Jembatan', 'jenjang' => 7, 'expires_at' => now()->addYears(2)->toDateString()];
    }

    private function admin(): User
    {
        return User::where('role', 'admin')->firstOrFail();
    }

    /** A visible alumni with one valid SKK; $state: pending, verified, rejected. */
    private function talent(string $state = 'pending', string $name = 'Talenta Uji SKK', int $jenjang = 7, array $attrs = [], bool $barcode = true): Talent
    {
        $talent = Talent::factory()->create($attrs + [
            'user_id' => User::factory()->create(['role' => 'talenta'])->id, 'name' => $name, 'is_visible' => true, 'availability' => 'tersedia',
            'skk_verified_at' => $state === 'verified' ? now() : null,
            'skk_review_note' => $state === 'rejected' ? 'Nomor tidak ditemukan di LPJK.' : null,
        ]);
        Certification::create([
            'talent_id' => $talent->id, 'jabatan_kerja' => 'Ahli Teknik Jembatan', 'jenjang' => $jenjang,
            'barcode_path' => $barcode ? 'skk-barcodes/uji-'.$name.'.bin' : null, 'barcode_mime' => $barcode ? 'image/png' : null,
            'issued_at' => today()->subYear(), 'expires_at' => today()->addYears(3),
        ]);

        return $talent;
    }

    // ---- Profile builder and storage ----

    public function test_skk_without_barcode_is_rejected_and_the_form_has_no_number_field(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['role' => 'talenta']);
        $this->actingAs($user)->get(route('profile.edit'))->assertOk()
            ->assertDontSee('Nomor registrasi')->assertDontSee('skk[0][registration_number]', false)->assertDontSee('Scan SKK')->assertSee('Tambah SKK')
            ->assertSee('Gambar barcode atau QR SKK')->assertSee('hanya terlihat oleh admin');

        $this->post('/profil', $this->payload([$this->entry()], false))->assertSessionHasErrors(['skk_barcode.0' => 'Unggah gambar barcode atau QR SKK Anda']);
        $this->assertNull(Talent::where('user_id', $user->id)->first());

        // Skipping the whole SKK needs no barcode.
        $this->post('/profil', $this->payload([['jabatan_kerja' => '', 'jenjang' => '', 'expires_at' => '']], false))->assertSessionHasNoErrors();
        $this->assertSame(0, Talent::where('user_id', $user->id)->firstOrFail()->certifications()->count());
    }

    public function test_skk_with_barcode_saves_and_an_extra_number_input_is_ignored(): void
    {
        Storage::fake('local');
        $this->member();
        $user = User::factory()->create(['role' => 'talenta']);
        $this->actingAs($user)->post('/profil', $this->payload([$this->entry(['registration_number' => 'SKK-0042'])]))->assertSessionHasNoErrors();
        $talent = Talent::where('user_id', $user->id)->firstOrFail();
        $talent->update(['is_visible' => true]);

        $cert = $talent->certifications()->sole();
        $this->assertTrue($cert->hasBarcode());
        $this->assertFalse(Schema::hasColumn('certifications', 'registration_number'));
        $this->assertStringNotContainsString('SKK-0042', json_encode(DB::table('certifications')->get()));
        $this->assertStringNotContainsString('SKK-0042', $this->get(route('account.export'))->streamedContent());
        $this->get(route('profile.edit'))->assertOk()->assertDontSee('SKK-0042');
        $this->get(route('talents.show', $talent))->assertOk()->assertDontSee('SKK-0042');
        $this->assertTrue(Talent::skkQueue()->whereKey($talent->id)->exists());

        // A repeat save without a new image keeps the stored one (no new error).
        $this->post('/profil', $this->payload([$this->entry()], false))->assertSessionHasNoErrors();
        $this->assertTrue($talent->certifications()->sole()->hasBarcode());
        // Removing the image while the SKK stays needs a new one.
        $this->post('/profil', $this->payload([$this->entry()], false) + ['skk_barcode_remove' => '1'])->assertSessionHasErrors('skk_barcode.0');
    }

    public function test_changing_the_skk_resets_verification_and_alerts_admins(): void
    {
        $user = User::factory()->create(['role' => 'talenta']);
        $this->actingAs($user)->post('/profil', $this->payload([$this->entry()]))->assertSessionHasNoErrors();
        $talent = Talent::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(1, $this->admin()->notifications()->count());
        $this->assertStringContainsString('SKK perlu dicek', $this->admin()->notifications()->latest()->first()->data['title']);

        // Saving the same SKK keeps the verification and raises nothing.
        $talent->update(['skk_verified_at' => now()]);
        $this->post('/profil', $this->payload([$this->entry()], false))->assertSessionHasNoErrors();
        $this->assertNotNull($talent->fresh()->skk_verified_at);
        $this->assertSame(1, $this->admin()->notifications()->count());

        foreach ([['jenjang' => 8], ['expires_at' => now()->addYears(3)->toDateString()], ['jabatan_kerja' => 'Ahli Geoteknik']] as $i => $change) {
            $talent->update(['skk_verified_at' => now(), 'skk_review_note' => $i % 2 ? 'Tidak cocok.' : null]);
            $this->post('/profil', $this->payload([$this->entry($change)], false))->assertSessionHasNoErrors();
            $fresh = $talent->fresh();
            $this->assertNull($fresh->skk_verified_at);
            $this->assertNull($fresh->skk_review_note);
            $this->assertTrue(Talent::skkQueue()->whereKey($talent->id)->exists());
        }
        $this->assertSame(4, $this->admin()->notifications()->count());

        // A new barcode image is a change too.
        $talent->update(['skk_verified_at' => now()]);
        $this->post('/profil', $this->payload([$this->entry(['expires_at' => now()->addYears(3)->toDateString()])]))->assertSessionHasNoErrors();
        $this->assertNull($talent->fresh()->skk_verified_at);
    }

    // ---- Admin review ----

    public function test_admin_verifies_and_rejects_with_activity_and_mail(): void
    {
        Notification::fake();
        $this->actingAs($this->admin());
        $talent = $this->talent();

        Livewire::test(ListTalent::class)->mountTableAction('verifikasi_skk', $talent)
            ->assertMountedActionModalSee(['Barcode SKK', 'Buka situs LPJK', 'https://lpjk.pu.go.id', 'noopener'])->assertMountedActionModalDontSee(['Nomor registrasi', 'Salin nomor'])
            ->callMountedTableAction()->assertHasNoTableActionErrors();
        $this->assertNotNull($talent->fresh()->skk_verified_at);
        $this->assertTrue(AdminActivity::where('action', 'skk_verified')->sole()->subject->is($talent));
        Notification::assertSentTo($talent->user, SkkReviewed::class, function (SkkReviewed $n) use ($talent) {
            $html = (string) $n->toMail($talent->user)->render();

            return str_contains($html, 'terverifikasi') && ! str_contains($html, 'nomor registrasi');
        });

        Livewire::test(ListTalent::class)->callTableAction('tolak_skk', $talent, data: ['note' => 'Pendek'])->assertHasTableActionErrors(['note']);
        $this->assertNull($talent->fresh()->skk_review_note);
        Livewire::test(ListTalent::class)->callTableAction('tolak_skk', $talent, data: ['note' => 'Nomor tidak ditemukan di situs LPJK.'])->assertHasNoTableActionErrors();
        $fresh = $talent->fresh();
        $this->assertNull($fresh->skk_verified_at);
        $this->assertSame('Nomor tidak ditemukan di situs LPJK.', $fresh->skk_review_note);
        $rejected = AdminActivity::where('action', 'skk_rejected')->sole();
        $this->assertStringContainsString('Nomor tidak ditemukan', $rejected->description);
        Notification::assertSentTo($talent->user, SkkReviewed::class, fn (SkkReviewed $n) => str_contains((string) $n->toMail($talent->user)->render(), 'Nomor tidak ditemukan'));
        $this->assertArrayHasKey('skk_verified', AdminActivity::ACTIONS);
        $this->assertArrayHasKey('skk_rejected', AdminActivity::ACTIONS);
    }

    public function test_wrong_state_reviews_are_no_ops(): void
    {
        Notification::fake();
        $verified = $this->talent('verified');
        $rejected = $this->talent('rejected', 'Talenta Ditolak');
        $none = Talent::factory()->create();

        $this->assertFalse(SkkReview::verify($verified));
        $this->assertFalse(SkkReview::verify($none));
        $this->assertFalse(SkkReview::reject($rejected, 'Alasan kedua yang panjang.'));
        $this->assertFalse(SkkReview::reject($none, 'Alasan yang cukup panjang.'));
        // The talent changed the SKK after the admin opened the modal: the old check does not apply.
        $pending = $this->talent('pending', 'Talenta Berubah');
        $seen = SkkReview::signature($pending);
        $pending->certifications()->update(['jenjang' => 8]);
        $this->assertFalse(SkkReview::verify($pending, $seen));
        $this->assertNull($pending->fresh()->skk_verified_at);

        $this->assertSame(0, AdminActivity::whereIn('action', ['skk_verified', 'skk_rejected'])->count());
        Notification::assertNothingSent();
        $this->assertSame('Nomor tidak ditemukan di LPJK.', $rejected->fresh()->skk_review_note);
    }

    public function test_queue_tab_filter_stat_and_card(): void
    {
        $this->actingAs($this->admin());
        $old = $this->talent('pending', 'Antre Lama');
        Certification::where('talent_id', $old->id)->update(['created_at' => now()->subDays(9)]);
        $new = $this->talent('pending', 'Antre Baru');
        // Both older than the seeded queue, so they are on the first page.
        Certification::where('talent_id', $new->id)->update(['created_at' => now()->subDays(2)]);
        $verified = $this->talent('verified', 'Sudah Cek');
        $rejected = $this->talent('rejected', 'Sudah Tolak');
        $plain = Talent::factory()->create(['name' => 'Tanpa SKK']);
        $queue = Talent::skkQueue()->count();

        $list = Livewire::test(ListTalent::class)->assertSet('activeTab', 'skk');
        $this->assertSame($queue, $list->instance()->getTable()->getRecords()->total());
        $ids = collect($list->instance()->getTable()->getRecords()->items())->pluck('id');
        $this->assertSame([$old->id, $new->id], $ids->take(2)->all());
        $list->assertCanNotSeeTableRecords([$verified, $rejected, $plain]);

        Livewire::test(ListTalent::class)->set('activeTab', 'semua')->filterTable('skk_queue')
            ->assertCanSeeTableRecords([$old, $new])->assertCanNotSeeTableRecords([$verified, $rejected, $plain]);
        Livewire::test(TalentStats::class)->assertSee('SKK perlu dicek')->assertSee((string) $queue);
        Livewire::test(ActionQueue::class)->assertSee('SKK perlu dicek');
        $this->assertStringContainsString('skk_review', implode(',', array_keys(AdminAlerts::events())));
        Livewire::test(EditProfile::class)->assertSee('SKK perlu dicek');

        // No queue: the list opens on all talents.
        Talent::skkQueue()->get()->each->update(['skk_verified_at' => now()]);
        Livewire::test(ListTalent::class)->assertSet('activeTab', 'semua');
    }

    // ---- Counting only verified SKK ----

    public function test_unverified_skk_is_excluded_from_jenjang_filter_verified_filter_and_sort(): void
    {
        $this->member();
        $this->talent('pending', 'Zeta Belum Cek', 9);
        $this->talent('rejected', 'Zeta Ditolak', 9);
        $this->talent('verified', 'Zeta Terverifikasi', 9);

        $this->get(route('talents.index', ['q' => 'Zeta', 'jenjang' => [9]]))->assertOk()
            ->assertSee('Zeta Terverifikasi')->assertDontSee('Zeta Belum Cek')->assertDontSee('Zeta Ditolak');
        $this->get(route('talents.index', ['q' => 'Zeta', 'terverifikasi' => 1]))->assertOk()
            ->assertSee('Hanya SKK terverifikasi')->assertSee('Zeta Terverifikasi')->assertDontSee('Zeta Belum Cek');
        // Still visible and findable without the SKK filters, labelled.
        $this->get(route('talents.index', ['q' => 'Zeta']))->assertOk()->assertSee('Zeta Belum Cek')->assertSee('Zeta Ditolak')
            ->assertSee('Belum diverifikasi')->assertDontSee('ditolak admin');
        $this->get(route('talents.index', ['q' => 'Zeta', 'urut' => 'jenjang']))->assertOk()->assertSeeInOrder(['Zeta Terverifikasi', 'Zeta Belum Cek']);
    }

    public function test_tender_fit_shows_unverified_instead_of_matching(): void
    {
        $position = new JobPosting(['skk_field' => 'Ahli Teknik Jembatan', 'skk_level' => 7]);
        $labels = fn (Talent $t) => collect(TenderFit::checks($position, $t->load('certifications', 'educations')))->pluck('label')->all();

        $this->assertSame(['Sesuai SKK', 'Jenjang cukup'], $labels($this->talent('verified')));
        $this->assertSame(['SKK belum diverifikasi'], $labels($this->talent('pending', 'Fit Pending')));
        $this->assertSame(['SKK belum diverifikasi'], $labels($this->talent('rejected', 'Fit Rejected')));
        $this->assertSame(['Belum memenuhi SKK', 'Belum memenuhi jenjang'], $labels(Talent::factory()->create()));
    }

    public function test_badges_and_owner_notices(): void
    {
        $this->member();
        $verified = $this->talent('verified', 'Badge Terverifikasi');
        $pending = $this->talent('pending', 'Badge Menunggu');
        $rejected = $this->talent('rejected', 'Badge Ditolak');

        $this->get(route('talents.show', $verified))->assertOk()->assertSee('SKK Terverifikasi')->assertDontSee('Belum diverifikasi');
        $this->get(route('talents.show', $pending))->assertOk()->assertSee('Belum diverifikasi')->assertDontSee('SKK Terverifikasi');
        $this->get(route('talents.show', $rejected))->assertOk()->assertSee('Belum diverifikasi')->assertDontSee('Nomor tidak ditemukan')->assertDontSee('ditolak');

        $this->actingAs($rejected->user)->get(route('talents.show', $rejected))->assertSee('SKK ditolak admin')->assertSee('Nomor tidak ditemukan di LPJK.');
        $this->get(route('talent.dashboard'))->assertOk()->assertSee('SKK ditolak, perbaiki')->assertSee('Nomor tidak ditemukan di LPJK.');
        $this->actingAs($pending->user)->get(route('talent.dashboard'))->assertOk()->assertSee('SKK menunggu verifikasi admin');
        $this->actingAs($verified->user)->get(route('talent.dashboard'))->assertOk()->assertSee('SKK terverifikasi');
    }

    public function test_skk_pages_render_without_lazy_loading(): void
    {
        $this->member();
        $rejected = $this->talent('rejected', 'Lazy Ditolak');
        $this->talent('verified', 'Lazy Cek');
        $hrd = User::where('email', 'hrd@demo.kabelota.test')->firstOrFail();
        $job = $hrd->company->jobPostings()->firstOrFail();
        JobApplication::create(['job_posting_id' => $job->id, 'talent_id' => $rejected->id, 'status' => 'baru']);

        Model::preventLazyLoading();
        try {
            foreach (['/talenta?jenjang[]=7&terverifikasi=1', '/talenta?view=list&urut=jenjang', route('talents.show', $rejected)] as $url) {
                $this->get($url)->assertOk();
            }
            foreach ([route('talents.show', $rejected), '/talenta/dasbor', '/profil'] as $url) {
                $this->actingAs($rejected->user)->get($url)->assertOk();
            }
            $this->actingAs($hrd)->get(route('company.applicants', $job))->assertOk()->assertSee('Belum diverifikasi');
            $this->actingAs($this->admin());
            Livewire::test(ListTalent::class)->mountTableAction('verifikasi_skk', $rejected)->assertMountedActionModalSee('Barcode SKK');
        } finally {
            Model::preventLazyLoading(false);
        }
    }

    // ---- Package gating ----

    public static function packages(): array
    {
        return ['basic' => ['basic', false], 'standard' => ['standard', true], 'pro' => ['pro', true]];
    }

    #[DataProvider('packages')]
    public function test_feature_gating(string $package, bool $on): void
    {
        $this->member();
        config(['kabelota.package' => $package]);
        $pending = $this->talent('pending', 'Gating Menunggu', 9);

        // Basic has no admin check, so no number is collected and the SKK counts as filled by the talent.
        $user = User::factory()->create(['role' => 'talenta']);
        $form = $this->actingAs($user)->get(route('profile.edit'))->assertOk();
        // Basic: no barcode field and the SKK saves without one (optional-barcode behaviour, nothing stored).
        $on ? $form->assertSee('Gambar barcode atau QR SKK') : $form->assertDontSee('Gambar barcode atau QR SKK');
        $this->post('/profil', $this->payload([$this->entry()], false));
        $on ? $this->assertNull(Talent::where('user_id', $user->id)->first()) : $this->assertNull(Talent::where('user_id', $user->id)->firstOrFail()->certifications()->sole()->barcode_path);
        $this->post('/profil', $this->payload([$this->entry()]))->assertSessionHasNoErrors();
        $stored = Talent::where('user_id', $user->id)->firstOrFail()->certifications()->sole()->barcode_path;
        $on ? $this->assertNotNull($stored) : $this->assertNull($stored);
        $show = $this->member()->get(route('talents.show', $pending))->assertOk();
        $on ? $show->assertSee('Belum diverifikasi') : $show->assertDontSee('Belum diverifikasi')->assertSee('Diisi sendiri oleh talenta');
        $index = $this->get(route('talents.index', ['q' => 'Gating', 'jenjang' => [9]]))->assertOk();
        $on ? $index->assertDontSee('Gating Menunggu')->assertSee('Hanya SKK terverifikasi') : $index->assertSee('Gating Menunggu')->assertDontSee('Hanya SKK terverifikasi');
        $this->get(route('talents.index', ['q' => 'Gating', 'terverifikasi' => 1]))->assertOk()->{$on ? 'assertDontSee' : 'assertSee'}('Gating Menunggu');
        $fit = collect(TenderFit::checks(new JobPosting(['skk_level' => 7]), $pending->load('certifications', 'educations')))->pluck('label')->all();
        $this->assertSame([$on ? 'SKK belum diverifikasi' : 'Jenjang cukup'], $fit);

        $this->actingAs($this->admin());
        $list = Livewire::test(ListTalent::class);
        if ($on) {
            $list->assertTableActionVisible('verifikasi_skk', $pending)->assertTableActionVisible('tolak_skk', $pending)->assertTableFilterVisible('skk_queue');
        } else {
            $list->assertTableActionHidden('verifikasi_skk', $pending)->assertTableActionHidden('tolak_skk', $pending)->assertTableFilterHidden('skk_queue');
            $this->assertSame([], $list->instance()->getTabs());
            $this->assertFalse(SkkReview::verify($pending));
        }
        $queue = Livewire::test(ActionQueue::class)->assertSee('Perlu tindakan');
        $on ? $queue->assertSee('SKK perlu dicek') : $queue->assertDontSee('SKK perlu dicek');
        $stats = Livewire::test(TalentStats::class);
        $on ? $stats->assertSee('SKK perlu dicek') : $stats->assertDontSee('SKK perlu dicek');
        $before = DB::table('notifications')->count();
        AdminAlerts::send('skk_review', 'SKK perlu dicek', 'Uji.', '/admin');
        $this->assertSame($on ? 1 : 0, DB::table('notifications')->count() - $before);

        $privacy = $this->get(route('privacy'))->assertOk();
        $on ? $privacy->assertSee('Gambar barcode atau QR SKK') : $privacy->assertSee('tidak mengumpulkan scan SKK maupun gambar barcode SKK');
    }

    // ---- Migration and copy ----

    public function test_migration_restores_the_columns(): void
    {
        // The newest migration drops the column; undo it so the older one can be exercised.
        (require database_path('migrations/2026_10_21_000001_drop_skk_registration_number.php'))->down();
        $migration = require database_path('migrations/2026_10_19_000007_restore_skk_verification.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('certifications', 'registration_number'));
        $this->assertFalse(Schema::hasColumn('talents', 'skk_verified_at'));
        $this->assertFalse(Schema::hasColumn('talents', 'skk_review_note'));

        $migration->up();
        $this->assertTrue(Schema::hasColumns('talents', ['skk_verified_at', 'skk_review_note']));
        $this->assertTrue(Schema::hasColumn('certifications', 'registration_number'));
        $this->assertFalse(Schema::hasColumn('talents', 'skk_scan_path'));
    }

    public function test_marketing_copy_is_honest_and_seeder_mixes_states(): void
    {
        $this->get(route('companies'))->assertOk()->assertSee('diverifikasi admin lewat LPJK')->assertDontSee('diisi sendiri oleh talenta');
        $this->get(route('home'))->assertOk()->assertDontSee('SKK diisi sendiri oleh talenta');
        $this->get(route('privacy'))->assertOk()->assertSee('Gambar barcode atau QR SKK')->assertSee('Selain admin dan Anda sendiri')->assertDontSee('Nomor registrasi SKK')->assertSee('Kami tidak meminta scan');

        $withSkk = Talent::whereHas('certifications');
        $this->assertGreaterThan(0, (clone $withSkk)->whereNotNull('skk_verified_at')->count());
        $this->assertGreaterThan(0, (clone $withSkk)->whereNull('skk_verified_at')->count());
        $this->assertFalse(Schema::hasColumn('certifications', 'registration_number'));
    }
}
