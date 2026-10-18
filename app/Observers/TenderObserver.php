<?php

namespace App\Observers;

use App\Filament\Resources\Tenders\TenderResource;
use App\Models\Tender;
use App\Support\AdminAlerts;
use App\Support\Package;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Admin bell when a tender enters the verification queue (status becomes menunggu), whatever path sent it: the
 * company's Kirim untuk verifikasi, a resubmitted revision. Runs after the transaction commits, so a rolled-back
 * submit never alerts. AdminAlerts skips it outside the war_tender feature and never throws.
 */
class TenderObserver implements ShouldHandleEventsAfterCommit
{
    public function saved(Tender $tender): void
    {
        if ($tender->status !== 'menunggu' || ! ($tender->wasRecentlyCreated || $tender->wasChanged('status')) || ! Package::has('war_tender')) {
            return;
        }

        // After commit the original status is already synced; a revision still carries the admin's note.
        $revision = filled($tender->revision_note);
        $tender->loadMissing('company');
        AdminAlerts::send(
            'tender_submitted',
            $revision ? 'Revisi Tender Proyek dikirim' : 'Tender Proyek menunggu verifikasi',
            ($tender->company?->name ?? 'Perusahaan').": {$tender->title} (antrean {$tender->queue_number}).",
            TenderResource::getUrl('view', ['record' => $tender]),
        );
    }
}
