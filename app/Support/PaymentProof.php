<?php

namespace App\Support;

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

    public static function used(string $hash): bool
    {
        foreach (self::COLUMNS as $table => $column) {
            if (DB::table($table)->where($column, $hash)->exists()) {
                return true;
            }
        }

        return false;
    }
}
