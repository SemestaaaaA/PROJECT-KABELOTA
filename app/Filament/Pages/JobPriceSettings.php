<?php

namespace App\Filament\Pages;

use App\Support\JobPrices;
use App\Support\Package;
use App\Support\PaidListing;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Harga lowongan (`price_settings`): the admin moves each price with -/+ steps, then saves after a confirmation.
 * Saving goes through JobPrices::save (atomic, logged as price_changed). Postings already made keep their price.
 * Section "Tayang profil talenta" (`paid_listing`): the sales switch and package price, saved by PaidListing::save.
 * The page exists when either feature is in the package; each section only with its own feature.
 */
class JobPriceSettings extends Page
{
    protected static ?string $slug = 'harga-lowongan';

    protected static ?string $title = 'Harga lowongan';

    protected static ?string $navigationLabel = 'Harga lowongan';

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.pages.job-price-settings';

    /** Draft values, shaped like JobPrices::all(). */
    public array $values = [];

    public bool $listingEnabled = false;

    public int|string|null $listingPrice = 0;

    public static function hasPrices(): bool
    {
        return Package::has('price_settings');
    }

    public static function hasListing(): bool
    {
        return Package::has('paid_listing');
    }

    public static function canAccess(array $parameters = []): bool
    {
        return (self::hasPrices() || self::hasListing()) && parent::canAccess($parameters);
    }

    public function mountCanAuthorizeAccess(): void
    {
        abort_unless(self::hasPrices() || self::hasListing(), 404);
        parent::mountCanAuthorizeAccess();
    }

    public function hydrateCanAuthorizeAccess(): void
    {
        abort_unless(self::hasPrices() || self::hasListing(), 404);
        parent::hydrateCanAuthorizeAccess();
    }

    public function mount(): void
    {
        $this->values = JobPrices::all();
        $this->listingEnabled = PaidListing::all()['enabled'];
        $this->listingPrice = PaidListing::price();
    }

    /** Move the listing package price by one of the rupiah steps, within 0 and the maximum. */
    public function stepListing(int $amount): void
    {
        if (! self::hasListing() || ! in_array(abs($amount), PaidListing::STEPS, true)) {
            return;
        }
        $this->listingPrice = max(0, min(PaidListing::max(), (int) $this->listingPrice + $amount));
    }

    /** "Tayang profil talenta: Mati → Nyala" lines for the confirmation. */
    public function pendingListingChanges(): array
    {
        $saved = PaidListing::all();
        $lines = [];
        if ($this->listingEnabled !== $saved['enabled']) {
            $lines[] = 'Tayang profil talenta: '.($saved['enabled'] ? 'Nyala' : 'Mati').' → '.($this->listingEnabled ? 'Nyala' : 'Mati');
        }
        if (is_numeric($this->listingPrice) && (int) $this->listingPrice !== $saved['price']) {
            $lines[] = 'Harga paket tayang: '.JobPrices::rupiah($saved['price']).' → '.JobPrices::rupiah((int) $this->listingPrice);
        }

        return $lines;
    }

    public function saveListingAction(): Action
    {
        return Action::make('saveListing')
            ->label('Simpan tayang profil')
            ->icon(Heroicon::OutlinedCheck)
            ->visible(fn () => self::hasListing())
            ->requiresConfirmation()
            ->modalHeading('Simpan pengaturan tayang profil?')
            ->modalDescription(fn () => ($this->pendingListingChanges() ? implode('. ', $this->pendingListingChanges()).'. ' : 'Belum ada yang diubah. ')
                .'Pembelian yang sudah dikirim tetap memakai harga lamanya.')
            ->modalSubmitActionLabel('Ya, simpan')
            ->action(function (): void {
                $this->validate([
                    'listingEnabled' => ['boolean'],
                    'listingPrice' => ['required', 'integer', 'min:0', 'max:'.PaidListing::max()],
                ], $this->messages());

                $changes = PaidListing::save(['enabled' => $this->listingEnabled, 'price' => (int) $this->listingPrice], auth()->user());
                $this->listingEnabled = PaidListing::all()['enabled'];
                $this->listingPrice = PaidListing::price();

                $changes
                    ? Notification::make()->success()->title('Tayang profil disimpan')->send()
                    : Notification::make()->info()->title('Tidak ada perubahan')->send();
            });
    }

