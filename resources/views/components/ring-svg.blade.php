@props(['variant'])
@php
    // Ring badge drawn over the photo (the photo file is untouched). The text sits on a path along the bottom
    // of the circle, reading left to right; the band and text colours keep 4.5:1 contrast. See App\Support\AvatarRing.
    $r = \App\Support\AvatarRing::VARIANTS[$variant];
    $id = 'rg-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(8));
@endphp
<svg {{ $attributes->class('ring-svg') }} viewBox="0 0 100 100" aria-hidden="true" focusable="false" data-ring="{{ $variant }}">
    <defs>
        {{-- Colour at full strength under the label, fading to 0 along the band; the group rotation carries the gradient with it. Solid side and label sit on the left. --}}
        <linearGradient id="{{ $id }}-g" gradientUnits="userSpaceOnUse" x1="8" y1="50" x2="94" y2="50"><stop offset="0" stop-color="{{ $r['to'] }}" stop-opacity="1"/><stop offset=".45" stop-color="{{ $r['from'] }}" stop-opacity=".75"/><stop offset="1" stop-color="{{ $r['from'] }}" stop-opacity="0"/></linearGradient>
        <path id="{{ $id }}-t" d="M 5.83 33.93 A 47 47 0 1 0 94.17 33.93"/>
    </defs>
    <g transform="rotate(36 50 50)">
        <circle cx="50" cy="50" r="45" fill="none" stroke="{{ $r['from'] }}" stroke-opacity=".12" stroke-width="8"/>
        <path d="M 9.12 35.12 A 43.5 43.5 0 1 0 90.88 35.12" fill="none" stroke="url(#{{ $id }}-g)" stroke-width="13" stroke-linecap="round"/>
        <circle cx="50" cy="50" r="36.5" fill="none" stroke="{{ $r['from'] }}" stroke-opacity=".35" stroke-width="1"/>
        <text fill="{{ $r['ink'] }}" font-size="10.5" font-weight="900" letter-spacing=".84" font-family="Barlow, 'Barlow Condensed', system-ui, sans-serif"><textPath href="#{{ $id }}-t" startOffset="38%" text-anchor="middle">{{ $r['text'] }}</textPath></text>
    </g>
</svg>
