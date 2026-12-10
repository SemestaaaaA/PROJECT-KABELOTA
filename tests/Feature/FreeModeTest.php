<?php

namespace Tests\Feature;

use App\Enums\Availability;
use App\Filament\Pages\FreeModeSettings;
use App\Models\AdminActivity;
use App\Models\JobPosting;
use App\Models\Talent;
use App\Models\User;
use App\Support\FreeMode;
use App\Support\PaidListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Mode gratis: an admin switch that waives job-posting and profile-listing payments, admin checks stay. */
class FreeModeTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function admin(): User
    {
        return User::where('role', 'admin')->firstOrFail();
    }

    private function companyUser(): User
    {
        return User::whereHas('company', fn ($q) => $q->whereNotNull('verified_at'))->firstOrFail();
    }

    private function job(array $over = []): array
    {
        return $over + [
            'title' => 'Ahli Jalan Masa Coba', 'duration_months' => 6, 'location' => 'Palu', 'package' => 'reguler',
            'description' => 'Pengawasan peningkatan jalan provinsi di Palu selama enam bulan pelaksanaan.',
        ];
    }

    public function test_admin_switches_it_on_with_an_end_date_and_off_again(): void
    {
        $this->actingAs($this->admin());
        $this->get(FreeModeSettings::getUrl())->assertOk()->assertSee('Semua fitur berbayar gratis');

        Livewire::test(FreeModeSettings::class)->set('enabled', true)->set('until', now()->addWeek()->toDateString())->call('persist')->assertHasNoErrors();
        $this->assertTrue(FreeMode::active());
        $this->assertSame(1, AdminActivity::where('action', 'free_mode_changed')->count());
        $this->get('/')->assertSee('Gratis selama masa coba');

        $this->travel(8)->days();
        FreeMode::flush();
        $this->assertFalse(FreeMode::active(), 'it ends by itself after the date');
        $this->get('/')->assertDontSee('Gratis selama masa coba');
        $this->travelBack();

        Livewire::test(FreeModeSettings::class)->set('enabled', false)->call('persist');
        $this->assertFalse(FreeMode::active());
        Livewire::test(FreeModeSettings::class)->set('enabled', true)->set('until', now()->subDay()->toDateString())->call('persist')->assertHasErrors('until');
    }

    public function test_free_posting_needs_no_proof_and_still_waits_for_the_admin(): void
    {
        $user = $this->companyUser();
        $this->actingAs($user)->post(route('jobs.posting.store'), $this->job())->assertSessionHasErrors('payment_proof');

        FreeMode::save(true, null, $this->admin());
        $this->actingAs($user)->get(route('jobs.posting.create'))->assertOk()->assertSee('Gratis selama masa coba')->assertDontSee('name="payment_proof"', false);
        $this->post(route('jobs.posting.store'), $this->job())->assertSessionHasNoErrors()->assertRedirect();

        $job = JobPosting::where('title', 'Ahli Jalan Masa Coba')->firstOrFail();
        $this->assertTrue($job->free_trial);
        $this->assertSame(0, (int) $job->price);
        $this->assertSame('menunggu_verifikasi', $job->status);
        $this->assertTrue(JobPosting::awaitingPaymentCheck()->whereKey($job->id)->exists());
    }

    public function test_free_listing_spends_no_credit(): void
    {
        PaidListing::save(['enabled' => true], $this->admin());
        $user = User::factory()->create(['role' => 'talenta']);
        $talent = Talent::factory()->create(['user_id' => $user->id, 'is_visible' => true, 'type' => 'alumni', 'availability' => Availability::Tersedia, 'listing_credits' => 0]);
        $this->actingAs($user)->post(route('talent.listing.activate'))->assertSessionHasErrors('listing');
        FreeMode::save(true, null, $this->admin());

        $this->actingAs($talent->user)->post(route('talent.listing.activate'))->assertSessionHasNoErrors();
        $this->assertSame(0, (int) $talent->fresh()->listing_credits);
        $this->assertTrue($talent->listings()->latest('id')->firstOrFail()->free_trial);
    }
}
