<x-filament-panels::page>
    @php($saved = \App\Support\JobPrices::all())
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
</x-filament-panels::page>
