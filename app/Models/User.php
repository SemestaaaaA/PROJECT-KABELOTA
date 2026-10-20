<?php

namespace App\Models;

use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use App\Support\AdminAlerts;
use App\Support\Package;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;

class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasAvatar, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'role'];

    protected $hidden = ['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'consented_at' => 'datetime',
            'password' => 'hashed',
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
            'notification_prefs' => 'array',
        ];
    }

    // Auth emails go through the queue (see QueuedVerifyEmail / QueuedResetPassword).
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new QueuedVerifyEmail);
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new QueuedResetPassword($token));
    }

    // Admin two-factor login (authenticator app) for the Filament panel.
    public function getAppAuthenticationSecret(): ?string
    {
        return $this->app_authentication_secret;
    }

    public function saveAppAuthenticationSecret(#[\SensitiveParameter] ?string $secret): void
    {
        $this->forceFill(['app_authentication_secret' => $secret])->save();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email;
    }

    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->app_authentication_recovery_codes;
    }

    public function saveAppAuthenticationRecoveryCodes(#[\SensitiveParameter] ?array $codes): void
    {
        $this->forceFill(['app_authentication_recovery_codes' => $codes])->save();
    }

    public function talent(): HasOne
    {
        return $this->hasOne(Talent::class);
    }

    /** The company this user owns. Use currentCompany() for "the company this user works for". */
    public function company(): HasOne
    {
        return $this->hasOne(Company::class);
    }

    /** Accepted membership of another company's team (company_members add-on). */
    public function membership(): HasOne
    {
        return $this->hasOne(CompanyMember::class)->whereNotNull('accepted_at');
    }

    /**
     * The company this account acts for: its own company (owner), else the team it joined (company_members).
     * Every company page resolves the company through here, never through ->company directly.
     */
    public function currentCompany(): ?Company
    {
        if (! $this->isCompany()) {
            return null;
        }
        if ($this->company) {
            return $this->company;
        }
        if (! Package::has('company_members')) {
            return null;
        }
        $membership = $this->membership;
        if ($membership && ! $membership->relationLoaded('company')) {
            $membership->load('company');
        }

        return $membership?->company;
    }

    /** Owner of the current company: may edit the profile, buy credits and manage the team. */
    public function isCompanyOwner(): bool
    {
        return $this->isCompany() && $this->company !== null;
    }

    /** Invited team member (not the owner) of the current company. */
    public function isCompanyMember(): bool
    {
        return ! $this->isCompanyOwner() && $this->currentCompany() !== null;
    }

    /** Ids of jobs this talent already applied to (memoized per request). */
    public function appliedJobIds(): array
    {
        return once(fn () => $this->isTalent()
            ? JobApplication::whereHas('talent', fn ($q) => $q->where('user_id', $this->id))->pluck('job_posting_id')->all()
            : []);
    }

    /** Offers waiting for this talent: new offers plus final job offers from either flow. */
    public function pendingOfferCount(): int
    {
        return once(fn () => $this->isTalent()
            ? RecruitmentOffer::whereIn('status', ['menunggu', 'tawaran_kerja'])->whereHas('talent', fn ($q) => $q->where('user_id', $this->id))->count()
            : 0);
    }

    public function pendingApplicationOfferCount(): int
    {
        return once(fn () => $this->isTalent()
            ? JobApplication::where('status', 'tawaran_kerja')->whereHas('talent', fn ($q) => $q->where('user_id', $this->id))->count()
            : 0);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isTalent(): bool
    {
        return $this->role === 'talenta';
    }

    public function isCompany(): bool
    {
        return $this->role === 'perusahaan';
    }

    /** A company account that admin has verified (may recruit, post jobs, open documents). */
    public function isVerifiedCompany(): bool
    {
        return $this->isCompany() && $this->currentCompany()?->isVerified();
    }

    /** Admin profile photo (re-encoded WebP on the public disk); null lets Filament show initials. Part of `admin_profile`. */
    public function getFilamentAvatarUrl(): ?string
    {
        return $this->avatar_path && Package::has('admin_profile') ? Storage::disk('public')->url($this->avatar_path) : null;
    }

    /** How this admin wants an AdminAlerts event delivered: 'bell' (default), 'bell_email' or 'off'. */
    public function adminAlertChannel(string $event): string
    {
        // The per-event choice lives on the extended profile page; without it every admin gets the default.
        $channel = Package::has('admin_profile') ? ($this->notification_prefs[$event] ?? null) : null;

        return array_key_exists((string) $channel, AdminAlerts::CHANNELS) ? $channel : 'bell';
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isAdmin();
    }
}
