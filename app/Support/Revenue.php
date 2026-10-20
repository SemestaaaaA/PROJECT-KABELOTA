<?php

namespace App\Support;

use App\Filament\Resources\Tenders\Widgets\TenderStats;
use App\Models\JobCreditPurchase;
use App\Models\JobPosting;
use App\Models\ProfileListingPurchase;
use App\Models\Tender;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Money that came in, per month and per source, from what each approved order stored when it was paid
 * (never today's price list). A source is listed when its feature is in the package or it has revenue in the window.
 */
final class Revenue
{
    public const SOURCES = [
        'lowongan' => 'Lowongan',
        'kredit' => 'Bundel kredit',
        'tender' => 'Tender',
        'tayang' => 'Tayang profil',
    ];

    /**
     * @return array{months: Collection<int, array{month: CarbonImmutable, total: int, sources: array<string, int>}>, sources: array<string, string>}
     */
    public static function monthly(int $count = 8): array
    {
        $first = CarbonImmutable::now()->startOfMonth()->subMonths($count - 1);

        $rows = [
            'lowongan' => JobPosting::whereNotNull('approved_at')->where('approved_at', '>=', $first)->get(['price', 'approved_at']),
            'kredit' => JobCreditPurchase::where('status', 'disetujui')->where('approved_at', '>=', $first)->get(['price', 'approved_at']),
            'tender' => Tender::whereIn('status', TenderStats::APPROVED)->where('approved_at', '>=', $first)->get(['price', 'approved_at']),
            'tayang' => ProfileListingPurchase::where('status', 'disetujui')->where('approved_at', '>=', $first)->get(['price', 'approved_at']),
        ];
        $features = ['lowongan' => true, 'kredit' => Package::has('job_bundle'), 'tender' => Package::has('war_tender'), 'tayang' => Package::has('paid_listing')];

        $months = collect(range(0, $count - 1))->map(function (int $i) use ($first, $rows) {
            $start = $first->addMonths($i);
            $end = $start->addMonth();
            $sources = collect($rows)->map(fn (Collection $set) => (int) $set->filter(fn ($r) => $r->approved_at >= $start && $r->approved_at < $end)->sum('price'))->all();

            return ['month' => $start, 'total' => array_sum($sources), 'sources' => $sources];
        });

        $sources = collect(self::SOURCES)->filter(fn (string $label, string $key) => $features[$key] || $rows[$key]->isNotEmpty())->all();

        return ['months' => $months, 'sources' => $sources];
    }
}
