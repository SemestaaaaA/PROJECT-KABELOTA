<?php

namespace App\Http\Controllers;

use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\RecruitmentOffer;
use App\Models\Talent;
use App\Models\Tender;
use App\Notifications\ApplicationReceived;
use App\Notifications\OfferAnswered;
use App\Services\HiringDecision;
use App\Support\TenderDigest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Talent side: incoming offers (Tertarik/Tolak) and own job applications. */
class TalentInboxController extends Controller
{
    private function talent(Request $request): ?Talent
    {
        return Talent::where('user_id', $request->user()->id)->first();
    }

    private function toProfile(): RedirectResponse
    {
        return redirect()->route('profile.edit')->with('status', 'Buat profil dulu untuk menerima tawaran dan melamar.');
    }

    public function offers(Request $request): View|RedirectResponse
    {
        if (! $talent = $this->talent($request)) {
            return $this->toProfile();
        }

        return view('talent.offers', [
            'offers' => $talent->offers()->with('company')->orderByRaw("status = 'tawaran_kerja' desc, status = 'menunggu' desc")->latest()->get(),
            'openProcesses' => HiringDecision::openFor($talent),
        ]);
    }

    public function respond(Request $request, RecruitmentOffer $offer): RedirectResponse
    {
        abort_unless($offer->talent?->user_id === $request->user()->id, 403);
        abort_unless($offer->status === 'menunggu', 422, 'Tawaran ini sudah dijawab.');

        $data = $request->validate([
            'decision' => ['required', Rule::in(['diterima', 'ditolak'])],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        $offer->update(['status' => $data['decision'], 'response_note' => $data['note'] ?? null, 'responded_at' => now()]);
        $offer->company?->user?->notify(new OfferAnswered($offer));

        return redirect()->route('talent.offers')->with('status', $data['decision'] === 'diterima'
            ? "Anda tertarik dengan tawaran {$offer->company_name}. Tunggu tawaran kerja finalnya. Nomor HP dan email Anda baru terbuka kalau Anda mengambil tawaran itu."
            : "Tawaran dari {$offer->company_name} ditolak. Kontak Anda tetap tersembunyi.");
    }

    public function applications(Request $request): View|RedirectResponse
    {
        if (! $talent = $this->talent($request)) {
            return $this->toProfile();
        }

        return view('talent.applications', [
            'applications' => $talent->applications()->with(['jobPosting.company', 'jobPosting.tender'])->orderByRaw("status = 'tawaran_kerja' desc")->latest()->get(),
            'openProcesses' => HiringDecision::openFor($talent),
        ]);
    }

    public function apply(Request $request, JobPosting $job): RedirectResponse
    {
        $talent = $this->talent($request);
        if (! $talent) {
            return redirect()->route('profile.edit')->with('status', 'Buat profil dulu supaya perusahaan bisa menilai lamaran Anda.');
        }
        abort_unless($job->status === 'aktif' && $job->closes_at->gte(today()), 404);
        abort_unless($job->acceptsTalent($talent), 422, $job->audienceRefusedMessage($talent));

        [$application, $created] = $this->submit($request, $talent, $job);

        return redirect()->route('talent.applications')->with('status', $created
            ? "Lamaran untuk \"{$job->title}\" terkirim. Profil dan CV Anda bisa dilihat perusahaan."
            : 'Anda sudah melamar lowongan ini sebelumnya.');
    }

    /**
     * Tender Proyek (war_tender): apply to one position of a live tender. Same profile, audience and duplicate
     * rules as a normal posting, plus: the position has places left and a talent applies to at most
     * Tender::MAX_APPLICATIONS positions of one tender. The talent row is locked so two parallel requests cannot
     * both pass the limit.
     */
    public function applyTender(Request $request, Tender $tender, int $position): RedirectResponse
    {
        $talent = $this->talent($request);
        if (! $talent) {
            return redirect()->route('profile.edit')->with('status', 'Buat profil dulu supaya perusahaan bisa menilai lamaran Anda.');
        }
        $tender->loadMissing('company');
        abort_unless($tender->isLive(), 404);
        $job = $tender->positions()->with('company')->whereKey($position)->where('status', 'aktif')->firstOrFail();
        abort_unless($job->acceptsTalent($talent), 422, $job->audienceRefusedMessage($talent));

        [, $created] = DB::transaction(function () use ($request, $talent, $tender, $job) {
            Talent::whereKey($talent->id)->lockForUpdate()->first();
            if (JobApplication::where('job_posting_id', $job->id)->where('talent_id', $talent->id)->exists()) {
                return [null, false];
            }
            abort_if($job->fresh()->isFull(), 422, 'Posisi ini sudah terisi. Pilih posisi lain yang masih tersedia.');
            $here = JobApplication::where('talent_id', $talent->id)->whereIn('job_posting_id', $tender->positions()->reorder()->select('id'))->count();
            abort_if($here >= Tender::MAX_APPLICATIONS, 422, 'Anda sudah melamar '.Tender::MAX_APPLICATIONS.' posisi di tender ini. Satu talenta paling banyak 2 posisi per tender.');

            return $this->submit($request, $talent, $job);
        });
        // One "pelamar baru" email per tender per 6 hours, not one per applicant (see TenderDigest).
        if ($created) {
            TenderDigest::sendIfDue($tender);
        }

        return redirect()->route('talent.applications')->with('status', $created
            ? "Lamaran untuk posisi \"{$job->title}\" di tender \"{$tender->title}\" terkirim. Profil dan CV Anda bisa dilihat perusahaan."
            : 'Anda sudah melamar posisi ini sebelumnya.');
    }

    /** @return array{0: JobApplication, 1: bool} the application and whether it was just created */
    private function submit(Request $request, Talent $talent, JobPosting $job): array
    {
        $data = $request->validate(['message' => ['nullable', 'string', 'max:600']], [], ['message' => 'pesan']);

        $application = JobApplication::firstOrCreate(
            ['job_posting_id' => $job->id, 'talent_id' => $talent->id],
            ['message' => $data['message'] ?? null, 'status' => 'baru'],
        );

        if ($application->wasRecentlyCreated && ! $job->isTenderPosition()) {
            $job->company->user?->notify(new ApplicationReceived($application));
        }

        return [$application, $application->wasRecentlyCreated];
    }

    public function acceptJob(Request $request, string $type, int $id, HiringDecision $hiring): RedirectResponse
    {
        $record = $this->ownJobOffer($request, $type, $id);
        $data = $request->validate(['farewell' => ['nullable', 'string', 'max:500']], [], ['farewell' => 'pesan']);

        try {
            $hiring->accept($record, $data['farewell'] ?? null);
        } catch (HttpException $e) {
            abort_unless($e->getStatusCode() === 422, $e->getStatusCode(), $e->getMessage());

            return redirect()->route($record->talentInboxRoute())->with('status', $e->getMessage());
        }

        return redirect()->route($record->talentInboxRoute())->with('status',
            "Selamat! Anda mengambil tawaran {$record->job_offer_position} di {$record->companyName()}. Proses dengan perusahaan lain sudah ditutup dan status Anda kini Terikat kontrak.");
    }

    public function declineJob(Request $request, string $type, int $id, HiringDecision $hiring): RedirectResponse
    {
        $record = $this->ownJobOffer($request, $type, $id);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:300']], [], ['note' => 'alasan']);

        try {
            $hiring->decline($record, $data['note'] ?? null);
        } catch (HttpException $e) {
            abort_unless($e->getStatusCode() === 422, $e->getStatusCode(), $e->getMessage());

            return redirect()->route($record->talentInboxRoute())->with('status', $e->getMessage());
        }

        return redirect()->route($record->talentInboxRoute())->with('status', "Tawaran kerja dari {$record->companyName()} ditolak.");
    }

    private function ownJobOffer(Request $request, string $type, int $id): RecruitmentOffer|JobApplication
    {
        $record = HiringDecision::find($type, $id);
        abort_unless($record->talent?->user_id === $request->user()->id, 403);

        return $record;
    }
}
