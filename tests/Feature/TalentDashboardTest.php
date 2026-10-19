<?php

namespace Tests\Feature;

use App\Enums\Availability;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\RecruitmentOffer;
use App\Models\Talent;
use App\Models\User;
use App\Support\TalentDashboardData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Dasbor talenta (/talenta/dasbor): priority cards, quick links, completeness card by package, access. */
class TalentDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /** @return array{0: User, 1: Talent} */
    private function talent(): array
    {
        $user = User::factory()->create(['role' => 'talenta', 'password' => 'rahasia123']);
        $talent = Talent::factory()->create(['user_id' => $user->id, 'availability' => Availability::Tersedia, 'name' => 'Talenta Dasbor Uji, S.T.']);

        return [$user, $talent];
    }

    private function hrd(): User
    {
        return User::where('email', 'hrd@demo.kabelota.test')->firstOrFail();
    }

    private function offer(Talent $talent, string $status, array $extra = []): RecruitmentOffer
    {
        $company = $this->hrd()->company;

        return RecruitmentOffer::create([
            'talent_id' => $talent->id, 'company_id' => $company->id, 'company_name' => $company->name,
            'contact_name' => 'Rina', 'contact_email' => 'rina@contoh.id', 'position' => 'Site Engineer Dasbor',
            'message' => 'Pesan tawaran uji coba yang cukup panjang.', 'status' => $status,
        ] + $extra);
    }

    private function application(Talent $talent, string $status, array $extra = []): JobApplication
    {
        $job = JobPosting::create([
            'company_id' => $this->hrd()->company->id, 'title' => 'Lowongan Dasbor '.uniqid(), 'package' => 'reguler', 'location' => 'Palu',
            'duration_months' => 3, 'description' => 'Uji', 'status' => 'aktif', 'closes_at' => today()->addDays(9),
        ]);

        return JobApplication::create(['job_posting_id' => $job->id, 'talent_id' => $talent->id, 'status' => $status] + $extra);
    }

    public function test_data_counts_job_offers_new_offers_and_application_statuses(): void
    {
        [, $talent] = $this->talent();
        $this->offer($talent, 'menunggu');
        $this->offer($talent, 'menunggu');
        $this->offer($talent, 'tawaran_kerja', ['job_offer_position' => 'SE', 'job_offer_start_date' => today()->addWeek(), 'job_offered_at' => now(), 'job_offer_expires_at' => now()->addDays(5)]);
        // Past its deadline but not yet expired by the scheduler: no longer answerable, not counted.
        $this->offer($talent, 'tawaran_kerja', ['job_offer_position' => 'SE', 'job_offer_start_date' => today()->addWeek(), 'job_offered_at' => now()->subDays(8), 'job_offer_expires_at' => now()->subHour()]);
        $this->application($talent, 'tawaran_kerja', ['job_offer_position' => 'Drafter', 'job_offer_start_date' => today()->addWeek(), 'job_offered_at' => now(), 'job_offer_expires_at' => now()->addDays(2)->addHour()]);
        $this->application($talent, 'baru');
        $this->application($talent, 'baru');
        $this->application($talent, 'ditinjau');
        $this->application($talent, 'ditolak');
        $this->application($talent, 'diambil');

        $d = new TalentDashboardData($talent);

        $offers = $d->jobOffers();
        $this->assertSame(2, $offers['pending']);
        $this->assertSame(3, $offers['daysLeft']);
        // The nearest deadline is on the application, so the button opens Lamaran.
        $this->assertSame(route('talent.applications'), $offers['url']);

        $this->assertSame(2, $d->newOffers()['count']);
        $this->assertSame(['baru' => 2, 'ditinjau' => 1, 'tawaran_kerja' => 1, 'ditolak' => 1], $d->applications()['counts']);
        $this->assertSame(6, $d->applications()['total']);
    }

    public function test_page_shows_cards_and_quick_links(): void
    {
        [$user, $talent] = $this->talent();
        $this->offer($talent, 'menunggu');
        $this->offer($talent, 'tawaran_kerja', ['job_offer_position' => 'SE', 'job_offer_start_date' => today()->addWeek(), 'job_offered_at' => now(), 'job_offer_expires_at' => now()->addDays(4)]);
        $this->application($talent, 'baru');

        $this->actingAs($user)->get(route('talent.dashboard'))->assertOk()
            ->assertSee('Tawaran kerja menunggu jawaban')->assertSee('4 hari lagi')
            ->assertSee('Ajukan Rekrut baru')->assertSee('Status lamaran')
            ->assertSee(route('talent.offers'), false)->assertSee(route('talent.applications'), false)
            ->assertSee('Cari lowongan')->assertSee(route('jobs.index'), false)
            ->assertSee('Lengkapi profil')->assertSee('Ubah ketersediaan')->assertSee(route('profile.edit', ['langkah' => 4]), false)
            ->assertSee('aria-current="page"', false);
    }

    public function test_empty_states_are_friendly(): void
    {
        [$user] = $this->talent();

        $this->actingAs($user)->get(route('talent.dashboard'))->assertOk()
            ->assertSee('Belum ada tawaran kerja')->assertSee('Belum ada Ajukan Rekrut baru')->assertSee('Belum ada lamaran');
    }

    public function test_public_profile_link_only_for_a_visible_profile(): void
    {
        [$user, $talent] = $this->talent();

        $talent->update(['is_visible' => true]);
        $this->actingAs($user)->get(route('talent.dashboard'))->assertOk()
            ->assertSee('Lihat profil publik')->assertSee(route('talents.show', $talent), false);

        $talent->update(['is_visible' => false]);
        $this->get(route('talent.dashboard'))->assertOk()->assertDontSee('Lihat profil publik');
    }

    public function test_talent_without_profile_sees_a_create_profile_prompt(): void
    {
        $user = User::factory()->create(['role' => 'talenta']);

        $this->actingAs($user)->get(route('talent.dashboard'))->assertOk()
            ->assertSee('Buat profil')->assertSee(route('profile.edit'), false)->assertDontSee('Status lamaran');
    }

    public function test_completeness_card_follows_the_package(): void
    {
        [$user] = $this->talent();

        config(['kabelota.package' => 'basic']);
        $this->actingAs($user)->get(route('talent.dashboard'))->assertOk()->assertDontSee('Kelengkapan profil');

        config(['kabelota.package' => 'standard']);
        $this->actingAs($user)->get(route('talent.dashboard'))->assertOk()->assertSee('Kelengkapan profil')->assertSee('Belum ada:');
    }

    public function test_only_talents_can_open_it(): void
    {
        $this->get(route('talent.dashboard'))->assertRedirect(route('login'));
        $this->actingAs($this->hrd())->get(route('talent.dashboard'))->assertRedirect(route('home'));
        $this->actingAs(User::where('role', 'admin')->firstOrFail())->get(route('talent.dashboard'))->assertRedirect(route('home'));
    }

    public function test_dashboard_url_does_not_clash_with_public_profiles(): void
    {
        $this->member();
        [, $talent] = $this->talent();
        $talent->update(['is_visible' => true]);

        $this->assertSame('/talenta/dasbor', route('talent.dashboard', [], false));
        $this->get(route('talents.show', $talent))->assertOk()->assertSee('Talenta Dasbor Uji');
    }

    public function test_login_sends_a_talent_with_a_profile_to_the_dashboard(): void
    {
        [$user] = $this->talent();
        $this->post('/masuk', ['email' => $user->email, 'password' => 'rahasia123'])->assertRedirect(route('talent.dashboard'));

        // Without a profile the profile builder comes first.
        $this->post('/keluar');
        $fresh = User::factory()->create(['role' => 'talenta', 'password' => 'rahasia123']);
        $this->post('/masuk', ['email' => $fresh->email, 'password' => 'rahasia123'])->assertRedirect(route('profile.edit'));
    }

    public function test_talent_pages_share_the_talent_tabs_and_header_link(): void
    {
        [$user] = $this->talent();
        $this->actingAs($user);

        foreach (['talent.dashboard', 'talent.offers', 'talent.applications'] as $route) {
            $this->get(route($route))->assertOk()
                ->assertSee('class="page-tabs"', false)
                ->assertSeeInOrder(['>Dasbor', '>Tawaran', '>Lamaran', '>Profil'], false);
        }

        // Account menu and mobile menu both link to the dashboard.
        $html = $this->get(route('jobs.index'))->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, 'href="'.route('talent.dashboard').'"'));
    }

    public function test_profile_builder_opens_on_the_requested_step(): void
    {
        [$user] = $this->talent();

        $this->actingAs($user)->get(route('profile.edit', ['langkah' => 4]))->assertOk()->assertSee('step: 4,', false);
        $this->actingAs($user)->get(route('profile.edit', ['langkah' => ['x']]))->assertOk()->assertSee('step: 1,', false);
        $this->actingAs($user)->get(route('profile.edit', ['langkah' => 9]))->assertOk()->assertSee('step: 1,', false);
    }
}
