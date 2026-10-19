@props(['talent', 'size' => 48])
@php
    // Round talent photo (or initials) with the optional ring badge (Talent::showsRing). Guests never get the
    // photo, so they never get the ring either.
    $member = auth()->check();
    $ring = $member ? \App\Support\AvatarRing::for($talent) : null;
    $photo = $member ? $talent->photoUrl() : null;
@endphp
<span {{ $attributes->class(['avr', 'has-ring' => $ring]) }} style="--avr:{{ (int) $size }}px" @if ($ring) role="img" aria-label="{{ $ring['label'] }}" @else aria-hidden="true" @endif>
    <span class="av">@if ($photo)<img src="{{ $photo }}" alt="" loading="lazy" width="{{ (int) $size }}" height="{{ (int) $size }}">@else{{ $talent->initials() }}@endif</span>
    @if ($ring)<x-ring-svg :variant="$talent->ringVariant()" />@endif
</span>
