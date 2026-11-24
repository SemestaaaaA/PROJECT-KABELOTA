<x-layouts.app title="Dashboard Perusahaan · Kabelota">
@php
    $todo = $d->todo();
    $tenderTodo = $d->tenderTodo();
    $todoTotal = $todo['total'] + count($tenderTodo);
    $offers = $d->jobOffers();
    $jobs = $d->jobs();
    $profile = $d->profile();
@endphp
<div class="wrap" style="max-width:1000px">
    <div class="page-h" style="display:flex;justify-content:space-between;align-items:end;gap:16px;flex-wrap:wrap">
        <div><h1>{{ $company->name }}</h1><p>Ringkasan rekrutmen Anda hari ini.</p></div>
        <x-post-job-button class="btn btn-accent" />
    </div>
    <x-company-tabs />

    <div class="bento">
        <section class="bento-card wide" aria-labelledby="b-todo">
            <div class="bento-head"><h2 id="b-todo" class="lbl">Perlu tindakan</h2>@if ($todoTotal)<span class="count">{{ $todoTotal }}</span>@endif</div>
            @if ($todo['items'] || $tenderTodo)
                <ul class="todo-list">
                    @foreach ($tenderTodo as $group)<x-tender-todo :group="$group" />@endforeach
                    @foreach ($todo['items'] as $item)
                        <li><a href="{{ $item['url'] }}"><i class="ph {{ $item['icon'] }}" aria-hidden="true"></i><span>{{ $item['text'] }}</span><i class="ph ph-caret-right" aria-hidden="true"></i></a></li>
                    @endforeach
                </ul>
                @if ($todo['total'] > count($todo['items']))<p class="demo-note">+{{ $todo['total'] - count($todo['items']) }} lainnya di halaman pelamar dan tawaran.</p>@endif
            @else
                <div class="bento-empty"><i class="ph ph-check-circle" aria-hidden="true"></i><b>Semua beres</b><span>Tidak ada pelamar atau tawaran yang menunggu Anda.</span></div>
            @endif
        </section>

        <section class="bento-card" aria-labelledby="b-offers">
            <div class="bento-head"><i class="ph ph-handshake bento-ic" aria-hidden="true"></i><h2 id="b-offers" class="lbl">Tawaran kerja</h2></div>
            <p class="bento-num">{{ $offers['pending'] }}</p>
            <p class="demo-note">{{ $offers['pending'] ? 'menunggu jawaban talenta'.($offers['nearest'] ? ', batas terdekat '.$offers['nearest']->translatedFormat('j M') : '') : 'tidak ada yang menunggu jawaban' }}</p>
            <p class="bento-foot"><i class="ph ph-user-check" aria-hidden="true"></i> <a class="textlink" href="{{ route('company.hired') }}">{{ $offers['taken'] }} diambil talenta</a></p>
        </section>

        <section class="bento-card" aria-labelledby="b-jobs">
            <div class="bento-head"><i class="ph ph-briefcase bento-ic" aria-hidden="true"></i><h2 id="b-jobs" class="lbl">Lowongan aktif</h2></div>
            <p class="bento-num">{{ $jobs['live'] }}</p>
            <p class="demo-note">{{ $jobs['applicants'] }} pelamar dan {{ number_format($jobs['views'], 0, ',', '.') }} kali dilihat di lowongan yang tayang</p>
            @if ($jobs['closingSoon'])<p class="bento-foot"><i class="ph ph-calendar" aria-hidden="true"></i> {{ \Illuminate\Support\Str::limit($jobs['closingSoon']->title, 32) }} tutup {{ $jobs['closingSoon']->closes_at->translatedFormat('j M') }}</p>@endif
            <a class="textlink" href="{{ route('company.jobs') }}">Lihat lowongan</a>
        </section>

        <section class="bento-card" aria-labelledby="b-contacts">
            <div class="bento-head"><i class="ph ph-address-book bento-ic" aria-hidden="true"></i><h2 id="b-contacts" class="lbl">Kontak terbuka</h2></div>
            <p class="bento-num">{{ $d->openContacts() }}</p>
            <p class="demo-note">talenta yang nomor HP dan emailnya bisa Anda lihat</p>
            <a class="textlink" href="{{ route('company.offers') }}">Lihat tawaran terkirim</a>
        </section>

        @feature('job_bundle')
        <section class="bento-card" aria-labelledby="b-credits">
            <div class="bento-head"><i class="ph ph-coins bento-ic" aria-hidden="true"></i><h2 id="b-credits" class="lbl">Kredit lowongan</h2></div>
            <p class="bento-num">{{ $company->job_credits }}</p>
            <p class="demo-note">{{ $company->job_credits ? 'bisa dipakai untuk lowongan Reguler atau Magang tanpa bukti transfer' : 'beli bundel 5 atau 10 kredit dengan harga lebih hemat' }}</p>
            @if (auth()->user()->isCompanyOwner())
            <a class="textlink" href="{{ route('company.credits') }}">{{ $company->job_credits ? 'Lihat kredit' : 'Beli kredit' }}</a>
            @endif
        </section>
        @endfeature

        <section @class(['bento-card', 'alert' => ! $profile['verified']]) aria-labelledby="b-profile">
            <h2 id="b-profile" class="lbl">Profil perusahaan</h2>
            <p><span @class(['badge', 'b-ok' => $profile['verified'], 'b-bad' => $company->status === 'ditolak', 'b-offer' => $company->status === 'menunggu'])>{{ $profile['label'] }}</span></p>
            @feature('profile_completeness')
            <div class="meter-bar" role="img" aria-label="Kelengkapan profil {{ $profile['percent'] }} persen"><span style="width:{{ $profile['percent'] }}%"></span></div>
            <p class="demo-note">{{ $profile['percent'] }}% lengkap{{ $profile['missing'] ? '. Belum ada: '.implode(', ', $profile['missing']) : '' }}</p>
            @endfeature
            @if (auth()->user()->isCompanyOwner())
            <a class="textlink" href="{{ route('company.profile') }}">{{ $profile['percent'] < 100 || ! $profile['verified'] ? 'Lengkapi profil' : 'Lihat profil' }}</a>
            @endif
        </section>
    </div>
    <p class="demo-note" style="margin-top:20px"><i class="ph ph-chats-circle" aria-hidden="true"></i> Puas memakai Kabelota? <a class="textlink" href="{{ route('testimonials.write') }}">Tulis testimoni</a></p>
</div>
</x-layouts.app>
