<?php

namespace Tests\Feature;

use App\Enums\Availability;
use App\Filament\Widgets\Chart;
use App\Filament\Widgets\RevenueChart;
use App\Models\Certification;
use App\Models\JobApplication;
use App\Models\JobCreditPurchase;
use App\Models\JobPosting;
use App\Models\Talent;
use App\Models\Tender;
use App\Models\User;
use App\Notifications\ApplicationReceived;
use App\Notifications\TenderApplicantsDigest;
use App\Notifications\TenderApplicationClosed;
use App\Notifications\TenderClosed;
use App\Support\TenderClosing;
use App\Support\TenderDigest;
use App\Support\TenderReview;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Concerns\WarTenderHelpers;
use Tests\TestCase;

/** War Tender W4, company side: applicants per position, quota, auto close, manual close, history. */
class WarTenderCompanyFlowTest extends TestCase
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

    /** Live tender: Ahli Struktur (1 orang, SKK Madya) and Operator Komputer (2 orang). */
    private function live(?array $positions = null): Tender
    {
        $tender = $this->makeTender(null, ['status' => 'menunggu', 'queue_number' => 1, 'payment_proof_path' => 'x.jpg', 'paid_positions' => 20], $positions ?? [
            ['group' => 'ahli', 'title' => 'Ahli Struktur', 'skk_field' => 'Ahli Teknik Bangunan Gedung', 'skk_level' => 8, 'experience_years' => 5, 'quota' => 1],
            ['group' => 'pendukung', 'title' => 'Operator Komputer', 'quota' => 2],
        ]);
        TenderReview::approve($tender);

        return $tender->fresh();
    }

    private function position(Tender $tender, string $title): JobPosting
    {
        return $this->positionsOf($tender)->firstWhere('title', $title);
    }

    /** @return array{0: User, 1: Talent} */
    private function talent(string $name = 'Budi Uji'): array
    {
        $user = User::factory()->create(['role' => 'talenta']);
        $talent = Talent::factory()->create(['user_id' => $user->id, 'name' => $name, 'availability' => Availability::Tersedia, 'phone' => '081299'.random_int(100000, 999999)]);

        return [$user, $talent];
    }

    private function application(JobPosting $position, Talent $talent, string $status = 'baru'): JobApplication
    {
        $offer = $status === 'tawaran_kerja'
            ? ['job_offer_position' => $position->title, 'job_offer_start_date' => today()->addWeek(), 'job_offered_at' => now(), 'job_offer_expires_at' => now()->addDays(7)]
            : [];

        return JobApplication::create(['job_posting_id' => $position->id, 'talent_id' => $talent->id, 'status' => $status] + $offer);
    }

    private function take(User $user, JobApplication $application)
    {
        return $this->actingAs($user)->post(route('talent.job-offer.accept', ['lamaran', $application->id]));
    }

    // ---- Applicants per position ----

    public function test_applicants_page_is_owner_only_and_feature_gated(): void
    {
        $tender = $this->live();
        $position = $this->position($tender, 'Ahli Struktur');
        $url = route('company.tenders.applicants', [$tender, $position]);

        $this->actingAs($this->hrd())->get($url)->assertOk()->assertSee('Ahli Struktur')->assertSee($tender->title);
        $this->actingAs($this->otherHrd())->get($url)->assertNotFound();

        $other = $this->live([['group' => 'ahli', 'title' => 'Ahli Lain', 'quota' => 1]]);
        $this->actingAs($this->hrd())->get(route('company.tenders.applicants', [$tender, $this->position($other, 'Ahli Lain')]))->assertNotFound();

        config(['kabelota.package' => 'basic', 'kabelota.features.war_tender' => 'pro']);
        $this->actingAs($this->hrd())->get($url)->assertNotFound();
        $this->actingAs($this->hrd())->post(route('company.tenders.close', $tender))->assertNotFound();
    }

    public function test_applicants_show_fit_chips_and_contact_only_once_diambil(): void
    {
        $tender = $this->live();
        $position = $this->position($tender, 'Ahli Struktur');
        [, $talent] = $this->talent('Sari Cocok');
        $talent->update(['skk_verified_at' => now()]);
        Certification::create(['talent_id' => $talent->id, 'jabatan_kerja' => 'Ahli Teknik Bangunan Gedung', 'jenjang' => 8, 'issued_at' => today()->subYear(), 'expires_at' => today()->addYear()]);
        $app = $this->application($position, $talent, 'ditinjau');
        $url = route('company.tenders.applicants', [$tender, $position]);

        Model::preventLazyLoading();
        $this->actingAs($this->hrd())->get($url)->assertOk()
            ->assertSee('Sari Cocok')->assertSee('Sesuai SKK')->assertSee('Jenjang cukup')
            ->assertSee('Tawarkan kerja')->assertDontSee($talent->phone);

        $app->update(['status' => 'diambil', 'job_offer_position' => 'Ahli Struktur']);
        $this->actingAs($this->hrd())->get($url)->assertOk()->assertSee($talent->phone)->assertSee($talent->email);
    }

    public function test_the_old_applicants_url_and_the_new_applicant_mail_lead_to_the_position_page(): void
    {
        $tender = $this->live();
        $position = $this->position($tender, 'Operator Komputer');
        $target = route('company.tenders.applicants', [$tender, $position]);

        $this->actingAs($this->hrd())->get(route('company.applicants', [$position->id, 'status' => 'baru']))
            ->assertRedirect(route('company.tenders.applicants', [$tender, $position, 'status' => 'baru']));
        $this->actingAs($this->otherHrd())->get(route('company.applicants', $position->id))->assertForbidden();

        [, $talent] = $this->talent();
        $mail = (new ApplicationReceived($this->application($position, $talent)))->toMail($this->hrd());
        $this->assertSame($target, $mail->actionUrl);
    }

    public function test_show_page_lists_positions_with_counts_and_a_summary(): void
    {
        $tender = $this->live();
        [, $a] = $this->talent('Ani');
        [, $b] = $this->talent('Bono');
        $this->application($this->position($tender, 'Operator Komputer'), $a);
        $this->application($this->position($tender, 'Operator Komputer'), $b, 'ditinjau');

        Model::preventLazyLoading();
        $this->actingAs($this->hrd())->get(route('company.tenders.show', $tender))->assertOk()
            ->assertSee('Lihat pelamar')->assertSee(route('company.tenders.applicants', [$tender, $this->position($tender, 'Operator Komputer')]), false)
            ->assertSeeText('1 baru')->assertSeeText('2 pelamar')->assertSeeText('Terisi 0 dari 3 orang')->assertSee('Tersedia')
            ->assertSee('Tutup tender');
    }

    // ---- Quota ----

    public function test_taking_an_offer_fills_the_position_once_and_closes_the_other_applicants(): void
    {
        $tender = $this->live();
        $position = $this->position($tender, 'Ahli Struktur');
        [$userA, $a] = $this->talent('Ahmad');
        [, $b] = $this->talent('Bayu');
        [, $c] = $this->talent('Citra');
        $offered = $this->application($position, $a, 'tawaran_kerja');
        $waiting = $this->application($position, $b, 'ditinjau');
        $expired = $this->application($position, $c, 'kedaluwarsa');

        $this->take($userA, $offered)->assertRedirect();
        $this->take($userA, $offered)->assertRedirect();

        $this->assertSame(1, $position->fresh()->filled_count);
        $this->assertSame('diambil', $offered->fresh()->status);
        $this->assertSame('ditutup', $waiting->fresh()->status);
        $this->assertSame(TenderClosing::POSITION_FILLED_MESSAGE, $waiting->fresh()->company_note);
        Notification::assertSentToTimes($b->user, TenderApplicationClosed::class, 1);
        Notification::assertNothingSentTo($c->user, TenderApplicationClosed::class);
        $this->assertSame('aktif', $tender->fresh()->status);

        // A filled position takes no new job offer.
        $this->actingAs($this->hrd())->post(route('company.job-offer.store', ['lamaran', $expired->id]), [
            'job_offer_position' => 'Ahli Struktur', 'job_offer_start_date' => today()->addWeek()->toDateString(),
        ])->assertStatus(422);
        $this->assertSame('kedaluwarsa', $expired->fresh()->status);

        $this->actingAs($this->hrd())->get(route('company.tenders.applicants', [$tender, $position]))->assertOk()
            ->assertSee('Posisi sudah terisi')->assertSee($a->phone);
    }

    public function test_filled_count_never_goes_above_the_quota(): void
    {
        $tender = $this->live();
        $position = $this->position($tender, 'Ahli Struktur');
        [$user, $talent] = $this->talent();
        $offer = $this->application($position, $talent, 'tawaran_kerja');
        $position->update(['filled_count' => 1]);

        $this->take($user, $offer)->assertRedirect();

        $this->assertSame('tawaran_kerja', $offer->fresh()->status);
        $this->assertSame(1, $position->fresh()->filled_count);
        $this->assertNotSame(Availability::TerikatKontrak, $talent->fresh()->availability);
    }

    // ---- Closing ----

    public function test_the_tender_closes_when_every_position_is_filled(): void
    {
        $tender = $this->live([['group' => 'ahli', 'title' => 'Ahli Struktur', 'quota' => 1], ['group' => 'pendukung', 'title' => 'Operator Komputer', 'quota' => 1]]);
        [$userA, $a] = $this->talent('Ahmad');
        [$userB, $b] = $this->talent('Bayu');
        $this->take($userA, $this->application($this->position($tender, 'Ahli Struktur'), $a, 'tawaran_kerja'));
        $this->assertSame('aktif', $tender->fresh()->status);
        $this->take($userB, $this->application($this->position($tender, 'Operator Komputer'), $b, 'tawaran_kerja'));

        $tender->refresh();
        $this->assertSame('ditutup', $tender->status);
        $this->assertSame(TenderClosing::ALL_FILLED_NOTE, $tender->closed_note);
        $this->assertNotNull($tender->closed_at);
        $this->assertSame(['ditutup'], $this->positionsOf($tender)->pluck('status')->unique()->values()->all());
        Notification::assertSentToTimes($this->hrd(), TenderClosed::class, 1);
    }

    public function test_an_expired_tender_closes_with_its_open_applications(): void
    {
        $tender = $this->live();
        [, $a] = $this->talent();
        $open = $this->application($this->position($tender, 'Operator Komputer'), $a);

        $this->travel(31)->days();
        $this->artisan('kabelota:close-expired')->assertSuccessful();
        $this->artisan('kabelota:close-expired')->assertSuccessful();

        $this->assertSame('kedaluwarsa', $tender->fresh()->status);
        $this->assertSame('ditutup', $open->fresh()->status);
        $this->assertSame(TenderClosing::TENDER_CLOSED_MESSAGE, $open->fresh()->company_note);
        Notification::assertSentToTimes($a->user, TenderApplicationClosed::class, 1);
        $mail = Notification::sent($this->hrd(), TenderClosed::class)->first();
        $this->assertNotNull($mail);
        $this->assertStringContainsString('0 dari 3 orang', implode(' ', $mail->toMail($this->hrd())->viewData['facts']));
        $this->assertCount(1, Notification::sent($this->hrd(), TenderClosed::class));
    }

    public function test_the_company_closes_its_tender_by_hand(): void
    {
        $tender = $this->live();
        [, $a] = $this->talent();
        $open = $this->application($this->position($tender, 'Operator Komputer'), $a);

        $this->actingAs($this->otherHrd())->post(route('company.tenders.close', $tender))->assertNotFound();
        $this->actingAs($this->hrd())->post(route('company.tenders.close', $tender))
            ->assertRedirect(route('company.tenders.show', $tender))->assertSessionHas('toast');

        $this->assertSame('ditutup', $tender->fresh()->status);
        $this->assertSame('ditutup', $open->fresh()->status);
        Notification::assertSentTo($a->user, TenderApplicationClosed::class);
        Notification::assertNotSentTo($this->hrd(), TenderClosed::class);

        // Closing again changes nothing.
        $this->actingAs($this->hrd())->post(route('company.tenders.close', $tender))->assertSessionHas('toast.type', 'warning');

        // A draft cannot be closed.
        $draft = $this->makeTender();
        $this->actingAs($this->hrd())->post(route('company.tenders.close', $draft));
        $this->assertSame('draf', $draft->fresh()->status);
    }

    // ---- History ----

    public function test_history_tab_hired_page_and_talent_side_show_the_tender(): void
    {
        $tender = $this->live();
        [$user, $talent] = $this->talent('Dewi Direkrut');
        $this->take($user, $this->application($this->position($tender, 'Operator Komputer'), $talent, 'tawaran_kerja'));
        TenderClosing::close($tender, 'ditutup', TenderClosing::MANUAL_NOTE);

        Model::preventLazyLoading();
        $this->actingAs($this->hrd())->get(route('company.tenders.index', ['tab' => 'riwayat']))->assertOk()
            ->assertSee($tender->title)->assertSee('Terisi 1 dari 3 orang')->assertSee('Dewi Direkrut')
            ->assertSee($talent->phone)->assertSee('Unduh invoice');
        $this->actingAs($this->hrd())->get(route('company.hired'))->assertOk()->assertSee('Dewi Direkrut')->assertSee($tender->title);
        $this->actingAs($user)->get(route('talent.companies'))->assertOk()->assertSee($tender->title);
        $this->actingAs($user)->get(route('talent.applications'))->assertOk();
    }

    public function test_admin_table_shows_filled_and_applicants(): void
    {
        $tender = $this->live();
        [, $talent] = $this->talent();
        $this->application($this->position($tender, 'Operator Komputer'), $talent);

        $this->actingAs($this->admin())->get('/admin/tenders')->assertOk()->assertSee('Terisi')->assertSee('0/3')->assertSee('1 pelamar');
    }

    public function test_normal_job_flow_is_unchanged(): void
    {
        $job = $this->company()->jobPostings()->firstOrFail();
        [$user, $talent] = $this->talent();
        $app = JobApplication::create(['job_posting_id' => $job->id, 'talent_id' => $talent->id, 'status' => 'tawaran_kerja',
            'job_offer_position' => $job->title, 'job_offer_start_date' => today()->addWeek(), 'job_offered_at' => now(), 'job_offer_expires_at' => now()->addDays(7)]);

        $this->take($user, $app)->assertRedirect();
        $this->assertSame('diambil', $app->fresh()->status);
        $this->actingAs($this->hrd())->get(route('company.applicants', $job))->assertOk()->assertSee($talent->phone);
    }

    // ---- Grouped per tender: dashboard, Tender Saya, email digest ----

    public function test_perlu_tindakan_shows_one_disclosure_row_per_tender(): void
    {
        $tender = $this->live();
        $quiet = $this->live([['group' => 'ahli', 'title' => 'Ahli Sepi', 'quota' => 1]]);
        $quiet->update(['title' => 'Tender Sepi Tanpa Aksi']);
        foreach (['Ani', 'Bono', 'Cici'] as $name) {
            [, $t] = $this->talent($name);
            $this->application($this->position($tender, 'Operator Komputer'), $t);
        }
        [, $d] = $this->talent('Dodi');
        $this->application($this->position($tender, 'Ahli Struktur'), $d, 'tawaran_kerja');

        Model::preventLazyLoading();
        foreach ([route('company.dashboard'), route('company.tenders.index')] as $url) {
            $page = $this->actingAs($this->hrd())->get($url)->assertOk();
            $html = $page->getContent();
            $this->assertSame(1, substr_count($html, 'aria-controls="tt-'.$tender->id.'"'));
            $page->assertSee('aria-expanded="false"', false)->assertSee('3 pelamar baru')->assertSee('1 menunggu jawaban')
                ->assertSee('3 pelamar baru di Operator Komputer (Tenaga Pendukung)')
                ->assertSee(route('company.tenders.applicants', [$tender, $this->position($tender, 'Operator Komputer'), 'status' => 'baru']), false)
                ->assertDontSee('aria-controls="tt-'.$quiet->id.'"', false)
                // Never one plain row per position next to the group.
                ->assertDontSee('pelamar baru di Operator Komputer</span>', false);
        }
    }

    public function test_tender_applicants_are_mailed_as_one_digest_per_tender_per_six_hours(): void
    {
        $tender = $this->live([['group' => 'pendukung', 'title' => 'Operator Komputer', 'quota' => 10], ['group' => 'pendukung', 'title' => 'Drafter', 'quota' => 10]]);
        $hrd = $this->hrd();

        for ($i = 0; $i < 10; $i++) {
            [$user] = $this->talent('Pelamar '.$i);
            $this->actingAs($user)->post(route('tenders.apply', [$tender, $this->position($tender, $i % 2 ? 'Drafter' : 'Operator Komputer')]))->assertRedirect();
            $this->travel(5)->minutes();
            $this->artisan('kabelota:tender-digest')->assertSuccessful();
        }

        Notification::assertSentToTimes($hrd, TenderApplicantsDigest::class, 1);
        Notification::assertNotSentTo($hrd, ApplicationReceived::class);

        // After the window the hourly command sends the other nine in one summary.
        $this->travel(6)->hours();
        $this->artisan('kabelota:tender-digest')->assertSuccessful();
        $this->artisan('kabelota:tender-digest')->assertSuccessful();
        $digests = Notification::sent($hrd, TenderApplicantsDigest::class);
        $this->assertCount(2, $digests);
        $this->assertSame(['Operator Komputer' => 4, 'Drafter' => 5], $digests->last()->counts);
        $this->assertSame(route('company.tenders.show', $tender), $digests->last()->toMail($hrd)->actionUrl);
    }

    public function test_normal_job_applicants_still_mail_per_applicant(): void
    {
        $job = $this->company()->jobPostings()->open()->firstOrFail();
        [$user] = $this->talent();
        $this->actingAs($user)->post(route('jobs.apply', $job), ['message' => 'Siap.']);

        Notification::assertSentTo($this->hrd(), ApplicationReceived::class);
        Notification::assertNotSentTo($this->hrd(), TenderApplicantsDigest::class);
    }

    public function test_an_applicant_in_the_same_second_as_a_digest_is_in_the_next_one(): void
    {
        $this->freezeSecond();
        $tender = $this->live();
        $position = $this->position($tender, 'Operator Komputer');
        [, $a] = $this->talent('Awal');
        $this->application($position, $a);
        $this->assertTrue(TenderDigest::sendIfDue($tender->fresh()));

        [, $b] = $this->talent('Sedetik');
        $this->application($position, $b);
        $this->travel(6)->hours();
        $this->artisan('kabelota:tender-digest')->assertSuccessful();

        $digests = Notification::sent($this->hrd(), TenderApplicantsDigest::class);
        $this->assertCount(2, $digests);
        $this->assertSame(['Operator Komputer' => 1], $digests->last()->counts);
    }

    public function test_revenue_chart_has_a_tender_series_with_exact_values(): void
    {
        $this->freezeTime();
        $widget = new RevenueChart;
        $data = fn () => (new \ReflectionMethod($widget, 'getData'))->invoke($widget);
        $before = $data();
        $yearBefore = $widget->getDescription();

        $company = $this->company();
        $make = fn (string $status, ?\DateTimeInterface $approved, int $price) => $company->tenders()->create([
            'title' => 'Pendapatan '.$status, 'project_name' => 'P', 'location' => 'Palu', 'description' => 'Deskripsi tender pendapatan uji.',
            'status' => $status, 'price' => $price, 'approved_at' => $approved,
        ]);
        $make('aktif', now(), 750000);
        $make('ditutup', now()->subMonth(), 1500000);
        $make('kedaluwarsa', now()->subYears(2), 900000);
        $make('ditolak', now(), 5000000);
        $make('menunggu', null, 750000);

        $after = $data();
        $series = collect($after['datasets'])->firstWhere('label', 'Tender Proyek');
        $this->assertSame([0, 0, 0, 0, 1500000, 750000], array_map('intval', $series['data']));
        // The other series do not change.
        $this->assertSame($before['datasets'], array_values(array_filter($after['datasets'], fn ($d) => $d['label'] !== 'Tender Proyek')));

        $year = (int) JobPosting::whereNotNull('approved_at')->whereYear('approved_at', now()->year)->sum('price')
            + (int) JobCreditPurchase::where('status', 'disetujui')->whereYear('approved_at', now()->year)->sum('price')
            + 750000 + (now()->subMonth()->year === now()->year ? 1500000 : 0);
        $this->assertStringContainsString('Total tahun ini '.Chart::rupiah($year).'.', $widget->getDescription());
        $this->assertNotSame($yearBefore, $widget->getDescription());
    }
}
