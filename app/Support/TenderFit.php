<?php

namespace App\Support;

use App\Models\Certification;
use App\Models\JobPosting;
use App\Models\Talent;

/**
 * How a talent compares with the requirements of one tender position (Tender Proyek, war_tender). Informational
 * only: it never blocks applying (the audience rule does that). Only requirements the position sets are checked;
 * only certificates still valid count. Expects $talent->certifications loaded.
 */
final class TenderFit
{
    private const LABELS = [
        'skk' => ['Sesuai SKK', 'Belum memenuhi SKK'],
        'jenjang' => ['Jenjang cukup', 'Belum memenuhi jenjang'],
        'pengalaman' => ['Pengalaman cukup', 'Belum memenuhi pengalaman'],
    ];

    /** @return list<array{key: string, ok: bool, label: string}> */
    public static function checks(JobPosting $position, Talent $talent): array
    {
        $certs = $talent->certifications->filter(fn (Certification $c) => $c->expires_at?->gte(today()));
        $checks = [];

        if (filled($position->skk_field)) {
            $field = mb_strtolower(trim($position->skk_field));
            $checks['skk'] = $certs->contains(fn (Certification $c) => mb_strtolower(trim($c->jabatan_kerja)) === $field);
        }
        if ($position->skk_level) {
            $checks['jenjang'] = (int) $certs->max('jenjang') >= $position->skk_level;
        }
        if ($position->experience_years) {
            $checks['pengalaman'] = (int) $talent->experienceYears() >= $position->experience_years;
        }

        return array_map(fn (string $key, bool $ok) => ['key' => $key, 'ok' => $ok, 'label' => self::LABELS[$key][$ok ? 0 : 1]], array_keys($checks), $checks);
    }
}
