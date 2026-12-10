<?php

namespace App\Support;

/**
 * Daftar jabatan kerja SKK Konstruksi (BNSP/LPJK) dari matriks P3SM, sheet "S1. S_SKK_Kons_BNSP_Rev (2)".
 * Setiap baris: j = jabatan, l = jenjang KKNI (1-9), k = klasifikasi, s = subklasifikasi.
 * Form profil memuatnya sekali lewat route skk.catalog lalu menyaring di browser.
 */
class SkkCatalog
{
    private const FILE = 'data/skk-jabatan.json';

    /** @var list<array{j: string, l: int, k: string, s: string}>|null */
    private static ?array $rows = null;

    /** @return list<array{j: string, l: int, k: string, s: string}> */
    public static function rows(): array
    {
        return self::$rows ??= json_decode((string) file_get_contents(resource_path(self::FILE)), true) ?: [];
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_column(self::rows(), 'j');
    }

    public static function find(?string $jabatan): ?array
    {
        foreach (self::rows() as $r) {
            if ($r['j'] === $jabatan) {
                return $r;
            }
        }

        return null;
    }

    /** Ahli (7-9), Teknisi/Analis (4-6), Operator (1-3). */
    public static function kualifikasi(int $jenjang): string
    {
        return match (true) {
            $jenjang >= 7 => 'Ahli',
            $jenjang >= 4 => 'Teknisi/Analis',
            default => 'Operator',
        };
    }

    /** Versi file untuk ETag dan cache-busting. */
    public static function version(): string
    {
        return substr(sha1_file(resource_path(self::FILE)) ?: '0', 0, 12);
    }
}
