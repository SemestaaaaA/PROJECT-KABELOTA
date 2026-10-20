<?php

namespace Tests\Feature;

use App\Enums\Availability;
use App\Models\Company;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\Talent;
use App\Models\Tender;
use App\Models\User;
use App\Support\TenderFit;
use App\Support\TenderReview;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Concerns\WarTenderHelpers;
use Tests\TestCase;

/** War Tender W3, talent side: public Tender Proyek pages, apply per position, quota, limit per tender, fit chips. */
class WarTenderTalentTest extends TestCase
{
    use RefreshDatabase;
    use WarTenderHelpers;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    protected function tearDown(): void
    {
        Model::preventLazyLoading(false);
        parent::tearDown();
    }

    /** A tender approved by the admin (live: aktif, closes in 30 days). */
    private function live(array $attributes = [], ?Company $company = null, ?array $positions = null): Tender
    {
        $tender = $this->makeTender($company, $attributes + ['status' => 'menunggu', 'queue_number' => 1, 'payment_proof_path' => 'x.jpg', 'paid_positions' => 20], $positions);
        TenderReview::approve($tender);

        return $tender->fresh();
    }

    private function position(Tender $tender, string $title): JobPosting
    {
        return $this->positionsOf($tender)->firstWhere('title', $title);
    }

    /** @return array{0: User, 1: Talent} */
    private function talent(string $type = 'alumni', array $attributes = []): array
    {
        $user = User::factory()->create(['role' => 'talenta']);
        $factory = $type === 'mahasiswa' ? Talent::factory()->student() : Talent::factory();
        $talent = $factory->create($attributes + ['user_id' => $user->id, 'availability' => Availability::Tersedia]);

        return [$user, $talent];
    }

    /** Applications to tender positions (the seed has applications to normal postings). */
    private function tenderApplications()
    {
        return JobApplication::whereHas('jobPosting', fn ($q) => $q->whereNotNull('tender_id'));
    }

    private function apply(User $user, Tender $tender, JobPosting $position)
    {
        return $this->actingAs($user)->post(route('tenders.apply', [$tender, $position]), ['message' => 'Siap ditempatkan di Palu.']);
    }

    // ---- Gating and visibility ----

    public function test_pages_are_404_and_the_tab_hidden_outside_the_package(): void
    {
        $tender = $this->live();
        [$user] = $this->talent();
        config(['kabelota.package' => 'basic', 'kabelota.features.war_tender' => 'pro']);

        $this->get('/tender')->assertNotFound();
        $this->get(route('tenders.show', $tender))->assertNotFound();
        $this->apply($user, $tender, $this->position($tender, 'Ahli Struktur'))->assertNotFound();
        $this->get('/lowongan')->assertOk()->assertDontSee('Tender Proyek');
        $this->assertSame(0, $this->tenderApplications()->count());
    }

    public function test_guests_browse_the_list_and_the_detail(): void
    {
        $tender = $this->live(['title' => 'Konsultan MK RSUD Undata', 'project_name' => 'Gedung Rawat Inap']);

        $this->get('/lowongan')->assertOk()->assertSee('Tender Proyek')->assertSee(route('tenders.index'));
        $this->get('/tender')->assertOk()->assertSee('Konsultan MK RSUD Undata')->assertSee(route('companies.show', $tender->company))
            ->assertDontSee('Gedung Rawat Inap')->assertDontSee('16 orang')->assertDontSee('12 posisi');
        // The detail needs an account: guests get the list with the login popup.
        $this->get(route('tenders.show', $tender))->assertRedirect(route('tenders.index'))->assertSessionHas('open_auth', 'masuk');
        $this->member()->get(route('tenders.show', $tender))->assertOk()
            ->assertSee('Konsultan MK RSUD Undata')
            ->assertSee(Tender::GROUPS['ahli'])->assertSee(Tender::GROUPS['sub_ahli'])->assertSee(Tender::GROUPS['pendukung'])
            ->assertSee('Tim Leader MK')->assertSee('Madya')->assertSee('Ahli Manajemen Konstruksi')
            ->assertSee('Tersedia')->assertSee('Lamar posisi ini')
            ->assertSee(JobPosting::AUDIENCES['alumni'])->assertSee(JobPosting::AUDIENCES['semua']);
    }

