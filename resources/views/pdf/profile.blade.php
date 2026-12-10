@php
    /** @var \App\Models\Talent $talent */
    $logo = public_path('images/brand/kabelota-mail-putih.png');
    $stripe = public_path('images/brand/mail-stripe.png');
    $skkCheck = \App\Support\Package::has('skk_verification');
    $alumni = $talent->isAlumni();
    $avail = $talent->availability;
    $availColor = ['tersedia' => ['#1F7A4D', '#E3F3EA'], 'terikat_kontrak' => ['#8A5A00', '#FDF0D5']][$avail->value] ?? ['#5E5E63', '#EDEDEA'];
    $links = array_filter(['LinkedIn' => $talent->linkedin_url, 'Portofolio' => $talent->website_url]);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Profil {{ $talent->name }}</title>
<style>
    @page { margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: 'DejaVu Sans', sans-serif; font-size: 9.5pt; color: #111113; line-height: 1.45; }
    .band { background: #111113; color: #F7F7F5; padding: 22px 40px 20px; }
    .band table { width: 100%; border-collapse: collapse; }
    .band td { vertical-align: middle; padding: 0; }
    .band .doc { text-align: right; color: #F5B800; font-size: 8pt; letter-spacing: 2px; text-transform: uppercase; font-weight: bold; }
    .stripe { height: 8px; background: #F5B800; }
    .stripe img { width: 100%; height: 8px; display: block; }
    .page { padding: 24px 40px 60px; }
    .head { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
    .head td { vertical-align: middle; padding: 0; }
    .head .ph { width: 128px; padding-right: 18px; }
    h1 { font-size: 20pt; line-height: 1.1; margin: 0 0 4px; text-transform: uppercase; }
    .headline { color: #3A3A3F; font-size: 10.5pt; margin: 0 0 8px; }
    .pill { display: inline-block; padding: 3px 10px; border-radius: 10px; font-weight: bold; font-size: 8.5pt; margin-right: 6px; }
    .lbl { color: #5E5E63; font-size: 7.5pt; letter-spacing: 1px; text-transform: uppercase; font-weight: bold; display: block; margin-bottom: 4px; }
    .facts { width: 100%; border-collapse: collapse; margin-bottom: 18px; border-top: 1.5px solid #111113; border-bottom: 1px solid #DADAD6; }
    .facts td { padding: 10px 12px 10px 0; vertical-align: top; width: 25%; }
    .facts b { font-size: 10.5pt; }
    h2 { font-size: 9pt; letter-spacing: 1.5px; text-transform: uppercase; margin: 18px 0 8px; padding-left: 10px; border-left: 4px solid #F5B800; }
    .row { padding: 7px 0; border-bottom: 1px solid #ECECE8; }
    .row .meta { color: #5E5E63; font-size: 8.5pt; }
    .chip { display: inline-block; border: 1px solid #DADAD6; border-radius: 9px; padding: 2px 8px; margin: 0 4px 4px 0; font-size: 8.5pt; }
    .muted { color: #5E5E63; }
    .foot { position: fixed; bottom: 0; left: 0; right: 0; padding: 12px 40px 18px; border-top: 1px solid #DADAD6; color: #5E5E63; font-size: 7.5pt; }
</style>
</head>
<body>
    <div class="band">
        <table><tr>
            <td>
                @if (is_file($logo))
                    <img src="data:image/png;base64,{{ base64_encode(file_get_contents($logo)) }}" width="150" height="32" alt="Kabelota">
                @else
                    <span style="font-size:18pt;font-weight:bold;letter-spacing:1px">KABELOTA</span>
                @endif
            </td>
            <td class="doc">Profil talenta</td>
        </tr></table>
    </div>
    <div class="stripe">@if (is_file($stripe))<img src="data:image/png;base64,{{ base64_encode(file_get_contents($stripe)) }}" alt="">@endif</div>

    <div class="page">
        <table class="head"><tr>
            <td class="ph"><img src="{{ $avatar }}" width="120" height="120" alt="{{ $ring ? $ring['label'] : 'Foto profil' }}"></td>
            <td>
                <h1>{{ $talent->name }}</h1>
                <p class="headline">{{ $talent->headline }} · {{ $alumni ? 'Alumni' : 'Mahasiswa' }} Teknik Sipil</p>
                <span class="pill" style="color:{{ $availColor[0] }};background:{{ $availColor[1] }}">{{ $avail->label() }}</span>
                @unless ($alumni)<span class="pill" style="color:#111113;background:#FDF0D5">Intern for Hire</span>@endunless
                @if ($ring)<span class="pill" style="color:{{ $ring['ink'] }};background:{{ $ring['from'] }}">{{ $ring['text'] }}</span>@endif
            </td>
        </tr></table>

        <table class="facts"><tr>
            <td><span class="lbl">Domisili</span><b>{{ $talent->city }}</b></td>
            <td><span class="lbl">Konsentrasi</span><b>{{ $talent->concentration }}</b></td>
            @if ($alumni)
                <td><span class="lbl">Pengalaman</span><b>{{ $talent->experienceYears() ?? 0 }} tahun</b></td>
            @else
                <td><span class="lbl">Semester</span><b>{{ $talent->semester }}</b></td>
            @endif
            <td><span class="lbl">Bersedia ditempatkan</span><b>{{ implode(', ', $talent->preferred_locations ?? [$talent->city]) }}</b></td>
        </tr></table>

        @if ($talent->bio)
            <h2>Tentang</h2>
            <p>{{ $talent->bio }}</p>
        @endif

        <h2>Pendidikan</h2>
        @forelse ($talent->educations->sortByDesc(fn ($e) => $e->rank()) as $e)
            <div class="row"><b>{{ $e->level }} {{ $e->major }}</b>
                <div class="meta">{{ collect([$e->institution, $e->graduation_year ? 'Lulus '.$e->graduation_year : 'Sedang menempuh'])->filter()->implode(' · ') }}</div></div>
        @empty
            <p class="muted">Belum diisi.</p>
        @endforelse

        @if ($alumni)
            <h2>SKK Konstruksi</h2>
            @forelse ($talent->certifications as $cert)
                <div class="row"><b>{{ $cert->jabatan_kerja }}</b>
                    <div class="meta">Jenjang {{ $cert->jenjang }} · {{ $cert->jenjangLabel() }} · Berlaku s.d. {{ $cert->expires_at->format('m/Y') }}@if ($skkCheck) · {{ $talent->isSkkVerified() ? 'SKK Terverifikasi' : 'Belum diverifikasi' }}@endif</div></div>
            @empty
                <p class="muted">Belum mengisi SKK.</p>
            @endforelse
        @endif

        <h2>{{ $alumni ? 'Riwayat pekerjaan' : 'Riwayat organisasi dan kerja praktik' }}</h2>
        @forelse ($talent->projects as $p)
            <div class="row"><b>{{ $p->name }}</b>
                <div class="meta">{{ $p->period() }} · Posisi/jabatan: {{ $p->position }}@if ($p->location && $p->location !== '-') · {{ $p->location }}@endif</div>
                @if ($p->description)<div>{{ $p->description }}</div>@endif</div>
        @empty
            <p class="muted">Belum diisi.</p>
        @endforelse

        @if (! empty($talent->skills))
            <h2>Keahlian software dan alat</h2>
            <div>@foreach ($talent->skills as $skill)<span class="chip">{{ $skill }}</span>@endforeach</div>
        @endif

        @if ($links)
            <h2>Tautan</h2>
            @foreach ($links as $label => $url)<div class="row"><span class="lbl" style="display:inline">{{ $label }}</span> {{ $url }}</div>@endforeach
        @endif
    </div>

    <div class="foot">Diunduh dari Kabelota pada {{ now()->translatedFormat('j F Y') }}. Kontak dan dokumen talenta dibuka lewat Kabelota setelah tawaran diterima.</div>
</body>
</html>
