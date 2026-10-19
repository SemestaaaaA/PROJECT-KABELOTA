<?php

namespace App\Http\Controllers;

use App\Filament\Resources\ProfileListingPurchases\ProfileListingPurchaseResource;
use App\Models\Talent;
use App\Support\AdminAlerts;
use App\Support\JobPrices;
use App\Support\PaidListing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        ]);
    }

    public function buy(Request $request): RedirectResponse
    {
        $talent = $this->talent($request) ?? abort(404);

        $request->validate([
            'payment_proof' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:2048'],
        ], [
            'payment_proof.required' => 'Unggah bukti transfer supaya admin bisa memverifikasi.',
        ], ['payment_proof' => 'bukti transfer']);

        // Price and quantity from the current settings, never from the form; both stay on the row afterwards.
        $purchase = $talent->listingPurchases()->create([
            'quantity' => PaidListing::credits(),
            'price' => PaidListing::price(),
            'status' => 'menunggu',
            'proof_path' => $request->file('payment_proof')->store('payment-proofs', 'local'),
        ]);

        AdminAlerts::send('payment_proof', 'Bukti bayar paket tayang', "{$talent->name}: {$purchase->quantity} kredit tayang (".JobPrices::rupiah($purchase->price).').', ProfileListingPurchaseResource::getUrl('index'));

        return redirect()->route('talent.listing')->with('status', 'Bukti transfer terkirim. Kredit tayang bertambah setelah admin mengecek pembayaran.');
    }

    public function activate(Request $request): RedirectResponse
    {
        $talent = $this->talent($request) ?? abort(404);
        $listing = PaidListing::activate($talent);

        return redirect()->route('talent.listing')->with('status', 'Profil Anda tayang sampai '.$listing->ends_at->translatedFormat('j F Y, H.i').'.');
    }

    /** The signed-in talent's profile while sales are open; 404 when the admin switch is off. */
    private function talent(Request $request): ?Talent
    {
        abort_unless(PaidListing::enabled(), 404);

        return $request->user()->talent;
    }
}
