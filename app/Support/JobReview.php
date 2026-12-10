<?php

namespace App\Support;

use App\Models\AdminActivity;
use App\Models\JobPosting;
use App\Notifications\JobPostingApproved;
use App\Notifications\JobPostingRejected;
use App\Notifications\JobRevisionRequested;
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

    /** Quick reasons the admin can pick for "Minta revisi" and "Tolak"; free text is always allowed. */
    public const REVISION_PRESETS = [
        'Deskripsi pekerjaan kurang jelas (tugas, lokasi proyek, atau syarat).',
        'Judul posisi tidak sesuai isi lowongan.',
        'Ada kontak pribadi atau tautan luar di deskripsi. Hapus, pelamar melamar lewat Kabelota.',
        'Syarat jenjang SKK atau pengalaman tidak sesuai posisi.',
    ];

    public const REJECT_PRESETS = [
        'Dana belum masuk ke rekening Kabelota.',
        'Bukti transfer tidak valid atau tidak terbaca.',
        'Lowongan bukan bidang teknik sipil/konstruksi.',
        'Isi lowongan melanggar ketentuan Kabelota.',
    ];

    /** Final "Tolak": the reason goes to the company by email and on its Lowongan Saya page. */
    public static function reject(JobPosting $job, ?string $reason = null): bool
    {
        $reason = filled($reason) ? mb_substr(trim($reason), 0, 500) : null;
        $done = DB::transaction(function () use ($job, $reason) {
            $row = self::waiting($job);
            if (! $row) {
                return false;
            }
            $row->update(['status' => 'ditolak', 'reject_reason' => $reason, 'revision_note' => null]);
            AdminActivity::record('job_rejected', $row, AdminActivity::withReason(self::describe($row), $reason));

            return true;
        });
        $job->refresh();
        if ($done) {
            $job->company?->user?->notify(new JobPostingRejected($job));
        }

        return $done;
    }

    /** "Minta revisi": the company fixes the posting and sends it again, without paying again. */
    public static function requestRevision(JobPosting $job, string $note): bool
    {
        $note = mb_substr(trim($note), 0, 500);
        $done = DB::transaction(function () use ($job, $note) {
            $row = self::waiting($job);
            if (! $row) {
                return false;
            }
            $row->update(['status' => 'perlu_revisi', 'revision_note' => $note]);
            AdminActivity::record('job_revision', $row, AdminActivity::withReason(self::describe($row), $note));

            return true;
        });
        $job->refresh();
        if ($done) {
            $job->company?->user?->notify(new JobRevisionRequested($job));
        }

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
