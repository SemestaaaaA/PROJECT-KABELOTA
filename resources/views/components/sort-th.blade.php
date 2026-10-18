@props(['key', 'label', 'sort', 'dir', 'first' => 'asc'])
{{-- Sortable column header: the link toggles the direction of the active column, others start at $first. --}}
@php
    $active = $sort === $key;
    $next = $active ? ($dir === 'asc' ? 'desc' : 'asc') : $first;
    $icon = $active ? ($dir === 'asc' ? 'ph-caret-up' : 'ph-caret-down') : 'ph-caret-up-down';
@endphp
<th {{ $attributes->class(['th-sort', 'is-active' => $active]) }} @if ($active) aria-sort="{{ $dir === 'asc' ? 'ascending' : 'descending' }}" @endif>
    <a href="{{ request()->fullUrlWithQuery(['urut' => $key, 'arah' => $next, 'page' => null]) }}">{{ $label }}<i class="ph {{ $icon }}" aria-hidden="true"></i><span class="sr-only">, urutkan {{ $next === 'asc' ? 'naik' : 'turun' }}</span></a>
</th>
