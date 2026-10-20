@props(['talent', 'has' => true])
{{-- SKK status for companies and visitors (skk_verification). A rejected SKK shows as unverified: the reason is for the talent only. --}}
@if ($has && \App\Support\Package::has('skk_verification'))
    @if ($talent->isSkkVerified())
        <span {{ $attributes->class('badge b-verified') }} title="Barcode SKK sudah dicocokkan admin Kabelota dengan situs LPJK"><i class="ph ph-seal-check" aria-hidden="true"></i> SKK Terverifikasi</span>
    @else
        <span {{ $attributes->class('badge b-unverified') }} title="Barcode SKK belum dicocokkan admin Kabelota"><i class="ph ph-hourglass-medium" aria-hidden="true"></i> Belum diverifikasi</span>
    @endif
@endif
