<x-layouts.app title="Undangan Tim · Kabelota">
<div class="wrap" style="max-width:560px">
    <div class="page-h">
        <span class="lbl">Undangan tim</span>
        <h1>Bergabung dengan {{ $invite->company->name }}</h1>
        <p>Anggota tim bisa mengelola lowongan, pelamar, tawaran rekrut, dan Tender Proyek perusahaan ini.</p>
    </div>

    <div class="formcard stack" style="gap:14px">
        @switch ($state)
            @case('expired')
                <p role="alert"><b>Undangan ini sudah kedaluwarsa.</b> Minta pemilik akun {{ $invite->company->name }} mengirim undangan baru.</p>
                @break
            @case('blocked')
                <p role="alert"><b>Email {{ $invite->email }} sudah dipakai akun lain di Kabelota.</b> Akun itu tidak bisa bergabung dengan tim. Minta pemilik akun mengundang email lain.</p>
                @break
            @case('other')
                <p role="alert">Undangan ini untuk <b>{{ $invite->email }}</b>, sedangkan Anda masuk dengan akun lain. Keluar dulu, lalu buka lagi tautan di email.</p>
                <form method="post" action="{{ route('logout') }}">@csrf<button class="btn btn-line" type="submit"><i class="ph ph-sign-out" aria-hidden="true"></i> Keluar</button></form>
                @break
            @case('login')
                <p>Email <b>{{ $invite->email }}</b> sudah punya akun. Masuk dulu, lalu Anda kembali ke halaman ini untuk menerima undangan.</p>
                <a class="btn btn-ink" href="{{ route('login') }}"><i class="ph ph-sign-in" aria-hidden="true"></i> Masuk</a>
                @break
            @case('accept')
                <form method="post" action="{{ $action }}" class="stack" style="gap:12px">@csrf
                    <p>Anda masuk sebagai <b>{{ $invite->email }}</b>.</p>
                    <button class="btn btn-ink" type="submit"><i class="ph ph-check" aria-hidden="true"></i> Terima undangan</button>
                </form>
                @break
            @default
                <form method="post" action="{{ $action }}" class="stack" style="gap:12px" novalidate>@csrf
                    <div class="fld"><label for="iv-email">Email</label>
                        <input class="box" id="iv-email" type="email" value="{{ $invite->email }}" readonly aria-readonly="true"></div>
                    <div class="fld"><label for="iv-name">Nama lengkap</label>
                        <input class="box @error('name') is-err @enderror" id="iv-name" name="name" value="{{ old('name') }}" maxlength="120" autocomplete="name" required @error('name') aria-invalid="true" @enderror>
                        @error('name')<span class="err" role="alert">{{ $message }}</span>@enderror</div>
                    <div class="fld"><label for="iv-pass">Buat kata sandi</label>
                        <x-password-input id="iv-pass" name="password" autocomplete="new-password" :invalid="$errors->has('password')" />
                        @error('password')<span class="err" role="alert">{{ $message }}</span>@enderror</div>
                    <div class="fld"><label for="iv-pass2">Ulangi kata sandi</label>
                        <x-password-input id="iv-pass2" name="password_confirmation" autocomplete="new-password" /></div>
                    <label class="check-line"><input type="checkbox" name="consent" value="1" @checked(old('consent'))> Saya setuju data saya diproses sesuai <a class="textlink" href="{{ route('privacy') }}" target="_blank">Kebijakan Privasi</a>.</label>
                    @error('consent')<span class="err" role="alert">{{ $message }}</span>@enderror
                    <button class="btn btn-ink" type="submit"><i class="ph ph-user-plus" aria-hidden="true"></i> Buat akun dan bergabung</button>
                </form>
        @endswitch
    </div>
</div>
</x-layouts.app>
