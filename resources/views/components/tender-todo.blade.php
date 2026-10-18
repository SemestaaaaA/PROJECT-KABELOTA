@props(['group'])
{{-- One Tender Proyek in "Perlu tindakan": a disclosure row (title + total badges) that opens the actions per position. --}}
@php($id = 'tt-'.$group['tender']->id)
<li class="todo-tender" x-data="{ open: false }" @keydown.escape="if (open) { open = false; $refs.btn.focus() }">
    <button type="button" class="todo-tender-btn" x-ref="btn" :aria-expanded="open.toString()" aria-expanded="false" aria-controls="{{ $id }}" @click="open = ! open">
        <i class="ph ph-stack" aria-hidden="true"></i>
        <span class="todo-tender-t">{{ $group['tender']->title }}</span>
        <span class="todo-tender-badges">
            @if ($group['new'])<span class="badge b-new">{{ $group['new'] }} pelamar baru</span>@endif
            @if ($group['pending'])<span class="badge b-offer">{{ $group['pending'] }} menunggu jawaban</span>@endif
            @if ($group['expired'])<span class="badge b-off">{{ $group['expired'] }} kedaluwarsa</span>@endif
        </span>
        <i class="ph ph-caret-down todo-tender-caret" :class="open && 'is-open'" aria-hidden="true"></i>
    </button>
    <ul class="todo-list todo-tender-panel" id="{{ $id }}" x-show="open" x-cloak>
        @foreach ($group['rows'] as $row)
            <li><a href="{{ $row['url'] }}"><i class="ph {{ $row['icon'] }}" aria-hidden="true"></i><span>{{ $row['text'] }}</span><i class="ph ph-caret-right" aria-hidden="true"></i></a></li>
        @endforeach
        <li><a href="{{ route('company.tenders.show', $group['tender']) }}"><i class="ph ph-arrow-square-out" aria-hidden="true"></i><span>Buka halaman tender</span><i class="ph ph-caret-right" aria-hidden="true"></i></a></li>
    </ul>
</li>
