<?php

namespace Tests\Feature;

use App\Filament\Resources\Talent\Pages\ListTalent;
use App\Models\AdminActivity;
use App\Models\Talent;
use App\Models\TalentEducation;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** CSV export of alumni for the HMTS alumni records, and the optional sharing consent in the profile. */
class HmtsExportTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function csv(array $data = []): string
    {
        $this->actingAs($this->admin());
        $test = Livewire::test(ListTalent::class)->callAction(TestAction::make('ekspor_hmts')->table(), $data)->assertHasNoActionErrors();

        return $test->effects['download']['content'] ?? '';
    }

    private function alumnus(array $attrs = []): Talent
    {
        return Talent::factory()->create($attrs + ['type' => 'alumni', 'is_visible' => true, 'hmts_share_consent' => true]);
    }

    public function test_contacts_config_defaults_on_but_form_toggle_is_off(): void
    {
        $this->assertTrue(config('kabelota.hmts_export_contacts'));
        $this->alumnus(['name' => 'Sari Uji', 'email' => 'sari@contoh.id', 'phone' => '0812']);

        $body = $this->decoded([]); // toggle left at its form default
        $this->assertStringNotContainsString('sari@contoh.id', $body);

        $this->assertStringContainsString('sari@contoh.id', $this->decoded(['contacts' => true]));
        $this->assertDatabaseHas('admin_activities', ['action' => 'hmts_exported', 'description' => '1 alumni (dengan kontak)']);
    }

    public function test_columns_are_exact_and_contacts_stay_out_by_default(): void
    {
        config(['kabelota.hmts_export_contacts' => false]);
        $this->alumnus(['name' => 'Sari Uji', 'graduation_year' => 2018, 'concentration' => 'Struktur', 'hmts_status' => 'pengurus', 'hmts_position' => 'Ketua', 'email' => 'sari@contoh.id', 'phone' => '0812']);

        $body = $this->decoded(['contacts' => true]);
        $lines = preg_split('/\r?\n/', trim($body));

        $this->assertSame('Nama,"Tahun lulus",Konsentrasi,"Status keanggotaan","Jabatan HMTS"', $lines[0]);
        $this->assertSame('"Sari Uji",2018,Struktur,Pengurus,Ketua', $lines[1]);
        $this->assertStringNotContainsString('sari@contoh.id', $body);
    }

    public function test_contacts_only_when_config_on_and_only_for_consenting(): void
    {
        config(['kabelota.hmts_export_contacts' => true]);
        $this->alumnus(['name' => 'Setuju Uji', 'email' => 'setuju@contoh.id', 'phone' => '0811']);
        $this->alumnus(['name' => 'Tidak Uji', 'hmts_share_consent' => false, 'email' => 'tidak@contoh.id']);

        $body = $this->decoded(['contacts' => true, 'only_consent' => false]);
        $this->assertStringContainsString('Tidak Uji', $body);
        $this->assertStringNotContainsString('tidak@contoh.id', $body); // contacts never leave without consent mode
        $this->assertStringNotContainsString('Email', $body);

        $with = $this->decoded(['contacts' => true]);
        $this->assertStringContainsString('Email,Telepon', $with);
        $this->assertStringContainsString('setuju@contoh.id', $with);
        $this->assertStringNotContainsString('Tidak Uji', $with);
    }

    public function test_only_visible_alumni_and_consent_filter(): void
    {
        $this->alumnus(['name' => 'Alumni Setuju']);
        $this->alumnus(['name' => 'Alumni Belum', 'hmts_share_consent' => false]);
        $this->alumnus(['name' => 'Alumni Tersembunyi', 'is_visible' => false]);
        $this->alumnus(['name' => 'Mahasiswa Uji', 'type' => 'mahasiswa']);

        $body = $this->decoded([]);
        $this->assertStringContainsString('Alumni Setuju', $body);
        foreach (['Alumni Belum', 'Alumni Tersembunyi', 'Mahasiswa Uji'] as $no) {
            $this->assertStringNotContainsString($no, $body);
        }
        $this->assertStringContainsString('Alumni Belum', $this->decoded(['only_consent' => false]));
        $this->assertStringNotContainsString('Mahasiswa Uji', $this->decoded(['only_consent' => false]));
    }

    public function test_skk_and_member_filters_and_graduation_fallback(): void
    {
        $this->alumnus(['name' => 'Verif Uji', 'skk_verified_at' => now(), 'hmts_status' => 'biasa']);
        $this->alumnus(['name' => 'Pasif Uji', 'hmts_status' => 'pasif']);
        $fallback = $this->alumnus(['name' => 'Cadangan Uji', 'graduation_year' => null]);
        TalentEducation::create(['talent_id' => $fallback->id, 'level' => 'S1', 'major' => 'Teknik Sipil', 'institution' => 'UNTAD', 'graduation_year' => 2011, 'sort_order' => 0]);
        TalentEducation::create(['talent_id' => $fallback->id, 'level' => 'S2', 'major' => 'Teknik Sipil', 'institution' => 'UNTAD', 'graduation_year' => 2015, 'sort_order' => 1]);

        $skk = $this->decoded(['only_skk' => true]);
        $this->assertStringContainsString('Verif Uji', $skk);
        $this->assertStringNotContainsString('Pasif Uji', $skk);
        $members = $this->decoded(['only_members' => true]);
        $this->assertStringContainsString('Verif Uji', $members);
        $this->assertStringNotContainsString('Pasif Uji', $members);
        $this->assertMatchesRegularExpression('/"Cadangan Uji",2015,/', $this->decoded([]));
    }

    public function test_csv_injection_is_neutralised_and_never_includes_skk_or_documents(): void
    {
        $this->alumnus(['name' => '=HYPERLINK("x")', 'hmts_position' => '@cmd', 'concentration' => '+1', 'cv_path' => 'documents/cv/rahasia.pdf']);

        $body = $this->decoded([]);
        $this->assertStringContainsString("\"'=HYPERLINK(\"\"x\"\")\"", $body);
        $this->assertStringContainsString("'@cmd", $body);
        $this->assertStringContainsString("'+1", $body);
        $this->assertStringNotContainsString('rahasia.pdf', $body);
    }

    public function test_export_is_logged_and_named_by_date(): void
    {
        $this->alumnus();
        $this->actingAs($this->admin());
        $test = Livewire::test(ListTalent::class)->callAction(TestAction::make('ekspor_hmts')->table(), []);

        $this->assertSame('alumni-hmts-'.now()->format('Ymd').'.csv', $test->effects['download']['name']);
        $this->assertDatabaseHas('admin_activities', ['action' => 'hmts_exported']);
        $this->assertSame('Ekspor alumni HMTS', AdminActivity::where('action', 'hmts_exported')->first()->actionLabel());
    }

    public function test_only_admin_can_reach_the_export(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'talenta']))->get('/admin/talent')->assertForbidden();
    }

    public function test_profile_form_shows_the_optional_checkbox_and_saves_it(): void
    {
        $user = User::factory()->create(['role' => 'talenta']);
        $payload = [
            'type' => 'alumni', 'name' => 'Sari Uji, S.T.', 'phone' => '081200000001', 'email' => 'sari@contoh.id', 'city' => 'Palu',
            'concentration' => 'Struktur', 'experience_since' => 2018, 'availability' => 'tersedia', 'preferred_locations' => ['Palu'], 'consent' => '1',
            'educations' => [['level' => 'S1', 'major' => 'Teknik Sipil', 'institution' => 'Universitas Tadulako', 'graduation_year' => 2018]],
        ];

        $this->actingAs($user)->get('/profil')->assertOk()->assertSee('name="hmts_share_consent"', false)->assertSee('pendataan alumni HMTS');

        // Unchecked (or absent) never blocks saving.
        $this->actingAs($user)->post('/profil', $payload)->assertSessionHasNoErrors();
        $this->assertFalse(Talent::where('user_id', $user->id)->firstOrFail()->hmts_share_consent);

        $this->actingAs($user)->post('/profil', $payload + ['hmts_share_consent' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue(Talent::where('user_id', $user->id)->firstOrFail()->hmts_share_consent);

        $this->actingAs($user)->post('/profil', $payload + ['hmts_share_consent' => '0'])->assertSessionHasNoErrors();
        $this->assertFalse(Talent::where('user_id', $user->id)->firstOrFail()->hmts_share_consent);
    }

    public function test_privacy_policy_mentions_the_sharing(): void
    {
        $this->get(route('privacy'))->assertOk()->assertSee('Pendataan alumni HMTS');
    }

    private function decoded(array $data): string
    {
        return ltrim(base64_decode($this->csv($data)), "\xEF\xBB\xBF");
    }
}
