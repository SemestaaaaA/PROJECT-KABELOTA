<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Which features this client instance bought (config kabelota.package, env KABELOTA_PACKAGE). A feature outside
 * the package is absent, not shown as locked: views wrap it in @feature, routes use the `feature:<key>` middleware
 * (404), Filament hides it through canAccess()/visible(). Read on every call, so config()->set() switches it in tests.
 */
class Package
{
    /** Lowest first. */
    public const TIERS = ['basic', 'standard', 'pro'];

    public const LABELS = ['basic' => 'Basic', 'standard' => 'Standard', 'pro' => 'Pro'];

    /** The configured package. Empty or unknown values fail closed to basic (kabelota:preflight flags them). */
    public static function current(): string
    {
        $package = self::configured();

        return in_array($package, self::TIERS, true) ? $package : self::TIERS[0];
    }

    /** False when KABELOTA_PACKAGE is empty or not one of basic, standard, pro. */
    public static function valid(): bool
    {
        return in_array(self::configured(), self::TIERS, true);
    }

    public static function label(): string
    {
        return self::LABELS[self::current()];
    }

    /**
     * True when the current package includes $feature. An unknown key is a typo: it throws in local and testing so
     * it is caught early, and is simply off in production (never a 500 for visitors).
     */
    public static function has(string $feature): bool
    {
        $minimum = config('kabelota.features.'.$feature);
        $rank = is_string($minimum) ? array_search($minimum, self::TIERS, true) : false;

        if ($rank === false) {
            if (app()->environment(['local', 'testing'])) {
                throw new InvalidArgumentException("Fitur paket tidak dikenal: {$feature}. Daftarkan di config/kabelota.php > features.");
            }

            return false;
        }

        return array_search(self::current(), self::TIERS, true) >= $rank;
    }

    private static function configured(): string
    {
        return strtolower(trim((string) config('kabelota.package')));
    }
}
