<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Talent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\WarTenderHelpers;
use Tests\TestCase;

/** Quick create buttons in the header of /lowongan and /tender. */
class BoardCreateButtonsTest extends TestCase
{
    use RefreshDatabase;
    use WarTenderHelpers;

    protected bool $seed = true;

    public function test_guest_gets_popup_buttons_with_a_hint_and_no_direct_links(): void
    {
        $this->makeTender(null, ['title' => 'Tender Rahasia Uji', 'status' => 'aktif', 'approved_at' => now(), 'closes_at' => today()->addDays(20)]);

        $jobs = $this->get('/lowongan')->assertOk()->assertSee('Buat lowongan')->assertSee('Buat Tender Proyek')
            ->assertSee('Masuk sebagai perusahaan untuk membuat lowongan.')->getContent();
        $this->assertStringNotContainsString(route('jobs.posting.create'), $jobs);
        $this->assertStringNotContainsString(route('company.tenders.create'), $jobs);
        $this->assertSame(2, substr_count($jobs, '$store.auth.show({ tab: \'masuk\', role: \'perusahaan\''));

        $tenders = $this->get('/tender')->assertOk()->assertSee('Buat Tender Proyek')->assertSee('Buat lowongan')
            ->assertSee('Masuk sebagai perusahaan untuk membuat Tender Proyek.')->getContent();
        $this->assertStringNotContainsString(route('company.tenders.create'), $tenders);
        $this->assertLessThan(strpos($tenders, 'Buat lowongan'), strpos($tenders, 'Buat Tender Proyek'), 'tender is primary on /tender');
        $this->assertLessThan(strpos($jobs, 'Buat Tender Proyek'), strpos($jobs, 'Buat lowongan'), 'lowongan is primary on /lowongan');
    }

    public function test_verified_company_links_straight_to_both_create_routes(): void
    {
        $this->actingAs($this->hrd());

        foreach (['/lowongan', '/tender'] as $path) {
            $this->get($path)->assertOk()
                ->assertSee('href="'.route('jobs.posting.create').'"', false)
                ->assertSee('href="'.route('company.tenders.create').'"', false)
                ->assertDontSee('perlu diverifikasi admin');
        }
    }

    public function test_unverified_company_sees_the_reason(): void
    {
        $user = User::forceCreate(['name' => 'HRD Baru', 'email' => 'baru@uji.test', 'role' => 'perusahaan', 'password' => 'password', 'email_verified_at' => now()]);
        Company::create(['user_id' => $user->id, 'name' => 'CV Belum', 'type' => 'kontraktor', 'city' => 'Palu', 'status' => 'menunggu']);

        $this->actingAs($user)->get('/lowongan')->assertOk()->assertSee('perlu diverifikasi admin')->assertSee(route('jobs.posting.create'), false);
        $this->get(route('company.tenders.create'))->assertRedirect(route('company.profile'));
    }

    public function test_talent_sees_no_create_buttons(): void
    {
        $user = User::factory()->create(['role' => 'talenta']);
        Talent::factory()->create(['user_id' => $user->id]);

        foreach (['/lowongan', '/tender'] as $path) {
            $this->actingAs($user)->get($path)->assertOk()->assertDontSee('Buat lowongan')->assertDontSee('Buat Tender Proyek');
        }
    }

    public function test_outside_the_tender_package_only_the_job_button_exists(): void
    {
        config(['kabelota.package' => 'basic', 'kabelota.features.war_tender' => 'pro']);

        $this->get('/lowongan')->assertOk()->assertSee('Buat lowongan')->assertDontSee('Buat Tender Proyek')->assertDontSee('Tender Proyek');
        $this->get('/tender')->assertNotFound();

        $this->actingAs($this->hrd())->get('/lowongan')->assertOk()->assertSee(route('jobs.posting.create'), false)->assertDontSee(route('company.tenders.create'), false);
    }
}
