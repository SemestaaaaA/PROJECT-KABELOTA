<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Which features this client instance bought (config kabelota.package, env KABELOTA_PACKAGE). A feature outside
 * the package is absent, not shown as locked: views wrap it in @feature, routes use the `feature:<key>` middleware
 * (404), Filament hides it through canAccess()/visible(). Read on every call, so config()->set() switches it in tests.
 * Add-ons (['tier' => ..., 'addon' => true]) also need their key in KABELOTA_ADDONS (config kabelota.addons).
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
        $entry = config('kabelota.features.'.$feature);
        $minimum = is_array($entry) ? ($entry['tier'] ?? null) : $entry;
        $rank = is_string($minimum) ? array_search($minimum, self::TIERS, true) : false;

        if ($rank === false) {
            if (app()->environment(['local', 'testing'])) {
                throw new InvalidArgumentException("Fitur paket tidak dikenal: {$feature}. Daftarkan di config/kabelota.php > features.");
            }

            return false;
        }

        if (array_search(self::current(), self::TIERS, true) < $rank) {
            return false;
        }

        return ! self::isAddon($feature) || self::addonEnabled($feature);
    }

    /** Feature keys sold separately (entries written as ['tier' => ..., 'addon' => true]). */
    public static function addonKeys(): array
    {
        return array_keys(array_filter((array) config('kabelota.features'), fn ($entry) => is_array($entry) && ! empty($entry['addon'])));
    }

    public static function isAddon(string $feature): bool
    {
        return in_array($feature, self::addonKeys(), true);
    }

    /** Add-ons listed in KABELOTA_ADDONS ("*" = all). Their tier is checked separately by has(). */
    public static function enabledAddons(): array
    {
        $listed = self::listedAddons();

        return in_array('*', $listed, true) ? self::addonKeys() : array_values(array_intersect(self::addonKeys(), $listed));
    }

    /** KABELOTA_ADDONS entries that are not an add-on key (typos; kabelota:preflight warns). */
    public static function unknownAddons(): array
    {
        return array_values(array_diff(self::listedAddons(), [...self::addonKeys(), '*']));
    }

    private static function addonEnabled(string $feature): bool
    {
        return in_array($feature, self::enabledAddons(), true);
    }

    /** @return list<string> */
    private static function listedAddons(): array
    {
        $addons = config('kabelota.addons');
        $addons = is_string($addons) ? explode(',', $addons) : (array) $addons;

        return array_values(array_filter(array_map(fn ($key) => strtolower(trim((string) $key)), $addons)));
    }

    private static function configured(): string
    {
        return strtolower(trim((string) config('kabelota.package')));
    }
}
