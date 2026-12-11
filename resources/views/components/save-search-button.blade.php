{{-- Pencarian tersimpan (saved_searches): saves the current /talenta query under a name. --}}
<div x-data="{ open: @js($errors->search->any()) }" style="display:contents">
    <button type="button" class="btn btn-line btn-sm" aria-haspopup="dialog" @click="open = true"><i class="ph ph-floppy-disk" aria-hidden="true"></i> Simpan pencarian</button>
    <template x-teleport="body">
    <div class="modal-bg" x-show="open" x-cloak x-transition.opacity @click.self="open = false" @keydown.escape.window="open = false">
        <form class="sheet" role="dialog" aria-modal="true" aria-labelledby="ss-h" method="post" action="{{ route('company.searches.store') }}" x-trap.noscroll="open">@csrf
            <input type="hidden" name="query" value="{{ request()->getQueryString() }}">
            <header>
                <span class="lbl">Pencarian tersimpan</span>
                <h2 id="ss-h">Simpan filter ini</h2>
            </header>
            <div class="content">
                <div class="fld"><label for="ss-name">Nama pencarian</label>
                    <input class="box @error('name', 'search') is-err @enderror" id="ss-name" name="name" maxlength="60" required value="{{ old('name') }}" placeholder="mis. Ahli Jalan di Palu" @error('name', 'search') aria-invalid="true" aria-describedby="ss-err" @enderror>
                    @error('name', 'search')<span class="err" id="ss-err" role="alert">{{ $message }}</span>@enderror</div>
                <p class="demo-note">Kami kirim email paling banyak sekali sehari bila ada talenta baru yang cocok. Kontak talenta tidak ikut di email.</p>
            </div>
            <footer>
                <button type="button" class="btn btn-line" @click="open = false">Batal</button>
                <button class="btn btn-ink" type="submit">Simpan</button>
            </footer>
        </form>
    </div>
    </template>
</div>
