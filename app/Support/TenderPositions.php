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
    /** Select value of "Lainnya (isi sendiri)": the free text then comes in {field}_other. Never stored. */
    public const OTHER = '_lainnya';

    /** Stored keys of a position row (what sync() reads and the edit form starts from). */
    public const FIELDS = ['group', 'title', 'education', 'skk_field', 'skk_level', 'experience_years', 'quota'];

    /** Dropdown fields with "Lainnya": field => longest free text (experience: a number of years). */
    public const CHOICES = ['title' => 140, 'education' => 120, 'skk_field' => 160, 'experience_years' => 40];

    /** Bidang SKK option that means "no SKK requirement", like jenjang Non SKK. */
    public const NON_SKK = 'Non SKK';

    /** Keys a posted row may carry; anything else fails validation. */
    public static function formFields(): array
    {
        return [...self::FIELDS, ...array_map(fn (string $f) => $f.'_other', array_keys(self::CHOICES))];
    }

    /**
     * Dropdown options of a choice field, from config/kabelota.php tender_options, as strings.
     *
     * @return list<string>
     */
    public static function options(string $field): array
    {
        $key = ['title' => 'positions', 'education' => 'education', 'skk_field' => 'skk_fields', 'experience_years' => 'experience'][$field];

        return array_values(array_filter(
            array_map('strval', (array) config("kabelota.tender_options.{$key}", [])),
            fn (string $option) => $option !== '' && $option !== self::OTHER,
        ));
    }

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        $choice = fn (string $field) => Rule::in([...self::options($field), self::OTHER]);
        // The free text counts only with OTHER chosen; otherwise it is dropped before it is checked.
        $other = fn (string $field) => ["exclude_unless:positions.*.{$field},".self::OTHER, 'required'];

        return [
            'positions' => ['required', 'array', 'min:1', 'max:'.Tender::MAX_POSITIONS],
            'positions.*' => ['required', 'array:'.implode(',', self::formFields())],
            'positions.*.group' => ['required', 'string', Rule::in(array_keys(Tender::GROUPS))],
            // A select value is either a known option or OTHER; anything else is tampering, never free text.
            'positions.*.title' => ['required', 'string', $choice('title')],
            'positions.*.title_other' => [...$other('title'), 'string', 'max:'.self::CHOICES['title']],
            'positions.*.education' => ['nullable', 'string', $choice('education')],
            'positions.*.education_other' => [...$other('education'), 'string', 'max:'.self::CHOICES['education']],
            'positions.*.skk_field' => ['nullable', 'string', $choice('skk_field'), 'required_with:positions.*.skk_level'],
            'positions.*.skk_field_other' => [...$other('skk_field'), 'string', 'max:'.self::CHOICES['skk_field']],
            'positions.*.skk_level' => ['nullable', Rule::in(array_keys(Tender::SKK_LEVELS))],
            'positions.*.experience_years' => ['nullable', $choice('experience_years')],
            'positions.*.experience_years_other' => [...$other('experience_years'), 'integer', 'between:0,'.self::CHOICES['experience_years']],
            'positions.*.quota' => ['required', 'integer', 'between:1,'.Tender::MAX_POSITIONS],
        ];
    }

    /**
     * Clean the free texts of posted rows before validation: control and invisible characters removed, spaces
     * collapsed, trimmed. Text left empty then fails required like an empty field. Other values are untouched.
     */
    public static function clean(mixed $positions): mixed
    {
        if (! is_array($positions)) {
            return $positions;
        }

        return array_map(function ($row) {
            if (! is_array($row)) {
                return $row;
            }
            foreach (array_keys(self::CHOICES) as $field) {
                if (isset($row[$field.'_other']) && is_string($row[$field.'_other'])) {
                    $row[$field.'_other'] = self::cleanText($row[$field.'_other']);
                }
            }

            return $row;
        }, $positions);
    }

    public static function cleanText(string $text): string
    {
        // Cc: control characters (tabs and new lines become spaces); Cf: zero-width and direction marks.
        $text = preg_replace('/[\p{Cc}]/u', ' ', $text) ?? '';
        $text = preg_replace('/[\p{Cf}]/u', '', $text) ?? '';

        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    /**
     * Validated form rows to stored values: OTHER becomes the typed text, a known option stays as it is, an
     * empty choice is null. Bidang "Non SKK" clears the SKK requirement.
     *
     * @return list<array<string, mixed>>
     */
    public static function resolve(array $rows): array
    {
        return array_values(array_map(function (array $row) {
            $out = ['group' => $row['group'], 'quota' => $row['quota'] ?? 1, 'skk_level' => $row['skk_level'] ?? null];
            foreach (array_keys(self::CHOICES) as $field) {
                $value = (string) ($row[$field] ?? '');
                $out[$field] = match (true) {
                    $value === self::OTHER => (string) $row[$field.'_other'],
                    $value === '' => null,
                    default => $value,
                };
            }
            if ($out['skk_field'] === self::NON_SKK) {
                $out['skk_field'] = $out['skk_level'] = null;
            }

            return $out;
        }, $rows));
    }

    /**
     * A stored row as the form opens it: each choice field is its option when known, else OTHER plus the text.
     * A row without SKK shows bidang Non SKK.
     *
     * @return array<string, string>
     */
    public static function toForm(array $row): array
    {
        $form = [];
        foreach (self::FIELDS as $field) {
            $form[$field] = isset($row[$field]) ? (string) $row[$field] : '';
        }
        foreach (array_keys(self::CHOICES) as $field) {
            $value = $form[$field];
            $known = $value === '' || in_array($value, self::options($field), true);
            $form[$field] = $known ? $value : self::OTHER;
            $form[$field.'_other'] = $known ? '' : $value;
        }
        if (array_key_exists('skk_field', $row) && $form['skk_field'] === '' && $form['skk_level'] === '' && in_array(self::NON_SKK, self::options('skk_field'), true)) {
            $form['skk_field'] = self::NON_SKK;
        }
        if ($form['quota'] === '' && array_key_exists('quota', $row)) {
            $form['quota'] = '1';
        }

        return $form;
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
            'positions.*.title.required' => 'Pilih posisi, atau pilih Lainnya lalu tulis sendiri.',
            'positions.*.title.in' => 'Pilih posisi dari daftar, atau pilih Lainnya lalu tulis sendiri.',
            'positions.*.title.string' => 'Pilih posisi dari daftar, atau pilih Lainnya lalu tulis sendiri.',
            'positions.*.title_other.required' => 'Tulis nama posisi.',
            'positions.*.title_other.string' => 'Tulis nama posisi.',
            'positions.*.title_other.max' => 'Nama posisi paling panjang 140 karakter.',
            'positions.*.education.in' => 'Pilih pendidikan dari daftar, atau pilih Lainnya lalu tulis sendiri.',
            'positions.*.education.string' => 'Pilih pendidikan dari daftar, atau pilih Lainnya lalu tulis sendiri.',
            'positions.*.education_other.required' => 'Tulis pendidikan yang diminta.',
            'positions.*.education_other.string' => 'Tulis pendidikan yang diminta.',
            'positions.*.education_other.max' => 'Pendidikan paling panjang 120 karakter.',
            'positions.*.skk_field.in' => 'Pilih bidang SKK dari daftar, atau pilih Lainnya lalu tulis sendiri.',
            'positions.*.skk_field.string' => 'Pilih bidang SKK dari daftar, atau pilih Lainnya lalu tulis sendiri.',
            'positions.*.skk_field.required_with' => 'Pilih bidang SKK, atau pilih jenjang Non SKK.',
            'positions.*.skk_field_other.required' => 'Tulis bidang SKK.',
            'positions.*.skk_field_other.string' => 'Tulis bidang SKK.',
            'positions.*.skk_field_other.max' => 'Bidang SKK paling panjang 160 karakter.',
            'positions.*.skk_level.in' => 'Pilih jenjang Muda, Madya, Utama, atau Non SKK.',
            'positions.*.experience_years.in' => 'Pilih pengalaman dari daftar, atau pilih Lainnya lalu isi angka tahun.',
            'positions.*.experience_years_other.required' => 'Isi pengalaman dalam tahun.',
            'positions.*.experience_years_other.integer' => 'Isi pengalaman dengan angka tahun.',
            'positions.*.experience_years_other.between' => 'Pengalaman antara 0 dan 40 tahun.',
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
