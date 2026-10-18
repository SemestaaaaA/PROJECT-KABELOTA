@props(['left'])
{{-- Days left to apply; turns to a warning (icon + colour) in the last 7 days. --}}
@php($soon = $left <= 7)
<span {{ $attributes->class(['days-chip', 'is-soon' => $soon]) }} data-days-left="{{ $left }}">
    <i class="ph {{ $soon ? 'ph-warning-circle' : 'ph-clock' }}" aria-hidden="true"></i>
    {{ $left === 0 ? 'Tutup hari ini' : $left.' hari lagi' }}
</span>
