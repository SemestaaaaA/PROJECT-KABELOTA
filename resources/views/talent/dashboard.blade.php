<x-layouts.app title="Dasbor Talenta · Kabelota">
<div class="wrap" style="max-width:1000px">
@if (! $talent)
    <div class="page-h">
        <h1>Dasbor</h1>
        <p>Tawaran, lamaran, dan status Anda akan tampil di sini.</p>
    </div>
    <x-talent-tabs />
    <div class="empty empty-rich" style="margin:24px 0 40px">
        <i class="ph ph-user-circle-plus" aria-hidden="true"></i>
        <b>Buat profil dulu</b>
        <p>Perusahaan menemukan Anda lewat profil. Isi data diri, pendidikan, dan pengalaman, lalu tawaran dan lamaran Anda muncul di dasbor ini.</p>
        <div class="empty-actions"><a class="btn btn-accent" href="{{ route('profile.edit') }}"><i class="ph ph-pencil-simple" aria-hidden="true"></i> Buat profil</a></div>
    </div>
@else
    @php
        $jobOffers = $d->jobOffers();
        $newOffers = $d->newOffers();
        $apps = $d->applications();
        $appLabels = ['baru' => 'Baru', 'ditinjau' => 'Ditinjau', 'tawaran_kerja' => 'Tawaran kerja', 'ditolak' => 'Ditolak'];
        // "Muh. Fadel Lamarauna, S.T." greets as "Muh. Fadel".
        $words = explode(' ', trim(\Illuminate\Support\Str::before($talent->name, ',')));
        $firstName = str_ends_with($words[0], '.') && isset($words[1]) ? $words[0].' '.$words[1] : $words[0];
    @endphp
    <div class="page-h page-h-split">
        <div class="tdash-id"><x-avatar-ring :talent="$talent" :size="64" /><div><h1>Halo, {{ $firstName }}</h1><p>Ringkasan tawaran dan lamaran Anda hari ini.</p></div></div>
        @if ($talent->is_visible)
            <a class="btn btn-line" href="{{ route('talents.show', $talent) }}"><i class="ph ph-eye" aria-hidden="true"></i> Lihat profil publik</a>
        @endif
    </div>
    <x-talent-tabs />

    @switch($d->skk())
        @case('rejected')
            <div class="skk-notice is-bad" role="alert"><i class="ph ph-warning-circle" aria-hidden="true"></i>
                <div><b>SKK ditolak, perbaiki</b><p>Alasan admin: {{ $talent->skk_review_note }}</p>
                    <p>Selama belum terverifikasi, SKK Anda tampil sebagai Belum diverifikasi dan tidak dihitung di filter jenjang. <a class="textlink" href="{{ route('profile.edit', ['langkah' => 3]) }}">Perbaiki data SKK</a></p></div></div>
            @break
        @case('nobarcode')
            <div class="skk-notice is-bad" role="status"><i class="ph ph-qr-code" aria-hidden="true"></i>
                <div><b>Unggah barcode SKK Anda</b><p>SKK Anda belum punya gambar barcode atau QR, jadi admin belum bisa memverifikasinya. Sementara itu SKK tampil sebagai Belum diverifikasi. <a class="textlink" href="{{ route('profile.edit', ['langkah' => 3]) }}">Unggah barcode SKK</a></p></div></div>
            @break
        @case('pending')
            <div class="skk-notice is-wait" role="status"><i class="ph ph-hourglass-medium" aria-hidden="true"></i>
                <div><b>SKK menunggu verifikasi admin</b><p>Admin mencocokkan barcode SKK Anda dengan situs LPJK. Sementara itu SKK tampil sebagai Belum diverifikasi.</p></div></div>
            @break
        @case('verified')
            <div class="skk-notice is-ok" role="status"><i class="ph ph-seal-check" aria-hidden="true"></i>
                <div><b>SKK terverifikasi</b><p>Barcode SKK Anda sudah dicocokkan admin dengan situs LPJK. Kalau data SKK diubah, admin akan mengecek ulang.</p></div></div>
            @break
    @endswitch

    <div class="bento tbento">
        <section @class(['bento-card', 'wide', 'alert' => $jobOffers['pending']]) aria-labelledby="t-joboffers">
            <div class="bento-head"><i class="ph ph-handshake bento-ic" aria-hidden="true"></i><h2 id="t-joboffers" class="lbl">Tawaran kerja menunggu jawaban</h2></div>
            @if ($jobOffers['pending'])
                <p class="bento-num">{{ $jobOffers['pending'] }}</p>
                <p class="tdeadline">
                    <i class="ph ph-hourglass-medium" aria-hidden="true"></i>
                    <span>Batas jawab terdekat <b>{{ $jobOffers['daysLeft'] ? $jobOffers['daysLeft'].' hari lagi' : 'hari ini' }}</b>, {{ $jobOffers['nearest']->translatedFormat('j M Y, H:i') }}</span>
                </p>
                <p class="demo-note">Ambil atau tolak sebelum batasnya. Tawaran yang tidak dijawab akan kedaluwarsa.</p>
                <div class="bento-actions"><a class="btn btn-accent" href="{{ $jobOffers['url'] }}"><i class="ph ph-arrow-right" aria-hidden="true"></i> Jawab tawaran kerja</a></div>
            @else
                <div class="bento-empty">
                    <i class="ph ph-check-circle" aria-hidden="true"></i>
                    <b>Belum ada tawaran kerja</b>
                    <span>Tawaran kerja final dari perusahaan muncul di sini, lengkap dengan batas waktu menjawabnya.</span>
                </div>
            @endif
        </section>

        <section class="bento-card" aria-labelledby="t-offers">
            <div class="bento-head"><i class="ph ph-tray bento-ic" aria-hidden="true"></i><h2 id="t-offers" class="lbl">Ajukan Rekrut baru</h2></div>
            @if ($newOffers['count'])
                <p class="bento-num">{{ $newOffers['count'] }}</p>
                <p class="demo-note">Terbaru: {{ $newOffers['latest']->company_name }}, {{ $newOffers['latest']->position }}</p>
            @else
                <p class="bento-num is-zero">0</p>
                <p class="demo-note">Belum ada Ajukan Rekrut baru. Profil yang lengkap lebih mudah ditemukan HRD.</p>
            @endif
            <a class="textlink tlink" href="{{ route('talent.offers') }}">Lihat tawaran masuk</a>
        </section>

        <section class="bento-card" aria-labelledby="t-avail">
            <div class="bento-head"><i class="ph ph-traffic-signal bento-ic" aria-hidden="true"></i><h2 id="t-avail" class="lbl">Ketersediaan</h2></div>
            <x-availability-switch :talent="$talent" id="avs-dash" />
        </section>

        <section class="bento-card tspan" aria-labelledby="t-apps">
            <div class="bento-head"><i class="ph ph-paper-plane-tilt bento-ic" aria-hidden="true"></i><h2 id="t-apps" class="lbl">Status lamaran</h2>@if ($apps['total'])<span class="count">{{ $apps['total'] }}</span>@endif</div>
            @if ($apps['total'])
                <dl class="tstat">
                    @foreach ($apps['counts'] as $status => $count)
                        <div @class(['is-zero' => ! $count])><dt>{{ $appLabels[$status] }}</dt><dd class="mono">{{ $count }}</dd></div>
                    @endforeach
                </dl>
                <a class="textlink tlink" href="{{ route('talent.applications') }}">Lihat lamaran saya</a>
            @else
                <p class="demo-note">Belum ada lamaran. Lamar lowongan yang cocok, statusnya bisa Anda pantau di sini.</p>
                <a class="textlink tlink" href="{{ route('jobs.index') }}">Cari lowongan</a>
            @endif
        </section>

        @feature('profile_completeness')
        @php($profile = $d->profile())
        <section @class(['bento-card', 'tspan', 'alert' => $profile['percent'] < 100]) aria-labelledby="t-profile">
            <div class="bento-head"><i class="ph ph-user-circle-check bento-ic" aria-hidden="true"></i><h2 id="t-profile" class="lbl">Kelengkapan profil</h2></div>
            <div class="meter-bar" role="img" aria-label="Kelengkapan profil {{ $profile['percent'] }} persen"><span style="width:{{ $profile['percent'] }}%"></span></div>
            <p class="demo-note"><b class="mono" style="color:var(--ink)">{{ $profile['percent'] }}%</b> lengkap{{ $profile['missing'] ? '. Belum ada: '.implode(', ', $profile['missing']) : '. Profil Anda siap dilihat perusahaan.' }}</p>
            <a class="textlink tlink" href="{{ route('profile.edit') }}">{{ $profile['percent'] < 100 ? 'Lengkapi profil' : 'Perbarui profil' }}</a>
        </section>
        @endfeature

        <section @class(['bento-card', 'tquick', 'tspan', 'tfull' => ! \App\Support\Package::has('profile_completeness')]) aria-labelledby="t-quick">
            <h2 id="t-quick" class="lbl">Akses cepat</h2>
            <div class="quick-links">
                <a href="{{ route('jobs.index') }}"><i class="ph ph-magnifying-glass" aria-hidden="true"></i> Cari lowongan</a>
                <a href="{{ route('profile.edit') }}"><i class="ph ph-pencil-simple" aria-hidden="true"></i> Lengkapi profil</a>
                <a href="{{ route('profile.edit', ['langkah' => 4]) }}"><i class="ph ph-traffic-signal" aria-hidden="true"></i> Ubah ketersediaan</a>
                <a href="{{ route('talent.companies') }}"><i class="ph ph-buildings" aria-hidden="true"></i> Perusahaan saya</a>
            </div>
        </section>
    </div>
    <p class="demo-note" style="margin-top:20px"><i class="ph ph-chats-circle" aria-hidden="true"></i> Puas memakai Kabelota? <a class="textlink" href="{{ route('testimonials.write') }}">Tulis testimoni</a></p>
@endif
</div>
</x-layouts.app>
