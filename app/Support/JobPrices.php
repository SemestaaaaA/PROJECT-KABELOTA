<?php

namespace App\Support;

use App\Models\AdminActivity;
use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * The one place that answers "what does a job posting cost". Defaults live in config/kabelota.php (packages,
 * job_prices); with `price_settings` in the package, the admin's overrides (app_settings 'job_prices') win.
 * Read once per request. A posting stores what it cost when it was created (job_postings.price), so changing a
 * price here never rewrites history or revenue.
 */
class JobPrices
{
    public const SETTING = 'job_prices';

    /** Step buttons on the admin page: rupiah prices, and percentages (bundle discounts). */
    public const STEPS = [5000, 10000, 20000, 50000, 100000];

    public const PERCENT_STEPS = [1, 5];

    public const MAX = 100_000_000;

    public const MAX_PERCENT = 90;

    public const MAX_EXTRA_DAY = 1_000_000;

    private const MEMO = 'kabelota.job-prices';

    /** @return array{packages: array<string, int>, extra_day: int, featured: int, bundle_discount: array<int, int>, tender_price: int, tender_extra_block_price: int} */
    public static function defaults(): array
    {
        return [
            'packages' => collect(config('kabelota.packages'))->map(fn (array $p) => (int) $p['price'])->all(),
            'extra_day' => (int) config('kabelota.job_prices.extra_day', 10000),
            'featured' => (int) config('kabelota.job_prices.featured', 100000),
            'bundle_discount' => collect(config('kabelota.job_prices.bundle_discount', [5 => 20, 10 => 30]))->map(fn ($pct) => (int) $pct)->all(),
            // War Tender (war_tender). Days and block size are not prices: they stay in config, like package days.
            'tender_price' => (int) config('kabelota.job_prices.tender_price', 750000),
            'tender_extra_block_price' => (int) config('kabelota.job_prices.tender_extra_block_price', 750000),
        ];
    }

    /**
     * Highest value a key accepts. Chosen so the largest possible posting (Tenaga Ahli + 76 extra days + Disorot,
     * about Rp276 juta) and bundle (10 x Reguler) stay far inside the unsigned INT price columns.
     */
    public static function max(string $key): int
    {
        return match (true) {
            self::isPercent($key) => self::MAX_PERCENT,
            $key === 'extra_day' => self::MAX_EXTRA_DAY,
            default => self::MAX,
        };
    }

    /** Dot keys holding a percentage instead of rupiah. */
    public static function isPercent(string $key): bool
    {
        return str_starts_with($key, 'bundle_discount.');
    }

    /** "Rp100.000" or "10%" depending on the key. */
    public static function format(string $key, int $value): string
    {
        return self::isPercent($key) ? $value.'%' : self::rupiah($value);
    }

    /** Bundle sizes on sale (job_bundle). */
    public static function bundleSizes(): array
    {
        return array_map('intval', array_keys(self::all()['bundle_discount']));
    }

    /**
     * Price of a credit bundle: quantity x Reguler price x (1 - discount). Rounded to whole rupiah.
     *
     * @return array{quantity: int, unit: int, discount: int, price: int}
     */
    public static function bundle(int $quantity): array
    {
        $discount = self::all()['bundle_discount'][$quantity] ?? throw new \InvalidArgumentException("Bundel {$quantity} kredit tidak dijual.");
        $unit = self::package('reguler');

        return ['quantity' => $quantity, 'unit' => $unit, 'discount' => $discount, 'price' => (int) round($quantity * $unit * (100 - $discount) / 100)];
    }

    /** Current values: defaults with the stored overrides on top (only for the keys the defaults know). */
    public static function all(): array
    {
        $app = app();
        if (! $app->bound(self::MEMO)) {
            $app->instance(self::MEMO, self::load());
        }

        return $app->make(self::MEMO);
    }

    /** Forget the per-request copy (after a save, or when a test switches the package). */
    public static function flush(): void
    {
        app()->forgetInstance(self::MEMO);
    }

