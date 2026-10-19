<x-layouts.app title="Kontak · Kabelota">
<div class="wrap">
    <div class="page-h">
        <x-cms key="contact.title" tag="h1">Kontak</x-cms>
        <x-cms key="contact.lead" tag="p">Pertanyaan, kerja sama, atau kendala akun. Admin membalas di hari kerja.</x-cms>
    </div>

    <div class="split" style="margin-top:28px">
        <div class="channels">
            <a class="channel" href="{{ config('kabelota.contact.instagram') }}" target="_blank" rel="noopener">
                <i class="ph ph-instagram-logo" aria-hidden="true"></i>
                <span><b>Instagram</b>{{ config('kabelota.contact.instagram_handle') }}</span>
            </a>
            <a class="channel" href="{{ config('kabelota.contact.whatsapp_url') }}" target="_blank" rel="noopener">
                <i class="ph ph-whatsapp-logo" aria-hidden="true"></i>
                <span><b>WhatsApp admin</b><span class="mono">{{ config('kabelota.contact.whatsapp') }}</span></span>
            </a>
            <a class="channel" href="mailto:{{ config('kabelota.contact.email') }}">
                <i class="ph ph-envelope-simple" aria-hidden="true"></i>
                <span><b>Email</b><span class="mono">{{ config('kabelota.contact.email') }}</span></span>
            </a>
            <div class="channel">
                <i class="ph ph-map-pin" aria-hidden="true"></i>
                <span><b>Sekretariat</b><x-cms key="contact.address" tag="span">HMTS, Fakultas Teknik Universitas Tadulako, Palu</x-cms></span>
            </div>
        </div>

        <form class="formcard" method="post" action="{{ route('contact.store') }}" novalidate>
            <x-honeypot id="contact" />
            @csrf
            <div style="display:flex;align-items:center;gap:8px">
                <h2 style="font:700 20px var(--f-body)">Kirim pesan</h2>
                <x-help-tip label="Ke mana pesan ini dikirim?">Pesan masuk ke panel admin Kabelota (pengurus HMTS) dan notifikasi dikirim ke email admin. Balasan dikirim ke email Anda, biasanya di hari kerja.</x-help-tip>
            </div>
            @if (session('contact_sent'))
                <div class="ok-banner" role="status" style="margin-top:0">Pesan terkirim. Admin akan membalas ke email Anda.</div>
            @endif
            @auth
                <p class="demo-note">Dikirim sebagai <b>{{ auth()->user()->isCompany() ? (auth()->user()->currentCompany()?->name ?? auth()->user()->name) : auth()->user()->name }}</b> · {{ auth()->user()->email }}</p>
            @else
            <div class="two">
                <div class="fld"><label for="c-name">Nama</label>
                    <input class="box @error('name') is-err @enderror" id="c-name" name="name" value="{{ old('name') }}" autocomplete="name">
                    @error('name')<span class="err">{{ $message }}</span>@enderror</div>
                <div class="fld"><label for="c-email">Email</label>
                    <input class="box @error('email') is-err @enderror" id="c-email" name="email" type="email" value="{{ old('email') }}" autocomplete="email">
                    @error('email')<span class="err">{{ $message }}</span>@enderror</div>
            </div>
            @endauth
            <div class="fld"><label for="c-topic">Topik</label>
                <select class="box" id="c-topic" name="topic">
                    @foreach ($topics as $t)<option @selected(old('topic') === $t)>{{ $t }}</option>@endforeach
                </select></div>
            <div class="fld"><label for="c-msg">Pesan</label>
                <textarea class="box @error('message') is-err @enderror" id="c-msg" name="message" rows="5">{{ old('message') }}</textarea>
                @error('message')<span class="err">{{ $message }}</span>@enderror</div>
            <button class="btn btn-accent" type="submit" style="justify-self:start">Kirim Pesan</button>
        </form>
    </div>
</div>
</x-layouts.app>
