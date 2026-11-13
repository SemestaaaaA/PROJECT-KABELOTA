@props(['only' => null])
<section class="wrap" id="daftar" aria-label="Mulai">
    <div @class(['final', 'final-one' => $only])>
        @if (! $only || $only === 'co')
        <div class="co chamfer">
            <span class="lbl" style="color:#8E8E95">Untuk perusahaan</span>
            <x-cms key="home.final.co.title" tag="h3">Butuh tenaga ahli untuk tender berikutnya?</x-cms>
            <x-cms key="home.final.co.desc" tag="p">Pasang lowongan atau langsung cari talenta yang memenuhi syarat.</x-cms>
            <a class="btn btn-accent" href="{{ route('companies') }}">Pasang Lowongan</a>
        </div>
        @endif
        @if (! $only || $only === 'ta')
        <div class="ta chamfer">
            <span class="lbl" style="color:#3D3000">Untuk alumni dan mahasiswa</span>
            <x-cms key="home.final.ta.title" tag="h3">Biar perusahaan yang menemukan Anda.</x-cms>
            <x-cms key="home.final.ta.desc" tag="p">Isi profil dan SKK sekali, lalu terima tawaran dari proyek di Sulawesi Tengah.</x-cms>
            @guest
                <button type="button" class="btn btn-ink" @click="$store.auth.show({ tab: 'daftar', role: 'talenta' })">Daftar Gratis</button>
            @else
                @if (auth()->user()->role === 'talenta')
                    <a class="btn btn-ink" href="{{ route('profile.edit') }}">Lengkapi Profil</a>
                @else
                    <a class="btn btn-ink" href="{{ route('talents.index') }}">Cari Talenta</a>
                @endif
            @endguest
        </div>
        @endif
    </div>
</section>
