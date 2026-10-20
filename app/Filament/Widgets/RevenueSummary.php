<?php

namespace App\Filament\Widgets;

use App\Support\Revenue;
use Filament\Widgets\Widget;

/** "Pendapatan": this month against last month, eight months of bars and the split by source. Real approved orders only. */
class RevenueSummary extends Widget
{
    use Concerns\OnlyOnProDashboard;

    protected static ?int $sort = 3;

    protected string $view = 'filament.widgets.revenue-summary';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    /** @return array<string, mixed> */
    public function summary(): array
    {
        $data = Revenue::monthly(8);
        $months = $data['months'];
        $current = $months->last();
        $previous = $months[$months->count() - 2];
        $max = max(1, $months->max('total'));
        $diff = $current['total'] - $previous['total'];

        return [
            'months' => $months->map(fn (array $m) => $m + ['height' => round($m['total'] / $max * 100, 1), 'is_current' => $m['month']->equalTo($current['month'])])->all(),
            'total' => $current['total'],
            'previous_total' => $previous['total'],
            'previous_name' => $previous['month']->translatedFormat('F'),
            'diff' => $diff,
            'percent' => $previous['total'] > 0 ? (int) round(abs($diff) / $previous['total'] * 100) : null,
            'sources' => collect($data['sources'])->map(fn (string $label, string $key) => [
                'label' => $label,
                'amount' => $current['sources'][$key],
                'share' => $current['total'] > 0 ? (int) round($current['sources'][$key] / $current['total'] * 100) : null,
            ])->values()->all(),
            'any' => $months->sum('total') > 0,
        ];
    }

    protected function getViewData(): array
    {
        return ['r' => $this->summary()];
    }
}
