<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Company extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        static::created(function (Company $c) {
            if (! $c->slug) {
                $c->updateQuietly(['slug' => Str::slug($c->name).'-'.$c->id]);
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }

    protected function casts(): array
    {
        return ['verified_at' => 'datetime', 'job_credits' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(RecruitmentOffer::class);
    }

    public function isVerified(): bool
    {
        return $this->status === 'terverifikasi';
    }

    public function statusLabel(): string
    {
        return ['menunggu' => 'Menunggu verifikasi', 'terverifikasi' => 'Terverifikasi', 'ditolak' => 'Ditolak'][$this->status] ?? $this->status;
    }

    public function creditPurchases(): HasMany
    {
        return $this->hasMany(JobCreditPurchase::class);
    }

    /** Normal postings only: War Tender positions are left out by JobPosting's STANDALONE scope. */
    public function jobPostings(): HasMany
    {
        return $this->hasMany(JobPosting::class);
    }

    public function tenders(): HasMany
    {
        return $this->hasMany(Tender::class);
    }

    /** Invited team members and open invitations (company_members add-on). The owner is user(). */
    public function members(): HasMany
    {
        return $this->hasMany(CompanyMember::class);
    }

    public function shortlists(): HasMany
    {
        return $this->hasMany(TalentShortlist::class);
    }

    public function savedSearches(): HasMany
    {
        return $this->hasMany(SavedSearch::class);
    }
}
