<?php

namespace App\Support;

use App\Models\Certification;
use App\Models\JobPosting;
use App\Models\Talent;
use App\Models\TalentEducation;

/**
 * How a talent compares with the requirements of one tender position (Tender Proyek, war_tender). Informational
 * only: it never blocks applying (the audience rule does that). Only requirements the position sets are checked;
 * only certificates still valid count, and with skk_verification only a verified SKK. Pendidikan: a finished study (with a graduation year) of the same or a
 * higher jenjang whose jurusan matches. Jenjang order (config education_levels): Vokasi < D3 < D4 < S1 < S2 < S3,
 * so D4 (Sarjana Terapan) meets a D3 requirement but not S1, and Vokasi (D1/D2) meets neither. Expects $talent->certifications and $talent->educations loaded.
 */
final class TenderFit
{
    private const LABELS = [
        'pendidikan' => ['Pendidikan sesuai', 'Belum memenuhi pendidikan'],
        'skk' => ['Sesuai SKK', 'Belum memenuhi SKK'],
        'jenjang' => ['Jenjang cukup', 'Belum memenuhi jenjang'],
        'skk_unverified' => ['SKK belum diverifikasi', 'SKK belum diverifikasi'],
        'pengalaman' => ['Pengalaman cukup', 'Belum memenuhi pengalaman'],
    ];

    /** @return list<array{key: string, ok: bool, label: string}> */
    public static function checks(JobPosting $position, Talent $talent): array
    {
        $certs = $talent->certifications->filter(fn (Certification $c) => $c->expires_at?->gte(today()));
        $checks = [];

        if (filled($position->education) && ($ok = self::education($position->education, $talent)) !== null) {
            $checks['pendidikan'] = $ok;
        }
        if ((filled($position->skk_field) || $position->skk_level) && $certs->isNotEmpty() && ! $talent->skkCounts()) {
            // Not checked by the admin yet (or rejected): the SKK cannot vouch for a requirement.
            $checks['skk_unverified'] = false;
        } else {
            if (filled($position->skk_field)) {
                $field = mb_strtolower(trim($position->skk_field));
                $checks['skk'] = $certs->contains(fn (Certification $c) => mb_strtolower(trim($c->jabatan_kerja)) === $field);
            }
            if ($position->skk_level) {
                $checks['jenjang'] = (int) $certs->max('jenjang') >= $position->skk_level;
            }
        }
        if ($position->experience_years) {
            $checks['pengalaman'] = (int) $talent->experienceYears() >= $position->experience_years;
        }

        return array_map(fn (string $key, bool $ok) => ['key' => $key, 'ok' => $ok, 'label' => self::LABELS[$key][$ok ? 0 : 1]], array_keys($checks), $checks);
    }

    /** Whether the talent meets a Pendidikan text; null when the text names no jenjang we can read. */
    public static function education(string $requirement, Talent $talent): ?bool
    {
        $options = self::parseEducation($requirement);
        if ($options === null) {
            return null;
        }
        if ($options === []) {
            return true; // STM/SMK/SMA: every talent is at least a university student.
        }
        $done = $talent->educations->filter(fn (TalentEducation $e) => $e->graduation_year !== null);

        return collect($options)->contains(fn (array $o) => $done->contains(fn (TalentEducation $e) => $e->rank() >= TalentEducation::rankOf($o['level'])
            && ($o['major'] === '' || str_contains(self::norm($e->major), $o['major']) || str_contains($o['major'], self::norm($e->major)))));
    }

    /**
     * "S1 Teknik Sipil/Arsitektur" to [[S1, teknik sipil], [S1, arsitektur]]: alternatives split on "/", "," and
     * "atau"; one without its own jenjang takes the previous one. [] = only a school level (STM/SMK/SMA); null =
     * nothing readable.
     *
     * @return list<array{level: string, major: string}>|null
     */
    public static function parseEducation(string $requirement): ?array
    {
        $text = self::norm($requirement);
        // "Sarjana Terapan" is D4; D1/D2 and "vokasi" are Vokasi.
        $text = preg_replace('/\bsarjana terapan\b/u', 'd4', $text) ?? $text;
        $levels = ['vokasi' => 'Vokasi', 'd1' => 'Vokasi', 'd-1' => 'Vokasi', 'd2' => 'Vokasi', 'd-2' => 'Vokasi',
            'd3' => 'D3', 'd-3' => 'D3', 'diii' => 'D3', 'd4' => 'D4', 'd-4' => 'D4', 'div' => 'D4', 'd-iv' => 'D4',
            's1' => 'S1', 's-1' => 'S1', 's2' => 'S2', 's-2' => 'S2', 's3' => 'S3', 's-3' => 'S3'];
        $pattern = '/\b(vokasi|d-?[1-4]|d ?iii|d[ -]iv|s-?[123])\b/u';
        if (! preg_match($pattern, $text)) {
            return preg_match('/\b(sma|smk|stm|slta|sederajat)\b/u', $text) ? [] : null;
        }

        $options = [];
        $level = null;
        // Parenthesised notes ("diutamakan S2") are hints, not requirements.
        $text = preg_replace('/\([^)]*\)/u', ' ', $text) ?? $text;
        foreach (preg_split('/\s*(?:\/|,|\batau\b)\s*/u', $text) ?: [] as $part) {
            if (preg_match($pattern, $part, $m)) {
                $level = $levels[str_replace(' ', '', $m[1])] ?? $levels[$m[1]] ?? $levels[str_replace(' ', '-', $m[1])];
                $part = preg_replace($pattern, ' ', $part) ?? '';
            }
            $major = self::norm(preg_replace('/\b(minimal|min|jurusan|program studi|prodi|sederajat)\b\.?/u', ' ', $part) ?? '');
            if (preg_match('/^(sma|smk|stm|slta)$/u', $major)) {
                return []; // a school level is accepted, so any talent qualifies
            }
            if ($level !== null) {
                $options[] = ['level' => $level, 'major' => $major];
            }
        }

        return $options ?: null;
    }

    private static function norm(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', mb_strtolower($text)) ?? '');
    }
}
