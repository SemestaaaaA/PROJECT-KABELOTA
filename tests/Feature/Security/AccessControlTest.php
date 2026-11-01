<?php

namespace Tests\Feature\Security;

use App\Models\JobApplication;
use App\Models\RecruitmentOffer;
use App\Models\Talent;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Who may open what: guests, talents and companies against admin routes, private files and other people's records. */
class AccessControlTest extends SecurityTestCase
{
    private function adminUrls(): array
    {
        return ['/admin', '/admin/talent', '/admin/companies', '/admin/job-postings', '/admin/tenders', '/admin/contact-messages', '/admin/job-applications',
            '/admin/recruitment-offers', '/admin/admin-activities', '/admin/testimoni', '/admin/harga-lowongan', '/admin/rekening-pembayaran',
            '/admin/job-credit-purchases', '/admin/pembelian-tayang', '/admin/profile'];
    }

    public function test_guests_are_sent_to_the_admin_login_for_every_admin_page(): void
    {
        foreach ($this->adminUrls() as $url) {
            $this->get($url)->assertRedirect('/admin/login');
        }
    }

    public function test_talent_and_company_accounts_cannot_open_any_admin_page(): void
    {
        foreach ([$this->talentUser(), $this->hrd()] as $user) {
            $this->actingAs($user);
            foreach ($this->adminUrls() as $url) {
                $this->assertContains($this->get($url)->getStatusCode(), [403, 302, 404], $url);
                $this->get($url)->assertDontSee('Admin Kabelota');
            }
        }
    }

