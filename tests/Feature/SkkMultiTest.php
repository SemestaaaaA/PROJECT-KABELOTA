<?php

namespace Tests\Feature;

use App\Models\Talent;
use App\Models\User;
use App\Support\SkkCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Up to five SKK per talent, picked from the full BNSP/LPJK catalogue, each with its own barcode. */
class SkkMultiTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function payload(array $skk, array $files = []): array
    {
        return ['skk_barcode' => $files] + [
            'type' => 'alumni', 'name' => 'Sari Uji, S.T.', 'phone' => '081200000001', 'email' => 'sari@contoh.id', 'city' => 'Palu',
            'concentration' => 'Struktur', 'graduation_year' => 2018, 'experience_since' => 2018,
            'availability' => 'tersedia', 'preferred_locations' => ['Palu'], 'consent' => '1', 'skk' => $skk,
        ];
    }

    private function row(string $jabatan, int $jenjang, array $over = []): array
    {
        return $over + ['jabatan_kerja' => $jabatan, 'jenjang' => $jenjang, 'expires_at' => now()->addYears(2)->toDateString()];
    }

    private function qr(): UploadedFile
    {
        return UploadedFile::fake()->image('qr.png', 200, 200);
    }

    public function test_catalogue_is_served_and_covers_the_spreadsheet(): void
    {
        $rows = SkkCatalog::rows();
        $this->assertGreaterThan(500, count($rows));
        $this->assertContains('Ahli Muda Grouting', SkkCatalog::names());
        $this->assertSame(['Arsitektur', 'Arsitektur Lanskap, Iluminasi dan Design Interior', 'Manajemen', 'Mekanikal', 'Perencanaan Wilayah dan Kota', 'Sipil', 'Tata Lingkungan'],
            collect($rows)->pluck('k')->unique()->sort()->values()->all());
        $this->assertSame('Operator', SkkCatalog::kualifikasi(3));

        $res = $this->get(route('skk.catalog'))->assertOk()->assertHeader('ETag')->assertJsonFragment(['j' => 'Ahli Muda Grouting', 'l' => 7]);
        $this->withHeader('If-None-Match', $res->headers->get('ETag'))->get(route('skk.catalog'))->assertStatus(304);
    }

    public function test_five_skk_each_need_and_keep_their_own_barcode(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['role' => 'talenta']);
        $rows = [
            $this->row('Ahli Muda Grouting', 7), $this->row('Operator Grouting', 3), $this->row('Pelaksana Lapangan Pekerjaan Grouting', 5),
        ];

        // The third row has no image: only that row is flagged.
        $this->actingAs($user)->post('/profil', $this->payload($rows, [0 => $this->qr(), 1 => $this->qr()]))
            ->assertSessionHasErrors('skk_barcode.2')->assertSessionDoesntHaveErrors(['skk_barcode.0', 'skk_barcode.1']);
        $this->assertNull(Talent::where('user_id', $user->id)->first());
        $this->assertSame([], Storage::disk('local')->allFiles('skk-barcodes'));

        $this->post('/profil', $this->payload($rows, [$this->qr(), $this->qr(), $this->qr()]))->assertSessionHasNoErrors();
        $talent = Talent::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(3, $talent->certifications()->count());
        $this->assertSame('Ahli Muda Grouting', $talent->headline);
        $this->assertCount(3, Storage::disk('local')->allFiles('skk-barcodes'));

        // Keep two rows by id (barcodes stay), drop one, add a new one with its own image.
        $certs = $talent->certifications()->get()->keyBy('jabatan_kerja');
        $keep = [
            $this->row('Ahli Muda Grouting', 7, ['cert_id' => $certs['Ahli Muda Grouting']->id]),
            $this->row('Operator Grouting', 3, ['cert_id' => $certs['Operator Grouting']->id]),
            $this->row('Ahli Madya Grouting', 8, ['cert_id' => '']),
        ];
        $this->post('/profil', $this->payload($keep, [2 => $this->qr()]))->assertSessionHasNoErrors();
        $after = $talent->certifications()->get()->keyBy('jabatan_kerja');
        $this->assertSame(['Ahli Madya Grouting', 'Ahli Muda Grouting', 'Operator Grouting'], $after->keys()->sort()->values()->all());
        $this->assertSame($certs['Operator Grouting']->barcode_path, $after['Operator Grouting']->barcode_path);
        $this->assertTrue($after['Ahli Madya Grouting']->hasBarcode());
        $this->assertCount(3, Storage::disk('local')->allFiles('skk-barcodes'), 'the dropped row\'s image is deleted');
        $this->assertSame('Ahli Madya Grouting', $talent->fresh()->headline);

        // Another talent's certificate id is not a way to borrow a barcode.
        $this->post('/profil', $this->payload([$this->row('Ahli Muda Grouting', 7, ['cert_id' => 999999])]))->assertSessionHasErrors('skk_barcode.0');
    }

    public function test_more_than_five_is_refused_and_the_form_offers_the_picker(): void
    {
        $user = User::factory()->create(['role' => 'talenta']);
        $six = array_map(fn ($l) => $this->row('Ahli Muda Grouting', $l), [1, 2, 3, 4, 5, 6]);
        $this->actingAs($user)->post('/profil', $this->payload($six))->assertSessionHasErrors(['skk' => 'SKK paling banyak 5.']);

        $this->get(route('profile.edit'))->assertOk()->assertSee('Tambah SKK')->assertSee('skkPicker', false)
            ->assertSee('skk-jabatan.json?v='.SkkCatalog::version(), false);
    }
}
