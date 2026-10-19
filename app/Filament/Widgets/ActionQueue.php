<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\ContactMessages\ContactMessageResource;
use App\Filament\Resources\JobPostings\JobPostingResource;
use App\Filament\Resources\Talent\TalentResource;
use App\Models\Certification;
use App\Models\Company;
use App\Models\ContactMessage;
use App\Models\JobPosting;
use App\Models\Talent;
use App\Support\Package;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** What the admin has to act on today, oldest item first. */
class ActionQueue extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $heading = 'Perlu tindakan';

    protected ?string $description = 'Klik kartu untuk membuka antreannya. Usia menunjukkan item yang paling lama menunggu.';

    protected ?string $pollingInterval = '60s';

    protected int|string|array $columnSpan = ['default' => 'full', 'md' => 2, 'xl' => 2];

    // Rendered with the page: these are the first things the admin needs to see.
    protected static bool $isLazy = false;

    // 2x2 inside its half-width bento tile.
    protected function getColumns(): int
    {
        return 2;
    }

    protected function getStats(): array
    {
        $stats = array_values(array_filter([
            $this->queue('Verifikasi perusahaan', Company::where('status', 'menunggu'), Heroicon::OutlinedBuildingOffice2,
                CompanyResource::getUrl('index', ['filters' => ['status' => ['value' => 'menunggu']]])),
            $this->queue('Bukti transfer lowongan', JobPosting::where('status', 'menunggu_verifikasi'), Heroicon::OutlinedBanknotes,
                JobPostingResource::getUrl('index', ['filters' => ['status' => ['value' => 'menunggu_verifikasi']]])),
            // Counted on the SKK rows (one per talent), so "Tertua masuk" is when the SKK was filled in.
            Package::has('skk_verification') ? $this->queue('SKK perlu dicek', Certification::whereIn('talent_id', Talent::skkQueue()->select('id')), Heroicon::OutlinedIdentification,
                TalentResource::getUrl('index', ['tab' => 'skk'])) : null,
            $this->queue('Pesan kontak 7 hari', ContactMessage::where('created_at', '>=', now()->subWeek()), Heroicon::OutlinedChatBubbleLeftRight,
                ContactMessageResource::getUrl('index'), warn: false),
        ]));

        // 2x2 tile: with an odd number of cards (no SKK verification in the package) the last one fills its row.
        if (count($stats) % 2 === 1) {
            $stats[array_key_last($stats)]->extraAttributes(['style' => 'grid-column: 1 / -1']);
        }

        return $stats;
    }

    private function queue(string $label, Builder $query, Heroicon $icon, string $url, bool $warn = true): Stat
    {
        $count = (clone $query)->count();
        $oldest = $count ? (clone $query)->oldest()->value('created_at') : null;

        return Stat::make($label, $count)
            ->icon($icon)
            ->description($count ? 'Tertua masuk '.Carbon::parse($oldest)->diffForHumans() : 'Tidak ada antrean')
            ->descriptionIcon($count ? Heroicon::OutlinedClock : Heroicon::OutlinedCheckCircle)
            ->color($count ? ($warn ? 'warning' : 'info') : 'success')
            ->url($url);
    }
}
