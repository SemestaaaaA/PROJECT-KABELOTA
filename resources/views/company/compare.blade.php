@php
    $skkCheck = \App\Support\Package::has('skk_verification');
    $rows = [
        'Pendidikan tertinggi' => fn ($t) => $t->highestEducation()?->label() ?? '-',
        'Jurusan' => fn ($t) => $t->highestEducation()?->major ?? '-',
        'Konsentrasi' => fn ($t) => $t->concentration ?: '-',
        'Pengalaman' => fn ($t) => $t->isAlumni() ? ($t->experienceYears() ?? 0).' tahun' : 'Mahasiswa, semester '.$t->semester,
        'Domisili' => fn ($t) => $t->city ?: '-',
        'Keahlian software' => fn ($t) => $t->skills ? implode(', ', $t->skills) : '-',
    ];
@endphp
<x-layouts.app title="Bandingkan Talenta · Kabelota">
<div class="wrap" style="max-width:1100px">
    <div class="page-h">
        <h1>Bandingkan talenta</h1>
        <p>Lihat sampai {{ \App\Http\Controllers\CompareTalentsController::MAX }} talenta berdampingan. Kontak tetap terkunci sampai talenta menerima tawaran rekrut.</p>
    </div>
    <x-company-tabs />

    @if ($trimmed)<p class="demo-note" role="status" style="margin-top:12px">Hanya {{ \App\Http\Controllers\CompareTalentsController::MAX }} talenta pertama yang ditampilkan.</p>@endif

    @if ($talents->count() < 2)
        <div class="empty empty-rich" style="margin-top:16px">
            <i class="ph ph-columns" aria-hidden="true"></i>
            <b>Pilih 2 sampai {{ \App\Http\Controllers\CompareTalentsController::MAX }} talenta</b>
            <p>Centang Bandingkan di kartu talenta atau di Shortlist, lalu tekan tombol Bandingkan.</p>
            <div class="empty-actions">
                <a class="btn btn-line" href="{{ route('talents.index') }}">Cari talenta</a>
                @feature('shortlist')<a class="btn btn-line" href="{{ route('company.shortlist') }}">Buka Shortlist</a>@endfeature
            </div>
        </div>
    @else
        <div class="tlist-wrap cmp-wrap" style="margin-top:16px">
            <table class="tlist cmp-table">
                <caption class="sr-only">Perbandingan {{ $talents->count() }} talenta</caption>
                <thead><tr>
                    <th scope="col"><span class="sr-only">Kriteria</span></th>
                    @foreach ($talents as $t)
                        <th scope="col"><a href="{{ route('talents.show', $t) }}">{{ $t->name }}</a><div class="demo-note" style="font-weight:400;text-transform:none;letter-spacing:0">{{ $t->headline }}</div></th>
                    @endforeach
                </tr></thead>
                <tbody>
                    @foreach (array_slice($rows, 0, 3, true) as $label => $value)
                        <tr><th scope="row">{{ $label }}</th>@foreach ($talents as $t)<td>{{ $value($t) }}</td>@endforeach</tr>
                    @endforeach
                    <tr><th scope="row">Jenjang SKK</th>
                        @foreach ($talents as $t)
                            <td>@if ($c = $t->primaryCertification)<x-jenjang :level="$c->jenjang" /> <span class="demo-note">{{ $c->jabatan_kerja }}</span>
                                    @if ($skkCheck)<div style="margin-top:4px"><x-skk-badge :talent="$t" /></div>@endif
                                @else - @endif</td>
                        @endforeach
                    </tr>
                    @foreach (array_slice($rows, 3, null, true) as $label => $value)
                        <tr><th scope="row">{{ $label }}</th>@foreach ($talents as $t)<td>{{ $value($t) }}</td>@endforeach</tr>
                    @endforeach
                    <tr><th scope="row">Ketersediaan</th>@foreach ($talents as $t)<td><x-avail-badge :status="$t->availability" /></td>@endforeach</tr>
                    <tr><th scope="row">HMTS dan rekomendasi</th>
                        @foreach ($talents as $t)
                            <td>
                                @if ($t->isHmtsActive())<span class="badge b-hmts">HMTS {{ $t->hmtsLabel() }}</span>@endif
                                @if ($t->isEndorsed())<span class="badge b-endorsed"><i class="ph ph-hand-heart" aria-hidden="true"></i> Direkomendasikan HMTS</span>@endif
                                @if (! $t->isHmtsActive() && ! $t->isEndorsed())-@endif
                            </td>
                        @endforeach
                    </tr>
                    <tr><th scope="row"><span class="sr-only">Aksi</span></th>
                        @foreach ($talents as $t)<td><a class="btn btn-accent btn-sm" href="{{ route('talents.show', [$t, 'rekrut' => 1]) }}">Ajukan Rekrut</a></td>@endforeach</tr>
                </tbody>
            </table>
        </div>
    @endif
</div>
</x-layouts.app>
