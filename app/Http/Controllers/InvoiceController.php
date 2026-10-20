<?php

namespace App\Http\Controllers;

use App\Models\JobCreditPurchase;
use App\Models\JobPosting;
use App\Models\ProfileListingPurchase;
use App\Models\Tender;
use App\Support\Invoice;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Invoice PDF downloads for the company that owns the posting, bundle or tender (or the talent that bought a listing package). Anyone else gets 404. */
class InvoiceController extends Controller
{
    public function job(Request $request, JobPosting $job): Response
    {
        $this->ensureOwner($request, $job->company_id);

        return Invoice::forJob($job)->download();
    }

    public function purchase(Request $request, JobCreditPurchase $purchase): Response
    {
        $this->ensureOwner($request, $purchase->company_id);
        // Only approved or waiting bundles carry an invoice.
        abort_if($purchase->status === 'ditolak', 404);

        return Invoice::forPurchase($purchase)->download();
    }

    /** Tender Proyek invoice (war_tender): also for a draft (estimate, Menunggu pembayaran). */
    public function tender(Request $request, Tender $tender): Response
    {
        $this->ensureOwner($request, $tender->company_id);

        return Invoice::forTender($tender)->download();
    }

    /** Listing package of a talent (paid_listing): the owning talent only, anyone else 404. */
    public function listing(Request $request, ProfileListingPurchase $purchase): Response
    {
        $own = $request->user()->talent?->id;
        abort_unless($own !== null && $own === $purchase->talent_id && $purchase->status !== 'ditolak', 404);

        return Invoice::forListingPurchase($purchase)->download();
    }

    private function ensureOwner(Request $request, ?int $companyId): void
    {
        $own = $request->user()->currentCompany()?->id;
        abort_unless($own !== null && $own === $companyId, 404);
    }
}
