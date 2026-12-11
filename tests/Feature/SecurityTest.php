<?php

namespace Tests\Feature;

use App\Models\ContactMessage;
use App\Models\Talent;
use App\Models\User;
use App\Notifications\ContactReceived;
use Filament\Auth\Pages\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_honeypot_blocks_bots_on_contact_and_register(): void
    {
        $contact = ['name' => 'Bot', 'email' => 'bot@spam.test', 'topic' => 'Pertanyaan umum', 'message' => 'Beli obat murah sekarang juga.'];
        $before = ContactMessage::count();

        $this->member()->post('/kontak', $contact + ['kb_trap' => 'http://spam.test'])->assertSessionHasErrors('kb_trap');
        $this->assertSame($before, ContactMessage::count());
        auth()->logout();

        $this->post('/daftar', ['role' => 'talenta', 'name' => 'Bot', 'email' => 'bot@spam.test', 'password' => 'rahasia123', 'consent' => '1', 'kb_trap' => 'x'])
            ->assertSessionHasErrorsIn('register', 'kb_trap');
        $this->assertGuest();
    }

    public function test_hidden_profile_documents_are_private_even_for_verified_companies(): void
    {
        Storage::fake('local');
        $talent = Talent::firstOrFail();
        $talent->update(['cv_path' => UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')->store('documents/cv', 'local')]);
        $hrd = User::where('email', 'hrd@demo.kabelota.test')->firstOrFail();

        $this->actingAs($hrd)->get(route('talents.document', [$talent, 'cv']))->assertOk();

        $talent->update(['is_visible' => false]);
        $this->actingAs($hrd)->get(route('talents.document', [$talent, 'cv']))->assertForbidden();
        $this->actingAs(User::where('role', 'admin')->first())->get(route('talents.document', [$talent, 'cv']))->assertOk();
    }

    public function test_content_security_policy_is_sent(): void
    {
        $csp = $this->get('/')->assertOk()->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        // The admin photo upload (FilePond) resizes images in a Web Worker started from a blob: URL.
        $this->assertStringContainsString("worker-src 'self' blob:", $csp);
    }

    public function test_back_link_never_points_to_another_site(): void
    {
        $this->member();
        $talent = Talent::firstOrFail();

        $this->get(route('talents.show', $talent), ['referer' => 'https://evil.example/phish'])
            ->assertOk()
            ->assertDontSee('evil.example');
    }

    public function test_admin_role_cannot_be_self_assigned_at_registration(): void
    {
        $this->post('/daftar', ['role' => 'admin', 'name' => 'Nakal', 'email' => 'nakal@contoh.id', 'password' => 'rahasia123', 'consent' => '1'])
            ->assertSessionHasErrorsIn('register', 'role');
        $this->assertDatabaseMissing('users', ['email' => 'nakal@contoh.id']);
    }

    public function test_admin_cannot_sign_in_through_the_public_form(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $admin->update(['password' => 'sandi-uji-admin-123']);

        $this->post('/masuk', ['email' => $admin->email, 'password' => 'sandi-uji-admin-123'])
            ->assertSessionHasErrorsIn('login', ['email' => 'Akun admin masuk lewat halaman admin (/admin).']);
        $this->assertGuest();

        // A wrong password still gets the generic message, and the limiter still counts.
        $this->post('/masuk', ['email' => $admin->email, 'password' => 'salah'])->assertSessionHasErrorsIn('login', ['email' => 'Email atau kata sandi salah.']);
        $this->assertGuest();
        foreach (range(1, 5) as $i) {
            $this->post('/masuk', ['email' => $admin->email, 'password' => 'salah']);
        }
        $this->post('/masuk', ['email' => $admin->email, 'password' => 'sandi-uji-admin-123'])->assertSessionHasErrorsIn('login', 'email');
        $this->assertStringContainsString('Terlalu banyak percobaan', session('errors')->getBag('login')->first('email'));
        $this->assertGuest();
    }

    public function test_admin_signs_in_at_the_admin_panel_and_others_cannot_enter_it(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $admin->update(['password' => 'sandi-uji-admin-123']);

        $this->get('/admin/login')->assertOk();
        Livewire::test(Login::class)
            ->fillForm(['email' => $admin->email, 'password' => 'sandi-uji-admin-123'])
            ->call('authenticate')
            ->assertHasNoFormErrors();
        $this->assertAuthenticatedAs($admin);
        $this->get('/admin')->assertOk();

        // Public pages keep working with the admin session (Mode CMS relies on it).
        foreach (['/', '/talenta', '/lowongan', '/kontak', '/akun'] as $url) {
            $this->get($url)->assertOk();
        }

        $talent = User::factory()->create(['role' => 'talenta']);
        $hrd = User::where('email', 'hrd@demo.kabelota.test')->firstOrFail();
        foreach ([$talent, $hrd] as $user) {
            $this->actingAs($user)->get('/admin')->assertForbidden();
        }
    }

    public function test_admin_password_reset_points_to_the_admin_login(): void
    {
        Notification::fake();
        $admin = User::where('role', 'admin')->firstOrFail();
        $token = Password::createToken($admin);

        $this->post('/reset-sandi', ['token' => $token, 'email' => $admin->email, 'password' => 'sandi-admin-baru-123', 'password_confirmation' => 'sandi-admin-baru-123'])
            ->assertRedirect('/admin/login');
        $this->assertGuest();
    }

    public function test_contact_message_is_stored_and_emailed_to_admin(): void
    {
        Notification::fake();
        config(['kabelota.ops_email' => 'ops@contoh.id']);

        $this->actingAs(User::factory()->create(['role' => 'talenta', 'email' => 'rina@contoh.id']))
            ->post('/kontak', ['topic' => 'Pertanyaan umum', 'message' => 'Apakah mahasiswa semester 5 boleh daftar?', 'kb_trap' => ''])
            ->assertRedirect(route('contact'));

        $this->assertDatabaseHas('contact_messages', ['email' => 'rina@contoh.id']);
        Notification::assertSentOnDemand(ContactReceived::class,
            fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'ops@contoh.id');
    }
}
