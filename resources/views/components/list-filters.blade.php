@props(['id', 'label', 'filtered' => false])
{{-- GET filter form for list pages. On phones it folds behind a "Filter dan urutan" button (open while a filter is active);
     the collapsed class is rendered on the server too, so nothing jumps when Alpine starts. --}}
<div class="lf-box" x-data="{ open: @js((bool) $filtered) }">
    <button type="button" class="btn btn-line lf-toggle" @click="open = ! open" aria-controls="{{ $id }}" aria-expanded="{{ $filtered ? 'true' : 'false' }}" :aria-expanded="open.toString()">
        <i class="ph ph-sliders-horizontal" aria-hidden="true"></i> Filter dan urutan @if ($filtered)<span class="count">aktif</span>@endif
        <i class="ph ph-caret-down lf-caret" aria-hidden="true" :class="{ 'is-open': open }"></i>
    </button>
    <form id="{{ $id }}" {{ $attributes->class(['list-filters', 'is-collapsed' => ! $filtered]) }} :class="{ 'is-collapsed': ! open }" method="get" role="search" aria-label="{{ $label }}">
        {{ $slot }}
    </form>
</div>
