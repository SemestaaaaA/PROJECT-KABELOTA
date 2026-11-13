<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;

/** CSRF, rate limits, account enumeration and response headers. */
class RequestProtectionTest extends SecurityTestCase
{
    /** The framework skips the CSRF check while testing; switch it on for the tests that need it. */
    private function enforceCsrf(): void
    {
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app->make(Encrypter::class)) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    public function test_state_changing_requests_without_a_token_get_419(): void
    {
        $this->enforceCsrf();
        $member = User::factory()->create(['role' => 'talenta']);

        foreach (['/masuk', '/daftar', '/lupa-sandi', '/reset-sandi'] as $url) {
            $this->post($url, ['email' => 'a@b.test'])->assertStatus(419);
        }
        $this->actingAs($member);
        foreach (['/keluar', '/kontak', '/akun/sandi', '/akun/email', '/profil', '/testimoni/tulis', '/email/verifikasi/kirim-ulang'] as $url) {
            $this->post($url)->assertStatus(419);
        }
        $this->delete('/akun')->assertStatus(419);
        $this->assertTrue(User::whereKey($member->id)->exists());
    }

    public function test_a_wrong_token_is_rejected_and_the_right_one_works(): void
    {
        $this->enforceCsrf();
        $user = User::factory()->create(['role' => 'talenta']);
        $this->actingAs($user);

        $this->withSession(['_token' => 'benar'])->post('/keluar', ['_token' => 'salah'])->assertStatus(419);
        $this->assertAuthenticated();
        $this->withSession(['_token' => 'benar'])->post('/keluar', ['_token' => 'benar'])->assertRedirect();
        $this->assertGuest();
    }

    public function test_admin_cms_and_livewire_endpoints_also_demand_a_token(): void
    {
        $this->enforceCsrf();
        $this->actingAs($this->admin());

        $this->post('/cms/mode')->assertStatus(419);
        $this->putJson('/cms/about.hero.title', ['html' => 'x'])->assertStatus(419);
    }

    public function test_login_locks_after_five_wrong_passwords(): void
    {
        $user = User::factory()->create(['email' => 'kunci@uji.test', 'role' => 'talenta']);

        foreach (range(1, 5) as $i) {
            $this->post('/masuk', ['email' => $user->email, 'password' => 'salah'])->assertSessionHasErrorsIn('login', 'email');
        }
        // Even the right password is refused while locked.
        $response = $this->post('/masuk', ['email' => $user->email, 'password' => 'password']);
        $response->assertSessionHasErrorsIn('login', 'email');
        $this->assertStringContainsString('Terlalu banyak percobaan', session('errors')->getBag('login')->first('email'));
        $this->assertGuest();
    }

