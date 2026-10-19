<x-layouts.app title="Tim Perusahaan · Kabelota">
<div class="wrap" style="max-width:1000px">
    <div class="page-h">
        <h1>Tim perusahaan</h1>
        <p>Undang rekan HRD untuk mengelola lowongan, pelamar, tawaran rekrut, dan Tender Proyek bersama Anda. Profil perusahaan, kredit, dan tim tetap dipegang pemilik akun.</p>
    </div>
    <x-company-tabs />

    <div class="addon-grid">
        <form method="post" action="{{ route('company.team.invite') }}" class="formcard stack" style="gap:12px" novalidate>
            @csrf
            <h2 class="lbl">Undang anggota</h2>
            <div class="fld"><label for="tm-email">Email rekan kerja</label>
                <input class="box @error('email', 'invite') is-err @enderror" id="tm-email" name="email" type="email" autocomplete="off" inputmode="email" maxlength="120" value="{{ old('email') }}" placeholder="nama@perusahaan.co.id" @error('email', 'invite') aria-invalid="true" aria-describedby="tm-email-err" @enderror required>
                @error('email', 'invite')<span class="err" id="tm-email-err" role="alert">{{ $message }}</span>@enderror</div>
            <p class="demo-note">Undangan berlaku {{ \App\Models\CompanyMember::EXPIRES_DAYS }} hari. Terpakai <b class="mono">{{ $used }}</b> dari {{ \App\Models\CompanyMember::MAX }} kursi anggota.</p>
            <button class="btn btn-ink" type="submit" @disabled($used >= \App\Models\CompanyMember::MAX)><i class="ph ph-paper-plane-tilt" aria-hidden="true"></i> Kirim undangan</button>
        </form>

        <div class="tlist-wrap">
            <table class="tlist">
                <caption class="sr-only">Anggota tim {{ $company->name }}</caption>
                <thead><tr><th>Anggota</th><th>Peran</th><th>Status</th><th><span class="sr-only">Aksi</span></th></tr></thead>
                <tbody>
                    <tr>
                        <td><b>{{ $owner->name }}</b><div class="demo-note">{{ $owner->email }}</div></td>
                        <td>Pemilik</td>
                        <td><span class="badge b-ok">Aktif</span></td>
                        <td></td>
                    </tr>
                    @foreach ($members as $member)
                        <tr>
                            <td><b>{{ $member->user?->name ?? $member->email }}</b><div class="demo-note">{{ $member->email }}</div></td>
                            <td>Anggota</td>
                            <td><span @class(['badge', 'b-ok' => $member->isAccepted(), 'b-off' => $member->isExpired(), 'b-new' => ! $member->isAccepted() && ! $member->isExpired()])>{{ $member->statusLabel() }}</span>
                                @unless ($member->isAccepted())<div class="demo-note" style="margin-top:4px">Diundang {{ $member->invited_at?->translatedFormat('j M Y') }}</div>@endunless</td>
                            <td style="text-align:right">
                                <form method="post" action="{{ route('company.team.destroy', $member->id) }}" onsubmit="return confirm(@js($member->isAccepted() ? 'Keluarkan '.$member->email.' dari tim?' : 'Batalkan undangan untuk '.$member->email.'?'))">
                                    @csrf @method('delete')
                                    <button class="btn btn-line btn-sm" type="submit" aria-label="{{ $member->isAccepted() ? 'Keluarkan '.$member->email : 'Batalkan undangan '.$member->email }}">
                                        <i class="ph {{ $member->isAccepted() ? 'ph-user-minus' : 'ph-x' }}" aria-hidden="true"></i> {{ $member->isAccepted() ? 'Keluarkan' : 'Batalkan' }}</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($members->isEmpty())<p class="demo-note" style="padding:12px">Belum ada anggota. Undang rekan HRD lewat formulir di samping.</p>@endif
        </div>
    </div>
</div>
</x-layouts.app>
