<?php

namespace App\Models;

use App\Support\TalentFilters;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A saved /talenta search (saved_searches add-on). filters only ever holds keys TalentFilters allows. */
class SavedSearch extends Model
{
    public const MAX = 10;

    /** Digest size: at most this many new talents per email. */
    public const DIGEST_LIMIT = 10;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['filters' => 'array', 'active' => 'boolean', 'last_notified_at' => 'datetime'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** Filters as stored, cleaned again on read (the whitelist may have changed since saving). */
    public function cleanFilters(): array
    {
        return TalentFilters::clean((array) $this->filters);
    }

    public function url(): string
    {
        return route('talents.index', $this->cleanFilters());
    }

    /** Short human summary of the filters ("Alumni, Palu, SKK 7"). */
    public function summary(): string
    {
        return TalentFilters::summary($this->cleanFilters());
    }
}
