<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Tenders\Widgets\TenderStats;
use App\Models\JobCreditPurchase;
use App\Models\JobPosting;
use App\Models\Tender;
use App\Support\JobPrices;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;

class RevenueChart extends ChartWidget
{
    use Concerns\OnlyOnProDashboard;

    protected static ?int $sort = 4;

    protected ?string $heading = 'Pendapatan per bulan';

    protected ?string $maxHeight = '260px';

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 2];

    public function getDescription(): ?string
    {
        $year = (int) JobPosting::whereNotNull('approved_at')->whereYear('approved_at', now()->year)->sum('price')
            + (int) JobCreditPurchase::where('status', 'disetujui')->whereYear('approved_at', now()->year)->sum('price')
            + (int) Tender::whereIn('status', TenderStats::APPROVED)->whereYear('approved_at', now()->year)->sum('price');

        return '6 bulan terakhir, per paket, dari lowongan dan tender yang sudah disetujui admin. Total tahun ini '.Chart::rupiah($year).'.';
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $months = Chart::months(6);
        $jobs = JobPosting::whereNotNull('approved_at')->where('approved_at', '>=', $months->first())->get(['package', 'price', 'approved_at']);

        $datasets = collect(JobPrices::packages())->keys()->values()->map(fn ($key, $i) => [
            'label' => JobPrices::label($key),
            'data' => $months->map(fn ($m) => $jobs->where('package', $key)
                ->filter(fn ($j) => $j->approved_at >= $m && $j->approved_at < $m->addMonth())->sum(fn ($j) => $j->paidPrice()))->all(),
            'backgroundColor' => Chart::PALETTE[$i],
            'borderRadius' => 4,
            'borderSkipped' => 'bottom',
            'borderWidth' => 0,
        ]);

        // Approved credit bundles as their own series (shown when there are any, even after a downgrade).
        $bundles = JobCreditPurchase::where('status', 'disetujui')->where('approved_at', '>=', $months->first())->get(['price', 'approved_at']);
        if ($bundles->isNotEmpty()) {
            $datasets->push([
                'label' => 'Bundel kredit',
                'data' => $months->map(fn ($m) => $bundles->filter(fn ($b) => $b->approved_at >= $m && $b->approved_at < $m->addMonth())->sum('price'))->all(),
                'backgroundColor' => Chart::PALETTE[3],
                'borderRadius' => 4,
                'borderSkipped' => 'bottom',
                'borderWidth' => 0,
            ]);
        }

        // Tender Proyek paid once per tender (stored price), counted in the month it was approved.
        $tenders = Tender::whereIn('status', TenderStats::APPROVED)->where('approved_at', '>=', $months->first())->get(['price', 'approved_at']);
        if ($tenders->isNotEmpty()) {
            $datasets->push([
                'label' => 'Tender Proyek',
                'data' => $months->map(fn ($m) => $tenders->filter(fn ($t) => $t->approved_at >= $m && $t->approved_at < $m->addMonth())->sum('price'))->all(),
                'backgroundColor' => Chart::PALETTE[4],
                'borderRadius' => 4,
                'borderSkipped' => 'bottom',
                'borderWidth' => 0,
            ]);
        }
        $datasets = $datasets->all();

        return ['datasets' => $datasets, 'labels' => $months->map(fn ($m) => $m->translatedFormat('M Y'))->all()];
    }

    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
        {
            plugins: {
                legend: { display: true, position: 'bottom' },
                tooltip: { callbacks: { label: (c) => `${c.dataset.label}: Rp${c.parsed.y.toLocaleString('id-ID')}` } },
            },
            scales: {
                x: { stacked: true, grid: { display: false } },
                y: { stacked: true, beginAtZero: true, ticks: { callback: (v) => 'Rp' + (v / 1000).toLocaleString('id-ID') + 'rb' } },
            },
        }
        JS);
    }
}
