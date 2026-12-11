<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\JobPosting;
use App\Models\User;
use App\Notifications\JobRevisionRequested;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Kabelota mails also land in the web: the header bell, the toast feed and opening a notification. */
class WebNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function notifiedOwner(): array
    {
        $company = Company::whereNotNull('verified_at')->whereNotNull('user_id')->firstOrFail();
        $job = JobPosting::create([
            'company_id' => $company->id, 'title' => 'Lowongan Notif Uji', 'package' => 'reguler', 'status' => 'perlu_revisi',
            'location' => 'Palu', 'duration_months' => 6, 'closes_at' => today()->addDays(30), 'revision_note' => 'Perjelas tugas.',
            'description' => 'Deskripsi lowongan untuk menguji notifikasi di web Kabelota.',
        ]);
        $company->user->notify(new JobRevisionRequested($job));

        return [$company->user, $job];
    }

    public function test_mail_is_also_stored_for_the_web_but_not_for_admins(): void
    {
        [$owner, $job] = $this->notifiedOwner();

        $n = $owner->notifications()->firstOrFail();
        $this->assertSame('kabelota', $n->data['format']);
        $this->assertSame('Lowongan perlu revisi: Lowongan Notif Uji', $n->data['title']);
        $this->assertStringNotContainsString('**', $n->data['body']);
        $this->assertSame(route('jobs.posting.revise', $job), $n->data['url']);

        $admin = User::where('role', 'admin')->firstOrFail();
        $this->assertSame(['mail'], (new JobRevisionRequested($job))->via($admin));
    }

    public function test_bell_lists_it_and_the_feed_returns_only_newer_items(): void
    {
        [$owner] = $this->notifiedOwner();

        $this->actingAs($owner)->get(route('company.jobs'))->assertOk()
            ->assertSee('Lowongan perlu revisi: Lowongan Notif Uji')->assertSee('data-notif-feed', false);

        $this->getJson(route('notifications.feed', ['setelah' => now()->subMinute()->toIso8601String()]))->assertOk()
            ->assertJsonPath('unread', 1)->assertJsonPath('items.0.title', 'Lowongan perlu revisi: Lowongan Notif Uji');
        $this->getJson(route('notifications.feed', ['setelah' => now()->addMinute()->toIso8601String()]))->assertOk()
            ->assertJsonCount(0, 'items');
    }

    public function test_opening_marks_read_and_follows_the_link_and_others_cannot_open_it(): void
    {
        [$owner, $job] = $this->notifiedOwner();
        $n = $owner->notifications()->firstOrFail();

        $this->actingAs(User::factory()->create(['role' => 'talenta']))->get(route('notifications.open', $n->id))->assertNotFound();

        $this->actingAs($owner)->get(route('notifications.open', $n->id))->assertRedirect(route('jobs.posting.revise', $job));
        $this->assertNotNull($n->fresh()->read_at);

        $owner->notifications()->update(['read_at' => null]);
        $this->post(route('notifications.read'))->assertRedirect();
        $this->assertSame(0, $owner->unreadNotifications()->count());
    }

    public function test_guests_get_no_feed(): void
    {
        $this->getJson(route('notifications.feed'))->assertUnauthorized();
    }
}
