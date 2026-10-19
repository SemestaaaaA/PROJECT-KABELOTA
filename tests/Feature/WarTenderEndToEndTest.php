<?php

namespace Tests\Feature;

use App\Enums\Availability;
use App\Filament\Resources\Tenders\Pages\ListTenders;
use App\Models\JobApplication;
use App\Models\Talent;
use App\Models\Tender;
use App\Models\User;
use App\Notifications\TenderApproved;
use App\Notifications\TenderRevisionRequested;
use App\Support\TenderClosing;
use App\Support\TenderReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Concerns\WarTenderHelpers;
use Tests\TestCase;

/** Tender Proyek from draft to the closing report, through the real routes and admin actions. */
class WarTenderEndToEndTest extends TestCase
{
    use RefreshDatabase;
    use WarTenderHelpers;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
    }

    private function talent(string $name): array
    {
        $user = User::factory()->create(['role' => 'talenta']);
        $talent = Talent::factory()->create(['user_id' => $user->id, 'name' => $name, 'availability' => Availability::Tersedia, 'phone' => '081377'.random_int(100000, 999999)]);

        return [$user, $talent];
    }

    public function test_full_lifecycle_from_draft_to_the_closing_pdf(): void
    {
        $positions = [
            ['group' => 'pendukung', 'title' => 'Operator Komputer', 'quota' => 1],
            ['group' => 'pendukung', 'title' => 'Admin Proyek', 'quota' => 2],
        ];
        $this->actingAs($this->hrd())->post(route('company.tenders.store'), $this->tenderPayload(['title' => 'Tender Uji Ujung ke Ujung', 'positions' => $positions]))->assertSessionHasNoErrors();
        $tender = Tender::latest('id')->firstOrFail();
        $this->assertSame('draf', $tender->status);

        // Pay and send, admin asks a revision, company resends, admin approves.
        $files = fn () => ['payment_proof' => UploadedFile::fake()->image('bukti.jpg'), 'document' => UploadedFile::fake()->create('kak.pdf', 100, 'application/pdf')];
        $this->post(route('company.tenders.submit', $tender), $files())->assertSessionHasNoErrors();
        $this->assertSame(['menunggu', 1], [$tender->fresh()->status, $tender->fresh()->queue_number]);

        $this->actingAs($this->admin());
        Livewire::test(ListTenders::class)->callTableAction('revisi', $tender, data: ['note' => 'Persyaratan Kualifikasi kurang jelas.']);
        Notification::assertSentTo($this->hrd(), TenderRevisionRequested::class);
        $this->actingAs($this->hrd())->post(route('company.tenders.submit', $tender), ['document' => UploadedFile::fake()->create('kak2.pdf', 100, 'application/pdf')])->assertSessionHasNoErrors();
        $this->actingAs($this->admin());
        Livewire::test(ListTenders::class)->callTableAction('setujui', $tender);
        Notification::assertSentTo($this->hrd(), TenderApproved::class);
        $this->assertSame('aktif', $tender->fresh()->status);

        // The talent applies, the company offers, the talent takes it.
        $komputer = $this->positionsOf($tender)->firstWhere('title', 'Operator Komputer');
        [$user, $talent] = $this->talent('Rina Direkrut');
        $this->actingAs($user)->post(route('tenders.apply', [$tender, $komputer]), ['message' => 'Siap.'])->assertRedirect(route('talent.applications'));
        $application = JobApplication::where('talent_id', $talent->id)->sole();
        $application->update(['status' => 'ditinjau']);
        $this->actingAs($this->hrd())->post(route('company.job-offer.store', ['lamaran', $application->id]), [
            'job_offer_position' => 'Operator Komputer', 'job_offer_start_date' => today()->addWeek()->toDateString(),
        ])->assertSessionHasNoErrors();
        $this->assertSame('tawaran_kerja', $application->fresh()->status);
        $this->actingAs($user)->post(route('talent.job-offer.accept', ['lamaran', $application->id]))->assertRedirect();

        $this->assertSame(1, $komputer->fresh()->filled_count);
        $this->assertSame('aktif', $tender->fresh()->status, 'Admin Proyek is still empty');

        // Close by hand: history shows it and the report downloads.
        $this->actingAs($this->hrd())->post(route('company.tenders.close', $tender))->assertSessionHas('toast');
        $this->get(route('company.tenders.index', ['tab' => 'riwayat']))->assertOk()
            ->assertSee('Tender Uji Ujung ke Ujung')->assertSee('Rina Direkrut')->assertSee(route('company.tenders.report', $tender));

        $response = $this->get(route('company.tenders.report', $tender))->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString(TenderReport::number($tender).'.pdf', $response->headers->get('Content-Disposition'));
    }

    public function test_report_html_has_the_summary_groups_and_quota(): void
    {
        $tender = $this->makeTender(null, ['status' => 'aktif', 'approved_at' => now()->subDays(5), 'closes_at' => today()->addDays(5), 'document_path' => 'tender-documents/k.pdf'], [
            ['group' => 'ahli', 'title' => 'Ahli Struktur', 'skk_field' => 'Ahli Teknik Bangunan Gedung', 'skk_level' => 8, 'experience_years' => 5, 'quota' => 1],
            ['group' => 'pendukung', 'title' => 'Operator Komputer', 'quota' => 2],
        ]);
        $this->positionsOf($tender)->firstWhere('title', 'Ahli Struktur')->update(['filled_count' => 1]);
        TenderClosing::close($tender, 'ditutup', TenderClosing::MANUAL_NOTE);

        $html = TenderReport::html($tender->fresh());
        foreach (['Persyaratan Kualifikasi', 'Tender Uji', 'Proyek Uji', 'Palu', Tender::GROUPS['ahli'], Tender::GROUPS['pendukung'], 'Ahli Struktur', 'Madya', '1/1 penuh', '0/2 kosong', 'Total', '1/3', 'Ditutup', TenderClosing::MANUAL_NOTE, TenderReport::number($tender)] as $needle) {
            $this->assertStringContainsString($needle, $html, $needle);
        }
        $this->assertStringNotContainsStringIgnoringCase('Dokumen tender', $html);
    }

    public function test_expired_tender_report_is_available_too(): void
    {
        $tender = $this->makeTender(null, ['status' => 'aktif', 'approved_at' => now()->subDays(40), 'closes_at' => today()->subDay()]);
        $this->assertSame(1, TenderClosing::expireDue());
        $this->actingAs($this->hrd())->get(route('company.tenders.report', $tender))->assertOk();
    }

    public function test_report_is_owner_only_and_closed_only(): void
    {
        $closed = $this->makeTender(null, ['status' => 'ditutup', 'closed_at' => now()]);
        $live = $this->makeTender(null, ['status' => 'aktif', 'closes_at' => today()->addDay()]);
        $url = route('company.tenders.report', $closed);

        $this->get($url)->assertRedirect();
        $this->actingAs($this->otherHrd())->get($url)->assertNotFound();
        [$talentUser] = $this->talent('Bukan Pemilik');
        $this->actingAs($talentUser)->get($url)->assertRedirect(route('home'));

        $this->actingAs($this->admin())->get($url)->assertRedirect(route('home'));
        $this->actingAs($this->hrd())->get(route('company.tenders.report', $live))->assertNotFound();
        $this->actingAs($this->hrd())->get($url)->assertOk();
    }

    public function test_report_is_gated_by_the_package(): void
    {
        $closed = $this->makeTender(null, ['status' => 'ditutup', 'closed_at' => now()]);
        config(['kabelota.package' => 'basic', 'kabelota.features.war_tender' => 'pro']);
        $this->actingAs($this->hrd())->get(route('company.tenders.report', $closed))->assertNotFound();
    }

    public function test_the_label_is_persyaratan_kualifikasi_everywhere_for_the_company(): void
    {
        $tender = $this->makeTender(null, ['status' => 'draf']);
        $this->actingAs($this->hrd())->get(route('company.tenders.show', $tender))->assertOk()->assertSee('Persyaratan Kualifikasi')->assertDontSee('Dokumen tender');
        $this->get(route('company.tenders.create'))->assertOk()->assertDontSee('dokumen tender');
    }
}
