<?php

namespace Tests\Feature;

use App\Enums\Availability;
use App\Models\Talent;
use App\Models\User;
use App\Support\AvatarRing;
use App\Support\ProfilePdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Profil bagian 2: round photo with the optional ring badge, the quick availability switch, and the profile PDF. */
class Profile2RingPdfTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{User, Talent} */
    private function talent(array $attrs = []): array
    {
        $user = User::factory()->create(['role' => 'talenta']);
        $talent = Talent::factory()->create($attrs + [
            'user_id' => $user->id, 'is_visible' => true, 'show_ring' => true, 'availability' => Availability::Tersedia, 'hmts_status' => 'pasif',
            'phone' => '081299990000', 'email' => 'rahasia@contoh.id',
        ]);

        return [$user, $talent];
    }

    private function addSkk(Talent $talent, bool $verified): void
    {
        $talent->certifications()->create([
            'jabatan_kerja' => 'Ahli Teknik Jalan', 'jenjang' => 7,
            'barcode_path' => 'skk-barcodes/x.bin', 'barcode_mime' => 'image/png',
            'issued_at' => now()->subYear(), 'expires_at' => now()->addYears(2),
        ]);
        $talent->update(['skk_verified_at' => $verified ? now() : null]);
    }

    public function test_ring_variant_per_type(): void
    {
        [, $student] = $this->talent(['type' => 'mahasiswa', 'semester' => 6, 'graduation_year' => null]);
        [, $hmts] = $this->talent(['hmts_status' => 'biasa']);
        [, $open] = $this->talent();

        $this->assertSame('intern', $student->ringVariant());
        $this->assertSame('#INTERNREADY', AvatarRing::for($student)['text']);
        $this->assertSame('hmts', $hmts->ringVariant());
        $this->assertSame(['#OPENTOWORK', '#F5B800'], [AvatarRing::for($hmts)['text'], AvatarRing::for($hmts)['from']]);
        $this->assertSame('open', $open->ringVariant());
        $this->assertSame('#8EDB9B', AvatarRing::for($open)['from']);

        $viewer = User::factory()->create(['role' => 'perusahaan']);
        $this->actingAs($viewer)->get(route('talents.show', $student))->assertOk()->assertSee('data-ring="intern"', false)->assertSee('#INTERNREADY')
            ->assertSee('aria-label="'.AvatarRing::VARIANTS['intern']['label'].'"', false);
        $this->actingAs($viewer)->get(route('talents.show', $hmts))->assertOk()->assertSee('data-ring="hmts"', false);
        // Searched by name: on a seeded database the talent may not be on page 1.
        $this->actingAs($viewer)->get('/talenta?q='.urlencode($open->name))->assertOk()->assertSee('data-ring="open"', false);
    }

    public function test_student_ring_ignores_leftover_skk_rows(): void
    {
        // Students do not file SKK; rows left from an earlier alumni draft must not hide #INTERNREADY (the form preview shows it).
        [, $talent] = $this->talent(['type' => 'mahasiswa']);
        $this->addSkk($talent, verified: false);

        $this->assertTrue($talent->fresh()->showsRing());
        $this->assertSame('intern', $talent->fresh()->ringVariant());
    }

    public function test_ring_svg_is_tilted_and_fades_for_every_variant(): void
    {
        foreach (array_keys(AvatarRing::VARIANTS) as $variant) {
            $html = Blade::render('<x-ring-svg variant="'.$variant.'" />');
            $this->assertStringContainsString('rotate(36 50 50)', $html, $variant);
            $this->assertMatchesRegularExpression('/stop-opacity="1"\/>.*stop-opacity="0"\/>/s', $html, $variant);
            $this->assertStringContainsString('startOffset="38%"', $html, $variant);
        }
    }

    public function test_ring_conditions(): void
    {
        [, $talent] = $this->talent(['show_ring' => false]);
        $this->assertFalse($talent->showsRing());
        $talent->update(['show_ring' => true]);
        $this->assertTrue($talent->showsRing()); // no SKK: not held to the verification rule
        $this->assertTrue($talent->hasVerifiedOrNoSkk());

        $talent->update(['availability' => Availability::TerikatKontrak]);
        $this->assertFalse($talent->fresh()->showsRing());
        $talent->update(['availability' => Availability::Tersedia]);

        $this->addSkk($talent, false);
        $fresh = $talent->fresh();
        $this->assertFalse($fresh->hasVerifiedOrNoSkk());
        $this->assertFalse($fresh->showsRing());
        $this->actingAs(User::factory()->create(['role' => 'perusahaan']))->get(route('talents.show', $fresh))->assertOk()->assertDontSee('data-ring=', false)
            ->assertSee('Belum diverifikasi');

        $talent->update(['skk_verified_at' => now()]);
        $this->assertTrue($talent->fresh()->showsRing());
        $this->assertTrue($talent->fresh()->load('primaryCertification')->hasVerifiedOrNoSkk());

        // Guests never get the photo, so never the ring.
        auth()->logout();
        $this->get('/talenta')->assertOk()->assertDontSee('data-ring=', false);
    }

    public function test_profile_builder_saves_the_ring_toggle_default_off(): void
    {
        $user = User::factory()->create(['role' => 'talenta']);
        $payload = [
            'type' => 'alumni', 'name' => 'Sari Cincin', 'phone' => '0812', 'email' => 'sari@contoh.id', 'city' => 'Palu', 'concentration' => 'Struktur',
            'experience_since' => 2018, 'availability' => 'tersedia', 'preferred_locations' => ['Palu'], 'consent' => '1',
            'educations' => [['level' => 'S1', 'major' => 'Teknik Sipil', 'graduation_year' => 2018]],
        ];
        $this->actingAs($user)->post('/profil', $payload)->assertSessionHasNoErrors();
        $this->assertFalse(Talent::where('user_id', $user->id)->value('show_ring'));
        $this->actingAs($user)->post('/profil', $payload + ['show_ring' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue((bool) Talent::where('user_id', $user->id)->value('show_ring'));
        $this->actingAs($user)->post('/profil', $payload + ['show_ring' => 'ya'])->assertSessionHasErrors('show_ring');
        $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertSee('Tampilkan lencana cincin di foto')->assertSee('ring: true', false);
    }

    public function test_availability_switch_saves_with_toast_and_blocks_offers(): void
    {
        [$user, $talent] = $this->talent();
        $this->assertContains('throttle:30,1,availability', Route::getRoutes()->getByName('profile.availability')->gatherMiddleware());

        $this->actingAs($user)->get(route('talents.show', $talent))->assertOk()->assertSee(route('profile.availability'), false)->assertSee('Terikat kontrak');
        $this->actingAs($user)->get(route('talent.dashboard'))->assertOk()->assertSee(route('profile.availability'), false);

        $this->actingAs($user)->from(route('talent.dashboard'))->post(route('profile.availability'), ['availability' => 'terikat_kontrak'])
            ->assertRedirect(route('talent.dashboard'))->assertSessionHas('toast', 'Ketersediaan diubah ke Terikat kontrak.');
        $this->assertSame(Availability::TerikatKontrak, $talent->fresh()->availability);
        $this->assertFalse($talent->fresh()->showsRing());

        $this->actingAs($user)->post(route('profile.availability'), ['availability' => 'libur'])->assertSessionHasErrors('availability');
        $this->assertSame(Availability::TerikatKontrak, $talent->fresh()->availability);

        // Business rule unchanged: no new offers while not available.
        $this->assertFalse($talent->fresh()->availability->acceptsOffers());

        $company = User::factory()->create(['role' => 'perusahaan']);
        $this->actingAs($company)->post(route('profile.availability'), ['availability' => 'tersedia'])->assertRedirect();
        $this->assertSame(Availability::TerikatKontrak, $talent->fresh()->availability);
        auth()->logout();
        $this->post(route('profile.availability'), ['availability' => 'tersedia'])->assertRedirect(route('login'));
    }

    public function test_pdf_is_owner_only_private_and_has_no_contact_data(): void
    {
        [$user, $talent] = $this->talent(['linkedin_url' => 'https://www.linkedin.com/in/sari']);
        $this->addSkk($talent, true);
        $talent->projects()->create(['name' => 'Jalan Tawaeli', 'position' => 'Site Engineer', 'location' => 'Palu', 'year_start' => 2021, 'client' => '', 'contractor' => '-']);
        $talent->educations()->create(['level' => 'D4', 'major' => 'Teknik Sipil', 'graduation_year' => 2018, 'sort_order' => 0]);
        $talent->load(['certifications', 'projects', 'educations']);

        $html = ProfilePdf::html($talent);
        foreach ([$talent->name, 'Riwayat pekerjaan', 'Posisi/jabatan: Site Engineer', 'D4 Teknik Sipil', 'Ahli Teknik Jalan', 'SKK Terverifikasi', '#OPENTOWORK', 'data:image/png;base64,', 'https://www.linkedin.com/in/sari', 'Tersedia'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        foreach (['081299990000', 'rahasia@contoh.id', 'Nomor registrasi', 'skk-barcode', 'barcode', 'cv_path', 'transkrip.pdf'] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
        $this->assertStringContainsString(AvatarRing::VARIANTS['open']['label'], $html);

        $res = $this->actingAs($user)->get(route('profile.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $res->getContent());
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $res->headers->get('Cache-Control'));
        $this->actingAs($user)->get(route('talents.show', $talent))->assertSee('Unduh profil PDF')->assertSee(route('profile.pdf'), false);

        // Nobody else: other talents without a profile get a 404, companies and guests are turned away.
        $this->actingAs(User::factory()->create(['role' => 'talenta']))->get(route('profile.pdf'))->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'perusahaan']))->get(route('profile.pdf'))->assertRedirect();
        $this->actingAs(User::factory()->create(['role' => 'perusahaan']))->get(route('talents.show', $talent))->assertDontSee(route('profile.pdf'), false);
        auth()->logout();
        $this->get(route('profile.pdf'))->assertRedirect(route('login'));
    }

    public function test_round_photo_png_without_ring_and_pages_without_lazy_loading(): void
    {
        [$user, $talent] = $this->talent(['show_ring' => false]);
        $png = base64_decode(substr(AvatarRing::pngDataUri($talent, 120), strlen('data:image/png;base64,')));
        $img = imagecreatefromstring($png);
        $this->assertSame(120, imagesx($img));
        // Corners are transparent (round), the centre is not.
        $this->assertSame(127, (imagecolorat($img, 1, 1) >> 24) & 0x7F);
        $this->assertSame(0, (imagecolorat($img, 60, 60) >> 24) & 0x7F);

        $talent->update(['show_ring' => true]);
        $this->addSkk($talent, true);
        Model::preventLazyLoading();
        try {
            $this->actingAs($user)->get(route('talents.show', $talent))->assertOk()->assertSee('data-ring="open"', false);
            $this->actingAs($user)->get(route('talent.dashboard'))->assertOk()->assertSee('data-ring="open"', false);
            $this->actingAs($user)->get(route('profile.edit'))->assertOk();
            $this->actingAs($user)->get(route('profile.pdf'))->assertOk();
            $this->actingAs(User::factory()->create(['role' => 'perusahaan']))->get('/talenta?q='.urlencode($talent->name))->assertOk()->assertSee('data-ring="open"', false);
        } finally {
            Model::preventLazyLoading(false);
        }
    }
}
