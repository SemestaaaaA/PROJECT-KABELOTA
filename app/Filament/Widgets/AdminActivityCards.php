<?php

namespace App\Filament\Widgets;

use App\Support\AdminTeam;
use App\Support\Package;
use Filament\Widgets\Widget;

/** "Aktivitas admin": one card per admin account, plus a placeholder while the HMTS admin has no account yet. */
class AdminActivityCards extends Widget
{
    protected static ?int $sort = 4;

    protected string $view = 'filament.widgets.admin-activity-cards';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    public static function canView(): bool
    {
        return Package::has('admin_profile') && parent::canView();
    }

    protected function getViewData(): array
    {
        return [
            'cards' => AdminTeam::cards(auth()->user()),
            'missingHmts' => ! AdminTeam::hasLabel('HMTS'),
        ];
    }
}
