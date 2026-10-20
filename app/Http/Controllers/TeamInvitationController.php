<?php

namespace App\Http\Controllers;

use App\Models\CompanyMember;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Accepting a team invitation (company_members): a signed link with a one-time token (stored hashed), valid 7 days.
 * Without an account the invitee sets a name and password here; the link proves the email, so it is verified.
 */
class TeamInvitationController extends Controller
{
    public function show(Request $request, int $member, string $token): View
    {
        $invite = $this->find($member, $token);
        $user = $this->accountFor($invite);
        $me = $request->user();

        $state = match (true) {
            $invite->isExpired() => 'expired',
            $user && ! CompanyTeamController::canJoin($user) => 'blocked',
            $me && $me->id !== $user?->id => 'other',
            $user && ! $me => 'login',
            $user !== null => 'accept',
            default => 'register',
        };
        if ($state === 'login') {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return view('team.invitation', ['invite' => $invite, 'state' => $state, 'action' => $request->fullUrl()]);
    }

    public function accept(Request $request, int $member, string $token): RedirectResponse
    {
        $invite = $this->find($member, $token);
        abort_if($invite->isExpired(), 410, 'Undangan ini sudah kedaluwarsa. Minta pemilik akun mengirim ulang.');
        $user = $this->accountFor($invite);
        $me = $request->user();
        $data = [];

        if ($user) {
            abort_unless($me && $me->id === $user->id && CompanyTeamController::canJoin($user), 403);
        } else {
            abort_if($me, 403);
            $data = $request->validate([
                'name' => ['required', 'string', 'max:120'],
                'password' => ['required', 'confirmed', Password::min(8)],
                'consent' => ['accepted'],
            ], ['consent.accepted' => 'Centang persetujuan data untuk melanjutkan.'], ['name' => 'nama', 'password' => 'kata sandi']);
        }

        DB::transaction(function () use ($invite, &$user, $data) {
            if (! $user) {
                $user = User::create(['name' => $data['name'], 'email' => $invite->email, 'password' => $data['password'], 'role' => 'perusahaan']);
                $user->forceFill(['consented_at' => now(), 'email_verified_at' => now()])->save();
            }
            $invite->forceFill(['user_id' => $user->id, 'accepted_at' => now(), 'invite_token' => null])->save();
        });

        if (! $me) {
            Auth::login($user);
            $request->session()->regenerate();
        }

        return redirect()->route('company.dashboard')->with('toast', 'Anda bergabung dengan tim '.$invite->company->name.'.');
    }

    private function find(int $member, string $token): CompanyMember
    {
        $invite = CompanyMember::with('company')->whereNull('accepted_at')->find($member);
        abort_unless($invite && $invite->invite_token && hash_equals($invite->invite_token, CompanyMember::hashToken($token)), 404);

        return $invite;
    }

    private function accountFor(CompanyMember $invite): ?User
    {
        return User::whereRaw('lower(email) = ?', [mb_strtolower($invite->email)])->first();
    }
}
