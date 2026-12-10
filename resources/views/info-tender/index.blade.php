@php
    $opt = fn ($name, $label, $all, $list, $value) => compact('name', 'label', 'all', 'list', 'value');
@endphp
<x-layouts.app title="Info Tender Sulawesi Tengah · Kabelota">
<div class="wrap">
    <div class="page-h">
        <h1>Info Tender Sulawesi Tengah</h1>
        <p>Rencana paket pengadaan pemerintah di Sulawesi Tengah, dirangkum dari SIRUP LKPP. Halaman ini hanya informasi: pendaftaran dan penawaran tetap lewat sistem pengadaan resmi (SPSE/INAPROC).</p>
    </div>

    <form method="get" action="{{ route('info-tender.index') }}" class="toolbar" style="margin-top:24px;justify-content:flex-start" x-data @change="$el.requestSubmit()">
        <div class="fld" style="min-width:240px;flex:1;max-width:360px"><label for="q">Paket atau instansi</label><input class="box" id="q" name="q" value="{{ $filters['q'] }}" placeholder="mis. jalan, irigasi, Dinas PUPR"></div>
        @foreach ([
            $opt('lokasi', 'Lokasi', 'Seluruh Sulteng', \App\Models\TenderInfo::LOKASI, $filters['lokasi']),
            $opt('jenis', 'Jenis', 'Semua jenis', \App\Models\TenderInfo::JENIS, $filters['jenis']),
            $opt('metode', 'Metode', 'Semua metode', \App\Models\TenderInfo::METODE, $filters['metode']),
            $opt('tahun', 'Tahun', 'Semua tahun', $years, $filters['tahun']),
        ] as $f)
            <div class="fld"><label for="f-{{ $f['name'] }}">{{ $f['label'] }}</label>
                <select class="box" id="f-{{ $f['name'] }}" name="{{ $f['name'] }}"><option value="">{{ $f['all'] }}</option>
                    @foreach ($f['list'] as $v)<option @selected($f['value'] === (string) $v)>{{ $v }}</option>@endforeach
                </select></div>
        @endforeach
        <button class="btn btn-ink" type="submit" style="align-self:end">Cari</button>
    </form>

    <p class="demo-note ti-source"><i class="ph ph-info" aria-hidden="true"></i> Data: SIRUP LKPP, diperbarui admin Kabelota @if ($updatedAt) terakhir {{ \Illuminate\Support\Carbon::parse($updatedAt)->translatedFormat('j F Y') }}@endif. Cek selalu ke sumber aslinya sebelum mengambil keputusan.</p>

    @if ($infos->isEmpty())
        <div class="empty" style="margin-top:12px"><b style="display:block;color:var(--ink);font-size:17px;margin-bottom:6px">Belum ada paket yang cocok</b>Coba lokasi lain atau kosongkan kata kunci.</div>
    @else
        <h2 class="sr-only">Daftar paket</h2>
        <ul class="ti-list">
            @foreach ($infos as $i)
                <li class="ti-card">
                    <div class="ti-main">
                        <div class="ti-tags">
                            @if ($i->jenis_pengadaan)<span class="badge">{{ $i->jenis_pengadaan }}</span>@endif
                            @if ($i->metode_pemilihan)<span class="badge b-off">{{ $i->metode_pemilihan }}</span>@endif
                            <span class="ti-year">TA {{ $i->tahun_anggaran }}</span>
                        </div>
                        <h3>{{ $i->nama_paket }}</h3>
                        <p class="ti-org">{{ $i->instansi }}@if ($i->satuan_kerja) · {{ $i->satuan_kerja }}@endif</p>
                        @if ($i->catatan)<p class="demo-note">{{ $i->catatan }}</p>@endif
                    </div>
                    <dl class="ti-facts">
                        <div><dt class="lbl">Pagu</dt><dd class="mono">{{ $i->paguLabel() }}</dd></div>
                        <div><dt class="lbl">Lokasi</dt><dd>{{ $i->lokasi }}</dd></div>
                        <div><dt class="lbl">Pemilihan</dt><dd>{{ $i->waktu_pemilihan ?: '-' }}</dd></div>
                        <div><dt class="lbl">Sumber dana</dt><dd>{{ $i->sumber_dana ?: '-' }}</dd></div>
                    </dl>
                    <div class="ti-foot">
                        <span class="demo-note">@if ($i->kode_rup)Kode RUP <span class="mono">{{ $i->kode_rup }}</span> · @endif Data: SIRUP LKPP</span>
                        <a class="btn btn-line btn-sm" href="{{ $i->sourceUrl() }}" target="_blank" rel="noopener noreferrer">Lihat di SIRUP <i class="ph ph-arrow-square-out" aria-hidden="true"></i><span class="sr-only"> (tab baru)</span></a>
                    </div>
                </li>
            @endforeach
        </ul>
        {{ $infos->links('pagination::kabelota') }}
    @endif
</div>
</x-layouts.app>
