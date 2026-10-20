{{--
    Where to pay: bank account(s) with copy buttons, the QRIS image (tap to enlarge) and the admin's note. The slot
    holds what is specific to the page (usually the amount). Nothing configured: an honest message with the admin contact.
--}}
@php
    $accounts = \App\Support\PaymentInfo::accounts();
    $qris = \App\Support\PaymentInfo::qrisUrl();
    $note = \App\Support\PaymentInfo::note();
@endphp
<div {{ $attributes->merge(['class' => 'bank']) }}>
    @if ($accounts === [] && ! $qris)
        <span class="lbl">Transfer ke</span>
        <b>Rekening belum diatur, hubungi admin</b>
        <span>Pembayaran belum bisa dilakukan lewat halaman ini. <a class="textlink" href="{{ config('kabelota.contact.whatsapp_url') }}" target="_blank" rel="noopener">Hubungi admin lewat WhatsApp</a> atau <a class="textlink" href="{{ route('contact') }}">kirim pesan</a>.</span>
    @else
        @if ($accounts !== [])
            <span class="lbl">Transfer ke</span>
            @foreach ($accounts as $i => $a)
                <div class="bank-acc" x-data="{ copied: false }" @if ($i > 0) style="margin-top:6px" @endif>
                    <div class="bank-acc-main">
                        <b>{{ $a['name'] }}</b>
                        <span class="bank-num mono">{{ $a['number'] }}</span>
                        @if ($a['holder'])<span>a.n. {{ $a['holder'] }}</span>@endif
                    </div>
                    <button type="button" class="bank-copy" aria-label="Salin nomor rekening {{ $a['name'] }}"
                        @click="navigator.clipboard.writeText(@js(preg_replace('/\D+/', '', $a['number']))).then(() => { copied = true; setTimeout(() => copied = false, 2000) }).catch(() => {})">
                        <i class="ph ph-copy" aria-hidden="true"></i><span x-text="copied ? 'Tersalin' : 'Salin nomor'">Salin nomor</span>
                    </button>
                    <span class="sr-only" role="status" aria-live="polite" x-text="copied ? 'Nomor rekening tersalin' : ''"></span>
                </div>
            @endforeach
        @endif
        @if ($qris)
            <div class="bank-qris" x-data="{ open: false }" @keydown.escape.window="open = false" @style(['margin-top:8px' => $accounts !== []])>
                <span class="lbl">Atau bayar dengan QRIS</span>
                <button type="button" class="bank-qris-btn" @click="open = true" aria-haspopup="dialog">
                    <img src="{{ $qris }}" alt="Kode QRIS Kabelota. Ketuk untuk memperbesar." width="160" height="160" loading="lazy">
                </button>
                <div class="bank-zoom" x-show="open" x-cloak x-transition.opacity.duration.200ms role="dialog" aria-modal="true" aria-label="Kode QRIS diperbesar" @click.self="open = false">
                    <div class="bank-zoom-card">
                        <img src="{{ $qris }}" alt="Kode QRIS Kabelota, ukuran besar">
                        <div class="bank-zoom-act">
                            <a class="btn btn-line" href="{{ $qris }}" download="qris-kabelota.webp">Simpan gambar</a>
                            <button type="button" class="btn btn-ink" @click="open = false">Tutup</button>
                        </div>
                    </div>
                </div>
            </div>
        @endif
        @if ($note)<p class="bank-note">{{ $note }}</p>@endif
    @endif
    {{ $slot }}
</div>
