<?php

namespace App\Support;

use App\Models\AdminActivity;
use App\Models\AppSetting;
use App\Models\ProfileListing;
use App\Models\ProfileListingPurchase;
use App\Models\Talent;
use App\Models\User;
use App\Notifications\ListingEnded;
use App\Notifications\ListingEndingSoon;
use App\Notifications\ListingPurchaseReviewed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Tayang profil berbayar (paid_listing). The admin switch and package price live in app_settings 'paid_listing'
 * (default: off, config price). Credits on talents.listing_credits only change here: an approved purchase adds its
 * quantity, activating a listing spends one with a guarded UPDATE, so the balance never goes below zero and two
 * requests at once never start two listings. Switching sales off only closes buying; owned credits stay usable and running listings keep their boost.
 */
class PaidListing
{
    public const SETTING = 'paid_listing';

    /** Step buttons on the admin price page (same rupiah steps as job prices). */
    public const STEPS = JobPrices::STEPS;

    private const MEMO = 'kabelota.paid-listing';

    /** @return array{enabled: bool, price: int} */
    public static function defaults(): array
    {
        return ['enabled' => false, 'price' => (int) config('kabelota.paid_listing.price', 50000)];
    }

    /** @return array{enabled: bool, price: int} */
    public static function all(): array
    {
        $app = app();
        if (! $app->bound(self::MEMO)) {
            $stored = (array) (AppSetting::where('key', self::SETTING)->value('value') ?? []);
            $defaults = self::defaults();
            $app->instance(self::MEMO, [
                'enabled' => (bool) ($stored['enabled'] ?? $defaults['enabled']),
                'price' => is_numeric($stored['price'] ?? null) ? (int) $stored['price'] : $defaults['price'],
            ]);
        }

        return $app->make(self::MEMO);
    }

    public static function flush(): void
    {
        app()->forgetInstance(self::MEMO);
    }

    /** Sales are open: in the package and switched on by the admin. */
    public static function enabled(): bool
    {
        return Package::has('paid_listing') && self::all()['enabled'];
    }

    /**
     * May this talent see and use the listing page. Switching sales off only closes NEW sales: a talent who already
     * paid (credits, a waiting purchase, or any listing history) keeps access to what they bought.
     */
    public static function available(Talent $talent): bool
    {
        if (! Package::has('paid_listing')) {
            return false;
        }

        return self::all()['enabled']
            || $talent->listing_credits > 0
            || $talent->listingPurchases()->where('status', 'menunggu')->exists()
            || $talent->listings()->exists();
    }

    public static function maxStock(): int
    {
        return max(1, (int) config('kabelota.paid_listing.max_stock', 10));
    }

    /** Why a talent cannot buy another package now (one waiting purchase, stock cap), or null. */
    public static function purchaseBlocker(Talent $talent): ?string
    {
        $waiting = $talent->listingPurchases()->where('status', 'menunggu')->count();
        if ($waiting > 0) {
            return 'Pembelian Anda sebelumnya masih menunggu verifikasi admin. Tunggu sampai selesai dicek sebelum membeli lagi.';
        }
        if ((int) $talent->listing_credits + self::credits() > self::maxStock()) {
            return 'Simpanan kredit Anda hampir penuh (maksimal '.self::maxStock().' kredit). Pakai dulu kreditnya, lalu beli lagi.';
        }

        return null;
    }

    public static function price(): int
    {
        return self::all()['price'];
    }

    public static function credits(): int
    {
        return max(1, (int) config('kabelota.paid_listing.credits', 5));
    }

    public static function days(): int
    {
        return max(1, (int) config('kabelota.paid_listing.days', 14));
    }

    public static function remindDay(): int
    {
        return min(self::days(), max(1, (int) config('kabelota.paid_listing.remind_day', 12)));
    }

    public static function max(): int
    {
        return JobPrices::max('listing_price');
    }

    /**
     * Store the switch and/or price (validated here too). Logged as price_changed. Returns [label => [old, new]].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function save(array $values, User $user): array
    {
        AppSetting::firstOrCreate(['key' => self::SETTING], ['value' => []]);

        $changes = DB::transaction(function () use ($values, $user) {
            $row = AppSetting::where('key', self::SETTING)->lockForUpdate()->first();
            self::flush();
            $current = self::all();
            $next = array_replace($current, array_intersect_key($values, $current));

            Validator::make($next, [
                'enabled' => ['required', 'boolean'],
                'price' => ['required', 'integer', 'min:0', 'max:'.self::max()],
            ], [
                'min' => 'Harga tidak boleh negatif.',
                'integer' => 'Isi angka rupiah tanpa titik atau koma.',
                'required' => 'Harga wajib diisi.',
                'max' => 'Nilai terlalu besar.',
            ])->validate();
            $next = ['enabled' => (bool) $next['enabled'], 'price' => (int) $next['price']];

            $changes = [];
            if ($next['enabled'] !== $current['enabled']) {
                $changes['Tayang profil talenta'] = [$current['enabled'] ? 'Nyala' : 'Mati', $next['enabled'] ? 'Nyala' : 'Mati'];
            }
            if ($next['price'] !== $current['price']) {
                $changes['Harga paket tayang'] = [JobPrices::rupiah($current['price']), JobPrices::rupiah($next['price'])];
            }
            if ($changes === []) {
                return [];
            }

            $row->fill(['value' => $next, 'updated_by' => $user->id])->save();
            AdminActivity::record('price_changed', $row, collect($changes)->map(fn (array $p, string $label) => "$label: {$p[0]} → {$p[1]}")->implode('; '), $user->id);

            return $changes;
        });

        self::flush();

        return $changes;
    }

    /** The running listing of a talent, if any. */
    public static function active(Talent $talent): ?ProfileListing
    {
        return $talent->listings()->active()->latest('ends_at')->first();
    }

