{{-- Placeholder for a listing a guest may not see: a shortened title only, no company, location or package detail. --}}
@props(['title', 'kind' => 'lowongan'])
<article class="job guest-locked" data-guest-locked>
    <div class="body">
        <span class="lbl"><i class="ph ph-lock-simple" aria-hidden="true"></i> {{ $kind === 'tender' ? 'Tender Proyek' : 'Lowongan' }}</span>
        <h3><button type="button" class="card-link" @click="$store.auth.show({ tab: 'masuk', reason: @js($kind === 'tender' ? 'Masuk untuk melihat semua Tender Proyek.' : 'Masuk untuk melihat semua lowongan.') })">{{ \Illuminate\Support\Str::limit($title, 22) }}<span class="sr-only">, masuk untuk melihat detailnya</span></button></h3>
        <div class="guest-locked-lines" aria-hidden="true"><span></span><span></span></div>
    </div>
    <div class="foot"><span>Detail untuk pengguna terdaftar</span><span class="btn btn-sm btn-line" aria-hidden="true">Masuk</span></div>
</article>
