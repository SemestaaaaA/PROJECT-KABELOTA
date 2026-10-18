@php
    use App\Models\Tender;
    use App\Support\TenderFit;

    $user = auth()->user();
    $isTalent = $user?->isTalent();
    $left = $tender->daysLeft();
    $limitReached = $appliedHere >= Tender::MAX_APPLICATIONS;
@endphp
<x-layouts.app :title="$tender->title.' · Tender Proyek · Kabelota'">
<div class="wrap">
    <a class="back-link" href="{{ route('tenders.index') }}"><i class="ph ph-arrow-left" aria-hidden="true"></i> Tender Proyek</a>
    <div class="page-h tender-head">
        <span class="badge b-tender"><i class="ph ph-stack" aria-hidden="true"></i> Tender Proyek</span>
        <h1>{{ $tender->title }}</h1>
        <p class="tender-meta">
            <span><i class="ph ph-buildings" aria-hidden="true"></i> {{ $tender->project_name }}</span>
            <span><i class="ph ph-briefcase" aria-hidden="true"></i> <a class="textlink" href="{{ route('companies.show', $tender->company) }}">{{ $tender->company->name }}</a></span>
            <span><i class="ph ph-map-pin" aria-hidden="true"></i> {{ $tender->location }}</span>
            <span><i class="ph ph-calendar-x" aria-hidden="true"></i> Tutup {{ $tender->closes_at->translatedFormat('j M Y') }} ({{ $left === 0 ? 'hari ini' : $left.' hari lagi' }})</span>
            <span><i class="ph ph-users" aria-hidden="true"></i> {{ $tender->positions->sum('quota') }} orang dalam {{ $tender->positions->count() }} posisi</span>
        </p>
    </div>

    @if ($isTalent)
        <div @class(['tender-note', 'is-warn' => $limitReached]) role="status">
            <i class="ph {{ $limitReached ? 'ph-hand-palm' : 'ph-info' }}" aria-hidden="true"></i>
            <div><b>{{ $limitReached ? 'Batas 2 posisi di tender ini sudah terpakai' : 'Lamar paling banyak 2 posisi di tender ini' }}</b>
                <p>Anda sudah melamar {{ $appliedHere }} dari {{ Tender::MAX_APPLICATIONS }} posisi. Penanda kecocokan hanya informasi, tidak menghalangi lamaran.</p></div>
        </div>
    @endif

    <div class="tender-main" style="margin-top:24px">
        <section class="formcard tender-card" aria-labelledby="tp-desc-h">
            <h2 class="tender-sec-h" id="tp-desc-h">Deskripsi</h2>
            <p class="tender-desc">{{ $tender->description }}</p>
        </section>

        @foreach (Tender::GROUPS as $gkey => $glabel)
            @php
                $rows = $groups->get($gkey, collect());
            @endphp
            @continue($rows->isEmpty())
            <section class="tender-group grp-{{ $gkey }}" aria-labelledby="tpg-{{ $gkey }}">
                <header class="tender-group-h">
                    <span class="grp-mark" aria-hidden="true"><i class="ph {{ Tender::GROUP_META[$gkey]['icon'] }}"></i></span>
                    <h2 id="tpg-{{ $gkey }}">{{ $glabel }}</h2>
                    <span class="grp-count">{{ $rows->sum('quota') }} orang · {{ $rows->count() }} posisi</span>
                    <x-audience-badge :job="$rows->first()" />
                </header>
                <table class="tp-table tp-pub">
                    <caption class="sr-only">{{ $glabel }}</caption>
                    <thead><tr><th scope="col">Posisi</th><th scope="col">Pendidikan</th><th scope="col">SKK</th><th scope="col" class="num">Pengalaman</th><th scope="col" class="num">Kuota</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Lamar</span></th></tr></thead>
                    <tbody>
                        @foreach ($rows as $p)
                            @php
                                $full = $p->isFull();
                                $applied = in_array($p->id, $appliedIds, true);
                                $blocked = $talent ? $p->audienceBlockedReason($talent) : null;
                                $fit = $talent ? TenderFit::checks($p, $talent) : [];
                            @endphp
                            <tr>
                                <td class="tp-cell-title" data-label="Posisi">{{ $p->title }}
                                    @if ($fit)
                                        <ul class="fit-chips" aria-label="Kecocokan dengan profil Anda">
                                            @foreach ($fit as $f)<li @class(['fit-chip', 'is-ok' => $f['ok']])><i class="ph {{ $f['ok'] ? 'ph-check-circle' : 'ph-minus-circle' }}" aria-hidden="true"></i> {{ $f['label'] }}</li>@endforeach
                                        </ul>
                                    @endif
                                </td>
                                <td data-label="Pendidikan">{{ $p->education ?: 'Tidak disyaratkan' }}</td>
                                <td data-label="SKK">{{ $p->skk_level ? (Tender::SKK_LEVELS[$p->skk_level] ?? $p->skk_level).' · '.$p->skk_field : 'Non SKK' }}</td>
                                <td class="num" data-label="Pengalaman">{{ $p->experience_years ? $p->experience_years.' tahun' : 'Tidak disyaratkan' }}</td>
                                <td class="num" data-label="Kuota"><span><span class="mono">{{ $p->quota }}</span> orang</span></td>
                                <td data-label="Status"><div>
                                    @if ($full)
                                        <span class="badge b-off"><i class="ph ph-lock-simple" aria-hidden="true"></i> Terisi</span>
                                    @else
                                        <span class="badge b-ok"><i class="ph ph-door-open" aria-hidden="true"></i> Tersedia</span> <span class="tp-left">sisa {{ $p->remainingSlots() }}</span>
                                    @endif
                                </div></td>
                                <td class="tp-act" data-label="">
                                    @if ($applied)
                                        <a class="btn btn-sm btn-line" href="{{ route('talent.applications') }}"><i class="ph ph-check" aria-hidden="true"></i> Sudah melamar</a>
                                    @elseif ($full)
                                        <button type="button" class="btn btn-sm btn-line" disabled>Posisi terisi</button>
                                    @elseif ($user?->isCompany())
                                        <span class="demo-note">Khusus talenta</span>
                                    @elseif ($blocked)
                                        <span class="demo-note" id="tp-why-{{ $p->id }}">{{ $blocked }}</span>
                                        <button type="button" class="btn btn-sm btn-line" disabled aria-describedby="tp-why-{{ $p->id }}">Lamar posisi ini</button>
                                    @elseif ($isTalent && $limitReached)
                                        <span class="demo-note" id="tp-why-{{ $p->id }}">Batas 2 posisi</span>
                                        <button type="button" class="btn btn-sm btn-line" disabled aria-describedby="tp-why-{{ $p->id }}">Lamar posisi ini</button>
                                    @elseif ($isTalent)
                                        <button type="button" class="btn btn-sm btn-accent" @click="$store.apply.show({ id: {{ $p->id }}, title: @js($p->title), company: @js($tender->company->name.' · '.$tender->title), url: @js(route('tenders.apply', [$tender, $p])) })">Lamar posisi ini</button>
                                    @else
                                        <button type="button" class="btn btn-sm btn-accent" @click="$store.auth.show({ tab: 'masuk', role: 'talenta', reason: 'Masuk sebagai talenta untuk melamar posisi tender ini. Gratis.' })">Lamar posisi ini</button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endforeach
    </div>
</div>
</x-layouts.app>
