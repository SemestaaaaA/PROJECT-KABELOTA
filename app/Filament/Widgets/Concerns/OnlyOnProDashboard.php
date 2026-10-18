<?php

namespace App\Filament\Widgets\Concerns;

use App\Support\Package;

/** Analytics widgets of the bento dashboard: only in a package with `admin_dashboard`. */
trait OnlyOnProDashboard
{
    public static function canView(): bool
    {
        return Package::has('admin_dashboard') && parent::canView();
    }
}
