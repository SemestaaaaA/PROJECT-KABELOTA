<?php

namespace App\Http\Controllers;

use App\Enums\Availability;
use App\Models\Talent;
use App\Models\TalentShortlist;
use App\Support\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Shortlist perusahaan (shortlist add-on): verified companies bookmark visible talents. Never shows contact data. */
class ShortlistController extends Controller
{
    public const SORTS = ['ditambahkan' => 'desc', 'nama' => 'asc', 'pengalaman' => 'desc'];

    public function index(Request $request): View|RedirectResponse
    {
        if ($redirect = self::unverified($request)) {
            return $redirect;
        }
        $company = $request->user()->currentCompany();
        $list = new ListQuery($request);
        $sort = $list->choice('urut', self::SORTS, 'ditambahkan');
        $dir = $list->direction(self::SORTS[$sort]);
        $filters = [
            'q' => $list->search(),
            'status' => $list->choice('status', array_map(fn (Availability $a) => $a->value, Availability::cases())),
        ];

        $query = $company->shortlists()
            ->whereHas('talent', fn (Builder $t) => $t->where('is_visible', true)
                ->when($filters['status'], fn (Builder $q, string $s) => $q->where('availability', $s))
                ->when($filters['q'], fn (Builder $q, string $term) => $q->where(fn (Builder $w) => ListQuery::whereContains($w, 'name', $term)
                    ->orWhere(fn (Builder $h) => ListQuery::whereContains($h, 'headline', $term)))))
            ->with(['talent.primaryCertification', 'talent.educations']);

        // $sort and $dir come from the whitelist above.
        match ($sort) {
            'nama' => $query->orderBy(Talent::select('name')->whereColumn('talents.id', 'talent_shortlists.talent_id'), $dir),
            'pengalaman' => $query->orderBy(Talent::select('experience_since')->whereColumn('talents.id', 'talent_shortlists.talent_id'), $dir === 'desc' ? 'asc' : 'desc'),
            'ditambahkan' => $query->orderBy('created_at', $dir),
        };

        return view('company.shortlist', [
            'items' => $query->orderBy('id', $dir)->paginate(config('kabelota.per_page'))->withQueryString(),
            'total' => $company->shortlists()->count(),
            'sort' => $sort,
            'dir' => $dir,
            'filters' => $filters,
            'filtered' => collect($filters)->filter()->isNotEmpty(),
        ]);
    }

    public function store(Request $request, Talent $talent): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->isVerifiedCompany(), 403);
        abort_unless($talent->is_visible, 404);
        $company = $request->user()->currentCompany();
        $name = Str::before($talent->name, ',');

        if (! $company->shortlists()->where('talent_id', $talent->id)->exists()) {
            if ($company->shortlists()->count() >= TalentShortlist::MAX) {
                return $this->answer($request, false, 'Shortlist penuh (maksimal '.TalentShortlist::MAX.' talenta). Hapus beberapa talenta dulu.', 422);
            }
            $company->shortlists()->create(['talent_id' => $talent->id]);
        }

        return $this->answer($request, true, "{$name} disimpan ke Shortlist.");
    }

    public function destroy(Request $request, Talent $talent): RedirectResponse|JsonResponse
    {
        abort_unless($request->user()->isVerifiedCompany(), 403);
        $request->user()->currentCompany()->shortlists()->where('talent_id', $talent->id)->delete();

        return $this->answer($request, false, Str::before($talent->name, ',').' dihapus dari Shortlist.');
    }

    public function note(Request $request, int $shortlist): RedirectResponse
    {
        abort_unless($request->user()->isVerifiedCompany(), 403);
        $row = $request->user()->currentCompany()->shortlists()->findOrFail($shortlist);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:200']], [], ['note' => 'catatan']);
        $row->update(['note' => filled($data['note'] ?? null) ? trim($data['note']) : null]);

        return back()->with('toast', 'Catatan disimpan.');
    }

    private function answer(Request $request, bool $shortlisted, string $message, int $status = 200): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['shortlisted' => $shortlisted, 'message' => $message], $status);
        }

        return back()->with('toast', $message);
    }

    /** Unverified companies go to the profile (owner) or the dashboard (member), like Talenta Direkrut. */
    public static function unverified(Request $request): ?RedirectResponse
    {
        $user = $request->user();
        if ($user->isVerifiedCompany()) {
            return null;
        }

        return redirect()->route($user->isCompanyOwner() ? 'company.profile' : 'company.dashboard')
            ->with('status', 'Fitur ini terbuka setelah perusahaan Anda diverifikasi admin.');
    }
}
