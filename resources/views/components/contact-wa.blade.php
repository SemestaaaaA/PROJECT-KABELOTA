{{--
    Admin WhatsApp number. Guests get a masked number with no link (no wa.me, no tel:); signed-in users
    (talenta, perusahaan, admin) get the full number linked to WhatsApp. Used on /kontak and in the footer.
--}}
@props(['prefix' => ''])
@php
    $number = (string) config('kabelota.contact.whatsapp');
    $parts = explode('-', $number);
    $masked = count($parts) > 1
        ? implode('-', array_slice($parts, 0, -1)).'-****'
        : mb_substr(preg_replace('/\D+/', '', $number), 0, 8).'****';
@endphp
@auth
    <a {{ $attributes->merge(['class' => 'wa-num']) }} href="{{ config('kabelota.contact.whatsapp_url') }}" target="_blank" rel="noopener">{{ $prefix }}<span class="mono">{{ $number }}</span></a>
@else
    <span {{ $attributes->merge(['class' => 'wa-num is-masked']) }}>{{ $prefix }}<span class="mono" aria-label="Nomor disamarkan, masuk untuk melihat nomor lengkap">{{ $masked }}</span></span>
@endauth
