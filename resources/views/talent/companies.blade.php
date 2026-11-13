<x-layouts.app title="Perusahaan Saya · Kabelota">
@php
    $company = fn ($r) => $r->typeKey() === 'lamaran' ? $r->jobPosting?->company : $r->company;
    $source = ['rekrut' => 'Ajukan Rekrut', 'lamaran' => 'Lamaran'];
@endphp
<div class="wrap" style="max-width:1000px">
    <div class="page-h">
        <h1>Perusahaan saya</h1>
        <p>Perusahaan yang menerima Anda, dan proses lain yang sudah selesai. Semuanya tersimpan di sini sebagai catatan.</p>
    </div>
    <x-talent-tabs />

    <section class="tc-sec" aria-labelledby="tc-hired">
        <h2 id="tc-hired" class="tc-h"><i class="ph ph-handshake" aria-hidden="true"></i> Diterima @if ($hired->isNotEmpty())<span class="count">{{ $hired->count() }}</span>@endif</h2>
        @forelse ($hired as $r)
            @php($co = $company($r))
            <article class="hire-card">
                <div class="hire-who">
                    <div class="co-logo" aria-hidden="true">@if ($co?->logo_path)<img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($co->logo_path) }}" alt="">@else<i class="ph ph-buildings"></i>@endif</div>
                    <div>
                        <h3 class="hire-name">@if ($co?->isVerified())<a href="{{ route('companies.show', $co) }}">{{ $r->companyName() }}</a>@else{{ $r->companyName() }}@endif</h3>
                        <p class="demo-note">Diterima lewat {{ $source[$r->typeKey()] }}</p>
                    </div>
                    <span class="badge b-ok">Diambil</span>
                </div>
                <dl class="hire-meta">
                    <div><dt class="lbl">Posisi</dt><dd>{{ $r->job_offer_position ?: $r->title() }}</dd></div>
                    <div><dt class="lbl">Mulai kerja</dt><dd class="mono">{{ $r->job_offer_start_date?->translatedFormat('j M Y') ?? '-' }}</dd></div>
                    <div><dt class="lbl">Diambil</dt><dd class="mono">{{ $r->{$r::ANSWERED_AT}?->translatedFormat('j M Y') ?? '-' }}</dd></div>
                    @if ($r->typeKey() === 'lamaran' && $r->jobPosting?->tender)<div><dt class="lbl">Tender Proyek</dt><dd>{{ $r->jobPosting->tender->title }}</dd></div>@endif
                </dl>
                @feature('hire_to_experience')
                    @php($why = \App\Support\HireExperience::blockedReason($r))
                    <div class="xp-row">
                        @if ($r->experience_added_at)
                            <button class="btn btn-line xp-btn" type="button" disabled><i class="ph ph-check-circle" aria-hidden="true"></i> Sudah ditambahkan</button>
                            <span class="demo-note">Ada di {{ \App\Support\HireExperience::sectionLabel($talent->isAlumni()) }} profil Anda. <a class="textlink" href="{{ route('profile.edit', ['langkah' => 3]) }}">Ubah di profil</a></span>
                        @elseif ($why)
                            <button class="btn btn-line xp-btn" type="button" disabled aria-describedby="xp-why-{{ $r->typeKey() }}-{{ $r->id }}"><i class="ph ph-plus-circle" aria-hidden="true"></i> Tambahkan ke pengalaman</button>
                            <span class="demo-note" id="xp-why-{{ $r->typeKey() }}-{{ $r->id }}">{{ $why }}</span>
                        @else
                            <form method="post" action="{{ route('talent.companies.experience', [$r->typeKey(), $r->id]) }}" x-data="{ busy: false }" @submit="busy = true">@csrf
                                <button class="btn btn-accent xp-btn" type="submit" :disabled="busy" aria-describedby="xp-note-{{ $r->typeKey() }}-{{ $r->id }}"><i class="ph ph-plus-circle" aria-hidden="true"></i> Tambahkan ke pengalaman</button>
                            </form>
                            <span class="demo-note" id="xp-note-{{ $r->typeKey() }}-{{ $r->id }}">Masuk ke {{ \App\Support\HireExperience::sectionLabel($talent->isAlumni()) }} di profil Anda, sekali saja.</span>
                        @endif
                    </div>
                @endfeature
            </article>
        @empty
            <div class="empty empty-rich" style="margin-top:12px">
                <i class="ph ph-buildings" aria-hidden="true"></i>
                <b>Belum ada perusahaan yang menerima Anda</b>
                <p>Saat Anda menekan Ambil pada tawaran kerja, perusahaannya tercatat di sini bersama posisi dan tanggal mulai kerja.</p>
                <div class="empty-actions"><a class="btn btn-accent" href="{{ route('jobs.index') }}">Cari lowongan</a></div>
            </div>
        @endforelse
    </section>

    <section class="tc-sec" aria-labelledby="tc-history">
        <h2 id="tc-history" class="tc-h"><i class="ph ph-clock-counter-clockwise" aria-hidden="true"></i> Riwayat proses @if ($history->isNotEmpty())<span class="count">{{ $history->count() }}</span>@endif</h2>
        @if ($history->isEmpty())
            <p class="empty" style="margin-top:12px">Belum ada riwayat proses. Tawaran dan lamaran yang ditolak, ditutup, atau kedaluwarsa akan tercatat di sini.</p>
        @else
            <ul class="past-list">
                @foreach ($history as $r)
                    @php($quote = $r->closed_note ?: ($r->typeKey() === 'lamaran' ? $r->company_note : $r->response_note))
                    <li>
                        <div class="past-main">
                            <b>{{ $r->companyName() }}</b>
                            <span class="demo-note">{{ $r->job_offer_position ?: $r->title() }} · {{ $source[$r->typeKey()] }} · {{ $r->updated_at->translatedFormat('j M Y') }}</span>
                            <span class="past-why">{{ $r->talentHistoryNote() }}@if ($quote && $r->status !== 'ditutup') <q>{{ $quote }}</q>@endif</span>
                        </div>
                        <span class="badge {{ $r->badgeClass() }}">{{ $r->statusLabel() }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
</x-layouts.app>
