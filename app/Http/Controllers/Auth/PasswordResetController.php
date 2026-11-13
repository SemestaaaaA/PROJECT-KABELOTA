<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\SessionRevoker;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function request(): View
    {
        return view('auth.forgot-password');
    }

    /** Same message whether or not the email exists, so accounts can't be enumerated. */
    public function email(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email']]);
        Password::sendResetLink($request->only('email'));

        return back()->with('status', __('passwords.sent'));
    }

    public function edit(Request $request, string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ], [], ['password' => 'kata sandi']);

        $isAdmin = false;
        $status = Password::reset($request->only('email', 'password', 'password_confirmation', 'token'), function (User $user, string $password) use (&$isAdmin) {
            $user->forceFill(['password' => $password])->save();
            SessionRevoker::others($user);
            // The owner proved control of the mailbox: lift the per-account login lock (K-05).
            RateLimiter::clear(AuthController::accountLockKey($user->email));
            event(new PasswordReset($user));
            $isAdmin = $user->isAdmin();
        });

        if ($status !== Password::PASSWORD_RESET) {
            // An unknown email gets the same message as a bad token, so this form can't be used to find out who has an account.
            $status = $status === Password::INVALID_USER ? Password::INVALID_TOKEN : $status;

            return back()->withErrors(['email' => __($status)])->withInput($request->only('email'));
        }

        // Admins sign in at the admin panel, not through the public popup.
        return $isAdmin
            ? redirect()->route('filament.admin.auth.login')->with('status', __($status))
            : redirect()->route('home')->with(['status' => __($status), 'open_auth' => 'masuk']);
    }
}
