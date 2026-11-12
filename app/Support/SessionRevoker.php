<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * After a password change or reset, every other device is signed out (K-14): the remember-me token is rotated so old
 * "ingat saya" cookies stop working, and with the database session driver (production) the other sessions are deleted.
 */
class SessionRevoker
{
    public static function others(User $user, ?string $keepSessionId = null): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();

        if (config('session.driver') !== 'database') {
            return;
        }

        DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
            ->where('user_id', $user->getKey())
            ->when($keepSessionId, fn ($q, $id) => $q->where('id', '!=', $id))
            ->delete();
    }
}
