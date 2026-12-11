<?php

namespace App\Support;

use App\Models\AdminActivity;
use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Mode gratis (masa coba / pameran ke alumni): admin menyalakannya di halaman "Mode gratis". Selama menyala, yang
 * biasanya dibayar jadi gratis: pasang lowongan tanpa bukti transfer, dan tayang profil tanpa kredit. Tidak membuka
 * fitur di luar paket (Package tetap menentukan), dan verifikasi admin tetap berjalan. Bisa berakhir otomatis pada
 * tanggal yang dipilih. Yang sudah tayang gratis tetap berjalan sampai masa tayangnya habis.
 */
final class FreeMode
{
    public const SETTING = 'free_mode';

    private const CACHE = 'kabelota.free_mode';

    /** @return array{on: bool, until: ?string} */
    public static function settings(): array
    {
        // Read once per request (the banner asks on every page); a save in the same request refreshes it.
        $attrs = request()->attributes;
        if (! $attrs->has(self::CACHE)) {
            $attrs->set(self::CACHE, (array) (AppSetting::where('key', self::SETTING)->value('value') ?? []));
        }
        $v = (array) $attrs->get(self::CACHE);

        return ['on' => (bool) ($v['on'] ?? false), 'until' => filled($v['until'] ?? null) ? (string) $v['until'] : null];
    }

    public static function active(): bool
    {
        $s = self::settings();

        return $s['on'] && ($s['until'] === null || ! Carbon::parse($s['until'])->endOfDay()->isPast());
    }

    public static function until(): ?Carbon
    {
        $s = self::settings();

        return $s['until'] ? Carbon::parse($s['until']) : null;
    }

    /** Banner text, or null when off. */
    public static function banner(): ?string
    {
        if (! self::active()) {
            return null;
        }
        $until = self::until();

        return 'Gratis selama masa coba'.($until ? ' sampai '.$until->translatedFormat('j F Y') : '').': pasang lowongan dan tayang profil tanpa biaya.';
    }

    /** Whole days left until the end date (0 on the last day), or null without an end date or when off. */
    public static function daysLeft(): ?int
    {
        $until = self::active() ? self::until() : null;

        return $until ? max(0, (int) today()->diffInDays($until->copy()->startOfDay(), false)) : null;
    }

    public static function save(bool $on, ?string $until, User $admin): bool
    {
        $new = ['on' => $on, 'until' => $on && filled($until) ? Carbon::parse($until)->toDateString() : null];
        if ($new === self::settings()) {
            return false;
        }
        $row = AppSetting::updateOrCreate(['key' => self::SETTING], ['value' => $new, 'updated_by' => $admin->id]);
        self::flush();
        AdminActivity::record('free_mode_changed', $row, $on
            ? 'Mode gratis dinyalakan'.($new['until'] ? ' sampai '.Carbon::parse($new['until'])->translatedFormat('j F Y') : ' tanpa batas waktu')
            : 'Mode gratis dimatikan, kembali ke mode berbayar', $admin->id);

        return true;
    }

    public static function flush(): void
    {
        request()->attributes->remove(self::CACHE);
    }
}
