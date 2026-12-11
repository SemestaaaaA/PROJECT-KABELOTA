<x-layouts.app title="Lowongan Saya · Kabelota">
<div class="wrap" style="max-width:1000px">
    <div class="page-h" style="display:flex;justify-content:space-between;align-items:end;gap:16px;flex-wrap:wrap">
        <div><h1>Lowongan saya</h1><p>Status pembayaran, masa tayang, dan pelamar tiap lowongan.</p></div>
        <x-post-job-button class="btn btn-accent" />
    </div>
    <x-company-tabs />

    @if (! $hasAny)
        <div class="empty" style="margin-top:20px">
            <b style="display:block;color:var(--ink);font-size:17px;margin-bottom:6px">Belum ada lowongan</b>
            @php($cheapest = collect(\App\Support\JobPrices::packages())->sortBy('price')->first())
            Pasang lowongan pertama Anda. Mulai {{ \App\Support\JobPrices::rupiah($cheapest['price']) }} untuk paket {{ $cheapest['label'] }}.
        </div>
    @else
        @php($statusLabels = array_merge(...array_values(\App\Http\Controllers\CompanyDashboardController::JOB_TABS)))
        <nav class="seg view-tabs" aria-label="Kelompok lowongan">
            @foreach ($tabs as $key => $t)
                <a href="{{ $t['url'] }}" @if ($tab === $key) aria-current="page" @endif>{{ $t['label'] }} <span class="count">{{ $t['count'] }}</span></a>
            @endforeach
        </nav>

        <x-list-filters id="jf-form" class="lf-jobs" action="{{ route('company.jobs') }}" label="Saring lowongan" :filtered="$filtered">
            @if ($tab !== 'aktif')<input type="hidden" name="tab" value="{{ $tab }}">@endif
            <div class="fld lf-q"><label for="jf-q">Cari judul</label>
                <div class="box-icon"><i class="ph ph-magnifying-glass" aria-hidden="true"></i><input class="box" type="search" id="jf-q" name="q" value="{{ $filters['q'] }}" maxlength="100" placeholder="mis. Pengawas lapangan"></div></div>
            <div class="fld"><label for="jf-status">Status</label>
                <select class="box" id="jf-status" name="status">
                    <option value="">Semua di tab ini</option>
                    @foreach (\App\Http\Controllers\CompanyDashboardController::JOB_TABS[$tab] as $value => $label)
                        <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                    @endforeach
                </select></div>
            <div class="fld"><label for="jf-paket">Paket</label>
                <select class="box" id="jf-paket" name="paket">
                    <option value="">Semua paket</option>
                    @foreach (\App\Support\JobPrices::packages() as $value => $pkg)
                        <option value="{{ $value }}" @selected($filters['paket'] === $value)>{{ $pkg['label'] }}</option>
                    @endforeach
                </select></div>
            <div class="fld"><label for="jf-urut">Urutkan</label>
                <select class="box" id="jf-urut" name="urut">
                    @foreach (\App\Http\Controllers\CompanyDashboardController::JOB_SORT_LABELS as $value => $label)
                        <option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>
                    @endforeach
                </select></div>
            <div class="fld"><label for="jf-arah">Arah</label>
                <select class="box" id="jf-arah" name="arah">
                    <option value="desc" @selected($dir === 'desc')>Turun</option>
                    <option value="asc" @selected($dir === 'asc')>Naik</option>
                </select></div>
            <div class="lf-actions">
                <button class="btn btn-ink" type="submit"><i class="ph ph-funnel" aria-hidden="true"></i> Terapkan</button>
                @if ($filtered)<a class="btn btn-line" href="{{ $tab === 'aktif' ? route('company.jobs') : route('company.jobs', ['tab' => $tab]) }}">Hapus filter</a>@endif
            </div>
        </x-list-filters>
        <p class="lf-count demo-note" role="status">{{ $jobs->total() }} lowongan {{ $tab === 'aktif' ? 'aktif' : 'di riwayat' }}{{ $filtered ? ' cocok dengan filter' : '' }}</p>

        @forelse ($jobs as $job)
        @php($live = $job->status === 'aktif' && $job->closes_at->gte(today()))
        @php($derived = $job->status === 'aktif' ? ($live ? 'tayang' : 'kedaluwarsa') : $job->status)
        <article class="inbox-card">
            <div class="inbox-head">
                <div class="co-logo" aria-hidden="true"><i class="ph ph-briefcase"></i></div>
                <div>
                    <h2 class="jl-title">{{ $job->title }}</h2>
                    <p class="demo-note">{{ $job->packageLabel() }} · {{ $job->location }} · {{ $live ? 'tayang sampai '.$job->closes_at->translatedFormat('j M Y') : ($job->status === 'aktif' ? 'masa tayang habis' : '') }}</p>
                    <x-audience-badge :job="$job" style="margin-top:6px" />
                </div>
                <span @class(['badge', 'b-ok' => $derived === 'tayang', 'b-contract' => in_array($derived, ['menunggu_verifikasi', 'perlu_revisi'], true), 'b-bad' => $derived === 'ditolak', 'b-off' => in_array($derived, ['kedaluwarsa', 'ditutup'], true)])>{{ $statusLabels[$derived] ?? $job->status }}</span>
            </div>
            @if ($job->status === 'perlu_revisi')
                <div class="job-review-note is-warn" role="note"><i class="ph ph-note-pencil" aria-hidden="true"></i><div><b>Admin meminta revisi</b><p>{{ $job->revision_note ?: 'Periksa lagi isian lowongan Anda.' }}</p></div></div>
            @elseif ($job->status === 'ditolak' && filled($job->reject_reason))
                <div class="job-review-note is-bad" role="note"><i class="ph ph-x-circle" aria-hidden="true"></i><div><b>Alasan ditolak</b><p>{{ $job->reject_reason }}</p></div></div>
            @endif
            <div class="inbox-actions">
                @if ($job->status === 'perlu_revisi')
                    <a class="btn btn-ink btn-sm" href="{{ route('jobs.posting.revise', $job) }}"><i class="ph ph-pencil-simple" aria-hidden="true"></i> Perbaiki lowongan</a>
                    <a class="btn btn-line btn-sm" href="{{ route('jobs.posting.invoice', $job) }}" download><i class="ph ph-file-pdf" aria-hidden="true"></i> Unduh invoice</a>
                @elseif ($job->status === 'menunggu_verifikasi')
                    <a class="btn btn-line btn-sm" href="{{ route('jobs.posting.status', $job) }}">Lihat status</a>
                    <a class="btn btn-line btn-sm" href="{{ route('jobs.posting.invoice', $job) }}" download><i class="ph ph-file-pdf" aria-hidden="true"></i> Unduh invoice</a>
                @else
                    <a class="btn btn-line btn-sm" href="{{ route('jobs.posting.invoice', $job) }}" download><i class="ph ph-file-pdf" aria-hidden="true"></i> Unduh invoice</a>
                    <a class="btn btn-ink btn-sm" href="{{ route('company.applicants', $job) }}"><i class="ph ph-users" aria-hidden="true"></i> {{ $job->applications_count }} pelamar</a>
                    @if ($job->new_applications_count)<span class="badge b-new">{{ $job->new_applications_count }} baru</span>@endif
                    <span class="job-stat" title="Dilihat: orang yang membuka halaman lowongan, sekali per kunjungan. Tim Anda dan admin tidak dihitung.">
                        <i class="ph ph-eye" aria-hidden="true"></i> <b class="mono">{{ number_format($job->views_count, 0, ',', '.') }}</b> dilihat
                        @if ($job->views_count > 0)<span class="demo-note">· {{ round(min(100, $job->applications_count / $job->views_count * 100)) }}% melamar</span>@endif
                    </span>
                    @if ($live)
                        @php($daysLeft = (int) today()->diffInDays($job->closes_at))
                        <div x-data="{ confirmClose: false }" style="margin-left:auto">
                            <button class="btn btn-line btn-sm" type="button" aria-haspopup="dialog" @click="confirmClose = true"><i class="ph ph-lock-simple" aria-hidden="true"></i> Tutup lowongan</button>
                            <template x-teleport="body">
                            <div class="modal-bg" x-show="confirmClose" x-cloak x-transition.opacity @click.self="confirmClose = false" @keydown.escape.window="confirmClose = false">
                                <form class="sheet close-sheet" role="alertdialog" aria-modal="true" aria-labelledby="cj-{{ $job->id }}" aria-describedby="cjd-{{ $job->id }}"
                                    method="post" action="{{ route('company.jobs.close', $job) }}" x-trap.noscroll="confirmClose">@csrf
                                    <header>
                                        <span class="lbl take-kicker"><i class="ph ph-lock-simple" aria-hidden="true"></i> Tutup lowongan</span>
                                        <h2 id="cj-{{ $job->id }}">Tutup lowongan ini?</h2>
                                    </header>
                                    <div class="content">
                                        <div class="close-sum">
                                            <b>{{ $job->title }}</b>
                                            <span class="demo-note">{{ $job->packageLabel() }} · {{ $job->location }} · tayang sampai {{ $job->closes_at->translatedFormat('j M Y') }}</span>
                                            <p class="close-stats">
                                                <span><b class="mono">{{ $job->applications_count }}</b> pelamar</span>
                                                <span><b class="mono">{{ $job->new_applications_count }}</b> belum ditinjau</span>
                                                <span><b class="mono">{{ $job->views_count }}</b> dilihat</span>
                                            </p>
                                        </div>
                                        <ul class="close-effects" id="cjd-{{ $job->id }}">
                                            <li><i class="ph ph-eye-slash" aria-hidden="true"></i> Lowongan tidak tampil lagi di daftar lowongan dan halaman perusahaan.</li>
                                            <li><i class="ph ph-prohibit" aria-hidden="true"></i> Talenta tidak bisa melamar lagi.</li>
                                            <li><i class="ph ph-calendar-x" aria-hidden="true"></i> {{ $daysLeft ? "Sisa masa tayang {$daysLeft} hari" : "Sisa masa tayang hari ini" }} tidak dikembalikan.</li>
                                            <li class="keep"><i class="ph ph-users" aria-hidden="true"></i> Pelamar yang sudah masuk tetap bisa Anda tinjau.</li>
                                        </ul>
                                    </div>
                                    <footer>
                                        <button type="button" class="btn btn-line" @click="confirmClose = false" autofocus>Batal</button>
                                        <button class="btn btn-danger" type="submit"><i class="ph ph-lock-simple" aria-hidden="true"></i> Ya, tutup lowongan</button>
                                    </footer>
                                </form>
                            </div>
                            </template>
                        </div>
                    @endif
                @endif
            </div>
        </article>
        @empty
            @if ($filtered)
                <div class="empty empty-rich" style="margin-top:16px">
                    <i class="ph ph-funnel-x" aria-hidden="true"></i>
                    <b>Tidak ada lowongan yang cocok</b>
                    <p>Coba kata kunci lain atau pilih status dan paket lain. Lowongan di tab {{ $tab === 'aktif' ? 'Riwayat' : 'Aktif' }} tidak ikut ditampilkan.</p>
                    <div class="empty-actions"><a class="btn btn-line" href="{{ $tab === 'aktif' ? route('company.jobs') : route('company.jobs', ['tab' => $tab]) }}">Hapus filter</a></div>
                </div>
            @elseif ($tab === 'aktif')
                <div class="empty empty-rich" style="margin-top:16px">
                    <i class="ph ph-briefcase" aria-hidden="true"></i>
                    <b>Tidak ada lowongan aktif</b>
                    <p>Lowongan yang sudah ditutup atau habis masa tayangnya ada di Riwayat, lengkap dengan pelamarnya.</p>
                    <div class="empty-actions"><x-post-job-button class="btn btn-accent" /><a class="btn btn-line" href="{{ route('company.jobs', ['tab' => 'riwayat']) }}">Lihat riwayat</a></div>
                </div>
            @else
                <div class="empty empty-rich" style="margin-top:16px">
                    <i class="ph ph-clock-counter-clockwise" aria-hidden="true"></i>
                    <b>Riwayat masih kosong</b>
                    <p>Lowongan yang ditutup, habis masa tayang, atau pembayarannya ditolak akan pindah ke sini.</p>
                </div>
            @endif
        @endforelse
        {{ $jobs->links('pagination::kabelota') }}
    @endif
</div>
</x-layouts.app>
