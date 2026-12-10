<?php

namespace Tests\Feature;

use App\Models\Certification;
use App\Models\Company;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\Talent;
use App\Models\User;
use App\Support\SkkBarcode;
use App\Support\SkkReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Profil bagian 2: the SKK barcode/QR image, encrypted on the private disk and served only to allowed viewers. */
class Profile2BarcodeTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    private function payload(array $extra = []): array
    {
        return $extra + [
            'type' => 'alumni', 'name' => 'Sari Barcode, S.T.', 'phone' => '081200000001', 'email' => 'sari@contoh.id', 'city' => 'Palu',
            'concentration' => 'Struktur', 'experience_since' => 2018, 'availability' => 'tersedia', 'preferred_locations' => ['Palu'], 'consent' => '1',
            'educations' => [['level' => 'S1', 'major' => 'Teknik Sipil', 'graduation_year' => 2018]],
            'skk' => [['jabatan_kerja' => 'Ahli Teknik Jalan', 'jenjang' => 7, 'expires_at' => now()->addYear()->toDateString()]],
        ];
    }

    /** @return array{User, Talent, Certification} */
    private function talentWithBarcode(): array
    {
        $user = User::factory()->create(['role' => 'talenta']);
        $this->actingAs($user)->post('/profil', $this->payload(['skk_barcode' => UploadedFile::fake()->image('qr.png', 300, 300)]))->assertSessionHasNoErrors();
        $talent = Talent::where('user_id', $user->id)->firstOrFail();

        return [$user, $talent, $talent->certifications()->sole()];
    }

    private function hrd(): User
    {
        return User::where('email', 'hrd@demo.kabelota.test')->firstOrFail();
    }

    private function apply(Talent $talent, Company $company): void
    {
        $job = JobPosting::create([
            'company_id' => $company->id, 'title' => 'Ahli Jalan Uji', 'package' => 'reguler', 'location' => 'Palu',
            'duration_months' => 3, 'description' => 'Uji', 'status' => 'aktif', 'closes_at' => today()->addDays(9),
        ]);
        JobApplication::create(['job_posting_id' => $job->id, 'talent_id' => $talent->id, 'status' => 'baru']);
    }

    public function test_upload_is_encrypted_at_rest_private_and_kept_after_verification(): void
    {
        [, $talent, $cert] = $this->talentWithBarcode();

        $this->assertTrue($cert->hasBarcode());
        $this->assertStringStartsWith(SkkBarcode::DIR.'/', $cert->barcode_path);
        Storage::disk('local')->assertExists($cert->barcode_path);
        $this->assertSame([], Storage::disk('public')->allFiles(SkkBarcode::DIR));
        // On disk: ciphertext, not an image; decrypted: a PNG.
        $raw = Storage::disk('local')->get($cert->barcode_path);
        $this->assertStringNotContainsString("\x89PNG", $raw);
        $this->assertStringStartsWith("\x89PNG", Crypt::decryptString($raw));
        $this->assertSame('image/png', $cert->barcode_mime);
        // Never in JSON.
        $this->assertArrayNotHasKey('barcode_path', $cert->toArray());

        $this->assertTrue(SkkReview::verify($talent->fresh(), SkkReview::signature($talent)));
        Storage::disk('local')->assertExists($cert->barcode_path);
        $this->assertSame($cert->barcode_path, $talent->certifications()->sole()->barcode_path);
    }

    public function test_type_and_size_are_validated(): void
    {
        $user = User::factory()->create(['role' => 'talenta']);
        $this->actingAs($user)->post('/profil', $this->payload(['skk_barcode' => UploadedFile::fake()->create('qr.pdf', 100, 'application/pdf')]))
            ->assertSessionHasErrors('skk_barcode');
        $this->actingAs($user)->post('/profil', $this->payload(['skk_barcode' => UploadedFile::fake()->create('qr.gif', 100, 'image/gif')]))
            ->assertSessionHasErrors('skk_barcode');
        $this->actingAs($user)->post('/profil', $this->payload(['skk_barcode' => UploadedFile::fake()->image('qr.jpg')->size(2049)]))
            ->assertSessionHasErrors(['skk_barcode' => 'Gambar barcode SKK paling besar 2 MB.']);
        $this->assertSame([], Storage::disk('local')->allFiles(SkkBarcode::DIR));
    }

    public function test_route_matrix(): void
    {
        [$owner, $talent, $cert] = $this->talentWithBarcode();
        $url = route('skk.barcode', $cert);
        $admin = User::where('role', 'admin')->firstOrFail();
        $other = User::factory()->create(['role' => 'talenta']);
        $hrd = $this->hrd();
        // Another verified company, no relation with the talent.
        $stranger = User::factory()->create(['role' => 'perusahaan']);
        $twin = $hrd->company->replicate();
        $twin->fill(['user_id' => $stranger->id, 'name' => 'CV Lain Uji', 'slug' => 'cv-lain-uji'])->save();

        auth()->logout();
        $this->get($url)->assertRedirect(route('login'));

        foreach ([$admin, $owner] as $user) {
            $res = $this->actingAs($user)->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
            $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
            $this->assertStringContainsString('private', $res->headers->get('Cache-Control'));
            $this->assertStringStartsWith("\x89PNG", $res->getContent());
        }
        $this->actingAs($other)->get($url)->assertNotFound();
        // Unverified SKK and no application: companies see nothing.
        $this->actingAs($hrd)->get($url)->assertNotFound();
        $this->actingAs($hrd)->get(route('talents.show', $talent))->assertOk()->assertDontSee($url, false)->assertDontSee('Barcode SKK (bukti)');

        // (b) An application to this company's job opens it as proof, verified or not, from the applicants list.
        $this->apply($talent, $hrd->company);
        $this->actingAs($hrd)->get($url)->assertOk();
        $job = JobPosting::where('title', 'Ahli Jalan Uji')->firstOrFail();
        $this->actingAs($hrd)->get(route('company.applicants', $job))->assertOk()->assertSee('Barcode SKK (bukti)')->assertSee($url, false);
        $this->actingAs($stranger)->get($url)->assertNotFound();

        // (a) Once the admin verified the SKK, a signed-in company sees it on the profile.
        SkkReview::verify($talent->fresh());
        $this->actingAs($stranger)->get($url)->assertOk();
        $this->actingAs($stranger)->get(route('talents.show', $talent))->assertOk()->assertSee('Barcode SKK (bukti)')->assertSee($url, false);
        $this->actingAs($other)->get($url)->assertNotFound();
        $this->actingAs($other)->get(route('talents.show', $talent))->assertOk()->assertDontSee($url, false);

        // A hidden profile closes case (a) again.
        $talent->update(['is_visible' => false]);
        $this->actingAs($stranger)->get($url)->assertNotFound();
        $this->actingAs($admin)->get('/skk-barcode/999999')->assertNotFound();
    }

    public function test_replaced_removed_and_deleted_with_the_account(): void
    {
        [$user, $talent, $cert] = $this->talentWithBarcode();
        $first = $cert->barcode_path;
        SkkReview::verify($talent->fresh());

        // Replace: the old file goes, the SKK needs a fresh check.
        $this->actingAs($user)->post('/profil', $this->payload(['skk_barcode' => UploadedFile::fake()->image('qr2.jpg', 200, 200)]))->assertSessionHasNoErrors();
        $second = $talent->certifications()->sole()->barcode_path;
        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($second);
        $this->assertNull($talent->fresh()->skk_verified_at);

        // Saving without a new file keeps it.
        $this->actingAs($user)->post('/profil', $this->payload())->assertSessionHasNoErrors();
        $this->assertSame($second, $talent->certifications()->sole()->barcode_path);

        // "Hapus gambar ini" with the SKK left empty drops the file (with the SKK it is refused, see SkkVerificationTest).
        $this->actingAs($user)->post('/profil', $this->payload(['skk_barcode_remove' => '1', 'skk' => []]))->assertSessionHasNoErrors();
        $this->assertFalse($talent->certifications()->exists());
        Storage::disk('local')->assertMissing($second);

        // Account deletion removes it too.
        $this->actingAs($user)->post('/profil', $this->payload(['skk_barcode' => UploadedFile::fake()->image('qr3.png')]));
        $third = $talent->certifications()->sole()->barcode_path;
        $this->actingAs($user)->delete('/akun', ['current_password' => 'password', 'confirm' => 'HAPUS'])->assertRedirect(route('home'));
        Storage::disk('local')->assertMissing($third);
        $this->assertSame([], Storage::disk('local')->allFiles(SkkBarcode::DIR));
    }

    public function test_mahasiswa_and_empty_skk_keep_no_barcode(): void
    {
        [$user, $talent, $cert] = $this->talentWithBarcode();
        $path = $cert->barcode_path;
        $this->actingAs($user)->post('/profil', $this->payload(['type' => 'mahasiswa', 'semester' => 7, 'skk_barcode' => UploadedFile::fake()->image('qr.png')]))
            ->assertSessionHasNoErrors();
        $this->assertFalse($talent->certifications()->exists());
        $this->assertStringStartsWith('Mahasiswa, konsentrasi ', $talent->fresh()->headline, 'not every student is from civil engineering');
        Storage::disk('local')->assertMissing($path);
        $this->assertSame([], Storage::disk('local')->allFiles(SkkBarcode::DIR));
        $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertSee('Riwayat organisasi dan kerja praktik');
    }

    public function test_admin_delete_removes_the_file_and_modal_shows_the_image(): void
    {
        [, $talent, $cert] = $this->talentWithBarcode();
        $html = view('filament.skk-review', ['talent' => $talent->load('certifications')])->render();
        $this->assertStringContainsString(route('skk.barcode', $cert), $html);
        $this->assertStringContainsString('Barcode SKK (bukti)', $html);

        $talent->delete();
        Storage::disk('local')->assertMissing($cert->barcode_path);
    }

    public function test_privacy_page_explains_the_barcode(): void
    {
        $this->get(route('privacy'))->assertOk()->assertSee('Gambar barcode atau QR SKK')->assertSee('di daftar pelamar');
    }
}
