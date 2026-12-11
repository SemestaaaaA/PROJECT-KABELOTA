<?php

namespace Tests\Feature;

use App\Models\JobPosting;
use App\Models\Talent;
use App\Models\TalentEducation;
use App\Models\User;
use App\Support\ProfileChoices;
use App\Support\TenderFit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** "Lainnya (isi sendiri)" in the profile, riwayat pendidikan, and the Pendidikan fit of Tender Proyek. */
class ProfileEducationTest extends TestCase
{
    use RefreshDatabase;

    private const OTHER = ProfileChoices::OTHER;

    private function payload(array $extra = []): array
    {
        return $extra + [
            'type' => 'alumni', 'name' => 'Sari Uji, S.T.', 'phone' => '081200000001', 'email' => 'sari@contoh.id', 'city' => 'Palu',
            'concentration' => 'Struktur', 'experience_since' => 2018, 'availability' => 'tersedia', 'preferred_locations' => ['Palu'], 'consent' => '1',
            'educations' => [['level' => 'S1', 'major' => 'Teknik Sipil', 'institution' => 'Universitas Tadulako', 'graduation_year' => 2018]],
        ];
    }

    private function user(): User
    {
        return User::factory()->create(['role' => 'talenta']);
    }

    private function save(User $user, array $extra = [])
    {
        return $this->actingAs($user)->post('/profil', $this->payload($extra));
    }

    private function talentOf(User $user): Talent
    {
        return Talent::where('user_id', $user->id)->with(['educations', 'certifications'])->firstOrFail();
    }

    // ---- Lainnya (isi sendiri) ----

    public function test_typed_in_concentration_jabatan_and_skills_round_trip_and_show_publicly(): void
    {
        $this->member();
        $user = $this->user();
        $this->save($user, [
            'concentration' => self::OTHER, 'concentration_other' => "  Teknik\u{200B} Pantai\t ",
            'skk' => [['jabatan_kerja' => self::OTHER, 'jabatan_kerja_other' => 'Ahli Teknik Lingkungan', 'jenjang' => 7, 'expires_at' => now()->addYear()->toDateString()]],
            'skk_barcode' => UploadedFile::fake()->image('qr.png', 200, 200),
            'skills' => ['AutoCAD'], 'skills_other' => 'Plaxis, autocad; GeoStudio, plaxis, <b>Tebal</b>',
        ])->assertSessionHasNoErrors();

        $talent = $this->talentOf($user);
        $this->assertSame('Teknik Pantai', $talent->concentration);
        $this->assertSame('Ahli Teknik Lingkungan', $talent->certifications->sole()->jabatan_kerja);
        $this->assertSame('Ahli Teknik Lingkungan', $talent->headline);
        // A typed known skill becomes the option; repeats drop (case-insensitive).
        $this->assertSame(['AutoCAD', 'Plaxis', 'GeoStudio', '<b>Tebal</b>'], $talent->skills);

        // The form reopens with Lainnya chosen and the text filled in.
        $this->assertSame([self::OTHER, 'Teknik Pantai'], ProfileChoices::toForm('concentration', $talent->concentration));
        $this->get(route('profile.edit'))->assertOk()->assertSee('Teknik Pantai')->assertSee('Plaxis, GeoStudio')->assertSee('Lainnya (isi sendiri)')
            ->assertDontSee('<b>Tebal</b>', false);

        $this->member()->get(route('talents.show', $talent))->assertOk()->assertSee('Teknik Pantai')->assertSee('Ahli Teknik Lingkungan')->assertSee('Plaxis')
            ->assertSee('&lt;b&gt;Tebal&lt;/b&gt;', false)->assertDontSee('<b>Tebal</b>', false);
        // Searched: an unverified SKK sorts like no SKK, so on a seeded database it may not be on page 1.
        $this->get('/talenta?q=Teknik+Lingkungan')->assertOk()->assertSee('Ahli Teknik Lingkungan');
    }

