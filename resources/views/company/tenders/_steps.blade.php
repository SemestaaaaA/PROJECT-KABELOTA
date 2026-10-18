{{-- Step indicator of a Tender Proyek (Tender::steps()): Draf, Kirim, Antrean, Verifikasi, Tayang, Selesai. --}}
@php
    $icons = ['done' => 'ph-check', 'warn' => 'ph-note-pencil', 'bad' => 'ph-x', 'off' => 'ph-prohibit'];
    $states = ['done' => 'selesai', 'current' => 'tahap sekarang', 'todo' => 'belum', 'warn' => 'perlu tindakan', 'bad' => 'berhenti', 'off' => 'berhenti'];
@endphp
<nav class="tstep-wrap" aria-label="Tahap tender">
    <ol class="tstep">
        @foreach ($tender->steps() as $i => $step)
            <li class="tstep-item is-{{ $step['state'] }}" @if (in_array($step['state'], ['current', 'warn', 'bad', 'off'], true)) aria-current="step" @endif>
                <span class="tstep-dot" aria-hidden="true">
                    @isset($icons[$step['state']])<i class="ph {{ $icons[$step['state']] }}"></i>@else<span class="mono">{{ $i + 1 }}</span>@endisset
                </span>
                <span class="tstep-text">
                    <b>{{ $step['label'] }}</b>
                    <span class="tstep-note">{{ $step['note'] }}</span>
                    <span class="sr-only">, {{ $states[$step['state']] }}</span>
                </span>
            </li>
        @endforeach
    </ol>
</nav>
