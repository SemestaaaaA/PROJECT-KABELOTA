@php
    use App\Models\Tender;
    use App\Support\JobPrices;
    use Illuminate\Support\Str;
@endphp
<x-layouts.app title="Tender Proyek · Kabelota">
<div class="wrap" style="max-width:1000px">
    <div class="page-h" style="display:flex;justify-content:space-between;align-items:end;gap:16px;flex-wrap:wrap">
        <div><h1>Tender Proyek</h1><p>Satu tender untuk banyak posisi sekaligus, dibayar sekali dan diverifikasi admin sebelum tayang.</p></div>
        <a class="btn btn-accent" href="{{ route('company.tenders.create') }}"><i class="ph ph-plus" aria-hidden="true"></i> Pasang Tender Proyek</a>
    </div>
    <x-company-tabs />

    @if (! $hasAny)
        <div class="empty empty-rich tender-empty" style="margin-top:20px">
            <i class="ph ph-stack" aria-hidden="true"></i>
            <b>Belum ada Tender Proyek</b>
            <p>Menang proyek dan butuh banyak tenaga sekaligus? Buat satu tender berisi semua posisi. Mulai {{ JobPrices::rupiah(JobPrices::tenderPrice()) }} untuk sampai {{ JobPrices::tenderBlockSize() }} posisi, tayang {{ JobPrices::tenderDays() }} hari.</p>
            <ol class="tender-empty-steps">
                <li><span class="mono" aria-hidden="true">1</span> Isi posisi per kelompok, simpan sebagai draf gratis.</li>
                <li><span class="mono" aria-hidden="true">2</span> Transfer, unggah bukti bayar dan persyaratan kualifikasi.</li>
                <li><span class="mono" aria-hidden="true">3</span> Admin memverifikasi, tender tayang ke talenta.</li>
            </ol>
            <div class="empty-actions"><a class="btn btn-accent" href="{{ route('company.tenders.create') }}"><i class="ph ph-plus" aria-hidden="true"></i> Pasang Tender Proyek pertama</a></div>
        </div>
    @else
        <nav class="seg view-tabs" aria-label="Kelompok tender">
            @foreach ($tabs as $key => $t)
                <a href="{{ $t['url'] }}" @if ($tab === $key) aria-current="page" @endif>{{ $t['label'] }} <span class="count">{{ $t['count'] }}</span></a>
            @endforeach
        </nav>

        <x-list-filters id="tf-filter" class="lf-jobs" action="{{ route('company.tenders.index') }}" label="Saring tender" :filtered="$filtered">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div class="fld lf-q"><label for="tfl-q">Cari judul atau proyek</label>
                <div class="box-icon"><i class="ph ph-magnifying-glass" aria-hidden="true"></i><input class="box" type="search" id="tfl-q" name="q" value="{{ $filters['q'] }}" maxlength="100" placeholder="mis. RSUD Undata"></div></div>
            <div class="fld"><label for="tfl-status">Status</label>
                <select class="box" id="tfl-status" name="status">
                    <option value="">Semua di tab ini</option>
                    @foreach (Tender::TABS[$tab] as $value)
                        <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ Tender::STATUSES[$value] }}</option>
                    @endforeach
                </select></div>
            <div class="lf-actions">
                <button class="btn btn-ink" type="submit"><i class="ph ph-funnel" aria-hidden="true"></i> Terapkan</button>
                @if ($filtered)<a class="btn btn-line" href="{{ route('company.tenders.index', ['tab' => $tab]) }}">Hapus filter</a>@endif
            </div>
        </x-list-filters>
        <p class="lf-count demo-note" role="status">{{ $tenders->total() }} tender di tab {{ Tender::TAB_LABELS[$tab] }}{{ $filtered ? ' cocok dengan filter' : '' }}</p>

        @forelse ($tenders as $tender)
            <article class="inbox-card">
                <div class="inbox-head">
                    <div class="co-logo" aria-hidden="true"><i class="ph ph-stack"></i></div>
                    <div>
                        <h2><a href="{{ route('company.tenders.show', $tender) }}">{{ $tender->title }}</a></h2>
                        <p class="tender-card-meta">
                            <span><i class="ph ph-buildings" aria-hidden="true"></i> {{ $tender->project_name }}</span>
                            <span><i class="ph ph-map-pin" aria-hidden="true"></i> {{ $tender->location }}</span>
                            <span><i class="ph ph-users" aria-hidden="true"></i> {{ $tender->headcount() }} orang · {{ $tender->positions_count }} posisi</span>
                        </p>
                    </div>
                    <x-tender-status :tender="$tender" />
                </div>
                <p class="demo-note">
                    @switch($tender->status)
                        @case('draf') Draf, diubah {{ $tender->updated_at->translatedFormat('j M Y') }}. Belum dikirim, belum ada biaya. @break
                        @case('menunggu') Nomor antrean {{ $tender->queue_number }}. Dikirim {{ $tender->submitted_at?->translatedFormat('j M Y') }}. @break
                        @case('perlu_revisi') Perbaiki lalu kirim ulang tanpa biaya baru. @break
                        @case('aktif') Tayang{{ $tender->closes_at ? ' sampai '.$tender->closes_at->translatedFormat('j M Y') : '' }}. @break
                        @default {{ $tender->statusLabel() }} {{ ($tender->closed_at ?? $tender->updated_at)->translatedFormat('j M Y') }}.@if ($tender->closed_note && in_array($tender->status, ['ditutup', 'kedaluwarsa'], true)) {{ $tender->closed_note }}.@endif
                    @endswitch
                    @if ($tender->status === 'aktif') Terisi {{ $tender->filledCount() }} dari {{ $tender->headcount() }} orang. @endif
                </p>
                @if (isset($todo[$tender->id]))
                    <ul class="todo-list" aria-label="Perlu tindakan">
                        <x-tender-todo :group="$todo[$tender->id]" />
                    </ul>
                @endif
                @if ($tab === 'riwayat' && in_array($tender->status, ['ditutup', 'kedaluwarsa'], true))
                    @include('company.tenders._fill')
                    @include('company.tenders._hired')
                @endif
                @if ($tender->status === 'perlu_revisi')
                    <p class="tender-card-alert is-warn"><i class="ph ph-note-pencil" aria-hidden="true"></i><span><b>Catatan admin:</b> {{ Str::limit($tender->revision_note ?: 'Periksa lagi isian tender dan dokumen Anda.', 220) }}</span></p>
                @elseif ($tender->status === 'ditolak')
                    <p class="tender-card-alert is-bad"><i class="ph ph-x-circle" aria-hidden="true"></i><span><b>Alasan ditolak:</b> {{ Str::limit($tender->reject_reason ?: 'Hubungi admin Kabelota untuk keterangan.', 220) }}</span></p>
                @endif
                <div class="inbox-actions">
                    <a class="btn btn-line btn-sm tender-btn" href="{{ route('company.tenders.show', $tender) }}">Lihat tender</a>
                    <a class="btn btn-line btn-sm tender-btn" href="{{ route('company.tenders.invoice', $tender) }}" download><i class="ph ph-file-pdf" aria-hidden="true"></i> Unduh invoice</a>
                    @if (in_array($tender->status, \App\Support\TenderReport::CLOSED, true))
                        <a class="btn btn-line btn-sm tender-btn" href="{{ route('company.tenders.report', $tender) }}" download><i class="ph ph-file-pdf" aria-hidden="true"></i> Unduh laporan</a>
                    @endif
                    @if ($tender->isEditable())
                        <a class="btn btn-ink btn-sm tender-btn" href="{{ route('company.tenders.edit', $tender) }}"><i class="ph ph-pencil-simple" aria-hidden="true"></i> {{ $tender->isRevision() ? 'Perbaiki' : 'Edit' }}</a>
                        <a class="btn btn-accent btn-sm tender-btn" href="{{ route('company.tenders.show', $tender) }}#kirim"><i class="ph ph-paper-plane-tilt" aria-hidden="true"></i> {{ $tender->isPaid() ? 'Kirim ulang' : 'Kirim untuk verifikasi' }}</a>
                    @endif
                </div>
            </article>
        @empty
            <div class="empty empty-rich" style="margin-top:16px">
                <i class="ph {{ $filtered ? 'ph-funnel-x' : 'ph-stack' }}" aria-hidden="true"></i>
                <b>{{ $filtered ? 'Tidak ada tender yang cocok' : 'Tidak ada tender di tab ini' }}</b>
                <p>{{ $filtered ? 'Coba kata kunci lain atau pilih status lain.' : ['aktif' => 'Tender yang sedang diverifikasi, perlu revisi, atau tayang muncul di sini.', 'draf' => 'Draf yang belum dikirim muncul di sini.', 'riwayat' => 'Tender yang ditutup, kedaluwarsa, dibatalkan, atau ditolak pindah ke sini.'][$tab] }}</p>
                @if ($filtered)<div class="empty-actions"><a class="btn btn-line" href="{{ route('company.tenders.index', ['tab' => $tab]) }}">Hapus filter</a></div>@endif
            </div>
        @endforelse
        {{ $tenders->links('pagination::kabelota') }}
    @endif
</div>
</x-layouts.app>