    public function test_only_live_tenders_of_verified_companies_are_visible(): void
    {
        $this->member();
        $live = $this->live(['title' => 'Tender Tayang']);
        $hidden = [
            $this->makeTender(attributes: ['title' => 'Tender Draf']),
            $this->makeTender(attributes: ['title' => 'Tender Menunggu', 'status' => 'menunggu']),
            $this->makeTender(attributes: ['title' => 'Tender Ditolak', 'status' => 'ditolak']),
            $this->makeTender(attributes: ['title' => 'Tender Ditutup', 'status' => 'ditutup']),
            $this->makeTender(attributes: ['title' => 'Tender Kedaluwarsa', 'status' => 'kedaluwarsa']),
            tap($this->live(['title' => 'Tender Lewat Batas']))->update(['closes_at' => today()->subDay()]),
        ];
        $other = $this->otherHrd()->company;
        $hidden[] = $unverified = $this->live(['title' => 'Tender Belum Terverifikasi'], $other);
        $other->update(['status' => 'menunggu']);

        $list = $this->get('/tender')->assertOk()->assertSee('Tender Tayang');
        foreach ($hidden as $tender) {
            $list->assertDontSee($tender->title);
            $this->get(route('tenders.show', $tender))->assertNotFound();
        }
        $this->get(route('tenders.show', $live))->assertOk();
    }

    public function test_filters_narrow_the_list_and_crafted_params_never_500(): void
    {
        $this->live(['title' => 'Tender Gedung Palu', 'location' => 'Palu']);
        $this->live(['title' => 'Tender Jalan Poso', 'location' => 'Poso'], positions: [
            ['group' => 'pendukung', 'title' => 'Operator Komputer', 'education' => 'SMK', 'skk_field' => null, 'skk_level' => null, 'experience_years' => 1, 'quota' => 2],
        ]);
        // Full filters (project name, group, SKK field) are for signed-in users; guests are covered in GuestTenderPrivacyTest.
        $this->actingAs(User::factory()->create(['role' => 'talenta']));

        $this->get('/tender?q=Jalan')->assertSee('Tender Jalan Poso')->assertDontSee('Tender Gedung Palu');
        $this->get('/tender?q=Proyek%20Uji')->assertSee('Tender Jalan Poso')->assertSee('Tender Gedung Palu');
        $this->get('/tender?lokasi=Poso')->assertSee('Tender Jalan Poso')->assertDontSee('Tender Gedung Palu');
        $this->get('/tender?kelompok=ahli')->assertSee('Tender Gedung Palu')->assertDontSee('Tender Jalan Poso');
        $this->get('/tender?bidang=Ahli%20Geoteknik')->assertSee('Tender Gedung Palu')->assertDontSee('Tender Jalan Poso');
        $this->get('/tender?lokasi=Bogor')->assertSee('Tender Jalan Poso')->assertSee('Tender Gedung Palu');

        foreach (['q[]=a', 'lokasi[]=Palu', 'kelompok[x]=ahli', 'bidang[]=1', 'page[]=2', 'q=%25', 'kelompok=hacker'] as $query) {
            $this->get('/tender?'.$query)->assertOk();
        }
    }

    public function test_positions_stay_out_of_the_normal_job_lists_and_routes(): void
    {
        $tender = $this->live();
        $position = $this->position($tender, 'Tim Leader MK');
        [$user] = $this->talent();

        $this->get('/lowongan')->assertOk()->assertDontSee('Tim Leader MK');
        $this->get('/')->assertOk()->assertDontSee('Tim Leader MK');
        $this->get(route('jobs.show', $position->id))->assertNotFound();
        $this->actingAs($user)->post(route('jobs.apply', $position->id))->assertNotFound();
    }

    // ---- Applying ----

    public function test_a_talent_applies_to_a_position_and_sees_it_under_lamaran(): void
    {
        $tender = $this->live(['title' => 'Konsultan MK RSUD Undata']);
        $position = $this->position($tender, 'Ahli Struktur');
        [$user, $talent] = $this->talent();

        $this->apply($user, $tender, $position)->assertRedirect(route('talent.applications'));

        $application = $this->tenderApplications()->sole();
        $this->assertSame([$position->id, $talent->id, 'baru', 'Siap ditempatkan di Palu.'], [$application->job_posting_id, $application->talent_id, $application->status, $application->message]);
        $this->actingAs($user)->get('/lamaran')->assertOk()->assertSee('Tender Proyek')->assertSee('Konsultan MK RSUD Undata')->assertSee('Ahli Struktur');
        $this->actingAs($user)->get(route('tenders.show', $tender))->assertSee('Sudah melamar');
        $this->actingAs($user)->get('/talenta/dasbor')->assertOk();
    }

