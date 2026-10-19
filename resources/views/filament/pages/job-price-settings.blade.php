<x-filament-panels::page>
    @php($saved = \App\Support\JobPrices::all())
    @if ($this->hasPrices())
    <x-filament::section icon="heroicon-o-banknotes" heading="Harga yang dibayar perusahaan"
        description="Ubah dengan tombol kurang atau tambah, lalu tekan Simpan. Lowongan yang sudah dipasang tetap memakai harga saat dipasang.">
        <ul class="kb-list">
            @foreach ($this->fields() as $key => [$label, $hint])
                @php($draft = (int) data_get($values, $key))
                @php($stored = (int) data_get($saved, $key))
                <li class="kb-list-item flex-wrap" wire:key="price-{{ $key }}">
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold">{{ $label }}</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ $hint }}@if ($draft !== $stored) · tersimpan {{ \App\Support\JobPrices::format($key, $stored) }}@endif</p>
                        @error('values.'.$key)<p class="text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                    </div>
                    <p class="kb-num text-2xl" aria-live="polite">{{ \App\Support\JobPrices::format($key, $draft) }}
                        @if ($draft !== $stored)<x-filament::badge color="warning" size="sm" class="ms-1 inline-flex align-middle">Belum disimpan</x-filament::badge>@endif
                    </p>
                    <div class="flex w-full flex-wrap gap-1" role="group" aria-label="Ubah {{ $label }}">
                        @php($pct = \App\Support\JobPrices::isPercent($key))
                        @foreach (array_reverse($this->stepsFor($key)) as $step)
                            <x-filament::button size="xs" color="gray" outlined wire:click="step('{{ $key }}', -{{ $step }})" :disabled="$draft === 0"
                                aria-label="Kurangi {{ \App\Support\JobPrices::format($key, $step) }} dari {{ $label }}">-{{ $pct ? $step.'%' : ($step / 1000).'rb' }}</x-filament::button>
                        @endforeach
                        @foreach ($this->stepsFor($key) as $step)
                            <x-filament::button size="xs" color="gray" wire:click="step('{{ $key }}', {{ $step }})"
                                aria-label="Tambah {{ \App\Support\JobPrices::format($key, $step) }} ke {{ $label }}">+{{ $pct ? $step.'%' : ($step / 1000).'rb' }}</x-filament::button>
                        @endforeach
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $this->saveAction }}</div>
    </x-filament::section>
    @endif

    @if ($this->hasListing())
        @php($listing = \App\Support\PaidListing::all())
        @php($draft = is_numeric($listingPrice) ? (int) $listingPrice : 0)
        <x-filament::section icon="heroicon-o-megaphone" heading="Tayang profil talenta"
            description="Talenta membeli paket {{ \App\Support\PaidListing::credits() }} kredit; tiap kredit menayangkan profil {{ \App\Support\PaidListing::days() }} hari di urutan teratas. Saat mati, pembelian disembunyikan dan semua profil tampil seperti biasa. Tayang yang sedang berjalan tetap sampai selesai.">
            <ul class="kb-list">
                <li class="kb-list-item flex-wrap">
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold"><label for="listing-enabled">Jual tayang profil</label></p>
                        <p class="text-xs text-gray-500 dark:text-gray-400">Tersimpan: {{ $listing['enabled'] ? 'Nyala' : 'Mati' }}</p>
                    </div>
                    <label class="inline-flex items-center gap-2 text-sm font-semibold">
                        <x-filament::input.checkbox id="listing-enabled" wire:model.live="listingEnabled" />
                        {{ $listingEnabled ? 'Nyala' : 'Mati' }}
                        @if ($listingEnabled !== $listing['enabled'])<x-filament::badge color="warning" size="sm">Belum disimpan</x-filament::badge>@endif
                    </label>
                </li>
                <li class="kb-list-item flex-wrap">
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold">Harga paket tayang</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ \App\Support\PaidListing::credits() }} kredit x {{ \App\Support\PaidListing::days() }} hari @if ($draft !== $listing['price']) · tersimpan {{ \App\Support\JobPrices::rupiah($listing['price']) }}@endif</p>
                        @error('listingPrice')<p class="text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                    </div>
                    <p class="kb-num text-2xl" aria-live="polite">{{ \App\Support\JobPrices::rupiah($draft) }}
                        @if ($draft !== $listing['price'])<x-filament::badge color="warning" size="sm" class="ms-1 inline-flex align-middle">Belum disimpan</x-filament::badge>@endif
                    </p>
                    <div class="flex w-full flex-wrap gap-1" role="group" aria-label="Ubah harga paket tayang">
                        @foreach (array_reverse(\App\Support\PaidListing::STEPS) as $step)
                            <x-filament::button size="xs" color="gray" outlined wire:click="stepListing(-{{ $step }})" :disabled="$draft === 0"
                                aria-label="Kurangi {{ \App\Support\JobPrices::rupiah($step) }} dari harga paket tayang">-{{ $step / 1000 }}rb</x-filament::button>
                        @endforeach
                        @foreach (\App\Support\PaidListing::STEPS as $step)
                            <x-filament::button size="xs" color="gray" wire:click="stepListing({{ $step }})"
                                aria-label="Tambah {{ \App\Support\JobPrices::rupiah($step) }} ke harga paket tayang">+{{ $step / 1000 }}rb</x-filament::button>
                        @endforeach
                    </div>
                </li>
            </ul>
            <div class="mt-4">{{ $this->saveListingAction }}</div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
