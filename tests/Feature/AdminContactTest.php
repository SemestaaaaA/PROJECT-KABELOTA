<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class AdminContactTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_admin_email_and_whatsapp_defaults(): void
    {
        $this->assertSame('kabelotaprojects@gmail.com', config('kabelota.admin_email'));
        $this->assertSame('kabelotaprojects@gmail.com', config('kabelota.ops_email'));
        $this->assertSame('kabelota.treasure@gmail.com', config('kabelota.contact.email'));
        $this->assertSame('kabelotaprojects@gmail.com', config('backup.notifications.mail.to'));
        $this->assertSame('kabelota.treasure@gmail.com', config('mail.from.address'));
        $this->assertSame('0895-4024-50029', config('kabelota.contact.whatsapp'));
        $this->assertSame('https://wa.me/62895402450029', config('kabelota.contact.whatsapp_url'));
    }

    public function test_contact_page_and_footer_show_admin_email_and_whatsapp(): void
    {
        $this->member();
        $this->get('/kontak')->assertOk()
            ->assertSee('href="mailto:kabelota.treasure@gmail.com"', false)
            ->assertSee('href="https://wa.me/62895402450029"', false)
            ->assertSee('0895-4024-50029')
            ->assertDontSee('(placeholder)');

        // Footer on every page.
        $this->get('/')->assertOk()
            ->assertSee('href="mailto:kabelota.treasure@gmail.com"', false)
            ->assertSee('href="https://wa.me/62895402450029"', false)
            ->assertDontSee('Unsplash');
    }

    private function admin(): User
    {
        return User::where('role', 'admin')->firstOrFail();
    }

    public function test_admin_email_command_moves_the_admin_and_prints_a_generated_password_once(): void
    {
        Log::spy();
        $admin = $this->admin();
        $admin->forceFill(['email_verified_at' => null])->save();

        $this->artisan('kabelota:admin-email', ['email' => 'kabelotaprojects@gmail.com'])
            ->expectsOutputToContain('kabelotaprojects@gmail.com')
            ->expectsOutputToContain('ditampilkan sekali')
            ->assertSuccessful();

        $admin->refresh();
        $this->assertSame('kabelotaprojects@gmail.com', $admin->email);
        $this->assertNotNull($admin->email_verified_at);
        $this->assertSame(1, User::where('role', 'admin')->count());

        // Nothing about the change, including the generated password, goes to the log.
        foreach (['debug', 'info', 'notice', 'warning', 'error', 'log'] as $level) {
            Log::shouldNotHaveReceived($level);
        }
    }

    public function test_admin_email_command_uses_the_given_password(): void
    {
        $admin = $this->admin();

        $this->artisan('kabelota:admin-email', ['email' => 'admin-baru@contoh.id', '--password' => 'sandi-yang-cukup-panjang'])
            ->doesntExpectOutputToContain('sandi-yang-cukup-panjang')
            ->assertSuccessful();

        $admin->refresh();
        $this->assertSame('admin-baru@contoh.id', $admin->email);
        $this->assertTrue(Hash::check('sandi-yang-cukup-panjang', $admin->password));
    }

    public function test_admin_email_command_trims_and_lowercases_the_email(): void
    {
        $admin = $this->admin();

        $this->artisan('kabelota:admin-email', ['email' => '  Admin-Baru@Contoh.ID '])->assertSuccessful();

        $this->assertSame('admin-baru@contoh.id', $admin->fresh()->email);
    }

    public function test_admin_email_command_generates_a_strong_password(): void
    {
        $admin = $this->admin();

        $this->assertSame(0, Artisan::call('kabelota:admin-email', ['email' => 'admin-baru@contoh.id']));
        $output = Artisan::output();
        $this->assertSame(1, preg_match('/pengelola sandi:\s*\n\s*(\S{16})\s*$/', $output, $m), $output);

        $this->assertTrue(Hash::check($m[1], $admin->fresh()->password));
        $this->assertMatchesRegularExpression('/[a-zA-Z]/', $m[1]);
        $this->assertMatchesRegularExpression('/[0-9]/', $m[1]);
    }

    public function test_admin_email_command_refuses_bad_input(): void
    {
        $admin = $this->admin();
        $hash = $admin->password;
        $hrd = User::where('email', 'hrd@demo.kabelota.test')->firstOrFail();

        $this->artisan('kabelota:admin-email', ['email' => 'bukan-email'])->assertFailed();
        $this->artisan('kabelota:admin-email', ['email' => $hrd->email])->expectsOutputToContain('sudah dipakai')->assertFailed();
        $this->artisan('kabelota:admin-email', ['email' => ' '.strtoupper($hrd->email).' '])->expectsOutputToContain('sudah dipakai')->assertFailed();
        $this->artisan('kabelota:admin-email', ['email' => 'admin-baru@contoh.id', '--password' => 'pendek'])->expectsOutputToContain('12')->assertFailed();
        $this->artisan('kabelota:admin-email', ['email' => 'admin-baru@contoh.id', '--user' => $hrd->id])->assertFailed();

        $this->assertSame($hash, $admin->fresh()->password);
        $this->assertSame('admin@kabelota.test', $admin->fresh()->email);
    }

    public function test_admin_email_command_needs_user_option_when_there_are_several_admins(): void
    {
        $second = User::factory()->create(['role' => 'admin', 'email' => 'admin-dua@contoh.id']);

        $this->artisan('kabelota:admin-email', ['email' => 'admin-baru@contoh.id'])->expectsOutputToContain('--user')->assertFailed();

        $this->artisan('kabelota:admin-email', ['email' => 'admin-baru@contoh.id', '--user' => $second->id, '--password' => 'sandi-yang-cukup-panjang'])->assertSuccessful();
        $this->assertSame('admin-baru@contoh.id', $second->fresh()->email);
        $this->assertSame('admin@kabelota.test', $this->admin()->where('id', '!=', $second->id)->value('email'));
    }
}
