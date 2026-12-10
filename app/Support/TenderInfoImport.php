<?php

namespace App\Support;

use App\Models\TenderInfo;
use App\Models\User;

/**
 * Impor CSV untuk Papan Info Tender. Admin menyalin hasil pencarian SIRUP (Sulawesi Tengah) ke spreadsheet, lalu
 * menyimpannya sebagai CSV. Judul kolom dikenali longgar (mis. "Kode RUP", "Nama Paket", "Satuan Kerja", "Pagu").
 * Baris dengan Kode RUP yang sudah ada diperbarui, bukan digandakan. Tidak ada pengambilan otomatis dari SIRUP.
 */
final class TenderInfoImport
{
    public const MAX_ROWS = 2000;

    private const COLUMNS = [
        'kode_rup' => ['kode rup', 'kode', 'kode paket', 'id paket', 'id rup'],
        'nama_paket' => ['nama paket', 'paket', 'nama pekerjaan'],
        'instansi' => ['k/l/pd', 'klpd', 'instansi', 'nama k/l/pd', 'kementerian/lembaga/pd'],
        'satuan_kerja' => ['satuan kerja', 'satker', 'nama satuan kerja'],
        'lokasi' => ['lokasi', 'lokasi pekerjaan', 'kabupaten/kota', 'kab/kota', 'wilayah'],
        'pagu' => ['pagu', 'pagu (rp)', 'total pagu', 'nilai pagu', 'pagu anggaran'],
        'jenis_pengadaan' => ['jenis pengadaan', 'jenis'],
        'metode_pemilihan' => ['metode pemilihan', 'metode', 'metode pengadaan', 'cara pengadaan'],
        'sumber_dana' => ['sumber dana', 'dana'],
        'waktu_pemilihan' => ['waktu pemilihan', 'pemilihan', 'jadwal pemilihan', 'waktu pemilihan penyedia'],
        'tahun_anggaran' => ['tahun anggaran', 'tahun', 'ta'],
        'sirup_url' => ['link', 'tautan', 'url', 'link sirup'],
    ];

    /** @return array{created: int, updated: int, skipped: int, problems: list<string>} */
    public static function fromCsv(string $path, ?User $admin = null): array
    {
        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'problems' => []];
        $fh = fopen($path, 'r');
        if (! $fh) {
            $result['problems'][] = 'Berkas tidak bisa dibuka.';

            return $result;
        }
        $first = (string) fgets($fh);
        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first);
        $delim = substr_count($first, ';') > substr_count($first, ',') ? ';' : (substr_count($first, "\t") > substr_count($first, ',') ? "\t" : ',');
        $map = self::mapHeader(str_getcsv($first, $delim, '"', ''));
        if (! isset($map['nama_paket'], $map['instansi'])) {
            fclose($fh);
            $result['problems'][] = 'Kolom "Nama Paket" dan "K/L/PD" (atau "Instansi") wajib ada di baris judul.';

            return $result;
        }

        $line = 1;
        while (($cells = fgetcsv($fh, 0, $delim, '"', '')) !== false) {
            $line++;
            if ($line > self::MAX_ROWS + 1) {
                $result['problems'][] = 'Hanya '.self::MAX_ROWS.' baris pertama yang diimpor.';
                break;
            }
            if (count(array_filter($cells, fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            $row = [];
            foreach ($map as $field => $i) {
                $row[$field] = trim(preg_replace('/\s+/u', ' ', (string) ($cells[$i] ?? '')));
            }
            $data = self::normalise($row);
            if ($data === null) {
                $result['skipped']++;
                $result['problems'][] = "Baris {$line}: nama paket atau instansi kosong, dilewati.";

                continue;
            }
            $existing = $data['kode_rup'] ? TenderInfo::where('kode_rup', $data['kode_rup'])->first() : null;
            if ($existing) {
                $existing->update($data);
                $result['updated']++;
            } else {
                TenderInfo::create($data + ['created_by' => $admin?->id]);
                $result['created']++;
            }
        }
        fclose($fh);
        $result['problems'] = array_slice($result['problems'], 0, 20);

        return $result;
    }

    /** @param list<string> $header @return array<string, int> */
    private static function mapHeader(array $header): array
    {
        $map = [];
        foreach ($header as $i => $h) {
            $h = mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $h)));
            foreach (self::COLUMNS as $field => $aliases) {
                if (! isset($map[$field]) && in_array($h, $aliases, true)) {
                    $map[$field] = $i;
                }
            }
        }

        return $map;
    }

    /** @param array<string, string> $row */
    public static function normalise(array $row): ?array
    {
        $nama = mb_substr($row['nama_paket'] ?? '', 0, 500);
        $instansi = mb_substr($row['instansi'] ?? '', 0, 200);
        if ($nama === '' || $instansi === '') {
            return null;
        }
        $url = $row['sirup_url'] ?? '';
        $year = (int) preg_replace('/\D/', '', $row['tahun_anggaran'] ?? '');

        return [
            'kode_rup' => mb_substr(preg_replace('/\s+/', '', $row['kode_rup'] ?? ''), 0, 40) ?: null,
            'nama_paket' => $nama,
            'instansi' => $instansi,
            'satuan_kerja' => mb_substr($row['satuan_kerja'] ?? '', 0, 200) ?: null,
            'lokasi' => self::lokasi(($row['lokasi'] ?? '').' '.($row['satuan_kerja'] ?? '').' '.$instansi),
            'pagu' => self::rupiah($row['pagu'] ?? ''),
            'jenis_pengadaan' => mb_substr($row['jenis_pengadaan'] ?? '', 0, 60) ?: null,
            'metode_pemilihan' => mb_substr($row['metode_pemilihan'] ?? '', 0, 80) ?: null,
            'sumber_dana' => mb_substr($row['sumber_dana'] ?? '', 0, 60) ?: null,
            'waktu_pemilihan' => mb_substr($row['waktu_pemilihan'] ?? '', 0, 60) ?: null,
            'tahun_anggaran' => $year >= 2000 && $year <= 2100 ? $year : now()->year,
            'sirup_url' => preg_match('#^https://([a-z0-9-]+\.)*inaproc\.id/#i', $url) ? mb_substr($url, 0, 500) : null,
        ];
    }

    /** "Rp 1.250.000.000,00" or "1250000000" -> 1250000000. */
    public static function rupiah(string $value): ?int
    {
        $v = preg_replace('/[,.]\d{1,2}$/', '', trim($value));
        $digits = preg_replace('/\D/', '', (string) $v);

        return $digits === '' ? null : (int) substr($digits, 0, 18);
    }

    /** Matches the longest kabupaten/kota name found in the text ("Kab. Morowali Utara" -> Morowali Utara). */
    public static function lokasi(string $text): string
    {
        $text = mb_strtolower($text);
        $names = array_values(array_diff(TenderInfo::LOKASI, ['Provinsi Sulawesi Tengah']));
        usort($names, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        foreach ($names as $name) {
            if (str_contains($text, mb_strtolower($name)) || ($name === 'Tolitoli' && str_contains($text, 'toli-toli'))) {
                return $name;
            }
        }

        return 'Provinsi Sulawesi Tengah';
    }
}