    /** Prices shown on this page: dot key => [label, hint]. Prices of features outside the package are left out. */
    public function fields(): array
    {
        if (! self::hasPrices()) {
            return [];
        }
        $labels = JobPrices::labels();
        $fields = collect(JobPrices::packages())->mapWithKeys(fn (array $p, string $key) => [
            "packages.$key" => [$labels["packages.$key"], "Tayang {$p['days']} hari"],
        ])->all();
        if (Package::has('custom_duration')) {
            $fields['extra_day'] = [$labels['extra_day'], 'Untuk tiap hari tayang di atas hari dasar paket'];
        }
        if (Package::has('featured_listing')) {
            $fields['featured'] = [$labels['featured'], 'Biaya tambahan opsi Lowongan Disorot'];
        }
        if (Package::has('war_tender')) {
            $fields['tender_price'] = [$labels['tender_price'], 'Sampai '.JobPrices::tenderBlockSize().' posisi, tayang '.JobPrices::tenderDays().' hari'];
            $fields['tender_extra_block_price'] = [$labels['tender_extra_block_price'], 'Untuk tiap tambahan sampai '.JobPrices::tenderBlockSize().' posisi'];
        }
        if (Package::has('job_bundle')) {
            foreach (JobPrices::defaults()['bundle_discount'] as $size => $pct) {
                $fields["bundle_discount.$size"] = [$labels["bundle_discount.$size"], "Potongan dari $size x harga Reguler"];
            }
        }

        return $fields;
    }

    /**
     * The fields grouped per product for the page: lowongan, kredit/bundel, tender. Empty groups are left out.
     *
     * @return array<string, array{title: string, description: string, fields: array<string, array{0: string, 1: string}>}>
     */
    public function groups(): array
    {
        $fields = collect($this->fields());
        $defs = [
            'lowongan' => ['Lowongan', 'Yang dibayar perusahaan untuk memasang satu lowongan: harga paket dan biaya tambahan.',
                fn (string $key) => str_starts_with($key, 'packages.') || in_array($key, ['extra_day', 'featured'], true)],
            'kredit' => ['Kredit dan bundel', 'Potongan saat perusahaan membeli bundel kredit lowongan sekaligus.',
                fn (string $key) => str_starts_with($key, 'bundle_discount.')],
            'tender' => ['Tender Proyek', 'Biaya memasang tender multi-posisi.',
                fn (string $key) => str_starts_with($key, 'tender_')],
        ];

        return collect($defs)->map(fn (array $d) => ['title' => $d[0], 'description' => $d[1], 'fields' => $fields->filter(fn ($f, string $key) => $d[2]($key))->all()])
            ->filter(fn (array $g) => $g['fields'] !== [])->all();
    }

    /** Steps offered for a field: rupiah steps, or percentage steps for bundle discounts. */
    public function stepsFor(string $key): array
    {
        return JobPrices::isPercent($key) ? JobPrices::PERCENT_STEPS : JobPrices::STEPS;
    }

    /** Move one draft value by one of the offered steps. Never below 0, never above the maximum. */
    public function step(string $key, int $amount): void
    {
        if (! array_key_exists($key, $this->fields()) || ! in_array(abs($amount), $this->stepsFor($key), true)) {
            return;
        }

        $max = JobPrices::max($key);
        $current = (int) data_get($this->values, $key, 0);
        data_set($this->values, $key, max(0, min($max, $current + $amount)));
    }

    /** "Paket Reguler: Rp100.000 → Rp120.000" lines for the confirmation, from the saved values to the draft. */
    public function pendingChanges(): array
    {
        $saved = JobPrices::all();

        return collect($this->fields())
            ->filter(fn ($field, string $key) => (int) data_get($saved, $key) !== (int) data_get($this->values, $key))
            ->map(fn (array $field, string $key) => $field[0].': '.JobPrices::format($key, (int) data_get($saved, $key)).' → '.JobPrices::format($key, (int) data_get($this->values, $key)))
            ->values()->all();
    }

    protected function rules(): array
    {
        return collect($this->fields())
            ->mapWithKeys(fn ($field, string $key) => ["values.$key" => ['required', 'integer', 'min:0', 'max:'.JobPrices::max($key)]])
            ->all();
    }

    protected function messages(): array
    {
        return [
            'min' => 'Harga tidak boleh negatif.',
            'integer' => 'Isi angka rupiah tanpa titik atau koma.',
            'required' => 'Harga wajib diisi.',
            'max' => 'Nilai terlalu besar.',
        ];
    }

    public function saveAction(): Action
    {
        return Action::make('save')
            ->label('Simpan')
            ->visible(fn () => self::hasPrices())
            ->icon(Heroicon::OutlinedCheck)
            ->requiresConfirmation()
            ->modalHeading('Simpan harga baru?')
            ->modalDescription(fn () => ($this->pendingChanges() ? implode('. ', $this->pendingChanges()).'. ' : 'Belum ada harga yang diubah. ')
                .'Lowongan yang sudah dipasang tetap memakai harga lamanya.')
            ->modalSubmitActionLabel('Ya, simpan')
            ->action(function (): void {
                $this->validate();

                // Only the prices offered on this page are sent; the rest keep their stored value.
                $values = [];
                foreach (array_keys($this->fields()) as $key) {
                    data_set($values, $key, (int) data_get($this->values, $key));
                }
                $changes = JobPrices::save($values, auth()->user());
                $this->values = JobPrices::all();

                $changes
                    ? Notification::make()->success()->title('Harga lowongan disimpan')->body('Lowongan baru memakai harga ini. Lowongan yang sudah ada tidak berubah.')->send()
                    : Notification::make()->info()->title('Tidak ada perubahan harga')->send();
            });
    }
}
