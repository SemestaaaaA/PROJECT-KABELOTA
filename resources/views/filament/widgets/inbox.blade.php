<div>
    <x-kb.dialog id="inbox-dialog" title="Pesan masuk" label="Pesan" icon="heroicon-o-envelope" :count="$unread">
        @if ($items->isEmpty())
            <div class="kb-empty"><x-filament::icon icon="heroicon-o-inbox" class="h-8 w-8" /><b>Belum ada pesan</b><span>Pesan dari halaman Kontak akan muncul di sini.</span></div>
        @else
            <ul class="kb-list">
                @foreach ($items as $m)
                    <li @class(['kb-list-item', 'is-unread' => ! $m->read_at]) wire:key="msg-{{ $m->id }}">
                        @unless ($m->read_at)
                            <span class="kb-dot" role="img" aria-label="Belum dibaca"></span>
                        @endunless
                        <div class="min-w-0 flex-1">
                            <p @class(['text-sm', 'font-semibold' => ! $m->read_at])><a href="{{ $m->open_url }}" class="hover:underline">{{ $m->name }}</a></p>
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ $m->topic }} · <span class="kb-mono">{{ $m->created_at->diffForHumans() }}</span></p>
                            <p class="text-sm text-gray-500 dark:text-gray-400">{{ \Illuminate\Support\Str::limit($m->message, 70) }}</p>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
        <x-slot name="footer">
            <x-filament::link :href="$url" size="sm" icon="heroicon-o-arrow-right" icon-position="after">Buka semua pesan</x-filament::link>
        </x-slot>
    </x-kb.dialog>
</div>
