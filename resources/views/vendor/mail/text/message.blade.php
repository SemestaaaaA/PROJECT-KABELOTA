<x-mail::layout>
    {{-- Header --}}
    <x-slot:header>
        <x-mail::header :url="config('app.url')">
            {{ config('app.name') }}
        </x-mail::header>
    </x-slot:header>

    {{-- Body --}}
    {{ $slot }}

    {{-- Subcopy --}}
    @isset($subcopy)
        <x-slot:subcopy>
            <x-mail::subcopy>
                {{ $subcopy }}
            </x-mail::subcopy>
        </x-slot:subcopy>
    @endisset

    {{-- Footer --}}
    <x-slot:footer>
        <x-mail::footer>
Butuh bantuan? Email {{ config('kabelota.contact.email') }} · WhatsApp {{ config('kabelota.contact.whatsapp') }} ({{ config('kabelota.contact.whatsapp_url') }})
Kabelota · Kebaikan untuk bersama. © {{ date('Y') }} Kabelota
        </x-mail::footer>
    </x-slot:footer>
</x-mail::layout>
