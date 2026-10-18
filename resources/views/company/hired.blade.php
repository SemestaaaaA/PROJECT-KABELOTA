<x-layouts.app title="Talenta Direkrut · Kabelota">
<div class="wrap" style="max-width:1000px">
    <div class="page-h">
        <h1>Talenta direkrut</h1>
        <p>Talenta yang mengambil tawaran kerja Anda, dari Ajukan Rekrut maupun lamaran. Nomor HP dan email terbuka karena mereka sudah menerima.</p>
    </div>
    <x-company-tabs />

    @if ($hires->isNotEmpty() || $filtered)
        <x-list-filters id="hf-form" class="lf-hired" action="{{ route('company.hired') }}" label="Saring talenta direkrut" :filtered="$filtered">
            <div class="fld lf-q"><label for="hf-q">Cari</label>
                <div class="box-icon"><i class="ph ph-magnifying-glass" aria-hidden="true"></i><input class="box" type="search" id="hf-q" name="q" value="{{ $filters['q'] }}" maxlength="100" placeholder="Nama talenta atau posisi"></div></div>
            <div class="fld"><label for="hf-src">Sumber</label>
                <select class="box" id="hf-src" name="sumber">
                    <option value="">Semua sumber</option>
                    @foreach (\App\Http\Controllers\CompanyDashboardController::HIRED_SOURCES as $value => $label)
                        <option value="{{ $value }}" @selected($filters['sumber'] === $value)>{{ $label }}</option>
                    @endforeach
                </select></div>
            <div class="fld"><label for="hf-sort">Urutkan</label>
                <select class="box" id="hf-sort" name="urut">
                    <option value="diambil" @selected($sort === 'diambil')>Tanggal diambil</option>
                    <option value="nama" @selected($sort === 'nama')>Nama talenta</option>
                </select></div>
            <div class="fld"><label for="hf-dir">Arah</label>
                <select class="box" id="hf-dir" name="arah">
                    <option value="desc" @selected($dir === 'desc')>Turun</option>
                    <option value="asc" @selected($dir === 'asc')>Naik</option>
                </select></div>
            <div class="lf-actions">
                <button class="btn btn-ink" type="submit"><i class="ph ph-funnel" aria-hidden="true"></i> Terapkan</button>
                @if ($filtered || $sort !== 'diambil' || $dir !== 'desc')<a class="btn btn-line" href="{{ route('company.hired') }}">Hapus filter</a>@endif
            </div>
        </x-list-filters>
        <p class="lf-count demo-note" role="status">{{ $hires->total() }} talenta{{ $filtered ? ' cocok dengan filter' : '' }}</p>
    @endif

    @if ($hires->isEmpty() && $filtered)
        <div class="empty empty-rich" style="margin-top:16px">
            <i class="ph ph-funnel-x" aria-hidden="true"></i>
            <b>Tidak ada talenta yang cocok</b>
            <p>Coba kata kunci lain atau pilih semua sumber.</p>
            <div class="empty-actions"><a class="btn btn-line" href="{{ route('company.hired') }}">Hapus filter</a></div>
        </div>
    @elseif ($hires->isEmpty())
        <div class="empty empty-rich" style="margin:24px 0 40px">
            <i class="ph ph-user-check" aria-hidden="true"></i>
            <b>Belum ada talenta yang direkrut</b>
            <p>Kirim tawaran kerja final ke talenta yang tertarik atau pelamar yang sudah ditinjau. Setelah talenta menekan Ambil, namanya muncul di sini bersama kontaknya.</p>
            <div class="empty-actions">
                <a class="btn btn-accent" href="{{ route('talents.index') }}">Cari talenta</a>
                <a class="btn btn-line" href="{{ route('company.offers') }}">Tawaran terkirim</a>
            </div>
        </div>
    @else
        <ul class="hire-list">
            @foreach ($hires as $hire)
                @php($t = $hire->talent)
                <li class="hire-card">
                    <div class="hire-who">
                        <span class="hire-av" aria-hidden="true">@if ($t->photoUrl())<img src="{{ $t->photoUrl() }}" alt="">@else{{ $t->initials() }}@endif</span>
                        <div>
                            <h2 class="hire-name">@if ($t->is_visible)<a href="{{ route('talents.show', $t) }}">{{ $t->name }}</a>@else{{ $t->name }}@endif</h2>
                            <p class="demo-note">
                                <span class="badge b-plain"><i class="ph {{ $t->isAlumni() ? 'ph-graduation-cap' : 'ph-student' }}" aria-hidden="true"></i> {{ $t->isAlumni() ? 'Alumni' : 'Mahasiswa' }}</span>
                                {{ $t->headline }}@unless ($t->is_visible) · Profil disembunyikan @endunless
                            </p>
                        </div>
                        <span @class(['badge', 'b-offer' => $hire->typeKey() === 'rekrut', 'b-plain' => $hire->typeKey() === 'lamaran'])>{{ \App\Http\Controllers\CompanyDashboardController::HIRED_SOURCES[$hire->typeKey()] }}</span>
                    </div>
                    <dl class="hire-meta">
                        <div><dt class="lbl">Posisi</dt><dd>{{ $hire->job_offer_position }}</dd></div>
                        <div><dt class="lbl">Mulai kerja</dt><dd class="mono">{{ $hire->job_offer_start_date?->translatedFormat('j M Y') ?? '-' }}</dd></div>
                        <div><dt class="lbl">Diambil</dt><dd class="mono">{{ $hire->{$hire::ANSWERED_AT}?->translatedFormat('j M Y') ?? '-' }}</dd></div>
                        @if ($hire->typeKey() === 'lamaran' && $hire->jobPosting->tender)
                            <div><dt class="lbl">Tender Proyek</dt><dd><a class="textlink" href="{{ route('company.tenders.show', $hire->jobPosting->tender) }}">{{ $hire->jobPosting->tender->title }}</a></dd></div>
                        @elseif ($hire->typeKey() === 'lamaran')<div><dt class="lbl">Lowongan</dt><dd>{{ $hire->jobPosting->title }}</dd></div>@endif
                    </dl>
                    <div class="contact-reveal hire-contact">
                        <a href="tel:{{ $t->phone }}" class="mono"><i class="ph ph-phone" aria-hidden="true"></i> {{ $t->phone }}</a>
                        <a href="mailto:{{ $t->email }}" class="mono"><i class="ph ph-envelope-simple" aria-hidden="true"></i> {{ $t->email }}</a>
                    </div>
                </li>
            @endforeach
        </ul>
        {{ $hires->links('pagination::kabelota') }}
    @endif
</div>
</x-layouts.app>
