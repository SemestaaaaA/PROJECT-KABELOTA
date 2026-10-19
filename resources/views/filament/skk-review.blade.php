{{-- "Verifikasi SKK" / "Tolak SKK" modal: the data to check on the LPJK site. Admin only; the number is decrypted here. --}}
@php($cert = $talent->certifications->first())
<div class="space-y-4 text-sm text-gray-700 dark:text-gray-200">
    @if ($cert)
        <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div><dt class="text-xs text-gray-500 dark:text-gray-400">Jabatan kerja</dt><dd class="font-medium text-gray-950 dark:text-white">{{ $cert->jabatan_kerja }}</dd></div>
            <div><dt class="text-xs text-gray-500 dark:text-gray-400">Jenjang</dt><dd class="font-medium text-gray-950 dark:text-white">{{ $cert->jenjang }} · {{ $cert->jenjangLabel() }}</dd></div>
            <div><dt class="text-xs text-gray-500 dark:text-gray-400">Berlaku sampai</dt><dd class="font-medium text-gray-950 dark:text-white">{{ $cert->expires_at->translatedFormat('j F Y') }}</dd></div>
            <div><dt class="text-xs text-gray-500 dark:text-gray-400">Nama di profil</dt><dd class="font-medium text-gray-950 dark:text-white">{{ $talent->name }}</dd></div>
        </dl>
        <div class="rounded-lg bg-gray-50 p-3 dark:bg-white/5" x-data="{ copied: false }">
            <p class="text-xs text-gray-500 dark:text-gray-400">Nomor registrasi SKK</p>
            @if (filled($cert->registration_number))
                <p class="mt-1 font-mono text-base font-semibold text-gray-950 dark:text-white" style="word-break:break-all">{{ $cert->registration_number }}</p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <x-filament::button size="sm" color="gray" icon="heroicon-o-clipboard-document" type="button"
                        x-on:click="navigator.clipboard.writeText(@js($cert->registration_number)).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                        <span x-text="copied ? 'Tersalin' : 'Salin nomor'">Salin nomor</span>
                    </x-filament::button>
                    <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-top-right-on-square" tag="a"
                        :href="config('kabelota.lpjk_url')" target="_blank" rel="noopener noreferrer">
                        Buka situs LPJK
                    </x-filament::button>
                </div>
            @else
                <p class="mt-1 text-gray-600 dark:text-gray-300">Belum ada nomor registrasi. Tolak dan minta talenta melengkapinya.</p>
            @endif
        </div>
        <div class="rounded-lg bg-gray-50 p-3 dark:bg-white/5">
            <p class="text-xs text-gray-500 dark:text-gray-400">Barcode SKK (bukti)</p>
            @if ($cert->hasBarcode())
                <img src="{{ route('skk.barcode', $cert) }}" alt="Barcode SKK {{ $talent->name }}" class="mt-2 rounded bg-white" style="max-width:240px;max-height:240px;object-fit:contain">
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Pindai untuk mencocokkan dengan nomor registrasi. Gambar disimpan terenkripsi dan tetap ada setelah diverifikasi.</p>
            @else
                <p class="mt-1 text-gray-600 dark:text-gray-300">Talenta belum mengunggah gambar barcode. Tidak wajib, cukup cek nomor registrasi.</p>
            @endif
        </div>
        <p class="text-xs text-gray-500 dark:text-gray-400">Cari nomor di situs LPJK, lalu cocokkan nama, jabatan kerja, jenjang, dan masa berlaku dengan data di atas. Nomor ini tidak pernah ditampilkan ke perusahaan.</p>
    @else
        <p>Talenta ini belum mengisi SKK.</p>
    @endif
</div>
