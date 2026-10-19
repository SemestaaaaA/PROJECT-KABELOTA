<?php

namespace Tests\Feature;

use App\Models\Talent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Kartu talenta di /talenta: status SKK selalu tampil untuk alumni, tamu tidak pernah melihat data tersembunyi. */
class TalentCardTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_alumni_without_skk_shows_belum_diverifikasi(): void
    {
        $talent = Talent::where('is_visible', true)->get()->first(fn (Talent $t) => $t->isAlumni());
        $talent->certifications()->delete();
        $talent->update(['skk_verified_at' => null]);

        $html = $this->actingAs(User::factory()->create(['role' => 'talenta']))
            ->get('/talenta?q='.urlencode($talent->name))->assertOk()->getContent();

        $this->assertStringContainsString('Belum diverifikasi', $html);
        $this->assertStringContainsString('class="avr', $html);
    }

    public function test_guest_card_hides_skk_and_photo(): void
    {
        $this->get('/talenta')->assertOk()
            ->assertSee('data-guest-talent', false)
            ->assertDontSee('Belum diverifikasi')
            ->assertDontSee('class="avr', false);
    }
}
