{{-- Filled over needed per kelompok, then the total ($tender->positions loaded). --}}
@php($summary = \App\Support\TenderClosing::summary($tender))
<p class="tender-fill">
    <b>Terisi {{ $summary['total']['filled'] }} dari {{ $summary['total']['quota'] }} orang</b>
    @foreach (array_diff_key($summary, ['total' => true]) as $group => $row)
        <span class="grp-{{ $group }}"><i class="ph {{ \App\Models\Tender::GROUP_META[$group]['icon'] }}" aria-hidden="true"></i> {{ \App\Models\Tender::GROUP_META[$group]['short'] }} <span class="mono">{{ $row['filled'] }}/{{ $row['quota'] }}</span></span>
    @endforeach
</p>
