<?php

namespace Tests\Feature;

use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\Talent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Closing a job early: in-page confirmation dialog on Lowongan Saya. */
class CompanyJobCloseTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function hrd(): User
    {
        return User::where('email', 'hrd@demo.kabelota.test')->firstOrFail();
    }

    private function liveJob(): JobPosting
    {
        $job = JobPosting::create([
            'company_id' => $this->hrd()->company->id, 'title' => 'Pengawas Tutup Uji', 'package' => 'reguler', 'location' => 'Palu',
            'duration_months' => 3, 'description' => 'Uji', 'status' => 'aktif', 'closes_at' => today()->addDays(9),
        ]);
        foreach (['baru', 'baru', 'ditinjau'] as $status) {
            JobApplication::create(['job_posting_id' => $job->id, 'talent_id' => Talent::factory()->create()->id, 'status' => $status]);
        }

        return $job;
    }

    public function test_close_button_opens_an_in_page_dialog_instead_of_the_browser_confirm(): void
    {
        $job = $this->liveJob();

        $this->actingAs($this->hrd())->get(route('company.jobs'))->assertOk()
            ->assertDontSee('confirm(', false)
            ->assertSee('class="sheet close-sheet" role="alertdialog"', false)
            ->assertSee('action="'.route('company.jobs.close', $job).'"', false)
            ->assertSeeInOrder([
                'Tutup lowongan ini?', 'Pengawas Tutup Uji', $job->packageLabel(),
                '3', 'pelamar', '2', 'belum ditinjau',
                'tidak tampil lagi', 'tidak bisa melamar', 'Sisa masa tayang 9 hari tidak dikembalikan', 'tetap bisa Anda tinjau',
                'Batal', 'Ya, tutup lowongan',
            ]);
    }
}
