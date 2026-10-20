<?php

namespace App\Http\Controllers;

use App\Models\Talent;
use App\Notifications\OfferReceived;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RecruitmentOfferController extends Controller
{
    public function store(Request $request, Talent $talent): RedirectResponse
    {
        $company = $request->user()->currentCompany();
        if (! $company?->isVerified()) {
            return redirect()->route('company.profile')->with('status', 'Ajukan Rekrut terbuka setelah perusahaan Anda diverifikasi admin.');
        }

        abort_unless($talent->is_visible, 422, 'Talenta sedang tidak menerima tawaran.');
        abort_unless($talent->availability->acceptsOffers(), 422, $talent->availability->offerRefusedMessage());

        $data = $request->validateWithBag('offer', [
            'company_name' => ['required', 'string', 'max:120'],
            'contact_name' => ['required', 'string', 'max:80'],
            'contact_email' => ['required', 'email', 'max:120'],
            'position' => ['required', 'string', 'max:160'],
            'start_date' => ['nullable', 'date', 'after_or_equal:today'],
            'duration' => ['nullable', 'integer', 'between:1,60'],
            'message' => ['required', 'string', 'min:20', 'max:1500'],
        ], [], [
            'company_name' => 'nama perusahaan',
            'contact_name' => 'nama HRD',
            'contact_email' => 'email HRD',
            'position' => 'posisi',
            'start_date' => 'tanggal mulai',
            'duration' => 'durasi',
            'message' => 'pesan',
        ]);

        // One format everywhere: whole months ("24 bulan").
        $data['duration'] = filled($data['duration'] ?? null) ? $data['duration'].' bulan' : null;

        $offer = $talent->offers()->create($data + ['company_id' => $company->id]);
        $talent->user?->notify(new OfferReceived($offer));

        return redirect()
            ->route('talents.show', $talent)
            ->with('offer_sent', $data['position']);
    }
}
