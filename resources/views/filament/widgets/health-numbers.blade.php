<x-filament-widgets::widget>
    <x-filament::section heading="Penting dilihat" description="Angka kesehatan platform. Perbandingan hanya muncul kalau periode sebelumnya punya data.">
        <dl class="kb-facts">
            @foreach ($metrics as $m)
                <div class="kb-fact">
                    <dt>{{ $m['label'] }}</dt>
                    <dd class="kb-num">
                        @if ($m['url'])<a href="{{ $m['url'] }}">{{ number_format($m['value'], 0, ',', '.') }}</a>@else{{ number_format($m['value'], 0, ',', '.') }}@endif
                    </dd>
                    <dd class="kb-fact-note">{{ $m['note'] }}</dd>
                </div>
            @endforeach
        </dl>
    </x-filament::section>
</x-filament-widgets::widget>
