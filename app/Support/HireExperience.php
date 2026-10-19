<?php

namespace App\Support;

use App\Models\JobApplication;
use App\Models\RecruitmentOffer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * "Tambahkan ke pengalaman" (feature hire_to_experience): copies a taken job offer into the talent's projects
 * (alumni: Riwayat pekerjaan, mahasiswa: Riwayat organisasi dan kerja praktik), at most once per hiring record.
 * Values are cut to the profile builder limits so the row survives the next profile save unchanged.
 */
class HireExperience
{
    /** Same limits as ProfileController::store (projects.*). */
    private const LIMITS = ['name' => 160, 'position' => 80, 'location' => 80, 'description' => 400];

    public static function startDate(RecruitmentOffer|JobApplication $record): Carbon
    {
        return $record->job_offer_start_date ?? $record->{$record::ANSWERED_AT} ?? $record->updated_at;
    }

    /** The profile only accepts years up to the current one; a start in a later year waits. */
    public static function blockedReason(RecruitmentOffer|JobApplication $record): ?string
    {
        $year = self::startDate($record)->year;

        return $year > now()->year ? 'Bisa ditambahkan mulai 1 Januari '.$year : null;
    }

    public static function sectionLabel(bool $alumni): string
    {
        return $alumni ? 'Riwayat pekerjaan' : 'Riwayat organisasi dan kerja praktik';
    }

    /** True when the project row was created now, false when this hire was already added. */
    public static function add(RecruitmentOffer|JobApplication $record): bool
    {
        return DB::transaction(function () use ($record) {
            // Claim the record first: a double click or a second tab finds the marker set and adds nothing.
            $claimed = $record->newQuery()->whereKey($record->getKey())->where('status', 'diambil')
                ->whereNull('experience_added_at')->update(['experience_added_at' => now()]);
            if ($claimed === 0) {
                return false;
            }

            $record->talent->projects()->create(self::attributes($record));

            return true;
        });
    }

    /** @return array<string, mixed> */
    public static function attributes(RecruitmentOffer|JobApplication $record): array
    {
        $start = self::startDate($record);
        $location = $record instanceof JobApplication ? $record->jobPosting?->location : $record->company?->city;

        return [
            'name' => self::cut($record->companyName(), 'name'),
            'position' => self::cut($record->job_offer_position ?: $record->title(), 'position'),
            'location' => self::cut(filled($location) ? $location : '-', 'location'),
            'year_start' => $start->year,
            'year_end' => null,
            'description' => self::cut('Mulai bekerja '.$start->translatedFormat('j F Y').'. Diterima lewat Kabelota.', 'description'),
            // Same placeholders the profile builder writes, so a later profile save changes nothing.
            'client' => '',
            'contractor' => '-',
        ];
    }

    private static function cut(string $value, string $field): string
    {
        return rtrim(mb_substr(trim($value), 0, self::LIMITS[$field]));
    }
}
