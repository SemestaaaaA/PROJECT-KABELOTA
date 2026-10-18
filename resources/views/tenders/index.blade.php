<x-layouts.app title="Tender Proyek · Kabelota">
<div class="wrap">
    <div class="page-h">
        <h1>Tender Proyek</h1>
        <p>Proyek besar yang mencari banyak tenaga sekaligus. Pilih posisi yang sesuai, lalu lamar per posisi. Gratis untuk talenta.</p>
    </div>
    <x-board-tabs active="tender" />
    <form method="get" action="{{ route('tenders.index') }}" class="toolbar" style="margin-top:20px;justify-content:flex-start" x-data @change="$el.requestSubmit()">
        <div class="fld" style="min-width:220px;flex:1;max-width:360px"><label for="tq">Cari tender</label><input class="box" id="tq" name="q" value="{{ $filters['q'] }}" maxlength="80" placeholder="mis. RSUD, jalan, irigasi"></div>
        <div class="fld"><label for="tlokasi">Lokasi</label>
            <select class="box" id="tlokasi" name="lokasi"><option value="">Seluruh Sulawesi Tengah</option>
                @foreach (config('kabelota.locations') as $l)<option @selected($filters['lokasi'] === $l)>{{ $l }}</option>@endforeach
            </select></div>
        <div class="fld"><label for="tkelompok">Kelompok</label>
            <select class="box" id="tkelompok" name="kelompok"><option value="">Semua kelompok</option>
                @foreach (\App\Models\Tender::GROUP_META as $key => $meta)<option value="{{ $key }}" @selected($filters['kelompok'] === $key)>{{ $meta['short'] }}</option>@endforeach
            </select></div>
        <div class="fld"><label for="tbidang">Bidang SKK</label>
            <select class="box" id="tbidang" name="bidang"><option value="">Semua bidang</option>
                @foreach (array_diff(\App\Support\TenderPositions::options('skk_field'), [\App\Support\TenderPositions::NON_SKK]) as $b)<option @selected($filters['bidang'] === $b)>{{ $b }}</option>@endforeach
            </select></div>
        <button class="btn btn-ink" type="submit" style="align-self:end">Cari</button>
    </form>

    @if ($tenders->isEmpty())
        <div class="empty" style="margin-top:12px"><b style="display:block;color:var(--ink);font-size:17px;margin-bottom:6px">Belum ada tender yang cocok</b>Coba lokasi atau kelompok lain, atau lihat <a class="textlink" href="{{ route('jobs.index') }}">lowongan biasa</a>.</div>
    @else
        <h2 class="sr-only">Daftar tender proyek</h2>
        <div class="jobs" style="grid-template-columns:repeat(auto-fill,minmax(320px,1fr))">
            @foreach ($tenders as $tender)<x-tender-card :tender="$tender" />@endforeach
        </div>
    @endif
    {{ $tenders->links('pagination::kabelota') }}
</div>
</x-layouts.app>
