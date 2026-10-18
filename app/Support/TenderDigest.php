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
 * What a digest covers is tracked by application id (last_digest_application_id), not by time: an applicant who
 * arrives in the same second as a digest is simply in the next one.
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

        [$counts, $upTo] = self::newSince($tender);
        if ($counts === []) {
            return false;
        }

        $claimed = Tender::whereKey($tender->id)
            ->where(fn ($q) => $last ? $q->where('last_applicant_digest_at', $last) : $q->whereNull('last_applicant_digest_at'))
            ->update(['last_applicant_digest_at' => now(), 'last_digest_application_id' => $upTo]);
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
     * New applicants (still baru) after the last digested id, per position title in display order, and the
     * highest id counted (where the next digest starts).
     *
     * @return array{0: array<string, int>, 1: ?int}
     */
    private static function newSince(Tender $tender): array
    {
        $positions = JobPosting::withoutGlobalScope(JobPosting::STANDALONE)->where('tender_id', $tender->id);
        $rows = JobApplication::whereIn('job_posting_id', (clone $positions)->select('id'))->where('status', 'baru')
            ->when($tender->last_digest_application_id, fn ($q, int $id) => $q->where('id', '>', $id))
            ->selectRaw('job_posting_id, count(*) as total, max(id) as up_to')->groupBy('job_posting_id')->get()->keyBy('job_posting_id');
        if ($rows->isEmpty()) {
            return [[], null];
        }

        $counts = $positions->whereKey($rows->keys())->orderBy('sort_order')->orderBy('id')->get(['id', 'title'])
            ->mapWithKeys(fn (JobPosting $p) => [$p->title => (int) $rows[$p->id]->total])->all();

        return [$counts, (int) $rows->max('up_to')];
    }
}
