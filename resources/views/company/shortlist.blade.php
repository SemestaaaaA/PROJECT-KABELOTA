@php($compare = \App\Support\Package::has('compare_talents'))
<x-layouts.app title="Shortlist · Kabelota">
<div class="wrap" style="max-width:1000px">
    <div class="page-h">
        <h1>Shortlist</h1>
        <p>Talenta yang Anda simpan untuk ditinjau. Catatan hanya terlihat oleh tim perusahaan Anda. Kontak talenta tetap terkunci sampai talenta menerima tawaran rekrut.</p>
    </div>
    <x-company-tabs />

    @if ($total)
        <x-list-filters id="sl-form" action="{{ route('company.shortlist') }}" label="Saring shortlist" :filtered="$filtered">
            <input type="hidden" name="urut" value="{{ $sort }}"><input type="hidden" name="arah" value="{{ $dir }}">
            <div class="fld lf-q"><label for="sl-q">Cari</label>
                <div class="box-icon"><i class="ph ph-magnifying-glass" aria-hidden="true"></i><input class="box" type="search" id="sl-q" name="q" value="{{ $filters['q'] }}" maxlength="100" placeholder="Nama atau keahlian"></div></div>
            <div class="fld"><label for="sl-status">Ketersediaan</label>
                <select class="box" id="sl-status" name="status">
                    <option value="">Semua</option>
                    @foreach (\App\Enums\Availability::cases() as $a)<option value="{{ $a->value }}" @selected($filters['status'] === $a->value)>{{ $a->label() }}</option>@endforeach
                </select></div>
            <div class="lf-actions">
                <button class="btn btn-ink" type="submit"><i class="ph ph-funnel" aria-hidden="true"></i> Terapkan</button>
                @if ($filtered)<a class="btn btn-line" href="{{ route('company.shortlist', ['urut' => $sort, 'arah' => $dir]) }}">Hapus filter</a>@endif
            </div>
        </x-list-filters>
        <p class="lf-count demo-note" role="status">{{ $items->total() }} dari {{ $total }} talenta (maksimal {{ \App\Models\TalentShortlist::MAX }})</p>
    @endif

    @if ($items->isEmpty())
        <div class="empty empty-rich" style="margin-top:16px">
            <i class="ph {{ $filtered ? 'ph-funnel-x' : 'ph-bookmark-simple' }}" aria-hidden="true"></i>
            <b>{{ $filtered ? 'Tidak ada talenta yang cocok' : 'Shortlist masih kosong' }}</b>
            <p>{{ $filtered ? 'Coba kata kunci atau ketersediaan lain.' : 'Tekan tombol Shortlist di kartu atau profil talenta untuk menyimpannya di sini.' }}</p>
            <div class="empty-actions"><a class="btn btn-line" href="{{ $filtered ? route('company.shortlist') : route('talents.index') }}">{{ $filtered ? 'Hapus filter' : 'Cari talenta' }}</a></div>
        </div>
    @else
        <div x-data="{ picked: [] }">
            @if ($compare)
                <form id="compare-form" method="get" action="{{ route('company.compare') }}" class="cmp-bar" style="margin-top:12px">
                    <span class="demo-note" aria-live="polite"><span x-text="picked.length">0</span> dari {{ \App\Http\Controllers\CompareTalentsController::MAX }} dipilih</span>
                    <button class="btn btn-ink btn-sm" type="submit" :disabled="picked.length < 2" disabled><i class="ph ph-columns" aria-hidden="true"></i> Bandingkan</button>
                </form>
            @endif
            <div class="tlist-wrap" style="margin-top:12px">
                <table class="tlist sl-table">
                    <thead><tr>
                        @if ($compare)<th><span class="sr-only">Pilih untuk dibandingkan</span></th>@endif
                        <x-sort-th key="nama" label="Talenta" :sort="$sort" :dir="$dir" />
                        <th>Pendidikan dan SKK</th>
                        <th>Ketersediaan</th>
                        <th>Catatan</th>
                        <x-sort-th key="ditambahkan" label="Disimpan" :sort="$sort" :dir="$dir" first="desc" />
                        <th><span class="sr-only">Aksi</span></th>
                    </tr></thead>
                    <tbody>
                    @foreach ($items as $item)
                        @php($t = $item->talent)
                        <tr>
                            @if ($compare)
                                <td><input type="checkbox" class="cmp-check" name="ids[]" value="{{ $t->id }}" form="compare-form" x-model="picked" aria-label="Bandingkan {{ $t->name }}"
                                    :disabled="picked.length >= {{ \App\Http\Controllers\CompareTalentsController::MAX }} && ! picked.includes('{{ $t->id }}')"></td>
                            @endif
                            <td><a href="{{ route('talents.show', $t) }}"><b>{{ $t->name }}</b></a><div class="demo-note">{{ $t->headline }}</div></td>
                            <td>@if ($edu = $t->highestEducation()){{ $edu->label() }}@else<span class="demo-note">-</span>@endif
                                @if ($t->primaryCertification)<div style="margin-top:4px"><x-jenjang :level="$t->primaryCertification->jenjang" /> @if (\App\Support\Package::has('skk_verification'))<x-skk-badge :talent="$t" />@endif</div>@endif</td>
                            <td><x-avail-badge :status="$t->availability" /></td>
                            <td>
                                <form method="post" action="{{ route('company.shortlist.note', $item->id) }}" class="sl-note">@csrf @method('patch')
                                    <label class="sr-only" for="sl-n-{{ $item->id }}">Catatan untuk {{ $t->name }}</label>
                                    <input class="box" id="sl-n-{{ $item->id }}" name="note" maxlength="200" value="{{ $item->note }}" placeholder="Tambah catatan">
                                    <button class="btn btn-line btn-sm" type="submit" aria-label="Simpan catatan {{ $t->name }}"><i class="ph ph-floppy-disk" aria-hidden="true"></i></button>
                                </form>
                            </td>
                            <td class="mono">{{ $item->created_at->translatedFormat('j M Y') }}</td>
                            <td class="sl-actions">
                                <a class="btn btn-accent btn-sm" href="{{ route('talents.show', [$t, 'rekrut' => 1]) }}">Ajukan Rekrut</a>
                                <x-shortlist-button :talent="$t" :on="true" />
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div style="margin-top:16px">{{ $items->links() }}</div>
    @endif
</div>
</x-layouts.app>
