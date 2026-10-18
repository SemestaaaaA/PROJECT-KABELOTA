@php
    // Only a bundle on sale: a stale or crafted old('quantity') must not break the total below.
    $sizes = array_column($bundles, 'quantity');
    $selected = in_array((int) old('quantity'), $sizes, true) ? (int) old('quantity') : ($sizes[0] ?? 5);
    $rupiah = fn (int $n) => \App\Support\JobPrices::rupiah($n);
@endphp
<x-layouts.app title="Kredit Lowongan · Kabelota">
<div class="wrap" style="max-width:1000px">
    <div class="page-h" style="display:flex;justify-content:space-between;align-items:end;gap:16px;flex-wrap:wrap">
        <div><h1>Kredit lowongan</h1><p>Bayar di muka untuk beberapa lowongan sekaligus, lebih hemat dari pasang satu per satu.</p></div>
        <x-post-job-button class="btn btn-accent" />
    </div>
    <x-company-tabs />

    <div class="credit-grid">
        <section class="formcard credit-balance" aria-labelledby="c-balance">
            <h2 id="c-balance" class="lbl">Saldo kredit</h2>
            <p class="bento-num">{{ $company->job_credits }}</p>
            <p class="demo-note">1 kredit = 1 lowongan Reguler atau Magang dengan masa tayang dasar. Lowongan tetap dicek admin sebelum tayang.</p>
        </section>

        <form method="post" action="{{ route('company.credits.store') }}" enctype="multipart/form-data" class="formcard stack" style="gap:16px" novalidate
            x-data="{ qty: {{ $selected }}, bundles: @js(collect($bundles)->keyBy('quantity')), rupiah(n) { return 'Rp' + Number(n).toLocaleString('id-ID') } }">
            @csrf
            <span class="fld-legend">Beli bundel</span>
            @foreach ($bundles as $b)
                <label class="pkg" :class="qty === {{ $b['quantity'] }} && 'on'">
                    <input type="radio" name="quantity" value="{{ $b['quantity'] }}" x-model.number="qty" @checked($selected === $b['quantity'])>
                    <span><b>{{ $b['quantity'] }} kredit lowongan</b>
                        <small>{{ $b['discount'] ? 'Hemat '.$b['discount'].'% dari '.$b['quantity'].' x '.$rupiah($b['unit']) : $b['quantity'].' x '.$rupiah($b['unit']) }}</small></span>
                    <span class="mono amt">{{ $rupiah($b['price']) }}@if ($b['discount'])<small><s>{{ $rupiah($b['quantity'] * $b['unit']) }}</s></small>@endif</span>
                </label>
            @endforeach
            @error('quantity')<span class="err">{{ $message }}</span>@enderror

            <div class="bank">
                <span class="lbl">Transfer ke</span>
                <b>{{ config('kabelota.bank.name') }} <span class="mono">{{ config('kabelota.bank.number') }}</span></b>
                <span>a.n. {{ config('kabelota.bank.holder') }}</span>
                <span class="lbl" style="margin-top:8px">Jumlah</span>
                <b class="mono" style="font-size:24px" x-text="rupiah(bundles[qty].price)">{{ $rupiah(collect($bundles)->firstWhere('quantity', $selected)['price'] ?? 0) }}</b>
            </div>
            <x-file-drop name="payment_proof" id="c-proof" label="Bukti transfer" accept="image/jpeg,image/png,application/pdf"
                placeholder="Pilih foto atau PDF bukti transfer" hint="JPG, PNG, atau PDF, maksimal 2 MB" />
            <button type="submit" class="btn btn-accent" style="justify-self:start">Kirim untuk Verifikasi</button>
        </form>
    </div>

    <h2 style="margin:32px 0 12px;font-size:20px">Riwayat pembelian</h2>
    @forelse ($purchases as $p)
        <article class="inbox-card">
            <div class="inbox-head">
                <div class="co-logo" aria-hidden="true"><i class="ph ph-ticket"></i></div>
                <div>
                    <h3 style="font-size:17px">{{ $p->quantity }} kredit · {{ $rupiah($p->price) }}</h3>
                    <p class="demo-note">Dikirim {{ $p->created_at->translatedFormat('j M Y') }}@if ($p->approved_at) · disetujui {{ $p->approved_at->translatedFormat('j M Y') }}@endif</p>
                </div>
                <span @class(['badge', 'b-ok' => $p->status === 'disetujui', 'b-contract' => $p->status === 'menunggu', 'b-bad' => $p->status === 'ditolak'])>{{ $p->status === 'ditolak' ? 'Pembayaran ditolak' : $p->statusLabel() }}</span>
            </div>
            @if ($p->status !== 'ditolak')
                <div class="inbox-actions">
                    <a class="btn btn-line btn-sm" href="{{ route('company.credits.invoice', $p) }}" download><i class="ph ph-file-pdf" aria-hidden="true"></i> Unduh invoice</a>
                </div>
            @endif
        </article>
    @empty
        <div class="empty">Belum ada pembelian kredit.</div>
    @endforelse
</div>
</x-layouts.app>
