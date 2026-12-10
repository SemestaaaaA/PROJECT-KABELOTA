<?php

namespace App\Support;

use App\Models\Company;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\RecruitmentOffer;
use App\Models\Tender;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Everything the company dashboard shows, computed for one company. */
class CompanyDashboardData
{
    public function __construct(public Company $company) {}

    /** @return array{items: list<array{icon: string, text: string, url: string}>, total: int} */
    public function todo(int $limit = 6): array
    {
        $items = [];

        // Tender Proyek positions are grouped per tender in tenderTodo(), never one row per position here.
        $newByJob = $this->standaloneApplications()->where('status', 'baru')->with('jobPosting')->oldest()->get()->groupBy('job_posting_id');
        foreach ($newByJob as $apps) {
            $job = $apps->first()->jobPosting;
            $items[] = ['icon' => 'ph-user-plus', 'text' => $apps->count().' pelamar baru di '.$job->title, 'url' => route('company.applicants', [$job, 'status' => 'baru'])];
        }

        foreach ($this->company->offers()->where('status', 'diterima')->with('talent')->latest('responded_at')->get() as $offer) {
            $items[] = ['icon' => 'ph-hand-heart', 'text' => Str::before($offer->talent->name, ',').' tertarik dengan tawaran '.$offer->position.'. Kirim tawaran kerja?', 'url' => route('company.offers')];
        }

        $expired = $this->company->offers()->where('status', 'kedaluwarsa')->with('talent')->get()
            ->concat($this->standaloneApplications()->where('status', 'kedaluwarsa')->with('talent')->get())
            ->sortByDesc('updated_at');
        foreach ($expired as $record) {
            $items[] = ['icon' => 'ph-hourglass-low', 'text' => 'Tawaran kerja untuk '.Str::before($record->talent->name, ',').' kedaluwarsa. Kirim ulang?', 'url' => $record->companyInboxUrl()];
        }

        return ['items' => array_slice($items, 0, $limit), 'total' => count($items)];
    }

    /** @return array{pending: int, nearest: ?Carbon, taken: int} */
    public function jobOffers(): array
    {
        $offers = $this->company->offers()->where('status', 'tawaran_kerja');
        $apps = $this->applications()->where('status', 'tawaran_kerja');
        $nearest = collect([
            (clone $offers)->where('job_offer_expires_at', '>', now())->min('job_offer_expires_at'),
            (clone $apps)->where('job_offer_expires_at', '>', now())->min('job_offer_expires_at'),
        ])->filter()->min();

        return [
            'pending' => (clone $offers)->count() + (clone $apps)->count(),
            'nearest' => $nearest ? Carbon::parse($nearest) : null,
            'taken' => $this->company->offers()->where('status', 'diambil')->count() + $this->applications()->where('status', 'diambil')->count(),
        ];
    }

    /** @return array{live: int, applicants: int, closingSoon: ?JobPosting} */
    public function jobs(): array
    {
        return [
            'live' => $this->company->jobPostings()->open()->count(),
            'applicants' => $this->applications()->whereHas('jobPosting', fn (Builder $q) => $q->open())->count(),
            'views' => (int) $this->company->jobPostings()->open()->sum('views_count'),
            'closingSoon' => $this->company->jobPostings()->open()->orderBy('closes_at')->first(),
        ];
    }

    public function openContacts(): int
    {
        // Unique talents: one person with an offer and an application is still one open contact.
        return $this->company->offers()->whereIn('status', RecruitmentOffer::CONTACT_STATUSES)->pluck('talent_id')
            ->merge($this->applications()->whereIn('status', JobApplication::CONTACT_STATUSES)->pluck('talent_id'))
            ->unique()->count();
    }

    /** @return array{verified: bool, label: string, percent: int, missing: list<string>} */
    public function profile(): array
    {
        $c = $this->company;
        $checks = ['Logo' => filled($c->logo_path), 'Tentang perusahaan' => filled($c->about), 'Website' => filled($c->website), 'NIB / SBU' => filled($c->legal_doc_path) || filled($c->nib)];

        return [
            'verified' => $c->isVerified(),
            'label' => $c->statusLabel(),
            'percent' => (int) round(count(array_filter($checks)) / count($checks) * 100),
            'missing' => array_keys(array_filter($checks, fn (bool $done) => ! $done)),
        ];
    }

    /** Action texts per application status, for tender positions. */
    private const TENDER_ACTIONS = [
        'baru' => ['ph-user-plus', '%d pelamar baru di %s', 'baru'],
        'tawaran_kerja' => ['ph-hourglass-medium', '%d tawaran kerja menunggu jawaban di %s', 'tawaran'],
        'kedaluwarsa' => ['ph-hourglass-low', '%d tawaran kerja kedaluwarsa di %s, kirim ulang?', 'selesai'],
    ];

    /**
     * Tender Proyek actions, one group per live tender (an accordion row on the dashboard and on Tender Saya):
     * counts for the closed row, and one line per position and kind of action when opened. Tenders without an
     * action are left out. Empty outside the war_tender package.
     *
     * @return array<int, array{tender: Tender, new: int, pending: int, expired: int, rows: list<array{icon: string, text: string, url: string}>}>
     */
    public function tenderTodo(): array
    {
        if (! Package::has('war_tender')) {
            return [];
        }

        $counts = JobApplication::query()->whereIn('status', array_keys(self::TENDER_ACTIONS))
            ->whereHas('jobPosting', fn (Builder $q) => $q->where('company_id', $this->company->id)->whereNotNull('tender_id')->where('status', 'aktif'))
            ->selectRaw('job_posting_id, status, count(*) as total')->groupBy('job_posting_id', 'status')->get()
            ->groupBy('job_posting_id');
        if ($counts->isEmpty()) {
            return [];
        }

        $groups = [];
        $positions = JobPosting::withoutGlobalScope(JobPosting::STANDALONE)->with('tender')->whereKey($counts->keys())
            ->orderBy('tender_id')->orderBy('sort_order')->orderBy('id')->get();
        foreach ($positions as $position) {
            foreach ($counts[$position->id]->sortBy(fn ($row) => array_search($row->status, array_keys(self::TENDER_ACTIONS), true)) as $row) {
                // An expired offer on a full position cannot be sent again: no action.
                if ($row->status === 'kedaluwarsa' && $position->isFull()) {
                    continue;
                }
                [$icon, $text, $tab] = self::TENDER_ACTIONS[$row->status];
                $group = &$groups[$position->tender_id];
                $group ??= ['tender' => $position->tender, 'new' => 0, 'pending' => 0, 'expired' => 0, 'rows' => []];
                $group[['baru' => 'new', 'tawaran_kerja' => 'pending', 'kedaluwarsa' => 'expired'][$row->status]] += (int) $row->total;
                $label = $position->title.' ('.(Tender::GROUP_META[$position->group]['short'] ?? $position->group).')';
                $group['rows'][] = ['icon' => $icon, 'text' => sprintf($text, (int) $row->total, $label), 'url' => route('company.tenders.applicants', [$position->tender_id, $position->id, 'status' => $tab])];
                unset($group);
            }
        }

        return $groups;
    }

    private function standaloneApplications(): Builder
    {
        return JobApplication::query()->whereHas('jobPosting', fn (Builder $q) => $q->where('company_id', $this->company->id)->whereNull('tender_id'));
    }

    private function applications(): Builder
    {
        return JobApplication::query()->whereHas('jobPosting', fn (Builder $q) => $q->where('company_id', $this->company->id));
    }
}
