<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\JobPostings\JobPostingResource;
use App\Filament\Resources\Talent\TalentResource;
use App\Filament\Resources\Tenders\TenderResource;
use App\Models\Company;
use App\Models\JobPosting;
use App\Models\ProfileListing;
use App\Models\Talent;
use App\Models\Tender;
use App\Support\Package;
use Filament\Widgets\Widget;

/** A few real health numbers. A comparison is shown only when the period before has data to compare against. */
class HealthNumbers extends Widget
{
    use Concerns\OnlyOnProDashboard;

    protected static ?int $sort = 2;

    protected string $view = 'filament.widgets.health-numbers';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    /** @return list<array{label: string, value: int, note: string, url: ?string}> */
    public function metrics(): array
    {
        $week = now()->subDays(7);
        $before = now()->subDays(14);

        $newTalents = Talent::where('created_at', '>=', $week)->count();
        $newCompanies = Company::where('created_at', '>=', $week)->count();
        $closingSoon = JobPosting::open()->whereDate('closes_at', '<=', today()->addDays(7))->count();

        $metrics = [
            ['label' => 'Talenta baru 7 hari', 'value' => $newTalents,
                'note' => self::compare($newTalents, Talent::where('created_at', '>=', $before)->where('created_at', '<', $week)->count()),
                'url' => TalentResource::getUrl('index')],
            ['label' => 'Lowongan aktif', 'value' => JobPosting::open()->count(),
                'note' => $closingSoon ? "$closingSoon berakhir dalam 7 hari" : 'Tidak ada yang berakhir dalam 7 hari',
                'url' => JobPostingResource::getUrl('index')],
            TenderResource::canAccess() ? ['label' => 'Tender aktif', 'value' => Tender::live()->count(),
                'note' => 'Sedang tayang sekarang', 'url' => TenderResource::getUrl('index')] : null,
            ['label' => 'Perusahaan baru 7 hari', 'value' => $newCompanies,
                'note' => self::compare($newCompanies, Company::where('created_at', '>=', $before)->where('created_at', '<', $week)->count()),
                'url' => CompanyResource::getUrl('index')],
            Package::has('paid_listing') ? ['label' => 'Tayang profil berjalan', 'value' => ProfileListing::active()->distinct()->count('talent_id'),
                'note' => 'Talenta dengan tayang aktif', 'url' => null] : null,
        ];

        return array_values(array_filter($metrics));
    }

    /** Text against the 7 days before; says plainly when there is nothing to compare. */
    public static function compare(int $now, int $before): string
    {
        if ($before === 0) {
            return 'Belum ada pembanding (7 hari sebelumnya kosong)';
        }
        if ($now === $before) {
            return 'Sama dengan 7 hari sebelumnya';
        }
        $pct = (int) round(abs($now - $before) / $before * 100);

        return ($now > $before ? 'Naik ' : 'Turun ').$pct.'% dari '.$before.' di 7 hari sebelumnya';
    }

    protected function getViewData(): array
    {
        return ['metrics' => $this->metrics()];
    }
}
