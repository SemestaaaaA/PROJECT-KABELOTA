<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** Failed passwords per account per hour, from any IP, before the account is locked (K-05). */
    public const ACCOUNT_MAX_FAILURES = 20;

    public static function accountLockKey(string $email): string
    {
        return 'login-akun|'.Str::lower($email);
    }

    /** No standalone page: the login popup lives in the layout. */
    public function showLogin(): RedirectResponse
    {
        return redirect()->route('home')->with('open_auth', 'masuk');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validateWithBag('login', [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [], ['password' => 'kata sandi']);

        // Two locks: 5 tries per email+IP, and (K-05) a cap per account for an attacker who keeps changing IP.
        $key = Str::lower($credentials['email']).'|'.$request->ip();
        $accountKey = self::accountLockKey($credentials['email']);
        if (RateLimiter::tooManyAttempts($key, 5)) {
            Log::warning('Login dikunci karena terlalu banyak percobaan', ['email' => Str::lower($credentials['email']), 'ip' => $request->ip()]);
            throw ValidationException::withMessages(['email' => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.'])->errorBag('login');
        }
        if (RateLimiter::tooManyAttempts($accountKey, self::ACCOUNT_MAX_FAILURES)) {
            Log::warning('Akun dikunci: percobaan sandi dari banyak alamat', ['email' => Str::lower($credentials['email']), 'ip' => $request->ip()]);
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($accountKey) / 60));
            throw ValidationException::withMessages(['email' => "Terlalu banyak percobaan untuk akun ini. Coba lagi dalam {$minutes} menit, atau atur ulang kata sandi lewat \"Lupa sandi\"."])->errorBag('login');
        }

        if (! Auth::validate($credentials)) {
            RateLimiter::hit($key);
            RateLimiter::hit($accountKey, 3600);
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi salah.'])->errorBag('login');
        }

        // Admins sign in only at /admin/login (Filament). No session is created here.
        $user = Auth::getLastAttempted();
        if ($user->isAdmin()) {
            RateLimiter::hit($key);
            throw ValidationException::withMessages(['email' => 'Akun admin masuk lewat halaman admin (/admin).'])->errorBag('login');
        }

        Auth::login($user, $request->boolean('remember'));
        RateLimiter::clear($key);
        RateLimiter::clear($accountKey);
        $request->session()->regenerate();

        // The return address was stored from the request URL; drop it if it points anywhere but our own host (K-13).
        $intended = (string) $request->session()->get('url.intended');
        if ($intended !== '' && parse_url($intended, PHP_URL_HOST) !== parse_url((string) config('app.url'), PHP_URL_HOST)) {
            $request->session()->forget('url.intended');
        }

        return redirect()->intended($this->homeFor($request->user()));
    }

    public function register(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('register', [
            'role' => ['required', Rule::in(['talenta', 'perusahaan'])],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:120', Rule::unique('users')],
            'password' => ['required', Password::min(8)],
            'consent' => ['accepted'],
            'kb_trap' => ['prohibited'],
        ], ['consent.accepted' => 'Centang persetujuan data untuk melanjutkan.', 'kb_trap.prohibited' => 'Pendaftaran tidak bisa diproses.'], ['name' => 'nama', 'password' => 'kata sandi']);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'role' => $data['role'],
        ]);
        $user->forceFill(['consented_at' => now()])->save();

        if ($user->isCompany()) {
            Company::create(['user_id' => $user->id, 'name' => $data['name'], 'type' => 'kontraktor', 'city' => 'Palu', 'status' => 'menunggu']);
        }

        event(new Registered($user)); // sends the verification email (MAIL_MAILER=log in local)
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('verification.notice');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    public static function homeFor(User $user): string
    {
        return match ($user->role) {
            'admin' => '/admin',
            'perusahaan' => $user->isVerifiedCompany() || $user->isCompanyMember() ? route('company.dashboard') : route('company.profile'),
            // A talent without a profile starts in the profile builder; afterwards the dashboard is home.
            default => $user->talent ? route('talent.dashboard') : route('profile.edit'),
        };
    }
}
