@php($locked = $mine?->status === 'disetujui')
<x-layouts.app title="Tulis Testimoni · Kabelota">
<div class="wrap" style="max-width:720px">
    <div class="page-h">
        <h1>{{ $mine ? 'Testimoni saya' : 'Tulis testimoni' }}</h1>
        <p>Ceritakan pengalaman Anda memakai Kabelota. Admin membaca setiap testimoni sebelum tayang. Satu akun satu testimoni.</p>
    </div>

    @if ($mine)
        @if ($mine->status === 'menunggu')
            <div class="skk-notice is-wait" role="status"><i class="ph ph-hourglass-medium" aria-hidden="true"></i><div><b>Menunggu persetujuan admin</b><p>Anda masih bisa menyunting testimoni ini sampai admin memutuskan.</p></div></div>
        @elseif ($mine->status === 'ditolak')
            <div class="skk-notice is-bad" role="alert"><i class="ph ph-warning-circle" aria-hidden="true"></i><div><b>Belum bisa tayang</b><p>Alasan admin: {{ $mine->reject_reason }}</p><p>Sunting lalu kirim ulang.</p></div></div>
        @else
            <div class="skk-notice is-ok" role="status"><i class="ph ph-seal-check" aria-hidden="true"></i><div><b>Sudah tayang</b><p>Testimoni Anda tampil di <a class="textlink" href="{{ route('testimonials') }}">halaman Testimoni</a>. Untuk perubahan, hubungi admin lewat halaman Kontak.</p></div></div>
        @endif
    @endif

    <form method="post" action="{{ route('testimonials.store') }}" enctype="multipart/form-data" class="formcard stack" novalidate>
        @csrf
        <x-honeypot id="tm" />
        <fieldset @disabled($locked) class="stack" style="border:0;padding:0;margin:0;gap:18px;min-width:0">
            <div class="fld"><label for="tm-name">Nama</label>
                <input class="box @error('name') is-err @enderror" id="tm-name" name="name" value="{{ old('name', $mine?->name ?? $defaults['name']) }}" maxlength="120" required autocomplete="name">
                @error('name')<span class="err">{{ $message }}</span>@enderror</div>
            <div class="fld"><label for="tm-role">Peran yang ditampilkan</label>
                <input class="box @error('role') is-err @enderror" id="tm-role" name="role" value="{{ old('role', $mine?->role ?? $defaults['role']) }}" maxlength="160" required>
                @error('role')<span class="err">{{ $message }}</span>@enderror</div>
            <div class="fld"><label for="tm-rating">Skor</label>
                <select class="box @error('rating') is-err @enderror" id="tm-rating" name="rating" required>
                    @foreach ($ratings as $value => $label)
                        <option value="{{ $value }}" @selected((string) old('rating', $mine ? number_format((float) $mine->rating, 1, '.', '') : '5.0') === (string) $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('rating')<span class="err">{{ $message }}</span>@enderror</div>
            <div class="fld" x-data="{ n: {{ mb_strlen(old('quote', $mine?->quote ?? '')) }} }"><label for="tm-quote">Testimoni</label>
                <textarea class="box @error('quote') is-err @enderror" id="tm-quote" name="quote" rows="5" maxlength="280" required @input="n = $event.target.value.length">{{ old('quote', $mine?->quote) }}</textarea>
                <span class="demo-note"><span x-text="n">0</span>/280 karakter. Teks polos, tanpa tautan.</span>
                @error('quote')<span class="err">{{ $message }}</span>@enderror</div>
            <x-file-drop name="photo" id="tm-photo" label="Foto (opsional)" accept="image/jpeg,image/png,image/webp" placeholder="Pakai foto profil atau pilih foto lain"
                hint="JPG, PNG, atau WebP, maksimal 2 MB. Kosongkan untuk memakai foto profil atau logo Anda." :current="$mine?->photo_path" />
            @error('photo')<span class="err">{{ $message }}</span>@enderror
        </fieldset>
        @unless ($locked)
            <button type="submit" class="btn btn-ink" style="justify-self:start">{{ $mine ? 'Simpan dan kirim ulang' : 'Kirim untuk Persetujuan' }}</button>
        @endunless
    </form>
</div>
</x-layouts.app>
