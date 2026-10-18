<?php

namespace Tests\Feature;

use App\Filament\Resources\JobPostings\Pages\ListJobPostings;
use App\Models\JobPosting;
use App\Models\Tender;
use App\Support\CompanyDashboardData;
use App\Support\TenderPositions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Concerns\WarTenderHelpers;
use Tests\TestCase;

/** War Tender W1: tables, models, and the invariant that tender positions never act as normal postings. */
class WarTenderModelTest extends TestCase
{
    use RefreshDatabase;
    use WarTenderHelpers;

    protected bool $seed = true;

    public function test_tables_and_columns_exist(): void
    {
        $this->assertTrue(Schema::hasColumns('tenders', [
            'company_id', 'title', 'project_name', 'description', 'location', 'status', 'price', 'days', 'paid_positions',
            'payment_proof_path', 'document_path', 'queue_number', 'revision_note', 'reject_reason',
            'submitted_at', 'approved_at', 'closes_at', 'closed_at', 'closed_note',
        ]));
        $this->assertTrue(Schema::hasColumns('job_postings', [
            'tender_id', 'group', 'education', 'skk_field', 'skk_level', 'experience_years', 'quota', 'filled_count', 'sort_order',
        ]));
    }

    public function test_new_tender_defaults_to_a_draft(): void
    {
        $tender = $this->company()->tenders()->create(['title' => 'T', 'project_name' => 'P', 'location' => 'Palu', 'description' => 'D']);

        $tender->refresh();
        $this->assertSame('draf', $tender->status);
        $this->assertSame(30, $tender->days);
        $this->assertSame('Draf', $tender->statusLabel());
        $this->assertTrue($tender->isEditable());
        $this->assertTrue($tender->isCancellable());
        $this->assertFalse($tender->isPaid());
    }

    public function test_status_helpers(): void
    {
        $tender = new Tender;
        foreach (array_keys(Tender::STATUSES) as $status) {
            $tender->status = $status;
            $this->assertSame(in_array($status, ['draf', 'perlu_revisi'], true), $tender->isEditable(), $status);
            $this->assertSame(in_array($status, ['draf', 'perlu_revisi', 'menunggu'], true), $tender->isCancellable(), $status);
        }
        // Every status sits in exactly one Tender Saya tab.
        $this->assertEqualsCanonicalizing(array_keys(Tender::STATUSES), array_merge(...array_values(Tender::TABS)));
    }

    public function test_positions_are_rows_with_server_derived_fields(): void
    {
        $tender = $this->makeTender();
        $positions = $tender->positions;

        $this->assertCount(12, $positions);
        $this->assertSame(16, $tender->headcount());
        $this->assertSame(range(0, 11), $positions->pluck('sort_order')->all());
        $this->assertSame('Tim Leader MK', $positions->first()->title);
        $this->assertSame('Operator Komputer', $positions->last()->title);

        foreach ($positions as $p) {
            $this->assertSame($tender->company_id, $p->company_id);
            $this->assertSame(JobPosting::TENDER_DRAFT, $p->status);
            $this->assertSame(0, $p->price);
            $this->assertSame($tender->days, $p->days);
            $this->assertSame($tender->location, $p->location);
            $this->assertTrue($p->isTenderPosition());
            $this->assertSame($p->group === 'pendukung' ? 'semua' : 'alumni', $p->audience);
            $this->assertSame($p->group === 'pendukung' ? 'reguler' : 'tenaga_ahli', $p->package);
            // The package and the audience agree, so an admin edit of the package keeps the same audience.
            $this->assertSame($p->audience, JobPosting::audienceFor($p->package));
        }

        $leader = $positions->firstWhere('title', 'Tim Leader MK');
        $this->assertSame(8, $leader->skk_level);
        $this->assertSame(8, $leader->min_jenjang);
        $this->assertSame(10, $leader->experience_years);
        $this->assertSame(10, $leader->min_experience);
        $this->assertSame('Ahli Manajemen Konstruksi', $leader->skk_field);
        $this->assertSame(5, $positions->firstWhere('title', 'Quality Engineer')->quota);
        $this->assertSame($tender->id, $leader->tender->id);
    }

    public function test_rows_are_stored_kelompok_first_whatever_the_input_order(): void
    {
        $rows = self::examplePositions();
        $tender = $this->makeTender(positions: array_reverse($rows));

        $groups = $tender->positions->pluck('group')->unique()->values()->all();
        $this->assertSame(['ahli', 'sub_ahli', 'pendukung'], $groups);
        // Inside a kelompok the form order stays.
        $this->assertSame('Ahli MEP', $tender->positions->first()->title);
    }

    public function test_non_skk_clears_the_skk_field_and_the_client_cannot_choose_the_audience(): void
    {
        $tender = $this->makeTender(positions: [
            ['group' => 'ahli', 'title' => 'Ahli Jalan', 'skk_field' => 'Ahli Teknik Jalan', 'skk_level' => null, 'quota' => 1, 'audience' => 'mahasiswa', 'status' => 'aktif', 'price' => 5],
        ]);
        $p = $tender->positions->first();

        $this->assertNull($p->skk_field);
        $this->assertNull($p->skk_level);
        $this->assertSame('alumni', $p->audience);
        $this->assertSame(JobPosting::TENDER_DRAFT, $p->status);
        $this->assertSame(0, $p->price);
    }