    /**
     * Why this talent cannot start a listing now, or null when it can. Checked again under the lock in activate().
     */
    public static function blocker(Talent $talent, ?ProfileListing $active = null): ?string
    {
        return match (true) {
            ! $talent->is_visible => 'Profil Anda sedang disembunyikan. Tampilkan profil dulu di Pengaturan akun.',
            (bool) ($active ?? self::active($talent)) => 'Profil Anda masih tayang. Kredit berikutnya bisa dipakai setelah masa tayang ini selesai.',
            ! $talent->hasVerifiedOrNoSkk() => 'SKK Anda belum diverifikasi admin. Profil dengan SKK bisa ditayangkan setelah SKK terverifikasi.',
            $talent->listing_credits < 1 && ! FreeMode::active() => 'Kredit tayang Anda habis. Beli paket untuk menayangkan profil.',
            default => null,
        };
    }

    /** Spend one credit and start a listing of days() days. Throws a ValidationException with the reason otherwise. */
    public static function activate(Talent $talent): ProfileListing
    {
        $listing = DB::transaction(function () use ($talent) {
            // The talent row lock serialises activations of the same talent: never two running listings.
            $row = Talent::whereKey($talent->getKey())->lockForUpdate()->firstOrFail();
            if ($reason = self::blocker($row)) {
                throw ValidationException::withMessages(['listing' => $reason]);
            }
            // Mode gratis: no credit is spent (credits bought earlier stay for later).
            $free = FreeMode::active();
            if (! $free && Talent::whereKey($row->getKey())->where('listing_credits', '>', 0)->decrement('listing_credits') !== 1) {
                throw ValidationException::withMessages(['listing' => 'Kredit tayang Anda habis. Beli paket untuk menayangkan profil.']);
            }

            return $row->listings()->create(['starts_at' => now(), 'ends_at' => now()->addDays(self::days()), 'free_trial' => $free]);
        });
        $talent->refresh();

        return $listing;
    }

    /** Approve a waiting purchase: credits are added once, with the status change, under a row lock. */
    public static function approve(ProfileListingPurchase $purchase, User $admin): ProfileListingPurchase
    {
        $row = DB::transaction(function () use ($purchase, $admin) {
            $row = ProfileListingPurchase::whereKey($purchase->getKey())->lockForUpdate()->firstOrFail();
            self::ensureWaiting($row);

            $row->forceFill(['status' => 'disetujui', 'approved_at' => now(), 'reviewed_by' => $admin->id])->save();
            Talent::whereKey($row->talent_id)->increment('listing_credits', $row->quantity);
            AdminActivity::record('listing_approved', $row, self::describe($row), $admin->id);

            return $row;
        });
        $row->loadMissing('talent.user')->talent?->user?->notify(new ListingPurchaseReviewed($row));

        return $purchase->setRawAttributes($row->getAttributes(), true);
    }

    public static function reject(ProfileListingPurchase $purchase, User $admin, ?string $reason = null): ProfileListingPurchase
    {
        $row = DB::transaction(function () use ($purchase, $admin, $reason) {
            $row = ProfileListingPurchase::whereKey($purchase->getKey())->lockForUpdate()->firstOrFail();
            self::ensureWaiting($row);

            $row->forceFill(['status' => 'ditolak', 'reject_reason' => filled($reason) ? mb_substr(trim($reason), 0, 300) : null, 'reviewed_by' => $admin->id])->save();
            AdminActivity::record('listing_rejected', $row, AdminActivity::withReason(self::describe($row), $reason), $admin->id);

            return $row;
        });
        $row->loadMissing('talent.user')->talent?->user?->notify(new ListingPurchaseReviewed($row));

        return $purchase->setRawAttributes($row->getAttributes(), true);
    }

    /** Day remindDay() of a running listing: one email. Claimed with a guarded UPDATE, so reruns send nothing. */
    public static function remindDue(): int
    {
        $due = ProfileListing::query()->whereNull('reminded_at')->where('ends_at', '>', now())
            ->where('starts_at', '<=', now()->subDays(self::remindDay() - 1))->with('talent.user')->get();

        return $due->filter(function (ProfileListing $listing) {
            $claimed = ProfileListing::whereKey($listing->id)->whereNull('reminded_at')->update(['reminded_at' => now()]) === 1;
            $claimed && $listing->talent?->user?->notify(new ListingEndingSoon($listing));

            return $claimed;
        })->count();
    }

    /** Ended listings: one notice each (the boost already stopped at ends_at). */
    public static function expireDue(): int
    {
        $due = ProfileListing::query()->whereNull('expired_notified_at')->where('ends_at', '<=', now())->with('talent.user')->get();

        return $due->filter(function (ProfileListing $listing) {
            $claimed = ProfileListing::whereKey($listing->id)->whereNull('expired_notified_at')->update(['expired_notified_at' => now()]) === 1;
            $claimed && $listing->talent?->user?->notify(new ListingEnded($listing));

            return $claimed;
        })->count();
    }

    private static function ensureWaiting(ProfileListingPurchase $row): void
    {
        if ($row->status !== 'menunggu') {
            throw ValidationException::withMessages(['status' => 'Pembelian ini sudah diproses.']);
        }
    }

    private static function describe(ProfileListingPurchase $row): string
    {
        $row->loadMissing('talent');

        return "{$row->quantity} kredit tayang, ".JobPrices::rupiah($row->price).($row->talent ? " ({$row->talent->name})" : '');
    }
}
