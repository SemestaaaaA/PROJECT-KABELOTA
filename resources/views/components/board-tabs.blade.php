@props(['active', 'tenderCount' => null])
{{-- Lowongan | Tender Proyek switch above the lists (war_tender). --}}
<nav class="board-tabs" aria-label="Jenis kesempatan">
    <a href="{{ route('jobs.index') }}" @class(['board-tab', 'is-active' => $active === 'lowongan']) @if ($active === 'lowongan') aria-current="page" @endif>
        <i class="ph ph-briefcase" aria-hidden="true"></i> Lowongan
    </a>
    <a href="{{ route('tenders.index') }}" @class(['board-tab', 'is-active' => $active === 'tender']) @if ($active === 'tender') aria-current="page" @endif>
        <i class="ph ph-stack" aria-hidden="true"></i> Tender Proyek
        @if ($tenderCount)<span class="board-count mono" aria-label="{{ $tenderCount }} tender tayang">{{ $tenderCount }}</span>@endif
    </a>
</nav>
