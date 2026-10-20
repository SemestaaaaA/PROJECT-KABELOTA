<?php

namespace App\Http\Controllers;

use App\Models\SavedSearch;
use App\Models\Talent;
use App\Support\TalentFilters;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Pencarian tersimpan (saved_searches add-on): /talenta filters saved by a verified company, with a daily digest. */
class SavedSearchController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        if ($redirect = ShortlistController::unverified($request)) {
            return $redirect;
        }

        return view('company.searches', ['searches' => $request->user()->currentCompany()->savedSearches()->latest()->orderByDesc('id')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isVerifiedCompany(), 403);
        $company = $request->user()->currentCompany();
        $data = $request->validateWithBag('search', [
            'name' => ['required', 'string', 'max:60'],
            'query' => ['nullable', 'string', 'max:2000'],
        ], [], ['name' => 'nama pencarian']);

        if ($company->savedSearches()->count() >= SavedSearch::MAX) {
            return back()->with('toast', 'Pencarian tersimpan sudah '.SavedSearch::MAX.'. Hapus salah satu dulu.');
        }

        parse_str((string) ($data['query'] ?? ''), $query);
        $company->savedSearches()->create([
            'name' => trim($data['name']),
            'filters' => TalentFilters::clean($query),
            // Alerts only cover talents who join after saving.
            'last_notified_talent_id' => Talent::max('id'),
            'active' => true,
        ]);

        return back()->with('toast', 'Pencarian "'.trim($data['name']).'" disimpan. Kami kirim email bila ada talenta baru yang cocok.');
    }

    public function run(Request $request, int $search): RedirectResponse
    {
        return redirect()->to($this->find($request, $search)->url());
    }

    public function update(Request $request, int $search): RedirectResponse
    {
        $row = $this->find($request, $search);
        $data = $request->validateWithBag('rename-'.$row->id, [
            'name' => ['sometimes', 'required', 'string', 'max:60'],
            'active' => ['sometimes', 'boolean'],
        ], [], ['name' => 'nama pencarian']);
        $row->update(array_map(fn ($v) => is_string($v) ? trim($v) : $v, $data));

        $message = match (true) {
            array_key_exists('active', $data) => $row->active ? 'Email pencarian "'.$row->name.'" aktif lagi.' : 'Email pencarian "'.$row->name.'" dijeda.',
            default => 'Nama pencarian diubah.',
        };

        return back()->with('toast', $message);
    }

    public function destroy(Request $request, int $search): RedirectResponse
    {
        $row = $this->find($request, $search);
        $row->delete();

        return back()->with('toast', 'Pencarian "'.$row->name.'" dihapus.');
    }

    private function find(Request $request, int $search): SavedSearch
    {
        abort_unless($request->user()->isVerifiedCompany(), 403);

        return $request->user()->currentCompany()->savedSearches()->findOrFail($search);
    }
}
