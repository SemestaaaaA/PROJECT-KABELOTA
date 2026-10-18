@php
    use App\Models\Tender;
    use App\Support\JobPrices;

    $paid = $tender->isPaid();
    $sent = in_array($tender->status, ['menunggu', 'aktif', 'ditutup', 'kedaluwarsa'], true);
    $live = in_array($tender->status, ['aktif', 'ditutup', 'kedaluwarsa'], true);
    $groups = $tender->positions->groupBy('group');
    $steps = [
        ['Draf disimpan', $tender->created_at->translatedFormat('j M Y, H:i'), true],
        [$tender->isRevision() ? 'Perlu revisi' : 'Dikirim untuk verifikasi', $tender->submitted_at ? 'Pembayaran dan dokumen tender diunggah · '.$tender->submitted_at->translatedFormat('j M Y, H:i') : 'Unggah bukti transfer dan dokumen tender', $paid],
        ['Diverifikasi admin', $tender->approved_at ? $tender->approved_at->translatedFormat('j M Y, H:i') : 'Admin memeriksa sesuai nomor antrean, biasanya 1 hari kerja', $live],
        ['Tayang di Kabelota', $tender->closes_at && $live ? 'Sampai '.$tender->closes_at->translatedFormat('j M Y') : 'Talenta melamar per posisi', $live],
    ];
