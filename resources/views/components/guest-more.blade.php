{{-- Shown to guests under a capped list: the rest needs an account. --}}
@props(['text' => 'Daftar gratis atau masuk untuk membuka semua data dan halaman berikutnya.'])
<div class="guest-more" role="note">
    <span class="guest-more-ic" aria-hidden="true"><i class="ph ph-lock-key"></i></span>
    <div>
        <b>Masuk untuk melihat selengkapnya</b>
        <p>{{ $text }}</p>
    </div>
    <div class="guest-more-act">
        <button type="button" class="btn btn-accent" @click="$store.auth.show({ tab: 'masuk' })">Masuk</button>
        <button type="button" class="btn btn-line" @click="$store.auth.show({ tab: 'daftar' })">Daftar gratis</button>
    </div>
</div>
