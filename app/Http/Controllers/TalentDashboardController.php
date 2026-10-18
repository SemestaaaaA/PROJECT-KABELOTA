<?php

namespace App\Http\Controllers;

use App\Models\Talent;
use App\Services\HiringDecision;
use App\Support\HireExperience;
use App\Support\TalentDashboardData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Talent home (what needs an answer) and "Perusahaan saya" (hires and finished processes). */
class TalentDashboardController extends Controller
{
    /** Finished processes shown under "Riwayat proses". */
    private const HISTORY_STATUSES = ['ditutup', 'kedaluwarsa', 'ditolak'];

    private function talent(Request $request): ?Talent
    {
        return Talent::where('user_id', $request->user()->id)->first();
    }

    public function dashboard(Request $request): View
    {
        // Without a profile the page shows a "Buat profil" prompt instead of empty cards.
        $talent = $this->talent($request);

        return view('talent.dashboard', ['talent' => $talent, 'd' => $talent ? new TalentDashboardData($talent) : null]);
    }

    public function companies(Request $request): View|RedirectResponse
    {
        if (! $talent = $this->talent($request)) {
            return redirect()->route('profile.edit')->with('status', 'Buat profil dulu untuk menerima tawaran dan melamar.');
        }

        $statuses = ['diambil', ...self::HISTORY_STATUSES];
        $records = $talent->offers()->with('company')->whereIn('status', $statuses)->get()
            ->concat($talent->applications()->with('jobPosting.company', 'jobPosting.tender')->whereIn('status', $statuses)->get());
        [$hired, $history] = $records->partition(fn ($r) => $r->status === 'diambil');

        return view('talent.companies', [
            'talent' => $talent,
            'hired' => $hired->sortByDesc(fn ($r) => $r->{$r::ANSWERED_AT}?->getTimestamp() ?? 0)->values(),
            // Newest change first: when it closed, expired or was rejected.
            'history' => $history->sortByDesc(fn ($r) => $r->updated_at?->getTimestamp() ?? 0)->values(),
        ]);
    }

    /** "Tambahkan ke pengalaman" (hire_to_experience, route gated by the feature middleware). */
    public function addExperience(Request $request, string $type, int $id): RedirectResponse
    {
        $record = HiringDecision::find($type, $id);
        // Another talent's record answers like a missing one, so its existence is not revealed.
        abort_unless($record->talent?->user_id === $request->user()->id, 404);
        abort_unless($record->status === 'diambil', 422, 'Hanya tawaran kerja yang sudah Anda ambil yang bisa ditambahkan ke pengalaman.');
        abort_if($reason = HireExperience::blockedReason($record), 422, $reason.'.');

        $record->loadMissing($record->typeKey() === 'lamaran' ? 'jobPosting.company' : 'company');

        return back()->with('toast', HireExperience::add($record)
            ? 'Pengalaman di '.$record->companyName().' ditambahkan ke '.HireExperience::sectionLabel($record->talent->isAlumni()).' di profil Anda.'
            : ['message' => 'Pengalaman ini sudah ada di profil Anda.', 'type' => 'info']);
    }
}
