<x-layouts.app title="Untuk Talenta · Kabelota" description="Alumni dan mahasiswa Teknik Sipil UNTAD: buat profil gratis, ditemukan perusahaan konstruksi Sulawesi Tengah, dan pilih sendiri tawaran kerja Anda.">
<div class="wrap">
    <div class="co-hero">
        <div>
            <x-cms key="talents.hero.title" tag="h1">Profil Anda dicari perusahaan konstruksi Sulawesi Tengah.</x-cms>
            <x-cms key="talents.hero.lead" tag="p" class="lead" style="margin-top:16px">Buat profil sekali, tampilkan SKK dan pengalaman Anda, lalu biarkan perusahaan yang datang. Gratis untuk alumni dan mahasiswa.</x-cms>
            <div class="row" style="display:flex;gap:10px;margin-top:22px;flex-wrap:wrap">
                @auth
                    <a class="btn btn-accent" href="{{ route('profile.edit') }}">Lengkapi Profil</a>
                @else
                    <button type="button" class="btn btn-accent" @click="$store.auth.show({ tab: 'daftar', role: 'talenta' })">Daftar Gratis</button>
                @endauth
                <a class="btn btn-ink" href="{{ route('jobs.index') }}">Lihat Lowongan</a>
            </div>
        </div>
        <div class="ph chamfer" role="img" aria-label="{{ config('kabelota.photos.talent.alt') }}" style="background-image:url({{ config('kabelota.photos.talent.src') }})"></div>
    </div>

    <div class="co-points">
        <div><i class="ph ph-gift ph-icon" aria-hidden="true"></i><span><x-cms key="talents.points.1.title" tag="b">Profil dan melamar gratis</x-cms><x-cms key="talents.points.1.desc" tag="span">Profil, melamar lowongan, dan menerima tawaran tidak dipungut biaya.</x-cms></span></div>
        <div><i class="ph ph-lock-key ph-icon" aria-hidden="true"></i><span><x-cms key="talents.points.2.title" tag="b">Kontak di tangan Anda</x-cms><x-cms key="talents.points.2.desc" tag="span">Nomor HP dan email hanya terbuka untuk perusahaan yang tawarannya Anda tanggapi dengan Tertarik.</x-cms></span></div>
        @feature('profile_completeness')
        <div><i class="ph ph-seal-check ph-icon" aria-hidden="true"></i><span><x-cms key="talents.points.3.title" tag="b">Pengingat SKK</x-cms><x-cms key="talents.points.3.desc" tag="span">Kami mengirim email sebelum sertifikat SKK Anda habis masa berlakunya.</x-cms></span></div>
        @else
        {{-- Without SKK reminders: a true point instead (the CMS is not in this package either). --}}
        <div><i class="ph ph-seal-check ph-icon" aria-hidden="true"></i><span><b>SKK tampil di profil</b><span>Jabatan kerja dan jenjang SKK Anda terlihat oleh perusahaan yang mencari tenaga ahli.</span></span></div>
        @endfeature
        <div><i class="ph ph-handshake ph-icon" aria-hidden="true"></i><span><x-cms key="talents.points.4.title" tag="b">Anda yang memilih</x-cms><x-cms key="talents.points.4.desc" tag="span">Tawaran kerja final Anda jawab sendiri. Setelah Anda mengambil satu, proses lain ditutup dengan rapi.</x-cms></span></div>
    </div>
</div>

@php($talentFlow = [
    ['ph-user-circle-plus', 'Buat profil', 'Isi jenjang SKK, pengalaman proyek, dan unggah CV dalam empat langkah.'],
    ['ph-magnifying-glass', 'Ditemukan atau melamar', 'Perusahaan mencari Anda, atau Anda melamar lowongan yang cocok.'],
    ['ph-hand-heart', 'Tertarik', 'Tanggapi tawaran dengan Tertarik. Kontak Anda terbuka untuk perusahaan itu saja.'],
    ['ph-handshake', 'Ambil tawaran kerja', 'Pilih satu tawaran kerja final. Proses dengan perusahaan lain ditutup otomatis.'],
])
<div class="band"><section class="wrap flow-h flow-left" aria-labelledby="talent-flow-h" x-data x-init="if ('IntersectionObserver' in window) { $el.dataset.draw = ''; new IntersectionObserver((e, o) => { if (e[0].isIntersecting) { $el.classList.add('is-seen'); o.disconnect() } }, { threshold: .2 }).observe($el.querySelector('.flow')) }">
    <x-cms key="talents.flow.title" tag="h2" class="h2" id="talent-flow-h">Cara kerjanya</x-cms>
    <ol class="flow" style="--n: 4">
        @foreach ($talentFlow as $i => [$icon, $title, $text])
            <li style="--i: {{ $i }}">
                <div class="ic"><i class="ph {{ $icon }}" aria-hidden="true"></i></div>
                <span class="step">Langkah {{ $i + 1 }}</span>
                <b>{{ $title }}</b>
                <p>{{ $text }}</p>
                @unless ($loop->last)
                    <svg class="wire wire-h" viewBox="0 0 200 48" preserveAspectRatio="none" aria-hidden="true"><path d="M0 40 C 60 40, 70 8, 100 8 S 150 40, 200 8" fill="none" stroke="currentColor" stroke-width="1.5" vector-effect="non-scaling-stroke"/></svg>
                    <svg class="wire wire-v" viewBox="0 0 2 100" preserveAspectRatio="none" aria-hidden="true"><path d="M1 0 V100" fill="none" stroke="currentColor" stroke-width="2" vector-effect="non-scaling-stroke"/></svg>
                @endunless
            </li>
        @endforeach
    </ol>
</section></div>
<x-final-cta only="ta" />
</x-layouts.app>
