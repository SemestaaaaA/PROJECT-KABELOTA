{{-- "Verifikasi SKK" / "Tolak SKK" modal: the data and barcode/QR image to compare with the LPJK site. Admin only. --}}
@php($cert = $talent->certifications->first())
<div class="space-y-4 text-sm text-gray-700 dark:text-gray-200">
    @if ($cert)
        <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div><dt class="text-xs text-gray-500 dark:text-gray-400">Jabatan kerja</dt><dd class="font-medium text-gray-950 dark:text-white">{{ $cert->jabatan_kerja }}</dd></div>
            <div><dt class="text-xs text-gray-500 dark:text-gray-400">Jenjang</dt><dd class="font-medium text-gray-950 dark:text-white">{{ $cert->jenjang }} · {{ $cert->jenjangLabel() }}</dd></div>
            <div><dt class="text-xs text-gray-500 dark:text-gray-400">Berlaku sampai</dt><dd class="font-medium text-gray-950 dark:text-white">{{ $cert->expires_at->translatedFormat('j F Y') }}</dd></div>
            <div><dt class="text-xs text-gray-500 dark:text-gray-400">Nama di profil</dt><dd class="font-medium text-gray-950 dark:text-white">{{ $talent->name }}</dd></div>
        </dl>
        <div class="rounded-lg bg-gray-50 p-3 dark:bg-white/5">
            <p class="text-xs text-gray-500 dark:text-gray-400">Barcode SKK (bukti)</p>
            @if ($cert->hasBarcode())
                <div class="mt-3"><x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-top-right-on-square" tag="a" :href="config('kabelota.lpjk_url')" target="_blank" rel="noopener noreferrer">Buka situs LPJK</x-filament::button></div>
                <img src="{{ route('skk.barcode', $cert) }}" alt="Barcode SKK {{ $talent->name }}" class="mt-2 rounded bg-white" style="max-width:240px;max-height:240px;object-fit:contain">
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Pindai atau baca gambar ini, lalu cocokkan dengan data di situs LPJK. Gambar disimpan terenkripsi dan tetap ada setelah diverifikasi.</p>
            @else
                <p class="mt-1 text-gray-600 dark:text-gray-300">Barcode belum diunggah. SKK ini belum bisa diverifikasi sampai talenta mengunggahnya.</p>
            @endif
        </div>
        <p class="text-xs text-gray-500 dark:text-gray-400">Bandingkan barcode atau QR di atas dengan situs LPJK, lalu cocokkan nama, jabatan kerja, jenjang, dan masa berlaku dengan data di atas.</p>
    @else
        <p>Talenta ini belum mengisi SKK.</p>
    @endif
</div>
