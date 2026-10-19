<?php

namespace Tests\Feature;

use App\Models\JobPosting;
use App\Models\Talent;
use App\Models\TalentEducation;
use App\Models\User;
use App\Support\ProfileChoices;
use App\Support\TenderFit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Profil bagian 2: Lainnya for domisili and placement, Vokasi/D4, labels, consent, professional links, migration. */
class Profile2FieldsTest extends TestCase
{
    use RefreshDatabase;

    private const OTHER = ProfileChoices::OTHER;

    private ?TestResponse $last = null;

    private function payload(array $extra = []): array
    {
        return $extra + [
            'type' => 'alumni', 'name' => 'Sari Profil, S.T.', 'phone' => '081200000001', 'email' => 'sari@contoh.id', 'city' => 'Palu',
            'concentration' => 'Struktur', 'experience_since' => 2018, 'availability' => 'tersedia', 'preferred_locations' => ['Palu'], 'consent' => '1',
            'educations' => [['level' => 'S1', 'major' => 'Teknik Sipil', 'graduation_year' => 2018]],
        ];
    }

    /** @return array{User, Talent|null} */
    private function save(array $extra = [], ?User $user = null): array
    {
        $user ??= User::factory()->create(['role' => 'talenta']);
        $this->last = $this->actingAs($user)->post('/profil', $this->payload($extra));

        return [$user, Talent::where('user_id', $user->id)->with('educations')->first()];
    }

    private function company(): User
    {
        return User::factory()->create(['role' => 'perusahaan']);
    }

    public function test_domisili_and_placement_accept_lainnya_round_trip_and_filter(): void
    {
        [$user, $talent] = $this->save([
            'city' => self::OTHER, 'city_other' => " Makassar\u{200B} ", 'preferred_locations' => ['Palu', self::OTHER], 'preferred_location_other' => 'Kalimantan <b>Timur</b>',
        ]);
        $this->assertSame('Makassar', $talent->city);
        $this->assertSame(['Palu', 'Kalimantan <b>Timur</b>'], $talent->preferred_locations);
        $this->assertSame('Kalimantan <b>Timur</b>', $talent->preferred_location_other);

        $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertSee('Makassar')->assertSee('Kalimantan &lt;b&gt;Timur&lt;/b&gt;', false)
            ->assertDontSee('Kalimantan <b>Timur</b>', false)->assertSee('cityOther', false);
        $this->actingAs($user)->get(route('talents.show', $talent))->assertOk()->assertSee('Kalimantan &lt;b&gt;Timur&lt;/b&gt;', false)->assertDontSee('<b>Timur</b>', false);

        // "Lainnya" in the /talenta location filter finds typed-in values; a known city does not.
        $plain = Talent::factory()->create(['city' => 'Palu', 'preferred_locations' => ['Palu'], 'is_visible' => true]);
        $ids = Talent::search(['lokasi' => self::OTHER])->pluck('id');
        $this->assertTrue($ids->contains($talent->id));
        $this->assertFalse($ids->contains($plain->id));
        $this->actingAs($this->company())->get('/talenta?lokasi='.urlencode(self::OTHER))->assertOk()->assertSee('Lokasi lainnya');

        // Typed placement only: still "Lainnya".
        [, $placed] = $this->save(['preferred_locations' => [self::OTHER], 'preferred_location_other' => 'Jawa Barat']);
        $this->assertTrue(Talent::search(['lokasi' => self::OTHER])->whereKey($placed->id)->exists());
    }

    public function test_lainnya_rejects_tampering_and_missing_text(): void
    {
        $user = User::factory()->create(['role' => 'talenta']);
        $this->save(['city' => 'Kota Fiksi'], $user);
        $this->assertSessionHasErrorsFor('city');
        $this->save(['city' => self::OTHER, 'city_other' => ''], $user);
        $this->assertSessionHasErrorsFor('city_other');
        $this->save(['city' => self::OTHER, 'city_other' => str_repeat('a', 61)], $user);
        $this->assertSessionHasErrorsFor('city_other');
        $this->save(['preferred_locations' => ['Kota Fiksi']], $user);
        $this->assertSessionHasErrorsFor('preferred_locations.0');
        $this->save(['preferred_locations' => [self::OTHER]], $user);
        $this->assertSessionHasErrorsFor('preferred_location_other');
        // Text without the Lainnya tick is ignored.
        [, $talent] = $this->save(['preferred_location_other' => 'Diabaikan'], $user);
        $this->assertSame(['Palu'], $talent->preferred_locations);
        $this->assertNull($talent->preferred_location_other);
        $this->get('/talenta?lokasi=Kota+Fiksi')->assertSessionHasErrors('lokasi');
    }

    private function assertSessionHasErrorsFor(string $key): void
    {
        $this->last->assertSessionHasErrors($key);
    }

