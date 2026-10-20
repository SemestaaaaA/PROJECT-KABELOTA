<x-layouts.app title="Kontak · Kabelota">
@php
    $user = auth()->user();
    $senderName = $user ? ($user->isCompany() ? ($user->currentCompany()?->name ?? $user->name) : $user->name) : '';
@endphp
<div class="wrap kontak">
    <section class="kontak-card" aria-labelledby="kontak-h">
        <span class="kc-plus kc-tl" aria-hidden="true"></span><span class="kc-plus kc-tr" aria-hidden="true"></span>
        <span class="kc-plus kc-bl" aria-hidden="true"></span><span class="kc-plus kc-br" aria-hidden="true"></span>

        <div class="kc-info">
            <p class="kc-eyebrow">Kontak Kabelota</p>
            <x-cms key="contact.title" tag="h1" id="kontak-h" class="kc-title">Hubungi Kami</x-cms>
            <x-cms key="contact.lead" tag="p" class="kc-lead">Pertanyaan soal Kabelota, lowongan, atau Tender Proyek? Isi formulir, kami membalas dalam 1 hari kerja.</x-cms>

            <ul class="kc-tiles">
                <li class="kc-tile">
                    <span class="kc-ic" aria-hidden="true"><i class="ph ph-envelope-simple"></i></span>
                    <span><b>Email</b><a class="mono" href="mailto:{{ config('kabelota.contact.email') }}">{{ config('kabelota.contact.email') }}</a></span>
                </li>
                <li class="kc-tile">
                    <span class="kc-ic" aria-hidden="true"><i class="ph ph-whatsapp-logo"></i></span>
                    <span><b>WhatsApp admin</b><x-contact-wa />
                        @guest<small class="kc-hint">Nomor lengkap tampil setelah masuk.</small>@endguest</span>
                </li>
                <li class="kc-tile">
                    <span class="kc-ic" aria-hidden="true"><i class="ph ph-map-pin"></i></span>
                    <span><b>Alamat</b><x-cms key="contact.address" tag="span">Sekretariat HMTS Teknik Sipil UNTAD, Palu</x-cms></span>
                </li>
                @if (config('kabelota.contact.instagram_handle'))
                    <li class="kc-tile">
                        <span class="kc-ic" aria-hidden="true"><i class="ph ph-instagram-logo"></i></span>
                        <span><b>Instagram</b><a href="{{ config('kabelota.contact.instagram') }}" target="_blank" rel="noopener">{{ config('kabelota.contact.instagram_handle') }}</a></span>
                    </li>
                @endif
            </ul>
        </div>

        <form class="kc-form" method="post" action="{{ route('contact.store') }}" novalidate>
            @csrf
            <div class="kc-form-h">
                <h2>Kirim pesan</h2>
                <x-help-tip label="Ke mana pesan ini dikirim?">Pesan masuk ke panel admin Kabelota (pengurus HMTS) dan notifikasi dikirim ke email admin. Balasan dikirim ke email akun Anda, biasanya di hari kerja.</x-help-tip>
            </div>
            @if (session('contact_sent'))
                <div class="ok-banner" role="status" style="margin-top:0">Pesan terkirim. Admin akan membalas ke email Anda.</div>
            @endif

            @guest
                <div class="kc-lock" role="note">
                    <i class="ph ph-lock-key" aria-hidden="true"></i>
                    <div><b>Masuk untuk mengirim pesan</b><p>Pesan dikirim atas nama akun Anda supaya admin bisa membalas dengan aman.</p></div>
                    <button type="button" class="btn btn-accent" @click="$store.auth.show({ tab: 'masuk', reason: 'Masuk untuk mengirim pesan ke admin Kabelota.' })">Masuk</button>
                </div>
            @endguest

            @guest<fieldset disabled class="kc-fields">@else<fieldset class="kc-fields">@endguest
                <legend class="sr-only">Isi pesan</legend>
                @auth<x-honeypot id="contact" />@endauth
                <div class="two">
                    <div class="fld"><label for="c-name">Nama</label>
                        <input class="box" id="c-name" value="{{ $senderName }}" @auth readonly aria-describedby="c-from" @endauth autocomplete="name"></div>
                    <div class="fld"><label for="c-email">Email</label>
                        <input class="box" id="c-email" type="email" value="{{ $user?->email }}" @auth readonly aria-describedby="c-from" @endauth autocomplete="email"></div>
                </div>
                @auth<p class="kc-note" id="c-from">Nama dan email diambil dari akun Anda.</p>@endauth
                <div class="two">
                    <div class="fld"><label for="c-phone">Telepon <span class="kc-opt">(opsional)</span></label>
                        <input class="box @error('phone') is-err @enderror" id="c-phone" name="phone" type="tel" inputmode="tel" value="{{ old('phone') }}" autocomplete="tel" maxlength="30">
                        @error('phone')<span class="err">{{ $message }}</span>@enderror</div>
                    <div class="fld"><label for="c-topic">Topik</label>
                        <select class="box" id="c-topic" name="topic">
                            @foreach ($topics as $t)<option @selected(old('topic') === $t)>{{ $t }}</option>@endforeach
                        </select></div>
                </div>
                <div class="fld"><label for="c-msg">Pesan</label>
                    <textarea class="box @error('message') is-err @enderror" id="c-msg" name="message" rows="5" maxlength="2000">{{ old('message') }}</textarea>
                    @error('message')<span class="err">{{ $message }}</span>@enderror</div>
                <button class="btn btn-accent kc-send" type="submit"><i class="ph ph-paper-plane-tilt" aria-hidden="true"></i> Kirim Pesan</button>
            </fieldset>
        </form>
    </section>
</div>
</x-layouts.app>
