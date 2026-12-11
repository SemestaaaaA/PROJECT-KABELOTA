<?php

namespace Tests\Feature;

use App\Models\JobPosting;
use App\Models\User;
use App\Support\FreeMode;
use App\Support\ProfileChoices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Wider job concentrations (with "Lainnya"), the concentration filter on Lowongan, and "Di mana saja" on the profile. */
class ConcentrationPlacementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function postJob(array $over): void
    {
        $user = User::whereHas('company', fn ($q) => $q->whereNotNull('verified_at'))->firstOrFail();
        FreeMode::save(true, null, User::where('role', 'admin')->firstOrFail());
        $this->actingAs($user)->post(route('jobs.posting.store'), $over + [
            'title' => 'Posisi Uji Konsentrasi', 'duration_months' => 6, 'location' => 'Palu', 'package' => 'reguler',
            'description' => 'Pengawasan peningkatan jalan provinsi di Palu selama enam bulan pelaksanaan.',
        ])->assertSessionHasNoErrors();
    }

    public function test_job_form_offers_more_than_the_five_civil_concentrations_and_lainnya(): void
    {
        $user = User::whereHas('company', fn ($q) => $q->whereNotNull('verified_at'))->firstOrFail();
        $this->actingAs($user)->get(route('jobs.posting.create'))->assertOk()
            ->assertSee('Survei dan Pemetaan')->assertSee('K3 Konstruksi')->assertSee('Lainnya (isi sendiri)');
    }

    public function test_a_new_listed_concentration_is_saved(): void
    {
        $this->postJob(['concentration' => 'Survei dan Pemetaan']);
        $this->assertSame('Survei dan Pemetaan', JobPosting::where('title', 'Posisi Uji Konsentrasi')->value('concentration'));
    }

    public function test_lainnya_stores_the_typed_concentration_and_requires_it(): void
    {
        $user = User::whereHas('company', fn ($q) => $q->whereNotNull('verified_at'))->firstOrFail();
        FreeMode::save(true, null, User::where('role', 'admin')->firstOrFail());
        $this->actingAs($user)->post(route('jobs.posting.store'), [
            'title' => 'Posisi Uji Konsentrasi', 'duration_months' => 6, 'location' => 'Palu', 'package' => 'reguler',
            'description' => 'Pengawasan peningkatan jalan provinsi di Palu selama enam bulan pelaksanaan.',
            'concentration' => ProfileChoices::OTHER,
        ])->assertSessionHasErrors('concentration_other');

        $this->postJob(['concentration' => ProfileChoices::OTHER, 'concentration_other' => ' Teknik Pantai ']);
        $this->assertSame('Teknik Pantai', JobPosting::where('title', 'Posisi Uji Konsentrasi')->value('concentration'));
    }

    public function test_job_list_filters_by_concentration_and_keeps_open_to_all_postings(): void
    {
        $open = JobPosting::query()->open()->get();
        $this->assertGreaterThan(1, $open->count());
        $open[0]->update(['concentration' => 'Keairan', 'title' => 'Lowongan Keairan Uji']);
        $open[1]->update(['concentration' => null, 'title' => 'Lowongan Semua Konsentrasi Uji']);
        foreach ($open->slice(2) as $job) {
            $job->update(['concentration' => 'Struktur']);
        }

        $this->actingAs(User::factory()->create(['role' => 'talenta']))
            ->get(route('jobs.index', ['konsentrasi' => 'Keairan']))->assertOk()
            ->assertSee('Lowongan Keairan Uji')->assertSee('Lowongan Semua Konsentrasi Uji');
        $this->get(route('jobs.index', ['konsentrasi' => 'Geoteknik']))->assertOk()
            ->assertDontSee('Lowongan Keairan Uji')->assertSee('Lowongan Semua Konsentrasi Uji');
    }

    public function test_profile_has_a_pick_everywhere_switch(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'talenta']))
            ->get(route('profile.edit', ['langkah' => 4]))->assertOk()->assertSee('Di mana saja')->assertSee('pref-loc', false);
    }
}
