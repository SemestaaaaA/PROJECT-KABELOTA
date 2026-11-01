<?php

namespace Tests\Feature\Security;

use App\Support\JobPrices;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/** Hostile uploads against the real form endpoints: wrong content, double extensions, PHP in images, SVG, oversize. */
class UploadSecurityTest extends SecurityTestCase
{
    private const PHP = '<?php system($_GET["c"]); ?>';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
    }

    /**
     * An upload whose type must be judged by its bytes. Laravel's fake files take their mime type from the name,
     * which would hide exactly the "PHP renamed to .jpg" case, so write a real temp file and lie only in the name.
     */
    private function real(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'pentest');
        file_put_contents($path, $content);
        $this->beforeApplicationDestroyed(fn () => @unlink($path));

        return new UploadedFile($path, $name, 'image/jpeg', null, true);
    }

    /** A real, tiny PNG with PHP appended after the image data. */
    private function polyglot(string $name): UploadedFile
    {
        $image = UploadedFile::fake()->image('base.png', 40, 40);
        $bytes = file_get_contents($image->getRealPath()).self::PHP;

        return $this->real($name, $bytes);
    }

    private function everyStoredFile(): array
    {
        return collect(['public', 'local'])->flatMap(fn ($disk) => collect(Storage::disk($disk)->allFiles())->map(fn ($f) => [$disk, $f]))->all();
    }

    private function companyProfile(array $files): TestResponse
    {
        $company = $this->company();

        return $this->actingAs($this->hrd())->post('/perusahaan/profil', $files + [
            'name' => $company->name, 'type' => 'kontraktor', 'city' => 'Palu', 'nib' => '1234567890123', 'contact_name' => 'Rina', 'contact_phone' => '081234567890',
        ]);
    }

    public function test_php_content_with_double_extension_is_rejected_as_logo_and_document(): void
    {
        foreach (['shell.php.jpg', 'shell.jpg.php', 'shell.phtml', 'shell.php%00.jpg', '.htaccess.png'] as $name) {
            $php = $this->real($name, self::PHP);
            $this->companyProfile(['logo' => $php])->assertSessionHasErrors('logo');
        }
        foreach (['nib.php.pdf', 'nib.pdf.php'] as $name) {
            $this->companyProfile(['legal_doc' => $this->real($name, self::PHP)])->assertSessionHasErrors('legal_doc');
        }
        $this->assertSame([], $this->everyStoredFile());
    }

    public function test_svg_with_script_is_rejected_everywhere_images_are_taken(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(1)</script></svg>';

        $this->companyProfile(['logo' => $this->real('logo.svg', $svg)])->assertSessionHasErrors('logo');
        $this->companyProfile(['logo' => $this->real('logo.png', $svg)])->assertSessionHasErrors('logo');
        $this->actingAs($this->talentUser())->post('/testimoni/tulis', [
            'name' => 'A', 'role' => 'B', 'rating' => '5.0', 'quote' => 'Testimoni uji dengan foto SVG berbahaya.', 'photo' => $this->real('foto.svg', $svg),
        ])->assertSessionHasErrors('photo');
        $this->assertSame([], $this->everyStoredFile());
    }

    public function test_image_with_php_appended_is_reencoded_so_no_php_survives_on_the_public_disk(): void
    {
        $this->companyProfile(['logo' => $this->polyglot('evil.php.png'), 'legal_doc' => UploadedFile::fake()->create('nib.pdf', 10, 'application/pdf')])->assertSessionHasNoErrors();

        $stored = collect($this->everyStoredFile());
        $this->assertTrue($stored->contains(fn ($f) => $f[0] === 'public' && str_starts_with($f[1], 'logos/')), 'logo tersimpan');
        foreach ($stored as [$disk, $file]) {
            $this->assertStringNotContainsString('evil', $file, 'nama berkas dari pengguna tidak dipakai');
            $this->assertDoesNotMatchRegularExpression('/\.(php|phtml|phar|svg|html?)$/i', $file);
            if ($disk === 'public') {
                $this->assertStringNotContainsString('<?php', Storage::disk('public')->get($file), "PHP tertinggal di {$file}");
            }
        }
    }

    public function test_testimonial_photo_polyglot_is_reencoded(): void
    {
        $this->actingAs($this->talentUser())->post('/testimoni/tulis', [
            'name' => 'A', 'role' => 'B', 'rating' => '5.0', 'quote' => 'Testimoni uji dengan foto polyglot berbahaya.', 'photo' => $this->polyglot('foto.php.png'),
        ]);

        foreach (Storage::disk('public')->allFiles() as $file) {
            $this->assertStringNotContainsString('<?php', Storage::disk('public')->get($file), $file);
            $this->assertDoesNotMatchRegularExpression('/\.php/i', $file);
        }
    }

    public function test_payment_proof_accepts_only_images_and_pdf_and_has_a_size_cap(): void
    {
        $this->actingAs($this->hrd());
        $size = JobPrices::bundleSizes()[0];
        $post = fn (UploadedFile $f) => $this->post('/perusahaan/kredit', ['quantity' => $size, 'payment_proof' => $f]);

        $post($this->real('bukti.php.jpg', self::PHP))->assertSessionHasErrors('payment_proof');
        $post($this->real('bukti.html', '<script>alert(1)</script>'))->assertSessionHasErrors('payment_proof');
        $post($this->real('bukti.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>'))->assertSessionHasErrors('payment_proof');
        $post(UploadedFile::fake()->create('besar.pdf', 5000, 'application/pdf'))->assertSessionHasErrors('payment_proof');
        $post(UploadedFile::fake()->image('besar.jpg')->size(2049))->assertSessionHasErrors('payment_proof');
        $this->assertSame([], $this->everyStoredFile());

        $post(UploadedFile::fake()->image('ok.jpg'))->assertSessionHasNoErrors();
        [$disk, $file] = $this->everyStoredFile()[0];
        $this->assertSame('local', $disk, 'bukti bayar disimpan di disk privat');
        $this->assertMatchesRegularExpression('#^payment-proofs/[A-Za-z0-9]{40}\.(jpg|jpeg|png)$#', $file);
    }

    public function test_oversized_logo_and_documents_are_refused(): void
    {
        $this->companyProfile(['logo' => UploadedFile::fake()->image('besar.png')->size(config('kabelota.upload.photo_kb') + 1)])->assertSessionHasErrors('logo');
        $this->companyProfile(['legal_doc' => UploadedFile::fake()->create('besar.pdf', config('kabelota.upload.document_kb') + 1, 'application/pdf')])->assertSessionHasErrors('legal_doc');
    }

    public function test_array_or_empty_values_in_file_fields_do_not_cause_a_500(): void
    {
        $this->actingAs($this->hrd());
        $company = $this->company();
        $base = ['name' => $company->name, 'type' => 'kontraktor', 'city' => 'Palu', 'nib' => '1', 'contact_name' => 'R', 'contact_phone' => '0812345678'];

        foreach ([['logo' => ['x']], ['logo' => "' OR 1=1--"], ['legal_doc' => ['a' => 'b']], ['logo' => '']] as $extra) {
            $this->assertLessThan(500, $this->post('/perusahaan/profil', $extra + $base)->getStatusCode());
        }
    }
}
