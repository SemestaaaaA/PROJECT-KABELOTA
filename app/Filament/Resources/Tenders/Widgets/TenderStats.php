<?php

namespace App\Filament\Resources\Tenders\Widgets;

use App\Filament\Widgets\Chart;
use App\Models\Tender;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class TenderStats extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    protected static bool $isLazy = false;

    /** Approved at some point: what counts as paid revenue. */
    public const APPROVED = ['aktif', 'ditutup', 'kedaluwarsa'];

    protected function getStats(): array
    {
        $counts = Tender::query()->whereIn('status', ['menunggu', 'perlu_revisi', 'aktif'])
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $waiting = (int) ($counts['menunggu'] ?? 0);
        // The stored price (what was paid), so a later price change does not rewrite the month.
        $revenue = (int) Tender::whereIn('status', self::APPROVED)
            ->whereBetween('approved_at', [now()->startOfMonth(), now()->endOfMonth()])->sum('price');

        return [
            Stat::make('Menunggu verifikasi', $waiting)
                ->description($waiting ? 'bukti bayar dan dokumen perlu dicek' : 'tidak ada antrean')
                ->color($waiting ? 'warning' : 'gray')
                ->icon(Heroicon::OutlinedClock),
            Stat::make('Perlu revisi', (int) ($counts['perlu_revisi'] ?? 0))
                ->description('menunggu perbaikan perusahaan')
                ->icon(Heroicon::OutlinedPencilSquare),
            Stat::make('Aktif', (int) ($counts['aktif'] ?? 0))
                ->description('tender sedang tayang')
                ->icon(Heroicon::OutlinedSignal),
            Stat::make('Pendapatan tender bulan ini', Chart::rupiah($revenue))
                ->description('dari tender yang disetujui '.now()->translatedFormat('F Y'))
                ->icon(Heroicon::OutlinedCurrencyDollar),
        ];
    }
}
