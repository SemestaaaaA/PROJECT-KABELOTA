<?php

namespace App\Support;

/**
 * PHP2Shell (CVE-2026-109618 and CVE-2026-109619): unauthenticated remote code execution, fixed in the PHP releases
 * below (21 Oct 2026). Branches older than 8.2 get no official fix. Raise MINIMUM when a newer security release ships.
 */
class PhpPatch
{
    /** Lowest patched release per minor branch. */
    public const MINIMUM = ['8.5' => '8.5.12', '8.4' => '8.4.27', '8.3' => '8.3.36', '8.2' => '8.2.35'];

    /** @return array{ok: bool, message: string} */
    public static function status(?string $version = null): array
    {
        $version ??= PHP_VERSION;
        $branch = implode('.', array_slice(explode('.', $version), 0, 2));
        $minimum = self::MINIMUM[$branch] ?? null;

        if ($minimum === null) {
            return version_compare($branch, '8.5', '>')
                ? ['ok' => true, 'message' => "PHP $version (cabang lebih baru dari yang tercatat, cek rilis keamanan terbaru)"]
                : ['ok' => false, 'message' => "PHP $version tidak mendapat patch PHP2Shell resmi; pakai 8.3.36 atau lebih baru"];
        }

        return version_compare($version, $minimum, '>=')
            ? ['ok' => true, 'message' => "PHP $version sudah memuat patch PHP2Shell"]
            : ['ok' => false, 'message' => "PHP $version RENTAN PHP2Shell (CVE-2026-109618/109619); butuh $minimum atau lebih baru"];
    }
}
