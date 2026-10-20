<?php

namespace App\Support;

use App\Models\JobApplication;
use App\Models\RecruitmentOffer;
use App\Models\Talent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/** Everything the talent dashboard shows, computed for one talent (pattern of CompanyDashboardData). */
class TalentDashboardData
{
    /** Application statuses counted on the "Status lamaran" card, in display order. */
    public const APPLICATION_STATUSES = ['baru', 'ditinjau', 'tawaran_kerja', 'ditolak'];

    public function __construct(public Talent $talent) {}

    /** SKK check state for the dashboard notice: verified, rejected or pending; null without an SKK or the feature. */
    public function skk(): ?string
    {
        if (! Package::has('skk_verification') || ! $this->talent->certifications()->exists()) {
            return null;
        }

        return match (true) {
            $this->talent->isSkkVerified() => 'verified',
            $this->talent->skkLacksBarcode() => 'nobarcode',
            (bool) $this->talent->skk_review_note => 'rejected',
            default => 'pending',
        };
    }

    /**
     * Job offers still waiting for the talent's answer (deadline in the future), from both paths.
     * The button opens the inbox that holds the offer with the nearest deadline.
     *
     * @return array{pending: int, nearest: ?Carbon, daysLeft: ?int, url: string}
     */
    public function jobOffers(): array
    {
        $offer = $this->pendingJobOffers(RecruitmentOffer::query());
        $app = $this->pendingJobOffers(JobApplication::query());

        $nearestOffer = ($at = (clone $offer)->min('job_offer_expires_at')) ? Carbon::parse($at) : null;
        $nearestApp = ($at = (clone $app)->min('job_offer_expires_at')) ? Carbon::parse($at) : null;
        $fromApps = $nearestApp && (! $nearestOffer || $nearestApp->lt($nearestOffer));
        $nearest = $fromApps ? $nearestApp : $nearestOffer;

        return [
            'pending' => (clone $offer)->count() + (clone $app)->count(),
            'nearest' => $nearest,
            'daysLeft' => $nearest ? max(0, (int) ceil(now()->diffInHours($nearest, false) / 24)) : null,
            'url' => $fromApps ? route('talent.applications') : route('talent.offers'),
        ];
    }

    /** New Ajukan Rekrut offers the talent has not answered yet. @return array{count: int, latest: ?RecruitmentOffer} */
    public function newOffers(): array
    {
        $query = $this->talent->offers()->where('status', 'menunggu');

        return ['count' => (clone $query)->count(), 'latest' => (clone $query)->latest()->first()];
    }

    /** @return array{counts: array<string, int>, total: int} */
    public function applications(): array
    {
        $perStatus = $this->talent->applications()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return [
            'counts' => collect(self::APPLICATION_STATUSES)->mapWithKeys(fn (string $s) => [$s => (int) ($perStatus[$s] ?? 0)])->all(),
            'total' => (int) $perStatus->sum(),
        ];
    }

    /** Profile checklist (feature profile_completeness). @return array{percent: int, missing: list<string>} */
    public function profile(): array
    {
        $check = $this->talent->completeness();

        return ['percent' => $check['percent'], 'missing' => array_keys(array_filter($check['items'], fn (bool $done) => ! $done))];
    }

    private function pendingJobOffers(Builder $query): Builder
    {
        return $query->where('talent_id', $this->talent->id)->where('status', 'tawaran_kerja')->where('job_offer_expires_at', '>', now());
    }
}
