@php
    use App\Models\Tender;
    use App\Support\TenderFit;

    $user = auth()->user();
    $isTalent = $user?->isTalent();
    $left = $tender->daysLeft();
    $limitReached = $appliedHere >= Tender::MAX_APPLICATIONS;
    $c = $tender->company;
    $people = (int) $tender->positions->sum('quota');
    $filled = (int) $tender->positions->sum('filled_count');
    $url = route('tenders.show', $tender);
@endphp
<x-layouts.app :title="$tender->title.' · Tender Proyek · Kabelota'">
<div class="wrap">
    <nav class="crumbs" aria-label="Breadcrumb">
        <ol>
            <li><a href="{{ route('home') }}">Beranda</a></li>
            <li><a href="{{ route('tenders.index') }}">Tender Proyek</a></li>
            <li aria-current="page"><span>{{ $tender->title }}</span></li>
        </ol>
    </nav>
    <div class="profile tender-detail">
        <article class="cv">
            <div class="hazard" style="height:8px" aria-hidden="true"></div>
            <div class="cv-head">
                <div class="av co-logo" aria-hidden="true">@if ($c->logoUrl())<img src="{{ $c->logoUrl() }}" alt="">@else<i class="ph ph-buildings"></i>@endif</div>
                <div>
                    <span class="badge b-tender"><i class="ph ph-stack" aria-hidden="true"></i> Tender Proyek</span>
                    <h1 style="margin-top:8px">{{ $tender->title }}</h1>
                    <p><a class="textlink" href="{{ route('companies.show', $c) }}">{{ $c->name }}</a> · {{ $tender->location }}</p>
                    <p class="tender-project"><i class="ph ph-buildings" aria-hidden="true"></i> {{ $tender->project_name }}</p>
                </div>
            </div>
            <div class="cv-block">
                <div><span class="lbl">Tutup</span><span class="v">{{ $tender->closes_at->translatedFormat('j M Y') }}</span></div>
                <div><span class="lbl">Sisa waktu</span><x-tender-days :left="$left" /></div>
                <div><span class="lbl">Kebutuhan</span><span class="v">{{ $people }} orang</span></div>
                <div><span class="lbl">Posisi</span><span class="v">{{ $tender->positions->count() }} posisi</span></div>
            </div>
            <a class="btn btn-accent tender-jump" href="#posisi">Pilih posisi <i class="ph ph-arrow-down" aria-hidden="true"></i></a>

            <section class="cv-sec" aria-labelledby="tp-desc-h">
                <h2 id="tp-desc-h">Deskripsi proyek</h2>
                <p class="tender-desc">{{ $tender->description }}</p>
            </section>

            <section class="cv-sec" aria-labelledby="tp-how-h">
                <h2 id="tp-how-h">Cara melamar</h2>
                <ol class="tender-how">
                    <li><span class="mono" aria-hidden="true">1</span><div><b>Pilih posisi</b><p>Cek pendidikan, SKK, dan pengalaman tiap posisi di bawah.</p></div></li>
                    <li><span class="mono" aria-hidden="true">2</span><div><b>Lamar per posisi</b><p>Paling banyak {{ Tender::MAX_APPLICATIONS }} posisi di satu tender. Gratis untuk talenta.</p></div></li>
                    <li><span class="mono" aria-hidden="true">3</span><div><b>Pantau status</b><p>Perusahaan meninjau lamaran. Statusnya muncul di halaman Lamaran.</p></div></li>
                </ol>
            </section>

            <section class="cv-sec" id="posisi" aria-labelledby="tp-pos-h">
                <h2 id="tp-pos-h">Posisi yang dibuka</h2>
                <div class="tender-groups">
                @foreach (Tender::GROUPS as $gkey => $glabel)
                    @php $rows = $groups->get($gkey, collect()); @endphp
                    @continue($rows->isEmpty())
                    <section class="tender-group grp-{{ $gkey }}" aria-labelledby="tpg-{{ $gkey }}">
                        <header class="tender-group-h">
                            <span class="grp-mark" aria-hidden="true"><i class="ph {{ Tender::GROUP_META[$gkey]['icon'] }}"></i></span>
                            <h3 id="tpg-{{ $gkey }}">{{ $glabel }}</h3>
                            <span class="grp-count">{{ $rows->sum('quota') }} orang · {{ $rows->count() }} posisi</span>
                            <x-audience-badge :job="$rows->first()" />
                        </header>
                        <ul class="tp-list">
                            @foreach ($rows as $p)
                                @php
                                    $full = $p->isFull();
                                    $applied = in_array($p->id, $appliedIds, true);
                                    $blocked = $talent ? $p->audienceBlockedReason($talent) : null;
                                    $fit = $talent ? TenderFit::checks($p, $talent) : [];
                                    $pFilled = (int) $p->filled_count;
                                @endphp
                                <li @class(['tp-pos', 'is-full' => $full, 'is-applied' => $applied])>
                                    <div class="tp-pos-main">
                                        <h4>{{ $p->title }}</h4>
                                        <dl class="tp-req">
                                            <div><dt class="lbl">Pendidikan</dt><dd>{{ $p->education ?: 'Tidak disyaratkan' }}</dd></div>
                                            <div><dt class="lbl">SKK</dt><dd>{{ $p->skk_level ? (Tender::SKK_LEVELS[$p->skk_level] ?? $p->skk_level).' · '.$p->skk_field : 'Non SKK' }}</dd></div>
                                            <div><dt class="lbl">Pengalaman</dt><dd>{{ $p->experience_years ? $p->experience_years.' tahun' : 'Tidak disyaratkan' }}</dd></div>
                                        </dl>
                                        @if ($fit)
                                            <ul class="fit-chips" aria-label="Kecocokan dengan profil Anda">
                                                @foreach ($fit as $f)<li @class(['fit-chip', 'is-ok' => $f['ok']])><i class="ph {{ $f['ok'] ? 'ph-check-circle' : 'ph-minus-circle' }}" aria-hidden="true"></i> {{ $f['label'] }}</li>@endforeach
                                            </ul>
                                        @endif
                                    </div>
                                    <div class="tp-pos-side">
                                        <div class="tp-quota">
                                            <div class="tp-quota-h">
                                                @if ($full)
                                                    <span class="badge b-off"><i class="ph ph-lock-simple" aria-hidden="true"></i> Terisi</span>
                                                @else
                                                    <span class="badge b-ok"><i class="ph ph-door-open" aria-hidden="true"></i> Tersedia</span>
                                                @endif
                                                <span class="demo-note"><span class="mono">{{ $p->remainingSlots() }}</span> dari {{ $p->quota }} tersisa</span>
                                            </div>
                                            <div class="qbar" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $p->quota }}" aria-valuenow="{{ $pFilled }}" aria-label="Kuota {{ $p->title }} terisi"><span style="width:{{ $p->quota > 0 ? min(100, (int) round($pFilled / $p->quota * 100)) : 0 }}%"></span></div>
                                        </div>
                                        <div class="tp-act">
                                            @if ($applied)
                                                <a class="btn btn-sm btn-line" href="{{ route('talent.applications') }}"><i class="ph ph-check" aria-hidden="true"></i> Sudah melamar</a>
                                            @elseif ($full)
                                                <button type="button" class="btn btn-sm btn-line" disabled>Posisi terisi</button>
                                            @elseif ($user?->isCompany())
                                                <span class="demo-note">Khusus talenta</span>
                                            @elseif ($blocked)
                                                <button type="button" class="btn btn-sm btn-line" disabled aria-describedby="tp-why-{{ $p->id }}">Lamar posisi ini</button>
                                                <span class="demo-note" id="tp-why-{{ $p->id }}">{{ $blocked }}</span>
                                            @elseif ($isTalent && $limitReached)
                                                <button type="button" class="btn btn-sm btn-line" disabled aria-describedby="tp-why-{{ $p->id }}">Lamar posisi ini</button>
                                                <span class="demo-note" id="tp-why-{{ $p->id }}">Batas 2 posisi</span>
                                            @elseif ($isTalent)
                                                <button type="button" class="btn btn-sm btn-accent" @click="$store.apply.show({ id: {{ $p->id }}, title: @js($p->title), company: @js($c->name.' · '.$tender->title), url: @js(route('tenders.apply', [$tender, $p])) })">Lamar posisi ini</button>
                                            @else
                                                <button type="button" class="btn btn-sm btn-accent" @click="$store.auth.show({ tab: 'masuk', role: 'talenta', reason: 'Masuk sebagai talenta untuk melamar posisi tender ini. Gratis.' })">Lamar posisi ini</button>
                                            @endif
                                        </div>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
                </div>
            </section>

            @if ($c->about)
            <section class="cv-sec">
                <h2>Tentang {{ $c->name }}</h2>
                <p>{{ $c->about }}</p>
            </section>
            @endif
        </article>

        <aside class="side" aria-label="Ringkasan tender">
            <div class="card tender-summary">
                <div class="tsum-row"><span class="lbl">Tutup</span><span class="mono">{{ $tender->closes_at->translatedFormat('j M Y') }}</span></div>
                <div class="tsum-row"><span class="lbl">Sisa waktu</span><x-tender-days :left="$left" /></div>
                <div class="tsum-row"><span class="lbl">Kebutuhan</span><span class="mono">{{ $people }} orang</span></div>
                <div class="tsum-row"><span class="lbl">Posisi</span><span class="mono">{{ $tender->positions->count() }}</span></div>
                @if ($filled > 0)
                    <div class="tcd-progress" data-progress>
                        <div class="qbar" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $people }}" aria-valuenow="{{ $filled }}" aria-label="Orang terisi di tender ini"><span style="width:{{ $people > 0 ? min(100, (int) round($filled / $people * 100)) : 0 }}%"></span></div>
                        <span class="demo-note"><span class="mono">{{ $filled }}</span> dari {{ $people }} orang sudah terisi</span>
                    </div>
                @endif
                @if ($isTalent)
                    <div @class(['tender-note', 'is-warn' => $limitReached]) role="status">
                        <i class="ph {{ $limitReached ? 'ph-hand-palm' : 'ph-info' }}" aria-hidden="true"></i>
                        <div><b>{{ $limitReached ? 'Batas 2 posisi di tender ini sudah terpakai' : 'Lamar paling banyak 2 posisi di tender ini' }}</b>
                            <p>Anda sudah melamar {{ $appliedHere }} dari {{ Tender::MAX_APPLICATIONS }} posisi. Penanda kecocokan hanya informasi, tidak menghalangi lamaran.</p></div>
                    </div>
                @endif
                @if ($user?->isCompany())
                    <p class="demo-note">Melamar hanya untuk akun talenta.</p>
                @else
                    <a class="btn btn-accent" href="#posisi">Pilih posisi <i class="ph ph-arrow-down" aria-hidden="true"></i></a>
                @endif
                <button type="button" class="btn btn-line" x-data
                    @click="navigator.share ? navigator.share({ title: @js($tender->title), url: @js($url) }).catch(() => {}) : navigator.clipboard.writeText(@js($url)).then(() => window.kbToast && window.kbToast('Tautan tender disalin.'))">
                    <i class="ph ph-share-network" aria-hidden="true"></i> Bagikan tender
                </button>
            </div>
            <a class="card company-card" href="{{ route('companies.show', $c) }}">
                <span class="lbl">Perusahaan</span>
                <b>{{ $c->name }}</b>
                <span class="demo-note">{{ ucfirst(str_replace('_', ' ', $c->type)) }} · {{ $c->city }}</span>
                <span class="badge b-ok" style="justify-self:start"><i class="ph ph-seal-check" aria-hidden="true"></i> Terverifikasi</span>
            </a>
            <a class="back-link" href="{{ route('tenders.index') }}"><i class="ph ph-arrow-left" aria-hidden="true"></i> Semua tender</a>
        </aside>
    </div>
</div>
</x-layouts.app>
