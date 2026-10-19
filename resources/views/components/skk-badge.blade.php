@props(['talent', 'has' => true])
{{-- SKK status for companies and visitors (skk_verification). A rejected SKK shows as unverified: the reason is for the talent only. --}}
@if ($has && \App\Support\Package::has('skk_verification'))
    @if ($talent->isSkkVerified())
        <span {{ $attributes->class('badge b-verified') }} title="Nomor registrasi sudah dicek admin Kabelota di situs LPJK"><i class="ph ph-seal-check" aria-hidden="true"></i> SKK Terverifikasi</span>
    @else
        <span {{ $attributes->class('badge b-unverified') }} title="Nomor registrasi belum dicek admin Kabelota"><i class="ph ph-hourglass-medium" aria-hidden="true"></i> Belum diverifikasi</span>
    @endif
@endif
