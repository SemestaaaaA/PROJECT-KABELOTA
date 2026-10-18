<?php

namespace App\Support;

use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\Tender;
use App\Notifications\TenderApplicantsDigest;
use Illuminate\Support\Carbon;

/**
 * "Pelamar baru" email for Tender Proyek, grouped per tender instead of one email per applicant.
 *
 * At most one email per tender per WINDOW_HOURS. The first applicant after a quiet window is mailed right away
 * (sendIfDue from the apply flow); applicants who arrive inside the window wait for the hourly
 * kabelota:tender-digest, which mails them in one summary once the window has passed. The claim is a
 * compare-and-swap on last_applicant_digest_at, so two requests (or the command and a request) never both send.
 */
final class TenderDigest
{
    public const WINDOW_HOURS = 6;

    /** True when an email went out now. */
    public static function sendIfDue(Tender $tender): bool
    {
        $last = $tender->getRawOriginal('last_applicant_digest_at');
        if ($last && Carbon::parse($last)->gt(now()->subHours(self::WINDOW_HOURS))) {
            return false;
        }

        $counts = self::newSince($tender, $last);
        if ($counts === []) {
            return false;
        }

        $claimed = Tender::whereKey($tender->id)
            ->where(fn ($q) => $last ? $q->where('last_applicant_digest_at', $last) : $q->whereNull('last_applicant_digest_at'))
            ->update(['last_applicant_digest_at' => now()]);
        if ($claimed === 0) {
            return false;
        }

        $tender->loadMissing('company.user')->company?->user?->notify(new TenderApplicantsDigest($tender, $counts));

        return true;
    }

    /** Hourly: every live tender with applicants waiting for their summary. */
    public static function sendDue(): int
    {
        $sent = 0;
        Tender::where('status', 'aktif')
            ->where(fn ($q) => $q->whereNull('last_applicant_digest_at')->orWhere('last_applicant_digest_at', '<=', now()->subHours(self::WINDOW_HOURS)))
            ->lazyById()->each(function (Tender $tender) use (&$sent) {
                $sent += (int) self::sendIfDue($tender);
            });

        return $sent;
    }

    /**
     * New applicants (still baru) since the last digest, per position title in display order.
     *
     * @return array<string, int>
     */
    private static function newSince(Tender $tender, ?string $since): array
    {
        $positions = JobPosting::withoutGlobalScope(JobPosting::STANDALONE)->where('tender_id', $tender->id);
        $counts = JobApplication::whereIn('job_posting_id', (clone $positions)->select('id'))->where('status', 'baru')
            ->when($since, fn ($q) => $q->where('created_at', '>', $since))
            ->selectRaw('job_posting_id, count(*) as total')->groupBy('job_posting_id')->pluck('total', 'job_posting_id');

        return $counts->isEmpty() ? [] : $positions->whereKey($counts->keys())->orderBy('sort_order')->orderBy('id')->get(['id', 'title'])
            ->mapWithKeys(fn (JobPosting $p) => [$p->title => (int) $counts[$p->id]])->all();
    }
}
