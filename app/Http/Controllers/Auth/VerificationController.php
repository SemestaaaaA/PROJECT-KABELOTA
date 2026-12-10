<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VerificationController extends Controller
{
    public function notice(Request $request): View|RedirectResponse
    {
        return $request->user()->hasVerifiedEmail()
            ? redirect(AuthController::homeFor($request->user()))
            : view('auth.verify-email');
    }

    /**
     * The signed link proves the address, so it works on any device: people sign up on a laptop and open the email
     * on their phone. It never signs that device in; the laptop page notices by itself (see status()).
     */
    public function verify(Request $request, string $id, string $hash): RedirectResponse
    {
        $user = User::findOrFail($id);
        abort_unless(hash_equals(sha1($user->getEmailForVerification()), $hash), 403);

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
        }

        if ($viewer = $request->user()) {
            return redirect(AuthController::homeFor($viewer))->with('status', $viewer->is($user)
                ? 'Email terverifikasi. Selamat datang di Kabelota.'
                : 'Email akun lain sudah terverifikasi. Anda tetap masuk dengan akun ini.');
        }

        return redirect()->route('home')->with('open_auth', 'masuk')
            ->with('status', 'Email terverifikasi. Lanjutkan di perangkat tempat Anda mendaftar, atau masuk di sini.');
    }

    /** Polled by the waiting page, so a link opened on another device moves this one on. */
    public function status(Request $request): JsonResponse
    {
        $user = $request->user();

        return $user->hasVerifiedEmail()
            ? response()->json(['verified' => true, 'redirect' => AuthController::homeFor($user)])
            : response()->json(['verified' => false]);
    }

    public function resend(Request $request): RedirectResponse
    {
        $request->user()->sendEmailVerificationNotification();

        return back()->with('status', 'Link verifikasi baru sudah dikirim ke '.$request->user()->email.'.');
    }
}
