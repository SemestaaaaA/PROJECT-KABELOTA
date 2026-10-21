@php($filtered = $filters['q'] !== '' || $filters['lokasi'] || $filters['kelompok'] || $filters['bidang'])
<x-layouts.app title="Tender Proyek · Kabelota">
<div class="wrap">
    <div class="page-h">
        <h1>Tender Proyek</h1>
        <p>Proyek besar yang mencari banyak tenaga sekaligus. Pilih posisi yang sesuai, lalu lamar per posisi. Gratis untuk talenta.</p>
        <x-board-create-actions active="tender" />
    </div>
    <x-board-tabs active="tender" />
    <form method="get" action="{{ route('tenders.index') }}" @class(['tender-filters', 'is-guest' => auth()->guest()]) role="search" aria-label="Saring tender" x-data @change="$el.requestSubmit()">
        <div class="fld tf-q"><label for="tq">Cari tender</label>
            <div class="box-icon"><i class="ph ph-magnifying-glass" aria-hidden="true"></i><input class="box" id="tq" name="q" type="search" value="{{ $filters['q'] }}" maxlength="80" placeholder="{{ auth()->guest() ? 'mis. jalan, irigasi' : 'mis. RSUD, jalan, irigasi' }}"></div></div>
        <div class="fld"><label for="tlokasi">Lokasi</label>
            <select class="box" id="tlokasi" name="lokasi"><option value="">Seluruh Sulawesi Tengah</option>
                @foreach (config('kabelota.locations') as $l)<option @selected($filters['lokasi'] === $l)>{{ $l }}</option>@endforeach
            </select></div>
        @auth<div class="fld"><label for="tkelompok">Kelompok</label>
            <select class="box" id="tkelompok" name="kelompok"><option value="">Semua kelompok</option>
                @foreach (\App\Models\Tender::GROUP_META as $key => $meta)<option value="{{ $key }}" @selected($filters['kelompok'] === $key)>{{ $meta['short'] }}</option>@endforeach
            </select></div>
        <div class="fld"><label for="tbidang">Bidang SKK</label>
            <select class="box" id="tbidang" name="bidang"><option value="">Semua bidang</option>
                @foreach (array_diff(\App\Support\TenderPositions::options('skk_field'), [\App\Support\TenderPositions::NON_SKK]) as $b)<option @selected($filters['bidang'] === $b)>{{ $b }}</option>@endforeach
            </select></div>@endauth
        <button class="btn btn-ink tf-go" type="submit"><i class="ph ph-funnel" aria-hidden="true"></i> Cari</button>
    </form>

    @if ($tenders->isEmpty())
        <div class="empty tender-empty">
            <span class="tender-empty-ic" aria-hidden="true"><i class="ph ph-stack"></i></span>
            <b>Belum ada tender yang cocok</b>
            <p>{{ $filtered ? 'Coba lokasi, kelompok, atau bidang lain.' : 'Tender baru tayang setelah diperiksa admin. Sementara itu, lihat lowongan biasa.' }}</p>
            <div class="tender-empty-act">
                @if ($filtered)<a class="btn btn-line" href="{{ route('tenders.index') }}"><i class="ph ph-x" aria-hidden="true"></i> Hapus filter</a>@endif
                <a class="btn btn-ink" href="{{ route('jobs.index') }}">Lihat lowongan</a>
            </div>
        </div>
    @else
        <div class="tender-count">
            <p><span class="mono">{{ $tenders->total() }}</span> tender tayang{{ $filtered ? ' sesuai filter' : '' }}</p>
            @if ($filtered)<a class="textlink" href="{{ route('tenders.index') }}">Hapus filter</a>@endif
        </div>
        <h2 class="sr-only">Daftar tender proyek</h2>
        <div class="tender-grid">
            @foreach ($tenders as $tender)
                @if (auth()->guest() && $loop->index >= \App\Http\Controllers\JobPostingController::GUEST_FULL)<x-guest-locked-card :title="$tender->title" kind="tender" />@else<x-tender-card :tender="$tender" />@endif
            @endforeach
        </div>
    @endif
    @guest
        @if ($tenders->total() > \App\Http\Controllers\JobPostingController::GUEST_FULL)<x-guest-more text="Tamu melihat 3 tender teratas. Masuk untuk membuka semua Tender Proyek, posisi, dan halaman berikutnya." />@endif
    @else
        {{ $tenders->links('pagination::kabelota') }}
    @endguest
</div>
</x-layouts.app>
