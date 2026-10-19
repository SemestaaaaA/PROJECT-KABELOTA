<?php

namespace App\Filament\Resources\Talent\Pages;

use App\Filament\Resources\Talent\TalentResource;
use App\Filament\Resources\Talent\Widgets\TalentStats;
use App\Models\Certification;
use App\Models\Talent;
use App\Support\Package;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListTalent extends ListRecords
{
    protected static string $resource = TalentResource::class;

    protected function getHeaderWidgets(): array
    {
        return [TalentStats::class];
    }

    /** SKK verification queue first (oldest SKK first), so the admin sees what waits for an LPJK check. */
    public function getTabs(): array
    {
        if (! Package::has('skk_verification')) {
            return [];
        }

        return [
            'skk' => Tab::make('SKK perlu dicek')->icon(Heroicon::OutlinedIdentification)
                ->badge(fn () => Talent::skkQueue()->count() ?: null)->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->skkQueue()
                    ->orderBy(Certification::selectRaw('min(created_at)')->whereColumn('talent_id', 'talents.id')))
                // Actions on a talent that just left the queue still resolve.
                ->excludeQueryWhenResolvingRecord(),
            'semua' => Tab::make('Semua talenta'),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return $this->getCachedTabs() === [] ? null : (Talent::skkQueue()->exists() ? 'skk' : 'semua');
    }
}
