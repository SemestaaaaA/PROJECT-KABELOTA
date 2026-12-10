<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One activated listing credit: the profile carries the "Tayang" badge and ranks first until ends_at. */
class ProfileListing extends Model
{
    protected $fillable = ['talent_id', 'starts_at', 'ends_at', 'free_trial'];

    protected function casts(): array
    {
        return ['free_trial' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'reminded_at' => 'datetime', 'expired_notified_at' => 'datetime'];
    }

    public function talent(): BelongsTo
    {
        return $this->belongsTo(Talent::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('starts_at', '<=', now())->where('ends_at', '>', now());
    }

    /** Whole days left, rounded up (a listing ending in 3 hours still shows "1 hari lagi"). */
    public function daysLeft(): int
    {
        return max(0, (int) ceil(now()->diffInSeconds($this->ends_at, false) / 86400));
    }
}
