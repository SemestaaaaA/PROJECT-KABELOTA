<?php

namespace App\Support;

use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\RecruitmentOffer;
use App\Models\Tender;
use App\Notifications\TenderApplicationClosed;
use App\Notifications\TenderClosed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Quota and closing of a Tender Proyek (war_tender, W4).
 *
 * A hire on a position (talent takes the job offer) recounts filled_count from the diambil applications, capped
 * at the quota, so it is idempotent. A full position closes its other open applications politely; when every
 * position is full the tender closes (ditutup, "Semua posisi terisi"). The deadline (kabelota:close-expired) and
 * the company's "Tutup tender" close it the same way. Lock order everywhere: talent, tender, position, record.
 * Applications closed here keep their message in company_note (an open application never has one), which is how
 * the pages tell them apart from "the talent took another offer".
 */
final class TenderClosing
{
    public const ALL_FILLED_NOTE = 'Semua posisi terisi';

    public const EXPIRED_NOTE = 'Masa tayang habis';

    public const MANUAL_NOTE = 'Ditutup oleh perusahaan';

    public const POSITION_FILLED_MESSAGE = 'Posisi ini sudah terisi. Terima kasih sudah melamar, semoga sukses di kesempatan berikutnya.';

    public const TENDER_CLOSED_MESSAGE = 'Tender ini sudah ditutup. Terima kasih sudah melamar, semoga sukses di kesempatan berikutnya.';

    public const FULL_MESSAGE = 'Posisi ini sudah terisi, jadi tawaran kerja tidak bisa dikirim atau diambil lagi.';

    /** Inside a transaction: lock the tender, then the position, of a tender application. Null for anything else. */
    public static function lockPosition(RecruitmentOffer|JobApplication $record): ?JobPosting
    {
        if (! $record instanceof JobApplication) {
            return null;
        }
        $tenderId = self::positions()->whereKey($record->job_posting_id)->value('tender_id');
        if (! $tenderId) {
            return null;
        }
        Tender::whereKey($tenderId)->lockForUpdate()->first();

        return self::positions()->whereKey($record->job_posting_id)->lockForUpdate()->first();
    }

    /** A tender position that takes no more job offers: full, or its tender is no longer live. */
    public static function refusesOffers(JobPosting $position): bool
    {
        return $position->isTenderPosition() && ($position->isFull() || $position->status !== 'aktif');
    }

    /**
     * Inside the accept transaction, after the record became diambil, with the position locked.
     *
     * @return array{0: list<int>, 1: ?Tender} applications closed, and the tender when it closed now
     */
    public static function afterHire(JobPosting $position): array
    {
        $hired = JobApplication::where('job_posting_id', $position->id)->where('status', 'diambil')->count();
        $position->update(['filled_count' => min((int) $position->quota, $hired)]);
        if (! $position->isFull()) {
            return [[], null];
        }

        $closed = self::closeOpen(JobApplication::where('job_posting_id', $position->id), self::POSITION_FILLED_MESSAGE);
        $tender = Tender::find($position->tender_id);
        if ($tender?->status !== 'aktif' || $tender->positions()->whereColumn('filled_count', '<', 'quota')->exists()) {
            return [$closed, null];
        }

        return [array_merge($closed, self::closeLocked($tender, 'ditutup', self::ALL_FILLED_NOTE)), $tender];
    }

    /** Close a live tender (ditutup or kedaluwarsa). False when it was not live any more. Mails go after commit. */
    public static function close(Tender $tender, string $status, string $note, bool $notifyCompany = false): bool
    {
        $closed = DB::transaction(function () use ($tender, $status, $note) {
            $row = Tender::whereKey($tender->getKey())->lockForUpdate()->first();

            return $row?->status === 'aktif' ? self::closeLocked($row, $status, $note) : null;
        });
        if ($closed === null) {
            return false;
        }
        self::notify($closed, $notifyCompany ? $tender->fresh() : null);
        $tender->refresh();

        return true;
    }

    /** Every live tender past its deadline becomes kedaluwarsa. */
    public static function expireDue(): int
    {
        $count = 0;
        Tender::where('status', 'aktif')->whereDate('closes_at', '<', today())->lazyById()
            ->each(function (Tender $tender) use (&$count) {
                $count += (int) self::close($tender, 'kedaluwarsa', self::EXPIRED_NOTE, true);
            });

        return $count;
    }

    /** After commit: tell every talent whose application closed, and the company when the tender closed by itself. */
    public static function notify(array $applicationIds, ?Tender $tender = null): void
    {
        if ($applicationIds) {
            JobApplication::with(['talent.user', 'jobPosting.tender'])->whereKey($applicationIds)->get()
                ->each(fn (JobApplication $app) => $app->talent?->user?->notify(new TenderApplicationClosed($app)));
        }
        $tender?->loadMissing('company.user')->company?->user?->notify(new TenderClosed($tender));
    }

    /** @return list<int> */
    private static function closeLocked(Tender $tender, string $status, string $note): array
    {
        $tender->update(['status' => $status, 'closed_at' => now(), 'closed_note' => $note]);
        self::positions()->where('tender_id', $tender->id)->update(['status' => 'ditutup', 'updated_at' => now()]);

        return self::closeOpen(JobApplication::whereIn('job_posting_id', self::positions()->select('id')->where('tender_id', $tender->id)), self::TENDER_CLOSED_MESSAGE);
    }

    /** @return list<int> */
    private static function closeOpen(Builder $applications, string $message): array
    {
        $ids = (clone $applications)->open()->pluck('id')->all();
        if ($ids) {
            JobApplication::whereKey($ids)->update(['status' => 'ditutup', 'closed_at' => now(), 'company_note' => $message, 'updated_at' => now()]);
        }

        return $ids;
    }

    private static function positions(): Builder
    {
        return JobPosting::withoutGlobalScope(JobPosting::STANDALONE);
    }

    /**
     * Filled and needed per kelompok, then the total, from loaded positions.
     *
     * @return array<string, array{filled: int, quota: int}>
     */
    public static function summary(Tender $tender): array
    {
        $rows = [];
        foreach ($tender->positions->groupBy('group') as $group => $positions) {
            $rows[$group] = ['filled' => (int) $positions->sum('filled_count'), 'quota' => (int) $positions->sum('quota')];
        }
        $ordered = array_intersect_key(array_replace(array_fill_keys(array_keys(Tender::GROUPS), null), $rows), $rows);

        return $ordered + ['total' => ['filled' => (int) $tender->positions->sum('filled_count'), 'quota' => (int) $tender->positions->sum('quota')]];
    }
}
