<?php

namespace App\Filament\Pages;

use App\Filament\Support\RequiresFeature;
use App\Support\JobPrices;
use App\Support\Package;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Harga lowongan (`price_settings`): the admin moves each price with -/+ steps, then saves after a confirmation.
 * Saving goes through JobPrices::save (atomic, logged as price_changed). Postings already made keep their price.
 */
class JobPriceSettings extends Page
{
    use RequiresFeature;

    protected static string $feature = 'price_settings';

    protected static ?string $slug = 'harga-lowongan';

    protected static ?string $title = 'Harga lowongan';

    protected static ?string $navigationLabel = 'Harga lowongan';

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.pages.job-price-settings';

    /** Draft values, shaped like JobPrices::all(). */
    public array $values = [];

    public function mount(): void
    {
        $this->values = JobPrices::all();
    }

    /** Prices shown on this page: dot key => [label, hint]. Prices of features outside the package are left out. */
    public function fields(): array
    {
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
