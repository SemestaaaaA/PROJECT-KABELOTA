<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member of a company team (company_members add-on). The owner is companies.user_id; rows here are invited
 * members (role anggota). Pending while accepted_at is null; the emailed token is stored as a sha256 hash.
 */
class CompanyMember extends Model
{
    public const MAX = 5;

    public const EXPIRES_DAYS = 7;

    protected $guarded = [];

    protected $hidden = ['invite_token'];

    protected function casts(): array
    {
        return ['invited_at' => 'datetime', 'accepted_at' => 'datetime'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isAccepted(): bool
    {
        return $this->accepted_at !== null;
    }

    public function isExpired(): bool
    {
        return ! $this->isAccepted() && (! $this->invited_at || $this->invited_at->lte(now()->subDays(self::EXPIRES_DAYS)));
    }

    /** Accepted members plus invitations still open: what counts toward MAX. */
    public function scopeCounted(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNotNull('accepted_at')
            ->orWhere('invited_at', '>', now()->subDays(self::EXPIRES_DAYS)));
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->isAccepted() => 'Aktif',
            $this->isExpired() => 'Undangan kedaluwarsa',
            default => 'Menunggu',
        };
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }
}
