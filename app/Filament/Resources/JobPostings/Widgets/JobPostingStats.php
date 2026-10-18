<?php

namespace App\Filament\Resources\JobPostings\Widgets;

use App\Filament\Widgets\Chart;
use App\Models\JobApplication;
use App\Models\JobCreditPurchase;
use App\Models\JobPosting;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class JobPostingStats extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    protected static bool $isLazy = false;

    protected function getStats(): array
    {
        $waiting = JobPosting::where('status', 'menunggu_verifikasi')->whereNotNull('payment_proof_path')->count();

        // What was paid (stored per posting), so a later price change does not rewrite the month.
        $month = [now()->startOfMonth(), now()->endOfMonth()];
        $revenue = (int) JobPosting::query()->whereBetween('approved_at', $month)->sum('price')
            // Prepaid bundles count when approved; postings paid with a credit carry price 0, so nothing is counted twice.
            + (int) JobCreditPurchase::where('status', 'disetujui')->whereBetween('approved_at', $month)->sum('price');

        return [
            Stat::make('Menunggu cek bayar', $waiting)
                ->description($waiting ? 'bukti transfer perlu dicek' : 'tidak ada antrean')
                ->color($waiting ? 'warning' : 'gray')
                ->icon(Heroicon::OutlinedBanknotes),
            Stat::make('Tayang', JobPosting::open()->count())->icon(Heroicon::OutlinedBriefcase),
            Stat::make('Pendapatan bulan ini', Chart::rupiah($revenue))
                ->description('dari lowongan dan bundel kredit yang disetujui '.now()->translatedFormat('F Y'))
                ->icon(Heroicon::OutlinedCurrencyDollar),
            Stat::make('Total pelamar', JobApplication::count())->icon(Heroicon::OutlinedInboxArrowDown),
        ];
    }
}
