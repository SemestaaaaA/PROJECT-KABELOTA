<?php

namespace Tests\Feature;

use App\Enums\Availability;
use App\Models\Company;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\Project;
use App\Models\RecruitmentOffer;
use App\Models\Talent;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Perusahaan saya (/talenta/perusahaan): hires, process history, and "Tambahkan ke pengalaman" (hire_to_experience). */
class TalentCompaniesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /** @return array{0: User, 1: Talent} */
    private function talent(string $type = 'alumni'): array
    {
        $user = User::factory()->create(['role' => 'talenta']);
        $talent = Talent::factory()->create([
            'user_id' => $user->id, 'type' => $type, 'availability' => Availability::TerikatKontrak, 'is_visible' => true,
            'semester' => $type === 'mahasiswa' ? 6 : null, 'graduation_year' => $type === 'alumni' ? 2020 : null,
        ]);

        return [$user, $talent];
    }

    private function company(): Company
    {
        return User::where('email', 'hrd@demo.kabelota.test')->firstOrFail()->company;
    }

    private function offer(Talent $talent, string $status, array $extra = [], ?Company $company = null): RecruitmentOffer
    {
        $company ??= $this->company();

        return RecruitmentOffer::create($extra + [
            'talent_id' => $talent->id, 'company_id' => $company->id, 'company_name' => $company->name,
            'contact_name' => 'Rina', 'contact_email' => 'rina@contoh.id', 'position' => 'Site Engineer Rekrut',
            'message' => 'Pesan tawaran uji coba yang cukup panjang.', 'status' => $status,
        ]);
    }

    private function hiredOffer(Talent $talent, string $start = '2026-11-02'): RecruitmentOffer
    {
        return $this->offer($talent, 'diambil', [
            'job_offer_position' => 'Site Engineer Jalan', 'job_offer_start_date' => $start, 'job_offered_at' => now()->subDays(3),
            'job_offer_expires_at' => now()->addDays(4), 'responded_at' => now()->subDay(),
        ]);
    }

    private function application(Talent $talent, string $status, array $extra = []): JobApplication
    {
        $job = JobPosting::create([
            'company_id' => $this->company()->id, 'title' => 'Drafter Lowongan Uji', 'package' => 'reguler', 'location' => 'Sigi',
            'duration_months' => 3, 'description' => 'Uji', 'status' => 'aktif', 'closes_at' => today()->addDays(9),
        ]);

        return JobApplication::create($extra + ['job_posting_id' => $job->id, 'talent_id' => $talent->id, 'status' => $status]);
    }

    private function hiredApplication(Talent $talent): JobApplication
    {
        return $this->application($talent, 'diambil', [
            'job_offer_position' => 'Drafter Gedung', 'job_offer_start_date' => '2026-10-20', 'job_offered_at' => now()->subDays(3),
            'job_offer_expires_at' => now()->addDays(4), 'status_changed_at' => now()->subDays(2),
        ]);
    }

    public function test_sections_split_hires_and_history(): void
    {
        [$user, $talent] = $this->talent();
        $this->hiredOffer($talent);
        $this->hiredApplication($talent);
        $closed = $this->offer($talent, 'ditutup', ['closed_at' => now()->subHours(5)]);
        $expired = $this->application($talent, 'kedaluwarsa', ['job_offered_at' => now()->subDays(9), 'job_offer_expires_at' => now()->subDays(2)]);
        $byCompany = $this->application($talent, 'ditolak', ['status_changed_at' => now()->subHour(), 'company_note' => 'Posisi sudah terisi.']);
        $byTalent = $this->offer($talent, 'ditolak', ['responded_at' => now()->subMinutes(10), 'job_offered_at' => now()->subDays(2), 'closed_note' => 'Gaji belum cocok']);
        $this->offer($talent, 'menunggu');
        DB::table('recruitment_offers')->where('id', $closed->id)->update(['updated_at' => now()->subHours(5)]);
        DB::table('job_applications')->where('id', $expired->id)->update(['updated_at' => now()->subDays(2)]);
        DB::table('job_applications')->where('id', $byCompany->id)->update(['updated_at' => now()->subHour()]);
        DB::table('recruitment_offers')->where('id', $byTalent->id)->update(['updated_at' => now()->subMinutes(10)]);

        $page = $this->actingAs($user)->get(route('talent.companies'))->assertOk();
        $company = $this->company();

        $page->assertSeeInOrder(['Diterima', 'Site Engineer Jalan', 'Drafter Gedung', 'Riwayat proses'])
            ->assertSee(route('companies.show', $company), false)
            ->assertSee('2 Nov 2026')->assertSee('20 Okt 2026')
            // History: newest first, each with its reason.
            ->assertSeeInOrder(['Anda menolak tawaran kerja', 'Gaji belum cocok', 'Ditolak perusahaan', 'Posisi sudah terisi', 'mengambil tawaran kerja lain', 'tidak dijawab dalam 7 hari'])
            ->assertDontSee('Menunggu jawaban');
    }

    public function test_empty_states_and_tab(): void
    {
        [$user] = $this->talent();

        $this->actingAs($user)->get(route('talent.companies'))->assertOk()
            ->assertSee('Belum ada perusahaan yang menerima Anda')->assertSee('Belum ada riwayat proses')
            ->assertSeeInOrder(['>Dasbor', '>Tawaran', '>Lamaran', '>Perusahaan saya', '>Profil'], false);
        $this->get(route('talent.dashboard'))->assertOk()->assertSee(route('talent.companies'), false);
    }

    public function test_only_talents_and_only_own_records(): void
    {
        [$user, $talent] = $this->talent();
        [, $other] = $this->talent();
        $this->hiredOffer($other);

        $this->get(route('talent.companies'))->assertRedirect(route('login'));
        $this->actingAs(User::where('email', 'hrd@demo.kabelota.test')->firstOrFail())->get(route('talent.companies'))->assertRedirect(route('home'));
        $this->actingAs($user)->get(route('talent.companies'))->assertOk()->assertDontSee('Site Engineer Jalan');
        $this->assertSame('/talenta/perusahaan', route('talent.companies', [], false));
    }

    public function test_adding_a_hire_to_the_experience_is_idempotent(): void
    {
        [$user, $talent] = $this->talent();
        $offer = $this->hiredOffer($talent);
        $url = route('talent.companies.experience', ['rekrut', $offer->id]);

        $this->actingAs($user)->get(route('talent.companies'))->assertOk()
            ->assertSee('Tambahkan ke pengalaman')->assertSee('action="'.$url.'"', false);

        $this->from(route('talent.companies'))->post($url)->assertRedirect(route('talent.companies'))
            ->assertSessionHas('toast', 'Pengalaman di '.$offer->company_name.' ditambahkan ke Riwayat pekerjaan di profil Anda.');
        $this->post($url)->assertRedirect()->assertSessionHas('toast', ['message' => 'Pengalaman ini sudah ada di profil Anda.', 'type' => 'info']);
        $this->post($url);

        $this->assertSame(1, $talent->projects()->count());
        $project = $talent->projects()->firstOrFail();
        $this->assertSame([$offer->company_name, 'Site Engineer Jalan', 2026, null, $this->company()->city],
            [$project->name, $project->position, (int) $project->year_start, $project->year_end, $project->location]);
        $this->assertNotNull($offer->fresh()->experience_added_at);

        $this->get(route('talent.companies'))->assertOk()->assertSee('Sudah ditambahkan')->assertDontSee('action="'.$url.'"', false);
        // It shows on the profile builder and the public profile.
        $this->get(route('profile.edit'))->assertOk()->assertSee($offer->company_name, false);
        $this->get(route('talents.show', $talent))->assertOk()->assertSee('Riwayat pekerjaan')->assertSee($offer->company_name);
    }

    public function test_entry_from_an_application_survives_a_profile_save(): void
    {
        [$user, $talent] = $this->talent('mahasiswa');
        $app = $this->hiredApplication($talent);

        $this->actingAs($user)->post(route('talent.companies.experience', ['lamaran', $app->id]))
            ->assertSessionHas('toast', 'Pengalaman di '.$this->company()->name.' ditambahkan ke Riwayat organisasi dan kerja praktik di profil Anda.');
        $project = $talent->projects()->firstOrFail();
        $this->assertSame(['Drafter Gedung', 'Sigi', 2026], [$project->position, $project->location, (int) $project->year_start]);

        // The profile builder re-submits the row as it shows it; it passes the profile validation unchanged.
        $this->post('/profil', [
            'type' => 'mahasiswa', 'semester' => 6, 'name' => $talent->name, 'phone' => '081200000000', 'email' => 'uji@contoh.id', 'city' => 'Palu',
            'concentration' => 'Struktur', 'availability' => 'terikat_kontrak', 'preferred_locations' => ['Palu'], 'consent' => '1',
            'projects' => [['name' => $project->name, 'position' => $project->position, 'location' => $project->location, 'year_start' => $project->year_start, 'description' => $project->description]],
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, $talent->projects()->count());

        // The marker sits on the hiring record, so the button stays "Sudah ditambahkan" after the projects are rebuilt.
        $this->post(route('talent.companies.experience', ['lamaran', $app->id]));
        $this->assertSame(1, $talent->projects()->count());
    }

    public function test_long_values_are_cut_to_the_profile_limits(): void
    {
        [$user, $talent] = $this->talent();
        $offer = $this->hiredOffer($talent);
        $offer->update(['company_name' => str_repeat('PT Panjang ', 20), 'job_offer_position' => str_repeat('Posisi ', 20)]);
        $offer->company->update(['city' => str_repeat('Kota ', 20)]);

        $this->actingAs($user)->post(route('talent.companies.experience', ['rekrut', $offer->id]))->assertRedirect();
        $project = $talent->projects()->firstOrFail();
        $this->assertLessThanOrEqual(160, mb_strlen($project->name));
        $this->assertLessThanOrEqual(80, mb_strlen($project->position));
        $this->assertLessThanOrEqual(80, mb_strlen($project->location));
        $this->assertLessThanOrEqual(400, mb_strlen((string) $project->description));
    }

    public function test_start_in_a_future_year_waits_until_that_year(): void
    {
        [$user, $talent] = $this->talent();
        $offer = $this->hiredOffer($talent, (now()->year + 1).'-01-05');

        $this->actingAs($user)->get(route('talent.companies'))->assertOk()->assertSee('Bisa ditambahkan mulai 1 Januari '.(now()->year + 1));
        $this->post(route('talent.companies.experience', ['rekrut', $offer->id]))->assertStatus(422);
        $this->assertSame(0, $talent->projects()->count());
    }

    public function test_only_the_owner_and_only_taken_records(): void
    {
        [$user, $talent] = $this->talent();
        [$otherUser, $other] = $this->talent();
        $theirs = $this->hiredOffer($other);
        $notTaken = $this->offer($talent, 'ditutup', ['job_offer_position' => 'X', 'job_offer_start_date' => '2026-10-01']);

        // Another talent's record answers like a missing one, so its existence is not revealed.
        $this->actingAs($user)->post(route('talent.companies.experience', ['rekrut', $theirs->id]))->assertNotFound();
        $this->post(route('talent.companies.experience', ['rekrut', 999999]))->assertNotFound();
        $this->post(route('talent.companies.experience', ['lamaran', 999999]))->assertNotFound();
        $this->post(route('talent.companies.experience', ['rekrut', $notTaken->id]))->assertStatus(422);
        $this->post('/talenta/perusahaan/kontrak/'.$theirs->id.'/pengalaman')->assertNotFound();
        $this->actingAs(User::where('email', 'hrd@demo.kabelota.test')->firstOrFail())->post(route('talent.companies.experience', ['rekrut', $theirs->id]))->assertRedirect(route('home'));
        $this->assertSame(0, Project::whereIn('talent_id', [$talent->id, $other->id])->count());
    }

    public function test_unverified_email_and_guests_cannot_add(): void
    {
        [$user, $talent] = $this->talent();
        $offer = $this->hiredOffer($talent);
        $url = route('talent.companies.experience', ['rekrut', $offer->id]);

        $this->post($url)->assertRedirect(route('login'));
        $user->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($user)->post($url)->assertRedirect(route('verification.notice'));
        $this->assertSame(0, $talent->projects()->count());
    }

    public static function packages(): array
    {
        return ['basic' => ['basic', false], 'standard' => ['standard', true], 'pro' => ['pro', true]];
    }

    #[DataProvider('packages')]
    public function test_button_and_route_follow_the_package(string $package, bool $on): void
    {
        config(['kabelota.package' => $package]);
        [$user, $talent] = $this->talent();
        $offer = $this->hiredOffer($talent);

        $page = $this->actingAs($user)->get(route('talent.companies'))->assertOk()->assertSee('Site Engineer Jalan');
        $on ? $page->assertSee('Tambahkan ke pengalaman') : $page->assertDontSee('Tambahkan ke pengalaman');

        $this->post('/talenta/perusahaan/rekrut/'.$offer->id.'/pengalaman')->assertStatus($on ? 302 : 404);
        $this->assertSame($on ? 1 : 0, $talent->projects()->count());

        // Outside the package the route does not exist for guests either.
        $this->post('/keluar');
        $this->post('/talenta/perusahaan/rekrut/'.$offer->id.'/pengalaman')->assertStatus($on ? 302 : 404);
    }

    public function test_renders_without_lazy_loading(): void
    {
        [$user, $talent] = $this->talent();
        $this->hiredOffer($talent);
        $this->hiredApplication($talent);
        $this->application($talent, 'ditolak', ['status_changed_at' => now()]);
        $this->offer($talent, 'kedaluwarsa', ['job_offered_at' => now()->subDays(9)]);
        Model::preventLazyLoading();

        try {
            $this->actingAs($user)->get(route('talent.companies'))->assertOk()->assertSee('Riwayat proses');
        } finally {
            Model::preventLazyLoading(false);
        }
    }
}
