@php
    $live = $job->status === 'aktif';
    $steps = [
        ['Lowongan dibuat', $job->created_at->translatedFormat('j M Y, H:i'), true],
        [$job->paid_with_credit ? 'Dibayar dengan kredit' : 'Bukti transfer diunggah', ($job->paid_with_credit ? '1 kredit' : \App\Support\JobPrices::rupiah($job->paidPrice())).' · paket '.$job->packageLabel().' · '.$job->daysOnAir().' hari', true],
        ['Diverifikasi admin', $live ? ($job->approved_at?->translatedFormat('j M Y, H:i') ?? 'Sudah diverifikasi') : 'Biasanya di hari kerja yang sama', $live],
        ['Tayang di Kabelota', $live ? ($job->closes_at ? 'Sampai '.$job->closes_at->translatedFormat('j M Y') : 'Sedang tayang') : 'Menunggu verifikasi', $live],
    ];
@endphp
<x-layouts.app title="Status Lowongan · Kabelota">
<div class="wrap" style="max-width:820px">
    <div class="page-h">
        <span @class(['badge', 'b-ok' => $live, 'b-bad' => $job->status === 'ditolak', 'b-contract' => ! $live && $job->status !== 'ditolak'])>{{ match (true) { $live => 'Tayang', $job->status === 'perlu_revisi' => 'Perlu revisi', $job->status === 'ditolak' => 'Ditolak', default => 'Menunggu verifikasi' } }}</span>
        <h1 style="margin-top:12px">{{ $job->title }}</h1>
        <p>{{ $job->company->name }} · {{ $job->location }}</p>
    </div>

    <ol class="timeline">
        @foreach ($steps as [$title, $sub, $done])
            <li @class(['done' => $done])>
                <span class="dot" aria-hidden="true"><i class="ph {{ $done ? 'ph-check' : 'ph-hourglass-medium' }}"></i></span>
                <div><b>{{ $title }}</b><span>{{ $sub }}</span></div>
            </li>
        @endforeach
    </ol>

    @if ($job->status === 'perlu_revisi')
        <section class="tender-alert is-warn" aria-labelledby="js-rev-h" style="margin-top:24px">
            <i class="ph ph-note-pencil" aria-hidden="true"></i>
            <div>
                <h2 id="js-rev-h">Admin meminta revisi</h2>
                <blockquote class="tender-alert-quote">{{ $job->revision_note ?: 'Periksa lagi isian lowongan Anda.' }}</blockquote>
                <p>Perbaiki lalu kirim lagi. Anda tidak perlu membayar ulang.</p>
                <div class="tender-alert-actions"><a class="btn btn-ink" href="{{ route('jobs.posting.revise', $job) }}"><i class="ph ph-pencil-simple" aria-hidden="true"></i> Perbaiki lowongan</a></div>
            </div>
        </section>
    @elseif ($job->status === 'ditolak')
        <section class="tender-alert is-bad" aria-labelledby="js-rej-h" style="margin-top:24px">
            <i class="ph ph-x-circle" aria-hidden="true"></i>
            <div>
                <h2 id="js-rej-h">Lowongan ditolak</h2>
                <blockquote class="tender-alert-quote">{{ $job->reject_reason ?: 'Hubungi admin Kabelota untuk keterangan lebih lanjut.' }}</blockquote>
                <p>{{ $job->paid_with_credit ? 'Kredit lowongan Anda sudah dikembalikan. ' : '' }}Anda bisa memasang lowongan baru kapan saja.</p>
                <div class="tender-alert-actions"><a class="btn btn-line" href="{{ route('jobs.posting.create') }}">Pasang lowongan baru</a></div>
            </div>
        </section>
    @elseif ($live)
        <div class="row" style="display:flex;gap:10px;flex-wrap:wrap;margin-top:24px">
            <a class="btn btn-accent" href="{{ route('jobs.index') }}">Lihat di Daftar Lowongan</a>
            <a class="btn btn-line" href="{{ route('jobs.posting.create') }}">Pasang Lowongan Lain</a>
            <a class="btn btn-line" href="{{ route('jobs.posting.invoice', $job) }}" download><i class="ph ph-file-pdf" aria-hidden="true"></i> Unduh invoice</a>
        </div>
    @else
        <div class="formcard" style="margin-top:24px">
            <b>Apa selanjutnya?</b>
            <p class="demo-note" style="font-size:14px">Admin Kabelota mengecek bukti transfer Anda. Setelah disetujui, lowongan langsung tayang dan halaman ini berubah status. Simpan link halaman ini untuk mengecek.</p>
            <a class="btn btn-line btn-sm" style="justify-self:start" href="{{ route('jobs.posting.invoice', $job) }}" download><i class="ph ph-file-pdf" aria-hidden="true"></i> Unduh invoice</a>
        </div>
    @endif
</div>
</x-layouts.app>
