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

    public function test_closing_shows_the_message_as_a_toast_not_a_banner(): void
    {
        $job = $this->liveJob();
        $message = 'Lowongan "Pengawas Tutup Uji" ditutup. Pelamar yang sudah masuk tetap bisa Anda tinjau.';

        $this->actingAs($this->hrd())->from(route('company.jobs'))->post(route('company.jobs.close', $job))
            ->assertRedirect(route('company.jobs'))->assertSessionHas('toast', $message)->assertSessionMissing('status');
        $this->assertSame('ditutup', $job->fresh()->status);

        $html = $this->withSession(['toast' => $message])->get(route('company.jobs'))->assertOk()
            ->assertSee('data-flash="'.e(json_encode(['message' => $message, 'type' => 'success'])).'"', false)
            ->getContent();
        // The inline banner only exists as the no-JS fallback.
        $this->assertSame(1, substr_count($html, 'class="ok-banner" role="status">Lowongan'));
        $this->assertStringContainsString('<noscript><div class="wrap"><div class="ok-banner" role="status">Lowongan', $html);
    }

    public function test_layout_renders_a_polite_toast_region_and_a_no_js_fallback(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('<div class="toast-stack" data-toast-stack></div>', false)
            ->assertSee('<div class="sr-only" role="status" aria-live="polite" data-toast-live></div>', false)
            ->assertDontSee('data-flash=', false);

        $this->withSession(['toast' => ['message' => 'Tersimpan.', 'type' => 'info']])->get('/')->assertOk()
            ->assertSee('data-flash="'.e(json_encode(['message' => 'Tersimpan.', 'type' => 'info'])).'"', false)
            ->assertSee('<noscript><div class="wrap"><div class="ok-banner" role="status">Tersimpan.</div></div></noscript>', false);
    }
}
