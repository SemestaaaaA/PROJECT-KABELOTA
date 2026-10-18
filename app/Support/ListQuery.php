<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Validated list filters and sorts from the query string. Only plain strings count: arrays, unknown values and
 * malformed dates fall back to the default, so a crafted URL never becomes a 500 or reaches SQL unchecked.
 */
class ListQuery
{
    public function __construct(private Request $request) {}

    /** One of $allowed (a list of values, or the keys of a map), else $default. */
    public function choice(string $key, array $allowed, ?string $default = null): ?string
    {
        $value = $this->request->query($key);
        $options = array_is_list($allowed) ? $allowed : array_keys($allowed);

        return is_string($value) && in_array($value, array_map('strval', $options), true) ? $value : $default;
    }

    /** 'asc' or 'desc'. */
    public function direction(string $default = 'desc', string $key = 'arah'): string
    {
        return $this->choice($key, ['asc', 'desc'], $default);
    }

    /** Trimmed search text, at most $max characters; '' when absent. */
    public function search(string $key = 'q', int $max = 100): string
    {
        $value = $this->request->query($key);

        return is_string($value) ? mb_substr(trim(preg_replace('/\s+/u', ' ', $value)), 0, $max) : '';
    }

    /**
     * "$column contains $term", where % _ and \ in the term match literally instead of acting as wildcards.
     * '!' is the escape character because ESCAPE '\' is written differently in SQLite and MySQL.
     */
    public static function whereContains(Builder $query, string $column, string $term, string $boolean = 'and'): Builder
    {
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';

        return $query->whereRaw($query->getGrammar()->wrap($column)." like ? escape '!'", [$pattern], $boolean);
    }

    /** A Y-m-d date, or null. */
    public function date(string $key): ?Carbon
    {
        $value = $this->request->query($key);
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        $date = Carbon::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }
}
