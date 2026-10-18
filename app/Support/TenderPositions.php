<?php

namespace App\Support;

use App\Models\JobPosting;
use App\Models\Tender;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Positions of a War Tender: their validation rules and the one writer of the position rows (job_postings with
 * tender_id). Everything a talent or a list relies on is decided here, never taken from the form: status,
 * price, package, audience (from the kelompok), location, days, description.
 */
final class TenderPositions
{
    /** Suggestions for Pendidikan (free text is allowed). */
    public const EDUCATION = ['SMA/SMK', 'D3 Teknik Sipil', 'D4 Teknik Sipil', 'S1 Teknik Sipil', 'S1 Arsitektur', 'S1 Teknik Mesin', 'S1 Teknik Elektro', 'S1 Teknik Lingkungan', 'S2 Teknik Sipil'];

    /** Keys a posted row may carry; anything else fails validation. */
    public const FIELDS = ['group', 'title', 'education', 'skk_field', 'skk_level', 'experience_years', 'quota'];

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'positions' => ['required', 'array', 'min:1', 'max:'.Tender::MAX_POSITIONS],
            'positions.*' => ['required', 'array:'.implode(',', self::FIELDS)],
            'positions.*.group' => ['required', 'string', Rule::in(array_keys(Tender::GROUPS))],
            'positions.*.title' => ['required', 'string', 'max:140'],
            'positions.*.education' => ['nullable', 'string', 'max:120'],
            'positions.*.skk_field' => ['nullable', 'string', 'max:160', 'required_with:positions.*.skk_level'],
            'positions.*.skk_level' => ['nullable', Rule::in(array_keys(Tender::SKK_LEVELS))],
            'positions.*.experience_years' => ['nullable', 'integer', 'between:0,40'],
            'positions.*.quota' => ['required', 'integer', 'between:1,'.Tender::MAX_POSITIONS],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'positions.required' => 'Tambahkan minimal satu posisi.',
            'positions.min' => 'Tambahkan minimal satu posisi.',
            'positions.max' => 'Satu tender paling banyak '.Tender::MAX_POSITIONS.' posisi.',
            'positions.array' => 'Daftar posisi tidak valid.',
            'positions.*.array' => 'Isian posisi tidak valid.',
            'positions.*.required' => 'Isian posisi tidak valid.',
            'positions.*.group.in' => 'Kelompok posisi tidak dikenal.',
            'positions.*.group.required' => 'Kelompok posisi tidak dikenal.',
            'positions.*.title.required' => 'Nama posisi wajib diisi.',
            'positions.*.title.max' => 'Nama posisi paling panjang 140 karakter.',
            'positions.*.education.max' => 'Pendidikan paling panjang 120 karakter.',
            'positions.*.skk_field.max' => 'Bidang SKK paling panjang 160 karakter.',
            'positions.*.skk_field.required_with' => 'Isi bidang SKK, atau pilih Non SKK.',
            'positions.*.skk_level.in' => 'Pilih jenjang Muda, Madya, Utama, atau Non SKK.',
            'positions.*.experience_years.integer' => 'Isi pengalaman dengan angka tahun.',
            'positions.*.experience_years.between' => 'Pengalaman antara 0 dan 40 tahun.',
            'positions.*.quota.required' => 'Isi kuota, minimal 1 orang.',
            'positions.*.quota.integer' => 'Isi kuota dengan angka.',
            'positions.*.quota.between' => 'Kuota antara 1 dan '.Tender::MAX_POSITIONS.' orang.',
        ];
    }

    /** People asked for: the sum of the quotas of validated rows. */
    public static function headcount(array $rows): int
    {
        return (int) collect($rows)->sum(fn (array $row) => (int) ($row['quota'] ?? 1));
    }

    /**
     * Replace the positions of an editable tender (draf or perlu_revisi: never live, so no applications hang on
     * them). Rows are stored kelompok first, then in form order; sort_order runs across the whole tender.
     */
    public static function sync(Tender $tender, array $rows): void
    {
        $rank = array_flip(array_keys(Tender::GROUPS));
        $rows = array_values($rows);
        // usort is stable (PHP 8): inside a kelompok the form order stays.
        usort($rows, fn (array $a, array $b) => ($rank[$a['group']] ?? 99) <=> ($rank[$b['group']] ?? 99));

        DB::transaction(function () use ($tender, $rows) {
            $tender->positions()->delete();

            foreach ($rows as $i => $row) {
                $group = (string) $row['group'];
                $level = filled($row['skk_level'] ?? null) ? (int) $row['skk_level'] : null;
                $years = filled($row['experience_years'] ?? null) ? (int) $row['experience_years'] : null;

                $position = new JobPosting([
                    'company_id' => $tender->company_id,
                    'title' => trim((string) $row['title']),
                    'group' => $group,
                    'education' => filled($row['education'] ?? null) ? trim((string) $row['education']) : null,
                    // Non SKK: no bidang either.
                    'skk_field' => $level && filled($row['skk_field'] ?? null) ? trim((string) $row['skk_field']) : null,
                    'skk_level' => $level,
                    'experience_years' => $years,
                    'quota' => max(1, (int) ($row['quota'] ?? 1)),
                    'sort_order' => $i,
                    // Mirrors for the existing posting cards and filters (W3 reuses them).
                    'min_jenjang' => $level,
                    'min_experience' => $years,
                    // Decided here, not by the form.
                    'package' => Tender::GROUP_PACKAGE[$group],
                    'audience' => Tender::audienceFor($group),
                    'status' => JobPosting::TENDER_DRAFT,
                    'price' => 0,
                    'days' => $tender->days,
                    'location' => $tender->location,
                    'description' => $tender->description,
                    'duration_months' => 0, // the tender has no contract length; W3 shows the tender instead
                    'closes_at' => today()->addDays($tender->days), // placeholder; approval (W2) sets the real date
                ]);
                $position->tender_id = $tender->id;
                $position->save();
            }
        });

        $tender->unsetRelation('positions');
    }
}
