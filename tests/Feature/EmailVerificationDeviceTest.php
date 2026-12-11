<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** People sign up on a laptop and open the verification email on their phone. */
class EmailVerificationDeviceTest extends TestCase
{
    use RefreshDatabase;

    private function link(User $user, ?string $hash = null): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => $hash ?? sha1($user->getEmailForVerification())]);
    }

    public function test_link_works_on_a_device_that_is_not_signed_in_without_signing_it_in(): void
    {
        $user = User::factory()->unverified()->create(['role' => 'talenta']);

        $this->get($this->link($user))->assertRedirect(route('home'))->assertSessionHas('open_auth', 'masuk')->assertSessionHas('status');

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertGuest();
    }

    public function test_signed_in_owner_lands_on_their_home(): void
    {
        $user = User::factory()->unverified()->create(['role' => 'talenta']);

        $this->actingAs($user)->get($this->link($user))->assertRedirect(route('profile.edit'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_tampered_or_unsigned_links_are_refused(): void
    {
        $user = User::factory()->unverified()->create(['role' => 'talenta']);

        $this->get($this->link($user, sha1('lain@contoh.id')))->assertForbidden();
        $this->get(route('verification.verify', ['id' => $user->id, 'hash' => sha1($user->email)]))->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_another_signed_in_account_cannot_be_used_to_verify(): void
    {
        $owner = User::factory()->unverified()->create(['role' => 'talenta']);
        $other = User::factory()->unverified()->create(['role' => 'talenta']);

        $this->actingAs($other)->get($this->link($owner))->assertRedirect();
        $this->assertTrue($owner->fresh()->hasVerifiedEmail(), 'the signed link proves the owner');
        $this->assertFalse($other->fresh()->hasVerifiedEmail());
    }

    public function test_waiting_page_reports_status_and_polls(): void
    {
        $user = User::factory()->unverified()->create(['role' => 'talenta']);

        $this->actingAs($user)->get(route('verification.notice'))->assertOk()->assertSee('email\/verifikasi\/status', false);
        $this->getJson(route('verification.status'))->assertExactJson(['verified' => false]);

        $user->markEmailAsVerified();
        $this->getJson(route('verification.status'))->assertJson(['verified' => true, 'redirect' => route('profile.edit')]);
    }
}
