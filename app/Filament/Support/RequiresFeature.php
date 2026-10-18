<?php

namespace App\Filament\Support;

use App\Support\Package;

/**
 * For Filament pages of a package feature: outside the package the page does not exist (404, checked before
 * Filament's own 403) and its menu entry is gone. The page defines `protected static string $feature`.
 */
trait RequiresFeature
{
    public static function canAccess(array $parameters = []): bool
    {
        return Package::has(static::$feature) && parent::canAccess($parameters);
    }

    public function mountCanAuthorizeAccess(): void
    {
        abort_unless(Package::has(static::$feature), 404);
        parent::mountCanAuthorizeAccess();
    }

    public function hydrateCanAuthorizeAccess(): void
    {
        abort_unless(Package::has(static::$feature), 404);
        parent::hydrateCanAuthorizeAccess();
    }
}
