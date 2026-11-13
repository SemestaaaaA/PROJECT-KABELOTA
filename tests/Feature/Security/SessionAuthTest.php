<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Notifications\QueuedResetPassword;
use Filament\Facades\Filament;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;

/** Sessions, links in emails and redirects: the ways an account is taken over without knowing the password. */
class SessionAuthTest extends SecurityTestCase
{
    private const EVIL = 'evil.example';

    // --- Host header poisoning: links must always point at APP_URL, whatever Host / X-Forwarded-Host says.

    public function test_a_forged_forwarded_host_never_reaches_links_on_the_page(): void
    {
        foreach (['/', '/talenta', '/lowongan', '/tentang-kami'] as $path) {
            $body = (string) $this->withHeader('X-Forwarded-Host', self::EVIL)->get($path)->getContent();
            $this->assertStringNotContainsString(self::EVIL, $body, "Host palsu masuk ke link di $path");
        }
    }

    public function test_a_forged_host_header_never_reaches_links_on_the_page(): void
    {
        $response = $this->get('http://'.self::EVIL.'/');

        // Production (TrustHosts on) refuses the host outright; elsewhere the page is served, but on APP_URL links.
        if ($response->exception instanceof SuspiciousOperationException) {
            $this->assertSame(400, $response->getStatusCode());

            return;
        }
        $this->assertNull($response->exception, (string) $response->exception?->getMessage());
        $this->assertStringNotContainsString(self::EVIL, (string) $response->getContent());
    }

    public function test_the_return_address_after_login_cannot_be_pointed_at_another_site(): void
    {
        $user = $this->talentUser();
        $user->forceFill(['password' => 'Sandi-Uji-12345'])->save();

        $this->withHeader('X-Forwarded-Host', self::EVIL)->get('/profil')->assertRedirect();
        $this->assertStringNotContainsString(self::EVIL, (string) session('url.intended'));

        $response = $this->withHeaders(['X-Forwarded-Host' => ''])->post('/masuk', ['email' => $user->email, 'password' => 'Sandi-Uji-12345']);
        $this->assertStringNotContainsString(self::EVIL, (string) $response->headers->get('Location'), 'Open redirect setelah login.');
    }

    public function test_password_reset_links_point_at_app_url_even_when_built_during_the_request(): void
    {
        Notification::fake();
        $user = $this->talentUser();

        $this->withHeader('X-Forwarded-Host', self::EVIL)->post('/lupa-sandi', ['email' => $user->email]);

        // Built here, while the forged request is still the current one: the same as QUEUE_CONNECTION=sync.
        Notification::assertSentTo($user, QueuedResetPassword::class, function (QueuedResetPassword $n) use ($user) {
            $url = $n->toMail($user)->actionUrl;
            $this->assertStringStartsWith(rtrim(config('app.url'), '/'), $url);
            $this->assertStringNotContainsString(self::EVIL, $url);

            return true;
        });
    }

    public function test_production_serves_only_the_app_url_host(): void
    {
        $hosts = (new TrustHosts($this->app))->hosts();
        $host = parse_url(config('app.url'), PHP_URL_HOST);

        $this->assertNotEmpty($hosts);
        foreach ($hosts as $pattern) {
            $this->assertMatchesRegularExpression('{'.$pattern.'}i', $host);
            $this->assertDoesNotMatchRegularExpression('{'.$pattern.'}i', self::EVIL);
            $this->assertDoesNotMatchRegularExpression('{'.$pattern.'}i', $host.'.'.self::EVIL);
        }
    }

    // --- Sessions.

    public function test_login_gives_a_new_session_id(): void
    {
        $user = $this->talentUser();
        $user->forceFill(['password' => 'Sandi-Uji-12345'])->save();

        $this->get('/masuk');
        $before = session()->getId();
        $this->post('/masuk', ['email' => $user->email, 'password' => 'Sandi-Uji-12345']);

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($before, session()->getId(), 'Session fixation: ID sesi tidak diganti saat login.');
    }

    public function test_logout_ends_the_session(): void
    {
        $user = $this->talentUser();
        $this->actingAs($user)->post('/keluar');
        $this->assertGuest();
        $this->get('/profil')->assertRedirect();
    }

