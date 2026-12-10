@php
    $endorsements = \App\Support\Package::has('endorsement');
    $skkCheck = \App\Support\Package::has('skk_verification');
    // "Hanya yang tayang" only while sales are open (paid_listing); running listings still rank first when off.
    $listingChip = \App\Support\PaidListing::enabled();
    $active = collect([
        'q' => $filters['q'] ?? null,
        'tipe' => isset($filters['tipe']) ? ucfirst($filters['tipe']) : null,
        'konsentrasi' => ($k = $filters['konsentrasi'] ?? null) === \App\Support\ProfileChoices::OTHER ? 'Konsentrasi lainnya' : $k,
        'jabatan' => ($j = $filters['jabatan'] ?? null) === \App\Support\ProfileChoices::OTHER ? 'Jabatan kerja lainnya' : $j,
        'pendidikan' => isset($filters['pendidikan']) ? 'Pendidikan terakhir '.$filters['pendidikan'] : null,
        'pengalaman' => isset($filters['pengalaman']) ? 'Min. '.$filters['pengalaman'].' thn' : null,
        'lokasi' => ($l = $filters['lokasi'] ?? null) === \App\Support\ProfileChoices::OTHER ? 'Lokasi lainnya' : $l,
        'terverifikasi' => $skkCheck && ! empty($filters['terverifikasi']) ? 'SKK terverifikasi' : null,
        'direkomendasikan' => $endorsements && ! empty($filters['direkomendasikan']) ? 'Direkomendasikan' : null,
        'tayang' => ! empty($filters['tayang']) ? 'Hanya yang tayang' : null,
    ])->filter();
    $levels = array_map('intval', $filters['jenjang'] ?? []);
    $statuses = $filters['status'] ?? [];
@endphp
<x-layouts.app title="Cari Talenta · Kabelota">
<div class="wrap">
    <div class="page-h page-h-split">
        <div>
            <h1>Cari talenta</h1>
            <p>Saring alumni dan mahasiswa Teknik Sipil UNTAD sesuai syarat tender. Nomor HP dan email tidak ditampilkan.</p>
        </div>
        @if ($pool['total'] >= config('kabelota.stats_min_talents'))
        <dl class="pool">
            <div><dt>Talenta</dt><dd class="mono">{{ $pool['total'] }}</dd></div>
            <div><dt>Tersedia</dt><dd class="mono">{{ $pool['tersedia'] }}</dd></div>
            @if ($skkCheck)<div><dt>SKK terverifikasi</dt><dd class="mono">{{ $pool['verified'] ?? 0 }}</dd></div>@endif
        </dl>
        @endif
    </div>

    <div class="explorer">
        @php
            $activeCount = $active->except('q')->count() + count($levels) + count($statuses);
        @endphp
        <form class="filters" id="talent-filters" method="get" action="{{ route('talents.index') }}" x-data="{ open: false }" @change="$el.requestSubmit()" aria-label="Filter talenta">
            <input type="hidden" name="view" value="{{ $view }}">
            <div class="filters-h desk-only-flex"><span class="lbl">Filter</span>@if ($activeCount)<span class="count">{{ $activeCount }}</span><a class="textlink" href="{{ route('talents.index', ['view' => $view]) }}">Reset</a>@endif</div>
