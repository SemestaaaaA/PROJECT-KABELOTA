<?php

namespace Tests\Feature;

use App\Models\JobApplication;
use App\Models\RecruitmentOffer;
use App\Models\Talent;
use App\Models\User;
use App\Support\PaidListing;
use App\Support\TenderClosing;
use App\Support\TenderPositions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Every page renders without lazy-loaded relations (N+1 queries), for each role. */
class NoLazyLoadingTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Model::preventLazyLoading();
    }

    protected function tearDown(): void
    {
        Model::preventLazyLoading(false);
        parent::tearDown();
    }

    public function test_pages_render_without_lazy_loading(): void
    {
        $talent = Talent::whereHas('offers')->firstOrFail();
        $talentUser = User::factory()->create(['role' => 'talenta']);
        $talent->update(['user_id' => $talentUser->id]);
        $hrd = User::where('email', 'hrd@demo.kabelota.test')->firstOrFail();
        $admin = User::where('role', 'admin')->firstOrFail();
        $job = $hrd->company->jobPostings()->firstOrFail();
        JobApplication::firstOrCreate(['job_posting_id' => $job->id, 'talent_id' => $talent->id], ['status' => 'baru']);

        $public = ['/', '/talenta', '/lowongan', route('companies.show', $hrd->company), '/tentang', '/kontak', '/untuk-perusahaan', '/testimoni'];
        foreach ($public as $url) {
            $this->get($url)->assertOk();
        }

        // Full lists and detail pages for a signed-in talent.
        foreach (['/talenta?view=list', route('jobs.show', $job), '/lowongan', '/kontak', route('companies.show', $hrd->company)] as $url) {
            $this->actingAs($talentUser)->get($url)->assertOk();
        }

        // Tayang profil (paid_listing): a running listing on the cards, the talent page with a purchase.
        PaidListing::save(['enabled' => true], $admin);
        $talent->listings()->create(['starts_at' => now(), 'ends_at' => now()->addDays(14)]);
        $talent->listingPurchases()->create(['quantity' => 5, 'price' => 50000, 'status' => 'menunggu', 'proof_path' => 'payment-proofs/x.jpg']);
        foreach (['/talenta', '/talenta?tayang=1'] as $url) {
            $this->get($url)->assertOk();
        }

        foreach (['/profil', '/tawaran', '/lamaran', '/akun', '/talenta/dasbor', '/talenta/perusahaan', '/talenta/tayang', '/talenta?view=list&tayang=1', route('talents.show', $talent)] as $url) {
            $this->actingAs($talentUser)->get($url)->assertOk();
        }

        foreach (['/perusahaan', '/perusahaan/lowongan', '/perusahaan/lowongan?tab=riwayat', '/perusahaan/tawaran', '/perusahaan/tawaran?urut=talenta', '/perusahaan/talenta-direkrut', '/perusahaan/profil', route('company.applicants', $job), '/lowongan/pasang', route('talents.show', $talent)] as $url) {
            $this->actingAs($hrd)->get($url)->assertOk();
        }

        // Tender Proyek (war_tender): list (every tab), form, edit and status page with positions in three kelompok.
        $tender = $hrd->company->tenders()->create(['title' => 'Tender N+1', 'project_name' => 'Proyek N+1', 'location' => 'Palu', 'description' => 'Deskripsi tender untuk uji tanpa lazy loading.']);
        TenderPositions::sync($tender, [
            ['group' => 'ahli', 'title' => 'Ahli Struktur', 'skk_level' => 7, 'skk_field' => 'Ahli Teknik Bangunan Gedung', 'quota' => 1],
            ['group' => 'sub_ahli', 'title' => 'Quality Engineer', 'quota' => 5],
            ['group' => 'pendukung', 'title' => 'Operator Komputer', 'quota' => 1],
        ]);
        $sent = $hrd->company->tenders()->create(['title' => 'Tender Terkirim', 'project_name' => 'Proyek', 'location' => 'Palu', 'description' => 'Deskripsi tender terkirim.', 'status' => 'menunggu', 'queue_number' => 1, 'payment_proof_path' => 'tender-proofs/x.jpg', 'paid_positions' => 20]);
        TenderPositions::sync($sent, [['group' => 'ahli', 'title' => 'Ahli Jalan', 'quota' => 2]]);
        foreach (['/perusahaan/tender', '/perusahaan/tender?tab=draf', '/perusahaan/tender?tab=riwayat', '/perusahaan/tender/buat', route('company.tenders.show', $tender), route('company.tenders.edit', $tender), route('company.tenders.show', $sent), route('company.tenders.invoice', $sent), '/untuk-perusahaan'] as $url) {
            $this->actingAs($hrd)->get($url)->assertOk();
        }

        // Tender Proyek, talent side: the public list and detail of a live tender, and Lamaran with a tender application.
        $sent->update(['status' => 'aktif', 'closes_at' => today()->addDays(30), 'approved_at' => now()]);
        $sent->positions()->update(['status' => 'aktif', 'closes_at' => today()->addDays(30)]);
        JobApplication::create(['job_posting_id' => $sent->positions()->value('id'), 'talent_id' => $talent->id, 'status' => 'baru']);
        foreach (['/tender', '/tender?kelompok=ahli&bidang=Ahli%20Geoteknik&q=Proyek', route('tenders.show', $sent)] as $url) {
            $this->get($url)->assertOk();
            $this->actingAs($talentUser)->get($url)->assertOk();
        }
        $this->actingAs($talentUser)->get('/lamaran')->assertOk()->assertSee('Tender Proyek');

        // Tender Proyek, company side (W4): live tender page, applicants per position, Riwayat with hires, admin table.
        $position = $sent->positions()->firstOrFail();
        foreach ([route('company.tenders.show', $sent), route('company.tenders.applicants', [$sent, $position]), '/perusahaan/tender?tab=aktif'] as $url) {
            $this->actingAs($hrd)->get($url)->assertOk();
        }
        JobApplication::where('job_posting_id', $position->id)->update(['status' => 'diambil', 'job_offer_position' => 'Ahli Jalan', 'status_changed_at' => now()]);
        TenderClosing::close($sent, 'ditutup', 'Uji');
        foreach (['/perusahaan/tender?tab=riwayat', route('company.tenders.show', $sent), '/perusahaan/talenta-direkrut', route('company.tenders.applicants', [$sent, $position])] as $url) {
            $this->actingAs($hrd)->get($url)->assertOk();
        }
        $this->actingAs($talentUser)->get('/talenta/perusahaan')->assertOk();
        $this->actingAs($admin)->get('/admin/tenders')->assertOk();

        foreach (['/admin', '/admin/companies', '/admin/job-postings', '/admin/talent', '/admin/job-applications', '/admin/recruitment-offers', '/admin/contact-messages', '/admin/pembelian-tayang', '/admin/harga-lowongan'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }

        $this->assertTrue(RecruitmentOffer::exists());
    }

    /** Add-on pages (shortlist, compare_talents, saved_searches, company_members), for the owner and a team member. */
    public function test_addon_pages_render_without_lazy_loading(): void
    {
        $hrd = User::where('email', 'hrd@demo.kabelota.test')->firstOrFail();
        $company = $hrd->company;
        $talents = Talent::where('is_visible', true)->take(3)->get();
        foreach ($talents as $talent) {
            $company->shortlists()->create(['talent_id' => $talent->id, 'note' => 'Catatan']);
        }
        $company->savedSearches()->create(['name' => 'Alumni Palu', 'filters' => ['tipe' => 'alumni', 'lokasi' => 'Palu', 'jenjang' => ['7']], 'active' => true]);
        $member = User::forceCreate(['name' => 'Anggota', 'email' => 'anggota.n1@uji.test', 'role' => 'perusahaan', 'password' => 'password', 'email_verified_at' => now()]);
        $company->members()->create(['user_id' => $member->id, 'email' => $member->email, 'invited_at' => now(), 'accepted_at' => now()]);
        $company->members()->create(['email' => 'tunggu@uji.test', 'invited_at' => now()]);

        $compare = route('company.compare', ['ids' => $talents->pluck('id')->all()]);
        $pages = ['/talenta', route('talents.show', $talents[0]), '/perusahaan/shortlist', '/perusahaan/shortlist?urut=nama', $compare, '/perusahaan/pencarian-tersimpan', '/perusahaan'];
        foreach ([...$pages, '/perusahaan/tim'] as $url) {
            $this->actingAs($hrd)->get($url)->assertOk();
        }
        foreach ([...$pages, '/perusahaan/lowongan', '/perusahaan/tawaran', '/perusahaan/tender'] as $url) {
            $this->actingAs($member)->get($url)->assertOk();
        }
    }

    /** The shortlist page runs the same number of queries for 2 or 12 rows. */
    public function test_shortlist_page_has_no_n_plus_one(): void
    {
        $hrd = User::where('email', 'hrd@demo.kabelota.test')->firstOrFail();
        $count = function (int $rows) use ($hrd): int {
            $hrd->company->shortlists()->delete();
            foreach (Talent::factory()->count($rows)->create(['is_visible' => true]) as $talent) {
                $hrd->company->shortlists()->create(['talent_id' => $talent->id]);
            }
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($hrd)->get('/perusahaan/shortlist')->assertOk();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };

        $this->assertSame($count(2), $count(12));
    }
}
