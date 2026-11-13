<?php

namespace App\Support;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * One transfer slip pays for one thing (K-15). A slip is recognised by the sha256 of its content, across every paid
 * flow and every account, so the same screenshot cannot pay for a posting and then a credit bundle too.
 */
class PaymentProof
{
    /** Table => hash column of each flow that takes a transfer slip. */
    public const COLUMNS = [
        'job_postings' => 'payment_proof_hash',
        'job_credit_purchases' => 'proof_hash',
        'profile_listing_purchases' => 'proof_hash',
        'tenders' => 'payment_proof_hash',
    ];

    public const USED = 'Bukti transfer ini sudah pernah dipakai. Unggah bukti transfer yang baru.';

    public static function hash(UploadedFile $file): string
    {
        return hash_file('sha256', $file->getRealPath());
    }

    /** Is this slip paying for something? A rejected payment never consumed the money, so it does not count. */
    public static function used(string $hash): bool
    {
        foreach (self::COLUMNS as $table => $column) {
            if (DB::table($table)->where($column, $hash)->where('status', '!=', 'ditolak')->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Reserve the slip for a new payment: false when it already pays for something. A rejected row that carried it
     * lets go of the hash, so the unique index accepts the new row.
     */
    public static function claim(string $hash): bool
    {
        if (self::used($hash)) {
            return false;
        }
        foreach (self::COLUMNS as $table => $column) {
            DB::table($table)->where($column, $hash)->where('status', 'ditolak')->update([$column => null]);
        }

        return true;
    }

    /** Did this unique violation come from a proof-hash index (two uploads of one slip at once), not another index? */
    public static function isDuplicate(UniqueConstraintViolationException $e): bool
    {
        return collect(self::COLUMNS)->contains(fn (string $column) => str_contains($e->getMessage(), $column));
    }
}
