@props(['tender'])
@php
    use App\Models\Tender;
    $positions = $tender->positions;
    $perGroup = $positions->groupBy('group')->map->sum('quota');
    $people = (int) $positions->sum('quota');
    $filled = (int) $positions->sum('filled_count');
    $pct = $people > 0 ? min(100, (int) round($filled / $people * 100)) : 0;
    $left = $tender->daysLeft();
    $pill = ['ahli' => 'Ahli', 'sub_ahli' => 'Sub Prof', 'pendukung' => 'Pendukung'];
    $co = $tender->company;
@endphp
<article class="job tender-pub" data-job-full>
    <div class="tcd-band">
        <span class="tcd-kind"><i class="ph ph-stack" aria-hidden="true"></i> Tender Proyek</span>
        <x-tender-days :left="$left" class="tcd-left" />
    </div>
    <div class="body">
        <p class="tcd-co">
            <span class="co-logo tcd-logo" aria-hidden="true">@if ($co->logoUrl())<img src="{{ $co->logoUrl() }}" alt="">@else{{ mb_substr($co->name, 0, 1) }}@endif</span>
            <span class="tcd-co-t">
                <a href="{{ route('companies.show', $co) }}">{{ $co->name }}</a>
                <span><i class="ph ph-map-pin" aria-hidden="true"></i> {{ $tender->location }}</span>
            </span>
        </p>
        <h3><a href="{{ route('tenders.show', $tender) }}">{{ $tender->title }}</a></h3>
        @auth
        <p class="tender-pub-project"><i class="ph ph-buildings" aria-hidden="true"></i> {{ $tender->project_name }}</p>

        <div class="tcd-total">
            <span class="tcd-big">{{ $people }} orang</span>
            <span class="tcd-sub">dalam {{ $positions->count() }} posisi</span>
        </div>
        <ul class="tcd-groups" aria-label="Kebutuhan per kelompok">
            @foreach (Tender::GROUPS as $key => $label)
                @php $n = (int) ($perGroup[$key] ?? 0); @endphp
                <li @class(['grp-pill', 'grp-'.$key, 'is-zero' => $n === 0]) title="{{ $label }}">
                    <i class="ph {{ Tender::GROUP_META[$key]['icon'] }}" aria-hidden="true"></i>
                    <span class="grp-pill-l">{{ $pill[$key] }}</span>
                    <b class="mono">{{ $n }}<span class="sr-only"> orang</span></b>
                </li>
            @endforeach
        </ul>
        @if ($filled > 0)
            <div class="tcd-progress" data-progress>
                <div class="qbar" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $people }}" aria-valuenow="{{ $filled }}" aria-label="Orang terisi di tender ini"><span style="width:{{ $pct }}%"></span></div>
                <span class="demo-note"><span class="mono">{{ $filled }}</span> dari {{ $people }} orang sudah terisi</span>
            </div>
        @endif
        @endauth
    </div>
    <div class="foot">
        <span><i class="ph ph-calendar-blank" aria-hidden="true"></i> Tutup {{ $tender->closes_at->translatedFormat('j M Y') }}</span>
        <a class="btn btn-sm btn-ink tcd-cta" href="{{ route('tenders.show', $tender) }}" aria-label="Lihat tender {{ $tender->title }}">Lihat tender <i class="ph ph-arrow-right" aria-hidden="true"></i></a>
    </div>
</article>
