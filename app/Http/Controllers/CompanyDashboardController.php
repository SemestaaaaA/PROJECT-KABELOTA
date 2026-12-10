<?php

namespace App\Http\Controllers;

use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\RecruitmentOffer;
use App\Models\Talent;
use App\Models\Tender;
use App\Notifications\ApplicationStatusChanged;
use App\Services\HiringDecision;
use App\Support\CompanyDashboardData;
use App\Support\ListQuery;
use App\Support\TenderClosing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Company side: sent offers (contact revealed once the talent is interested or takes a job offer), own jobs, applicants. */
class CompanyDashboardController extends Controller
{
    public function dashboard(Request $request): View
    {
        $company = $request->user()->currentCompany();
        abort_unless($company, 403);

        return view('company.dashboard', ['company' => $company, 'd' => new CompanyDashboardData($company)]);
    }

    /** Sortable columns of Tawaran Terkirim => direction of the first click. */
    public const OFFER_SORTS = ['talenta' => 'asc', 'posisi' => 'asc', 'status' => 'asc', 'dikirim' => 'desc'];

    /** Sorting by status follows the process: still open first, then the outcomes. */
    private const OFFER_STATUS_ORDER = ['menunggu', 'diterima', 'tawaran_kerja', 'diambil', 'ditolak', 'kedaluwarsa', 'ditutup'];

