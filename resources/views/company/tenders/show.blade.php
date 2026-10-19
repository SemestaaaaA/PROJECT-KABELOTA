@php
    use App\Models\Tender;
    use App\Support\JobPrices;

    $paid = $tender->isPaid();
    $groups = $tender->positions->groupBy('group');
    $headcount = $tender->headcount();
    // Approved at least once: positions have applicants, quota and a page of their own.
    $live = in_array($tender->status, ['aktif', 'ditutup', 'kedaluwarsa'], true);
@endphp
<x-layouts.app :title="$tender->title.' · Tender Proyek · Kabelota'">
<div class="wrap">
    <a class="back-link" href="{{ route('company.tenders.index') }}"><i class="ph ph-arrow-left" aria-hidden="true"></i> Tender Proyek</a>
    <div class="page-h tender-head">
        <x-tender-status :tender="$tender" />
        <h1>{{ $tender->title }}</h1>
        <p class="tender-meta">
            <span><i class="ph ph-buildings" aria-hidden="true"></i> {{ $tender->project_name }}</span>
            <span><i class="ph ph-map-pin" aria-hidden="true"></i> {{ $tender->location }}</span>
            <span><i class="ph ph-users" aria-hidden="true"></i> {{ $headcount }} orang dalam {{ $tender->positions->count() }} posisi</span>
        </p>
    </div>

    @include('company.tenders._steps')

    @if ($tender->status === 'menunggu')
        <div class="tender-queue" role="status">
            <span class="num mono">{{ $tender->queue_number }}</span>
            <b>Nomor antrean verifikasi</b>
            <p>Admin Kabelota memeriksa bukti transfer dan persyaratan kualifikasi sesuai urutan, biasanya dalam 1 hari kerja. Tender tidak bisa diubah selama diperiksa.</p>
        </div>
    @elseif ($tender->isRevision())
        <section class="tender-alert is-warn" aria-labelledby="ta-rev-h">
            <i class="ph ph-note-pencil" aria-hidden="true"></i>
            <div>
                <h2 id="ta-rev-h">Admin meminta revisi</h2>
                <blockquote class="tender-alert-quote">{{ $tender->revision_note ?: 'Periksa lagi isian tender dan dokumen Anda.' }}</blockquote>
                <p>Perbaiki isian, lalu kirim ulang tanpa biaya baru. Pembayaran {{ JobPrices::rupiah($tender->price) }} tetap berlaku.</p>
                <div class="tender-alert-actions">
                    <a class="btn btn-ink" href="{{ route('company.tenders.edit', $tender) }}"><i class="ph ph-pencil-simple" aria-hidden="true"></i> Perbaiki tender</a>
                    <a class="btn btn-line" href="#kirim"><i class="ph ph-paper-plane-tilt" aria-hidden="true"></i> Kirim ulang</a>
                </div>
            </div>
        </section>
    @elseif ($tender->status === 'ditolak')
        <section class="tender-alert is-bad" aria-labelledby="ta-rej-h">
            <i class="ph ph-x-circle" aria-hidden="true"></i>
            <div>
                <h2 id="ta-rej-h">Tender ditolak</h2>
                <blockquote class="tender-alert-quote">{{ $tender->reject_reason ?: 'Hubungi admin Kabelota untuk keterangan lebih lanjut.' }}</blockquote>
                <p>Hubungi admin Kabelota bila ada pertanyaan atau pengembalian dana.</p>
            </div>
        </section>
    @elseif (in_array($tender->status, ['ditutup', 'kedaluwarsa'], true))
        <div class="tender-note" role="status">
            <i class="ph {{ $tender->statusIcon() }}" aria-hidden="true"></i>
            <div><b>Tender {{ mb_strtolower($tender->statusLabel()) }} {{ $tender->closed_at?->translatedFormat('j M Y') }}</b><p>{{ $tender->closed_note ? $tender->closed_note.'. ' : '' }}Talenta tidak bisa melamar lagi. Pelamar yang belum diproses sudah diberi tahu.</p></div>
        </div>
    @elseif ($tender->status === 'dibatalkan')
        <div class="tender-note" role="status">
            <i class="ph ph-prohibit" aria-hidden="true"></i>
            <div><b>Tender dibatalkan</b><p>{{ $paid ? 'Pembayaran sudah tercatat. Hubungi admin Kabelota untuk pengembalian dana.' : 'Tender ini tidak dikirim dan tidak dikenai biaya.' }}</p></div>
        </div>
    @endif

    <div class="tender-show">
        <div class="tender-main">
            <section class="formcard tender-card" aria-labelledby="ts-desc-h">
                <h2 class="tender-sec-h" id="ts-desc-h">Deskripsi</h2>
                <p class="tender-desc">{{ $tender->description }}</p>
            </section>

            @foreach (Tender::GROUPS as $gkey => $glabel)
                @php($rows = $groups->get($gkey, collect()))
                <section class="tender-group grp-{{ $gkey }}" aria-labelledby="tsg-{{ $gkey }}">
                    <header class="tender-group-h">
                        <span class="grp-mark" aria-hidden="true"><i class="ph {{ Tender::GROUP_META[$gkey]['icon'] }}"></i></span>
                        <h2 id="tsg-{{ $gkey }}">{{ $glabel }}</h2>
                        <span class="grp-count">{{ $rows->sum('quota') }} orang · {{ $rows->count() }} posisi</span>
                        @if ($rows->isNotEmpty())<x-audience-badge :job="$rows->first()" />@endif
                    </header>
                    @if ($rows->isEmpty())
                        <p class="grp-empty">Tidak ada posisi di kelompok ini.</p>
                    @else
                        <table @class(['tp-table', 'tp-pub' => $live])>
                            <caption class="sr-only">{{ $glabel }}</caption>
                            @if ($live)
                                <thead><tr><th scope="col">Posisi</th><th scope="col">SKK</th><th scope="col" class="num">Pelamar</th><th scope="col" class="num">Terisi</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Pelamar</span></th></tr></thead>
                                <tbody>
                                    @foreach ($rows as $p)
                                        <tr>
                                            <td class="tp-cell-title" data-label="Posisi">{{ $p->title }}</td>
                                            <td data-label="SKK">{{ $p->skk_level ? (Tender::SKK_LEVELS[$p->skk_level] ?? $p->skk_level).' · '.$p->skk_field : 'Non SKK' }}</td>
                                            <td class="num" data-label="Pelamar"><span><span class="mono">{{ $p->applications_count }}</span> pelamar @if ($p->new_applications_count)<span class="badge b-new">{{ $p->new_applications_count }} baru</span>@endif</span></td>
                                            <td class="num mono" data-label="Terisi">{{ $p->filled_count }}/{{ $p->quota }}</td>
                                            <td data-label="Status"><div>
                                                @if ($p->isFull())
                                                    <span class="badge b-off"><i class="ph ph-lock-simple" aria-hidden="true"></i> Terisi</span>
                                                @else
                                                    <span class="badge b-ok"><i class="ph ph-door-open" aria-hidden="true"></i> Tersedia</span>
                                                @endif
                                            </div></td>
                                            <td class="tp-act" data-label=""><a class="btn btn-sm btn-ink" href="{{ route('company.tenders.applicants', [$tender, $p]) }}" aria-label="Lihat pelamar {{ $p->title }}"><i class="ph ph-users" aria-hidden="true"></i> Lihat pelamar</a></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            @else
                            <thead><tr><th scope="col">Posisi</th><th scope="col">Pendidikan</th><th scope="col">SKK</th><th scope="col" class="num">Pengalaman</th><th scope="col" class="num">Kuota</th></tr></thead>
                            <tbody>
                                @foreach ($rows as $p)
                                    <tr>
                                        <td class="tp-cell-title" data-label="Posisi">{{ $p->title }}</td>
                                        <td data-label="Pendidikan">{{ $p->education ?: 'Tidak disyaratkan' }}</td>
                                        <td data-label="SKK">{{ $p->skk_level ? (Tender::SKK_LEVELS[$p->skk_level] ?? $p->skk_level).' · '.$p->skk_field : 'Non SKK' }}</td>
                                        <td class="num" data-label="Pengalaman">{{ $p->experience_years !== null ? $p->experience_years.' tahun' : 'Tidak disyaratkan' }}</td>
                                        <td class="num mono" data-label="Kuota">{{ $p->quota }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            @endif
                        </table>
                    @endif
                </section>
            @endforeach

            @if ($live)
                <section class="formcard tender-card" aria-label="Talenta direkrut">
                    @include('company.tenders._hired')
                </section>
            @endif

            @if ($tender->isEditable())
                <section class="formcard tender-card" id="kirim" aria-labelledby="ts-send-h">
                    <h2 class="tender-sec-h" id="ts-send-h">{{ $paid ? 'Kirim ulang untuk verifikasi' : 'Kirim untuk verifikasi' }}</h2>
                    @if ($paid)
                        <p class="demo-note" style="font-size:14.5px">Kirim ulang tanpa biaya baru: pembayaran {{ JobPrices::rupiah($tender->price) }} tetap berlaku. Tender masuk lagi ke antrean dengan nomor baru. Persyaratan Kualifikasi boleh diganti.</p>
                    @else
                        <p class="demo-note" style="font-size:14.5px">Transfer sesuai total, lalu unggah bukti transfer dan persyaratan kualifikasi (KAK, undangan, atau dokumen pemilihan) sebagai bukti tender nyata. Setelah dikirim, tender tidak bisa diubah sampai admin memeriksanya.</p>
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
                        <x-file-drop name="document" id="ts-doc" label="Persyaratan Kualifikasi (PDF)" accept="application/pdf" icon="ph-file-pdf" :current="$tender->document_path"
                            placeholder="Pilih PDF KAK, undangan, atau dokumen pemilihan" hint="PDF, maksimal 5 MB" />
                        <button type="submit" class="btn btn-accent" style="justify-self:start;min-height:44px" data-umami-event="kirim-tender"><i class="ph ph-paper-plane-tilt" aria-hidden="true"></i> {{ $paid ? 'Kirim ulang' : 'Kirim untuk verifikasi' }}</button>
                    </form>
                </section>
            @endif
        </div>

        <aside class="tender-aside" aria-labelledby="ts-sum-h">
            @if ($live)
                <div class="price-lines tender-sum">
                    <b>Ringkasan pelamar</b>
                    <dl>
                        <div><dt>Pelamar</dt><dd><span class="mono">{{ $tender->positions->sum('applications_count') }}</span> orang</dd></div>
                        <div><dt>Belum ditinjau</dt><dd><span class="mono">{{ $tender->positions->sum('new_applications_count') }}</span> orang</dd></div>
                        <div class="total"><dt>Terisi</dt><dd><span class="mono">{{ $tender->positions->sum('filled_count') }}</span> dari {{ $headcount }} orang</dd></div>
                    </dl>
                    @include('company.tenders._fill')
                </div>
            @endif
            <div class="price-lines">
                <b id="ts-sum-h">{{ $paid ? 'Pembayaran' : 'Ringkasan harga' }}</b>
                <dl>
                    <div><dt>Posisi</dt><dd><span class="mono">{{ $headcount }}</span> orang</dd></div>
                    @foreach ($invoice->lines as $line)
                        <div><dt>{{ $line['label'] }}@if ($loop->first)<span class="price-sub">{{ JobPrices::tenderDays() }} hari tayang</span>@elseif ($line['detail'])<span class="price-sub">{{ $line['detail'] }}</span>@endif</dt>
                            <dd class="mono">{{ $line['amount'] !== null ? JobPrices::rupiah($line['amount']) : '' }}</dd></div>
                    @endforeach
                    <div class="total"><dt>{{ $paid ? 'Dibayar' : 'Total' }}, tayang {{ $paid ? $tender->days : $quote['days'] }} hari</dt><dd class="mono">{{ JobPrices::rupiah($invoice->total) }}</dd></div>
                </dl>
                @if ($paid && $tender->paid_positions)<p class="demo-note">Pembayaran mencakup sampai {{ $tender->paid_positions }} posisi.</p>@endif
            </div>
            <div class="tender-side-actions">
                @if ($tender->isEditable())
                    <a class="btn btn-ink" href="{{ route('company.tenders.edit', $tender) }}"><i class="ph ph-pencil-simple" aria-hidden="true"></i> Ubah tender</a>
                @endif
                <a class="btn btn-line" href="{{ route('company.tenders.invoice', $tender) }}" download><i class="ph ph-file-pdf" aria-hidden="true"></i> {{ $paid ? 'Unduh invoice' : 'Unduh invoice (perkiraan)' }}</a>
                @if (in_array($tender->status, \App\Support\TenderReport::CLOSED, true))
                    <a class="btn btn-line" href="{{ route('company.tenders.report', $tender) }}" download><i class="ph ph-file-text" aria-hidden="true"></i> Unduh laporan tender</a>
                @endif
                @if ($tender->document_path)
                    <a class="btn btn-line" href="{{ route('company.tenders.document', $tender) }}" target="_blank" rel="noopener"><i class="ph ph-file-pdf" aria-hidden="true"></i> Lihat persyaratan kualifikasi</a>
                @endif
                @if ($tender->status === 'aktif')
                    <div x-data="{ confirmClose: false }">
                        <button class="btn btn-line" type="button" style="width:100%;min-height:44px" aria-haspopup="dialog" @click="confirmClose = true"><i class="ph ph-lock-simple" aria-hidden="true"></i> Tutup tender</button>
                        <div class="modal-bg" x-show="confirmClose" x-cloak x-transition.opacity @click.self="confirmClose = false" @keydown.escape.window="confirmClose = false">
                            <form class="sheet close-sheet" role="alertdialog" aria-modal="true" aria-labelledby="tcl-h" aria-describedby="tcl-d" method="post" action="{{ route('company.tenders.close', $tender) }}" x-trap.noscroll="confirmClose">@csrf
                                <header><span class="lbl take-kicker"><i class="ph ph-lock-simple" aria-hidden="true"></i> Tutup tender</span><h2 id="tcl-h">Tutup tender ini?</h2></header>
                                <div class="content">
                                    <div class="close-sum">
                                        <b>{{ $tender->title }}</b>
                                        <span class="demo-note">{{ $tender->project_name }} · tayang sampai {{ $tender->closes_at?->translatedFormat('j M Y') }}</span>
                                        <p class="close-stats">
                                            <span><b class="mono">{{ $tender->positions->sum('applications_count') }}</b> pelamar</span>
                                            <span><b class="mono">{{ $tender->positions->sum('filled_count') }}/{{ $headcount }}</b> terisi</span>
                                        </p>
                                    </div>
                                    <ul class="close-effects" id="tcl-d">
                                        <li><i class="ph ph-eye-slash" aria-hidden="true"></i> Tender tidak tampil lagi dan talenta tidak bisa melamar.</li>
                                        <li><i class="ph ph-envelope-simple" aria-hidden="true"></i> Lamaran yang belum diproses ditutup, talentanya diberi tahu dengan sopan.</li>
                                        <li><i class="ph ph-calendar-x" aria-hidden="true"></i> Sisa masa tayang tidak dikembalikan.</li>
                                        <li class="keep"><i class="ph ph-user-check" aria-hidden="true"></i> Talenta yang direkrut dan invoice tetap ada di Riwayat.</li>
                                    </ul>
                                </div>
                                <footer>
                                    <button type="button" class="btn btn-line" @click="confirmClose = false" autofocus>Kembali</button>
                                    <button class="btn btn-danger" type="submit">Ya, tutup tender</button>
                                </footer>
                            </form>
                        </div>
                    </div>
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