@endphp
<x-layouts.app :title="$tender->title.' · Tender Proyek · Kabelota'">
<div class="wrap">
    <a class="back-link" href="{{ route('company.tenders.index') }}"><i class="ph ph-arrow-left" aria-hidden="true"></i> Tender Proyek</a>
    <div class="page-h">
        <span class="badge {{ $tender->statusBadge() }}">{{ $tender->statusLabel() }}</span>
        <h1 style="margin-top:12px">{{ $tender->title }}</h1>
        <p class="tender-meta">
            <span><i class="ph ph-buildings" aria-hidden="true"></i> {{ $tender->project_name }}</span>
            <span><i class="ph ph-map-pin" aria-hidden="true"></i> {{ $tender->location }}</span>
            <span><i class="ph ph-users" aria-hidden="true"></i> {{ $tender->headcount() }} posisi</span>
        </p>
    </div>

    @if ($tender->status === 'menunggu')
        <div class="tender-queue" role="status">
            <span class="num">{{ $tender->queue_number }}</span>
            <b>Nomor antrean verifikasi</b>
            <p>Admin Kabelota memeriksa bukti transfer dan dokumen tender sesuai urutan, biasanya dalam 1 hari kerja. Tender tidak bisa diubah selama diperiksa.</p>
        </div>
    @elseif ($tender->isRevision())
        <div class="tender-note is-warn" role="status">
            <i class="ph ph-note-pencil" aria-hidden="true"></i>
            <div><b>Admin meminta revisi</b>
                <p>{{ $tender->revision_note ?: 'Periksa lagi isian tender dan dokumen Anda.' }} Perbaiki lalu kirim ulang tanpa biaya baru.</p></div>
        </div>
    @elseif ($tender->status === 'ditolak')
        <div class="tender-note is-bad" role="status">
            <i class="ph ph-x-circle" aria-hidden="true"></i>
            <div><b>Tender ditolak</b><p>{{ $tender->reject_reason ?: 'Hubungi admin Kabelota untuk keterangan lebih lanjut.' }}</p></div>
        </div>
    @elseif ($tender->status === 'dibatalkan')
        <div class="tender-note" role="status">
            <i class="ph ph-prohibit" aria-hidden="true"></i>
            <div><b>Tender dibatalkan</b><p>{{ $paid ? 'Pembayaran sudah tercatat. Hubungi admin Kabelota untuk pengembalian dana.' : 'Tender ini tidak dikirim dan tidak dikenai biaya.' }}</p></div>
        </div>
    @endif

    <div class="tender-show">
        <div class="tender-main">
            <ol class="timeline" style="margin-top:4px">
                @foreach ($steps as [$title, $sub, $done])
                    <li @class(['done' => $done])>
                        <span class="dot" aria-hidden="true"><i class="ph {{ $done ? 'ph-check' : 'ph-hourglass-medium' }}"></i></span>
                        <div><b>{{ $title }}</b><span>{{ $sub }}</span></div>
                    </li>
                @endforeach
            </ol>

            <section class="formcard tender-card" aria-labelledby="ts-desc-h">
                <h2 class="tender-sec-h" id="ts-desc-h">Deskripsi</h2>
                <p class="tender-desc">{{ $tender->description }}</p>
            </section>

            @foreach (Tender::GROUPS as $gkey => $glabel)
                @continue(! $groups->has($gkey))
                <section class="tender-group" aria-labelledby="tsg-{{ $gkey }}">
                    <header class="tender-group-h">
                        <h2 id="tsg-{{ $gkey }}" class="tender-sec-h" style="font-size:17px">{{ $glabel }}</h2>
                        <x-audience-badge :job="$groups[$gkey]->first()" />
                        <span class="demo-note tg-count">{{ $groups[$gkey]->sum('quota') }} orang</span>
                    </header>
                    <table class="tp-table">
                        <caption class="sr-only">{{ $glabel }}</caption>
                        <thead><tr><th scope="col">Posisi</th><th scope="col">Pendidikan</th><th scope="col">SKK</th><th scope="col" class="num">Pengalaman</th><th scope="col" class="num">Kuota</th></tr></thead>
                        <tbody>
                            @foreach ($groups[$gkey] as $p)
                                <tr>
                                    <td class="tp-cell-title" data-label="Posisi">{{ $p->title }}</td>
                                    <td data-label="Pendidikan">{{ $p->education ?: '-' }}</td>
                                    <td data-label="SKK">{{ $p->skk_level ? (Tender::SKK_LEVELS[$p->skk_level] ?? $p->skk_level).' · '.$p->skk_field : 'Non SKK' }}</td>
                                    <td class="num" data-label="Pengalaman">{{ $p->experience_years !== null ? $p->experience_years.' tahun' : '-' }}</td>
                                    <td class="num mono" data-label="Kuota">{{ $p->quota }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </section>
            @endforeach

            @if ($tender->isEditable())
                <section class="formcard tender-card" id="kirim" aria-labelledby="ts-send-h">
                    <h2 class="tender-sec-h" id="ts-send-h">Kirim untuk verifikasi</h2>
                    @if ($paid)
                        <p class="demo-note" style="font-size:14.5px">Kirim ulang tanpa biaya baru: pembayaran {{ JobPrices::rupiah($tender->price) }} tetap berlaku. Tender masuk lagi ke antrean dengan nomor baru. Dokumen tender boleh diganti.</p>
                    @else
                        <p class="demo-note" style="font-size:14.5px">Transfer sesuai total, lalu unggah bukti transfer dan dokumen tender (KAK, undangan, atau dokumen pemilihan) sebagai bukti tender nyata. Setelah dikirim, tender tidak bisa diubah sampai admin memeriksanya.</p>
                        <div class="bank">
                            <span class="lbl">Transfer ke</span>
                            <b>{{ config('kabelota.bank.name') }} <span class="mono">{{ config('kabelota.bank.number') }}</span></b>
                            <span>a.n. {{ config('kabelota.bank.holder') }}</span>
                            <span class="lbl" style="margin-top:8px">Jumlah</span>
                            <b class="mono" style="font-size:24px">{{ JobPrices::rupiah($quote['total']) }}</b>
                        </div>
                    @endif
                    @error('positions')<p class="err" role="alert">{{ $message }}</p>@enderror
                    <form method="post" action="{{ route('company.tenders.submit', $tender) }}" enctype="multipart/form-data" class="stack" style="gap:16px" novalidate>
                        @csrf
                        @unless ($paid)
                            <x-file-drop name="payment_proof" id="ts-proof" label="Bukti transfer" accept="image/jpeg,image/png,application/pdf"
                                placeholder="Pilih foto atau PDF bukti transfer" hint="JPG, PNG, atau PDF, maksimal 2 MB" />
                        @endunless
                        <x-file-drop name="document" id="ts-doc" label="Dokumen tender (PDF)" accept="application/pdf" icon="ph-file-pdf" :current="$tender->document_path"
                            placeholder="Pilih PDF KAK, undangan, atau dokumen pemilihan" hint="PDF, maksimal 5 MB" />
                        <button type="submit" class="btn btn-accent" style="justify-self:start;min-height:44px" data-umami-event="kirim-tender"><i class="ph ph-paper-plane-tilt" aria-hidden="true"></i> Kirim untuk verifikasi</button>
                    </form>
                </section>
            @endif
        </div>

        <aside class="tender-aside" aria-labelledby="ts-sum-h">
            <div class="price-lines">
                <b id="ts-sum-h">{{ $paid ? 'Pembayaran' : 'Ringkasan harga' }}</b>
                <dl>
                    @if ($paid)
                        <div><dt>Dibayar</dt><dd class="mono">{{ JobPrices::rupiah($tender->price) }}</dd></div>
                        <div><dt>Mencakup</dt><dd>{{ $tender->paid_positions ?: $tender->headcount() }} posisi</dd></div>
                        <div class="total"><dt>Tayang</dt><dd>{{ $tender->days }} hari</dd></div>
                    @else
                        <div><dt>Paket sampai {{ JobPrices::tenderBlockSize() }} posisi, {{ JobPrices::tenderDays() }} hari</dt><dd class="mono">{{ JobPrices::rupiah($quote['base']) }}</dd></div>
                        @if ($quote['blocks'])
                            <div><dt>Tambahan {{ $quote['blocks'] }} x {{ JobPrices::tenderBlockSize() }} posisi</dt><dd class="mono">{{ JobPrices::rupiah($quote['extra_blocks']) }}</dd></div>
                        @endif
                        @if ($quote['extra_days'])
                            <div><dt>Tambahan {{ $quote['extra_days'] }} hari x {{ JobPrices::rupiah($quote['day_rate']) }}</dt><dd class="mono">{{ JobPrices::rupiah($quote['extra']) }}</dd></div>
                        @endif
                        <div class="total"><dt>Total, tayang {{ $quote['days'] }} hari</dt><dd class="mono">{{ JobPrices::rupiah($quote['total']) }}</dd></div>
                    @endif
                </dl>
            </div>
            <div class="tender-side-actions">
                @if ($tender->isEditable())
                    <a class="btn btn-ink" href="{{ route('company.tenders.edit', $tender) }}"><i class="ph ph-pencil-simple" aria-hidden="true"></i> Ubah tender</a>
                @endif
                <a class="btn btn-line" href="{{ route('company.tenders.invoice', $tender) }}" download><i class="ph ph-file-pdf" aria-hidden="true"></i> {{ $paid ? 'Unduh invoice' : 'Unduh invoice (perkiraan)' }}</a>
                @if ($tender->document_path)
                    <a class="btn btn-line" href="{{ route('company.tenders.document', $tender) }}" target="_blank" rel="noopener"><i class="ph ph-file-pdf" aria-hidden="true"></i> Lihat dokumen tender</a>
                @endif
                @if ($tender->isCancellable())
                    <div x-data="{ confirmCancel: false }">
                        <button class="btn btn-line" type="button" style="width:100%;min-height:44px" aria-haspopup="dialog" @click="confirmCancel = true"><i class="ph ph-prohibit" aria-hidden="true"></i> Batalkan tender</button>
                        <div class="modal-bg" x-show="confirmCancel" x-cloak x-transition.opacity @click.self="confirmCancel = false" @keydown.escape.window="confirmCancel = false">
                            <form class="sheet" role="alertdialog" aria-modal="true" aria-labelledby="tc-h" aria-describedby="tc-d" method="post" action="{{ route('company.tenders.cancel', $tender) }}" x-trap.noscroll="confirmCancel">@csrf
                                <header><span class="lbl take-kicker"><i class="ph ph-prohibit" aria-hidden="true"></i> Batalkan tender</span><h2 id="tc-h">Batalkan tender ini?</h2></header>
                                <div class="content"><p id="tc-d">{{ $paid ? 'Tender keluar dari antrean verifikasi dan tidak bisa dikirim lagi. Hubungi admin untuk pengembalian dana.' : 'Draf tidak bisa dikirim lagi setelah dibatalkan. Belum ada biaya yang dibayar.' }}</p></div>
                                <footer>
                                    <button type="button" class="btn btn-line" @click="confirmCancel = false" autofocus>Kembali</button>
                                    <button class="btn btn-danger" type="submit">Ya, batalkan</button>
                                </footer>
                            </form>
                        </div>
                    </div>
                @endif
            </div>
        </aside>
    </div>
</div>
</x-layouts.app>