    public function test_choices_reject_tampering_empty_and_too_long_text(): void
    {
        $user = $this->user();
        $this->save($user, ['concentration' => 'Teknik Pantai'])->assertSessionHasErrors('concentration');
        $this->save($user, ['concentration' => self::OTHER, 'concentration_other' => "\u{200B} \u{0007}"])->assertSessionHasErrors('concentration_other');
        $this->save($user, ['concentration' => self::OTHER, 'concentration_other' => str_repeat('a', 61)])->assertSessionHasErrors('concentration_other');
        $this->save($user, ['concentration' => self::OTHER, 'concentration_other' => ['x']])->assertSessionHasErrors('concentration_other');
        $this->save($user, ['skk' => [['jabatan_kerja' => 'Ahli Ngarang', 'jenjang' => 7, 'expires_at' => '2030-01-01']]])->assertSessionHasErrors('skk.0.jabatan_kerja');
        $this->save($user, ['skk' => [['jabatan_kerja' => self::OTHER, 'jenjang' => 7, 'expires_at' => '2030-01-01']]])->assertSessionHasErrors('skk.0.jabatan_kerja_other');
        $this->save($user, ['skills' => ['Plaxis']])->assertSessionHasErrors('skills.0');
        $this->save($user, ['skills_other' => 'a, b, c, d, e, f'])->assertSessionHasErrors('skills_custom');
        $this->save($user, ['skills_other' => str_repeat('x', 41)])->assertSessionHasErrors('skills_custom.0');
        $this->save($user, ['skills_other' => ['Plaxis']])->assertSessionHasErrors('skills_other');
        $this->assertNull(Talent::where('user_id', $user->id)->first());

        // A known option with stray free text keeps the option; the text is dropped.
        $this->save($user, ['concentration' => 'Keairan', 'concentration_other' => 'Diabaikan'])->assertSessionHasNoErrors();
        $this->assertSame('Keairan', $this->talentOf($user)->concentration);
    }

    public function test_search_filters_have_lainnya_for_typed_in_values_and_q_finds_them(): void
    {
        $this->member();
        $custom = Talent::factory()->create(['name' => 'Talenta Kustom', 'concentration' => 'Rekayasa Togean', 'skills' => ['Plaxis']]);
        $custom->certifications()->create(['jabatan_kerja' => 'Ahli Teknik Pesisir', 'jenjang' => 7, 'issued_at' => '2024-01-01', 'expires_at' => '2030-01-01']);
        $custom->educations()->create(['level' => 'S1', 'major' => 'Teknik Kelautan', 'graduation_year' => 2015]);
        $known = Talent::factory()->create(['name' => 'Talenta Baku', 'concentration' => 'Struktur', 'skills' => ['AutoCAD']]);
        $known->certifications()->create(['jabatan_kerja' => 'Ahli Teknik Jembatan', 'jenjang' => 7, 'issued_at' => '2024-01-01', 'expires_at' => '2030-01-01']);

        $see = fn (array $q) => $this->get(route('talents.index', $q))->assertOk();
        $see(['konsentrasi' => self::OTHER])->assertSee('Talenta Kustom')->assertDontSee('Talenta Baku')->assertSee('Konsentrasi lainnya');
        $see(['konsentrasi' => 'Struktur'])->assertSee('Talenta Baku')->assertDontSee('Talenta Kustom');
        $see(['jabatan' => self::OTHER])->assertSee('Talenta Kustom')->assertDontSee('Talenta Baku');
        $see(['jabatan' => 'Ahli Teknik Jembatan'])->assertSee('Talenta Baku')->assertDontSee('Talenta Kustom');
        foreach (['togean', 'Plaxis', 'pesisir', 'kelautan'] as $term) {
            $see(['q' => $term])->assertSee('Talenta Kustom')->assertDontSee('Talenta Baku');
        }
        // LIKE wildcards match literally.
        $see(['q' => '%'])->assertDontSee('Talenta Kustom')->assertDontSee('Talenta Baku');
        $see(['q' => '_'])->assertDontSee('Talenta Kustom');
        // No option per typed text, and crafted values never 500.
        $see([])->assertDontSee('<option>Rekayasa Togean</option>', false);
        $this->get(route('talents.index', ['konsentrasi' => 'Rekayasa Togean']))->assertSessionHasErrors('konsentrasi');
        $this->get(route('talents.index', ['pendidikan' => 'S9']))->assertSessionHasErrors('pendidikan');
    }

