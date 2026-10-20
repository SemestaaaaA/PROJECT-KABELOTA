<x-layouts.app title="Pencarian Tersimpan · Kabelota">
<div class="wrap" style="max-width:1000px">
    <div class="page-h">
        <h1>Pencarian tersimpan</h1>
        <p>Simpan filter di halaman Cari Talenta. Kami kirim email paling banyak sekali sehari bila ada talenta baru yang cocok, tanpa kontak talenta.</p>
    </div>
    <x-company-tabs />

    @if ($searches->isEmpty())
        <div class="empty empty-rich" style="margin-top:16px">
            <i class="ph ph-floppy-disk" aria-hidden="true"></i>
            <b>Belum ada pencarian tersimpan</b>
            <p>Atur filter di Cari Talenta, lalu tekan Simpan pencarian.</p>
            <div class="empty-actions"><a class="btn btn-line" href="{{ route('talents.index') }}">Cari talenta</a></div>
        </div>
    @else
        <p class="lf-count demo-note" role="status" style="margin-top:12px">{{ $searches->count() }} dari {{ \App\Models\SavedSearch::MAX }} pencarian</p>
        <ul class="ss-list">
            @foreach ($searches as $search)
                <li class="formcard ss-item" x-data="{ edit: @js($errors->getBag('rename-'.$search->id)->any()) }">
                    <div class="ss-main">
                        <div x-show="! edit">
                            <b>{{ $search->name }}</b>
                            @unless ($search->active)<span class="badge b-off">Email dijeda</span>@endunless
                            <p class="demo-note">{{ $search->summary() }}</p>
                            @if ($search->last_notified_at)<p class="demo-note">Email terakhir {{ $search->last_notified_at->translatedFormat('j M Y') }}</p>@endif
                        </div>
                        <form x-show="edit" x-cloak method="post" action="{{ route('company.searches.update', $search->id) }}" class="ss-rename">@csrf @method('patch')
                            <label class="sr-only" for="ss-n-{{ $search->id }}">Nama pencarian</label>
                            <input class="box" id="ss-n-{{ $search->id }}" name="name" maxlength="60" required value="{{ $search->name }}">
                            <button class="btn btn-ink btn-sm" type="submit">Simpan</button>
                            <button class="btn btn-line btn-sm" type="button" @click="edit = false">Batal</button>
                            @error('name', 'rename-'.$search->id)<span class="err" role="alert">{{ $message }}</span>@enderror
                        </form>
                    </div>
                    <div class="ss-actions">
                        <a class="btn btn-ink btn-sm" href="{{ route('company.searches.run', $search->id) }}"><i class="ph ph-play" aria-hidden="true"></i> Jalankan</a>
                        <button class="btn btn-line btn-sm" type="button" @click="edit = true" x-show="! edit" aria-label="Ganti nama {{ $search->name }}"><i class="ph ph-pencil-simple" aria-hidden="true"></i> Ganti nama</button>
                        <form method="post" action="{{ route('company.searches.update', $search->id) }}">@csrf @method('patch')
                            <input type="hidden" name="active" value="{{ $search->active ? 0 : 1 }}">
                            <button class="btn btn-line btn-sm" type="submit" aria-pressed="{{ $search->active ? 'false' : 'true' }}"><i class="ph {{ $search->active ? 'ph-pause' : 'ph-bell-ringing' }}" aria-hidden="true"></i> {{ $search->active ? 'Jeda email' : 'Aktifkan email' }}</button>
                        </form>
                        <form method="post" action="{{ route('company.searches.destroy', $search->id) }}" onsubmit="return confirm(@js('Hapus pencarian '.$search->name.'?'))">@csrf @method('delete')
                            <button class="btn btn-line btn-sm" type="submit" aria-label="Hapus {{ $search->name }}"><i class="ph ph-trash" aria-hidden="true"></i> Hapus</button>
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</div>
</x-layouts.app>
