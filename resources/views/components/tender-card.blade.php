@props(['tender'])
@php
    use App\Models\Tender;
    $positions = $tender->positions;
    $groups = $positions->pluck('group')->unique();
    $left = $tender->daysLeft();
@endphp
<article class="job tender-pub">
    <div class="body">
        <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:center">
            <span class="badge b-tender"><i class="ph ph-stack" aria-hidden="true"></i> Tender Proyek</span>
            <span class="lbl">Tutup {{ $tender->closes_at->translatedFormat('j M Y') }}</span>
        </div>
        <h3><a href="{{ route('tenders.show', $tender) }}">{{ $tender->title }}</a></h3>
        <p class="tender-pub-project">{{ $tender->project_name }}</p>
        <p class="co job-co">
            <span class="mini-logo" aria-hidden="true">@if ($tender->company->logoUrl())<img src="{{ $tender->company->logoUrl() }}" alt="">@else{{ mb_substr($tender->company->name, 0, 1) }}@endif</span>
            <a href="{{ route('companies.show', $tender->company) }}">{{ $tender->company->name }}</a> · {{ $tender->location }}
        </p>
        <ul class="tender-pub-groups" aria-label="Kelompok">
            @foreach (Tender::GROUPS as $key => $label)
                @if ($groups->contains($key))
                    <li class="grp-chip grp-{{ $key }}"><i class="ph {{ Tender::GROUP_META[$key]['icon'] }}" aria-hidden="true"></i> {{ Tender::GROUP_META[$key]['short'] }}</li>
                @endif
            @endforeach
        </ul>
    </div>
    <div class="foot">
        <span class="tender-pub-count">{{ $positions->sum('quota') }} orang · {{ $positions->count() }} posisi · {{ $left === 0 ? 'tutup hari ini' : $left.' hari lagi' }}</span>
        <a class="btn btn-sm btn-ink" href="{{ route('tenders.show', $tender) }}">Lihat posisi</a>
    </div>
</article>
