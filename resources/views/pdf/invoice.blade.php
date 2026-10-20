@php
    /** @var \App\Support\Invoice $invoice */
    $rupiah = fn (int $n) => \App\Support\JobPrices::rupiah($n);
    $company = $invoice->company;
    $contact = config('kabelota.contact');
    $accounts = \App\Support\PaymentInfo::accounts();
    $qrisData = \App\Support\PaymentInfo::qrisDataUri();
    $payNote = \App\Support\PaymentInfo::note();
    $logo = public_path('images/brand/kabelota-mail-putih.png');
    $stripe = public_path('images/brand/mail-stripe.png');
    $statusColor = ['lunas' => ['#1F7A4D', '#E3F3EA'], 'ditolak' => ['#B3261E', '#FBE7E5']][$invoice->status] ?? ['#8A5A00', '#FDF0D5'];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>{{ $invoice->number }}</title>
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
    .page { padding: 26px 40px 0; }
    .meta { width: 100%; border-collapse: collapse; margin-bottom: 22px; }
    .meta td { vertical-align: top; padding: 0 16px 0 0; width: 33%; }
    .lbl { color: #5E5E63; font-size: 7.5pt; letter-spacing: 1px; text-transform: uppercase; font-weight: bold; display: block; margin-bottom: 4px; }
    .strong { font-weight: bold; font-size: 10.5pt; }
    .muted { color: #5E5E63; }
    .status { display: inline-block; padding: 3px 10px; border-radius: 10px; font-weight: bold; font-size: 8.5pt; }
    .subject { border-left: 4px solid #F5B800; padding: 6px 0 6px 12px; margin-bottom: 18px; }
    .lines { width: 100%; border-collapse: collapse; }
    .lines th { text-align: left; font-size: 7.5pt; letter-spacing: 1px; text-transform: uppercase; color: #5E5E63; border-bottom: 1.5px solid #111113; padding: 6px 0; }
    .lines td { padding: 10px 0; border-bottom: 1px solid #DADAD6; vertical-align: top; }
    .lines .amt { text-align: right; white-space: nowrap; width: 30%; }
    .lines .total td { border-bottom: none; border-top: 1.5px solid #111113; padding-top: 12px; font-size: 12pt; font-weight: bold; }
    .lines .total .amt { color: #111113; }
    .note { color: #5E5E63; font-size: 8pt; margin-top: 8px; }
    .bank { margin-top: 24px; background: #F7F7F5; border: 1px solid #DADAD6; border-left: 4px solid #F5B800; padding: 14px 16px; }
    .bank table { width: 100%; border-collapse: collapse; }
    .bank td { padding: 2px 0; vertical-align: top; }
    .bank td.k { width: 32%; color: #5E5E63; }
    .mono { font-family: 'DejaVu Sans Mono', monospace; }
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
                <div class="kicker">Invoice</div>
                <div class="no">{{ $invoice->number }}</div>
            </td>
        </tr></table>
    </div>
    <div class="stripe">@if (is_file($stripe))<img src="data:image/png;base64,{{ base64_encode(file_get_contents($stripe)) }}" alt="">@endif</div>

    <div class="page">
        <table class="meta"><tr>
            <td>
                <span class="lbl">Ditagihkan kepada</span>
                @if ($bill = $invoice->billTo)
                    <div class="strong">{{ $bill['name'] }}</div>
                    @if ($bill['city'])<div>{{ $bill['city'] }}</div>@endif
                    @if ($bill['email'])<div class="muted">{{ $bill['email'] }}</div>@endif
                @else
                    <div class="strong">{{ $company?->name ?? 'Perusahaan terhapus' }}</div>
                    @if ($company?->city)<div>{{ $company->city }}</div>@endif
                    @if ($email = $company?->user?->email)<div class="muted">{{ $email }}</div>@endif
                @endif
            </td>
            <td>
                <span class="lbl">Dari</span>
                <div class="strong">Admin Kabelota</div>
                <div>{{ $contact['email'] }}</div>
                <div>WhatsApp {{ $contact['whatsapp'] }}</div>
            </td>
            <td>
                <span class="lbl">Tanggal</span>
                <div class="strong">{{ $invoice->date->translatedFormat('j F Y') }}</div>
                <span class="lbl" style="margin-top:10px">Status pembayaran</span>
                <span class="status" style="color:{{ $statusColor[0] }};background:{{ $statusColor[1] }}">{{ $invoice->statusLabel() }}</span>
            </td>
        </tr></table>

        <div class="subject">
            <span class="lbl">{{ $invoice->title }}</span>
            <div class="strong">{{ $invoice->subject }}</div>
        </div>

        <table class="lines">
            <thead><tr><th>Rincian</th><th class="amt">Jumlah</th></tr></thead>
            <tbody>
                @foreach ($invoice->lines as $line)
                    <tr>
                        <td><b>{{ $line['label'] }}</b>@if ($line['detail'])<br><span class="muted">{{ $line['detail'] }}</span>@endif</td>
                        <td class="amt mono">{{ $line['amount'] === null ? 'termasuk' : $rupiah($line['amount']) }}</td>
                    </tr>
                @endforeach
                <tr class="total"><td>Total</td><td class="amt mono">{{ $rupiah($invoice->total) }}</td></tr>
            </tbody>
        </table>
        @unless ($invoice->itemized)
            <p class="note">Rincian mengikuti harga saat pemesanan. Total adalah jumlah yang ditagihkan.</p>
        @endunless

        @if ($invoice->paidWithCredit)
            <p class="note">Lowongan ini dibayar dengan kredit lowongan prabayar, tidak perlu transfer.</p>
        @elseif (! in_array($invoice->status, ['ditolak', 'dibatalkan'], true))
            <div class="bank">
                <span class="lbl">{{ $invoice->status === 'lunas' ? 'Dibayar melalui transfer ke' : 'Transfer ke' }}</span>
                <table>
                    @forelse ($accounts as $a)
                        <tr><td class="k">Bank</td><td><b>{{ $a['name'] }}</b></td></tr>
                        <tr><td class="k">Nomor rekening</td><td class="mono"><b>{{ $a['number'] }}</b></td></tr>
                        @if ($a['holder'])<tr><td class="k">Atas nama</td><td>{{ $a['holder'] }}</td></tr>@endif
                    @empty
                        <tr><td class="k">Rekening</td><td>Belum diatur. Tanyakan ke admin Kabelota.</td></tr>
                    @endforelse
                    <tr><td class="k">Jumlah</td><td class="mono"><b>{{ $rupiah($invoice->total) }}</b></td></tr>
                </table>
                @if ($qrisData)
                    <p class="note" style="margin-bottom:4px">Atau bayar dengan QRIS:</p>
                    <img src="{{ $qrisData }}" alt="QRIS" width="150" height="150">
                @endif
                @if ($payNote)<p class="note">{{ $payNote }}</p>@endif
                @if ($invoice->status === 'menunggu_pembayaran')
                    <p class="note">{{ $invoice->paymentNote ?? 'Setelah transfer, kirim bukti transfer ke admin Kabelota lewat email atau WhatsApp di atas dengan menyebut nomor invoice ini.' }}</p>
                @endif
            </div>
        @endif
    </div>

    <div class="foot">
        Kabelota · {{ config('kabelota.tagline') }} · {{ $contact['email'] }} · WhatsApp {{ $contact['whatsapp'] }}<br>
        Invoice ini dibuat otomatis oleh sistem Kabelota dan sah tanpa tanda tangan.
    </div>
</body>
</html>