    public function test_vokasi_and_d4_order_highest_education_and_filter(): void
    {
        $this->assertSame(['Vokasi', 'D3', 'D4', 'S1', 'S2', 'S3'], array_keys(config('kabelota.education_levels')));
        $this->assertTrue(TalentEducation::rankOf('Vokasi') < TalentEducation::rankOf('D3'));
        $this->assertTrue(TalentEducation::rankOf('D3') < TalentEducation::rankOf('D4'));
        $this->assertTrue(TalentEducation::rankOf('D4') < TalentEducation::rankOf('S1'));

        [$user, $talent] = $this->save(['educations' => [
            ['level' => 'Vokasi', 'major' => 'Teknik Sipil', 'graduation_year' => 2012],
            ['level' => 'D4', 'major' => 'Teknik Sipil', 'institution' => 'Politeknik Negeri Ujung Pandang', 'graduation_year' => 2016],
        ]]);
        $this->assertSame('D4', $talent->highestEducation()->level);
        $this->actingAs($this->company())->get(route('talents.show', $talent))->assertOk()->assertSee('D4 Teknik Sipil, 2016');

        $this->assertTrue(Talent::search(['pendidikan' => 'D4'])->whereKey($talent->id)->exists());
        $this->assertFalse(Talent::search(['pendidikan' => 'Vokasi'])->whereKey($talent->id)->exists());
        $this->get('/talenta?pendidikan=D4')->assertOk()->assertSee('D4 · Sarjana Terapan', false);
        $this->get('/talenta?pendidikan=SMK')->assertSessionHasErrors('pendidikan');

        $this->save(['educations' => [['level' => 'D5', 'major' => 'Teknik Sipil', 'graduation_year' => 2016]]], $user);
        $this->assertSessionHasErrorsFor('educations.0.level');
        $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertSee('Vokasi · Pendidikan vokasi')->assertSee('D4 · Sarjana Terapan');
    }

    public function test_tender_fit_places_d4_between_d3_and_s1_and_vokasi_below_d3(): void
    {
        $fit = function (string $level, string $requirement): ?bool {
            $talent = Talent::factory()->create();
            $talent->educations()->create(['level' => $level, 'major' => 'Teknik Sipil', 'graduation_year' => 2018, 'sort_order' => 0]);

            return TenderFit::education($requirement, $talent->load('educations'));
        };
        $this->assertTrue($fit('D4', 'D3 Teknik Sipil'));
        $this->assertFalse($fit('D4', 'S1 Teknik Sipil'));
        $this->assertTrue($fit('S1', 'D4 Teknik Sipil'));
        $this->assertTrue($fit('D4', 'Sarjana Terapan Teknik Sipil'));
        $this->assertTrue($fit('D4', 'D-IV Teknik Sipil'));
        $this->assertFalse($fit('Vokasi', 'D3 Teknik Sipil'));
        $this->assertTrue($fit('Vokasi', 'D1 Teknik Sipil'));
        $this->assertTrue($fit('D3', 'Vokasi Teknik Sipil'));
        $this->assertFalse($fit('D3', 'D4 Teknik Sipil'));
        $this->assertSame([['level' => 'D4', 'major' => 'teknik sipil'], ['level' => 'S1', 'major' => 'arsitektur']], TenderFit::parseEducation('D4 Teknik Sipil / S1 Arsitektur'));

        $position = new JobPosting(['education' => 'D4 Teknik Sipil']);
        $talent = Talent::factory()->create();
        $talent->educations()->create(['level' => 'D3', 'major' => 'Teknik Sipil', 'graduation_year' => 2018, 'sort_order' => 0]);
        $this->assertSame([['key' => 'pendidikan', 'ok' => false, 'label' => 'Belum memenuhi pendidikan']], TenderFit::checks($position, $talent->load(['educations', 'certifications'])));
    }

    public function test_labels_are_renamed_for_alumni_and_mahasiswa(): void
    {
        [$user, $talent] = $this->save(['projects' => [['name' => 'Jalan Tawaeli', 'position' => 'Site Engineer', 'year_start' => 2020]]]);
        $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertSee('Riwayat pekerjaan')->assertSee('Posisi/jabatan')
            ->assertSee('Riwayat organisasi dan kerja praktik')->assertDontSee('Riwayat proyek')->assertDontSee('>Posisi<', false);
        $this->actingAs($this->company())->get(route('talents.show', $talent))->assertOk()->assertSee('Riwayat pekerjaan')->assertSee('Posisi/jabatan')->assertDontSee('Riwayat proyek');
        $this->assertArrayHasKey('Riwayat pekerjaan', $talent->completeness()['items']);

        $export = $this->actingAs($user)->get(route('account.export'))->streamedContent();
        $this->assertStringContainsString('"projects.*.position": "Posisi/jabatan"', $export);
        $this->assertStringContainsString('"projects": "Riwayat pekerjaan"', $export);

        [$student, $mhs] = $this->save(['type' => 'mahasiswa', 'semester' => 6, 'projects' => [['name' => 'Asisten Lab', 'position' => 'Asisten', 'year_start' => 2024]]]);
        $this->actingAs($this->company())->get(route('talents.show', $mhs))->assertOk()->assertSee('Riwayat organisasi dan kerja praktik')->assertDontSee('SKK Konstruksi');
        $this->assertArrayHasKey('Riwayat organisasi dan kerja praktik', $mhs->completeness()['items']);
    }

