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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * One SKK per talent with its registration number (encrypted, admin only). Admin checks it on the LPJK site;
 * until then the SKK is labelled "Belum diverifikasi" and does not count in jenjang filters or TenderFit.
 */
class SkkVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private const NUMBER = 'SKK 7.1-2024/0042';

    private function payload(array $skk = []): array
    {
        return [
            'type' => 'alumni', 'name' => 'Sari Uji, S.T.', 'phone' => '081200000001', 'email' => 'sari@contoh.id', 'city' => 'Palu',
            'concentration' => 'Struktur', 'graduation_year' => 2018, 'experience_since' => 2018,
            'availability' => 'tersedia', 'preferred_locations' => ['Palu'], 'consent' => '1', 'skk' => $skk,
        ];
    }

    private function entry(array $over = []): array
    {
        return $over + ['jabatan_kerja' => 'Ahli Teknik Jembatan', 'jenjang' => 7, 'registration_number' => self::NUMBER, 'expires_at' => now()->addYears(2)->toDateString()];
    }

    private function admin(): User
    {
        return User::where('role', 'admin')->firstOrFail();
    }

    /** A visible alumni with one valid SKK; $state: pending, verified, rejected. */
    private function talent(string $state = 'pending', string $name = 'Talenta Uji SKK', int $jenjang = 7, array $attrs = []): Talent
    {
        $talent = Talent::factory()->create($attrs + [
            'user_id' => User::factory()->create(['role' => 'talenta'])->id, 'name' => $name, 'is_visible' => true, 'availability' => 'tersedia',
            'skk_verified_at' => $state === 'verified' ? now() : null,
            'skk_review_note' => $state === 'rejected' ? 'Nomor tidak ditemukan di LPJK.' : null,
        ]);
        Certification::create([
            'talent_id' => $talent->id, 'jabatan_kerja' => 'Ahli Teknik Jembatan', 'jenjang' => $jenjang, 'registration_number' => self::NUMBER,
            'issued_at' => today()->subYear(), 'expires_at' => today()->addYears(3),
        ]);

        return $talent;
    }

    // ---- Profile builder and storage ----

    public function test_profile_requires_a_valid_number_when_skk_is_filled(): void
    {
        $user = User::factory()->create(['role' => 'talenta']);
        $this->actingAs($user)->get(route('profile.edit'))->assertOk()
            ->assertSee('Nomor registrasi SKK')->assertSee('Hanya dilihat admin untuk dicek di situs LPJK. Tidak ditampilkan ke perusahaan.')
            ->assertDontSee('Scan SKK')->assertDontSee('Tambah SKK');

        $this->post('/profil', $this->payload([$this->entry(['registration_number' => ''])]))->assertSessionHasErrors('skk.0.registration_number');
        $this->post('/profil', $this->payload([$this->entry(['registration_number' => '<b>12</b>'])]))->assertSessionHasErrors('skk.0.registration_number');
        $this->post('/profil', $this->payload([$this->entry(['registration_number' => str_repeat('1', 61)])]))->assertSessionHasErrors('skk.0.registration_number');
        $this->assertNull(Talent::where('user_id', $user->id)->first());

        // Skipping the whole SKK needs no number.
        $this->post('/profil', $this->payload([['jabatan_kerja' => '', 'jenjang' => '', 'registration_number' => '', 'expires_at' => '']]))->assertSessionHasNoErrors();
        $this->assertSame(0, Talent::where('user_id', $user->id)->firstOrFail()->certifications()->count());
    }

    public function test_number_is_encrypted_at_rest_and_never_reaches_companies_or_the_public(): void
    {
        $this->member();
        $user = User::factory()->create(['role' => 'talenta']);
        $this->actingAs($user)->post('/profil', $this->payload([$this->entry()]))->assertSessionHasNoErrors();
        $talent = Talent::where('user_id', $user->id)->firstOrFail();
        $talent->update(['is_visible' => true]);

        $raw = DB::table('certifications')->where('talent_id', $talent->id)->value('registration_number');
        $this->assertNotSame(self::NUMBER, $raw);
        $this->assertStringNotContainsString('7.1-2024', $raw);
        $cert = $talent->certifications()->sole();
        $this->assertSame(self::NUMBER, $cert->registration_number);
        $this->assertArrayNotHasKey('registration_number', $cert->toArray());
        $this->assertStringNotContainsString('7.1-2024', $talent->load('certifications')->toJson());

        // The owner's edit form has it; the public profile does not, not even for the owner.
        $this->get(route('profile.edit'))->assertSee('SKK 7.1-2024');
        $this->get(route('talents.show', $talent))->assertOk()->assertDontSee('7.1-2024');
        $this->assertStringContainsString(self::NUMBER, $this->get(route('account.export'))->streamedContent());

        $hrd = User::where('email', 'hrd@demo.kabelota.test')->firstOrFail();
        $job = $hrd->company->jobPostings()->firstOrFail();
        JobApplication::create(['job_posting_id' => $job->id, 'talent_id' => $talent->id, 'status' => 'baru']);
        foreach ([route('talents.show', $talent), route('talents.index', ['q' => 'Sari Uji']), route('company.applicants', $job)] as $url) {
            $this->actingAs($hrd)->get($url)->assertOk()->assertDontSee('7.1-2024');
        }
        // Another talent account: the number never shows outside admin and owner.
        $this->member()->get(route('talents.show', $talent))->assertOk()->assertDontSee('7.1-2024');
        $this->get(route('talents.index', ['q' => self::NUMBER]))->assertOk()->assertDontSee('Sari Uji');
    }

    public function test_changing_the_skk_resets_verification_and_alerts_admins(): void
    {
        $user = User::factory()->create(['role' => 'talenta']);
        $this->actingAs($user)->post('/profil', $this->payload([$this->entry()]))->assertSessionHasNoErrors();
        $talent = Talent::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(1, $this->admin()->notifications()->count());
        $this->assertStringContainsString('SKK perlu dicek', $this->admin()->notifications()->latest()->first()->data['title']);
        $this->assertStringNotContainsString('7.1-2024', json_encode($this->admin()->notifications()->first()->data));

        // Saving the same SKK keeps the verification and raises nothing.
        $talent->update(['skk_verified_at' => now()]);
        $this->post('/profil', $this->payload([$this->entry()]))->assertSessionHasNoErrors();
        $this->assertNotNull($talent->fresh()->skk_verified_at);
        $this->assertSame(1, $this->admin()->notifications()->count());

        foreach ([['registration_number' => 'SKK-0043'], ['jenjang' => 8], ['expires_at' => now()->addYears(3)->toDateString()], ['jabatan_kerja' => 'Ahli Geoteknik']] as $i => $change) {
            $talent->update(['skk_verified_at' => now(), 'skk_review_note' => $i % 2 ? 'Tidak cocok.' : null]);
            $this->post('/profil', $this->payload([$this->entry($change)]))->assertSessionHasNoErrors();
            $fresh = $talent->fresh();
            $this->assertNull($fresh->skk_verified_at);
            $this->assertNull($fresh->skk_review_note);
            $this->assertTrue(Talent::skkQueue()->whereKey($talent->id)->exists());
        }
        $this->assertSame(5, $this->admin()->notifications()->count());
    }

    // ---- Admin review ----

    public function test_admin_verifies_and_rejects_with_activity_and_mail_without_number(): void
    {
        Notification::fake();
        $this->actingAs($this->admin());
        $talent = $this->talent();

        Livewire::test(ListTalent::class)->mountTableAction('verifikasi_skk', $talent)
            ->assertMountedActionModalSee([self::NUMBER, 'Salin nomor', 'Buka situs LPJK', 'https://lpjk.pu.go.id', 'noopener'])
            ->callMountedTableAction()->assertHasNoTableActionErrors();
        $this->assertNotNull($talent->fresh()->skk_verified_at);
        $this->assertTrue(AdminActivity::where('action', 'skk_verified')->sole()->subject->is($talent));
        Notification::assertSentTo($talent->user, SkkReviewed::class, function (SkkReviewed $n) use ($talent) {
            $html = (string) $n->toMail($talent->user)->render();

            return str_contains($html, 'terverifikasi') && ! str_contains($html, '7.1-2024');
        });

        Livewire::test(ListTalent::class)->callTableAction('tolak_skk', $talent, data: ['note' => 'Pendek'])->assertHasTableActionErrors(['note']);
        $this->assertNull($talent->fresh()->skk_review_note);
        Livewire::test(ListTalent::class)->callTableAction('tolak_skk', $talent, data: ['note' => 'Nomor tidak ditemukan di situs LPJK.'])->assertHasNoTableActionErrors();
        $fresh = $talent->fresh();
        $this->assertNull($fresh->skk_verified_at);
        $this->assertSame('Nomor tidak ditemukan di situs LPJK.', $fresh->skk_review_note);
        $rejected = AdminActivity::where('action', 'skk_rejected')->sole();
        $this->assertStringContainsString('Nomor tidak ditemukan', $rejected->description);
        $this->assertStringNotContainsString('7.1-2024', $rejected->description);
        Notification::assertSentTo($talent->user, SkkReviewed::class, fn (SkkReviewed $n) => str_contains((string) $n->toMail($talent->user)->render(), 'Nomor tidak ditemukan')
            && ! str_contains((string) $n->toMail($talent->user)->render(), '7.1-2024'));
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
            Livewire::test(ListTalent::class)->mountTableAction('verifikasi_skk', $rejected)->assertMountedActionModalSee(self::NUMBER);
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
        $on ? $form->assertSee('Nomor registrasi SKK') : $form->assertDontSee('Nomor registrasi SKK');
        $this->post('/profil', $this->payload([$this->entry(['registration_number' => ''])]));
        $on ? $this->assertNull(Talent::where('user_id', $user->id)->first()) : $this->assertNull(Talent::where('user_id', $user->id)->firstOrFail()->certifications()->sole()->getRawOriginal('registration_number'));
        $this->post('/profil', $this->payload([$this->entry()]))->assertSessionHasNoErrors();
        $stored = Talent::where('user_id', $user->id)->firstOrFail()->certifications()->sole()->getRawOriginal('registration_number');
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
        $queue = Livewire::test(ActionQueue::class)->assertSee('Verifikasi perusahaan');
        $on ? $queue->assertSee('SKK perlu dicek') : $queue->assertDontSee('SKK perlu dicek');
        $stats = Livewire::test(TalentStats::class);
        $on ? $stats->assertSee('SKK perlu dicek') : $stats->assertDontSee('SKK perlu dicek');
        $before = DB::table('notifications')->count();
        AdminAlerts::send('skk_review', 'SKK perlu dicek', 'Uji.', '/admin');
        $this->assertSame($on ? 1 : 0, DB::table('notifications')->count() - $before);

        $privacy = $this->get(route('privacy'))->assertOk();
        $on ? $privacy->assertSee('terenkripsi') : $privacy->assertSee('tidak mengumpulkan scan SKK maupun nomor registrasi');
    }

    // ---- Migration and copy ----

    public function test_migration_restores_the_columns(): void
    {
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
        $this->get(route('privacy'))->assertOk()->assertSee('Nomor registrasi SKK')->assertSee('tidak dibagikan ke perusahaan')->assertSee('Kami tidak meminta scan');

        $withSkk = Talent::whereHas('certifications');
        $this->assertGreaterThan(0, (clone $withSkk)->whereNotNull('skk_verified_at')->count());
        $this->assertGreaterThan(0, (clone $withSkk)->whereNull('skk_verified_at')->count());
        $this->assertSame(0, Certification::whereNull('registration_number')->count());
    }
}