    public function test_audience_follows_the_kelompok(): void
    {
        $tender = $this->live();
        [$student] = $this->talent('mahasiswa');

        $this->apply($student, $tender, $this->position($tender, 'Ahli Struktur'))->assertStatus(422);
        $this->apply($student, $tender, $this->position($tender, 'Quality Engineer'))->assertStatus(422);
        $this->apply($student, $tender, $this->position($tender, 'Operator Komputer'))->assertRedirect(route('talent.applications'));
        $this->assertSame(1, $this->tenderApplications()->count());
        $this->actingAs($student)->get(route('tenders.show', $tender))->assertSee('Khusus alumni');
    }

    public function test_cards_warn_in_the_last_week_and_show_fill_progress(): void
    {
        $this->member();
        $tender = $this->live(['title' => 'Tender Hampir Tutup']);
        $this->get('/tender')->assertOk()->assertSee('data-days-left="30"', false)
            ->assertDontSee('days-chip is-soon', false)->assertDontSee('data-progress', false);

        $tender->update(['closes_at' => today()->addDays(5)]);
        $this->position($tender, 'Quality Engineer')->update(['filled_count' => 2]);

        $this->get('/tender')->assertOk()->assertSee('data-days-left="5"', false)->assertSee('days-chip is-soon', false)
            ->assertSee('data-progress', false)->assertSee('dari 16 orang sudah terisi');
        $this->get(route('tenders.show', $tender))->assertOk()->assertSee('Cara melamar')
            ->assertSee('aria-label="Breadcrumb"', false)->assertSee('data-progress', false);
    }

    public function test_a_full_position_refuses_new_applications(): void
    {
        $tender = $this->live();
        $position = $this->position($tender, 'Quality Engineer');
        $position->update(['filled_count' => 5]);
        [$user] = $this->talent();

        $this->apply($user, $tender, $position)->assertStatus(422)->assertSee('Posisi ini sudah terisi');
        $this->assertSame(0, $this->tenderApplications()->count());
        $this->get(route('tenders.show', $tender))->assertSee('Terisi');
    }

    public function test_a_talent_applies_to_at_most_two_positions_per_tender(): void
    {
        $tender = $this->live();
        $second = $this->live(['title' => 'Tender Kedua']);
        [$user] = $this->talent();

        $this->apply($user, $tender, $this->position($tender, 'Ahli Struktur'))->assertRedirect();
        $this->apply($user, $tender, $this->position($tender, 'Ahli Geoteknik'))->assertRedirect();
        $this->apply($user, $tender, $this->position($tender, 'Ahli MEP'))->assertStatus(422)->assertSee('paling banyak 2 posisi');
        $this->apply($user, $second, $this->position($second, 'Ahli MEP'))->assertRedirect(route('talent.applications'));

        $this->assertSame(3, $this->tenderApplications()->count());
        $this->actingAs($user)->get(route('tenders.show', $tender))->assertSee('Batas 2 posisi');
    }

    public function test_the_same_position_twice_keeps_one_application(): void
    {
        $tender = $this->live();
        $position = $this->position($tender, 'Ahli Struktur');
        [$user] = $this->talent();

        $this->apply($user, $tender, $position);
        $this->apply($user, $tender, $position)->assertRedirect(route('talent.applications'))->assertSessionHas('status', 'Anda sudah melamar posisi ini sebelumnya.');

        $this->assertSame(1, $this->tenderApplications()->count());
    }

    public function test_a_position_of_another_tender_or_a_closed_tender_is_404(): void
    {
        $tender = $this->live();
        $other = $this->live(['title' => 'Tender Lain']);
        [$user] = $this->talent();

        $this->apply($user, $tender, $this->position($other, 'Ahli Struktur'))->assertNotFound();
        $other->update(['status' => 'ditutup']);
        $this->apply($user, $other, $this->position($other, 'Ahli Struktur'))->assertNotFound();
        $this->assertSame(0, $this->tenderApplications()->count());
    }

