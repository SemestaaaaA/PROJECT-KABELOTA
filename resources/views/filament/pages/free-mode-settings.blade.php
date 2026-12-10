@php($active = \App\Support\FreeMode::active())
<x-filament-panels::page>
    <p class="max-w-3xl text-sm text-gray-600 dark:text-gray-400">
        Untuk masa coba atau saat memperkenalkan Kabelota ke alumni. Selama menyala, yang biasanya dibayar jadi gratis: memasang lowongan tanpa bukti transfer, dan menayangkan profil tanpa kredit. Fitur di luar paket tetap tidak terbuka, dan admin tetap mengecek perusahaan, lowongan, dan SKK seperti biasa.
    </p>

    <x-filament::section :heading="$active ? 'Status: gratis (masa coba)' : 'Status: berbayar'" :description="$active && \App\Support\FreeMode::until() ? 'Berakhir otomatis setelah '.\App\Support\FreeMode::until()->translatedFormat('j F Y').'.' : ($active ? 'Menyala sampai Anda mematikannya.' : 'Pembayaran berjalan seperti biasa.')">
        <div class="grid gap-5 max-w-xl">
            <label class="flex items-start gap-3">
                <x-filament::input.checkbox wire:model.live="enabled" />
                <span>
                    <span class="text-sm font-semibold">Semua fitur berbayar gratis</span>
                    <span class="block text-xs text-gray-500 dark:text-gray-400">Matikan untuk kembali ke mode berbayar kapan saja.</span>
                </span>
            </label>

            @if ($enabled)
                <div class="grid gap-1">
                    <label for="fm-until" class="text-sm font-semibold">Berakhir otomatis pada (opsional)</label>
                    <x-filament::input.wrapper :valid="! $errors->has('until')" class="max-w-xs">
                        <x-filament::input id="fm-until" type="date" wire:model.live="until" :min="now()->toDateString()" />
                    </x-filament::input.wrapper>
                    @error('until')<p class="text-xs text-danger-600 dark:text-danger-400" role="alert">{{ $message }}</p>@enderror
                    <p class="text-xs text-gray-500 dark:text-gray-400">Kosongkan kalau mau mematikannya sendiri. Setelah tanggal ini lewat, situs kembali berbayar dengan sendirinya.</p>
                </div>
            @endif

            <ul class="list-disc ps-5 text-sm text-gray-600 dark:text-gray-400 space-y-1">
                <li>Banner "Gratis selama masa coba" tampil di semua halaman.</li>
                <li>Lowongan gratis tercatat dengan tanda <b>Gratis (masa coba)</b> di daftar lowongan dan invoice.</li>
                <li>Saat dimatikan, lowongan dan profil yang sudah tayang gratis tetap tayang sampai masa tayangnya habis.</li>
            </ul>

            <div class="flex flex-wrap items-center gap-3">
                {{ $this->saveAction }}
                @if (! $this->changed())<span class="text-xs text-gray-500 dark:text-gray-400">Belum ada perubahan.</span>@endif
            </div>
        </div>
    </x-filament::section>
    <x-filament-actions::modals />
</x-filament-panels::page>
