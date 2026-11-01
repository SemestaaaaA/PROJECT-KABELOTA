<?php

namespace App\Http\Controllers;

use App\Filament\Resources\ProfileListingPurchases\ProfileListingPurchaseResource;
use App\Models\ProfileListingPurchase;
use App\Models\Talent;
use App\Support\AdminAlerts;
use App\Support\JobPrices;
use App\Support\PaidListing;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Tayang profil (paid_listing): credits, buying a package by bank transfer, and starting a 14-day listing. */
class ProfileListingController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $talent = $this->talent($request);
        if (! $talent) {
            return redirect()->route('profile.edit')->with('status', 'Lengkapi profil dulu sebelum menayangkan profil.');
        }
        $talent->loadMissing('primaryCertification');
        $active = PaidListing::active($talent);

        return view('talent.listing', [
            'talent' => $talent,
            'active' => $active,
            'blocker' => $active ? null : PaidListing::blocker($talent, $active),
            'purchases' => $talent->listingPurchases()->latest()->limit(20)->get(),
            'history' => $talent->listings()->latest('starts_at')->limit(10)->get(),
            'price' => PaidListing::price(),
            'credits' => PaidListing::credits(),
            'days' => PaidListing::days(),
            'selling' => PaidListing::enabled(),
        ]);
    }

    public function buy(Request $request): RedirectResponse
    {
        abort_unless(PaidListing::enabled(), 404);
        $talent = $this->talent($request) ?? abort(404);

        $request->validate([
            'payment_proof' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:2048'],
        ], [
            'payment_proof.required' => 'Unggah bukti transfer supaya admin bisa memverifikasi.',
        ], ['payment_proof' => 'bukti transfer']);

        if ($reason = PaidListing::purchaseBlocker($talent)) {
            return back()->withErrors(['listing_buy' => $reason]);
        }

        // One transfer slip pays for one package: the same file (by content) is refused the second time.
        $file = $request->file('payment_proof');
        $hash = hash_file('sha256', $file->getRealPath());
        if (ProfileListingPurchase::where('proof_hash', $hash)->exists()) {
            return back()->withErrors(['payment_proof' => 'Bukti transfer ini sudah pernah dipakai. Unggah bukti transfer yang baru.']);
        }

        // Price and quantity from the current settings, never from the form; both stay on the row afterwards.
        // The unique proof_hash index and the talent row lock settle two requests at once.
        $stored = null;
        try {
            $purchase = DB::transaction(function () use ($talent, $file, $hash, &$stored) {
                $row = Talent::whereKey($talent->getKey())->lockForUpdate()->firstOrFail();
                if ($reason = PaidListing::purchaseBlocker($row)) {
                    throw ValidationException::withMessages(['listing_buy' => $reason]);
                }

                return $row->listingPurchases()->create([
                    'quantity' => PaidListing::credits(),
                    'price' => PaidListing::price(),
                    'status' => 'menunggu',
                    'proof_path' => $stored = $file->store('payment-proofs', 'local'),
                    'proof_hash' => $hash,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            $stored && Storage::disk('local')->delete($stored);

            return back()->withErrors(['payment_proof' => 'Bukti transfer ini sudah pernah dipakai. Unggah bukti transfer yang baru.']);
        }

        AdminAlerts::send('payment_proof', 'Bukti bayar paket tayang', "{$talent->name}: {$purchase->quantity} kredit tayang (".JobPrices::rupiah($purchase->price).').', ProfileListingPurchaseResource::getUrl('index'));

        return redirect()->route('talent.listing')->with('status', 'Bukti transfer terkirim. Kredit tayang bertambah setelah admin mengecek pembayaran.');
    }

    public function activate(Request $request): RedirectResponse
    {
        $talent = $this->talent($request) ?? abort(404);
        $listing = PaidListing::activate($talent);

        return redirect()->route('talent.listing')->with('status', 'Profil Anda tayang sampai '.$listing->ends_at->translatedFormat('j F Y, H.i').'.');
    }

    /**
     * The signed-in talent's profile. 404 unless the talent may use listing (PaidListing::available): with sales
     * off, only talents who already paid or listed get through. Buying checks PaidListing::enabled() itself.
     */
    private function talent(Request $request): ?Talent
    {
        $talent = $request->user()->talent;
        if ($talent) {
            abort_unless(PaidListing::available($talent), 404);
        } else {
            abort_unless(PaidListing::enabled(), 404);
        }

        return $talent;
    }
}
