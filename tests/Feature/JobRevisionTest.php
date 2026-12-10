<?php

namespace Tests\Feature;

use App\Filament\Resources\JobPostings\Pages\ListJobPostings;
use App\Models\AdminActivity;
use App\Models\Company;
use App\Models\JobPosting;
use App\Models\User;
use App\Notifications\JobPostingRejected;
use App\Notifications\JobRevisionRequested;
use App\Support\JobReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/** Admin "Minta revisi" and "Tolak" (with reason) on a waiting posting, and the company's fix-and-resend. */
class JobRevisionTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function waitingJob(): JobPosting
    {
        $company = Company::whereNotNull('verified_at')->whereNotNull('user_id')->firstOrFail();

        return JobPosting::create([
            'company_id' => $company->id, 'title' => 'Pengawas Revisi Uji', 'package' => 'reguler', 'status' => 'menunggu_verifikasi', 'free_trial' => true, 'price' => 0, 'free_trial' => true, 'price' => 0,
            'location' => 'Palu', 'duration_months' => 6, 'closes_at' => today()->addDays(30), 'description' => 'Deskripsi awal lowongan yang masih kurang jelas untuk pelamar.',
        ]);
    }

    private function admin(): User
    {
        return User::where('role', 'admin')->firstOrFail();
    }

    public function test_admin_needs_a_reason_and_the_company_gets_the_revision_note(): void
    {
        Notification::fake();
        $job = $this->waitingJob();
        $this->actingAs($this->admin());

        Livewire::test(ListJobPostings::class)->callTableAction('revisi', $job, data: ['points' => [], 'note' => ''])
            ->assertHasTableActionErrors(['points']);
        $this->assertSame('menunggu_verifikasi', $job->fresh()->status);

        Livewire::test(ListJobPostings::class)->callTableAction('revisi', $job, data: [
            'points' => [JobReview::REVISION_PRESETS[0]], 'note' => 'Tambahkan nama paket proyek.',
        ])->assertHasNoTableActionErrors();

        $job->refresh();
        $this->assertSame('perlu_revisi', $job->status);
        $this->assertStringContainsString('Tambahkan nama paket proyek.', $job->revision_note);
        $this->assertStringContainsString(JobReview::REVISION_PRESETS[0], $job->revision_note);
        $this->assertSame(1, AdminActivity::where('action', 'job_revision')->count());
        Notification::assertSentTo($job->company->user, JobRevisionRequested::class);
    }

    public function test_company_fixes_and_resends_without_paying_again(): void
    {
        $job = $this->waitingJob();
        JobReview::requestRevision($job, 'Perjelas tugas utama.');
        $owner = $job->company->user;

        $this->actingAs($owner)->get(route('company.jobs'))->assertOk()->assertSee('Perjelas tugas utama.')->assertSee('Perbaiki lowongan');
        $this->get(route('jobs.posting.revise', $job))->assertOk()->assertSee('Perjelas tugas utama.')->assertSee('Kirim perbaikan');

        $this->post(route('jobs.posting.resubmit', $job), [
            'title' => 'Pengawas Jalan Revisi', 'location' => 'Sigi', 'duration_months' => 8, 'concentration' => 'Transportasi',
            'description' => 'Mengawasi pekerjaan peningkatan jalan kabupaten, membuat laporan harian dan mingguan.',
        ])->assertRedirect(route('jobs.posting.status', $job));

        $job->refresh();
        $this->assertSame('menunggu_verifikasi', $job->status);
        $this->assertSame('Pengawas Jalan Revisi', $job->title);
        $this->assertSame('reguler', $job->package);
        $this->assertTrue(JobPosting::awaitingPaymentCheck()->whereKey($job->id)->exists());

        // Not waiting for a revision anymore: the form sends the company back to the status page.
        $this->get(route('jobs.posting.revise', $job))->assertRedirect(route('jobs.posting.status', $job));
        $this->post(route('jobs.posting.resubmit', $job), ['title' => 'x'])->assertStatus(409);
    }

    public function test_another_company_cannot_open_the_revision_form(): void
    {
        $job = $this->waitingJob();
        JobReview::requestRevision($job, 'Perjelas tugas utama.');
        $other = Company::create(['name' => 'PT Lain Uji', 'type' => 'konsultan', 'city' => 'Palu', 'status' => 'terverifikasi', 'verified_at' => now()]);
        $other->forceFill(['user_id' => User::factory()->create(['role' => 'perusahaan'])->id])->save();

        $this->actingAs($other->user)->get(route('jobs.posting.revise', $job))->assertForbidden();
    }

    public function test_reject_sends_the_reason_and_shows_it_to_the_company(): void
    {
        Notification::fake();
        $job = $this->waitingJob();
        $this->actingAs($this->admin());

        Livewire::test(ListJobPostings::class)->callTableAction('tolak', $job, data: ['points' => [JobReview::REJECT_PRESETS[1]]])
            ->assertHasNoTableActionErrors();

        $job->refresh();
        $this->assertSame('ditolak', $job->status);
        $this->assertSame(JobReview::REJECT_PRESETS[1], $job->reject_reason);
        Notification::assertSentTo($job->company->user, JobPostingRejected::class);

        $this->actingAs($job->company->user)->get(route('jobs.posting.status', $job))->assertOk()
            ->assertSee('Lowongan ditolak')->assertSee(JobReview::REJECT_PRESETS[1]);
    }

    public function test_revision_and_rejection_emails_render(): void
    {
        $job = $this->waitingJob();
        $job->forceFill(['revision_note' => 'Perjelas tugas.', 'reject_reason' => 'Bukti tidak valid.'])->save();
        $owner = $job->company->user;

        $this->assertStringContainsString(route('jobs.posting.revise', $job), (string) (new JobRevisionRequested($job))->toMail($owner)->render());
        $this->assertStringContainsString('Bukti tidak valid.', (string) (new JobPostingRejected($job))->toMail($owner)->render());
    }
}
