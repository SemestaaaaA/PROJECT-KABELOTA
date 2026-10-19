<?php

namespace App\Filament\Resources\ProfileListingPurchases\Widgets;

use App\Filament\Widgets\Chart;
use App\Models\ProfileListing;
use App\Models\ProfileListingPurchase;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ProfileListingStats extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        $waiting = ProfileListingPurchase::where('status', 'menunggu')->count();
        // The stored price (what was paid), so a later price change does not rewrite the month.
        $revenue = (int) ProfileListingPurchase::where('status', 'disetujui')
            ->whereBetween('approved_at', [now()->startOfMonth(), now()->endOfMonth()])->sum('price');

        return [
            Stat::make('Menunggu verifikasi', $waiting)
                ->description($waiting ? 'bukti transfer perlu dicek' : 'tidak ada antrean')
                ->color($waiting ? 'warning' : 'gray')
                ->icon(Heroicon::OutlinedClock),
            Stat::make('Sedang tayang', ProfileListing::active()->count())
                ->description('profil talenta berlencana Tayang')
                ->icon(Heroicon::OutlinedMegaphone),
            Stat::make('Pendapatan tayang bulan ini', Chart::rupiah($revenue))
                ->description('dari paket yang disetujui '.now()->translatedFormat('F Y'))
                ->icon(Heroicon::OutlinedCurrencyDollar),
        ];
    }
}
