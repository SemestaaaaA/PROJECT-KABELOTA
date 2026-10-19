@php
    /** @var \App\Models\Tender $tender */
    $company = $tender->company;
    $contact = config('kabelota.contact');
    $logo = public_path('images/brand/kabelota-mail-putih.png');
    $stripe = public_path('images/brand/mail-stripe.png');
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::instance($d)->translatedFormat('j F Y') : '-';
    $levels = \App\Models\Tender::SKK_LEVELS;
    $total = $summary['total'];
    $groups = collect($summary)->except('total');
    $statusColor = $tender->status === 'ditutup' ? ['#1F7A4D', '#E3F3EA'] : ['#8A5A00', '#FDF0D5'];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>{{ $number }}</title>
<style>
    @page { margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: 'DejaVu Sans', sans-serif; font-size: 9.5pt; color: #111113; line-height: 1.45; }
    .band { background: #111113; color: #F7F7F5; padding: 26px 40px 22px; }
    .band table { width: 100%; border-collapse: collapse; }
    .band td { vertical-align: middle; padding: 0; }
    .band .doc { text-align: right; }
    .band .kicker { color: #F5B800; font-size: 8pt; letter-spacing: 2px; text-transform: uppercase; font-weight: bold; }
    .band .no { font-size: 15pt; font-weight: bold; margin-top: 2px; }
    .stripe { height: 8px; background: #F5B800; }
    .stripe img { width: 100%; height: 8px; display: block; }
    .page { padding: 26px 40px 70px; }
    .meta { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
    .meta td { vertical-align: top; padding: 0 16px 0 0; width: 33%; }
    .lbl { color: #5E5E63; font-size: 7.5pt; letter-spacing: 1px; text-transform: uppercase; font-weight: bold; display: block; margin-bottom: 4px; }
    .strong { font-weight: bold; font-size: 10.5pt; }
    .muted { color: #5E5E63; }
    .status { display: inline-block; padding: 3px 10px; border-radius: 10px; font-weight: bold; font-size: 8.5pt; }
    .subject { border-left: 4px solid #F5B800; padding: 6px 0 6px 12px; margin-bottom: 16px; }
    h2 { font-size: 10pt; margin: 20px 0 8px; text-transform: uppercase; letter-spacing: 1px; }
    .box { background: #F7F7F5; border: 1px solid #DADAD6; border-left: 4px solid #F5B800; padding: 10px 14px; }
    .box table { width: 100%; border-collapse: collapse; }
    .box td { padding: 2px 0; vertical-align: top; }
    .box td.k { width: 30%; color: #5E5E63; }
    .rows { width: 100%; border-collapse: collapse; }
    .rows th { text-align: left; font-size: 7.5pt; letter-spacing: 1px; text-transform: uppercase; color: #5E5E63; border-bottom: 1.5px solid #111113; padding: 6px 4px 6px 0; }
    .rows td { padding: 7px 4px 7px 0; border-bottom: 1px solid #DADAD6; vertical-align: top; }
    .rows .n { text-align: right; white-space: nowrap; width: 16%; }
    .rows .grp td { background: #111113; color: #F5B800; font-weight: bold; font-size: 8.5pt; padding: 6px 8px; border: none; }
    .rows tr { page-break-inside: avoid; }
    .full { color: #1F7A4D; font-weight: bold; }
    .empty { color: #B3261E; font-weight: bold; }
    .rows .total td { border-top: 1.5px solid #111113; border-bottom: none; font-weight: bold; font-size: 10.5pt; padding-top: 10px; }
    .note { color: #5E5E63; font-size: 8pt; margin-top: 8px; }
    .foot { position: fixed; bottom: 0; left: 0; right: 0; padding: 14px 40px 22px; border-top: 1px solid #DADAD6; color: #5E5E63; font-size: 7.5pt; }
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
            <td class="doc">
                <div class="kicker">Laporan Tender Proyek</div>
                <div class="no">{{ $number }}</div>
            </td>
        </tr></table>
    </div>
    <div class="stripe">@if (is_file($stripe))<img src="data:image/png;base64,{{ base64_encode(file_get_contents($stripe)) }}" alt="">@endif</div>

    <div class="page">
        <table class="meta"><tr>
            <td>
                <span class="lbl">Perusahaan</span>
                <div class="strong">{{ $company?->name ?? 'Perusahaan terhapus' }}</div>
                @if ($company?->city)<div>{{ $company->city }}</div>@endif
            </td>
            <td>
                <span class="lbl">Dari</span>
                <div class="strong">Admin Kabelota</div>
                <div>{{ $contact['email'] }}</div>
                <div>WhatsApp {{ $contact['whatsapp'] }}</div>
            </td>
            <td>
                <span class="lbl">Dibuat</span>
                <div class="strong">{{ now()->translatedFormat('j F Y') }}</div>
                <span class="lbl" style="margin-top:10px">Status</span>
                <span class="status" style="color:{{ $statusColor[0] }};background:{{ $statusColor[1] }}">{{ $tender->statusLabel() }}</span>
            </td>
        </tr></table>

        <div class="subject">
            <span class="lbl">Ringkasan tender</span>
            <div class="strong">{{ $tender->title }}</div>
        </div>

        <div class="box">
            <table>
                <tr><td class="k">Nama proyek</td><td>{{ $tender->project_name }}</td></tr>
                <tr><td class="k">Lokasi</td><td>{{ $tender->location }}</td></tr>
                <tr><td class="k">Mulai tayang</td><td>{{ $date($tender->approved_at) }}</td></tr>
                <tr><td class="k">Batas melamar</td><td>{{ $date($tender->closes_at) }}</td></tr>
                <tr><td class="k">Ditutup</td><td>{{ $date($tender->closed_at) }}@if ($tender->closed_note), {{ $tender->closed_note }}@endif</td></tr>
                <tr><td class="k">Terisi</td><td><b>{{ $total['filled'] }} dari {{ $total['quota'] }} orang</b>, {{ $tender->positions->count() }} posisi</td></tr>
            </table>
        </div>
        @if ($tender->description)
            <p style="margin-top:10px">{{ $tender->description }}</p>
        @endif

        <h2>Persyaratan Kualifikasi</h2>
        <p class="muted" style="margin:0 0 6px">
            {{ $tender->document_path ? 'Dokumen persyaratan kualifikasi (PDF) sudah diunggah perusahaan dan diperiksa admin Kabelota.' : 'Tidak ada dokumen persyaratan kualifikasi yang diunggah.' }}
            Syarat tiap posisi tertera pada tabel berikut.
        </p>

        <h2>Kelompok dan posisi</h2>
        <table class="rows">
            <thead><tr><th>Posisi</th><th>Pendidikan</th><th>SKK</th><th>Pengalaman</th><th class="n">Terisi</th></tr></thead>
            <tbody>
                @foreach ($tender->positions->groupBy('group') as $group => $positions)
                    <tr class="grp"><td colspan="5">{{ \App\Models\Tender::GROUPS[$group] ?? $group }} · {{ $groups[$group]['filled'] ?? 0 }}/{{ $groups[$group]['quota'] ?? 0 }} orang</td></tr>
                    @foreach ($positions as $p)
                        <tr>
                            <td><b>{{ $p->title }}</b></td>
                            <td>{{ $p->education ?: '-' }}</td>
                            <td>@if ($p->skk_field){{ $p->skk_field }}@if ($p->skk_level), {{ $levels[$p->skk_level] ?? $p->skk_level }}@endif @else Non SKK @endif</td>
                            <td>{{ $p->experience_years ? $p->experience_years.' tahun' : '-' }}</td>
                            <td class="n {{ $p->filled_count >= $p->quota ? 'full' : ($p->filled_count == 0 ? 'empty' : '') }}">{{ $p->filled_count }}/{{ $p->quota }}@if ($p->filled_count >= $p->quota) penuh @elseif ($p->filled_count == 0) kosong @endif</td>
                        </tr>
                    @endforeach
                @endforeach
                <tr class="total"><td colspan="4">Total</td><td class="n">{{ $total['filled'] }}/{{ $total['quota'] }}</td></tr>
            </tbody>
        </table>
        <p class="note">Data terisi dihitung dari talenta yang mengambil tawaran kerja pada tiap posisi.</p>
    </div>

    <div class="foot">
        Kabelota · {{ config('kabelota.tagline') }} · {{ $contact['email'] }} · WhatsApp {{ $contact['whatsapp'] }}<br>
        Laporan ini dibuat otomatis oleh sistem Kabelota dan sah tanpa tanda tangan.
    </div>
</body>
</html>
