<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\WarTenderHelpers;
use Tests\TestCase;

/** Tender pages leak no more to guests than /lowongan does: top 3 in limited form, the rest locked, no hidden data in the HTML. */
class GuestTenderPrivacyTest extends TestCase
{
    use RefreshDatabase;
    use WarTenderHelpers;

    protected bool $seed = true;

    private function tenders(): array
    {
        $other = $this->otherHrd()->company;
        $hidden = $this->makeTender($other, [
            'title' => 'Tender Tertua Rahasia Bendungan Besar', 'project_name' => 'Proyek Bendungan Kalukku Rahasia',
            'description' => 'Uraian proyek rahasia untuk anggota saja.', 'location' => 'Mamuju',
            'status' => 'aktif', 'approved_at' => now()->subDays(9), 'closes_at' => today()->addDays(20),
        ]);
        foreach (range(1, 3) as $i) {
            $this->makeTender(null, [
                'title' => "Tender Atas {$i}", 'project_name' => "Proyek Atas {$i}", 'description' => 'Uraian proyek atas khusus anggota.',
                'status' => 'aktif', 'approved_at' => now()->subDays(3 - $i), 'closes_at' => today()->addDays(20),
            ]);
        }

        return [$hidden];
    }

    public function test_guest_tender_list_exposes_nothing_beyond_the_limited_card(): void
    {
        [$hidden] = $this->tenders();
        $positionTitles = collect(self::examplePositions())->pluck('title')->unique();

        $html = $this->get('/tender')->assertOk()->getContent();

        $this->assertSame(3, substr_count($html, 'data-job-full'));
        $this->assertSame(1, substr_count($html, 'data-guest-locked'));
        foreach (['PT Tender Lain', 'Proyek Bendungan Kalukku Rahasia', 'Uraian proyek rahasia', 'Uraian proyek atas', 'Mamuju', 'Persyaratan Kualifikasi', 'application/ld+json', route('tenders.show', $hidden)] as $secret) {
            $this->assertStringNotContainsString($secret, $html, $secret);
        }
        foreach ($positionTitles as $title) {
            $this->assertStringNotContainsString($title, $html, $title);
        }
        $this->assertDoesNotMatchRegularExpression('/Rp\s?\d/', $html);

        // The guest card matches a lowongan card at most: title, company, city, closing date. No project name, headcount or progress.
        foreach (['Proyek Atas', 'tcd-total', 'tcd-groups', 'tcd-progress', 'data-progress', 'tender-pub-project', 'grp-pill', 'dalam 1 posisi', 'Orang terisi'] as $leak) {
            $this->assertStringNotContainsString($leak, $html, $leak);
        }
        $this->assertStringContainsString('Tender Atas 1', $html);
    }

    public function test_guest_cannot_probe_hidden_tender_data_through_filters(): void
    {
        $this->tenders();

        // Project name, position group and SKK field are not shown to guests, so they must not filter the list either.
        $html = $this->get('/tender?q=Kalukku')->assertOk()->getContent();
        $this->assertStringNotContainsString('Tender Tertua Rahasia', $html);
        $this->assertStringContainsString('Belum ada tender yang cocok', $html);

        $unfiltered = substr_count($this->get('/tender')->getContent(), 'data-job-full');
        foreach (['kelompok=pendukung', 'bidang=Ahli+K3+Konstruksi'] as $query) {
            $html = $this->get("/tender?{$query}")->assertOk()->getContent();
            $this->assertSame($unfiltered, substr_count($html, 'data-job-full'), $query);
            $this->assertStringNotContainsString('name="kelompok"', $html);
            $this->assertStringNotContainsString('name="bidang"', $html);
        }
    }

    public function test_guest_tender_detail_is_a_login_popup_not_a_page(): void
    {
        [$hidden] = $this->tenders();

        $response = $this->get(route('tenders.show', $hidden))->assertRedirect(route('tenders.index'))->assertSessionHas('open_auth', 'masuk');
        $this->assertStringNotContainsString('Kalukku', (string) $response->getContent());
        $this->get('/tender/'.$hidden->id.'/posisi/1/lamar')->assertStatus(405);
    }

    public function test_tender_data_is_not_in_the_sitemap_home_or_lowongan_tab(): void
    {
        [$hidden] = $this->tenders();

        $this->assertStringNotContainsString('/tender/', $this->get('/sitemap.xml')->getContent());
        foreach (['/', '/lowongan'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('Tender Tertua Rahasia', $html);
            $this->assertStringNotContainsString('Kalukku', $html);
            $this->assertStringNotContainsString(route('tenders.show', $hidden), $html);
        }
    }

    public function test_signed_in_users_still_get_the_full_tender_pages_and_filters(): void
    {
        [$hidden] = $this->tenders();
        $talent = User::factory()->create(['role' => 'talenta']);

        $html = $this->actingAs($talent)->get('/tender?kelompok=pendukung')->assertOk()->assertSee('name="bidang"', false)->getContent();
        $this->assertStringContainsString('Tender Tertua Rahasia Bendungan Besar', $html);
        $this->actingAs($talent)->get('/tender')->assertOk()->assertSee('tender-pub-project', false)->assertSee('tcd-groups', false);
        $this->actingAs($talent)->get('/tender?q=Kalukku')->assertOk()->assertSee('Tender Tertua Rahasia Bendungan Besar');
        $this->actingAs($talent)->get(route('tenders.show', $hidden))->assertOk()->assertSee('Posisi yang dibuka')->assertSee('Ahli Geoteknik')->assertSee('Uraian proyek rahasia');
        $this->actingAs($this->hrd())->get(route('tenders.show', $hidden))->assertOk();
    }
}