    public function test_pendidikan_terakhir_filter_matches_the_highest_level(): void
    {
        $this->member();
        $s1 = Talent::factory()->create(['name' => 'Hanya Sarjana']);
        $s1->educations()->create(['level' => 'S1', 'major' => 'Teknik Sipil', 'graduation_year' => 2015]);
        $s2 = Talent::factory()->create(['name' => 'Sudah Magister']);
        $s2->educations()->createMany([['level' => 'S1', 'major' => 'Teknik Sipil', 'graduation_year' => 2012], ['level' => 'S2', 'major' => 'Teknik Sipil', 'graduation_year' => 2016]]);

        $see = fn (string $level) => $this->get(route('talents.index', ['pendidikan' => $level, 'q' => 'Hanya Sarjana']))->assertOk()->content()
            .$this->get(route('talents.index', ['pendidikan' => $level, 'q' => 'Sudah Magister']))->assertOk()->content();
        // The card heading, not the active-filter chip that repeats q.
        $card = fn (string $name) => $name.'</a></h3>';
        $this->assertStringContainsString($card('Hanya Sarjana'), $see('S1'));
        $this->assertStringNotContainsString($card('Sudah Magister'), $see('S1'));
        $this->assertStringContainsString('Pendidikan terakhir S1', $see('S1'));
        $this->assertStringContainsString($card('Sudah Magister'), $see('S2'));
        $this->assertStringNotContainsString($card('Hanya Sarjana'), $see('S2'));
        $this->assertStringNotContainsString($card('Sudah Magister'), $see('D3'));
    }

    // ---- Riwayat pendidikan ----

    public function test_education_rows_are_saved_recreated_and_shown_with_the_highest_first(): void
    {
        $this->member();
        $user = $this->user();
        $this->save($user, ['educations' => [
            ['level' => 'S1', 'major' => 'Teknik Sipil', 'institution' => " Universitas\u{200B} Tadulako ", 'graduation_year' => 2016],
            ['level' => 'S2', 'major' => self::OTHER, 'major_other' => 'Teknik Kelautan', 'institution' => '', 'graduation_year' => 2020],
            ['level' => 'S3', 'major' => '', 'institution' => 'Diabaikan', 'graduation_year' => ''],
        ]])->assertSessionHasNoErrors();

        $talent = $this->talentOf($user);
        $this->assertSame([['S1', 'Teknik Sipil', 'Universitas Tadulako', 2016, 0], ['S2', 'Teknik Kelautan', null, 2020, 1]],
            $talent->educations->map(fn ($e) => [$e->level, $e->major, $e->institution, $e->graduation_year, $e->sort_order])->all());
        $this->assertSame(2020, $talent->graduation_year);
        $this->assertSame('S2 Teknik Kelautan, 2020', $talent->highestEducation()->label());

        $this->get(route('profile.edit'))->assertOk()->assertSee('Teknik Kelautan')->assertSee('Tambah pendidikan')->assertSee('Riwayat pendidikan');
        $this->member()->get('/talenta?q=Sari+Uji')->assertSee('S2 Teknik Kelautan, 2020');
        $this->get('/talenta?view=list&q=Sari+Uji')->assertSee('S2 Teknik Kelautan');
        $this->get(route('talents.show', $talent))->assertSee('S2 Teknik Kelautan, 2020')->assertSee('Lulus 2016')->assertSee('Universitas Tadulako')
            ->assertDontSee(route('talents.document', [$talent, 'cv']));

        // Saving again replaces the rows.
        $this->save($user, ['educations' => [['level' => 'D3', 'major' => 'Teknik Sipil', 'graduation_year' => 2010]]])->assertSessionHasNoErrors();
        $this->assertSame(['D3'], $this->talentOf($user)->educations->pluck('level')->all());
    }

    public function test_education_validation_max_six_whitelist_and_years(): void
    {
        $user = $this->user();
        $row = ['level' => 'S1', 'major' => 'Teknik Sipil', 'graduation_year' => 2018];
        $this->save($user, ['educations' => array_fill(0, 7, $row)])->assertSessionHasErrors('educations');
        $this->save($user, ['educations' => [['level' => 'S9'] + $row]])->assertSessionHasErrors('educations.0.level');
        $this->save($user, ['educations' => [['major' => 'Teknik Kimia'] + $row]])->assertSessionHasErrors('educations.0.major');
        $this->save($user, ['educations' => [['major' => self::OTHER, 'major_other' => "\u{200B}"] + $row]])->assertSessionHasErrors('educations.0.major_other');
        $this->save($user, ['educations' => [$row + ['talent_id' => 99]]])->assertSessionHasErrors('educations.0');
        $this->save($user, ['educations' => 'S1'])->assertSessionHasErrors('educations');
        $this->save($user, ['educations' => [['graduation_year' => 1989] + $row]])->assertSessionHasErrors('educations.0.graduation_year');
        $this->save($user, ['educations' => [['graduation_year' => now()->year + 1] + $row]])->assertSessionHasErrors('educations.0.graduation_year');
        $this->save($user, ['educations' => [['institution' => str_repeat('u', 121)] + $row]])->assertSessionHasErrors('educations.0.institution');
        // Alumni: no "sedang menempuh", and some graduation year is needed.
        $this->save($user, ['educations' => [['graduation_year' => ''] + $row]])->assertSessionHasErrors('educations.0.graduation_year');
        $this->save($user, ['educations' => [['major' => ''] + $row]])->assertSessionHasErrors('graduation_year');
        $this->assertNull(Talent::where('user_id', $user->id)->first());

        $this->save($user, ['educations' => array_fill(0, 6, $row)])->assertSessionHasNoErrors();
        $this->assertSame(6, $this->talentOf($user)->educations->count());
    }