    public static function package(string $package): int
    {
        return self::all()['packages'][$package] ?? 0;
    }

    /** Base days on air of a package (not editable). */
    public static function days(string $package): int
    {
        return (int) config("kabelota.packages.$package.days", 30);
    }

    public static function label(string $package): string
    {
        return (string) config("kabelota.packages.$package.label", $package);
    }

    /** @return array<string, array{label: string, price: int, days: int}> */
    public static function packages(): array
    {
        return collect(config('kabelota.packages'))->map(fn (array $p, string $key) => [
            'label' => $p['label'], 'price' => self::package($key), 'days' => self::days($key),
        ])->all();
    }

    /** Longest days on air a company can buy (custom_duration). */
    public static function maxDays(): int
    {
        return (int) config('kabelota.max_days', 90);
    }

    /**
     * Price of one posting. $days above the package's base days cost the per-day rate each (custom_duration);
     * fewer days are never cheaper. Without custom_duration in the package the base days always apply.
     * $featured adds the Disorot price (featured_listing), and is ignored outside that package.
     *
     * @return array{package: int, days: int, extra_days: int, extra: int, featured: int, total: int}
     */
    public static function quote(string $package, ?int $days = null, bool $featured = false): array
    {
        $base = self::days($package);
        $days = Package::has('custom_duration') && $days !== null ? min(max($days, $base), self::maxDays()) : $base;
        $extraDays = $days - $base;
        $price = self::package($package);
        $extra = $extraDays * self::extraDay();
        $highlight = $featured && Package::has('featured_listing') ? self::featured() : 0;

        return ['package' => $price, 'days' => $days, 'extra_days' => $extraDays, 'extra' => $extra, 'featured' => $highlight, 'total' => $price + $extra + $highlight];
    }

    /** War Tender package price: covers up to tenderBlockSize() positions and tenderDays() days. */
    public static function tenderPrice(): int
    {
        return self::all()['tender_price'];
    }

    /** Price of each further block of up to tenderBlockSize() positions. */
    public static function tenderExtraBlock(): int
    {
        return self::all()['tender_extra_block_price'];
    }

    /** Base days on air of a tender (not editable). */
    public static function tenderDays(): int
    {
        return max(1, (int) config('kabelota.job_prices.tender_days', 30));
    }

    /** Positions (people) one tender package covers (not editable). */
    public static function tenderBlockSize(): int
    {
        return max(1, (int) config('kabelota.job_prices.tender_max_positions', 20));
    }

    /**
     * Price of a War Tender for $positions people (the sum of the quotas). The package covers one block of
     * tenderBlockSize() positions and tenderDays() days; each further block adds tenderExtraBlock(). Days work
     * like quote(): with custom_duration, from the base days up to maxDays() at extraDay() each, never cheaper;
     * otherwise the base days. Computed on the server only; the form shows the same sum as a preview.
     *
     * @return array{positions: int, covered: int, base: int, blocks: int, block_price: int, extra_blocks: int, days: int, extra_days: int, day_rate: int, extra: int, total: int}
     */
    public static function tenderQuote(int $positions, ?int $days = null): array
    {
        $positions = max(1, $positions);
        $size = self::tenderBlockSize();
        $blocks = (int) ceil($positions / $size) - 1;
        $base = self::tenderDays();
        $days = Package::has('custom_duration') && $days !== null ? min(max($days, $base), max($base, self::maxDays())) : $base;
        $extraDays = $days - $base;
        $rate = self::extraDay();
        $price = self::tenderPrice();
        $blockPrice = self::tenderExtraBlock();

        return [
            'positions' => $positions, 'covered' => ($blocks + 1) * $size, 'base' => $price, 'blocks' => $blocks,
            'block_price' => $blockPrice, 'extra_blocks' => $blocks * $blockPrice,
            'days' => $days, 'extra_days' => $extraDays, 'day_rate' => $rate, 'extra' => $extraDays * $rate,
            'total' => $price + $blocks * $blockPrice + $extraDays * $rate,
        ];
    }