@unless ($guest)
            <div class="fld"><label for="q">Nama, proyek, atau keahlian</label>
                <div class="box-icon box-search"><i class="ph ph-magnifying-glass" aria-hidden="true"></i>
                <input class="box" id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" placeholder="mis. preservasi jalan" enterkeyhint="search">
                <button class="box-go" type="submit" aria-label="Cari"><i class="ph ph-arrow-right" aria-hidden="true"></i></button></div></div>
            @endunless
            <button type="button" class="btn btn-line filter-toggle" @click="open = !open" :aria-expanded="open" aria-controls="filter-body">
                <i class="ph ph-sliders-horizontal" aria-hidden="true"></i> Filter
                @if ($activeCount)<span class="count">{{ $activeCount }}</span>@endif
                <i class="ph" :class="open ? 'ph-caret-up' : 'ph-caret-down'" aria-hidden="true" style="margin-left:auto"></i>
            </button>
            <div id="filter-body" class="filter-body" :class="open && 'open'">
            <div class="fld"><label for="tipe">Tipe talenta</label>
                <select class="box" id="tipe" name="tipe">
                    <option value="">Alumni dan mahasiswa</option>
                    <option value="alumni" @selected(($filters['tipe'] ?? '') === 'alumni')>Alumni (tenaga ahli)</option>
                    <option value="mahasiswa" @selected(($filters['tipe'] ?? '') === 'mahasiswa')>Mahasiswa (Intern for Hire)</option>
                </select></div>
            <div class="fld"><label for="jabatan">Jabatan kerja SKK</label>
                <select class="box" id="jabatan" name="jabatan">
                    <option value="">Semua jabatan</option>
                    @foreach (array_keys(config('kabelota.jabatan_kerja')) as $j)
                        <option @selected(($filters['jabatan'] ?? '') === $j)>{{ $j }}</option>
                    @endforeach
                    <option value="{{ \App\Support\ProfileChoices::OTHER }}" @selected(($filters['jabatan'] ?? '') === \App\Support\ProfileChoices::OTHER)>Lainnya (diisi talenta)</option>
                </select></div>
            <fieldset class="fld" style="border:0;padding:0;margin:0">
                <legend class="lbl" style="font:600 13px var(--f-body);color:var(--ink);margin-bottom:6px">Jenjang SKK</legend>
                <div class="checks cols">
                    @foreach (config('kabelota.jenjang') as $lvl => $label)
                        <label title="Jenjang {{ $lvl }}, {{ $label }}"><input type="checkbox" name="jenjang[]" value="{{ $lvl }}" @checked(in_array($lvl, $levels))> {{ $lvl }} · {{ str_replace(['Ahli ', 'Teknisi/Analis'], ['', 'Teknisi'], $label) }}</label>
                    @endforeach
                </div>
                @if ($skkCheck)<p class="demo-note" style="margin-top:6px">Hanya menghitung SKK yang sudah diverifikasi admin lewat LPJK.</p>@endif
            </fieldset>
            <div class="fld"><label for="pengalaman">Pengalaman minimal</label>
                <select class="box" id="pengalaman" name="pengalaman">
                    <option value="">Semua</option>
                    @foreach (config('kabelota.experience_options') as $y)<option value="{{ $y }}" @selected(($filters['pengalaman'] ?? null) == $y)>{{ $y >= 5 ? $y.'+ tahun' : $y.' tahun' }}</option>@endforeach
                </select></div>
            <div class="fld"><label for="konsentrasi">Konsentrasi</label>
                <select class="box" id="konsentrasi" name="konsentrasi">
                    <option value="">Semua konsentrasi</option>
                    @foreach (config('kabelota.concentrations') as $k)<option @selected(($filters['konsentrasi'] ?? '') === $k)>{{ $k }}</option>@endforeach
                    <option value="{{ \App\Support\ProfileChoices::OTHER }}" @selected(($filters['konsentrasi'] ?? '') === \App\Support\ProfileChoices::OTHER)>Lainnya (diisi talenta)</option>
                </select></div>
            <div class="fld"><label for="pendidikan">Pendidikan terakhir</label>
                <select class="box" id="pendidikan" name="pendidikan">
                    <option value="">Semua jenjang</option>
                    @foreach (config('kabelota.education_levels') as $lvl => $label)<option value="{{ $lvl }}" @selected(($filters['pendidikan'] ?? '') === $lvl)>{{ $lvl }} · {{ $label }}</option>@endforeach
                </select></div>
            <div class="fld"><label for="lokasi">Lokasi kerja</label>
                <select class="box" id="lokasi" name="lokasi">
                    <option value="">Seluruh Sulawesi Tengah</option>
                    <optgroup label="Sulawesi Tengah">
                    @foreach (array_diff(config('kabelota.locations'), [config('kabelota.outside_region')]) as $l)<option @selected(($filters['lokasi'] ?? '') === $l)>{{ $l }}</option>@endforeach
                    </optgroup>
                    <option value="{{ config('kabelota.outside_region') }}" @selected(($filters['lokasi'] ?? '') === config('kabelota.outside_region'))>Luar Sulawesi Tengah</option>
                    <option value="{{ \App\Support\ProfileChoices::OTHER }}" @selected(($filters['lokasi'] ?? '') === \App\Support\ProfileChoices::OTHER)>Lainnya</option>
                </select></div>
            <fieldset class="fld" style="border:0;padding:0;margin:0">
                <legend class="lbl" style="font:600 13px var(--f-body);color:var(--ink);margin-bottom:6px">Ketersediaan</legend>
                <div class="checks">
                    @foreach (\App\Enums\Availability::cases() as $a)
                        <label><input type="checkbox" name="status[]" value="{{ $a->value }}" @checked(in_array($a->value, $statuses))> {{ $a->label() }}</label>
                    @endforeach
                </div>
            </fieldset>
            @if ($skkCheck)<label class="check-line"><input type="checkbox" name="terverifikasi" value="1" @checked(! empty($filters['terverifikasi']))> <i class="ph ph-seal-check" aria-hidden="true"></i> Hanya SKK terverifikasi</label>@endif
            @if ($endorsements)<label class="check-line"><input type="checkbox" name="direkomendasikan" value="1" @checked(! empty($filters['direkomendasikan']))> <i class="ph ph-hand-heart" aria-hidden="true"></i> Hanya yang direkomendasikan HMTS</label>@endif
            @if ($listingChip || ! empty($filters['tayang']))<label class="check-line"><input type="checkbox" name="tayang" value="1" @checked(! empty($filters['tayang']))> <i class="ph ph-megaphone-simple" aria-hidden="true"></i> Hanya yang tayang</label>@endif
            <noscript><button class="btn btn-ink btn-sm" type="submit">Terapkan</button></noscript>
            @if ($activeCount)<a class="textlink" href="{{ route('talents.index', ['view' => $view]) }}" style="font-size:14px">Hapus semua filter</a>@endif
            </div>
        </form>

        <div class="results" x-data="{ picked: [] }">
            <h2 class="sr-only">Hasil pencarian</h2>
            @if ($tools['save'] || $tools['compare'])
                <div class="company-tools" role="group" aria-label="Alat perusahaan">
                    @if ($tools['compare'] && $view === 'grid')
                        <form id="compare-form" method="get" action="{{ route('company.compare') }}" class="cmp-bar">
                            <span class="demo-note" aria-live="polite"><span x-text="picked.length">0</span> dari {{ \App\Http\Controllers\CompareTalentsController::MAX }} dipilih untuk dibandingkan</span>
                            <button class="btn btn-ink btn-sm" type="submit" :disabled="picked.length < 2" disabled><i class="ph ph-columns" aria-hidden="true"></i> Bandingkan</button>
                        </form>
                    @endif
                    @if ($tools['save'])<x-save-search-button />@endif
                </div>
            @endif
            @php
                $toggle = fn (string $key, $on, $value) => request()->fullUrlWithQuery([$key => $on ? null : $value, 'page' => null]);
                $hasStatus = in_array('tersedia', $statuses);
                $ahli = count(array_intersect([7, 8, 9], $levels)) === 3;
                $quick = [
                    ['Tersedia sekarang', 'ph-lightning', $hasStatus, request()->fullUrlWithQuery(['status' => $hasStatus ? array_values(array_diff($statuses, ['tersedia'])) : [...$statuses, 'tersedia'], 'page' => null])],
                    ['Ahli Muda ke atas', 'ph-medal', $ahli, request()->fullUrlWithQuery(['jenjang' => $ahli ? array_values(array_diff($levels, [7, 8, 9])) : array_values(array_unique([...$levels, 7, 8, 9])), 'page' => null])],
                    ['Intern for Hire', 'ph-student', ($filters['tipe'] ?? null) === 'mahasiswa', $toggle('tipe', ($filters['tipe'] ?? null) === 'mahasiswa', 'mahasiswa')],
                    $skkCheck ? ['SKK terverifikasi', 'ph-seal-check', ! empty($filters['terverifikasi']), $toggle('terverifikasi', ! empty($filters['terverifikasi']), 1)] : null,
                    $endorsements ? ['Direkomendasikan', 'ph-hand-heart', ! empty($filters['direkomendasikan']), $toggle('direkomendasikan', ! empty($filters['direkomendasikan']), 1)] : null,
                    $listingChip || ! empty($filters['tayang']) ? ['Hanya yang tayang', 'ph-megaphone-simple', ! empty($filters['tayang']), $toggle('tayang', ! empty($filters['tayang']), 1)] : null,
                    ['Domisili Palu', 'ph-map-pin', ($filters['lokasi'] ?? null) === 'Palu', $toggle('lokasi', ($filters['lokasi'] ?? null) === 'Palu', 'Palu')],
                ];
                $quick = array_filter($quick);
            @endphp
            <div class="quick" role="group" aria-label="Filter cepat">
                @foreach ($quick as [$label, $icon, $on, $url])
                    <a href="{{ $url }}" class="quick-chip" aria-pressed="{{ $on ? 'true' : 'false' }}"><i class="ph {{ $on ? 'ph-check' : $icon }}" aria-hidden="true"></i> {{ $label }}</a>
                @endforeach
            </div>

            <div class="toolbar">
                <p class="result-count" aria-live="polite"><span class="rc-main"><b class="mono">{{ $talents->total() }}</b> talenta cocok</span>
                    @if ($talents->total())<span class="rc-sub">{{ (int) $summary->alumni }} alumni · {{ (int) $summary->mahasiswa }} mahasiswa · {{ (int) $summary->tersedia }} tersedia</span>@endif</p>
                <div class="toolbar-r">
                    <label class="sort"><span class="sr-only">Urutkan</span><i class="ph ph-arrows-down-up" aria-hidden="true"></i>
                        <select class="box" name="urut" form="talent-filters" onchange="this.form.requestSubmit()">
                            @foreach (['relevan' => 'Paling relevan', 'jenjang' => 'Jenjang tertinggi', 'pengalaman' => 'Pengalaman terbanyak', 'terbaru' => 'Baru bergabung'] as $key => $label)
                                <option value="{{ $key }}" @selected($sort === $key)>{{ $label }}</option>
                            @endforeach
                        </select></label>
                    @unless ($guest)
                    <div class="seg" role="group" aria-label="Tampilan">
                        <a href="{{ request()->fullUrlWithQuery(['view' => 'grid', 'page' => null]) }}" aria-pressed="{{ $view === 'grid' ? 'true' : 'false' }}" style="text-decoration:none"><i class="ph ph-squares-four" aria-hidden="true"></i> Grid</a>
                        <a href="{{ request()->fullUrlWithQuery(['view' => 'list', 'page' => null]) }}" aria-pressed="{{ $view === 'list' ? 'true' : 'false' }}" style="text-decoration:none"><i class="ph ph-list-bullets" aria-hidden="true"></i> List</a>
                    </div>
                    @endunless
                </div>
            </div>

            @if ($active->isNotEmpty() || $levels || $statuses)
                <div class="active-filters" aria-label="Filter aktif">
                    @foreach ($active as $key => $label)
                        <a href="{{ request()->fullUrlWithQuery([$key => null, 'page' => null]) }}" title="Hapus filter">{{ $label }}</a>
                    @endforeach
                    @foreach ($levels as $lvl)
                        <a href="{{ request()->fullUrlWithQuery(['jenjang' => array_values(array_diff($levels, [$lvl])), 'page' => null]) }}" title="Hapus filter">Jenjang {{ $lvl }}</a>
                    @endforeach
                    @foreach ($statuses as $s)
                        <a href="{{ request()->fullUrlWithQuery(['status' => array_values(array_diff($statuses, [$s])), 'page' => null]) }}" title="Hapus filter">{{ \App\Enums\Availability::from($s)->label() }}</a>
                    @endforeach
                    <a class="clear-all" href="{{ route('talents.index', ['view' => $view]) }}">Hapus semua</a>
                </div>
            @endif

            @if ($talents->isEmpty())
                <div class="empty empty-rich">
                    <i class="ph ph-magnifying-glass-minus" aria-hidden="true"></i>
                    @if ($active->isEmpty() && ! $levels && ! $statuses)
                    <b>Belum ada talenta yang tampil</b>
                    <p>Profil alumni dan mahasiswa muncul di sini setelah mereka mendaftar dan melengkapi profil.</p>
                    @guest<div class="empty-actions"><button type="button" class="btn btn-ink btn-sm" @click="$store.auth.show({ tab: 'daftar' })">Daftar gratis sebagai talenta</button></div>@endguest
                    @else
                    <b>Belum ada talenta yang cocok</b>
                    <p>Filter yang dipilih terlalu ketat. Coba lepaskan jenjang atau pengalaman minimal, atau cari di lokasi lain.</p>
                    <div class="empty-actions">
                        <a class="btn btn-ink btn-sm" href="{{ route('talents.index', ['view' => $view]) }}"><i class="ph ph-arrow-counter-clockwise" aria-hidden="true"></i> Hapus semua filter</a>
                        @if ($levels || isset($filters['pengalaman']))<a class="btn btn-line btn-sm" href="{{ request()->fullUrlWithQuery(['jenjang' => null, 'pengalaman' => null, 'page' => null]) }}">Lepas jenjang dan pengalaman</a>@endif
                    </div>
                    @endif
                </div>
            @elseif ($view === 'list')
                <div class="tlist-wrap" data-skeleton="row:8">
                    <table class="tlist">
                        <thead><tr><th>Nama</th><th>Jabatan kerja</th><th>Jenjang</th><th>Pengalaman</th><th>Lulus</th><th>Lokasi</th><th>Status</th></tr></thead>
                        <tbody>
                        @foreach ($talents as $talent)
                            <tr @class(['intern-row' => ! $talent->isAlumni()]) data-href="{{ route('talents.show', $talent) }}">
                                <td><a href="{{ route('talents.show', $talent) }}"><b>{{ $talent->name }}</b></a><div style="font-size:12.5px;color:var(--muted)">{{ $talent->concentration }}@if ($edu = $talent->highestEducation()) · {{ $edu->title() }}@endif</div>
                                    @if ($talent->isListed())<span class="badge b-listed" data-listed style="margin-top:4px"><i class="ph ph-megaphone-simple" aria-hidden="true"></i> Tayang</span>@endif
                                    @unless ($talent->isAlumni())<span class="badge b-intern" style="margin-top:4px"><i class="ph ph-student" aria-hidden="true"></i> Intern for Hire</span>@endunless</td>
                                <td>{{ $talent->primaryCertification?->jabatan_kerja ?? ($talent->isAlumni() ? '-' : 'Mahasiswa smt '.$talent->semester) }}</td>
                                <td>@if ($talent->primaryCertification)<x-jenjang :level="$talent->primaryCertification->jenjang" /><x-skk-badge :talent="$talent" style="margin-top:4px" />@else <span style="color:var(--muted)">-</span>@endif</td>
                                <td class="mono">{{ $talent->isAlumni() ? $talent->experienceYears().' thn' : '-' }}</td>
                                <td class="mono">{{ $talent->graduation_year ?? '-' }}</td>
                                <td>{{ $talent->city }}</td>
                                <td><x-avail-badge :status="$talent->availability" /></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="tgrid wide" data-skeleton="talent:9">
                    @foreach ($talents as $talent)
                        @if ($guest)<x-talent-card-guest :talent="$talent" />@else<x-talent-card :talent="$talent" :shortlisted="$tools['shortlist'] === null ? null : in_array($talent->id, $tools['shortlist'], true)" :compare="$tools['compare']" />@endif
                    @endforeach
                </div>
            @endif

            @if ($guest)
                @if ($talents->total() > $talents->count())<x-guest-more text="Tamu melihat {{ $talents->count() }} talenta pertama dengan data ringkas. Masuk untuk membuka profil lengkap, filter, dan halaman berikutnya." />@endif
            @else
                {{ $talents->links('pagination::kabelota') }}
            @endif
        </div>
    </div>
</div>
</x-layouts.app>
