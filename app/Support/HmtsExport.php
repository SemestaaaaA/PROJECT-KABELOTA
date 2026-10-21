<?php

namespace App\Support;

use App\Models\Talent;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV of alumni for the HMTS alumni records. Only visible alumni; never documents or the SKK number.
 * Email and phone only when kabelota.hmts_export_contacts is on (default on), the admin ticks the toggle for that export,
 * and then only for talents who consented.
 */
class HmtsExport
{
    public static function contactsAllowed(): bool
    {
        return (bool) config('kabelota.hmts_export_contacts');
    }

    /** @param array{only_consent?: bool, only_skk?: bool, only_members?: bool, contacts?: bool} $options */
    public static function query(array $options): Builder
    {
        return Talent::query()
            ->where('type', 'alumni')->where('is_visible', true)
            ->with('educations')
            ->when($options['only_consent'] ?? true, fn (Builder $q) => $q->where('hmts_share_consent', true))
            ->when($options['only_skk'] ?? false, fn (Builder $q) => $q->whereNotNull('skk_verified_at'))
            ->when($options['only_members'] ?? false, fn (Builder $q) => $q->where('hmts_status', '!=', 'pasif'))
            ->orderBy('name');
    }

    /** @return list<string> */
    public static function headers(bool $contacts): array
    {
        return array_merge(
            ['Nama', 'Tahun lulus', 'Konsentrasi', 'Status keanggotaan', 'Jabatan HMTS'],
            $contacts ? ['Email', 'Telepon'] : [],
        );
    }

    /** @return list<string> */
    public static function row(Talent $t, bool $contacts): array
    {
        $row = [
            $t->name,
            (string) ($t->graduation_year ?? $t->educations->max('graduation_year') ?? ''),
            (string) $t->concentration,
            (string) (config('kabelota.hmts_statuses')[$t->hmts_status] ?? ''),
            (string) $t->hmts_position,
        ];
        if ($contacts) {
            $row[] = (string) $t->email;
            $row[] = (string) $t->phone;
        }

        return $row;
    }

    /** A cell starting with = + - @ tab or CR would run as a formula in Excel; a leading ' keeps it text. */
    public static function safe(string $cell): string
    {
        return preg_match('/^[=+\-@\t\r]/', $cell) ? "'".$cell : $cell;
    }

    public static function download(array $options): StreamedResponse
    {
        $contacts = self::contactsAllowed() && ($options['contacts'] ?? false) && ($options['only_consent'] ?? true);

        return response()->streamDownload(function () use ($options, $contacts) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, self::headers($contacts), ',', '"', '');
            self::query($options)->chunk(200, function ($talents) use ($out, $contacts) {
                foreach ($talents as $t) {
                    fputcsv($out, array_map(self::safe(...), self::row($t, $contacts)), ',', '"', '');
                }
            });
            fclose($out);
        }, 'alumni-hmts-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
