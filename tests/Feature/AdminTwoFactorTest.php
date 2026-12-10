<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\Pages\SetUpRequiredMultiFactorAuthentication;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Admin 2FA (authenticator app) through Filament's built-in AppAuthentication provider.
 * The secret only lands on the account after a valid code; it and the recovery codes are stored encrypted.
 */
class AdminTwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'SandiAdminUji-2026';

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function admin(array $attributes = []): User
    {
        return User::factory()->create(['role' => 'admin', 'email' => 'admin2fa@contoh.test', 'password' => self::PASSWORD] + $attributes);
    }

    private function provider(): AppAuthentication
    {
        return collect(Filament::getMultiFactorAuthenticationProviders())->first(fn ($p) => $p instanceof AppAuthentication);
    }

    private function setUpAction(): TestAction
    {
        return TestAction::make('setUpAppAuthentication')->schemaComponent('app', 'content');
    }

    private function withTwoFactor(): array
    {
        $secret = $this->provider()->generateSecret();
        $codes = $this->provider()->generateRecoveryCodes();
        $admin = $this->admin();
        $admin->saveAppAuthenticationSecret($secret);
        $admin->saveAppAuthenticationRecoveryCodes(array_map(fn ($c) => bcrypt($c), $codes));

        return [$admin->fresh(), $secret, $codes];
    }

    public function test_guests_cannot_reach_two_factor_settings(): void
    {
        // The required set-up route exists only where 2FA is required (not in tests); the profile page hosts the same action.
        $this->get('/admin/profile')->assertRedirect('/admin/login');
    }

    public function test_set_up_page_offers_the_authenticator_app_button_wired_to_the_action(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(SetUpRequiredMultiFactorAuthentication::class)
            ->assertSee('Aplikasi authenticator')->assertSee('Aktifkan')
            ->assertSeeHtml("mountAction('setUpAppAuthentication'");
    }

    public function test_wrong_code_does_not_enable_two_factor(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        Livewire::test(SetUpRequiredMultiFactorAuthentication::class)
            ->mountAction($this->setUpAction())
            ->setActionData(['code' => '000000', 'password' => self::PASSWORD])
            ->callMountedAction()
            ->assertHasActionErrors(['code']);

        $this->assertNull($admin->fresh()->getAppAuthenticationSecret());
    }

    public function test_correct_code_enables_two_factor_with_encrypted_secret_and_recovery_codes(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $page = Livewire::test(SetUpRequiredMultiFactorAuthentication::class)->mountAction($this->setUpAction());
        $secret = decrypt(collect($page->instance()->mountedActions)->last()['arguments']['encrypted'])['secret'];

        $page->setActionData(['code' => $this->provider()->getCurrentCode($admin, $secret), 'password' => self::PASSWORD])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $fresh = $admin->fresh();
        $this->assertSame($secret, $fresh->getAppAuthenticationSecret());
        $this->assertCount(8, $fresh->getAppAuthenticationRecoveryCodes());

        $raw = (array) \DB::table('users')->where('id', $admin->id)->first(['app_authentication_secret', 'app_authentication_recovery_codes']);
        $this->assertStringNotContainsString($secret, $raw['app_authentication_secret'], 'secret is not stored in plain text');
        $this->assertStringNotContainsString($secret, json_encode($fresh->toArray()), 'secret never serialises');
    }

    public function test_login_asks_for_the_code_after_the_password(): void
    {
        [$admin, $secret] = $this->withTwoFactor();

        $login = Livewire::test(Login::class)
            ->fillForm(['email' => $admin->email, 'password' => self::PASSWORD])
            ->call('authenticate');
        $this->assertGuest();

        $login->set('data.multiFactor.app.code', '000000')->call('authenticate')->assertHasErrors();
        $this->assertGuest();

        $login->set('data.multiFactor.app.code', $this->provider()->getCurrentCode($admin, $secret))->call('authenticate')->assertHasNoErrors();
        $this->assertAuthenticatedAs($admin);
    }

    public function test_a_recovery_code_logs_in_once(): void
    {
        [$admin, , $codes] = $this->withTwoFactor();

        Livewire::test(Login::class)
            ->fillForm(['email' => $admin->email, 'password' => self::PASSWORD])->call('authenticate')
            ->set('data.multiFactor.app.useRecoveryCode', true)
            ->set('data.multiFactor.app.recoveryCode', $codes[0])
            ->call('authenticate')->assertHasNoErrors();
        $this->assertAuthenticatedAs($admin);
        $this->assertCount(7, $admin->fresh()->getAppAuthenticationRecoveryCodes(), 'the used code is spent');

        auth()->logout();
        Livewire::test(Login::class)
            ->fillForm(['email' => $admin->email, 'password' => self::PASSWORD])->call('authenticate')
            ->set('data.multiFactor.app.useRecoveryCode', true)
            ->set('data.multiFactor.app.recoveryCode', $codes[0])
            ->call('authenticate')->assertHasErrors();
        $this->assertGuest();
    }

    public function test_wrong_password_and_unknown_account_get_the_same_answer(): void
    {
        $this->withTwoFactor();

        $known = Livewire::test(Login::class)->fillForm(['email' => 'admin2fa@contoh.test', 'password' => 'salah-sekali-123'])->call('authenticate');
        $unknown = Livewire::test(Login::class)->fillForm(['email' => 'tidakada@contoh.test', 'password' => 'salah-sekali-123'])->call('authenticate');

        $this->assertSame($known->errors()->get('data.email'), $unknown->errors()->get('data.email'));
        $this->assertNull($known->get('userUndertakingMultiFactorAuthentication'), 'no 2FA step before a valid password');
        $this->assertGuest();
    }

    public function test_code_guessing_is_rate_limited(): void
    {
        [$admin, $secret] = $this->withTwoFactor();

        $login = Livewire::test(Login::class)->fillForm(['email' => $admin->email, 'password' => self::PASSWORD])->call('authenticate');
        foreach (range(1, 6) as $i) {
            $login->set('data.multiFactor.app.code', '00000'.($i % 10))->call('authenticate');
        }

        // Even the right code is refused while the limiter is hot.
        $login->set('data.multiFactor.app.code', $this->provider()->getCurrentCode($admin, $secret))->call('authenticate');
        $this->assertGuest();

        RateLimiter::clear('livewire-rate-limiter:'.sha1(Login::class.'|authenticate|127.0.0.1'));
    }

    public function test_preflight_flags_missing_admin_assets(): void
    {
        $file = public_path('js/filament/actions/actions.js');
        $moved = is_file($file) && rename($file, $file.'.bak');

        try {
            $this->artisan('kabelota:preflight')->expectsOutputToContain('Aset panel admin (Filament) belum dipasang')->assertFailed();
        } finally {
            if ($moved) {
                rename($file.'.bak', $file);
            }
        }
    }
}