    public function test_sync_replaces_the_positions(): void
    {
        $tender = $this->makeTender();
        TenderPositions::sync($tender, [['group' => 'pendukung', 'title' => 'Drafter', 'quota' => 2]]);

        $this->assertSame(['Drafter'], $this->positionsOf($tender)->pluck('title')->all());
        $this->assertSame(2, $tender->fresh()->headcount());
    }

    public function test_deleting_a_tender_deletes_its_positions_never_orphans_them(): void
    {
        $tender = $this->makeTender();
        $before = JobPosting::withoutGlobalScope(JobPosting::STANDALONE)->count();

        $tender->delete();

        $this->assertSame($before - 12, JobPosting::withoutGlobalScope(JobPosting::STANDALONE)->count());
        $this->assertSame(0, JobPosting::withoutGlobalScope(JobPosting::STANDALONE)->whereNull('tender_id')->where('title', 'Tim Leader MK')->count());
    }

    public function test_deleting_the_company_deletes_its_tenders(): void
    {
        $company = $this->company();
        $this->makeTender($company);

        $company->delete();

        $this->assertSame(0, Tender::count());
        $this->assertSame(0, JobPosting::withoutGlobalScope(JobPosting::STANDALONE)->whereNotNull('tender_id')->count());
    }

    public function test_deleting_the_account_removes_tender_files_and_export_lists_tenders(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('tender-proofs/bukti.jpg', 'x');
        Storage::disk('local')->put('tender-documents/kak.pdf', 'x');
        $this->makeTender(attributes: ['status' => 'menunggu', 'payment_proof_path' => 'tender-proofs/bukti.jpg', 'document_path' => 'tender-documents/kak.pdf']);

        $export = $this->actingAs($this->hrd())->get('/akun/data')->assertOk()->streamedContent();
        $this->assertStringContainsString('Tim Leader MK', $export);

        $this->delete('/akun', ['current_password' => 'password', 'confirm' => 'HAPUS'])->assertRedirect(route('home'));

        Storage::disk('local')->assertMissing('tender-proofs/bukti.jpg');
        Storage::disk('local')->assertMissing('tender-documents/kak.pdf');
        $this->assertSame(0, Tender::count());
    }

    public function test_queue_number_follows_the_highest_waiting_tender(): void
    {
        $this->assertSame(1, Tender::nextQueueNumber());
        $this->makeTender(attributes: ['status' => 'menunggu', 'queue_number' => 4]);
        $this->makeTender(attributes: ['status' => 'aktif', 'queue_number' => 9]);

        $this->assertSame(5, Tender::nextQueueNumber());
    }

    /**
     * Positions of a live tender (as W3 will make them: status aktif, closes_at ahead) still stay out of every normal
     * posting list and count, because the STANDALONE scope filters on tender_id, not on the status.
     */
    public function test_positions_never_appear_as_normal_postings(): void
    {
        Cache::flush();
        $company = $this->company();
        $before = [
            'all' => JobPosting::count(),
            'open' => JobPosting::open()->count(),
            'company' => $company->jobPostings()->count(),
            'live' => (new CompanyDashboardData($company))->jobs()['live'],
        ];

        $tender = $this->makeTender($company, ['status' => 'aktif']);
        JobPosting::withoutGlobalScope(JobPosting::STANDALONE)->where('tender_id', $tender->id)->update([
            'status' => 'aktif', 'closes_at' => today()->addDays(20), 'approved_at' => now(), 'title' => 'Posisi Tender Rahasia',
        ]);
        $position = $this->positionsOf($tender)->first();

        $this->assertSame($before['all'], JobPosting::count());
        $this->assertSame($before['open'], JobPosting::open()->count());
        $this->assertSame($before['company'], $company->fresh()->jobPostings()->count());
        $this->assertSame($before['live'], (new CompanyDashboardData($company->fresh()))->jobs()['live']);
        $this->assertSame(0, JobPosting::where('title', 'Posisi Tender Rahasia')->count());

        // Public pages.
        $this->get('/lowongan')->assertOk()->assertDontSee('Posisi Tender Rahasia');
        $this->get('/lowongan?q=Rahasia')->assertOk()->assertDontSee('Posisi Tender Rahasia');
        $this->get('/')->assertOk()->assertDontSee('Posisi Tender Rahasia');
        $this->get(route('companies.show', $company))->assertOk()->assertDontSee('Posisi Tender Rahasia');
        $this->get(route('jobs.show', $position->id))->assertNotFound();
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/lowongan/'.$position->id.'<', false);

        // The company's own normal pages.
        $this->actingAs($this->hrd())->get('/perusahaan/lowongan')->assertOk()->assertDontSee('Posisi Tender Rahasia');
        // The old applicants URL (email links) moves to the position page under the tender (W4).
        $this->get(route('company.applicants', $position->id))->assertRedirect(route('company.tenders.applicants', [$position->tender_id, $position->id]));

        // Admin: postings resource and counts.
        $this->actingAs($this->admin());
        Livewire::test(ListJobPostings::class)->assertCanNotSeeTableRecords([$position]);

        // The expiry command leaves them alone (W4 closes tenders as a whole).
        JobPosting::withoutGlobalScope(JobPosting::STANDALONE)->whereKey($position->id)->update(['closes_at' => today()->subDay()]);
        $this->artisan('kabelota:close-expired')->assertSuccessful();
        $this->assertSame('aktif', $position->fresh()->status);
    }
}
