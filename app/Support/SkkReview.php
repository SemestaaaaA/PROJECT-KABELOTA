<?php

namespace App\Support;

use App\Models\AdminActivity;
use App\Models\Talent;
use App\Notifications\SkkReviewed;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Admin decision on a talent's SKK after checking the registration number on the LPJK site (skk_verification).
 * Like JobReview, the row is locked and its state checked first, so two clicks or two admins cannot both apply,
 * and nothing is logged or mailed when nothing changed. With $seen (the signature shown in the modal) a decision
 * on data the talent has changed since is refused too.
 */
class SkkReview
{
    public static function verify(Talent $talent, ?string $seen = null): bool
    {
        $done = DB::transaction(function () use ($talent, $seen) {
            $row = self::locked($talent, $seen);
            if (! $row || $row->skk_verified_at !== null) {
                return false;
            }
            $row->update(['skk_verified_at' => now(), 'skk_review_note' => null]);
            AdminActivity::record('skk_verified', $row, $row->name);

            return true;
        });
        $talent->refresh();
        if ($done) {
            $talent->user?->notify(new SkkReviewed($talent, true));
        }

        return $done;
    }

    /** Also withdraws a verification (an SKK found invalid later); a rejected SKK waits for the talent's fix. */
    public static function reject(Talent $talent, string $note, ?string $seen = null): bool
    {
        $note = trim($note);
        $done = DB::transaction(function () use ($talent, $note, $seen) {
            $row = self::locked($talent, $seen);
            if (! $row || $row->skk_review_note !== null) {
                return false;
            }
            $row->update(['skk_verified_at' => null, 'skk_review_note' => $note]);
            AdminActivity::record('skk_rejected', $row, AdminActivity::withReason($row->name, $note));

            return true;
        });
        $talent->refresh();
        if ($done) {
            $talent->user?->notify(new SkkReviewed($talent, false, $note));
        }

        return $done;
    }

    /** Fingerprint of the SKK entry: changes whenever the talent edits it. */
    public static function signature(Talent $talent): string
    {
        return self::signatureOf($talent->certifications()->get()->map(fn ($c) => $c->only(['jabatan_kerja', 'jenjang', 'registration_number', 'barcode_path', 'expires_at'])));
    }

    /** A new barcode image counts as a change too (fresh check). @param iterable<array{jabatan_kerja: string, jenjang: int|string, registration_number: ?string, barcode_path?: ?string, expires_at: mixed}> $rows */
    public static function signatureOf(iterable $rows): string
    {
        return sha1(collect($rows)
            ->map(fn ($c) => $c['jabatan_kerja'].'|'.(int) $c['jenjang'].'|'.($c['registration_number'] ?? '').'|'.($c['barcode_path'] ?? '').'|'.Carbon::parse($c['expires_at'])->toDateString())
            ->sort()->implode(';'));
    }

    private static function locked(Talent $talent, ?string $seen): ?Talent
    {
        if (! Package::has('skk_verification')) {
            return null;
        }
        $row = Talent::whereKey($talent->getKey())->lockForUpdate()->first();
        if (! $row || ! $row->certifications()->exists()) {
            return null;
        }

        return $seen === null || hash_equals(self::signature($row), $seen) ? $row : null;
    }
}