    public function test_consent_text_and_disclosure(): void
    {
        $user = User::factory()->create(['role' => 'talenta']);
        $this->actingAs($user)->get(route('profile.edit'))->assertOk()
            ->assertSee('Saya setuju data saya diproses sesuai Kebijakan Privasi Kabelota (UU No. 27 Tahun 2022). Nama, foto, pendidikan, keahlian, dan SKK saya tampil di profil untuk perusahaan yang sudah masuk. Nomor HP, email, dan dokumen (CV, transkrip) hanya dibuka untuk perusahaan yang tawarannya saya terima. Saya dapat menarik persetujuan dan menghapus akun kapan saja.')
            ->assertSee('<summary>Apa artinya?</summary>', false)
            ->assertSee('nama, foto, pendidikan, keahlian, dan SKK')->assertSee('nomor HP, email, dan dokumen (CV, transkrip)')
            ->assertSee('menarik persetujuan, menghapus akun, dan mengunduh data');
    }

    public function test_links_are_validated_and_shown_only_to_signed_in_companies(): void
    {
        $user = User::factory()->create(['role' => 'talenta']);
        foreach ([
            ['linkedin_url' => 'http://www.linkedin.com/in/sari'],
            ['linkedin_url' => 'https://linkedin.com.evil.test/in/sari'],
            ['linkedin_url' => 'https://evil.test/?u=linkedin.com'],
            ['linkedin_url' => 'javascript:alert(1)'],
            ['website_url' => 'javascript:alert(1)'],
            ['website_url' => 'data:text/html;base64,PHNjcmlwdD4='],
            ['website_url' => 'http://portofolio.test'],
            ['website_url' => 'https://portofolio.test/'.str_repeat('a', 200)],
        ] as $bad) {
            $this->save($bad, $user);
            $this->assertSessionHasErrorsFor(array_key_first($bad));
        }

        [, $talent] = $this->save(['linkedin_url' => 'https://id.linkedin.com/in/sari-li-77', 'website_url' => 'https://sari.example.com/karya'], $user);
        $this->assertSame('https://id.linkedin.com/in/sari-li-77', $talent->linkedin_url);

        $this->actingAs($this->company())->get(route('talents.show', $talent))->assertOk()
            ->assertSee('href="https://id.linkedin.com/in/sari-li-77"', false)->assertSee('rel="noopener noreferrer nofollow"', false)->assertSee('https://sari.example.com/karya');
        $this->actingAs(User::factory()->create(['role' => 'talenta']))->get(route('talents.show', $talent))->assertOk()->assertDontSee('sari-li-77');
        $this->actingAs($user)->get(route('talents.show', $talent))->assertOk()->assertDontSee('href="https://id.linkedin.com/in/sari-li-77"', false);
        auth()->logout();
        $this->get(route('talents.show', $talent))->assertDontSee('sari-li-77');
        $this->get('/talenta')->assertDontSee('sari-li-77');

        // Cleared again.
        [, $talent] = $this->save(['linkedin_url' => '', 'website_url' => '  '], $user);
        $this->assertNull($talent->linkedin_url);
        $this->assertNull($talent->website_url);
    }

    public function test_migration_keeps_existing_rows_valid(): void
    {
        $talent = Talent::factory()->create(['preferred_locations' => ['Palu']]);
        $talent->educations()->create(['level' => 'S1', 'major' => 'Teknik Sipil', 'graduation_year' => 2018, 'sort_order' => 0]);
        $migration = require database_path('migrations/2026_10_20_000002_add_profile_two_columns.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('talents', 'show_ring'));
        $migration->up();

        $fresh = Talent::with('educations')->findOrFail($talent->id);
        $this->assertFalse($fresh->show_ring);
        $this->assertNull($fresh->linkedin_url);
        $this->assertNull($fresh->preferred_location_other);
        $this->assertSame(['Palu'], $fresh->preferred_locations);
        $this->assertSame('S1', $fresh->educations->sole()->level);
        $this->assertTrue(Schema::hasColumns('certifications', ['barcode_path', 'barcode_mime']));
        $fresh->educations()->create(['level' => 'Vokasi', 'major' => 'Teknik Sipil', 'graduation_year' => 2014, 'sort_order' => 1]);
        $this->assertSame('Vokasi', $fresh->educations()->where('sort_order', 1)->value('level'));
    }
}
