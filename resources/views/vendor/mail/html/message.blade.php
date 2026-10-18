<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="config('app.url')">
{{ config('app.name') }}
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
@php($contact = config('kabelota.contact'))
Butuh bantuan? Email <a href="mailto:{{ $contact['email'] }}">{{ $contact['email'] }}</a> · WhatsApp <a href="{{ $contact['whatsapp_url'] }}">{{ $contact['whatsapp'] }}</a>

Kabelota · Kebaikan untuk bersama<br>
Diselenggarakan oleh Himpunan Mahasiswa Teknik Sipil Universitas Tadulako<br>
© {{ date('Y') }} Kabelota
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
