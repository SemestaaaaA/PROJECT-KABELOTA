<?php

namespace App\Http\Controllers;

use App\Models\Talent;
use App\Support\TalentDashboardData;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Talent home: what needs an answer, application status, quick links. */
class TalentDashboardController extends Controller
{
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
}
