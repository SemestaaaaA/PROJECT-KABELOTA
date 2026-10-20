<x-filament-widgets::widget>
    <x-filament::section heading="Perlu tindakan" description="Antrean yang menunggu admin. Yang paling lama menunggu ada di atas." wire:poll.60s>
        @if ($waiting->isEmpty())
            <p class="kb-calm">
                <x-filament::icon icon="heroicon-o-check-circle" class="h-5 w-5" />
                <span><b>Tidak ada antrean.</b> Semua yang masuk sudah diproses. Antrean baru muncul di sini begitu ada yang menunggu.</span>
            </p>
        @else
            <ul class="kb-rows">
                @foreach ($waiting as $q)
                    <li wire:key="queue-{{ $loop->index }}-{{ $q['label'] }}">
                        <a href="{{ $q['url'] }}" class="kb-row">
                            <span class="kb-row-main">
                                <span class="kb-row-title">{{ $q['label'] }}</span>
                                <span class="kb-row-sub">Paling lama menunggu {{ $q['age'] }}</span>
                            </span>
                            <span class="kb-num kb-row-count" aria-label="{{ $q['count'] }} menunggu">{{ $q['count'] }}</span>
                            <x-filament::icon icon="heroicon-m-chevron-right" class="kb-row-chev h-4 w-4" />
                        </a>
                    </li>
                @endforeach
            </ul>
            @if ($empty->isNotEmpty())
                <p class="kb-quiet">Tidak ada antrean: {{ $empty->implode(', ') }}.</p>
            @endif
        @endif
        @if ($paymentSetupUrl)
            <ul class="kb-rows" @if ($waiting->isNotEmpty()) style="margin-top:.75rem;border-top:1px solid var(--kb-line)" @endif>
                <li>
                    <a href="{{ $paymentSetupUrl }}" class="kb-row">
                        <span class="kb-row-main">
                            <span class="kb-row-title">Atur rekening pembayaran</span>
                            <span class="kb-row-sub">Pembayar belum punya rekening atau QRIS yang benar untuk dituju.</span>
                        </span>
                        <x-filament::icon icon="heroicon-m-chevron-right" class="kb-row-chev h-4 w-4" />
                    </a>
                </li>
            </ul>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
