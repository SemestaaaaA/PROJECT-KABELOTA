<?php

namespace App\Support;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

/**
 * "Lainnya (isi sendiri)" in the talent profile, same contract as the Tender form (TenderPositions): a select
 * value is a known option or OTHER, the typed text comes in {field}_other and is cleaned before validation.
 * The final text is stored in the usual column; "custom" is derived as "not in the config list".
 */
final class ProfileChoices
{
    public const OTHER = TenderPositions::OTHER;

    /** Longest free text per field. */
    public const LIMITS = ['city' => 60, 'location' => 60, 'concentration' => 60, 'jabatan_kerja' => 150, 'major' => 120, 'institution' => 120, 'skill' => 40];

    /** Most extra software a talent may type. */
    public const MAX_CUSTOM_SKILLS = 5;

    /** @return list<string> */
    public static function options(string $field): array
    {
        return array_values(array_map('strval', match ($field) {
            'city', 'location' => config('kabelota.locations'),
            'concentration' => config('kabelota.concentrations'),
            'jabatan_kerja' => array_unique([...SkkCatalog::names(), ...array_keys(config('kabelota.jabatan_kerja'))]),
            'major' => config('kabelota.majors'),
            'skills' => config('kabelota.skills'),
        }));
    }

    /** Known option or OTHER. */
    public static function rule(string $field): In
    {
        return Rule::in([...self::options($field), self::OTHER]);
    }

    public static function isKnown(string $field, ?string $value): bool
    {
        return in_array((string) $value, self::options($field), true);
    }

    /** A stored value as the form opens it: [select value, free text]. */
    public static function toForm(string $field, ?string $stored): array
    {
        $stored = (string) $stored;

        return $stored === '' || self::isKnown($field, $stored) ? [$stored, ''] : [self::OTHER, $stored];
    }

    /** Validated select + free text to the stored value. */
    public static function resolve(?string $value, ?string $other): ?string
    {
        return match ((string) $value) {
            self::OTHER => (string) $other,
            '' => null,
            default => $value,
        };
    }

    public static function clean(mixed $text): mixed
    {
        return is_string($text) ? TenderPositions::cleanText($text) : $text;
    }

    /**
     * "Plaxis, GeoStudio" to ['Plaxis', 'GeoStudio']: split on commas, semicolons and new lines, cleaned, empty and
     * repeated items dropped (case-insensitive). An item that is a known skill becomes that option.
     *
     * @return list<string>
     */
    public static function parseSkills(mixed $text): array
    {
        if (! is_string($text)) {
            return [];
        }
        $known = collect(self::options('skills'))->keyBy(fn (string $s) => mb_strtolower($s));
        $items = [];
        foreach (preg_split('/[,;\r\n]+/u', $text) ?: [] as $item) {
            $item = TenderPositions::cleanText($item);
            if ($item !== '') {
                $items[mb_strtolower($item)] ??= $known[mb_strtolower($item)] ?? $item;
            }
        }

        return array_values($items);
    }

    /** Custom items of a stored skills list (not in config). @return list<string> */
    public static function customSkills(?array $skills): array
    {
        return array_values(array_filter($skills ?? [], fn ($s) => ! self::isKnown('skills', (string) $s)));
    }
}
