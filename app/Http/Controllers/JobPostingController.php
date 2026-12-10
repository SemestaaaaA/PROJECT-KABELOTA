<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\JobPosting;
use App\Models\Tender;
use App\Support\JobPrices;
use App\Support\ListQuery;
use App\Support\Package;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class JobPostingController extends Controller
{
    /** Listings a guest sees in full on the job, tender and company pages; the rest render as locked cards. */
    public const GUEST_FULL = 3;

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
            'lokasi' => ['nullable', Rule::in(config('kabelota.locations'))],
            'paket' => ['nullable', Rule::in(array_keys(JobPrices::packages()))],
            'konsentrasi' => ['nullable', Rule::in(config('kabelota.concentrations'))],
            // Who may apply: postings for this talent type plus those open to both.
            'untuk' => ['nullable', Rule::in(['mahasiswa', 'alumni'])],
        ]);

        $jobs = JobPosting::with('company')->withCount('applications')
            ->open()
            ->when($filters['q'] ?? null, fn ($q, $t) => ListQuery::whereContains($q, 'title', $t))
            ->when($filters['lokasi'] ?? null, fn ($q, $l) => $q->where('location', $l))
            ->when($filters['paket'] ?? null, fn ($q, $p) => $q->where('package', $p))
            // A posting without a concentration ("Semua") is open to every concentration, so it matches too.
            ->when($filters['konsentrasi'] ?? null, fn ($q, $k) => $q->where(fn ($w) => $w->where('concentration', $k)->orWhereNull('concentration')))
            ->when($filters['untuk'] ?? null, fn ($q, $type) => $q->openTo($type))
            ->featuredOrder()
            // Guests: page 1 only; the view shows the top GUEST_FULL in full and locks the rest.
            ->paginate(12, ['*'], 'page', $request->user() ? null : 1)
            ->withQueryString();

        // Tender Proyek switch above the list (war_tender): only the count of live tenders.
        $tenderCount = Package::has('war_tender') ? Tender::live()->count() : null;

        return view('jobs.index', compact('jobs', 'filters', 'tenderCount'));
    }

    public function show(Request $request, JobPosting $job): View
    {
        abort_unless($job->status === 'aktif', 404);
        $this->countView($request, $job);

        return view('jobs.show', [
            'job' => $job->load('company')->loadCount('applications'),
            'closed' => $job->closes_at->lt(today()),
        ]);
    }

    public function company(Company $company): View
    {
        abort_unless($company->isVerified(), 404);

        return view('company.public', [
            'company' => $company,
            'jobs' => $company->jobPostings()->with('company')->withCount('applications')->open()->featuredOrder()->get(),
        ]);
    }

    /**
     * Statistik untuk perusahaan: satu tayangan per sesi per lowongan. Tim perusahaan itu sendiri, admin, dan
     * perayap (bot) tidak dihitung.
     */
    private function countView(Request $request, JobPosting $job): void
    {
        $user = $request->user();
        $key = 'viewed_jobs';
        $seen = (array) $request->session()->get($key, []);
        if (in_array($job->id, $seen, true) || $user?->isAdmin()
            || ($user && $job->company_id && $user->currentCompany()?->id === $job->company_id)
            || preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit/i', (string) $request->userAgent())) {
            return;
        }
        JobPosting::whereKey($job->id)->increment('views_count');
        $request->session()->put($key, array_slice([...$seen, $job->id], -200));
    }
}
