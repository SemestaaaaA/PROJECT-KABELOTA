<?php

namespace App\Support;

use App\Enums\Availability;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** The /talenta filter whitelist, shared by the talent search and saved searches (saved_searches add-on). */
class TalentFilters
{
    /** Keys a saved search keeps: the filters themselves, not the view mode. */
    public const SAVED_KEYS = ['q', 'tipe', 'konsentrasi', 'jabatan', 'pendidikan', 'jenjang', 'pengalaman', 'lokasi', 'status', 'terverifikasi', 'direkomendasikan', 'urut'];

    public static function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:80'],
            'tipe' => ['nullable', Rule::in(['alumni', 'mahasiswa'])],
            'konsentrasi' => ['nullable', 'string', ProfileChoices::rule('concentration')],
            'jabatan' => ['nullable', 'string', ProfileChoices::rule('jabatan_kerja')],
            'pendidikan' => ['nullable', 'string', Rule::in(array_keys(config('kabelota.education_levels')))],
            'jenjang' => ['nullable', 'array'],
            'jenjang.*' => [Rule::in(array_keys(config('kabelota.jenjang')))],
            'pengalaman' => ['nullable', 'integer', 'min:0', 'max:40'],
            'lokasi' => ['nullable', 'string', ProfileChoices::rule('location')],
            'status' => ['nullable', 'array'],
            'status.*' => [Rule::enum(Availability::class)],
            'view' => ['nullable', Rule::in(['grid', 'list'])],
            'terverifikasi' => ['nullable', 'boolean'],
            'direkomendasikan' => ['nullable', 'boolean'],
            'tayang' => ['nullable', 'boolean'],
            'urut' => ['nullable', Rule::in(['relevan', 'jenjang', 'pengalaman', 'terbaru'])],
        ];
    }

    /** Filters that belong to a feature outside the package are dropped (the search ignores them). */
    public static function forPackage(array $filters): array
    {
        if (! Package::has('skk_verification')) {
            unset($filters['terverifikasi']);
        }
        if (! Package::has('endorsement')) {
            unset($filters['direkomendasikan']);
        }
        if (! Package::has('paid_listing')) {
            unset($filters['tayang']);
        }

        return $filters;
    }

    /** Whitelisted, valid, non-empty saved-search filters; invalid or unknown keys are dropped, never an error. */
    public static function clean(array $input): array
    {
        $input = array_intersect_key($input, array_flip(self::SAVED_KEYS));
        $validator = Validator::make($input, array_intersect_key(self::rules(), array_flip([...self::SAVED_KEYS, 'jenjang.*', 'status.*'])));
        $bad = collect($validator->errors()->keys())->map(fn (string $key) => explode('.', $key)[0])->unique()->all();
        $input = array_diff_key($input, array_flip($bad));

        $clean = [];
        foreach (self::SAVED_KEYS as $key) {
            $value = $input[$key] ?? null;
            if (is_array($value)) {
                $value = array_values(array_unique(array_map('strval', $value)));
            }
            if ($value !== null && $value !== '' && $value !== []) {
                $clean[$key] = $value;
            }
        }

        return self::forPackage($clean);
    }

    public static function summary(array $filters): string
    {
        $parts = array_filter([
            isset($filters['q']) ? '"'.$filters['q'].'"' : null,
            ['alumni' => 'Alumni', 'mahasiswa' => 'Mahasiswa'][$filters['tipe'] ?? ''] ?? null,
            $filters['konsentrasi'] ?? null,
            $filters['jabatan'] ?? null,
            isset($filters['pendidikan']) ? 'Pendidikan '.$filters['pendidikan'] : null,
            isset($filters['jenjang']) ? 'SKK '.implode('/', $filters['jenjang']) : null,
            isset($filters['pengalaman']) ? 'Pengalaman '.$filters['pengalaman'].'+ thn' : null,
            $filters['lokasi'] ?? null,
            isset($filters['status']) ? collect($filters['status'])->map(fn ($s) => Availability::tryFrom($s)?->label() ?? $s)->implode('/') : null,
            ! empty($filters['terverifikasi']) ? 'SKK terverifikasi' : null,
            ! empty($filters['direkomendasikan']) ? 'Direkomendasikan HMTS' : null,
        ]);

        return $parts ? implode(', ', $parts) : 'Semua talenta';
    }
}
