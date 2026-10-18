<?php

namespace Tests\Feature;

use App\Models\Tender;
use App\Support\TenderPositions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\WarTenderHelpers;
use Tests\TestCase;

/**
 * Tender form dropdowns with "Lainnya (isi sendiri)": Posisi, Pendidikan, Bidang SKK and Pengalaman post a known
 * option, or the OTHER marker plus a free text in {field}_other. Any other select value is refused.
 */
class WarTenderFormChoicesTest extends TestCase
{
    use RefreshDatabase;
    use WarTenderHelpers;

    protected bool $seed = true;

    private const OTHER = TenderPositions::OTHER;

    /** One raw form row (already in the posted shape, not converted by the helper). */
    private function postRow(array $row)
    {
        return $this->actingAs($this->hrd())->post(route('company.tenders.store'), $this->tenderPayload([
            'positions' => [$row + ['group' => 'ahli', 'quota' => 1]],
        ], raw: true));
    }

    private function stored(): array
    {
        return Tender::sole()->positions->first()->only(TenderPositions::FIELDS);
    }

    public function test_known_options_are_stored_as_their_text(): void
    {
        $this->postRow([
            'title' => 'Tim Leader MK', 'education' => 'S1 Teknik Sipil', 'skk_level' => '8',
            'skk_field' => 'Ahli Manajemen Konstruksi', 'experience_years' => '10',
        ])->assertSessionHasNoErrors();

        $this->assertSame([
            'group' => 'ahli', 'title' => 'Tim Leader MK', 'education' => 'S1 Teknik Sipil', 'skk_field' => 'Ahli Manajemen Konstruksi',
            'skk_level' => 8, 'experience_years' => 10, 'quota' => 1,
        ], $this->stored());
    }

    public function test_custom_values_are_stored_as_typed(): void
    {
        $this->postRow([
            'title' => self::OTHER, 'title_other' => '  Ahli Lanskap  ',
            'education' => self::OTHER, 'education_other' => 'S1 Arsitektur Lanskap',
            'skk_level' => '7', 'skk_field' => self::OTHER, 'skk_field_other' => 'Ahli Teknik Lanskap',
            'experience_years' => self::OTHER, 'experience_years_other' => '4',
        ])->assertSessionHasNoErrors();

        $this->assertSame(['Ahli Lanskap', 'S1 Arsitektur Lanskap', 'Ahli Teknik Lanskap', 7, 4], array_values(collect($this->stored())->only(['title', 'education', 'skk_field', 'skk_level', 'experience_years'])->all()));
    }

    public function test_the_other_text_is_ignored_when_a_known_option_is_chosen(): void
    {
        $this->postRow(['title' => 'Drafter', 'title_other' => 'Bukan ini', 'experience_years' => '', 'experience_years_other' => '9'])->assertSessionHasNoErrors();

        $this->assertSame(['Drafter', null], [$this->stored()['title'], $this->stored()['experience_years']]);
    }

    public function test_empty_custom_text_is_refused(): void
    {
        $this->postRow(['title' => self::OTHER])->assertSessionHasErrors('positions.0.title_other');
        $this->postRow(['title' => self::OTHER, 'title_other' => "   \t "])->assertSessionHasErrors('positions.0.title_other');
        // Only control and invisible characters: empty after cleaning.
        $this->postRow(['title' => self::OTHER, 'title_other' => "\u{200B}\u{0007}"])->assertSessionHasErrors('positions.0.title_other');
        $this->postRow(['title' => 'Drafter', 'education' => self::OTHER, 'education_other' => ''])->assertSessionHasErrors('positions.0.education_other');
        $this->postRow(['title' => 'Drafter', 'skk_level' => '7', 'skk_field' => self::OTHER])->assertSessionHasErrors('positions.0.skk_field_other');
        $this->postRow(['title' => 'Drafter', 'experience_years' => self::OTHER])->assertSessionHasErrors('positions.0.experience_years_other');
        $this->postRow(['title' => 'Drafter', 'experience_years' => self::OTHER, 'experience_years_other' => '41'])->assertSessionHasErrors('positions.0.experience_years_other');
        $this->postRow(['title' => 'Drafter', 'experience_years' => self::OTHER, 'experience_years_other' => 'lima'])->assertSessionHasErrors('positions.0.experience_years_other');
        $this->postRow(['title' => self::OTHER, 'title_other' => str_repeat('x', 141)])->assertSessionHasErrors('positions.0.title_other');
        $this->postRow(['title' => self::OTHER, 'title_other' => ['x']])->assertSessionHasErrors('positions.0.title_other');

        $this->assertSame(0, Tender::count());
    }

    public function test_a_tampered_select_value_is_refused_not_taken_as_free_text(): void
    {
        $this->postRow(['title' => 'Direktur Utama'])->assertSessionHasErrors('positions.0.title');
        $this->postRow(['title' => 'Drafter', 'education' => 'S3 Teknik Sipil'])->assertSessionHasErrors('positions.0.education');
        $this->postRow(['title' => 'Drafter', 'skk_level' => '7', 'skk_field' => 'Ahli Teknik Bulan'])->assertSessionHasErrors('positions.0.skk_field');
        $this->postRow(['title' => 'Drafter', 'experience_years' => '4'])->assertSessionHasErrors('positions.0.experience_years');
        $this->postRow(['title' => 'tim leader mk'])->assertSessionHasErrors('positions.0.title');
        $this->postRow(['title' => ['Drafter']])->assertSessionHasErrors('positions.0.title');

        $this->assertSame(0, Tender::count());
    }

