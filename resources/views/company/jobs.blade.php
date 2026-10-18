<x-layouts.app title="Lowongan Saya · Kabelota">
<div class="wrap" style="max-width:1000px">
    <div class="page-h" style="display:flex;justify-content:space-between;align-items:end;gap:16px;flex-wrap:wrap">
        <div><h1>Lowongan saya</h1><p>Status pembayaran, masa tayang, dan pelamar tiap lowongan.</p></div>
        <x-post-job-button class="btn btn-accent" />
    </div>
    <x-company-tabs />

    @forelse ($jobs as $job)
        @php($live = $job->status === 'aktif' && $job->closes_at->gte(today()))
        <article class="inbox-card">
            <div class="inbox-head">
                <div class="co-logo" aria-hidden="true"><i class="ph ph-briefcase"></i></div>
                <div>
                    <h2>{{ $job->title }}</h2>
                    <p class="demo-note">{{ $job->packageLabel() }} · {{ $job->location }} · {{ $live ? 'tayang sampai '.$job->closes_at->translatedFormat('j M Y') : ($job->status === 'aktif' ? 'masa tayang habis' : '') }}</p>
                    <x-audience-badge :job="$job" style="margin-top:6px" />
                </div>
                <span @class(['badge', 'b-ok' => $live, 'b-contract' => $job->status === 'menunggu_verifikasi', 'b-bad' => $job->status === 'ditolak', 'b-off' => ($job->status === 'aktif' && ! $live) || $job->status === 'ditutup'])>
                    {{ ['menunggu_verifikasi' => 'Menunggu verifikasi', 'aktif' => $live ? 'Tayang' : 'Selesai', 'ditolak' => 'Pembayaran ditolak', 'ditutup' => 'Ditutup'][$job->status] ?? $job->status }}
                </span>
            </div>
            <div class="inbox-actions">
                @if ($job->status === 'menunggu_verifikasi')
                    <a class="btn btn-line btn-sm" href="{{ route('jobs.posting.status', $job) }}">Lihat status</a>
                    <a class="btn btn-line btn-sm" href="{{ route('jobs.posting.invoice', $job) }}" download><i class="ph ph-file-pdf" aria-hidden="true"></i> Unduh invoice</a>
                @else
                    <a class="btn btn-line btn-sm" href="{{ route('jobs.posting.invoice', $job) }}" download><i class="ph ph-file-pdf" aria-hidden="true"></i> Unduh invoice</a>
                    <a class="btn btn-ink btn-sm" href="{{ route('company.applicants', $job) }}"><i class="ph ph-users" aria-hidden="true"></i> {{ $job->applications_count }} pelamar</a>
                    @if ($job->new_applications_count)<span class="badge b-new">{{ $job->new_applications_count }} baru</span>@endif
                    @if ($live)
                        @php($daysLeft = (int) today()->diffInDays($job->closes_at))
                        <div x-data="{ confirmClose: false }" style="margin-left:auto">
                            <button class="btn btn-line btn-sm" type="button" aria-haspopup="dialog" @click="confirmClose = true"><i class="ph ph-lock-simple" aria-hidden="true"></i> Tutup lowongan</button>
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
                        </div>
                    @endif
                @endif
            </div>
        </article>
    @empty
        <div class="empty" style="margin-top:20px">
            <b style="display:block;color:var(--ink);font-size:17px;margin-bottom:6px">Belum ada lowongan</b>
            @php($cheapest = collect(\App\Support\JobPrices::packages())->sortBy('price')->first())
            Pasang lowongan pertama Anda. Mulai {{ \App\Support\JobPrices::rupiah($cheapest['price']) }} untuk paket {{ $cheapest['label'] }}.
        </div>
    @endforelse
</div>
</x-layouts.app>
