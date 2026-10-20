@php
    $labels = collect(\App\Support\TalentComparison::scored($skkCheck))->map(fn ($row) => $row[0]);
    // Rows shown on every card: header + one row per criterion + action. Subgrid keeps rows level across cards on desktop.
    $rowCount = 1 + $labels->count() + 1 + 1; // header, criteria, Domisili, action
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
        <div class="vs-board vs-{{ $talents->count() }}" style="--rows:{{ $rowCount }}" role="group" aria-label="Perbandingan {{ $talents->count() }} talenta">
            @foreach ($talents as $t)
                @php
                    $cert = $t->primaryCertification;
                    $edu = $t->highestEducation();
                    $win = fn (string $key) => in_array($t->id, $best[$key] ?? [], true);
                    $value = [
                        'pendidikan' => $edu ? $edu->label() : '-',
                        'pengalaman' => $t->isAlumni() ? ($t->experienceYears() ?? 0).' tahun' : 'Mahasiswa, semester '.$t->semester,
                        'keahlian' => $t->skills ? implode(', ', $t->skills) : '-',
                    ];
                @endphp
                @if (! $loop->first)<div class="vs-badge" aria-hidden="true" style="--col:{{ $loop->index * 2 }}"><span>VS</span></div>@endif
                <article class="vs-card" aria-labelledby="vs-n-{{ $t->id }}" style="--i:{{ $loop->index }};--col:{{ $loop->index * 2 + 1 }}">
                    <header class="vs-head">
                        <x-avatar-ring :talent="$t" :size="64" />
                        <h2 id="vs-n-{{ $t->id }}"><a href="{{ route('talents.show', $t) }}">{{ $t->name }}</a></h2>
                        <p class="role">{{ $t->headline }}</p>
                        <p class="vs-badges">
                            @if ($t->isListed())<span class="badge b-listed" data-listed><i class="ph ph-megaphone-simple" aria-hidden="true"></i> Tayang</span>@endif
                            @if ($t->isEndorsed())<span class="badge b-endorsed"><i class="ph ph-hand-heart" aria-hidden="true"></i> Direkomendasikan HMTS</span>@endif
                            @if ($t->isHmtsActive())<span class="badge b-hmts">HMTS {{ $t->hmtsLabel() }}</span>@endif
                        </p>
                    </header>
                    @foreach ($labels as $key => $label)
                        <div class="vs-row" @if ($win($key)) data-best @endif>
                            <span class="lbl">{{ $label }}</span>
                            <div class="vs-val">
                                @switch($key)
                                    @case('jenjang')
                                        @if ($cert)<x-jenjang :level="$cert->jenjang" /> <span class="demo-note">{{ $cert->jabatan_kerja }}</span>@else - @endif
                                        @break
                                    @case('skk')
                                        @if ($t->isAlumni())<x-skk-badge :talent="$t" />@else - @endif
                                        @break
                                    @case('ketersediaan')
                                        <x-avail-badge :status="$t->availability" />
                                        @break
                                    @default
                                        {{ $value[$key] }}
                                @endswitch
                            </div>
                            @if ($win($key))<span class="vs-best"><i class="ph ph-check-circle" aria-hidden="true"></i> Terbaik</span>@endif
                        </div>
                        @if ($key === 'pengalaman')
                            <div class="vs-row"><span class="lbl">Domisili</span><div class="vs-val">{{ $t->city ?: '-' }}</div></div>
                        @endif
                    @endforeach
                    <footer class="vs-foot">
                        <a class="btn btn-accent btn-sm" href="{{ route('talents.show', [$t, 'rekrut' => 1]) }}">Ajukan Rekrut</a>
                    </footer>
                </article>
            @endforeach
        </div>
    @endif
</div>
</x-layouts.app>
