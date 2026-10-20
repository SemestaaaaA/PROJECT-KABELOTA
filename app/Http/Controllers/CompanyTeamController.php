<?php

namespace App\Http\Controllers;

use App\Models\CompanyMember;
use App\Models\User;
use App\Notifications\TeamInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Tim perusahaan (company_members add-on), owner only (company:owner). Members share the company pages for jobs,
 * applicants, offers and tenders; the profile, credits and this page stay with the owner.
 */
class CompanyTeamController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        if (! $request->user()->isVerifiedCompany()) {
            return redirect()->route('company.profile')->with('status', 'Tim perusahaan terbuka setelah perusahaan Anda diverifikasi admin.');
        }
        $company = $request->user()->currentCompany();
        $members = $company->members()->with('user')->orderByRaw('accepted_at is null')->orderBy('email')->get();

        return view('company.team', [
            'company' => $company,
            'owner' => $request->user(),
            'members' => $members,
            'used' => $members->filter(fn (CompanyMember $m) => ! $m->isExpired())->count(),
        ]);
    }

    public function invite(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isVerifiedCompany(), 403);
        $company = $request->user()->currentCompany();
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $email = $request->validateWithBag('invite', ['email' => ['required', 'email', 'max:120']], [], ['email' => 'email'])['email'];

        $fail = fn (string $message) => throw ValidationException::withMessages(['email' => $message])->errorBag('invite');
        $existing = $company->members()->where('email', $email)->first();
        $user = User::whereRaw('lower(email) = ?', [$email])->first();

        match (true) {
            $email === mb_strtolower($request->user()->email) => $fail('Ini email Anda sendiri sebagai pemilik akun.'),
            $existing?->isAccepted() => $fail('Email ini sudah menjadi anggota tim.'),
            $existing && ! $existing->isExpired() => $fail('Email ini sudah diundang. Batalkan undangannya dulu bila ingin mengirim ulang.'),
            $user && ! self::canJoin($user) => $fail('Email ini sudah dipakai akun lain di Kabelota, jadi tidak bisa diundang.'),
            $company->members()->counted()->count() >= CompanyMember::MAX => $fail('Tim sudah penuh: maksimal '.CompanyMember::MAX.' anggota. Hapus anggota atau undangan dulu.'),
            default => null,
        };

        $token = Str::random(48);
        $member = $existing ?? $company->members()->make(['email' => $email, 'role' => 'anggota']);
        $member->forceFill(['invite_token' => CompanyMember::hashToken($token), 'invited_at' => now(), 'user_id' => null, 'accepted_at' => null])->save();

        $url = URL::temporarySignedRoute('team.invitation', now()->addDays(CompanyMember::EXPIRES_DAYS), ['member' => $member->id, 'token' => $token]);
        Notification::route('mail', $email)->notify(new TeamInvitation($company->name, $request->user()->name, $url));

        return back()->with('toast', "Undangan terkirim ke {$email}. Berlaku ".CompanyMember::EXPIRES_DAYS.' hari.');
    }

    public function destroy(Request $request, int $member): RedirectResponse
    {
        $row = $request->user()->currentCompany()->members()->findOrFail($member);
        abort_if($row->role === 'owner', 403);
        $accepted = $row->isAccepted();
        $row->delete();

        return back()->with('toast', $accepted ? "{$row->email} dikeluarkan dari tim." : "Undangan untuk {$row->email} dibatalkan.");
    }

    /** An existing account may join only when it is a company account without its own company or team. */
    public static function canJoin(User $user): bool
    {
        return $user->isCompany() && ! $user->company()->exists() && ! $user->membership()->exists();
    }
}