    public function test_guests_and_companies_cannot_apply(): void
    {
        $tender = $this->live();
        $position = $this->position($tender, 'Ahli Struktur');

        $this->post(route('tenders.apply', [$tender, $position]))->assertRedirect();
        $this->actingAs($this->hrd())->post(route('tenders.apply', [$tender, $position]))->assertRedirect();
        $this->assertSame(0, $this->tenderApplications()->count());
    }

    public function test_applying_is_throttled(): void
    {
        $tender = $this->live();
        $position = $this->position($tender, 'Ahli Struktur');
        [$user] = $this->talent();

        for ($i = 0; $i < 20; $i++) {
            $this->apply($user, $tender, $position)->assertRedirect();
        }
        $this->apply($user, $tender, $position)->assertStatus(429);
    }

    // ---- Fit chips (informational) ----

    public function test_fit_checks_compare_skk_jenjang_and_experience(): void
    {
        // A verified SKK (skk_verification): an unverified one shows "SKK belum diverifikasi" (SkkVerificationTest).
        [, $talent] = $this->talent('alumni', ['experience_since' => now()->year - 6, 'skk_verified_at' => now()]);
        $talent->certifications()->create(['jabatan_kerja' => 'Ahli Teknik Bangunan Gedung', 'jenjang' => 7, 'issued_at' => today()->subYear(), 'expires_at' => today()->addYears(2)]);
        $talent->load('certifications');
        $position = fn (array $a) => new JobPosting($a + ['skk_field' => null, 'skk_level' => null, 'experience_years' => null]);
        $labels = fn (JobPosting $p) => array_column(TenderFit::checks($p, $talent), 'label');

        $this->assertSame(['Sesuai SKK', 'Jenjang cukup', 'Pengalaman cukup'], $labels($position(['skk_field' => 'ahli teknik bangunan gedung', 'skk_level' => 7, 'experience_years' => 5])));
        $this->assertSame(['Belum memenuhi SKK', 'Belum memenuhi jenjang', 'Belum memenuhi pengalaman'], $labels($position(['skk_field' => 'Ahli Geoteknik', 'skk_level' => 8, 'experience_years' => 10])));
        $this->assertSame([], $labels($position([])));

        // An expired certificate does not count.
        $talent->certifications()->update(['expires_at' => today()->subDay()]);
        $talent->load('certifications');
        $this->assertSame(['Belum memenuhi SKK', 'Belum memenuhi jenjang'], $labels($position(['skk_field' => 'Ahli Teknik Bangunan Gedung', 'skk_level' => 7])));

        // A student without experience.
        [, $student] = $this->talent('mahasiswa');
        $student->load('certifications');
        $this->assertSame([false], array_column(TenderFit::checks($position(['experience_years' => 1]), $student), 'ok'));
    }

    public function test_fit_chips_show_for_talents_and_never_block_applying(): void
    {
        $tender = $this->live();
        [$user] = $this->talent('alumni', ['experience_since' => now()->year - 1]);

        $this->actingAs($user)->get(route('tenders.show', $tender))->assertSee('Belum memenuhi pengalaman');
        $this->get(route('tenders.show', $tender))->assertSee('Lamar posisi ini');
        $this->apply($user, $tender, $this->position($tender, 'Tim Leader MK'))->assertRedirect(route('talent.applications'));
        auth()->logout();
        $this->get(route('tenders.show', $tender))->assertDontSee('Belum memenuhi');
    }

    // ---- Queries ----

    public function test_list_and_detail_render_without_lazy_loading_and_without_n_plus_one(): void
    {
        $tender = $this->live();
        [$user, $talent] = $this->talent();
        JobApplication::create(['job_posting_id' => $this->position($tender, 'Ahli Struktur')->id, 'talent_id' => $talent->id, 'status' => 'baru']);
        Model::preventLazyLoading();

        $count = function (string $url) use ($user) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($user)->get($url)->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $one = $count('/tender');
        $count(route('tenders.show', $tender));
        $count('/lamaran');
        Model::preventLazyLoading(false);
        foreach (range(1, 4) as $i) {
            $this->live(['title' => "Tender Tambahan {$i}"]);
        }
        Model::preventLazyLoading();
        // Five tenders cost no more queries than one (the layout caches some per-user counts after the first request).
        $this->assertLessThanOrEqual($one, $count('/tender'));
    }
}
