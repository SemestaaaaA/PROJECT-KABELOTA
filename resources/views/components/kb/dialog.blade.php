@props(['id', 'title', 'icon', 'count' => 0, 'label'])
{{-- Header button plus an accessible dialog: focus is trapped inside and returns to the button on close, Esc and the backdrop close it. --}}
<div x-data="{ open: false }" x-on:keydown.escape.window="open = false" {{ $attributes->class('kb-quick-item') }}>
    <button type="button" class="kb-quick" x-on:click="open = true" aria-haspopup="dialog" x-bind:aria-expanded="open.toString()"
        aria-label="{{ $title }}{{ $count ? ', '.$count.' belum dibaca' : '' }}">
        <x-filament::icon :icon="$icon" class="h-5 w-5" />
        <span class="kb-quick-label">{{ $label }}</span>
        @if ($count)
            <span class="kb-badge" aria-hidden="true">{{ $count > 99 ? '99+' : $count }}</span>
        @endif
    </button>

    <div x-show="open" x-cloak class="kb-dialog-root">
        <div class="kb-backdrop" x-on:click="open = false" x-show="open"
            x-transition:enter="kb-fade" x-transition:enter-start="kb-fade-from" x-transition:enter-end="kb-fade-to"
            x-transition:leave="kb-fade" x-transition:leave-start="kb-fade-to" x-transition:leave-end="kb-fade-from"></div>
        <div class="kb-dialog" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-title" x-trap.noscroll="open" x-show="open"
            x-transition:enter="kb-rise" x-transition:enter-start="kb-rise-from" x-transition:enter-end="kb-rise-to"
            x-transition:leave="kb-rise" x-transition:leave-start="kb-rise-to" x-transition:leave-end="kb-rise-from">
            <header class="kb-dialog-head">
                <h2 id="{{ $id }}-title">{{ $title }}@if ($count) <span class="kb-quiet-inline">{{ $count }} belum dibaca</span>@endif</h2>
                <button type="button" class="kb-close" x-on:click="open = false" aria-label="Tutup {{ $title }}">
                    <x-filament::icon icon="heroicon-m-x-mark" class="h-5 w-5" />
                </button>
            </header>
            <div class="kb-dialog-body">{{ $slot }}</div>
            @isset($footer)<footer class="kb-dialog-foot">{{ $footer }}</footer>@endisset
        </div>
    </div>
</div>
