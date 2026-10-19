<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\JobCreditPurchase;
use App\Models\JobPosting;
use App\Models\ProfileListingPurchase;
use App\Models\Tender;
use App\Support\Package;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Private files the admin reviews from Filament (legal docs, transfer proofs, tender documents). */
class AdminFileController extends Controller
{
    public function __invoke(Request $request, string $type, int $id)
    {
        abort_unless($request->user()?->isAdmin(), 403);

        $path = match ($type) {
            'legalitas' => Company::findOrFail($id)->legal_doc_path,
            'bukti-transfer' => JobPosting::findOrFail($id)->payment_proof_path,
            'bukti-kredit' => Package::has('job_bundle') ? JobCreditPurchase::findOrFail($id)->proof_path : abort(404),
            'bukti-tayang' => Package::has('paid_listing') ? ProfileListingPurchase::findOrFail($id)->proof_path : abort(404),
            // War Tender files for the verification queue (W2).
            'bukti-tender' => Package::has('war_tender') ? Tender::findOrFail($id)->payment_proof_path : abort(404),
            'dokumen-tender' => Package::has('war_tender') ? Tender::findOrFail($id)->document_path : abort(404),
            default => abort(404),
        };
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        // Uploaded files are untrusted: show only the types validation allows, download anything else.
        $disk = Storage::disk('local');
        $mime = $disk->mimeType($path);
        $headers = ['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'private, no-store'];

        return in_array($mime, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true)
            // Not public: a BinaryFileResponse is otherwise marked cacheable by shared caches.
            ? new BinaryFileResponse($disk->path($path), 200, $headers + ['Content-Type' => $mime], public: false)
            : $disk->download($path, basename($path), $headers);
    }
}
