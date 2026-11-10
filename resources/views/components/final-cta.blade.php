<section class="wrap" id="daftar" aria-label="Mulai">
    <div class="final">
        <div class="co chamfer">
            <span class="lbl" style="color:#8E8E95">Untuk perusahaan</span>
            <x-cms key="home.final.co.title" tag="h3">Butuh tenaga ahli untuk tender berikutnya?</x-cms>
            <x-cms key="home.final.co.desc" tag="p">Pasang lowongan atau langsung cari talenta yang memenuhi syarat.</x-cms>
            <a class="btn btn-accent" href="{{ route('companies') }}">Pasang Lowongan</a>
        </div>
        <div class="ta chamfer">
            <span class="lbl" style="color:#3D3000">Untuk alumni dan mahasiswa</span>
            <x-cms key="home.final.ta.title" tag="h3">Biar perusahaan yang menemukan Anda.</x-cms>
            <x-cms key="home.final.ta.desc" tag="p">Isi profil dan SKK sekali, lalu terima tawaran dari proyek di Sulawesi Tengah.</x-cms>
            <button type="button" class="btn btn-ink" @click="$store.auth.show({ tab: 'daftar', role: 'talenta' })">Daftar Gratis</button>
        </div>
    </div>
</section>
