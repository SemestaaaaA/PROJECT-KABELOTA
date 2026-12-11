<x-layouts.app title="Lowongan · Kabelota">
<div class="wrap">
    <div class="page-h">
        <h1>Lowongan</h1>
        <p>Lowongan dari perusahaan konstruksi dan konsultan di Sulawesi Tengah. Melamar gratis untuk talenta.</p>
        <x-board-create-actions active="lowongan" />
    </div>
    @feature('war_tender')<x-board-tabs active="lowongan" :tender-count="$tenderCount" />@endfeature
    <form method="get" action="{{ route('jobs.index') }}" class="toolbar" style="margin-top:24px;justify-content:flex-start" x-data @change="$el.requestSubmit()">
        <div class="fld" style="min-width:240px;flex:1;max-width:360px"><label for="q">Posisi</label><input class="box" id="q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="mis. site engineer"></div>
        <div class="fld"><label for="lokasi">Lokasi</label>
            <select class="box" id="lokasi" name="lokasi"><option value="">Seluruh Sulawesi Tengah</option>
                @foreach (config('kabelota.locations') as $l)<option @selected(($filters['lokasi'] ?? '') === $l)>{{ $l }}</option>@endforeach
            </select></div>
        <div class="fld"><label for="konsentrasi">Konsentrasi</label>
            <select class="box" id="konsentrasi" name="konsentrasi"><option value="">Semua</option>
                @foreach (config('kabelota.concentrations') as $k)<option @selected(($filters['konsentrasi'] ?? '') === $k)>{{ $k }}</option>@endforeach
            </select></div>
        <div class="fld"><label for="paket">Jenis</label>
            <select class="box" id="paket" name="paket"><option value="">Semua</option>
                @foreach (\App\Support\JobPrices::packages() as $key => $pkg)<option value="{{ $key }}" @selected(($filters['paket'] ?? '') === $key)>{{ $pkg['label'] }}</option>@endforeach
            </select></div>
        <div class="fld"><label for="untuk">Bisa dilamar</label>
            <select class="box" id="untuk" name="untuk"><option value="">Semua talenta</option>
                @foreach (['mahasiswa' => 'Mahasiswa', 'alumni' => 'Alumni'] as $key => $label)<option value="{{ $key }}" @selected(($filters['untuk'] ?? '') === $key)>{{ $label }}</option>@endforeach
            </select></div>
        <button class="btn btn-ink" type="submit" style="align-self:end">Cari</button>
    </form>

    @if ($jobs->isEmpty())
        <div class="empty" style="margin-top:12px"><b style="display:block;color:var(--ink);font-size:17px;margin-bottom:6px">Belum ada lowongan yang cocok</b>Coba lokasi lain atau kosongkan kata kunci.</div>
    @else
        <h2 class="sr-only">Daftar lowongan</h2>
        <div class="jobs" data-skeleton="job:6" style="grid-template-columns:repeat(auto-fill,minmax(320px,1fr))">
            @foreach ($jobs as $job)
                @if (auth()->guest() && $loop->index >= \App\Http\Controllers\JobPostingController::GUEST_FULL)<x-guest-locked-card :title="$job->title" kind="lowongan" />@else<x-job-card :job="$job" />@endif
            @endforeach
        </div>
    @endif
    @guest
        @if ($jobs->total() > \App\Http\Controllers\JobPostingController::GUEST_FULL)<x-guest-more text="Tamu melihat 3 lowongan teratas. Masuk untuk membuka semua lowongan, detail, dan halaman berikutnya." />@endif
    @else
        {{ $jobs->links('pagination::kabelota') }}
    @endguest
</div>
</x-layouts.app>