    public static function extraDay(): int
    {
        return self::all()['extra_day'];
    }

    public static function featured(): int
    {
        return self::all()['featured'];
    }

    /** Labels for the admin page and the activity log, keyed like Arr::dot(all()). */
    public static function labels(): array
    {
        return collect(config('kabelota.packages'))->mapWithKeys(fn (array $p, string $key) => ["packages.$key" => 'Paket '.$p['label']])->all() + [
            'extra_day' => 'Tarif per tambahan hari',
            'featured' => 'Harga Disorot',
        ] + collect(self::defaults()['bundle_discount'])->mapWithKeys(fn ($pct, $size) => ["bundle_discount.$size" => "Diskon bundel $size kredit"])->all() + [
            'tender_price' => 'Paket Tender Proyek',
            'tender_extra_block_price' => 'Tambahan per '.self::tenderBlockSize().' posisi Tender Proyek',
        ];
    }

    public static function rupiah(int $amount): string
    {
        return 'Rp'.number_format($amount, 0, ',', '.');
    }

    /**
     * Store new values (a partial array is merged onto the current ones). Validated here as well as on the page:
     * whole rupiah, 0 or more. Returns the changes as [dot.key => [old, new]]; nothing is written when it is empty.
     *
     * @return array<string, array{0: int, 1: int}>
     */
    public static function save(array $values, User $user): array
    {
        // Make sure the row exists before locking it: two first saves at once must not both insert (unique key).
        // firstOrCreate falls back to reading the row when the insert hits the unique index.
        AppSetting::firstOrCreate(['key' => self::SETTING], ['value' => []]);

        $changes = DB::transaction(function () use ($values, $user) {
            $row = AppSetting::where('key', self::SETTING)->lockForUpdate()->first();
            $current = self::merge(self::defaults(), $row?->value ?? []);
            $next = Arr::dot(array_replace_recursive($current, $values));
            $known = Arr::dot($current);

            Validator::make(Arr::undot($next), collect($known)->map(fn ($v, string $key) => ['required', 'integer', 'min:0', 'max:'.self::max($key)])->all(), [
                'min' => 'Harga tidak boleh negatif.',
                'integer' => 'Isi angka rupiah tanpa titik atau koma.',
                'required' => 'Harga wajib diisi.',
                'max' => 'Nilai terlalu besar.',
            ])->validate();

            $changes = collect($known)
                ->map(fn ($old, string $key) => [(int) $old, (int) $next[$key]])
                ->filter(fn (array $pair) => $pair[0] !== $pair[1])
                ->all();
            if ($changes === []) {
                return [];
            }

            $stored = Arr::undot(collect($known)->map(fn ($old, string $key) => (int) $next[$key])->all());
            $row ??= new AppSetting(['key' => self::SETTING]);
            $row->fill(['value' => $stored, 'updated_by' => $user->id])->save();

            $labels = self::labels();
            AdminActivity::record('price_changed', $row, collect($changes)
                ->map(fn (array $pair, string $key) => ($labels[$key] ?? $key).': '.self::format($key, $pair[0]).' → '.self::format($key, $pair[1]))
                ->implode('; '), $user->id);

            return $changes;
        });

        self::flush();

        return $changes;
    }

    private static function load(): array
    {
        $defaults = self::defaults();
        if (! Package::has('price_settings')) {
            return $defaults;
        }

        return self::merge($defaults, AppSetting::where('key', self::SETTING)->value('value') ?? []);
    }

    /** Overrides for known keys only, as integers; anything else stored is ignored. */
    private static function merge(array $defaults, array|string $stored): array
    {
        $stored = is_string($stored) ? (array) json_decode($stored, true) : $stored;
        $flat = Arr::dot($stored);

        return Arr::undot(collect(Arr::dot($defaults))->map(fn (int $value, string $key) => is_numeric($flat[$key] ?? null) ? (int) $flat[$key] : $value)->all());
    }
}
