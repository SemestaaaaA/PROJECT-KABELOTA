<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\JobPosting;
use App\Models\Tender;
use App\Support\JobPrices;
use App\Support\Package;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class JobPostingController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
            'lokasi' => ['nullable', Rule::in(config('kabelota.locations'))],
            'paket' => ['nullable', Rule::in(array_keys(JobPrices::packages()))],
            // Who may apply: postings for this talent type plus those open to both.
            'untuk' => ['nullable', Rule::in(['mahasiswa', 'alumni'])],
        ]);

        $jobs = JobPosting::with('company')->withCount('applications')
            ->open()
            ->when($filters['q'] ?? null, fn ($q, $t) => $q->where('title', 'like', "%{$t}%"))
            ->when($filters['lokasi'] ?? null, fn ($q, $l) => $q->where('location', $l))
            ->when($filters['paket'] ?? null, fn ($q, $p) => $q->where('package', $p))
            ->when($filters['untuk'] ?? null, fn ($q, $type) => $q->openTo($type))
            ->featuredOrder()
            ->paginate(12)
            ->withQueryString();

        // Tender Proyek switch above the list (war_tender): only the count of live tenders.
        $tenderCount = Package::has('war_tender') ? Tender::live()->count() : null;

        return view('jobs.index', compact('jobs', 'filters', 'tenderCount'));
    }

    public function show(JobPosting $job): View
    {
        abort_unless($job->status === 'aktif', 404);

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
}
