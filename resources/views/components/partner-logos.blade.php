{{--
    Strip "Dipercaya para ahli" under the hero. Admin-managed (Logo Mitra). Hidden when no logo is visible.
    Nine or more logos scroll slowly (CSS marquee, paused on hover/focus, still with reduced motion); fewer stay put.
    In dark mode every logo shows its colour version through a CSS silver grayscale filter (the dark upload is unused there).
--}}
@php($logos = \App\Models\PartnerLogo::shown()->get())
@if ($logos->isNotEmpty())
    @php($marquee = $logos->count() >= 9)
    <section class="wrap trust" aria-labelledby="trust-h">
        <x-cms key="home.trust.title" tag="h2" class="trust-title" id="trust-h">Dipercaya para ahli</x-cms>
        <div class="{{ $marquee ? 'trust-marquee' : 'trust-row' }}">
            @foreach ($marquee ? [0, 1] : [0] as $pass)
                <ul class="trust-list" @if ($pass === 1) aria-hidden="true" @endif>
                    @foreach ($logos as $logo)
                        @php($ratio = $logo->ratio())
                        @php($link = $logo->safeUrl())
                        <li style="--i: {{ $loop->index }}">
                            @if ($link)<a href="{{ $link }}" target="_blank" rel="noopener noreferrer" class="pl" @if ($pass === 1) tabindex="-1" @endif>@else<span class="pl">@endif
                                <span class="{{ $logo->darkUrl() ? '' : 'pl-cap' }}">
                                    <img class="pl-light" src="{{ $logo->url() }}" alt="{{ $pass === 1 ? '' : $logo->name }}" width="{{ round(32 * $ratio) }}" height="32" loading="lazy" decoding="async">
                                    @if ($logo->darkUrl())<img class="pl-dark" src="{{ $logo->darkUrl() }}" alt="" width="{{ round(32 * $ratio) }}" height="32" loading="lazy" decoding="async">@endif
                                </span>
                            @if ($link)</a>@else</span>@endif
                        </li>
                    @endforeach
                </ul>
            @endforeach
        </div>
    </section>
@endif
