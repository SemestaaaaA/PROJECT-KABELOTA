<?php

namespace Tests\Feature;

use App\Models\CompanyMember;
use App\Models\User;
use App\Notifications\TeamInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\Feature\Concerns\AddonHelpers;
use Tests\TestCase;

/** Tim perusahaan (company_members add-on): invitations, shared company pages, owner-only areas. */
class CompanyMembersTest extends TestCase
{
    use AddonHelpers, RefreshDatabase;

    protected bool $seed = true;

    /** Invite $email as the demo HRD and return the emailed link. */
    private function invite(string $email = 'baru@uji.test'): string
    {
        Notification::fake();
        $this->actingAs($this->hrd())->post(route('company.team.invite'), ['email' => $email])->assertRedirect()->assertSessionHas('toast');
        $url = null;
        Notification::assertSentTo(new AnonymousNotifiable, TeamInvitation::class, function (TeamInvitation $n, array $channels, AnonymousNotifiable $to) use ($email, &$url) {
            $url = $n->url;

            return $to->routes['mail'] === mb_strtolower(trim($email));
        });
        auth()->logout();

        return $url;
    }

    public function test_invitation_lifecycle_for_a_new_account(): void
    {
        $url = $this->invite('Baru@Uji.test ');
        $member = CompanyMember::firstOrFail();
        $this->assertSame('baru@uji.test', $member->email);
        $this->assertNotNull($member->invite_token);
        $this->assertStringNotContainsString($member->invite_token, $url); // only the hash is stored

        $this->get($url)->assertOk()->assertSee('Buat akun dan bergabung')->assertSee('baru@uji.test');
        $this->post($url, ['name' => 'Rekan Baru', 'password' => 'rahasia123', 'password_confirmation' => 'rahasia123', 'consent' => '1'])
            ->assertRedirect(route('company.dashboard'));

        $user = User::where('email', 'baru@uji.test')->firstOrFail();
        $this->assertSame('perusahaan', $user->role);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue($user->isCompanyMember());
        $this->assertSame($this->hrd()->company->id, $user->currentCompany()->id);
        $this->assertNull($member->fresh()->invite_token);
        $this->assertAuthenticatedAs($user);

        // The link works once.
        auth()->logout();
        $this->get($url)->assertNotFound();
    }

    public function test_existing_account_logs_in_then_accepts(): void
    {
        $existing = User::forceCreate(['name' => 'Bekas Anggota', 'email' => 'bekas@uji.test', 'role' => 'perusahaan', 'password' => 'password', 'email_verified_at' => now()]);
        $url = $this->invite('bekas@uji.test');

        $this->get($url)->assertOk()->assertSee('sudah punya akun');
        $this->post($url)->assertForbidden();
        $this->actingAs($existing)->get($url)->assertOk()->assertSee('Terima undangan');
        $this->post($url)->assertRedirect(route('company.dashboard'));
        $this->assertTrue($existing->fresh()->isCompanyMember());
    }

    public function test_accounts_that_cannot_join_are_refused(): void
    {
        $this->actingAs($this->hrd());
        $talent = User::factory()->create(['role' => 'talenta', 'email' => 'talenta@uji.test']);
        $other = $this->otherHrd();
        foreach ([$talent->email, $other->email, $this->hrd()->email] as $email) {
            $this->post(route('company.team.invite'), ['email' => $email])->assertSessionHasErrors('email', null, 'invite');
        }
        $this->post(route('company.team.invite'), ['email' => 'bukan-email'])->assertSessionHasErrors('email', null, 'invite');
        $this->assertSame(0, CompanyMember::count());
    }

    public function test_token_tamper_and_expiry(): void
    {
        $url = $this->invite();
        $member = CompanyMember::firstOrFail();

        // Changing the token breaks the signature; a valid signature with a wrong token is a 404.
        $this->get(str_replace('/'.$member->id.'/', '/'.$member->id.'/x', $url))->assertForbidden();
        $forged = URL::temporarySignedRoute('team.invitation', now()->addDay(), ['member' => $member->id, 'token' => str_repeat('a', 48)]);
        $this->get($forged)->assertNotFound();
        $this->post($forged, ['name' => 'X', 'password' => 'rahasia123', 'password_confirmation' => 'rahasia123', 'consent' => '1'])->assertNotFound();

        // After 7 days the link is dead.
        $this->travel(CompanyMember::EXPIRES_DAYS + 1)->days();
        $this->get($url)->assertForbidden();
        $this->assertTrue($member->fresh()->isExpired());
        $this->assertFalse(User::where('email', 'baru@uji.test')->exists());
    }

