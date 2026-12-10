<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu paket pengadaan di Papan Info Tender (/info-tender). Hanya informasi: diambil admin dari SIRUP LKPP untuk
 * Sulawesi Tengah, tanpa lamaran atau pembayaran. Setiap entri menautkan sumber aslinya.
 */
class TenderInfo extends Model
{
    protected $guarded = [];

    /** Kabupaten/kota di Sulawesi Tengah, plus satker tingkat provinsi. */
    public const LOKASI = [
        'Provinsi Sulawesi Tengah', 'Palu', 'Sigi', 'Donggala', 'Parigi Moutong', 'Poso', 'Tojo Una-Una', 'Morowali',
        'Morowali Utara', 'Banggai', 'Banggai Kepulauan', 'Banggai Laut', 'Tolitoli', 'Buol',
    ];

    public const JENIS = ['Pekerjaan Konstruksi', 'Jasa Konsultansi', 'Barang', 'Jasa Lainnya', 'Terintegrasi'];

    public const METODE = ['Tender', 'Tender Cepat', 'Seleksi', 'Pengadaan Langsung', 'Penunjukan Langsung', 'E-Purchasing', 'Dikecualikan'];

    /** Halaman pencarian SIRUP, dipakai kalau entri tidak punya tautan paket sendiri. */
    public const SIRUP_SEARCH = 'https://sirup.inaproc.id/sirup/caripaketctr/index';

    protected function casts(): array
    {
        return ['pagu' => 'integer', 'tahun_anggaran' => 'integer', 'is_published' => 'boolean'];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    public function sourceUrl(): string
    {
        return $this->sirup_url ?: self::SIRUP_SEARCH;
    }

    public function paguLabel(): string
    {
        return $this->pagu ? 'Rp'.number_format($this->pagu, 0, ',', '.') : '-';
    }
}
