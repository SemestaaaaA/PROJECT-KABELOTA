<?php

namespace Tests\Feature;

use App\Models\Certification;
use App\Models\TalentEducation;
use App\Models\User;
use App\Support\TalentComparison;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\AddonHelpers;
use Tests\TestCase;

/** Bandingkan talenta as separate cards with a VS badge between them and the best value per row marked (compare_talents add-on). */
class CompareVsTest extends TestCase
{
    use AddonHelpers, RefreshDatabase;

    protected bool $seed = true;

    private function pair(): array
    {
        $a = $this->visibleTalent(['name' => 'Kandidat Satu', 'experience_since' => now()->year - 8, 'availability' => 'tersedia', 'skills' => ['AutoCAD', 'SAP2000'], 'city' => 'Palu']);
        $b = $this->visibleTalent(['name' => 'Kandidat Dua', 'experience_since' => now()->year - 3, 'availability' => 'terikat_kontrak', 'skills' => ['AutoCAD'], 'city' => 'Donggala']);
        TalentEducation::create(['talent_id' => $a->id, 'level' => 'S2', 'major' => 'Teknik Sipil', 'graduation_year' => 2018]);
        TalentEducation::create(['talent_id' => $b->id, 'level' => 'S1', 'major' => 'Teknik Sipil', 'graduation_year' => 2020]);
        foreach ([[$a, 8], [$b, 7]] as [$t, $level]) {
            Certification::create(['talent_id' => $t->id, 'jabatan_kerja' => 'Ahli Teknik Jalan', 'jenjang' => $level, 'issued_at' => today()->subYear(), 'expires_at' => today()->addYears(3)]);
        }

        return [$a, $b];
    }

    public function test_cards_are_separate_with_a_vs_badge_between_them(): void
    {
        [$a, $b] = $this->pair();
        $c = $this->visibleTalent(['name' => 'Kandidat Tiga']);
        $this->actingAs($this->hrd());

        $two = $this->get(route('company.compare', ['ids' => [$a->id, $b->id]]))->assertOk()->getContent();
        $this->assertSame(2, substr_count($two, 'class="vs-card"'));
        $this->assertSame(1, substr_count($two, 'class="vs-badge"'));
        $this->assertLessThan(strpos($two, 'Kandidat Dua'), strpos($two, 'class="vs-badge"'));

        $three = $this->get(route('company.compare', ['ids' => [$a->id, $b->id, $c->id]]))->assertOk()->getContent();
        $this->assertSame(3, substr_count($three, 'class="vs-card"'));
        $this->assertSame(2, substr_count($three, 'class="vs-badge"'));
        $this->assertStringNotContainsString('<table', $three);
    }

    public function test_best_value_is_marked_by_colour_and_text(): void
    {
        [$a, $b] = $this->pair();
        $this->actingAs($this->hrd());

        $html = $this->get(route('company.compare', ['ids' => [$a->id, $b->id]]))->assertOk()
            ->assertSee('Pendidikan tertinggi')->assertSee('Jenjang SKK')->getContent();
        // Kandidat Satu wins education, SKK level, experience, availability and skills: marked with text, not colour alone.
        $this->assertGreaterThanOrEqual(5, substr_count($html, 'data-best'));
        $this->assertGreaterThanOrEqual(5, substr_count($html, 'Terbaik'));
        $this->assertStringContainsString('ph-check-circle', $html);
        $this->assertStringContainsString('avr', $html); // round photo / ring component

        $best = TalentComparison::best(collect([$a->load(['educations', 'primaryCertification']), $b->load(['educations', 'primaryCertification'])]), true);
        $this->assertSame([$a->id], $best['pendidikan']);
        $this->assertSame([$a->id], $best['pengalaman']);
        $this->assertSame([$a->id], $best['ketersediaan']);
    }

    public function test_equal_values_are_not_marked_and_city_is_never_scored(): void
    {
        $a = $this->visibleTalent(['experience_since' => now()->year - 4, 'availability' => 'tersedia', 'skills' => ['AutoCAD'], 'city' => 'Palu']);
        $b = $this->visibleTalent(['experience_since' => now()->year - 4, 'availability' => 'tersedia', 'skills' => ['AutoCAD'], 'city' => 'Poso']);

        $best = TalentComparison::best(collect([$a->load(['educations', 'primaryCertification']), $b->load(['educations', 'primaryCertification'])]), true);

        $this->assertSame(['pendidikan' => [], 'jenjang' => [], 'skk' => [], 'pengalaman' => [], 'ketersediaan' => [], 'keahlian' => []], $best);
        $this->assertArrayNotHasKey('domisili', $best);
    }

    public function test_tayang_badge_shows_only_for_a_listed_talent(): void
    {
        [$a, $b] = $this->pair();
        $this->actingAs($this->hrd());

        $this->get(route('company.compare', ['ids' => [$a->id, $b->id]]))->assertOk()->assertDontSee('data-listed', false);
        $a->listings()->create(['starts_at' => now()->subDay(), 'ends_at' => now()->addWeek()]);
        $html = $this->get(route('company.compare', ['ids' => [$a->id, $b->id]]))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'data-listed'));
    }

    public function test_guest_and_talent_never_see_the_comparison(): void
    {
        [$a, $b] = $this->pair();
        $ids = ['ids' => [$a->id, $b->id]];

        $this->get(route('company.compare', $ids))->assertRedirect();
        $this->get('/talenta')->assertOk()->assertDontSee('vs-board', false)->assertDontSee('compare-form', false);
        $this->actingAs(User::factory()->create(['role' => 'talenta']))->get(route('company.compare', $ids))->assertRedirect(route('home'));
    }

    public function test_compare_is_absent_without_the_addon(): void
    {
        [$a, $b] = $this->pair();
        $this->addons([]);
        $this->actingAs($this->hrd())->get(route('company.compare', ['ids' => [$a->id, $b->id]]))->assertNotFound();
    }
}
