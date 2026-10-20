<?php

namespace App\Support;

use App\Models\SavedSearch;
use App\Models\Talent;
use App\Notifications\SavedSearchDigest;

/**
 * Daily email per saved search (saved_searches add-on): visible talents matching the filters with an id above
 * last_notified_talent_id. One email per search per day at most; the cursor makes a rerun send nothing twice.
 */
class SavedSearchAlerts
{
    /** Number of emails sent. */
    public static function run(): int
    {
        if (! Package::has('saved_searches')) {
            return 0;
        }

        $sent = 0;
        SavedSearch::query()->where('active', true)
            ->whereHas('company', fn ($q) => $q->where('status', 'terverifikasi'))
            ->with('company.user')
            ->chunkById(100, function ($searches) use (&$sent) {
                foreach ($searches as $search) {
                    $sent += (int) self::send($search);
                }
            });

        return $sent;
    }

    public static function send(SavedSearch $search): bool
    {
        if ($search->last_notified_at?->isToday()) {
            return false;
        }

        $query = Talent::query()->search($search->cleanFilters())->where('talents.id', '>', (int) $search->last_notified_talent_id);
        $newest = (clone $query)->max('talents.id');
        $owner = $search->company?->user;
        if (! $newest || ! $owner) {
            return false;
        }

        $count = (clone $query)->count();
        $talents = (clone $query)->orderByDesc('talents.id')->limit(SavedSearch::DIGEST_LIMIT)->get(['talents.id', 'talents.name', 'talents.headline'])
            ->map(fn (Talent $t) => ['name' => $t->name, 'headline' => (string) $t->headline])->all();

        $search->forceFill(['last_notified_talent_id' => $newest, 'last_notified_at' => now()])->save();
        $owner->notify(new SavedSearchDigest($search->name, $search->url(), $talents, $count));

        return true;
    }
}
