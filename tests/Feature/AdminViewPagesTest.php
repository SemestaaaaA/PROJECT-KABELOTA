<?php

namespace Tests\Feature;

use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Companies\Pages\ListCompanies;
use App\Filament\Resources\Companies\Pages\ViewCompany;
use App\Filament\Resources\JobPostings\JobPostingResource;
use App\Filament\Resources\JobPostings\Pages\EditJobPosting;
use App\Filament\Resources\JobPostings\Pages\ListJobPostings;
use App\Filament\Resources\JobPostings\Pages\ViewJobPosting;
use App\Filament\Resources\Talent\Pages\ListTalent;
use App\Filament\Resources\Talent\Pages\ViewTalent;
use App\Filament\Resources\Talent\TalentResource;
use App\Models\AdminActivity;
use App\Models\Company;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\Talent;
use App\Models\User;
use App\Support\SkkReview;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Admin View pages (Talenta, Lowongan, Perusahaan): read-only overview first, edit behind "Ubah data". */
class AdminViewPagesTest extends TestCase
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

    private function admin(): User
    {
        return User::where('role', 'admin')->firstOrFail();
    }

    private function talent(): Talent
    {
        $talent = Talent::skkQueue()->firstOrFail();
        $talent->update(['skk_verified_at' => null, 'skk_review_note' => null]);

        return $talent;
    }

    private function company(array $attrs = []): Company
    {
        return Company::create($attrs + ['name' => 'PT Ringkas Uji', 'type' => 'konsultan', 'city' => 'Palu', 'status' => 'menunggu']);
    }

    private function job(Company $company, array $attrs = []): JobPosting
    {
        return JobPosting::create($attrs + [
            'company_id' => $company->id, 'title' => 'Pengawas Lapangan Ringkas', 'package' => 'reguler', 'status' => 'menunggu_verifikasi',
            'location' => 'Palu', 'duration_months' => 3, 'description' => 'Mengawasi pekerjaan.', 'closes_at' => today()->addDays(10),
        ]);
    }

    public function test_view_pages_render_for_admin_without_lazy_loading_and_show_key_facts(): void
    {
        $talent = $this->talent();
        $job = $this->job($company = $this->company(['nib' => '1234567890123', 'contact_name' => 'Budi Penanggung']));
        JobApplication::create(['job_posting_id' => $job->id, 'talent_id' => $talent->id, 'status' => 'baru']);
        $this->actingAs($this->admin());

        $this->get(TalentResource::getUrl('view', ['record' => $talent]))->assertOk()
            ->assertSee($talent->name)->assertSee('SKK dan verifikasi')->assertSee('Pengawas Lapangan Ringkas')->assertSee('Riwayat tindakan admin');
        $this->get(JobPostingResource::getUrl('view', ['record' => $job]))->assertOk()
            ->assertSee('Pengawas Lapangan Ringkas')->assertSee('PT Ringkas Uji')->assertSee($talent->name)->assertSee('Menunggu pembayaran dicek');
        $this->get(CompanyResource::getUrl('view', ['record' => $company]))->assertOk()
            ->assertSee('PT Ringkas Uji')->assertSee('Budi Penanggung')->assertSee('1234567890123')->assertSee('Pengawas Lapangan Ringkas');
    }

    public function test_guests_and_other_roles_cannot_open_them(): void
    {
        $url = TalentResource::getUrl('view', ['record' => $this->talent()]);
        $this->get($url)->assertRedirect();
        foreach (['talenta', 'perusahaan'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get($url)->assertForbidden();
        }
    }

    public function test_empty_fields_are_left_out_and_empty_lists_say_what_fills_them(): void
    {
        $company = $this->company();
        $this->actingAs($this->admin())->get(CompanyResource::getUrl('view', ['record' => $company]))->assertOk()
            ->assertDontSee('Situs web')->assertDontSee('Penanggung jawab')->assertDontSee('Alasan penolakan')
            ->assertSee('Belum diunggah. Minta perusahaan melengkapinya sebelum verifikasi.')
            ->assertSee('Belum memasang lowongan.')
            ->assertSee('Belum ada tindakan admin tercatat.');
    }

    public function test_skk_barcode_never_appears_on_the_view_page(): void
    {
        $talent = $this->talent();
        $cert = $talent->certifications()->firstOrFail();
        $cert->update(['barcode_path' => 'skk/rahasia.enc']);

        $this->actingAs($this->admin())->get(TalentResource::getUrl('view', ['record' => $talent]))->assertOk()
            ->assertDontSee('skk-barcode')->assertDontSee('rahasia.enc')
            ->assertSee($cert->jabatan_kerja);
    }

    public function test_row_click_opens_the_view_page(): void
    {
        $this->actingAs($this->admin());
        $talent = $this->talent();
        $job = $this->job($company = $this->company());

        $this->assertSame(TalentResource::getUrl('view', ['record' => $talent]), Livewire::test(ListTalent::class)->instance()->getTable()->getRecordUrl($talent));
        $this->assertSame(JobPostingResource::getUrl('view', ['record' => $job]), Livewire::test(ListJobPostings::class)->instance()->getTable()->getRecordUrl($job));
        $this->assertSame(CompanyResource::getUrl('view', ['record' => $company]), Livewire::test(ListCompanies::class)->instance()->getTable()->getRecordUrl($company));
    }

    public function test_review_actions_work_from_the_view_pages_and_show_in_the_history(): void
    {
        $this->actingAs($this->admin());
        $company = $this->company();
        $job = $this->job($company);
        $talent = $this->talent();

        Livewire::test(ViewCompany::class, ['record' => $company->getRouteKey()])->callAction('verifikasi')->assertHasNoActionErrors();
        $this->assertSame('terverifikasi', $company->fresh()->status);

        Livewire::test(ViewJobPosting::class, ['record' => $job->getRouteKey()])->callAction('setujui')->assertHasNoActionErrors();
        $this->assertSame('aktif', $job->fresh()->status);

        Livewire::test(ViewTalent::class, ['record' => $talent->getRouteKey()])
            ->callAction('verifikasi_skk', ['signature' => SkkReview::signature($talent->fresh()->load('certifications'))])->assertHasNoActionErrors();
        $this->assertTrue($talent->fresh()->isSkkVerified());

        $this->get(CompanyResource::getUrl('view', ['record' => $company]))->assertSee('Perusahaan diverifikasi');
        $this->assertSame(3, AdminActivity::count());
    }

    public function test_job_edit_page_renders_with_sections_and_savebar(): void
    {
        $this->actingAs($this->admin());
        $job = $this->job($this->company());

        Livewire::test(EditJobPosting::class, ['record' => $job->getRouteKey()])->assertSee('Paket dan tayang')->assertSee('Belum disimpan')->assertSee('Lainnya');
    }

    public function test_talent_and_company_are_view_only_for_the_admin(): void
    {
        $this->actingAs($this->admin());
        $talent = $this->talent();
        $company = $this->company();

        $this->get('/admin/talent/'.$talent->getRouteKey().'/edit')->assertNotFound();
        $this->get('/admin/companies/'.$company->getRouteKey().'/edit')->assertNotFound();
        $this->get(TalentResource::getUrl('view', ['record' => $talent]))->assertOk()->assertDontSee('Edit data');
        $this->get(CompanyResource::getUrl('view', ['record' => $company]))->assertOk()->assertDontSee('Edit data');
    }

    public function test_delete_account_needs_the_exact_name_and_removes_the_login_too(): void
    {
        $this->actingAs($this->admin());
        $owner = User::factory()->create(['role' => 'perusahaan']);
        $company = $this->company();
        $company->forceFill(['user_id' => $owner->id])->save();

        Livewire::test(ViewCompany::class, ['record' => $company->getRouteKey()])
            ->callAction('hapus_akun', ['confirm' => 'nama salah'])->assertHasActionErrors(['confirm']);
        $this->assertNotNull(Company::find($company->id));

        Livewire::test(ViewCompany::class, ['record' => $company->getRouteKey()])
            ->callAction('hapus_akun', ['confirm' => $company->name])->assertHasNoActionErrors()->assertRedirect(CompanyResource::getUrl('index'));
        $this->assertNull(Company::find($company->id));
        $this->assertNull(User::find($owner->id));
        $this->assertSame(1, AdminActivity::where('action', 'account_deleted')->count());

        $talent = $this->talent();
        $login = $talent->user;
        Livewire::test(ViewTalent::class, ['record' => $talent->getRouteKey()])
            ->callAction('hapus_akun', ['confirm' => $talent->name])->assertHasNoActionErrors();
        $this->assertNull(Talent::find($talent->id));
        $login && $this->assertNull(User::find($login->id));
    }
}
