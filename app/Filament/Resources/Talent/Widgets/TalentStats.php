<?php

namespace App\Filament\Resources\Talent\Widgets;

use App\Models\Talent;
use App\Support\Package;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class TalentStats extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        $c = Talent::query()
            ->selectRaw('count(*) as total')
            ->selectRaw("sum(case when type = 'alumni' then 1 else 0 end) as alumni")
            ->selectRaw("sum(case when type = 'mahasiswa' then 1 else 0 end) as students")
            ->selectRaw("sum(case when availability = 'tersedia' then 1 else 0 end) as available")
            ->selectRaw('sum(case when cv_path is not null then 1 else 0 end) as with_cv')
            ->toBase()->first();

        $total = (int) $c->total;
        $withCv = (int) $c->with_cv;
        // Same condition as the "SKK perlu dicek" tab and filter (Talent::skkQueue).
        $queue = Package::has('skk_verification') ? Talent::skkQueue()->count() : null;

        return array_values(array_filter([
            Stat::make('Total talenta', $total)
                ->description((int) $c->alumni.' alumni · '.(int) $c->students.' mahasiswa')
                ->icon(Heroicon::OutlinedUserGroup),
            Stat::make('Tersedia', (int) $c->available)
                ->description('siap bekerja sekarang')
                ->icon(Heroicon::OutlinedCheckCircle),
            $queue === null ? null : Stat::make('SKK perlu dicek', $queue)
                ->description($queue ? 'cocokkan barcode dengan situs LPJK' : 'tidak ada antrean')
                ->color($queue ? 'warning' : 'gray')
                ->icon(Heroicon::OutlinedIdentification),
            Stat::make('Punya CV', ($total ? round($withCv / $total * 100) : 0).'%')
                ->description("$withCv dari $total")
                ->icon(Heroicon::OutlinedDocumentText),
        ]));
    }
}
