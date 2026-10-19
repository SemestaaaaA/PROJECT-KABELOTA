<?php

namespace Tests\Feature;

use App\Models\ContactMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function hrd(): User
    {
        return User::where('email', 'hrd@demo.kabelota.test')->firstOrFail();
    }

    public function test_profile_email_defaults_to_the_account_email(): void
    {
        $user = User::factory()->create(['role' => 'talenta', 'email' => 'akun@contoh.id']);

        $this->actingAs($user)->get('/profil')->assertOk()
            ->assertSee('value="akun@contoh.id"', false)
            ->assertSee('boleh beda dengan email login');
    }

    public function test_profile_file_inputs_are_stabilized_on_pick(): void
    {
        $user = User::factory()->create(['role' => 'talenta']);

        $this->actingAs($user)->get('/profil')->assertOk()
            ->assertSee('accept="image/jpeg,image/png,image/webp" data-downscale', false)
            ->assertSee('kbStabilizeFile($event.target)', false)
            ->assertSee('data-step="2"', false)
            ->assertSee('@kb-file-invalid', false);
    }

    public function test_guest_sees_a_locked_contact_form(): void
    {
        $this->get('/kontak')->assertOk()->assertSee('Masuk untuk mengirim pesan')->assertSee('Ke mana pesan ini dikirim?')->assertSee('<fieldset disabled', false);
        $this->post('/kontak', ['topic' => 'Pertanyaan umum', 'message' => 'Halo, mau tanya soal pilot.'])->assertRedirect(route('login'));
    }

    public function test_logged_in_user_sends_contact_message_as_their_account(): void
    {
        $user = User::factory()->create(['role' => 'talenta', 'name' => 'Rahmat Uji', 'email' => 'rahmat@contoh.id']);

        $this->actingAs($user)->get('/kontak')->assertOk()
            ->assertSee('value="Rahmat Uji"', false)->assertSee('value="rahmat@contoh.id"', false)->assertSee('readonly aria-describedby="c-from"', false)
            ->assertSee('Nama dan email diambil dari akun Anda.');

        $this->post('/kontak', [
            'name' => 'Nama Palsu', 'email' => 'palsu@contoh.id', 'topic' => 'Kendala akun', 'message' => 'Saya tidak bisa mengunggah CV.',
        ])->assertRedirect('/kontak');

        $message = ContactMessage::latest('id')->firstOrFail();
        $this->assertSame(['Rahmat Uji', 'rahmat@contoh.id', $user->id], [$message->name, $message->email, $message->user_id]);
    }

    public function test_company_contact_message_uses_company_name(): void
    {
        $hrd = $this->hrd();
        $this->actingAs($hrd)->post('/kontak', ['topic' => 'Kerja sama perusahaan', 'message' => 'Kami ingin kerja sama pilot.'])->assertRedirect('/kontak');

        $this->assertSame($hrd->company->name, ContactMessage::latest('id')->value('name'));
    }

    public function test_nav_shows_the_page_for_the_visitors_role(): void
    {
        $this->get('/lowongan')->assertSee('>Untuk Perusahaan</a>', false)->assertDontSee('>Untuk Talenta</a>', false);

        $talent = User::factory()->create(['role' => 'talenta']);
        $this->actingAs($talent)->get('/lowongan')->assertSee('>Untuk Talenta</a>', false)->assertDontSee('>Untuk Perusahaan</a>', false)
            ->assertSee(url('/untuk-perusahaan'), false); // footer keeps both

        $this->actingAs($this->hrd())->get('/lowongan')->assertSee('>Untuk Perusahaan</a>', false)->assertDontSee('>Untuk Talenta</a>', false);
    }

    public function test_for_talents_page(): void
    {
        $this->get('/untuk-talenta')->assertOk()->assertSee('Profil Anda dicari')->assertSee('Daftar Gratis');
        $this->actingAs(User::factory()->create(['role' => 'talenta']))->get('/untuk-talenta')->assertOk()->assertSee('Lengkapi Profil')->assertDontSee('Daftar Gratis');
    }
}
