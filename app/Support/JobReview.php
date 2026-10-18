<?php

namespace App\Support;

use App\Models\AdminActivity;
use App\Models\JobPosting;
use App\Notifications\JobPostingApproved;
use Illuminate\Support\Facades\DB;

/**
 * Admin decision on a waiting posting. The row is locked and its status checked first, so an approval and a
 * rejection (or two clicks) cannot both apply; nothing is logged when nothing changed. A credit refund on
 * rejection happens in JobPosting's model events (JobCredits::refundPosting), the same for every path.
 */
class JobReview
{
    public static function approve(JobPosting $job): bool
    {
        $done = DB::transaction(function () use ($job) {
            $row = self::waiting($job);
            if (! $row) {
                return false;
            }
            $row->update(['status' => 'aktif', 'approved_at' => now(), 'closes_at' => today()->addDays($row->daysOnAir())]);
            AdminActivity::record('job_approved', $row, self::describe($row));

            return true;
        });
        $job->refresh();
        if ($done) {
            $job->company?->user?->notify(new JobPostingApproved($job));
        }

        return $done;
    }

    public static function reject(JobPosting $job): bool
    {
        $done = DB::transaction(function () use ($job) {
            $row = self::waiting($job);
            if (! $row) {
                return false;
            }
            $row->update(['status' => 'ditolak']);
            AdminActivity::record('job_rejected', $row, self::describe($row));

            return true;
        });
        $job->refresh();

        return $done;
    }

    private static function waiting(JobPosting $job): ?JobPosting
    {
        $row = JobPosting::with('company')->whereKey($job->getKey())->lockForUpdate()->first();

        return $row?->status === 'menunggu_verifikasi' ? $row : null;
    }

    private static function describe(JobPosting $row): string
    {
        return $row->title.($row->company ? " ({$row->company->name})" : '');
    }
}
