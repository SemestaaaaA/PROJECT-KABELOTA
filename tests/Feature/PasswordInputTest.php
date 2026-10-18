<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PasswordInputTest extends TestCase
{
    use RefreshDatabase;

    private function assertPeek(string $html, string $id, string $name, string $autocomplete): void
    {
        $this->assertSame(1, preg_match('/<input[^>]*\bid="'.$id.'"[^>]*>/', $html, $m), "input $id");
        foreach (['name="'.$name.'"', 'type="password"', 'autocomplete="'.$autocomplete.'"', ':type="show ? \'text\' : \'password\'"'] as $attr) {
            $this->assertStringContainsString($attr, $m[0], "input $id");
        }
        $this->assertMatchesRegularExpression(
            '/<button type="button" class="pw-peek"[^>]*aria-controls="'.$id.'"[^>]*aria-pressed="false"[^>]*aria-label="Tampilkan kata sandi"/',
            $html, "peek button for $id"
        );
    }

    public function test_every_password_field_has_a_peek_button(): void
    {
        $home = $this->get('/')->assertOk()->getContent();
        $this->assertPeek($home, 'a-pass', 'password', 'current-password');
        $this->assertPeek($home, 'r-pass', 'password', 'new-password');
        $this->assertStringContainsString('Sembunyikan kata sandi', $home);

        $reset = $this->get('/reset-sandi/token-uji?email=a@contoh.id')->assertOk()->getContent();
        $this->assertPeek($reset, 'r-password', 'password', 'new-password');
        $this->assertPeek($reset, 'r-password2', 'password_confirmation', 'new-password');

        $user = User::factory()->create(['role' => 'talenta']);
        $account = $this->actingAs($user)->get('/akun')->assertOk()->getContent();
        foreach ([['a-cur', 'current_password', 'current-password'], ['a-new', 'password', 'new-password'], ['a-new2', 'password_confirmation', 'new-password'], ['a-mailpass', 'current_password', 'current-password'], ['a-delpass', 'current_password', 'current-password']] as [$id, $name, $autocomplete]) {
            $this->assertPeek($account, $id, $name, $autocomplete);
        }
        $this->assertStringNotContainsString('<input class="box" id="a-new2" name="password_confirmation" type="password"', $account);
    }

    public function test_error_class_is_kept_on_the_password_field(): void
    {
        $user = User::factory()->create(['role' => 'talenta']);
        $html = $this->actingAs($user)->from('/akun')->followingRedirects()
            ->post(route('account.password'), ['current_password' => 'salah', 'password' => 'sandi-baru-123', 'password_confirmation' => 'sandi-baru-123'])
            ->assertOk()->getContent();

        $this->assertSame(1, preg_match('/<input[^>]*id="a-cur"[^>]*>/', $html, $m));
        $this->assertStringContainsString('class="box is-err"', $m[0]);
        $this->assertSame(1, preg_match('/<input[^>]*id="a-new"[^>]*>/', $html, $m));
        $this->assertStringContainsString('class="box"', $m[0]);
    }
}
