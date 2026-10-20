<?php

namespace App\Support;

use App\Models\Talent;
use Illuminate\Support\Collection;

/** Which talent holds the best value per comparison row (Bandingkan talenta). Ties share the mark; if everyone is equal nobody is marked. */
class TalentComparison
{
    /** Row key => [label, closure returning a sortable score (higher is better)]. */
    public static function scored(bool $skkCheck): array
    {
        $rows = [
            'pendidikan' => ['Pendidikan tertinggi', fn (Talent $t) => $t->highestEducation()?->rank() ?? 0],
            'jenjang' => ['Jenjang SKK', fn (Talent $t) => (int) ($t->primaryCertification?->jenjang ?? 0)],
        ];
        if ($skkCheck) {
            $rows['skk'] = ['Status SKK', fn (Talent $t) => $t->isSkkVerified() ? 1 : 0];
        }

        return $rows + [
            'pengalaman' => ['Pengalaman', fn (Talent $t) => $t->isAlumni() ? ($t->experienceYears() ?? 0) : 0],
            'ketersediaan' => ['Ketersediaan', fn (Talent $t) => ['tersedia' => 2, 'terikat_kontrak' => 1][$t->availability?->value ?? $t->availability] ?? 0],
            'keahlian' => ['Keahlian software', fn (Talent $t) => count($t->skills ?? [])],
        ];
    }

    /**
     * @param  Collection<int, Talent>  $talents
     * @return array<string, list<int>> row key => ids of the talents holding the best value
     */
    public static function best(Collection $talents, bool $skkCheck): array
    {
        $best = [];
        foreach (self::scored($skkCheck) as $key => [, $score]) {
            $scores = $talents->mapWithKeys(fn (Talent $t) => [$t->id => $score($t)]);
            $max = $scores->max();
            $best[$key] = $max > 0 && $scores->unique()->count() > 1 ? $scores->filter(fn ($s) => $s === $max)->keys()->all() : [];
        }

        return $best;
    }
}
