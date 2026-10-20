<?php

namespace App\Http\Controllers;

use App\Models\Talent;
use App\Support\Package;
use App\Support\TalentComparison;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Bandingkan talenta (compare_talents add-on): up to 3 visible talents side by side, never contact data. */
class CompareTalentsController extends Controller
{
    public const MAX = 3;

    public function __invoke(Request $request): View|RedirectResponse
    {
        if ($redirect = ShortlistController::unverified($request)) {
            return $redirect;
        }

        // ids[] from the query string: anything that is not a list of positive integers is ignored, never a 500.
        $raw = $request->query('ids');
        $ids = collect(is_array($raw) ? $raw : [])
            ->filter(fn ($id) => is_string($id) && preg_match('/^[1-9]\d{0,18}$/', $id))
            ->map(fn (string $id) => (int) $id)->unique()->values();

        $talents = Talent::where('is_visible', true)->whereIn('id', $ids->take(self::MAX)->all())
            ->with(['primaryCertification', 'educations'])->withListedNow()->get()
            ->sortBy(fn (Talent $t) => $ids->search($t->id))->values();

        $skkCheck = Package::has('skk_verification');

        return view('company.compare', [
            'talents' => $talents,
            'trimmed' => $ids->count() > self::MAX,
            'skkCheck' => $skkCheck,
            'best' => $talents->count() > 1 ? TalentComparison::best($talents, $skkCheck) : [],
        ]);
    }
}
