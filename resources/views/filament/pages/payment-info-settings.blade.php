@php
    $pending = $this->pending();
    $saved = \App\Support\PaymentInfo::all();
    $qrisPreview = $this->previewQris();
    $previewAccounts = collect([
        ['name' => trim($bank_name), 'number' => trim($bank_number), 'holder' => trim($bank_holder)],
        $showSecond ? ['name' => trim($bank2_name), 'number' => trim($bank2_number), 'holder' => trim($bank2_holder)] : null,
    ])->filter(fn ($a) => $a && $a['number'] !== '');
    $field = fn (string $name, string $label, string $hint = '', string $mode = 'text') => compact('name', 'label', 'hint', 'mode');
@endphp
<x-filament-panels::page>
    <p class="max-w-3xl text-sm text-gray-600 dark:text-gray-400">
        Rekening yang dilihat perusahaan dan talenta saat membayar, dan yang tercetak di invoice. Pembayaran tetap transfer manual: Kabelota tidak memproses atau mengecek pembayaran otomatis.
    </p>

    <div class="kb-pay">
        <div class="kb-pay-form">
            <x-filament::section heading="Rekening bank" description="Rekening utama untuk transfer.">
                <div class="kb-fields">
                    @foreach ([
                        $field('bank_name', 'Nama bank', 'Contoh: Bank Mandiri'),
                        $field('bank_number', 'Nomor rekening', 'Angka, boleh dengan spasi atau tanda hubung.', 'numeric'),
                        $field('bank_holder', 'Atas nama', 'Nama pemilik rekening persis seperti di buku tabungan.'),
                    ] as $f)
                        <div class="kb-field @if ($f['name'] === 'bank_holder') kb-field-wide @endif">
                            <label for="f-{{ $f['name'] }}" class="text-sm font-semibold">{{ $f['label'] }}</label>
                            <x-filament::input.wrapper :valid="! $errors->has($f['name'])">
                                <x-filament::input id="f-{{ $f['name'] }}" type="text" :inputmode="$f['mode']" autocomplete="off" wire:model.live.debounce.300ms="{{ $f['name'] }}" :aria-describedby="'h-'.$f['name']" />
                            </x-filament::input.wrapper>
                            @error($f['name'])<p class="text-xs text-danger-600 dark:text-danger-400" role="alert">{{ $message }}</p>@enderror
                            <p id="h-{{ $f['name'] }}" class="text-xs text-gray-500 dark:text-gray-400">{{ $f['hint'] }}</p>
                        </div>
                    @endforeach
                </div>
            </x-filament::section>

            <x-filament::section heading="Rekening kedua" description="Opsional. Berguna bila pembayar sering memakai bank yang berbeda.">
                @if ($showSecond)
                    <div class="kb-fields">
                        @foreach ([
                            $field('bank2_name', 'Nama bank'),
                            $field('bank2_number', 'Nomor rekening', '', 'numeric'),
                            $field('bank2_holder', 'Atas nama'),
                        ] as $f)
                            <div class="kb-field @if ($f['name'] === 'bank2_holder') kb-field-wide @endif">
                                <label for="f-{{ $f['name'] }}" class="text-sm font-semibold">{{ $f['label'] }}</label>
                                <x-filament::input.wrapper :valid="! $errors->has($f['name'])">
                                    <x-filament::input id="f-{{ $f['name'] }}" type="text" :inputmode="$f['mode']" autocomplete="off" wire:model.live.debounce.300ms="{{ $f['name'] }}" />
                                </x-filament::input.wrapper>
                                @error($f['name'])<p class="text-xs text-danger-600 dark:text-danger-400" role="alert">{{ $message }}</p>@enderror
                            </div>
                        @endforeach
                    </div>
                    <p class="mt-3"><x-filament::button color="gray" size="sm" wire:click="$set('showSecond', false)">Hapus rekening kedua</x-filament::button></p>
                @else
                    <p class="kb-calm">Belum ada rekening kedua. Pembayar hanya melihat rekening utama.</p>
                    <p class="mt-3"><x-filament::button color="gray" size="sm" wire:click="$set('showSecond', true)">Tambah rekening kedua</x-filament::button></p>
                @endif
            </x-filament::section>

            <x-filament::section heading="QRIS statis" description="Gambar QRIS dari penyedia pembayaran Anda. Pembayar memindainya lalu mengisi jumlah sendiri. PNG, JPG, atau WebP, maksimal 2 MB.">
                <div class="kb-qris-admin">
                    @if ($qrisPreview)
                        <img class="kb-qris-thumb" src="{{ $qrisPreview }}" alt="Pratinjau QRIS">
                    @else
                        <p class="kb-calm">{{ $removeQris ? 'QRIS akan dihapus saat disimpan.' : 'Belum ada gambar QRIS. Pembayar hanya melihat rekening bank.' }}</p>
                    @endif
                    <div class="kb-qris-act">
                        <label class="kb-quick" for="f-qris" wire:loading.class="opacity-60" wire:target="qrisUpload">
                            <x-filament::icon icon="heroicon-o-arrow-up-tray" class="h-4 w-4" />
                            <span wire:loading.remove wire:target="qrisUpload">{{ $saved['qris'] || $qrisUpload ? 'Ganti gambar' : 'Pilih gambar' }}</span>
                            <span wire:loading wire:target="qrisUpload">Mengunggah...</span>
                        </label>
                        <input id="f-qris" type="file" class="sr-only" accept="image/png,image/jpeg,image/webp" wire:model="qrisUpload">
                        @if ($qrisUpload)
                            <x-filament::button color="gray" size="sm" wire:click="clearUpload">Batal ganti</x-filament::button>
                        @elseif ($saved['qris'] && ! $removeQris)
                            <x-filament::button color="gray" size="sm" wire:click="markRemoveQris">Hapus QRIS</x-filament::button>
                        @elseif ($removeQris)
                            <x-filament::button color="gray" size="sm" wire:click="keepQris">Batal hapus</x-filament::button>
                        @endif
                    </div>
                    @error('qrisUpload')<p class="text-sm text-danger-600 dark:text-danger-400" role="alert">{{ $message }}</p>@enderror
                    <p class="text-xs text-gray-500 dark:text-gray-400">Gambar diproses ulang saat disimpan: data tersembunyi seperti lokasi foto dibuang.</p>
                </div>
            </x-filament::section>

            <x-filament::section heading="Catatan pembayaran" description="Satu atau dua kalimat yang tampil di bawah rekening dan di invoice.">
                <div class="kb-field">
                    <label for="f-note" class="text-sm font-semibold">Catatan</label>
                    <x-filament::input.wrapper :valid="! $errors->has('note')">
                        <x-filament::input id="f-note" type="text" maxlength="240" wire:model.live.debounce.300ms="note" />
                    </x-filament::input.wrapper>
                    @error('note')<p class="text-xs text-danger-600 dark:text-danger-400" role="alert">{{ $message }}</p>@enderror
                    <p class="text-xs text-gray-500 dark:text-gray-400">Contoh: Tulis kode invoice di berita transfer. {{ mb_strlen($note) }}/240</p>
                </div>
            </x-filament::section>
        </div>

        <aside class="kb-pay-preview" aria-labelledby="pv-h">
            <x-filament::section>
                <x-slot name="heading"><span id="pv-h">Tampilan untuk pembayar</span></x-slot>
                <x-slot name="description">Pratinjau dari isian saat ini, termasuk yang belum disimpan.</x-slot>
                @if ($previewAccounts->isEmpty() && ! $qrisPreview)
                    <p class="kb-calm"><x-filament::icon icon="heroicon-o-exclamation-circle" class="h-5 w-5" />
                        <span><b>Rekening belum diatur.</b> Pembayar akan melihat "Rekening belum diatur, hubungi admin" dan tautan WhatsApp admin. Isi nomor rekening atau unggah QRIS.</span></p>
                @else
                    <div class="kb-preview-box">
                        @if ($previewAccounts->isNotEmpty())
                            <p class="kb-eyebrow">Transfer ke</p>
                            @foreach ($previewAccounts as $i => $a)
                                <div class="kb-preview-acc" x-data="{ copied: false }" wire:key="pv-{{ $i }}">
                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold">{{ $a['name'] ?: 'Nama bank belum diisi' }}</p>
                                        <p class="kb-mono kb-preview-num">{{ $a['number'] }}</p>
                                        @if ($a['holder'])<p class="text-sm">a.n. {{ $a['holder'] }}</p>@endif
                                    </div>
                                    <button type="button" class="kb-quick" aria-label="Salin nomor rekening {{ $a['name'] }}"
                                        @click="navigator.clipboard.writeText(@js(preg_replace('/\D+/', '', $a['number']))).then(() => { copied = true; setTimeout(() => copied = false, 2000) }).catch(() => {})">
                                        <x-filament::icon icon="heroicon-o-clipboard-document" class="h-4 w-4" /><span x-text="copied ? 'Tersalin' : 'Salin nomor'">Salin nomor</span>
                                    </button>
                                </div>
                            @endforeach
                        @endif
                        @if ($qrisPreview)
                            <p class="kb-eyebrow" style="margin-top:.75rem">Atau bayar dengan QRIS</p>
                            <img class="kb-qris-thumb" src="{{ $qrisPreview }}" alt="Pratinjau QRIS untuk pembayar">
                        @endif
                        @if (trim($note) !== '')<p class="kb-quiet">{{ $note }}</p>@endif
                    </div>
                @endif
            </x-filament::section>
        </aside>
    </div>

    <div class="kb-savebar" role="status" aria-live="polite">
        @if ($pending)
            <p class="text-sm font-semibold">Belum disimpan: {{ implode(', ', $pending) }}</p>
            <div class="flex flex-wrap gap-2">{{ $this->saveAction }}</div>
        @else
            <p class="text-sm text-gray-600 dark:text-gray-400">Semua sudah tersimpan. Ubah isian untuk menyimpan.</p>
            @if (\App\Support\PaymentInfo::previous())<div class="flex flex-wrap gap-2">{{ $this->restoreAction }}</div>@endif
        @endif
    </div>
    <x-filament-actions::modals />
</x-filament-panels::page>