    public function test_max_members_counts_open_invitations(): void
    {
        Notification::fake();
        $this->actingAs($this->hrd());
        for ($i = 1; $i <= CompanyMember::MAX; $i++) {
            $this->post(route('company.team.invite'), ['email' => "a$i@uji.test"])->assertSessionHasNoErrors();
        }
        $this->post(route('company.team.invite'), ['email' => 'penuh@uji.test'])->assertSessionHasErrors('email', null, 'invite');
        $this->get(route('company.team.index'))->assertOk()->assertSee('Terpakai')->assertSee('a5@uji.test');

        // Expired invitations free their seat; re-inviting the same email reuses the row.
        $this->travel(CompanyMember::EXPIRES_DAYS + 1)->days();
        $this->post(route('company.team.invite'), ['email' => 'a1@uji.test'])->assertSessionHasNoErrors();
        $this->assertSame(CompanyMember::MAX, CompanyMember::count());
        $this->post(route('company.team.invite'), ['email' => 'penuh@uji.test'])->assertSessionHasNoErrors();
    }

    public function test_member_shares_company_pages_but_not_owner_areas(): void
    {
        $company = $this->hrd()->company;
        $member = $this->teamMember($company);
        $job = $company->jobPostings()->firstOrFail();
        $this->actingAs($member);

        foreach (['/perusahaan', '/perusahaan/lowongan', '/perusahaan/tawaran', '/perusahaan/talenta-direkrut', '/perusahaan/tender', route('company.applicants', $job), '/lowongan/pasang', '/perusahaan/shortlist'] as $url) {
            $this->get($url)->assertOk();
        }
        // Owner-only tabs are gone (the account menu in the layout keeps its own profile link).
        $this->get('/perusahaan')->assertSee('Lowongan Saya')->assertDontSee(route('company.team.index'))->assertDontSee('Profil Perusahaan</a>', false)->assertDontSee('Kredit Lowongan</a>', false);

        foreach (['/perusahaan/profil', '/perusahaan/kredit', '/perusahaan/tim'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post('/perusahaan/profil', ['name' => 'Ganti'])->assertForbidden();
        $this->post('/perusahaan/kredit', ['quantity' => 5])->assertForbidden();
        $this->post(route('company.team.invite'), ['email' => 'x@uji.test'])->assertForbidden();
        $this->delete(route('company.team.destroy', $member->membership->id))->assertForbidden();

        // Members manage jobs of the shared company.
        $this->post(route('company.jobs.close', $job))->assertRedirect();
        $this->assertSame('ditutup', $job->fresh()->status);
    }

    public function test_owner_removes_member_and_access_ends(): void
    {
        $company = $this->hrd()->company;
        $member = $this->teamMember($company);
        $row = $member->membership;

        // Another company cannot touch it.
        $this->actingAs($this->otherHrd())->delete(route('company.team.destroy', $row->id))->assertNotFound();

        $this->actingAs($this->hrd())->delete(route('company.team.destroy', $row->id))->assertRedirect()->assertSessionHas('toast');
        $this->assertModelMissing($row);
        $this->actingAs($member->fresh())->get('/perusahaan')->assertForbidden();
    }

    public function test_other_company_resources_stay_closed_to_members(): void
    {
        $member = $this->teamMember($this->hrd()->company);
        $other = $this->otherHrd();
        $job = $this->hrd()->company->jobPostings()->firstOrFail()->replicate();
        $job->forceFill(['company_id' => $other->company->id, 'status' => 'aktif'])->save();
        $this->actingAs($member)->get(route('company.applicants', $job))->assertForbidden();
        $this->post(route('company.jobs.close', $job))->assertForbidden();
    }

    public function test_feature_off_hides_team_and_cuts_member_access(): void
    {
        $member = $this->teamMember($this->hrd()->company);
        $this->addons([]);

        $this->actingAs($this->hrd())->get('/perusahaan')->assertOk()->assertDontSee('>Tim<', false);
        $this->get('/perusahaan/tim')->assertNotFound();
        $this->actingAs($member)->get('/perusahaan')->assertForbidden();

        config(['kabelota.package' => 'basic', 'kabelota.addons' => ['*']]);
        $this->actingAs($this->hrd())->get('/perusahaan/tim')->assertNotFound();
    }
}