    public function offers(Request $request): View
    {
        $list = new ListQuery($request);
        $sort = $list->choice('urut', self::OFFER_SORTS, 'dikirim');
        $dir = $list->direction(self::OFFER_SORTS[$sort]);
        $filters = [
            'status' => $list->choice('status', RecruitmentOffer::STATUSES),
            'q' => $list->search(),
            'dari' => $list->date('dari'),
            'sampai' => $list->date('sampai'),
        ];
        if ($filters['dari'] && $filters['sampai'] && $filters['dari']->gt($filters['sampai'])) {
            [$filters['dari'], $filters['sampai']] = [$filters['sampai'], $filters['dari']];
        }

        $query = $request->user()->currentCompany()->offers()->with('talent')
            ->when($filters['status'], fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($filters['q'], fn (Builder $q, string $term) => $q->where(fn (Builder $w) => ListQuery::whereContains($w, 'position', $term)
                ->orWhere(fn (Builder $o) => ListQuery::whereContains($o, 'job_offer_position', $term))
                ->orWhereHas('talent', fn (Builder $t) => ListQuery::whereContains($t, 'name', $term))))
            ->when($filters['dari'], fn (Builder $q, $from) => $q->whereDate('created_at', '>=', $from->toDateString()))
            ->when($filters['sampai'], fn (Builder $q, $to) => $q->whereDate('created_at', '<=', $to->toDateString()));

        // $sort and $dir come from the whitelists above, never straight from the request.
        match ($sort) {
            'talenta' => $query->orderBy(Talent::select('name')->whereColumn('talents.id', 'recruitment_offers.talent_id'), $dir),
            'posisi' => $query->orderBy('position', $dir),
            'status' => $query->orderByRaw(self::statusOrder(self::OFFER_STATUS_ORDER).' '.$dir),
            'dikirim' => $query->orderBy('created_at', $dir),
        };

        return view('company.offers', [
            'offers' => $query->orderBy('id', $dir)->paginate(config('kabelota.per_page'))->withQueryString(),
            'sort' => $sort,
            'dir' => $dir,
            'filters' => $filters,
            'filtered' => collect($filters)->filter()->isNotEmpty(),
        ]);
    }

    /** "case status when 'a' then 0 ... end": sort by process order. Values come from model constants only. */
    private static function statusOrder(array $statuses): string
    {
        return 'case status '.collect($statuses)->values()->map(fn (string $s, int $i) => "when '{$s}' then {$i}")->implode(' ').' else '.count($statuses).' end';
    }

    /**
     * Lowongan Saya tabs => the statuses shown in each, derived from status + closes_at.
     * Aktif: still on air or still being processed (tayang, menunggu verifikasi pembayaran).
     * Riwayat: finished for good: ditutup early by the company, kedaluwarsa (status aktif but closes_at passed),
     * and ditolak (final admin decision with a reason; the company posts again). Perlu revisi stays in Aktif until resent.
     */
    public const JOB_TABS = [
        'aktif' => ['tayang' => 'Tayang', 'menunggu_verifikasi' => 'Menunggu verifikasi', 'perlu_revisi' => 'Perlu revisi'],
        'riwayat' => ['ditutup' => 'Ditutup', 'kedaluwarsa' => 'Masa tayang habis', 'ditolak' => 'Ditolak admin'],
    ];

    /** Sorts of Lowongan Saya => default direction. */
    public const JOB_SORTS = ['dibuat' => 'desc', 'tayang_sampai' => 'asc', 'pelamar' => 'desc', 'pelamar_baru' => 'desc', 'dilihat' => 'desc'];

    public const JOB_SORT_LABELS = ['dibuat' => 'Tanggal dibuat', 'tayang_sampai' => 'Tayang sampai', 'pelamar' => 'Jumlah pelamar', 'pelamar_baru' => 'Pelamar baru', 'dilihat' => 'Paling sering dilihat'];

    public function jobs(Request $request): View
    {
        $company = $request->user()->currentCompany();
        $list = new ListQuery($request);
        $tab = $list->choice('tab', self::JOB_TABS, 'aktif');
        $sort = $list->choice('urut', self::JOB_SORTS, 'dibuat');
        $dir = $list->direction(self::JOB_SORTS[$sort]);
        $filters = [
            'status' => $list->choice('status', self::JOB_TABS[$tab]),
            'paket' => $list->choice('paket', config('kabelota.packages')),
            'q' => $list->search(),
        ];

        // Search and package narrow both tabs (so the counts show where matches are); status belongs to one tab.
        $base = fn () => JobPosting::query()->where('company_id', $company->id)
            ->when($filters['paket'], fn (Builder $q, string $package) => $q->where('package', $package))
            ->when($filters['q'], fn (Builder $q, string $term) => ListQuery::whereContains($q, 'title', $term));
        $inTab = fn (Builder $q, string $key, ?string $status = null) => $q->where(function (Builder $w) use ($key, $status) {
            foreach ($status ? [$status] : array_keys(self::JOB_TABS[$key]) as $s) {
                $w->orWhere(fn (Builder $one) => self::jobStatus($one, $s));
            }
        });

        $query = $inTab($base(), $tab, $filters['status'])->withCount([
            'applications',
            'applications as new_applications_count' => fn ($q) => $q->where('status', 'baru'),
        ]);
        match ($sort) {
            'dibuat' => $query->orderBy('created_at', $dir),
            'tayang_sampai' => $query->orderBy('closes_at', $dir),
            'pelamar' => $query->orderBy('applications_count', $dir),
            'pelamar_baru' => $query->orderBy('new_applications_count', $dir),
            'dilihat' => $query->orderBy('views_count', $dir),
        };

        $keep = array_filter([
            'q' => $filters['q'] ?: null,
            'paket' => $filters['paket'],
            'urut' => $sort !== 'dibuat' || $dir !== 'desc' ? $sort : null,
            'arah' => $sort !== 'dibuat' || $dir !== 'desc' ? $dir : null,
        ]);

        return view('company.jobs', [
            'jobs' => $query->orderByDesc('id')->paginate(config('kabelota.per_page'))->withQueryString(),
            'tab' => $tab,
            'tabs' => collect(self::JOB_TABS)->map(fn ($statuses, string $key) => [
                'label' => $key === 'aktif' ? 'Aktif' : 'Riwayat',
                'count' => $inTab($base(), $key)->count(),
                'url' => route('company.jobs', ($key === 'aktif' ? [] : ['tab' => $key]) + $keep),
            ]),
            'sort' => $sort,
            'dir' => $dir,
            'filters' => $filters,
            'filtered' => collect($filters)->filter()->isNotEmpty(),
            'hasAny' => $company->jobPostings()->exists(),
        ]);
    }

    /** One derived status of a posting (see JOB_TABS). */
    private static function jobStatus(Builder $q, string $status): void
    {
        match ($status) {
            'tayang' => $q->where('status', 'aktif')->whereDate('closes_at', '>=', today()),
            'kedaluwarsa' => $q->where('status', 'aktif')->whereDate('closes_at', '<', today()),
            default => $q->where('status', $status),
        };
    }

    /** Talenta direkrut sorts => default direction. */
    public const HIRED_SORTS = ['diambil' => 'desc', 'nama' => 'asc'];

    public const HIRED_SOURCES = ['rekrut' => 'Ajukan Rekrut', 'lamaran' => 'Lamaran'];

    /**
     * Talents who took this company's job offer (status diambil), from both paths. One row per record: a person
     * hired through an offer and an application shows twice, each with its source. Contact is open (diambil).
     */
    public function hired(Request $request): View|RedirectResponse
    {
        if (! $request->user()->isVerifiedCompany()) {
            return redirect()->route('company.profile')->with('status', 'Halaman Talenta direkrut terbuka setelah perusahaan Anda diverifikasi admin.');
        }

        $company = $request->user()->currentCompany();
        $list = new ListQuery($request);
        $sort = $list->choice('urut', self::HIRED_SORTS, 'diambil');
        $dir = $list->direction(self::HIRED_SORTS[$sort]);
        $filters = ['sumber' => $list->choice('sumber', self::HIRED_SOURCES), 'q' => $list->search()];

        $match = fn (Builder $query) => $query->where('status', 'diambil')
            ->when($filters['q'], fn (Builder $q, string $term) => $q->where(fn (Builder $w) => ListQuery::whereContains($w, 'job_offer_position', $term)
                ->orWhereHas('talent', fn (Builder $t) => ListQuery::whereContains($t, 'name', $term))));

        $records = collect()
            ->concat($filters['sumber'] === 'lamaran' ? [] : $match(RecruitmentOffer::query()->where('company_id', $company->id))->with('talent')->get())
            ->concat($filters['sumber'] === 'rekrut' ? [] : $match(JobApplication::query()->whereHas('jobPosting', fn (Builder $j) => $j->where('company_id', $company->id)))->with(['talent', 'jobPosting.tender'])->get());

        $key = $sort === 'nama'
            ? fn ($r) => mb_strtolower($r->talent->name)
            : fn ($r) => $r->{$r::ANSWERED_AT}?->getTimestamp() ?? 0;
        $sorted = ($dir === 'asc' ? $records->sortBy($key) : $records->sortByDesc($key))->values();

        $perPage = (int) config('kabelota.per_page');
        $page = LengthAwarePaginator::resolveCurrentPage();

        return view('company.hired', [
            'hires' => (new LengthAwarePaginator($sorted->forPage($page, $perPage)->values(), $sorted->count(), $perPage, $page, [
                'path' => $request->url(), 'pageName' => 'page',
            ]))->withQueryString(),
            'sort' => $sort,
            'dir' => $dir,
            'filters' => $filters,
            'filtered' => collect($filters)->filter()->isNotEmpty(),
        ]);
    }

    public function closeJob(Request $request, JobPosting $job): RedirectResponse
    {
        abort_unless($job->company_id === $request->user()->currentCompany()?->id, 403);
        abort_unless($job->status === 'aktif', 422);

        $job->update(['status' => 'ditutup']);

        return back()->with('toast', "Lowongan \"{$job->title}\" ditutup. Pelamar yang sudah masuk tetap bisa Anda tinjau.");
    }

    /** Applicant tabs: key => statuses (null = all). */
    private const APPLICANT_FILTERS = [
        'semua' => null,
        'baru' => ['baru'],
        'ditinjau' => ['ditinjau'],
        'tawaran' => ['tawaran_kerja'],
        'selesai' => ['diambil', 'ditolak', 'ditutup', 'kedaluwarsa'],
    ];

    /** A tender position (reached from an email or an old link) moves to its page under the tender. */
    public function applicants(Request $request, string $job): View|RedirectResponse
    {
        $posting = JobPosting::withoutGlobalScope(JobPosting::STANDALONE)->findOrFail($job);
        abort_unless($posting->company_id === $request->user()->currentCompany()?->id, 403);
        if ($posting->isTenderPosition()) {
            return redirect()->route('company.tenders.applicants', [$posting->tender_id, $posting->id] + $request->only('status'));
        }

        return $this->applicantsPage($request, $posting);
    }

    /** Applicants of one Tender Proyek position: owner only, anything else is a 404 (like every tender route). */
    public function tenderApplicants(Request $request, Tender $tender, int $position): View
    {
        abort_unless($tender->company_id === $request->user()->currentCompany()?->id, 404);
        $job = $tender->positions()->whereKey($position)->firstOrFail();
        $job->setRelation('tender', $tender);

        return $this->applicantsPage($request, $job);
    }

    private function applicantsPage(Request $request, JobPosting $job): View
    {
        $status = $request->query('status');
        $filter = is_string($status) && array_key_exists($status, self::APPLICANT_FILTERS) ? $status : 'semua';
        $perStatus = $job->applications()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $tender = $job->isTenderPosition() ? $job->tender : null;

        return view('company.applicants', [
            'job' => $job,
            'tender' => $tender,
            'url' => fn (?string $key = null) => $tender
                ? route('company.tenders.applicants', [$tender, $job] + ($key && $key !== 'semua' ? ['status' => $key] : []))
                : route('company.applicants', $key && $key !== 'semua' ? [$job, 'status' => $key] : $job),
            'offersClosed' => TenderClosing::refusesOffers($job),
            'filter' => $filter,
            'tabs' => collect(self::APPLICANT_FILTERS)->map(fn (?array $statuses) => $statuses ? $perStatus->only($statuses)->sum() : $perStatus->sum()),
            'applications' => $job->applications()->with($tender ? ['talent.primaryCertification', 'talent.certifications', 'talent.educations'] : ['talent.primaryCertification'])
                ->when(self::APPLICANT_FILTERS[$filter], fn ($q, array $statuses) => $q->whereIn('status', $statuses))
                ->orderByRaw("case status when 'tawaran_kerja' then 0 when 'baru' then 1 when 'ditinjau' then 2 when 'diambil' then 3 else 4 end")
                ->latest()->get(),
        ]);
    }

    public function updateApplication(Request $request, JobApplication $application): RedirectResponse
    {
        abort_unless($application->jobPosting->company_id === $request->user()->currentCompany()?->id, 403);
        abort_unless($application->companyCanChangeStatus(), 422, 'Status lamaran ini sudah final.');

        $data = $request->validate([
            'status' => ['required', Rule::in(JobApplication::COMPANY_STATUSES)],
            'reason' => ['nullable', Rule::in(JobApplication::REJECT_REASONS)],
            'note' => ['nullable', 'string', 'max:300'],
        ], ['reason.in' => 'Pilih alasan dari daftar.'], ['reason' => 'alasan', 'note' => 'catatan']);

        // Only a rejection carries a note; "Lainnya" contributes nothing beyond the free text.
        $note = $data['status'] === 'ditolak'
            ? collect([($data['reason'] ?? null) === 'Lainnya' ? null : ($data['reason'] ?? null), $data['note'] ?? null])
                ->filter(fn ($part) => filled($part))->map(fn ($part) => rtrim(trim($part), '.'))->implode('. ')
            : '';
        $note = $note === '' ? null : (str_ends_with($note, '!') || str_ends_with($note, '?') ? $note : $note.'.');

        $changed = $application->status !== $data['status'];
        $application->update(['status' => $data['status'], 'status_changed_at' => now(), 'company_note' => $note]);
        if ($changed && $data['status'] !== 'baru') {
            $application->talent->user?->notify(new ApplicationStatusChanged($application));
        }

        return back()->with('status', 'Status lamaran '.Str::before($application->talent->name, ',').' diubah ke '.$application->statusLabel().'.');
    }

    public function offerJob(Request $request, string $type, int $id, HiringDecision $hiring): RedirectResponse
    {
        $record = HiringDecision::find($type, $id);
        abort_unless($record->companyId() === $request->user()->currentCompany()?->id, 403);

        $data = $request->validate([
            'job_offer_position' => ['required', 'string', 'max:120'],
            'job_offer_start_date' => ['required', 'date', 'after_or_equal:today'],
            'job_offer_note' => ['nullable', 'string', 'max:500'],
        ], [], ['job_offer_position' => 'posisi', 'job_offer_start_date' => 'tanggal mulai', 'job_offer_note' => 'catatan']);

        $hiring->offerJob($record, $data);

        return back()->with('status', 'Tawaran kerja terkirim ke '.Str::before($record->talent->name, ',').'. Talenta punya '.HiringDecision::OFFER_DAYS.' hari untuk menjawab.');
    }
}