    public function test_admin_can_open_the_admin_pages(): void
    {
        $this->actingAs($this->admin());
        foreach (['/admin', '/admin/talent', '/admin/companies', '/admin/tenders'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_cms_endpoints_are_for_admins_only(): void
    {
        foreach ([null, $this->talentUser(), $this->hrd()] as $user) {
            $user ? $this->actingAs($user) : null;
            $this->post('/cms/mode')->assertForbidden();
            $this->putJson('/cms/home.hero.title', ['html' => '<b>x</b>'])->assertForbidden();
            $this->getJson('/cms/home.hero.title/riwayat')->assertForbidden();
            $this->postJson('/cms/home.hero.title/pulihkan')->assertForbidden();
        }
    }

    public function test_admin_file_route_is_closed_to_everyone_but_admins(): void
    {
        Storage::fake('local');
        $company = $this->company();
        $company->update(['legal_doc_path' => UploadedFile::fake()->create('nib.pdf', 5, 'application/pdf')->store('legal-docs', 'local')]);
        $url = route('admin.file', ['legalitas', $company->id]);

        $this->get($url)->assertRedirect(route('login'));
        foreach ([$this->talentUser(), $this->hrd(), $this->rivalCompany()] as $user) {
            $this->actingAs($user)->get($url)->assertForbidden();
        }
        $this->actingAs($this->admin())->get($url)->assertOk();
        $this->actingAs($this->admin())->get(route('admin.file', ['legalitas', 99999]))->assertNotFound();
        $this->actingAs($this->admin())->get('/admin-file/..%2F..%2F.env/1')->assertNotFound();
    }

    public function test_cv_and_transcript_belong_to_owner_admin_or_visible_profile_companies(): void
    {
        Storage::fake('local');
        $owner = $this->talentUser();
        $talent = $owner->talent;
        $talent->update(['cv_path' => UploadedFile::fake()->create('cv.pdf', 5, 'application/pdf')->store('documents/cv', 'local')]);
        $url = route('talents.document', [$talent, 'cv']);

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($this->talentUser())->get($url)->assertForbidden();
        $this->actingAs($owner)->get($url)->assertOk();
        $this->actingAs($this->admin())->get($url)->assertOk();
        $this->actingAs($this->hrd())->get($url)->assertOk();

        $talent->update(['is_visible' => false]);
        $this->actingAs($this->hrd())->get($url)->assertForbidden();
        $this->actingAs($this->talentUser())->get($url)->assertForbidden();

        $this->actingAs($owner)->get(route('talents.document', [$talent, '..%2Fpasswd']))->assertNotFound();
        $this->actingAs($owner)->get('/talenta/'.$talent->slug.'/dokumen/skk')->assertNotFound();
    }

    public function test_hidden_profile_page_is_not_visible_to_other_members(): void
    {
        $owner = $this->talentUser(['is_visible' => false]);

        $this->actingAs($this->talentUser())->get(route('talents.show', $owner->talent))->assertNotFound();
        $this->actingAs($this->hrd())->get(route('talents.show', $owner->talent))->assertNotFound();
        $this->actingAs($owner)->get(route('talents.show', $owner->talent))->assertOk();
    }

    public function test_skk_barcode_images_stay_with_the_rules_of_can_view(): void
    {
        $owner = $this->talentUser();
        $cert = $owner->talent->certifications()->create(['jabatan_kerja' => 'Ahli Muda', 'jenjang' => 7, 'issued_at' => now()->subYear(), 'expires_at' => now()->addYear(), 'barcode_path' => 'skk-barcodes/x.bin', 'barcode_mime' => 'image/png']);

        $this->get(route('skk.barcode', $cert))->assertRedirect(route('login'));
        $this->actingAs($this->talentUser())->get(route('skk.barcode', $cert))->assertNotFound();
        $this->actingAs($this->rivalCompany())->get(route('skk.barcode', $cert))->assertNotFound();
    }

    public function test_one_company_cannot_touch_another_companys_tender_job_or_applications(): void
    {
        $owner = $this->hrd();
        $rival = $this->rivalCompany();
        $tender = $this->someTender($owner->company);
        $job = $this->someJob($owner->company);
        $applicant = Talent::factory()->create();
        $application = JobApplication::create(['job_posting_id' => $job->id, 'talent_id' => $applicant->id, 'status' => 'baru']);

        $this->actingAs($rival);
        $this->get(route('company.tenders.show', $tender))->assertNotFound();
        $this->get(route('company.tenders.edit', $tender))->assertNotFound();
        $this->put(route('company.tenders.update', $tender), $this->tenderPayload())->assertNotFound();
        $this->post(route('company.tenders.cancel', $tender))->assertNotFound();
        $this->post(route('company.tenders.close', $tender))->assertNotFound();
        $this->get(route('company.tenders.document', $tender))->assertNotFound();
        $this->get(route('company.tenders.report', $tender))->assertNotFound();
        $this->get(route('company.tenders.invoice', $tender))->assertNotFound();
        foreach ([
            $this->get(route('jobs.posting.status', $job)),
            $this->get(route('jobs.posting.invoice', $job)),
            $this->get(route('company.applicants', $job)),
            $this->post(route('company.jobs.close', $job)),
            $this->post(route('company.applications.update', $application), ['status' => 'ditinjau']),
            $this->post(route('company.job-offer.store', ['lamaran', $application->id]), ['job_offer_position' => 'X', 'job_offer_note' => 'y']),
        ] as $response) {
            $this->assertContains($response->getStatusCode(), [403, 404], $response->baseRequest->getRequestUri());
        }

        $this->assertSame('baru', $application->fresh()->status);
        $this->assertSame('aktif', $job->fresh()->status);
    }

    public function test_one_talent_cannot_answer_or_read_another_talents_records(): void
    {
        $victim = $this->talentUser();
        $attacker = $this->talentUser();
        $offer = RecruitmentOffer::create([
            'company_id' => $this->company()->id, 'talent_id' => $victim->talent->id, 'company_name' => 'PT A', 'contact_name' => 'B',
            'contact_email' => 'b@a.test', 'position' => 'Pengawas', 'message' => 'Pesan tawaran uji keamanan yang cukup panjang.', 'status' => 'menunggu',
        ]);
        $job = $this->someJob($this->company());
        $application = JobApplication::create(['job_posting_id' => $job->id, 'talent_id' => $victim->talent->id, 'status' => 'tawaran_kerja']);

        $this->actingAs($attacker);
        $this->post(route('talent.offers.respond', $offer), ['response' => 'diterima'])->assertForbidden();
        $this->post(route('talent.job-offer.accept', ['lamaran', $application->id]))->assertForbidden();
        $this->post(route('talent.job-offer.decline', ['lamaran', $application->id]))->assertForbidden();

        $this->assertSame('menunggu', $offer->fresh()->status);
        $this->assertSame('tawaran_kerja', $application->fresh()->status);
        $this->get(route('talent.applications'))->assertDontSee($job->title);
    }

    public function test_roles_cannot_cross_into_each_others_areas(): void
    {
        $this->actingAs($this->talentUser());
        foreach (['/perusahaan', '/perusahaan/tawaran', '/perusahaan/lowongan', '/perusahaan/tender', '/lowongan/pasang'] as $url) {
            $this->get($url)->assertRedirect(route('home'));
        }
        $this->actingAs($this->hrd());
        foreach (['/talenta/dasbor', '/profil', '/tawaran', '/lamaran'] as $url) {
            $this->get($url)->assertRedirect(route('home'));
        }
    }

    public function test_private_areas_send_guests_to_login(): void
    {
        foreach (['/akun', '/akun/data', '/talenta/dasbor', '/profil', '/tawaran', '/lamaran', '/perusahaan', '/perusahaan/tawaran', '/perusahaan/lowongan', '/perusahaan/tender', '/perusahaan/kredit', '/perusahaan/tim'] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }

    public function test_unverified_accounts_cannot_use_verified_only_areas(): void
    {
        $this->actingAs(User::factory()->unverified()->create(['role' => 'talenta']));
        $this->get('/profil')->assertRedirect(route('verification.notice'));
        $this->get('/talenta/dasbor')->assertRedirect(route('verification.notice'));
    }

    public function test_extra_fields_cannot_promote_accounts_or_verify_companies(): void
    {
        $this->post('/daftar', [
            'role' => 'perusahaan', 'name' => 'PT Nakal', 'email' => 'nakal@uji.test', 'password' => 'rahasia123', 'consent' => '1',
            'is_admin' => 1, 'email_verified_at' => now()->toDateTimeString(), 'status' => 'terverifikasi', 'verified_at' => now()->toDateTimeString(),
        ])->assertRedirect();
        $user = User::where('email', 'nakal@uji.test')->firstOrFail();
        $this->assertSame('perusahaan', $user->role);
        $this->assertNull($user->email_verified_at);
        $this->assertSame('menunggu', $user->company->status);

        // Company profile: status and verification columns are not part of the validated data.
        $company = $this->company();
        $before = $company->only(['status', 'verified_at', 'user_id']);
        $this->actingAs($this->hrd())->post('/perusahaan/profil', [
            'name' => $company->name, 'type' => 'kontraktor', 'city' => 'Palu', 'nib' => '123', 'contact_name' => 'A', 'contact_phone' => '0812345678',
            'status' => 'ditolak', 'verified_at' => null, 'user_id' => 9999, 'legal_doc_path' => 'x',
        ]);
        $this->assertEquals($before, $company->fresh()->only(['status', 'verified_at', 'user_id']));
        $this->assertNotSame('x', $company->fresh()->legal_doc_path);
    }

    public function test_account_email_change_is_validated(): void
    {
        $user = User::factory()->create(['role' => 'talenta', 'email' => 'lama@uji.test']);
        $this->actingAs($user)->post('/akun/email', ['email' => 'bukan-email'])->assertSessionHasErrors();
        $this->assertSame('lama@uji.test', $user->fresh()->email);
    }

    public function test_other_companies_data_never_shows_up_in_my_lists(): void
    {
        $owner = $this->hrd();
        $rival = $this->rivalCompany();
        $this->someTender($rival->company, ['title' => 'Tender Rahasia Pesaing Sekali']);
        $rivalJob = $this->someJob($rival->company);
        $rivalJob->update(['title' => 'Lowongan Rahasia Pesaing']);

        $this->actingAs($owner);
        $this->get('/perusahaan/tender')->assertDontSee('Tender Rahasia Pesaing Sekali');
        $this->get('/perusahaan/lowongan')->assertDontSee('Lowongan Rahasia Pesaing');
    }
}