    public function test_students_may_leave_the_year_empty_and_the_status_switch_fills_it(): void
    {
        $user = $this->user();
        $this->save($user, ['type' => 'mahasiswa', 'semester' => 7, 'experience_since' => null,
            'educations' => [['level' => 'S1', 'major' => 'Teknik Sipil', 'institution' => '', 'graduation_year' => '']]])->assertSessionHasNoErrors();
        $talent = $this->talentOf($user);
        $this->assertNull($talent->graduation_year);
        $this->assertSame('S1 Teknik Sipil (sedang menempuh)', $talent->highestEducation()->label());

        $this->post(route('profile.status'), ['type' => 'alumni', 'graduation_year' => now()->year, 'experience_since' => now()->year])->assertRedirect();
        $this->assertSame(now()->year, $this->talentOf($user)->educations->sole()->graduation_year);
    }

    public function test_the_old_single_graduation_field_still_works_without_rows(): void
    {
        $user = $this->user();
        $payload = $this->payload(['graduation_year' => 2017]);
        unset($payload['educations']);
        $this->actingAs($user)->post('/profil', $payload)->assertSessionHasNoErrors();
        $talent = $this->talentOf($user);
        $this->assertSame(2017, $talent->graduation_year);
        $this->assertTrue($talent->educations->isEmpty());
        // Without rows the profile keeps the old academic line.
        $this->get(route('talents.show', $talent))->assertSee('Jurusan Teknik Sipil, Universitas Tadulako');
    }

    public function test_completeness_counts_education_when_a_row_has_jenjang_and_jurusan(): void
    {
        $talent = Talent::factory()->create();
        $this->assertFalse($talent->completeness()['items']['Riwayat pendidikan']);
        $talent->educations()->create(['level' => 'S1', 'major' => 'Teknik Sipil']);
        $this->assertTrue($talent->fresh()->completeness()['items']['Riwayat pendidikan']);
        $this->assertCount(7, $talent->completeness()['items']);
    }

    public function test_migration_copies_the_implied_s1_row_for_existing_talents(): void
    {
        $migration = require database_path('migrations/2026_10_19_000006_create_talent_educations_table.php');
        $migration->down();
        $alumni = Talent::factory()->create(['graduation_year' => 2014]);
        $student = Talent::factory()->student()->create();

        $migration->up();

        $rows = DB::table('talent_educations')->whereIn('talent_id', [$alumni->id, $student->id])->orderBy('talent_id')->get();
        $this->assertSame([[$alumni->id, 'S1', 'Teknik Sipil', 'Universitas Tadulako', 2014], [$student->id, 'S1', 'Teknik Sipil', 'Universitas Tadulako', null]],
            $rows->map(fn ($r) => [$r->talent_id, $r->level, $r->major, $r->institution, $r->graduation_year === null ? null : (int) $r->graduation_year])->all());
        $this->assertSame(2014, $alumni->fresh()->graduation_year); // the old column stays
    }

    public function test_export_includes_and_account_deletion_removes_education_rows(): void
    {
        $user = $this->user();
        $this->save($user)->assertSessionHasNoErrors();

        $json = $this->get(route('account.export'))->assertOk()->streamedContent();
        $this->assertSame('Teknik Sipil', json_decode($json, true)['profil_talenta']['educations'][0]['major']);

        $id = $this->talentOf($user)->id;
        $this->delete(route('account.destroy'), ['current_password' => 'password', 'confirm' => 'HAPUS'])->assertRedirect(route('home'));
        $this->assertSame(0, TalentEducation::where('talent_id', $id)->count());
    }

    public function test_pages_with_education_render_without_lazy_loading(): void
    {
        $user = $this->user();
        $this->save($user)->assertSessionHasNoErrors();
        $talent = $this->talentOf($user);
        Model::preventLazyLoading();
        try {
            foreach (['/talenta', '/talenta?view=list', '/talenta?pendidikan=S1&konsentrasi='.self::OTHER, route('talents.show', $talent), '/profil'] as $url) {
                $this->actingAs($user)->get($url)->assertOk();
            }
        } finally {
            Model::preventLazyLoading(false);
        }
    }

