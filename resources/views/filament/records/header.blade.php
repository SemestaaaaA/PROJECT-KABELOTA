<div class="kb-rec">
    <div class="kb-rec-id">
        @if (! empty($image))
            <img class="kb-rec-photo" src="{{ $image }}" alt="">
        @else
            <span class="kb-rec-photo kb-rec-initials" aria-hidden="true">{{ $initials ?? '' }}</span>
        @endif
        <div class="min-w-0">
            <h2 class="kb-rec-title">{{ $title }}</h2>
            @if (! empty($subtitle))
                <p class="kb-row-sub">@if (! empty($subtitleHref))<a href="{{ $subtitleHref }}" class="kb-rec-link">{{ $subtitle }}</a>@else{{ $subtitle }}@endif</p>
            @endif
            @if (! empty($badges))
                <div class="kb-rec-badges">
                    @foreach ($badges as [$label, $color])
                        <x-filament::badge :color="$color">{{ $label }}</x-filament::badge>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
    @if (! empty($facts))
        <dl class="kb-facts kb-facts-sm">
            @foreach ($facts as $fact)
                <div class="kb-fact">
                    <dt>{{ $fact[0] }}</dt>
                    <dd>@if (! empty($fact[2]))<a href="{{ $fact[2] }}" class="kb-rec-link">{{ $fact[1] }}</a>@else{{ $fact[1] }}@endif</dd>
                </div>
            @endforeach
        </dl>
    @endif
</div>
