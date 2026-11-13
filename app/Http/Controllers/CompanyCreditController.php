<?php

namespace App\Http\Controllers;

use App\Filament\Resources\JobCreditPurchases\JobCreditPurchaseResource;
use App\Support\AdminAlerts;
use App\Support\JobPrices;
use App\Support\PaymentProof;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Kredit lowongan (job_bundle): balance, bundles on sale, purchase history, and the transfer-proof form. */
class CompanyCreditController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        if ($redirect = $this->ensureVerified($request)) {
            return $redirect;
        }
        $company = $request->user()->currentCompany();

        return view('company.credits', [
            'company' => $company,
            'bundles' => collect(JobPrices::bundleSizes())->map(fn (int $size) => JobPrices::bundle($size))->all(),
            'purchases' => $company->creditPurchases()->latest()->limit(20)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if ($redirect = $this->ensureVerified($request)) {
            return $redirect;
        }

        $data = $request->validate([
            'quantity' => ['required', 'integer', Rule::in(JobPrices::bundleSizes())],
            'payment_proof' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:2048'],
        ], [
            'quantity.in' => 'Pilih bundel yang tersedia.',
            'payment_proof.required' => 'Unggah bukti transfer supaya admin bisa memverifikasi.',
        ], ['quantity' => 'bundel', 'payment_proof' => 'bukti transfer']);

        // Price from the current price list, never from the form; it stays on the row afterwards.
        $bundle = JobPrices::bundle((int) $data['quantity']);
        $company = $request->user()->currentCompany();
        $hash = PaymentProof::hash($request->file('payment_proof'));
        if (! PaymentProof::claim($hash)) {
            return back()->withErrors(['payment_proof' => PaymentProof::USED]);
        }
        // The unique proof_hash index settles two uploads of the same slip at once.
        $stored = $request->file('payment_proof')->store('payment-proofs', 'local');
        try {
            $company->creditPurchases()->create([
                'quantity' => $bundle['quantity'],
                'price' => $bundle['price'],
                'discount_percent' => $bundle['discount'],
                'status' => 'menunggu',
                'proof_path' => $stored,
                'proof_hash' => $hash,
            ]);
        } catch (UniqueConstraintViolationException $e) {
            Storage::disk('local')->delete($stored);
            throw_unless(PaymentProof::isDuplicate($e), $e);

            return back()->withErrors(['payment_proof' => PaymentProof::USED]);
        }

        AdminAlerts::send('payment_proof', 'Bukti bayar bundel kredit', "{$company->name}: {$bundle['quantity']} kredit (".JobPrices::rupiah($bundle['price']).').', JobCreditPurchaseResource::getUrl('index'));

        return redirect()->route('company.credits')->with('status', 'Bukti transfer terkirim. Kredit bertambah setelah admin mengecek pembayaran.');
    }

    private function ensureVerified(Request $request): ?RedirectResponse
    {
        return $request->user()->isVerifiedCompany()
            ? null
            : redirect()->route('company.profile')->with('status', 'Lengkapi profil perusahaan dan tunggu verifikasi admin sebelum membeli kredit lowongan.');
    }
}
