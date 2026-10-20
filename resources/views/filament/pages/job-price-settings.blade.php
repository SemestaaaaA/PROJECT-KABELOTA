@php
    $saved = \App\Support\JobPrices::all();
    $priceChanges = $this->hasPrices() ? $this->pendingChanges() : [];
    $listingChanges = $this->hasListing() ? $this->pendingListingChanges() : [];
    $rp = fn (int $v) => \App\Support\JobPrices::rupiah($v);
@endphp
<x-filament-panels::page>
    <p class="max-w-3xl text-sm text-gray-600 dark:text-gray-400">
        Atur harga per produk. Ubah dengan tombol kurang atau tambah, lalu simpan di bilah bawah. Harga baru berlaku untuk pesanan berikutnya; pesanan yang sudah dikirim tetap memakai harga saat dibuat.
    </p>

    @if ($this->hasPrices())
        @foreach ($this->groups() as $groupKey => $group)
            <x-filament::section :heading="$group['title']" :description="$group['description']" wire:key="group-{{ $groupKey }}">
                @foreach ($group['fields'] as $key => [$label, $hint])
                    @php
                        $draft = (int) data_get($values, $key);
                        $stored = (int) data_get($saved, $key);
                        $pct = \App\Support\JobPrices::isPercent($key);
                        $steps = $this->stepsFor($key);
                    @endphp
                    <div class="kb-setting" wire:key="price-{{ $key }}">
                        <div class="kb-setting-head">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold">{{ $label }}</p>
                                <p class="text-sm text-gray-500 dark:text-gray-400">{{ $hint }}</p>
                                @if ($draft !== $stored)<p class="text-xs text-gray-500 dark:text-gray-400">Tersimpan: {{ \App\Support\JobPrices::format($key, $stored) }}</p>@endif
                                @error('values.'.$key)<p class="text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                            </div>
                            <p class="kb-num kb-price" aria-live="polite">
                                {{ \App\Support\JobPrices::format($key, $draft) }}
                                @if ($draft !== $stored)<x-filament::badge color="warning" size="sm" class="ms-1 inline-flex align-middle">Belum disimpan</x-filament::badge>@endif
                            </p>
                        </div>
                        <div class="kb-steps">
                            <div role="group" aria-label="Kurangi {{ $label }}">
                                @foreach (array_reverse($steps) as $step)
                                    <button type="button" class="kb-step" wire:click="step('{{ $key }}', -{{ $step }})" @disabled($draft === 0)
                                        aria-label="Kurangi {{ \App\Support\JobPrices::format($key, $step) }} dari {{ $label }}">-{{ $pct ? $step.'%' : ($step / 1000).'rb' }}</button>
                                @endforeach
                            </div>
                            <div role="group" aria-label="Tambah {{ $label }}">
                                @foreach ($steps as $step)
                                    <button type="button" class="kb-step" wire:click="step('{{ $key }}', {{ $step }})"
                                        aria-label="Tambah {{ \App\Support\JobPrices::format($key, $step) }} ke {{ $label }}">+{{ $pct ? $step.'%' : ($step / 1000).'rb' }}</button>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endforeach
            </x-filament::section>
        @endforeach
    @endif

    @if ($this->hasListing())
        @php
            $listing = \App\Support\PaidListing::all();
            $draft = is_numeric($listingPrice) ? (int) $listingPrice : 0;
        @endphp
        <x-filament::section heading="Tayang profil talenta"
            description="Talenta membeli paket {{ \App\Support\PaidListing::credits() }} kredit; tiap kredit menayangkan profil {{ \App\Support\PaidListing::days() }} hari di urutan teratas.">
            <div class="kb-setting">
                <div class="kb-setting-head">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold"><label for="listing-enabled">Jual tayang profil</label></p>
                        <p class="text-sm text-gray-500 dark:text-gray-400">Saat mati, pembelian disembunyikan dan semua profil tampil seperti biasa. Tayang yang sedang berjalan tetap sampai selesai.</p>
                        @if ($listingEnabled !== $listing['enabled'])<p class="text-xs text-gray-500 dark:text-gray-400">Tersimpan: {{ $listing['enabled'] ? 'Nyala' : 'Mati' }}</p>@endif
                    </div>
                    <label class="inline-flex min-h-10 items-center gap-2 text-sm font-semibold">
                        <x-filament::input.checkbox id="listing-enabled" wire:model.live="listingEnabled" />
                        {{ $listingEnabled ? 'Nyala' : 'Mati' }}
                        @if ($listingEnabled !== $listing['enabled'])<x-filament::badge color="warning" size="sm">Belum disimpan</x-filament::badge>@endif
                    </label>
                </div>
            </div>
            <div class="kb-setting">
                <div class="kb-setting-head">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold">Harga paket tayang</p>
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ \App\Support\PaidListing::credits() }} kredit x {{ \App\Support\PaidListing::days() }} hari, dibayar talenta sekali per paket.</p>
                        @if ($draft !== $listing['price'])<p class="text-xs text-gray-500 dark:text-gray-400">Tersimpan: {{ $rp($listing['price']) }}</p>@endif
                        @error('listingPrice')<p class="text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                    </div>
                    <p class="kb-num kb-price" aria-live="polite">
                        {{ $rp($draft) }}
                        @if ($draft !== $listing['price'])<x-filament::badge color="warning" size="sm" class="ms-1 inline-flex align-middle">Belum disimpan</x-filament::badge>@endif
                    </p>
                </div>
                <div class="kb-steps">
                    <div role="group" aria-label="Kurangi harga paket tayang">
                        @foreach (array_reverse(\App\Support\PaidListing::STEPS) as $step)
                            <button type="button" class="kb-step" wire:click="stepListing(-{{ $step }})" @disabled($draft === 0)
                                aria-label="Kurangi {{ $rp($step) }} dari harga paket tayang">-{{ $step / 1000 }}rb</button>
                        @endforeach
                    </div>
                    <div role="group" aria-label="Tambah harga paket tayang">
                        @foreach (\App\Support\PaidListing::STEPS as $step)
                            <button type="button" class="kb-step" wire:click="stepListing({{ $step }})"
                                aria-label="Tambah {{ $rp($step) }} ke harga paket tayang">+{{ $step / 1000 }}rb</button>
                        @endforeach
                    </div>
                </div>
            </div>
        </x-filament::section>
    @endif

    <div class="kb-savebar" role="status" aria-live="polite">
        @if ($priceChanges || $listingChanges)
            <p class="text-sm font-semibold">Belum disimpan: {{ count($priceChanges) + count($listingChanges) }} perubahan</p>
            <div class="flex flex-wrap gap-2">
                @if ($priceChanges){{ $this->saveAction }}@endif
                @if ($listingChanges){{ $this->saveListingAction }}@endif
            </div>
        @else
            <p class="text-sm text-gray-600 dark:text-gray-400">Semua harga sudah tersimpan. Ubah salah satu untuk menyimpan.</p>
        @endif
    </div>
</x-filament-panels::page>