    public function test_changing_the_password_signs_out_other_devices(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->talentUser();
        $user->forceFill(['password' => 'Sandi-Lama-12345', 'remember_token' => 'token-ingat-saya-lama'])->save();
        $this->otherDeviceSessions($user);

        $this->actingAs($user)->post('/akun/sandi', [
            'current_password' => 'Sandi-Lama-12345', 'password' => 'Sandi-Baru-67890', 'password_confirmation' => 'Sandi-Baru-67890',
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, DB::table('sessions')->whereIn('id', ['perangkat-penyerang-1', 'perangkat-penyerang-2'])->count(), 'Sesi perangkat lain masih hidup setelah sandi diganti.');
        $this->assertNotSame('token-ingat-saya-lama', $user->fresh()->remember_token, 'Cookie "ingat saya" lama masih berlaku.');
        $this->assertSame(1, DB::table('sessions')->where('user_id', $this->someoneElse->id)->count(), 'Sesi orang lain ikut terhapus.');
    }

    public function test_the_device_that_changes_the_password_keeps_its_remember_me(): void
    {
        $user = $this->talentUser();
        $user->forceFill(['password' => 'Sandi-Lama-12345', 'remember_token' => 'token-ingat-saya-lama'])->save();
        $recaller = Auth::guard()->getRecallerName();

        $response = $this->actingAs($user)->withCookie($recaller, $user->id.'|token-ingat-saya-lama|'.$user->password)
            ->post('/akun/sandi', ['current_password' => 'Sandi-Lama-12345', 'password' => 'Sandi-Baru-67890', 'password_confirmation' => 'Sandi-Baru-67890']);

        $token = $user->fresh()->remember_token;
        $this->assertNotSame('token-ingat-saya-lama', $token);
        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === $recaller);
        $this->assertNotNull($cookie, 'Perangkat ini kehilangan "ingat saya" setelah mengganti sandi.');
        $this->assertStringContainsString('|'.$token.'|', decrypt($cookie->getValue(), false));
    }

    public function test_resetting_the_password_signs_out_every_device(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->talentUser();
        $user->forceFill(['remember_token' => 'token-ingat-saya-lama'])->save();
        $this->otherDeviceSessions($user);

        $token = Password::broker()->createToken($user);
        $this->post('/reset-sandi', ['token' => $token, 'email' => $user->email, 'password' => 'Sandi-Baru-67890', 'password_confirmation' => 'Sandi-Baru-67890']);

        $this->assertTrue(Hash::check('Sandi-Baru-67890', $user->fresh()->password));
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertNotSame('token-ingat-saya-lama', $user->fresh()->remember_token);
    }

    private ?User $someoneElse = null;

    /** Two sessions of this user on other devices, and one of an unrelated user that must survive. */
    private function otherDeviceSessions(User $user): void
    {
        $this->someoneElse = $this->talentUser();
        foreach ([[$user->id, 'perangkat-penyerang-1'], [$user->id, 'perangkat-penyerang-2'], [$this->someoneElse->id, 'perangkat-orang-lain']] as [$id, $sid]) {
            DB::table('sessions')->insert(['id' => $sid, 'user_id' => $id, 'ip_address' => '10.0.0.1', 'user_agent' => 'uji', 'payload' => base64_encode('a:0:{}'), 'last_activity' => time()]);
        }
    }

    public function test_a_reset_token_works_once(): void
    {
        $user = $this->talentUser();
        $token = Password::broker()->createToken($user);
        $payload = ['token' => $token, 'email' => $user->email, 'password' => 'Sandi-Baru-67890', 'password_confirmation' => 'Sandi-Baru-67890'];

        $this->post('/reset-sandi', $payload);
        $this->assertTrue(Hash::check('Sandi-Baru-67890', $user->fresh()->password));
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        $this->post('/reset-sandi', ['password' => 'Sandi-Ketiga-1234', 'password_confirmation' => 'Sandi-Ketiga-1234'] + $payload);
        $this->assertFalse(Hash::check('Sandi-Ketiga-1234', $user->fresh()->password), 'Token reset bisa dipakai dua kali.');
    }

    public function test_admin_two_factor_is_required_outside_local_and_testing(): void
    {
        $panel = Filament::getPanel('admin');
        $this->assertFalse($panel->isMultiFactorAuthenticationRequired());

        $this->app['env'] = 'production';
        try {
            $this->assertTrue($panel->isMultiFactorAuthenticationRequired(), '2FA admin tidak wajib di produksi.');
        } finally {
            $this->app['env'] = 'testing';
        }
    }
}