    public function test_control_characters_are_stripped_and_output_is_escaped(): void
    {
        $this->postRow(['title' => self::OTHER, 'title_other' => "Ahli\u{0007} Lanskap\u{200B}\nUtama"])->assertSessionHasNoErrors();
        $this->assertSame('Ahli Lanskap Utama', $this->stored()['title']);

        Tender::query()->delete();
        $xss = '<script>alert(1)</script>';
        $this->postRow(['title' => self::OTHER, 'title_other' => $xss, 'education' => self::OTHER, 'education_other' => '<img src=x onerror=alert(2)>'])->assertSessionHasNoErrors();
        $tender = Tender::sole();
        $this->assertSame($xss, $tender->positions->first()->title);

        $this->get(route('company.tenders.show', $tender))->assertOk()
            ->assertDontSee($xss, false)->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<img src=x onerror=alert(2)>', false);
        $this->get(route('company.tenders.edit', $tender))->assertOk()->assertDontSee($xss, false)->assertDontSee('<img src=x', false);
    }

    public function test_non_skk_bidang_means_no_skk_requirement(): void
    {
        $this->postRow(['title' => 'Drafter', 'skk_level' => '7', 'skk_field' => 'Non SKK'])->assertSessionHasNoErrors();

        $this->assertSame([null, null], [$this->stored()['skk_field'], $this->stored()['skk_level']]);
    }

    public function test_stored_rows_reopen_with_the_right_select_state(): void
    {
        $this->assertEquals(
            ['title' => 'Tim Leader MK', 'title_other' => '', 'education' => 'S1 Teknik Sipil', 'education_other' => '', 'skk_field' => 'Ahli Manajemen Konstruksi', 'skk_field_other' => '', 'experience_years' => '10', 'experience_years_other' => ''],
            collect(TenderPositions::toForm(['group' => 'ahli', 'title' => 'Tim Leader MK', 'education' => 'S1 Teknik Sipil', 'skk_field' => 'Ahli Manajemen Konstruksi', 'skk_level' => 8, 'experience_years' => 10, 'quota' => 1]))
                ->only(['title', 'title_other', 'education', 'education_other', 'skk_field', 'skk_field_other', 'experience_years', 'experience_years_other'])->all(),
        );
        $this->assertEquals(
            ['title' => self::OTHER, 'title_other' => 'Ahli Lanskap', 'education' => '', 'education_other' => '', 'skk_field' => self::OTHER, 'skk_field_other' => 'Ahli Teknik Lanskap', 'experience_years' => self::OTHER, 'experience_years_other' => '4', 'skk_level' => '7'],
            collect(TenderPositions::toForm(['group' => 'ahli', 'title' => 'Ahli Lanskap', 'education' => null, 'skk_field' => 'Ahli Teknik Lanskap', 'skk_level' => 7, 'experience_years' => 4, 'quota' => 1]))
                ->only(['title', 'title_other', 'education', 'education_other', 'skk_field', 'skk_field_other', 'experience_years', 'experience_years_other', 'skk_level'])->all(),
        );
        // A stored Non SKK row shows Non SKK as bidang.
        $this->assertSame('Non SKK', TenderPositions::toForm(['group' => 'ahli', 'title' => 'Drafter', 'skk_level' => null, 'skk_field' => null])['skk_field']);
    }

    public function test_editing_round_trip_keeps_known_and_custom_values(): void
    {
        $rows = self::examplePositions();
        $rows[0]['title'] = 'Ahli Lanskap'; // custom
        $rows[1]['title'] = 'Ahli Arsitek Bangunan Gedung'; // known
        $tender = $this->makeTender(positions: $rows);
        $before = $tender->positions->map->only(TenderPositions::FIELDS)->all();

        $this->actingAs($this->hrd())->get(route('company.tenders.edit', $tender))->assertOk()
            ->assertSee('Ahli Lanskap')->assertSee('Lainnya (isi sendiri)');

        // Post back exactly what the form opens with.
        $form = $tender->positions->map(fn ($p) => TenderPositions::toForm($p->only(TenderPositions::FIELDS)))->all();
        $this->put(route('company.tenders.update', $tender), $this->tenderPayload(['positions' => $form], raw: true))->assertSessionHasNoErrors();

        $this->assertSame($before, $tender->fresh()->positions->map->only(TenderPositions::FIELDS)->all());
    }

    public function test_options_come_from_config(): void
    {
        $this->actingAs($this->hrd())->get(route('company.tenders.create'))->assertOk()
            ->assertSee('Quality Engineer (Ahli Bahan Bangunan/Konstruksi)')->assertSee('STM/SMK/SMA')
            ->assertSee('Ahli Teknik Mekanikal/Plumbing/Tenaga Listrik')->assertSee('Lainnya (isi sendiri)');

        $this->postRow(['title' => 'Juru Gambar Lanskap'])->assertSessionHasErrors('positions.0.title');

        config(['kabelota.tender_options.positions' => [...config('kabelota.tender_options.positions'), 'Juru Gambar Lanskap']]);
        $this->actingAs($this->hrd())->get(route('company.tenders.create'))->assertSee('Juru Gambar Lanskap');
        $this->postRow(['title' => 'Juru Gambar Lanskap'])->assertSessionHasNoErrors();
        $this->assertSame('Juru Gambar Lanskap', $this->stored()['title']);
    }
}
