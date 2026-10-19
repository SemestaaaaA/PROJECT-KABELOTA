<?php

namespace App\Http\Controllers;

use App\Enums\Availability;
use App\Models\Certification;
use App\Models\Talent;
use App\Support\Package;
use App\Support\ProfileChoices;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TalentController extends Controller
{
    public const GUEST_LIMIT = 12;

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
            'tipe' => ['nullable', Rule::in(['alumni', 'mahasiswa'])],
            'konsentrasi' => ['nullable', 'string', ProfileChoices::rule('concentration')],
            'jabatan' => ['nullable', 'string', ProfileChoices::rule('jabatan_kerja')],
            'pendidikan' => ['nullable', 'string', Rule::in(array_keys(config('kabelota.education_levels')))],
            'jenjang' => ['nullable', 'array'],
            'jenjang.*' => [Rule::in(array_keys(config('kabelota.jenjang')))],
            'pengalaman' => ['nullable', 'integer', 'min:0', 'max:40'],
            'lokasi' => ['nullable', 'string', ProfileChoices::rule('location')],
            'status' => ['nullable', 'array'],
            'status.*' => [Rule::enum(Availability::class)],
            'view' => ['nullable', Rule::in(['grid', 'list'])],
            'terverifikasi' => ['nullable', 'boolean'],
            'direkomendasikan' => ['nullable', 'boolean'],
            'tayang' => ['nullable', 'boolean'],
            'urut' => ['nullable', Rule::in(['relevan', 'jenjang', 'pengalaman', 'terbaru'])],
        ]);

        // "Only verified SKK" belongs to the SKK verification feature; outside the package the query is ignored.
        $skkCheck = Package::has('skk_verification');
        if (! $skkCheck) {
            unset($filters['terverifikasi']);
        }
        if (! Package::has('endorsement')) {
            unset($filters['direkomendasikan']);
        }
        if (! Package::has('paid_listing')) {
            unset($filters['tayang']);
        }

        // Guests: no name search, grid only, the first guest_limit cards (limited fields, see talent-card-guest).
        $guest = ! $request->user();
        if ($guest) {
            unset($filters['q'], $filters['view']);
        }

        // Sorting by SKK level only uses an SKK that counts: unverified ones sort like no SKK.
        $topLevel = Certification::select('jenjang')
            ->whereColumn('talent_id', 'talents.id')
            ->when($skkCheck, fn ($q) => $q->whereRaw('talents.skk_verified_at is not null'))
            ->orderByDesc('jenjang')
            ->limit(1);

        $query = Talent::query()->with(['primaryCertification', 'educations'])->search($filters)
            ->when($filters['tayang'] ?? null, fn ($q) => $q->whereHas('listings', fn ($l) => $l->active()));

        // Summary of the whole filtered set, not just this page.
        $summary = (clone $query)->toBase()->reorder()
            ->selectRaw("sum(case when type = 'alumni' then 1 else 0 end) as alumni")
            ->selectRaw("sum(case when type = 'mahasiswa' then 1 else 0 end) as mahasiswa")
            ->selectRaw("sum(case when availability = 'tersedia' then 1 else 0 end) as tersedia")
            ->first();

        // After the summary clone: the summary selects aggregates only.
        $query->withListedNow();

        $sort = $filters['urut'] ?? 'relevan';
        // Paid listings (paid_listing) come first in the default order, and always for guests' limited cards.
        if ($sort === 'relevan' || $guest) {
            $query->listedFirst();
        }
        match ($sort) {
            'jenjang' => $query->orderByDesc($topLevel)->orderBy('experience_since'),
            'pengalaman' => $query->orderByRaw('experience_since is null')->orderBy('experience_since'),
            'terbaru' => $query->latest(),
            // Available first, then highest SKK level, then most experience.
            default => $query->orderByRaw("case availability when 'tersedia' then 0 when 'terikat_kontrak' then 1 else 2 end")
                ->orderByDesc($topLevel)->orderBy('experience_since'),
        };

        return view('talents.index', [
            'talents' => $guest
                ? $query->paginate(self::GUEST_LIMIT, ['*'], 'page', 1)->withQueryString()
                : $query->paginate(config('kabelota.per_page'))->withQueryString(),
            'guest' => $guest,
            'filters' => $filters,
            'view' => $filters['view'] ?? 'grid',
            'sort' => $sort,
            'summary' => $summary,
            // Page header numbers: the whole visible pool, independent of filters.
            'pool' => Cache::remember('talent-pool-stats', now()->addMinutes(10), fn () => [
                'total' => Talent::where('is_visible', true)->count(),
                'tersedia' => Talent::where('is_visible', true)->where('availability', 'tersedia')->count(),
                'verified' => Talent::where('is_visible', true)->whereNotNull('skk_verified_at')->whereHas('certifications')->count(),
            ]),
        ]);
    }

    public function show(Request $request, Talent $talent): View
    {
        // Hidden profiles stay reachable for their owner and admins only.
        $user = $request->user();
        abort_unless($talent->is_visible || ($user && ($talent->user_id === $user->id || $user->isAdmin())), 404);

        $talent->load(['certifications', 'projects', 'educations'])->loadExists(['listings as listed_now' => fn ($l) => $l->active()]);

        return view('talents.show', ['talent' => $talent]);
    }

    /** Private documents: the owner, admins, or a verified company while the profile is visible. */
    public function document(Request $request, Talent $talent, string $type)
    {
        $column = ['cv' => 'cv_path', 'transkrip' => 'transcript_path'][$type] ?? abort(404);
        $user = $request->user();
        $isOwnerOrAdmin = $talent->user_id === $user->id || $user->isAdmin();
        // Hidden profiles keep their documents private, even from verified companies.
        abort_unless($isOwnerOrAdmin || ($user->isVerifiedCompany() && $talent->is_visible), 403);
        abort_unless($talent->{$column}, 404);

        $filename = Str::slug(Str::before($talent->name, ',')).'-'.$type.'.pdf';
        $disk = Storage::disk('local');

        // Inline by default so the browser previews the PDF; ?unduh=1 forces a download.
        return $request->boolean('unduh')
            ? $disk->download($talent->{$column}, $filename)
            : response()->file($disk->path($talent->{$column}), [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$filename.'"',
                'X-Robots-Tag' => 'noindex, nofollow',
                'Cache-Control' => 'private, no-store',
            ]);
    }
}
