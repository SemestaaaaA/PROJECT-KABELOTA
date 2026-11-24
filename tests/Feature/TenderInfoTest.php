<?php

namespace Tests\Feature;

use App\Filament\Resources\TenderInfos\Pages\CreateTenderInfo;
use App\Filament\Resources\TenderInfos\Pages\ListTenderInfos;
use App\Models\TenderInfo;
use App\Models\User;
use App\Support\TenderInfoImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Papan Info Tender: SIRUP packages for Sulawesi Tengah, entered by the admin, public and information only. */
class TenderInfoTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function info(array $over = []): TenderInfo
    {
        return TenderInfo::create($over + [
            'nama_paket' => 'Peningkatan Jalan Ruas Tentena - Pendolo', 'instansi' => 'Pemerintah Daerah Kabupaten Poso',
            'satuan_kerja' => 'Dinas PUPR', 'lokasi' => 'Poso', 'pagu' => 2500000000, 'jenis_pengadaan' => 'Pekerjaan Konstruksi',
            'metode_pemilihan' => 'Tender', 'tahun_anggaran' => 2026, 'kode_rup' => '51234567',
        ]);
    }

    public function test_public_board_lists_published_packages_with_source_and_filters(): void
    {
        $this->info();
        $this->info(['nama_paket' => 'Rehabilitasi Irigasi Gumbasa', 'lokasi' => 'Sigi', 'kode_rup' => '51230000', 'jenis_pengadaan' => 'Jasa Konsultansi']);
        $this->info(['nama_paket' => 'Paket Disembunyikan', 'kode_rup' => '1', 'is_published' => false]);

        $this->get(route('info-tender.index'))->assertOk()
            ->assertSee('Peningkatan Jalan Ruas Tentena')->assertSee('Rp2.500.000.000')->assertSee('Data: SIRUP LKPP')
            ->assertSee(TenderInfo::SIRUP_SEARCH, false)->assertDontSee('Paket Disembunyikan')
            ->assertDontSee('Lamar')->assertDontSee('payment_proof');
        $this->get(route('info-tender.index', ['lokasi' => 'Sigi']))->assertSee('Rehabilitasi Irigasi Gumbasa')->assertDontSee('Peningkatan Jalan Ruas');
        $this->get(route('info-tender.index', ['q' => 'gumbasa']))->assertSee('Rehabilitasi Irigasi Gumbasa')->assertDontSee('Peningkatan Jalan Ruas');
        $this->get('/')->assertSee(route('info-tender.index'), false);
    }

    public function test_csv_import_recognises_sirup_columns_and_updates_by_kode_rup(): void
    {
        $this->info();
        $csv = tempnam(sys_get_temp_dir(), 'ti');
        file_put_contents($csv, "\xEF\xBB\xBFKode RUP;Nama Paket;K/L/PD;Satuan Kerja;Pagu;Metode Pemilihan;Tahun Anggaran;Link\n"
            ."51234567;Peningkatan Jalan Ruas Tentena - Pendolo (Lanjutan);Pemerintah Daerah Kabupaten Poso;Dinas PUPR;Rp 3.000.000.000,00;Tender;2026;https://sirup.inaproc.id/sirup/rup/detail/51234567\n"
            ."51239999;Pembangunan Jembatan Lalong;Pemerintah Daerah Kabupaten Morowali Utara;Dinas PUPR;850000000;Tender Cepat;2026;https://contoh.com/x\n"
            .";;;;;;;\n"
            ."51238888;;Tanpa nama;;;;;\n");

        $r = TenderInfoImport::fromCsv($csv);
        $this->assertSame(['created' => 1, 'updated' => 1, 'skipped' => 1], array_intersect_key($r, ['created' => 0, 'updated' => 0, 'skipped' => 0]));
        $this->assertSame(2, TenderInfo::count());
        $old = TenderInfo::where('kode_rup', '51234567')->sole();
        $this->assertSame(3000000000, $old->pagu);
        $this->assertStringStartsWith('https://sirup.inaproc.id/', $old->sourceUrl());
        $new = TenderInfo::where('kode_rup', '51239999')->sole();
        $this->assertSame('Morowali Utara', $new->lokasi);
        $this->assertNull($new->sirup_url, 'only inaproc.id links are kept');
        $this->assertSame(TenderInfo::SIRUP_SEARCH, $new->sourceUrl());
        $this->assertSame('Provinsi Sulawesi Tengah', TenderInfoImport::lokasi('Dinas Bina Marga Provinsi Sulawesi Tengah'));
    }

    public function test_admin_creates_an_entry_and_only_admins_reach_the_resource(): void
    {
        $this->actingAs(User::where('role', 'admin')->firstOrFail());
        $this->get(ListTenderInfos::getUrl())->assertOk();
        Livewire::test(CreateTenderInfo::class)->fillForm([
            'nama_paket' => 'Pengawasan Gedung RSUD', 'instansi' => 'Pemerintah Kota Palu', 'lokasi' => 'Palu', 'tahun_anggaran' => 2026,
            'sirup_url' => 'https://contoh.com/palsu',
        ])->call('create')->assertHasFormErrors(['sirup_url']);
        Livewire::test(CreateTenderInfo::class)->fillForm([
            'nama_paket' => 'Pengawasan Gedung RSUD', 'instansi' => 'Pemerintah Kota Palu', 'lokasi' => 'Palu', 'tahun_anggaran' => 2026,
        ])->call('create')->assertHasNoFormErrors();
        $this->assertTrue(TenderInfo::where('nama_paket', 'Pengawasan Gedung RSUD')->exists());

        $this->actingAs(User::factory()->create(['role' => 'talenta']))->get(ListTenderInfos::getUrl())->assertForbidden();
    }
}
