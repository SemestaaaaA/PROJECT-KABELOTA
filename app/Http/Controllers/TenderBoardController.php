<?php

namespace App\Http\Controllers;

use App\Models\Talent;
use App\Models\Tender;
use App\Support\ListQuery;
use App\Support\TenderPositions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Tender Proyek (war_tender) for talents and guests: live tenders and their positions. Applying: TalentInboxController. */
class TenderBoardController extends Controller
{
    public function index(Request $request): View
    {
        $list = new ListQuery($request);
        $guest = $request->user() === null;
        // Guests only filter on what their cards show (title, location). Project name and position group/SKK field stay hidden, or filters would reveal them.
        $filters = [
            'q' => $list->search('q', 80),
            'lokasi' => $list->choice('lokasi', config('kabelota.locations')),
            'kelompok' => $guest ? '' : $list->choice('kelompok', Tender::GROUPS),
            'bidang' => $guest ? '' : $list->choice('bidang', array_values(array_diff(TenderPositions::options('skk_field'), [TenderPositions::NON_SKK]))),
        ];

        $tenders = Tender::live()
            ->with(['company', 'positions:id,tender_id,group,quota,filled_count,sort_order'])
            ->when($filters['q'] !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $guest
                ? ListQuery::whereContains($w, 'title', $filters['q'])
                : ListQuery::whereContains(ListQuery::whereContains($w, 'title', $filters['q']), 'project_name', $filters['q'], 'or')))
            ->when($filters['lokasi'], fn (Builder $q, string $l) => $q->where('location', $l))
            ->when($filters['kelompok'], fn (Builder $q, string $g) => $q->whereHas('positions', fn (Builder $p) => $p->where('group', $g)))
            ->when($filters['bidang'], fn (Builder $q, string $b) => $q->whereHas('positions', fn (Builder $p) => $p->where('skk_field', $b)))
            ->orderByDesc('approved_at')->orderByDesc('id')
            ->paginate(12, ['*'], 'page', $request->user() ? null : 1)->withQueryString();

        return view('tenders.index', compact('tenders', 'filters'));
    }

    public function show(Request $request, Tender $tender): View
    {
        $tender->load(['company', 'positions']);
        abort_unless($tender->isLive(), 404);

        $user = $request->user();
        $talent = $user?->isTalent() ? Talent::with(['certifications', 'educations'])->where('user_id', $user->id)->first() : null;
        $applied = $user?->isTalent() ? $user->appliedJobIds() : [];

        return view('tenders.show', [
            'tender' => $tender,
            'groups' => $tender->positions->groupBy('group'),
            'talent' => $talent,
            'appliedIds' => $applied,
            'appliedHere' => $tender->positions->whereIn('id', $applied)->count(),
        ]);
    }
}
