@if (empty($items))
    <p class="kb-calm">{{ $empty }}</p>
@else
    <ul class="kb-rows">
        @foreach ($items as $item)
            <li>
                @if (! empty($item['href']))
                    <a href="{{ $item['href'] }}" class="kb-row">
                @else
                    <div class="kb-row">
                @endif
                    <span class="kb-row-main">
                        <span class="kb-row-title">{{ $item['title'] }}</span>
                        @if (! empty($item['sub']))<span class="kb-row-sub">{{ $item['sub'] }}</span>@endif
                    </span>
                    @if (! empty($item['badge']))<x-filament::badge :color="$item['badge'][1]">{{ $item['badge'][0] }}</x-filament::badge>@endif
                    @if (! empty($item['href']))<x-filament::icon icon="heroicon-m-chevron-right" class="kb-row-chev h-4 w-4" />@endif
                @if (! empty($item['href']))</a>@else</div>@endif
            </li>
        @endforeach
    </ul>
    @if (! empty($more))<p class="kb-quiet">{{ $more }}</p>@endif
@endif
