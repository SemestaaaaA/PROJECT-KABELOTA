<?php

namespace Tests\Feature;

use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Statistik lowongan: views of the job detail page, once per session, not counting the company team or admins. */
class JobViewStatsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_views_are_counted_once_per_session_and_shown_to_the_company(): void
    {
        $job = JobPosting::open()->whereNotNull('company_id')->firstOrFail();
        $job->update(['views_count' => 0]);
        $talent = User::factory()->create(['role' => 'talenta']);

        $this->actingAs($talent)->get(route('jobs.show', $job))->assertOk();
        $this->get(route('jobs.show', $job))->assertOk();
        $this->assertSame(1, $job->fresh()->views_count, 'a reload is the same visit');

        $this->actingAs(User::where('role', 'admin')->firstOrFail())->get(route('jobs.show', $job));
        $owner = $job->company->user;
        $this->actingAs($owner)->get(route('jobs.show', $job));
        $this->assertSame(1, $job->fresh()->views_count, 'admin and the company itself are not counted');

        $this->actingAs(User::factory()->create(['role' => 'talenta']))->withHeader('User-Agent', 'Googlebot/2.1')->get(route('jobs.show', $job));
        $this->assertSame(1, $job->fresh()->views_count);

        $this->actingAs($owner)->get(route('company.jobs'))->assertOk()->assertSee('dilihat');
        $this->get(route('company.jobs', ['urut' => 'dilihat']))->assertOk();
        $this->get(route('company.dashboard'))->assertOk()->assertSee('kali dilihat');
    }
}
