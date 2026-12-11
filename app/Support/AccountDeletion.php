<?php

namespace App\Support;

use App\Models\Company;
use App\Models\JobPosting;
use App\Models\Talent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Removes an account for good: the user, its talent profile or company, everything that cascades from those
 * (SKK, projects, educations, offers, applications, job postings, tenders) and the uploaded files.
 * Used by "Hapus akun" (the owner) and by the admin's delete on a talent or company (test accounts, spam).
 */
class AccountDeletion
{
    /** Deletes the user with its talent profile and/or company. */
    public static function user(User $user): void
    {
        self::run($user, Talent::where('user_id', $user->id)->first(), $user->company);
    }

    /** Admin delete from the Talenta list: the profile and the account behind it (if any). */
    public static function talent(Talent $talent): void
    {
        $user = $talent->user;
        self::run($user && ! $user->isAdmin() ? $user : null, $talent, $user?->company);
    }

    /** Admin delete from the Perusahaan list: the company and its owner's account (if any). */
    public static function company(Company $company): void
    {
        $user = $company->user;
        $user = $user && ! $user->isAdmin() ? $user : null;
        self::run($user, $user ? Talent::where('user_id', $user->id)->first() : null, $company);
    }

    private static function run(?User $user, ?Talent $talent, ?Company $company): void
    {
        $files = ['public' => [], 'local' => []];

        DB::transaction(function () use ($user, $talent, $company, &$files) {
            // Talents and companies only null their user_id on delete, so remove them explicitly.
            if ($talent) {
                $files['public'][] = $talent->photo_path;
                array_push($files['local'], $talent->cv_path, $talent->transcript_path);
                // SKK barcodes and listing proofs are removed by Talent::deleting.
                $talent->delete();
            }

            if ($company) {
                $files['public'][] = $company->logo_path;
                $files['local'][] = $company->legal_doc_path;
                array_push($files['local'], ...JobPosting::where('company_id', $company->id)->pluck('payment_proof_path')->all());
                array_push($files['local'], ...$company->creditPurchases()->pluck('proof_path')->all());
                // War Tender: payment proofs and tender documents (tenders and their positions cascade).
                foreach ($company->tenders()->get(['payment_proof_path', 'document_path']) as $tender) {
                    array_push($files['local'], $tender->payment_proof_path, $tender->document_path);
                }
                $company->delete();
            }

            if ($user) {
                $files['public'][] = $user->getAttribute('avatar_path');
                DB::table('sessions')->where('user_id', $user->id)->delete();
                $user->delete();
            }
        });

        foreach ($files as $disk => $paths) {
            Storage::disk($disk)->delete(array_values(array_filter($paths)));
        }
    }
}
