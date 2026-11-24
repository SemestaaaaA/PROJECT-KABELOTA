@php($rupiah = fn (int $n) => \App\Support\JobPrices::rupiah($n))
<x-layouts.app title="Tayang Profil · Kabelota">
<div class="wrap" style="max-width:1000px">
    <div class="page-h">
        <h1>Tayang profil</h1>
        <p>Profil gratis tetap tampil seperti biasa. Saat tayang, profil Anda muncul paling atas di pencarian talenta dengan lencana Tayang.</p>
    </div>
    <x-talent-tabs />

    @error('listing')<div class="skk-notice is-bad" role="alert"><i class="ph ph-warning-circle" aria-hidden="true"></i><div><b>Belum bisa tayang</b><p>{{ $message }}</p></div></div>@enderror

    @error('listing_buy')<div class="skk-notice is-bad" role="alert"><i class="ph ph-warning-circle" aria-hidden="true"></i><div><b>Pembelian belum bisa dikirim</b><p>{{ $message }}</p></div></div>@enderror

    <div class="credit-grid">
        <section class="formcard stack" style="gap:14px" aria-labelledby="l-balance">
            <h2 id="l-balance" class="lbl">Kredit tayang</h2>
            <p @class(['bento-num', 'is-zero' => $talent->listing_credits < 1])>{{ $talent->listing_credits }}</p>
            <p class="demo-note">1 kredit = tayang {{ $days }} hari. Kredit tidak kedaluwarsa.</p>

            @if ($active)
                <div class="listing-live" aria-live="polite">
                    <span class="badge b-listed" style="justify-self:start"><i class="ph ph-megaphone-simple" aria-hidden="true"></i> Sedang tayang</span>
                    <p class="bento-num">{{ $active->daysLeft() }} hari lagi</p>
                    <p class="demo-note">Berakhir {{ $active->ends_at->translatedFormat('j F Y, H.i') }}. Kami kirim pengingat lewat email di hari ke-{{ \App\Support\PaidListing::remindDay() }}.</p>
                </div>
            @elseif ($blocker)
                <div class="skk-notice is-wait"><i class="ph ph-info" aria-hidden="true"></i>
                    <div><p>{{ $blocker }}</p>
                        @if (! $talent->hasVerifiedOrNoSkk())<p><a class="textlink" href="{{ route('profile.edit', ['langkah' => 3]) }}">Buka langkah SKK</a></p>@endif
                    </div>
                </div>
            @else
                <form method="post" action="{{ route('talent.listing.activate') }}">
                    @csrf
                    <button type="submit" class="btn btn-accent"><i class="ph ph-rocket-launch" aria-hidden="true"></i> Tayangkan sekarang</button>
                    <p class="demo-note" style="margin-top:6px">{{ \App\Support\FreeMode::active() ? 'Gratis selama masa coba, kredit Anda tidak terpakai.' : 'Memakai 1 kredit.' }} Profil tayang sampai {{ now()->addDays($days)->translatedFormat('j F Y') }}.</p>
                </form>
            @endif
        </section>

        @if ($selling)
        <form method="post" action="{{ route('talent.listing.buy') }}" enctype="multipart/form-data" class="formcard stack" style="gap:16px" novalidate>
            @csrf
            <span class="fld-legend">Beli paket tayang</span>
            <div class="pkg on">
                <span><b>{{ $credits }} kredit tayang</b><small>{{ $credits }} x tayang {{ $days }} hari</small></span>
                <span class="mono amt">{{ $rupiah($price) }}</span>
            </div>
            <ul class="listing-steps">
                <li><i class="ph ph-arrow-fat-up" aria-hidden="true"></i> Paling atas di urutan bawaan pencarian talenta, tetap mengikuti filter perusahaan.</li>
                <li><i class="ph ph-megaphone-simple" aria-hidden="true"></i> Lencana Tayang di kartu dan halaman profil Anda.</li>
                <li><i class="ph ph-shield-check" aria-hidden="true"></i> Kontak dan dokumen tetap privat, sama seperti profil gratis.</li>
            </ul>
            <x-payment-info>
                <span class="lbl" style="margin-top:8px">Jumlah</span>
                <b class="mono" style="font-size:24px">{{ $rupiah($price) }}</b>
            </x-payment-info>
            <x-file-drop name="payment_proof" id="l-proof" label="Bukti transfer" accept="image/jpeg,image/png,application/pdf"
                placeholder="Pilih foto atau PDF bukti transfer" hint="JPG, PNG, atau PDF, maksimal 2 MB" />
            <button type="submit" class="btn btn-ink" style="justify-self:start">Kirim untuk Verifikasi</button>
        </form>
        @else
        <section class="formcard stack" style="gap:12px" aria-labelledby="l-closed">
            <h2 id="l-closed" class="lbl">Beli paket tayang</h2>
            <div class="skk-notice is-wait"><i class="ph ph-info" aria-hidden="true"></i><div><p>Penjualan paket tayang sedang ditutup sementara. Kredit yang sudah Anda beli tetap bisa dipakai, dan pembelian yang menunggu tetap dicek admin.</p></div></div>
        </section>
        @endif
    </div>

    <h2 style="margin:32px 0 12px;font-size:20px">Riwayat pembelian</h2>
    @forelse ($purchases as $p)
        <article class="inbox-card">
            <div class="inbox-head">
                <div class="co-logo" aria-hidden="true"><i class="ph ph-megaphone-simple"></i></div>
                <div>
                    <h3 style="font-size:17px">{{ $p->quantity }} kredit tayang · {{ $rupiah($p->price) }}</h3>
                    <p class="demo-note">Dikirim {{ $p->created_at->translatedFormat('j M Y') }}@if ($p->approved_at) · disetujui {{ $p->approved_at->translatedFormat('j M Y') }}@endif</p>
                    @if ($p->status === 'ditolak' && $p->reject_reason)<p class="demo-note">Alasan: {{ $p->reject_reason }}</p>@endif
                </div>
                <span @class(['badge', 'b-ok' => $p->status === 'disetujui', 'b-contract' => $p->status === 'menunggu', 'b-bad' => $p->status === 'ditolak'])>{{ $p->status === 'ditolak' ? 'Pembayaran ditolak' : $p->statusLabel() }}</span>
            </div>
            @if ($p->status !== 'ditolak')
                <div class="inbox-actions">
                    <a class="btn btn-line btn-sm" href="{{ route('talent.listing.invoice', $p) }}" download><i class="ph ph-file-pdf" aria-hidden="true"></i> Unduh invoice</a>
                </div>
            @endif
        </article>
    @empty
        <div class="empty">Belum ada pembelian paket tayang.</div>
    @endforelse

    @if ($history->isNotEmpty())
        <h2 style="margin:32px 0 12px;font-size:20px">Riwayat tayang</h2>
        <ul class="kb-plain stack" style="gap:8px;list-style:none;padding:0">
            @foreach ($history as $l)
                <li class="inbox-card" style="margin-top:0">
                    <span><b class="mono">{{ $l->starts_at->translatedFormat('j M Y') }} sampai {{ $l->ends_at->translatedFormat('j M Y') }}</b>
                        @if ($l->ends_at->isFuture())<span class="badge b-listed" style="margin-inline-start:8px">Tayang</span>@else<span class="badge" style="margin-inline-start:8px">Selesai</span>@endif</span>
                </li>
            @endforeach
        </ul>
    @endif
</div>
</x-layouts.app>
