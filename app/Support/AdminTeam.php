<?php

namespace App\Support;

use App\Filament\Resources\AdminActivities\AdminActivityResource;
use App\Models\AdminActivity;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/** One card of data per admin account for the dashboard: label, last activity, counts and the latest actions. */
final class AdminTeam
{
    public const RECENT = 5;

    public static function label(User $user): string
    {
        return config('kabelota.admin_labels')[mb_strtolower($user->email)] ?? $user->name;
    }

    /** True when some admin account is labelled HMTS (the account the owner still has to register). */
    public static function hasLabel(string $label): bool
    {
        return User::where('role', 'admin')->pluck('email')->contains(fn ($email) => (config('kabelota.admin_labels')[mb_strtolower($email)] ?? null) === $label);
    }

    /** @return Collection<int, array<string, mixed>> */
    public static function cards(?User $viewer = null): Collection
    {
        $admins = User::where('role', 'admin')->orderBy('id')->get(['id', 'name', 'email']);
        if ($admins->isEmpty()) {
            return collect();
        }

        $ids = $admins->pluck('id');
        $since = now()->subDays(6)->startOfDay();
        $byUser = AdminActivity::whereIn('user_id', $ids)->where('created_at', '>=', $since)->get(['user_id', 'created_at'])->groupBy('user_id');
        $lastAction = AdminActivity::whereIn('user_id', $ids)->selectRaw('user_id, max(created_at) as last_at')->groupBy('user_id')->pluck('last_at', 'user_id');
        $sessions = self::lastSessions($ids->all());

        return $admins->map(function (User $admin) use ($byUser, $lastAction, $sessions, $since, $viewer) {
            $mine = $byUser->get($admin->id, collect());
            $seen = collect([$sessions[$admin->id] ?? null, $lastAction[$admin->id] ?? null])->filter()->map(fn ($t) => Carbon::parse($t))->max();

            return [
                'id' => $admin->id,
                'label' => self::label($admin),
                'email' => $admin->email,
                'is_you' => $viewer?->is($admin) ?? false,
                'last_seen' => $seen,
                'today' => $mine->filter(fn ($a) => $a->created_at->isToday())->count(),
                'week' => $mine->filter(fn ($a) => $a->created_at >= $since)->count(),
                'recent' => AdminActivity::where('user_id', $admin->id)->latest()->latest('id')->limit(self::RECENT)->get(['id', 'action', 'description', 'created_at']),
                'url' => AdminActivityResource::getUrl('index', ['filters' => ['user_id' => ['value' => $admin->id]]]),
            ];
        });
    }

    /** @param  array<int, int>  $ids @return array<int, CarbonInterface> latest session activity per admin (database sessions only) */
    private static function lastSessions(array $ids): array
    {
        if (config('session.driver') !== 'database') {
            return [];
        }

        try {
            return DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
                ->whereIn('user_id', $ids)->selectRaw('user_id, max(last_activity) as last_activity')->groupBy('user_id')->pluck('last_activity', 'user_id')
                ->map(fn ($ts) => Carbon::createFromTimestamp($ts, config('app.timezone')))->all();
        } catch (Throwable) {
            return [];
        }
    }
}
