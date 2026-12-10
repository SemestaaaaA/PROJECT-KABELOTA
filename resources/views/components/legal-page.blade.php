@props(['title', 'updated'])
<x-layouts.app :title="$title.' · Kabelota'">
<div class="wrap" style="max-width:820px">
    <div class="page-h">
        <h1>{{ $title }}</h1>
        <p>Berlaku sejak {{ $updated }}.</p>
    </div>
    <div class="legal">{{ $slot }}</div>
</div>
</x-layouts.app>
