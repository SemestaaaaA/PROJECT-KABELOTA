<?php

namespace App\Support;

use App\Models\AdminActivity;
use App\Models\JobPosting;
use App\Models\Tender;
use App\Notifications\TenderApproved;
use App\Notifications\TenderRejected;
use App\Notifications\TenderRevisionRequested;
use Illuminate\Support\Facades\DB;

/**
 * Admin decision on a tender waiting for verification (Tender Proyek, war_tender): setujui, minta revisi, tolak.
 * Like JobReview, the row is locked and its status checked inside the transaction, so two admins (or two clicks)
 * cannot both apply; a call on a tender that is no longer waiting changes nothing, logs nothing and returns false.
 */
class TenderReview
{
    /** Shortest note or reason an admin may send to the company. */
    public const MIN_NOTE = 10;

    /**
     * Tayang: approved now, closes after the stored (paid) days. The positions get the live status of a normal
     * posting (aktif, same closes_at) but stay hidden from the posting lists by JobPosting's STANDALONE scope.
     */
    public static function approve(Tender $tender): bool
    {
        $done = DB::transaction(function () use ($tender) {
            $row = self::waiting($tender);
            if (! $row) {
                return false;
            }
            $closes = today()->addDays(max(1, (int) $row->days));
            $row->update(['status' => 'aktif', 'approved_at' => now(), 'closes_at' => $closes, 'revision_note' => null, 'reject_reason' => null]);
            JobPosting::withoutGlobalScope(JobPosting::STANDALONE)->where('tender_id', $row->id)
                ->update(['status' => 'aktif', 'approved_at' => now(), 'closes_at' => $closes, 'days' => $row->days, 'updated_at' => now()]);
            AdminActivity::record('tender_approved', $row, self::describe($row));

            return true;
        });

        return self::finish($tender, $done, fn (Tender $t) => new TenderApproved($t, (int) $t->positions()->sum('quota')));
    }

    /** Perlu revisi: the company edits and sends again on its original payment (W1). */
    public static function requestRevision(Tender $tender, string $note): bool
    {
        $note = trim($note);
        $done = DB::transaction(function () use ($tender, $note) {
            $row = self::waiting($tender);
            if (! $row) {
                return false;
            }
            $row->update(['status' => 'perlu_revisi', 'revision_note' => $note, 'queue_number' => null]);
            AdminActivity::record('tender_revision', $row, AdminActivity::withReason(self::describe($row), $note));

            return true;
        });

        return self::finish($tender, $done, fn (Tender $t) => new TenderRevisionRequested($t));
    }

    public static function reject(Tender $tender, string $reason): bool
    {
        $reason = trim($reason);
        $done = DB::transaction(function () use ($tender, $reason) {
            $row = self::waiting($tender);
            if (! $row) {
                return false;
            }
            $row->update(['status' => 'ditolak', 'reject_reason' => $reason, 'queue_number' => null, 'closed_at' => now()]);
            AdminActivity::record('tender_rejected', $row, AdminActivity::withReason(self::describe($row), $reason));

            return true;
        });

        return self::finish($tender, $done, fn (Tender $t) => new TenderRejected($t));
    }

    private static function finish(Tender $tender, bool $done, callable $mail): bool
    {
        $tender->refresh();
        if ($done) {
            $tender->loadMissing('company.user');
            $tender->company?->user?->notify($mail($tender));
        }

        return $done;
    }

    private static function waiting(Tender $tender): ?Tender
    {
        $row = Tender::with('company')->whereKey($tender->getKey())->lockForUpdate()->first();

        return $row?->status === 'menunggu' ? $row : null;
    }

    private static function describe(Tender $row): string
    {
        return $row->title.($row->company ? " ({$row->company->name})" : '');
    }
}
