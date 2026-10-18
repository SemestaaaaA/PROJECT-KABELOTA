<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\RecruitmentOffer;
use App\Models\Talent;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Talenta direkrut: talents who took this company's job offer, from Ajukan Rekrut and from applications. */
class CompanyHiredTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function hrd(): User
    {
        return User::where('email', 'hrd@demo.kabelota.test')->firstOrFail();
    }

    private function talent(string $name, array $extra = []): Talent
    {
        return Talent::factory()->create($extra + ['name' => $name, 'is_visible' => true, 'phone' => '0812'.random_int(10000000, 99999999), 'email' => strtolower(strtok($name, ' ')).'@contoh.id']);
    }

    private function hiredOffer(Talent $talent, string $position, string $takenAt, string $status = 'diambil', ?Company $company = null): RecruitmentOffer
    {
        $company ??= $this->hrd()->company;

        return RecruitmentOffer::create([
            'talent_id' => $talent->id, 'company_id' => $company->id, 'company_name' => $company->name,
            'contact_name' => 'Rina', 'contact_email' => 'rina@contoh.id', 'position' => $position,
            'message' => 'Pesan tawaran uji coba yang cukup panjang.', 'status' => $status,
            'job_offer_position' => $position, 'job_offer_start_date' => '2026-11-02', 'job_offered_at' => now()->subDays(3),
            'job_offer_expires_at' => now()->addDays(4), 'responded_at' => $takenAt,
        ]);
    }

    private function hiredApplication(Talent $talent, string $position, string $takenAt, string $status = 'diambil', ?Company $company = null): JobApplication
    {
        $company ??= $this->hrd()->company;
        $job = JobPosting::create([
            'company_id' => $company->id, 'title' => 'Lowongan '.$position, 'package' => 'reguler', 'location' => 'Palu',
            'duration_months' => 3, 'description' => 'Uji', 'status' => 'aktif', 'closes_at' => today()->addDays(9),
        ]);

        return JobApplication::create([
            'job_posting_id' => $job->id, 'talent_id' => $talent->id, 'status' => $status,
            'job_offer_position' => $position, 'job_offer_start_date' => '2026-11-16', 'job_offered_at' => now()->subDays(3),
            'job_offer_expires_at' => now()->addDays(4), 'status_changed_at' => $takenAt,
        ]);
    }

    private function seedHires(): void
    {
        $this->hiredOffer($this->talent('Budi Rekrut, S.T.'), 'Site Engineer Jalan', '2026-10-10 10:00:00');
        $this->hiredApplication($this->talent('Andi Lamar, S.T.'), 'Drafter Gedung', '2026-10-12 10:00:00');
        // Not hired, or hired elsewhere: never listed.
        $this->hiredOffer($this->talent('Eko Menunggu'), 'Pengawas', '2026-10-11 10:00:00', 'tawaran_kerja');
        $this->hiredApplication($this->talent('Fani Ditolak'), 'Surveyor', '2026-10-11 10:00:00', 'ditolak');
        $other = Company::where('id', '!=', $this->hrd()->company->id)->firstOrFail();
        $this->hiredOffer($this->talent('Gita Lain'), 'Estimator', '2026-10-13 10:00:00', 'diambil', $other);
        $this->hiredApplication($this->talent('Hadi Lain'), 'Estimator', '2026-10-13 10:00:00', 'diambil', $other);
    }

    /** First names of the listed talents in page order. */
    private function names(string $html): array
    {
        preg_match_all('/<h2 class="hire-name">(?:<a [^>]+>)?(\w+)/', $html, $m);

        return $m[1];
    }

    public function test_lists_own_hires_from_both_sources_with_open_contact(): void
    {
        $this->seedHires();
        $budi = Talent::where('name', 'Budi Rekrut, S.T.')->firstOrFail();

        $page = $this->actingAs($this->hrd())->get(route('company.hired'))->assertOk();
        $this->assertSame(['Andi', 'Budi'], $this->names($page->getContent()));
        $page->assertSee('Ajukan Rekrut')->assertSee('Lamaran')
            ->assertSee('Site Engineer Jalan')->assertSee('Drafter Gedung')
            ->assertSee('2 Nov 2026')->assertSee('10 Okt 2026')
            ->assertSee($budi->phone)->assertSee('budi@contoh.id')
            ->assertSee(route('talents.show', $budi), false)
            ->assertDontSee('Eko Menunggu')->assertDontSee('Fani Ditolak')->assertDontSee('Gita Lain')->assertDontSee('Hadi Lain');
    }

    public function test_search_sort_and_source_filter(): void
    {
        $this->seedHires();
        $this->actingAs($this->hrd());
        $names = fn (array $p) => $this->names($this->get(route('company.hired', $p))->assertOk()->getContent());

        $this->assertSame(['Budi', 'Andi'], $names(['urut' => 'diambil', 'arah' => 'asc']));
        $this->assertSame(['Andi', 'Budi'], $names(['urut' => 'nama', 'arah' => 'asc']));
        $this->assertSame(['Budi', 'Andi'], $names(['urut' => 'nama', 'arah' => 'desc']));
        $this->assertSame(['Budi'], $names(['sumber' => 'rekrut']));
        $this->assertSame(['Andi'], $names(['sumber' => 'lamaran']));
        $this->assertSame(['Andi'], $names(['q' => 'drafter']));
        $this->assertSame(['Budi'], $names(['q' => 'budi']));

        $this->get(route('company.hired', ['q' => 'tidak ada']))->assertOk()->assertSee('Tidak ada talenta yang cocok')->assertSee('Hapus filter');
    }

    public function test_search_wildcards_match_literally(): void
    {
        $this->seedHires();
        $this->actingAs($this->hrd());

        foreach (['%', '_', '\\', 'Site_Engineer'] as $q) {
            $this->assertSame([], $this->names($this->get(route('company.hired', ['q' => $q]))->assertOk()->getContent()), $q);
        }
    }

    public function test_unknown_or_array_params_fall_back_to_defaults(): void
    {
        $this->seedHires();
        $this->actingAs($this->hrd());

        foreach ([
            ['urut' => ['nama'], 'arah' => ['asc'], 'sumber' => ['rekrut'], 'q' => ['budi'], 'page' => ['2']],
            ['urut' => 'talent_id', 'arah' => 'kiri', 'sumber' => 'semua-nya'],
        ] as $params) {
            $this->assertSame(['Andi', 'Budi'], $this->names($this->get(route('company.hired', $params))->assertOk()->getContent()), json_encode($params));
        }
    }

    public function test_hidden_profiles_are_listed_without_a_profile_link(): void
    {
        $hidden = $this->talent('Ika Tersembunyi', ['is_visible' => false]);
        $this->hiredOffer($hidden, 'Drafter', '2026-10-10 10:00:00');

        $this->actingAs($this->hrd())->get(route('company.hired'))->assertOk()
            ->assertSee('Ika Tersembunyi')->assertDontSee(route('talents.show', $hidden), false)->assertSee('Profil disembunyikan');
    }

    public function test_empty_state_and_tab(): void
    {
        $this->actingAs($this->hrd())->get(route('company.hired'))->assertOk()
            ->assertSee('Belum ada talenta yang direkrut')
            ->assertSeeInOrder(['href="'.route('company.hired').'"', 'aria-current="page"', 'Talenta Direkrut</a>'], false);
        $this->get(route('company.dashboard'))->assertOk()->assertSee(route('company.hired'), false);
    }

    public function test_access_is_for_verified_companies_only(): void
    {
        $this->get(route('company.hired'))->assertRedirect(route('login'));

        $talentUser = User::factory()->create(['role' => 'talenta']);
        $this->actingAs($talentUser)->get(route('company.hired'))->assertRedirect(route('home'));

        $pending = User::factory()->create(['role' => 'perusahaan']);
        Company::create(['user_id' => $pending->id, 'name' => 'CV Belum Verif', 'type' => 'kontraktor', 'city' => 'Palu', 'status' => 'menunggu']);
        $this->actingAs($pending)->get(route('company.hired'))->assertRedirect(route('company.profile'));
    }

    public function test_renders_without_lazy_loading(): void
    {
        $this->seedHires();
        Model::preventLazyLoading();

        try {
            $this->actingAs($this->hrd())->get(route('company.hired'))->assertOk()->assertSee('Budi Rekrut');
            $this->get(route('company.hired', ['urut' => 'nama', 'sumber' => 'lamaran']))->assertOk()->assertSee('Andi Lamar');
        } finally {
            Model::preventLazyLoading(false);
        }
    }
}