    public function test_demo_seeder_gives_every_talent_a_consistent_education(): void
    {
        // The suite may already run on the seeded database (a class with $seed migrated first).
        User::where('email', 'hrd@demo.kabelota.test')->exists() || $this->seed();
        $talents = Talent::with('educations')->get();
        $this->assertTrue($talents->every(fn (Talent $t) => $t->educations->isNotEmpty()));
        foreach ($talents as $t) {
            // The first study is S1, or D4 (Sarjana Terapan) for some alumni; it carries talents.graduation_year.
            $first = $t->educations->firstWhere('sort_order', 0);
            $this->assertContains($first->level, ['S1', 'D4']);
            $this->assertSame($t->isAlumni() ? $t->graduation_year : null, $first->graduation_year);
            $this->assertLessThanOrEqual(TalentEducation::MAX, $t->educations->count());
            $this->assertTrue($t->educations->every(fn ($e) => $t->isAlumni() ? $e->graduation_year !== null : true));
        }
    }

    // ---- Tender Proyek: Pendidikan fit ----

    public function test_tender_fit_matches_pendidikan_against_education_rows(): void
    {
        $talent = Talent::factory()->create();
        $talent->educations()->createMany([
            ['level' => 'S1', 'major' => 'Teknik Sipil', 'graduation_year' => 2015, 'sort_order' => 0],
            ['level' => 'S2', 'major' => 'Teknik Arsitektur', 'graduation_year' => null, 'sort_order' => 1],
        ]);
        $talent->load(['certifications', 'educations']);
        $fit = fn (?string $education) => array_column(TenderFit::checks(new JobPosting(['education' => $education]), $talent), 'label');

        $this->assertSame(['Pendidikan sesuai'], $fit('S1 Teknik Sipil'));
        $this->assertSame(['Pendidikan sesuai'], $fit('D3 Teknik Sipil'));          // higher level counts
        $this->assertSame(['Pendidikan sesuai'], $fit('S1 Teknik Sipil/Arsitektur'));
        $this->assertSame(['Pendidikan sesuai'], $fit('Minimal S1 Teknik Sipil (diutamakan S2)'));
        $this->assertSame(['Pendidikan sesuai'], $fit('STM/SMK/SMA'));
        $this->assertSame(['Belum memenuhi pendidikan'], $fit('S1 Teknik Mesin/S1 Teknik Elektro'));
        $this->assertSame(['Belum memenuhi pendidikan'], $fit('S2 Teknik Sipil'));
        // A study still in progress does not count yet.
        $this->assertSame(['Belum memenuhi pendidikan'], $fit('S2 Teknik Arsitektur'));
        // Nothing to compare: no chip.
        $this->assertSame([], $fit(null));
        $this->assertSame([], $fit('Berpengalaman di proyek gedung'));

        $this->assertSame([['level' => 'S1', 'major' => 'teknik sipil'], ['level' => 'S1', 'major' => 'arsitektur']], TenderFit::parseEducation('S1 Teknik Sipil/Arsitektur'));
        $this->assertSame([['level' => 'D3', 'major' => 'teknik sipil']], TenderFit::parseEducation('D-3 Teknik Sipil'));
        $this->assertSame([], TenderFit::parseEducation('SMA sederajat'));

        $none = Talent::factory()->create()->load(['certifications', 'educations']);
        $this->assertSame([false], array_column(TenderFit::checks(new JobPosting(['education' => 'S1 Teknik Sipil']), $none), 'ok'));
    }

    public function test_alumni_without_work_yet_can_leave_start_year_empty(): void
    {
        $user = $this->user();
        $this->save($user, ['experience_since' => null])->assertSessionHasNoErrors();
        $talent = $this->talentOf($user);
        $this->assertNull($talent->experience_since);
        $this->assertSame('Belum bekerja', $talent->experienceLabel());

        $this->post(route('profile.status'), ['type' => 'alumni', 'graduation_year' => now()->year])->assertSessionHasNoErrors();
        $this->assertNull($talent->fresh()->experience_since);

        $this->save($user, ['experience_since' => now()->year - 2])->assertSessionHasNoErrors();
        $this->assertSame('2 tahun', $this->talentOf($user)->experienceLabel());
    }
}
