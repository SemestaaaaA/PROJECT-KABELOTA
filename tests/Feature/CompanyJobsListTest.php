<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\Talent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Lowongan Saya: Aktif and Riwayat tabs with counts, status/package/search filters and validated sorts. */
class CompanyJobsListTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function hrd(): User
    {
        return User::where('email', 'hrd@demo.kabelota.test')->firstOrFail();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->hrd()->company->jobPostings()->delete();
    }

    private function job(string $title, string $status, int $closesInDays, array $extra = [], int $applicants = 0, int $new = 0): JobPosting
    {
        $job = JobPosting::create($extra + [
            'company_id' => $this->hrd()->company->id, 'title' => $title, 'package' => 'reguler', 'location' => 'Palu',
            'duration_months' => 3, 'description' => 'Uji', 'status' => $status, 'closes_at' => today()->addDays($closesInDays),
        ]);
        foreach (range(1, $applicants) as $i) {
            if ($applicants === 0) {
                break;
            }
            JobApplication::create(['job_posting_id' => $job->id, 'talent_id' => Talent::factory()->create()->id, 'status' => $i <= $new ? 'baru' : 'ditinjau']);
        }

        return $job;
    }

    /** Six postings, one per derived status (two live). */
    private function seedJobs(): void
    {
        $this->job('Tayang Satu', 'aktif', 5, ['package' => 'magang'], 3, 1);
        $this->job('Tayang Dua', 'aktif', 20, [], 1, 1);
        $this->job('Menunggu Cek', 'menunggu_verifikasi', 30, ['payment_proof_path' => 'bukti/uji.jpg']);
        $this->job('Ditutup Lama', 'ditutup', 10, [], 4);
        $this->job('Habis Tayang', 'aktif', -2, [], 2, 2);
        $this->job('Bayar Ditolak', 'ditolak', 30);
        DB::table('job_postings')->where('title', 'Tayang Satu')->update(['created_at' => now()->subDays(3)]);
        DB::table('job_postings')->where('title', 'Tayang Dua')->update(['created_at' => now()->subDays(1)]);
        DB::table('job_postings')->where('title', 'Menunggu Cek')->update(['created_at' => now()->subDays(2)]);
    }

    /** Job titles in page order. */
    private function titles(string $html): array
    {
        preg_match_all('/<h2 class="jl-title">([^<]+)<\/h2>/', $html, $m);

        return array_map('html_entity_decode', $m[1]);
    }

    public function test_tabs_split_active_and_history_with_counts(): void
    {
        $this->seedJobs();
        $this->actingAs($this->hrd());

        $aktif = $this->get(route('company.jobs'))->assertOk();
        $this->assertSame(['Tayang Dua', 'Menunggu Cek', 'Tayang Satu'], $this->titles($aktif->getContent()));
        $aktif->assertSee('aria-current="page"', false)->assertSeeInOrder(['Aktif', '3', 'Riwayat', '3']);

        $riwayat = $this->get(route('company.jobs', ['tab' => 'riwayat']))->assertOk();
        $this->assertEqualsCanonicalizing(['Ditutup Lama', 'Habis Tayang', 'Bayar Ditolak'], $this->titles($riwayat->getContent()));
        // Closed postings keep their applicants and the invoice.
        $closed = JobPosting::where('title', 'Ditutup Lama')->firstOrFail();
        $riwayat->assertSee('4 pelamar')->assertSee(route('company.applicants', $closed), false)
            ->assertSee(route('jobs.posting.invoice', $closed), false)
            ->assertSee('Masa tayang habis')->assertSee('Pembayaran ditolak')
            ->assertDontSee('Tutup lowongan ini?');
    }

    public function test_status_filter_is_per_tab(): void
    {
        $this->seedJobs();
        $this->actingAs($this->hrd());

        $this->assertSame(['Menunggu Cek'], $this->titles($this->get(route('company.jobs', ['status' => 'menunggu_verifikasi']))->getContent()));
        $this->assertSame(['Habis Tayang'], $this->titles($this->get(route('company.jobs', ['tab' => 'riwayat', 'status' => 'kedaluwarsa']))->getContent()));
        $this->assertSame(['Bayar Ditolak'], $this->titles($this->get(route('company.jobs', ['tab' => 'riwayat', 'status' => 'ditolak']))->getContent()));
        // A Riwayat status on the Aktif tab is ignored, not an empty list.
        $this->assertCount(3, $this->titles($this->get(route('company.jobs', ['status' => 'ditutup']))->getContent()));
    }

    public function test_sorts_by_applicants_new_applicants_and_dates(): void
    {
        $this->seedJobs();
        $this->actingAs($this->hrd());
        $titles = fn (array $p) => $this->titles($this->get(route('company.jobs', $p))->assertOk()->getContent());

        $this->assertSame(['Tayang Satu', 'Tayang Dua', 'Menunggu Cek'], $titles(['urut' => 'pelamar', 'arah' => 'desc']));
        $this->assertSame(['Menunggu Cek', 'Tayang Dua', 'Tayang Satu'], $titles(['urut' => 'pelamar', 'arah' => 'asc']));
        $this->assertSame(['Tayang Satu', 'Tayang Dua', 'Menunggu Cek'], $titles(['urut' => 'tayang_sampai', 'arah' => 'asc']));
        $this->assertSame(['Tayang Satu', 'Menunggu Cek', 'Tayang Dua'], $titles(['urut' => 'dibuat', 'arah' => 'asc']));
        $this->assertSame(['Ditutup Lama', 'Habis Tayang', 'Bayar Ditolak'], $titles(['tab' => 'riwayat', 'urut' => 'pelamar', 'arah' => 'desc']));
        $this->assertSame('Habis Tayang', $titles(['tab' => 'riwayat', 'urut' => 'pelamar_baru', 'arah' => 'desc'])[0]);
    }

    public function test_package_and_search_filters_also_narrow_the_tab_counts(): void
    {
        $this->seedJobs();
        $this->actingAs($this->hrd());

        $this->assertSame(['Tayang Satu'], $this->titles($this->get(route('company.jobs', ['paket' => 'magang']))->getContent()));
        $page = $this->get(route('company.jobs', ['q' => 'tayang']))->assertOk();
        $this->assertSame(['Tayang Dua', 'Tayang Satu'], $this->titles($page->getContent()));
        // "Habis Tayang" matches too, in Riwayat; the tab links keep the search.
        $page->assertSeeInOrder(['Aktif', '2', 'Riwayat', '1'])->assertSee(e(route('company.jobs', ['tab' => 'riwayat', 'q' => 'tayang'])), false);

        $this->get(route('company.jobs', ['q' => 'tidak ada']))->assertOk()->assertSee('Tidak ada lowongan yang cocok')->assertSee('Hapus filter');
    }

    public function test_search_wildcards_match_literally(): void
    {
        $this->seedJobs();
        $this->job('Drafter_Jalan 50%', 'aktif', 9);
        $this->actingAs($this->hrd());
        $titles = fn (string $q) => $this->titles($this->get(route('company.jobs', ['q' => $q]))->assertOk()->getContent());

        $this->assertSame(['Drafter_Jalan 50%'], $titles('%'));
        $this->assertSame(['Drafter_Jalan 50%'], $titles('_'));
        $this->assertSame([], $titles('\\'));
        $this->assertSame([], $titles('Tayang_Satu'));
    }

    public function test_unknown_or_array_params_fall_back_to_defaults(): void
    {
        $this->seedJobs();
        $this->actingAs($this->hrd());

        foreach ([
            ['tab' => ['riwayat'], 'urut' => ['pelamar'], 'arah' => ['asc'], 'status' => ['ditutup'], 'paket' => ['magang'], 'q' => ['x']],
            ['tab' => 'arsip', 'urut' => 'applications_count desc, id', 'arah' => 'up', 'status' => 'aktif', 'paket' => 'emas'],
        ] as $params) {
            $this->assertSame(['Tayang Dua', 'Menunggu Cek', 'Tayang Satu'], $this->titles($this->get(route('company.jobs', $params))->assertOk()->getContent()), json_encode($params));
        }
    }

    public function test_only_own_postings_are_listed(): void
    {
        $this->seedJobs();
        $other = Company::where('id', '!=', $this->hrd()->company->id)->whereHas('jobPostings')->firstOrFail();

        $html = $this->actingAs($this->hrd())->get(route('company.jobs', ['tab' => 'riwayat']))->assertOk()->getContent()
            .$this->get(route('company.jobs'))->getContent();
        foreach ($other->jobPostings()->pluck('title') as $title) {
            $this->assertNotContains($title, $this->titles($html));
        }
    }

    public function test_empty_company_still_sees_the_first_posting_hint(): void
    {
        $this->actingAs($this->hrd())->get(route('company.jobs'))->assertOk()->assertSee('Belum ada lowongan')->assertDontSee('Tidak ada lowongan yang cocok');
    }

    public function test_pagination_keeps_the_query(): void
    {
        config(['kabelota.per_page' => 2]);
        $this->seedJobs();

        $this->actingAs($this->hrd())->get(route('company.jobs', ['urut' => 'pelamar', 'arah' => 'desc']))->assertOk()
            ->assertSee('urut=pelamar', false)->assertSee('page=2', false);
        $this->assertSame(['Menunggu Cek'], $this->titles($this->get(route('company.jobs', ['urut' => 'pelamar', 'arah' => 'desc', 'page' => 2]))->getContent()));
    }
}
