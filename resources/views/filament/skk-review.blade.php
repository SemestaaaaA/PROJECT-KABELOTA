{{-- "Verifikasi SKK" / "Tolak SKK" modal: every SKK row (up to five) with its barcode/QR image to compare with the LPJK site. Admin only. --}}
<div class="space-y-4 text-sm text-gray-700 dark:text-gray-200">
    @forelse ($talent->certifications as $cert)
        <div class="rounded-lg border border-gray-200 p-3 dark:border-white/10">
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">SKK {{ $loop->iteration }} dari {{ $loop->count }}</p>
            <dl class="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div><dt class="text-xs text-gray-500 dark:text-gray-400">Jabatan kerja</dt><dd class="font-medium text-gray-950 dark:text-white">{{ $cert->jabatan_kerja }}</dd></div>
                <div><dt class="text-xs text-gray-500 dark:text-gray-400">Jenjang</dt><dd class="font-medium text-gray-950 dark:text-white">{{ $cert->jenjang }} · {{ $cert->jenjangLabel() }}</dd></div>
                <div><dt class="text-xs text-gray-500 dark:text-gray-400">Berlaku sampai</dt><dd class="font-medium text-gray-950 dark:text-white">{{ $cert->expires_at->translatedFormat('j F Y') }}</dd></div>
                <div><dt class="text-xs text-gray-500 dark:text-gray-400">Nama di profil</dt><dd class="font-medium text-gray-950 dark:text-white">{{ $talent->name }}</dd></div>
            </dl>
            <div class="mt-3 rounded-lg bg-gray-50 p-3 dark:bg-white/5">
                <p class="text-xs text-gray-500 dark:text-gray-400">Barcode SKK (bukti)</p>
                @if ($cert->hasBarcode())
                    <img src="{{ route('skk.barcode', $cert) }}" alt="Barcode SKK {{ $loop->iteration }} {{ $talent->name }}" class="mt-2 rounded bg-white" style="max-width:240px;max-height:240px;object-fit:contain" loading="lazy">
                @else
                    <p class="mt-1 text-gray-600 dark:text-gray-300">Barcode belum diunggah. SKK ini belum bisa diverifikasi sampai talenta mengunggahnya.</p>
                @endif
            </div>
        </div>
    @empty
        <p>Talenta ini belum mengisi SKK.</p>
    @endforelse
    @if ($talent->certifications->isNotEmpty())
        <div><x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-top-right-on-square" tag="a" :href="config('kabelota.lpjk_url')" target="_blank" rel="noopener noreferrer">Buka situs LPJK</x-filament::button></div>
        <p class="text-xs text-gray-500 dark:text-gray-400">Pindai atau baca setiap gambar, lalu cocokkan nama, jabatan kerja, jenjang, dan masa berlaku dengan data di situs LPJK. Verifikasi berlaku untuk semua SKK di atas; tolak kalau salah satunya tidak cocok. Gambar disimpan terenkripsi.</p>
    @endif
</div>
