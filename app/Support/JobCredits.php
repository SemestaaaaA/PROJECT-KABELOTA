<?php

namespace App\Support;

use App\Models\AdminActivity;
use App\Models\Company;
use App\Models\JobCreditPurchase;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Prepaid job credits (job_bundle). The balance on companies.job_credits only changes here: an approved bundle adds
 * its quantity, a posting spends one, rejecting a credit-paid posting refunds it. Every change is a single guarded
 * UPDATE (or runs under a row lock), so two requests at once can never spend the same credit or go below zero.
 */
class JobCredits
{
    /** Packages a credit can pay for. */
    public const PACKAGES = ['reguler', 'magang'];

    /** Take one credit. False when none is left; the balance is never negative. */
    public static function spend(Company $company): bool
    {
        $taken = Company::whereKey($company->getKey())->where('job_credits', '>', 0)->decrement('job_credits') === 1;
        $company->refresh();

        return $taken;
    }

    public static function refund(Company $company): void
    {
        Company::whereKey($company->getKey())->increment('job_credits');
        $company->refresh();
    }

    /** Approve a waiting purchase: credits are added once, in the same transaction as the status change. */
    public static function approve(JobCreditPurchase $purchase, User $admin): JobCreditPurchase
    {
        return DB::transaction(function () use ($purchase, $admin) {
            $row = JobCreditPurchase::whereKey($purchase->getKey())->lockForUpdate()->firstOrFail();
            self::ensureWaiting($row);

            $row->forceFill(['status' => 'disetujui', 'approved_at' => now(), 'reviewed_by' => $admin->id])->save();
            Company::whereKey($row->company_id)->increment('job_credits', $row->quantity);
            AdminActivity::record('bundle_approved', $row, self::describe($row), $admin->id);

            return $purchase->setRawAttributes($row->getAttributes(), true);
        });
    }

    public static function reject(JobCreditPurchase $purchase, User $admin, ?string $reason = null): JobCreditPurchase
    {
        return DB::transaction(function () use ($purchase, $admin, $reason) {
            $row = JobCreditPurchase::whereKey($purchase->getKey())->lockForUpdate()->firstOrFail();
            self::ensureWaiting($row);

            $row->forceFill(['status' => 'ditolak', 'reviewed_by' => $admin->id])->save();
            AdminActivity::record('bundle_rejected', $row, AdminActivity::withReason(self::describe($row), $reason), $admin->id);

            return $purchase->setRawAttributes($row->getAttributes(), true);
        });
    }

    private static function ensureWaiting(JobCreditPurchase $row): void
    {
        if ($row->status !== 'menunggu') {
            throw ValidationException::withMessages(['status' => 'Pembelian ini sudah diproses.']);
        }
    }

    private static function describe(JobCreditPurchase $row): string
    {
        return "{$row->quantity} kredit, ".JobPrices::rupiah($row->price).($row->company ? " ({$row->company->name})" : '');
    }
}
