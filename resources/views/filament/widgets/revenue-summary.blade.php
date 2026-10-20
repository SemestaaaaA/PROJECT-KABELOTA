@php($rp = fn (int $v) => \App\Support\JobPrices::rupiah($v))
<x-filament-widgets::widget>
    <x-filament::section heading="Pendapatan" description="Dari pesanan yang sudah disetujui admin, dihitung pada bulan disetujui dengan harga saat dibayar.">
        @if (! $r['any'])
            <div class="kb-calm">
                <x-filament::icon icon="heroicon-o-banknotes" class="h-5 w-5" />
                <span><b>Belum ada pendapatan tercatat dalam 8 bulan terakhir.</b> Pendapatan muncul setelah admin menyetujui bukti transfer lowongan, bundel kredit, tender, atau tayang profil.</span>
            </div>
        @else
            <div class="kb-revenue">
                <div>
                    <p class="kb-eyebrow">Bulan ini, {{ now()->translatedFormat('F Y') }}</p>
                    <p class="kb-num kb-big">{{ $rp($r['total']) }}</p>
                    <p class="kb-delta">
                        @if ($r['previous_total'] === 0)
                            Bulan {{ $r['previous_name'] }} belum ada pendapatan, jadi belum ada pembanding.
                        @elseif ($r['diff'] === 0)
                            Sama dengan bulan {{ $r['previous_name'] }}.
                        @else
                            {{ $r['diff'] > 0 ? 'Naik' : 'Turun' }} <mark>{{ $rp(abs($r['diff'])) }}</mark> ({{ $r['percent'] }}%) dibanding bulan {{ $r['previous_name'] }}, yang sebesar {{ $rp($r['previous_total']) }}.
                        @endif
                    </p>

                    <ol class="kb-bars" aria-label="Pendapatan per bulan, 8 bulan terakhir">
                        @foreach ($r['months'] as $m)
                            <li @class(['kb-bar', 'is-current' => $m['is_current']])>
                                <span class="kb-bar-track"><span class="kb-bar-fill" style="height: {{ max($m['height'], $m['total'] > 0 ? 3 : 0) }}%"></span></span>
                                <span class="kb-bar-label">{{ $m['month']->translatedFormat('M') }}</span>
                                <span class="sr-only">{{ $m['month']->translatedFormat('F Y') }}: {{ $rp($m['total']) }}</span>
                            </li>
                        @endforeach
                    </ol>
                </div>

                <div>
                    <p class="kb-eyebrow">Per sumber, bulan ini</p>
                    <ul class="kb-sources">
                        @foreach ($r['sources'] as $s)
                            <li>
                                <span>{{ $s['label'] }}</span>
                                <span class="kb-mono">{{ $rp($s['amount']) }}@if ($s['share'] !== null) <small>{{ $s['share'] }}%</small>@endif</span>
                            </li>
                        @endforeach
                    </ul>
                    @if ($r['total'] === 0)
                        <p class="kb-quiet">Belum ada pendapatan bulan ini. Bulan-bulan sebelumnya ada di grafik.</p>
                    @endif
                </div>
            </div>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