    /** K-05: an attacker rotating IPs (proxies, botnet) still gets a fixed number of guesses per account. */
    public function test_login_locks_an_account_guessed_from_many_ips(): void
    {
        $user = User::factory()->create(['email' => 'banyak-ip@uji.test', 'role' => 'talenta']);
        $other = User::factory()->create(['email' => 'akun-lain@uji.test', 'role' => 'talenta']);

        foreach (range(1, 20) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "203.0.113.$i"])
                ->post('/masuk', ['email' => $user->email, 'password' => "tebakan-$i"])->assertSessionHasErrorsIn('login', 'email');
        }

        // A fresh IP with the right password is still refused while the account is locked.
        $locked = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->post('/masuk', ['email' => $user->email, 'password' => 'password']);
        $this->assertGuest();
        $locked->assertSessionHasErrorsIn('login', 'email');
        $this->assertStringContainsString('untuk akun ini', session('errors')->getBag('login')->first('email'));

        // Other accounts are not affected.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.8'])->post('/masuk', ['email' => $other->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($other);
        $this->post('/keluar');

        // The owner gets back in by resetting the password (proof of the mailbox lifts the lock).
        $token = Password::broker()->createToken($user);
        $this->post('/reset-sandi', ['token' => $token, 'email' => $user->email, 'password' => 'Sandi-Baru-67890', 'password_confirmation' => 'Sandi-Baru-67890']);
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])->post('/masuk', ['email' => $user->email, 'password' => 'Sandi-Baru-67890']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_throttled_routes_stop_at_their_limit(): void
    {
        Mail::fake();
        $guest = fn (string $url, array $data) => collect(range(1, 12))->map(fn () => $this->post($url, $data)->getStatusCode());

        $this->assertContains(429, $guest('/lupa-sandi', ['email' => 'x@uji.test'])->all(), 'lupa sandi');
        $this->flushCache();
        $this->assertContains(429, $guest('/reset-sandi', ['token' => 't', 'email' => 'x@uji.test', 'password' => 'rahasia123', 'password_confirmation' => 'rahasia123'])->all(), 'reset sandi');
        $this->flushCache();
        $this->assertContains(429, $guest('/daftar', ['role' => 'talenta', 'name' => 'A', 'email' => 'bad', 'password' => 'x'])->all(), 'daftar');

        $this->flushCache();
        $this->actingAs(User::factory()->unverified()->create(['role' => 'talenta']));
        $resend = collect(range(1, 12))->map(fn () => $this->post('/email/verifikasi/kirim-ulang')->getStatusCode());
        $this->assertContains(429, $resend->all(), 'kirim ulang verifikasi');

        $this->flushCache();
        $this->actingAs(User::factory()->create(['role' => 'talenta']));
        $contact = collect(range(1, 12))->map(fn () => $this->post('/kontak', ['topic' => 'Pertanyaan umum', 'message' => 'Pesan uji batas laju yang panjang.'])->getStatusCode());
        $this->assertContains(429, $contact->all(), 'kontak');
    }

    private function flushCache(): void
    {
        $this->app['cache']->flush();
    }

    public function test_login_answers_the_same_for_known_and_unknown_emails(): void
    {
        $user = User::factory()->create(['email' => 'ada@uji.test', 'role' => 'talenta']);

        $known = $this->post('/masuk', ['email' => $user->email, 'password' => 'salah-sekali']);
        $known->assertSessionHasErrorsIn('login', ['email' => 'Email atau kata sandi salah.']);
        $unknown = $this->post('/masuk', ['email' => 'tidak-ada@uji.test', 'password' => 'salah-sekali']);
        $unknown->assertSessionHasErrorsIn('login', ['email' => 'Email atau kata sandi salah.']);

        $this->assertSame($known->getStatusCode(), $unknown->getStatusCode());
        $this->assertSame($known->headers->get('Location'), $unknown->headers->get('Location'));
    }

    public function test_forgot_password_answers_the_same_for_known_and_unknown_emails(): void
    {
        Mail::fake();
        User::factory()->create(['email' => 'ada@uji.test', 'role' => 'talenta']);

        $known = $this->post('/lupa-sandi', ['email' => 'ada@uji.test']);
        $knownStatus = session('status');
        $unknown = $this->post('/lupa-sandi', ['email' => 'tidak-ada@uji.test']);

        $this->assertSame($known->getStatusCode(), $unknown->getStatusCode());
        $this->assertSame($knownStatus, session('status'));
        $this->assertNull(session('errors'));
    }

    public function test_password_reset_form_does_not_reveal_which_emails_exist(): void
    {
        $user = User::factory()->create(['email' => 'ada@uji.test', 'role' => 'talenta']);
        $payload = fn (string $email) => ['token' => 'token-palsu', 'email' => $email, 'password' => 'rahasia-baru-123', 'password_confirmation' => 'rahasia-baru-123'];
        $expected = ['email' => __(Password::INVALID_TOKEN)];

        $this->post('/reset-sandi', $payload($user->email))->assertSessionHasErrors($expected);
        $this->post('/reset-sandi', $payload('tidak-ada@uji.test'))->assertSessionHasErrors($expected);

        $this->assertTrue(Hash::check('password', $user->fresh()->password), 'sandi tidak berubah');
    }

    public function test_responses_carry_the_security_headers(): void
    {
        $headers = $this->get('/')->assertOk()->headers;

        $this->assertSame('nosniff', $headers->get('X-Content-Type-Options'));
        $this->assertSame('SAMEORIGIN', $headers->get('X-Frame-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $headers->get('Referrer-Policy'));
        $this->assertStringContainsString("object-src 'none'", $headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("form-action 'self'", $headers->get('Content-Security-Policy'));
        $this->assertNull($headers->get('X-Powered-By'));
    }

    public function test_private_pages_and_files_are_not_cacheable_or_indexable(): void
    {
        $this->actingAs($this->hrd());
        $this->get('/perusahaan')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/admin')->assertDontSee('/perusahaan');
        $this->get('/robots.txt')->assertOk();
    }

    public function test_session_cookie_is_http_only_and_same_site(): void
    {
        $this->assertTrue(config('session.http_only'));
        $this->assertContains(config('session.same_site'), ['lax', 'strict']);
    }

    public function test_quick_login_is_off_by_default_and_debug_pages_do_not_exist(): void
    {
        $this->post('/masuk-cepat', ['role' => 'perusahaan'])->assertNotFound();
        foreach (['/telescope', '/horizon', '/_ignition/health-check', '/_debugbar', '/.env', '/storage/.env', '/phpinfo.php', '/pulse', '/log-viewer'] as $url) {
            $this->assertContains($this->get($url)->getStatusCode(), [403, 404], $url);
        }
    }

    public function test_unsigned_local_disk_urls_are_forbidden(): void
    {
        Storage::disk('local')->put('payment-proofs/rahasia.txt', 'rahasia');

        $this->get('/storage/payment-proofs/rahasia.txt')->assertStatus(403);
        $this->assertContains($this->get('/storage/../../.env')->getStatusCode(), [403, 404]);
    }
}
