<?php

namespace App\Models;

use App\Support\JobPrices;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobPosting extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['closes_at' => 'date', 'approved_at' => 'datetime', 'price' => 'integer', 'days' => 'integer'];
    }

    protected static function booted(): void
    {
        // The price is fixed when the posting is created; later price changes do not touch it.
        static::creating(function (JobPosting $job) {
            $job->price ??= JobPrices::package((string) $job->package);
            $job->days ??= JobPrices::days((string) $job->package);
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', 'aktif')->whereDate('closes_at', '>=', today());
    }

    /** Tenaga Ahli first, then soonest closing. */
    public function scopeFeaturedOrder(Builder $query): Builder
    {
        return $query->orderByRaw("case package when 'tenaga_ahli' then 0 when 'reguler' then 1 else 2 end")
            ->orderBy('closes_at');
    }

    /** What the company paid (stored when the posting was created). */
    public function paidPrice(): int
    {
        return (int) ($this->price ?? JobPrices::package((string) $this->package));
    }

    /** Days on air paid for; approval counts closes_at from here. */
    public function daysOnAir(): int
    {
        return (int) ($this->days ?? JobPrices::days((string) $this->package));
    }

    public function packageLabel(): string
    {
        return JobPrices::label((string) $this->package);
    }

    public function isHighlighted(): bool
    {
        return $this->package === 'tenaga_ahli';
    }
}
