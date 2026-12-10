@php
    $pkgs = \App\Support\JobPrices::packages();
    $customDays = \App\Support\Package::has('custom_duration');
    $featurable = \App\Support\Package::has('featured_listing');
    $bundles = \App\Support\Package::has('job_bundle');
    // Mode gratis: no transfer and no credit; the payment step only says it is free.
    $free = \App\Support\FreeMode::active();
    $bundles = $bundles && ! $free;
    $credits = $bundles ? (int) $company->job_credits : 0;
    $who = ['mahasiswa' => 'Mahasiswa', 'alumni' => 'Alumni', 'semua' => 'Alumni dan mahasiswa'];
    $audienceIcons = ['mahasiswa' => 'ph-student', 'alumni' => 'ph-graduation-cap', 'semua' => 'ph-users-three'];
    $errorStep = collect([1 => ['title', 'concentration', 'min_jenjang', 'min_experience', 'duration_months', 'location', 'description'], 2 => ['package', 'days', 'featured', 'accept_students'], 3 => ['payment_proof', 'use_credit']])
        ->search(fn ($keys) => collect($errors->keys())->intersect($keys)->isNotEmpty());
@endphp
<x-layouts.app title="Pasang Lowongan · Kabelota">
<div class="wrap" x-data="{
        step: {{ $errorStep ?: 1 }},
        steps: ['Detail lowongan', 'Pilih paket', @js($free ? 'Kirim' : 'Pembayaran')],
        f: { title: @js(old('title', '')), location: @js(old('location', 'Palu')), duration: @js(old('duration_months', '6')), jenjang: @js(old('min_jenjang', '')), exp: @js(old('min_experience', '')) },
        pkg: @js(old('package', 'reguler')),
        pkgs: @js($pkgs),
        days: @js($customDays ? (string) old('days', '') : ''),
        dayRate: @js($customDays ? \App\Support\JobPrices::extraDay() : 0),
        maxDays: @js(\App\Support\JobPrices::maxDays()),
        featured: @js($featurable && old('featured')),
        featuredPrice: @js($featurable ? \App\Support\JobPrices::featured() : 0),
        credit: @js($credits > 0 && old('use_credit')),
        students: @js(old('accept_students', '1') !== '0'),
        audiences: @js(\App\Models\JobPosting::AUDIENCES),
        who: @js($who),
        audienceIcons: @js($audienceIcons),
        // Mirrors JobPosting::audienceFor on the server, which decides the stored value.
        audience() { return this.pkg === 'magang' ? 'mahasiswa' : this.pkg === 'tenaga_ahli' ? 'alumni' : (this.students ? 'semua' : 'alumni') },
        creditPackages: @js(\App\Support\JobCredits::PACKAGES),
        // Mirrors the server rule: a credit pays only a plain Reguler or Magang posting.
        creditFits() { return this.creditPackages.includes(this.pkg) && this.extraDays() === 0 && !this.featured },
        go(n) { this.step = n; window.scrollTo({ top: 0, behavior: 'smooth' }) },
        rupiah(n) { return 'Rp' + Number(n).toLocaleString('id-ID') },
        // Same rule as JobPrices::quote on the server (which decides the real price): never below the base days.
        onAir() { const base = this.pkgs[this.pkg].days, d = parseInt(this.days, 10); return this.dayRate && d > base ? Math.min(d, this.maxDays) : base },
        extraDays() { return this.onAir() - this.pkgs[this.pkg].days },
        total() { return this.pkgs[this.pkg].price + this.extraDays() * this.dayRate + (this.featured ? this.featuredPrice : 0) },
    }">
    <div class="page-h">
        <h1>Pasang lowongan</h1>
        <p>Atas nama <b>{{ $company->name }}</b>. {{ $free ? 'Gratis selama masa coba: lowongan tayang setelah dicek admin.' : 'Lowongan tayang setelah admin mengecek bukti transfer.' }}</p>
    </div>

    <nav class="steps-nav" aria-label="Langkah">
        <template x-for="(label, i) in steps" :key="i">
            <button type="button" @click="go(i + 1)" :aria-current="step === i + 1 ? 'step' : null" :class="step > i + 1 && 'done'" x-text="(i + 1) + '. ' + label"></button>
        </template>
    </nav>

    @if ($errors->any())
        <div class="err-box" role="alert" style="margin-bottom:16px">Ada isian yang perlu diperbaiki. Kolom yang bermasalah ditandai merah.</div>
    @endif

    <div class="wizard">
        <form method="post" action="{{ route('jobs.posting.store') }}" enctype="multipart/form-data" class="formcard" novalidate>
            @csrf
            <div x-show="step === 1" class="stack" style="gap:20px">
                <div class="fld"><label for="j-title">Judul posisi</label>
                    <input class="box @error('title') is-err @enderror" id="j-title" name="title" x-model="f.title" placeholder="mis. Site Engineer Jalan, Paket Preservasi Ruas Tawaeli - Toboli">
                    @error('title')<span class="err">{{ $message }}</span>@enderror</div>
                <div class="three">
                    <div class="fld"><label for="j-loc">Lokasi</label>
                        <select class="box" id="j-loc" name="location" x-model="f.location">
                            @foreach (config('kabelota.locations') as $l)<option>{{ $l }}</option>@endforeach
                        </select></div>
                    <div class="fld"><label for="j-dur">Durasi kontrak (bulan)</label>
                        <input class="box @error('duration_months') is-err @enderror" id="j-dur" name="duration_months" inputmode="numeric" x-model="f.duration">
                        @error('duration_months')<span class="err">{{ $message }}</span>@enderror</div>
                    <div class="fld" x-data="{ conc: @js((string) old('concentration', '')) }"><label for="j-conc">Konsentrasi</label>
                        <select class="box @error('concentration') is-err @enderror" id="j-conc" name="concentration" x-model="conc">
                            <option value="">Semua konsentrasi</option>
                            @foreach (config('kabelota.concentrations') as $k)<option @selected(old('concentration') === $k)>{{ $k }}</option>@endforeach
                            <option value="{{ \App\Support\ProfileChoices::OTHER }}" @selected(old('concentration') === \App\Support\ProfileChoices::OTHER)>Lainnya (isi sendiri)</option>
                        </select>
                        <span class="demo-note">Dipakai talenta untuk menyaring lowongan. Pilih Semua bila terbuka untuk konsentrasi apa saja.</span>
                        @error('concentration')<span class="err">{{ $message }}</span>@enderror
                        <input class="box @error('concentration_other') is-err @enderror" style="margin-top:8px" name="concentration_other" value="{{ old('concentration_other') }}" maxlength="60" placeholder="mis. Teknik Pantai" aria-label="Konsentrasi lain" x-show="conc === @js(\App\Support\ProfileChoices::OTHER)" x-cloak :disabled="conc !== @js(\App\Support\ProfileChoices::OTHER)">
                        @error('concentration_other')<span class="err">{{ $message }}</span>@enderror</div>
                </div>
                <div class="two">
                    <div class="fld"><label for="j-jen">Jenjang SKK minimal</label>
                        <select class="box" id="j-jen" name="min_jenjang" x-model="f.jenjang">
                            <option value="">Tidak disyaratkan</option>
                            @foreach (config('kabelota.jenjang') as $lvl => $label)<option value="{{ $lvl }}">{{ $lvl }} · {{ $label }}</option>@endforeach
                        </select></div>
                    <div class="fld"><label for="j-exp">Pengalaman minimal (tahun)</label>
                        <input class="box" id="j-exp" name="min_experience" inputmode="numeric" x-model="f.exp" placeholder="Kosongkan kalau untuk fresh graduate"></div>
                </div>
                <div class="fld"><label for="j-desc">Deskripsi pekerjaan</label>
                    <textarea class="box @error('description') is-err @enderror" id="j-desc" name="description" rows="5" placeholder="Tugas utama, lokasi penempatan, fasilitas (mess, transport), dokumen yang perlu disiapkan.">{{ old('description') }}</textarea>
                    @error('description')<span class="err">{{ $message }}</span>@enderror</div>
            </div>

            <div x-show="step === 2" x-cloak class="stack" style="gap:14px">
                <span class="fld-legend">Pilih paket tayang</span>
                @foreach ($pkgs as $key => $pkg)
                    <label class="pkg" :class="pkg === '{{ $key }}' && 'on'">
                        <input type="radio" name="package" value="{{ $key }}" x-model="pkg">
                        <span><b>{{ $key === 'tenaga_ahli' ? 'Tenaga Ahli / Tender' : $pkg['label'] }}</b>
                            <small>{{ ['magang' => 'Untuk mahasiswa semester akhir. Tampil dengan tanda magang.', 'reguler' => 'Posisi umum di proyek.', 'tenaga_ahli' => 'Tampil paling atas dengan strip kuning. Cocok untuk kebutuhan tender.'][$key] }}</small></span>
                        <span class="mono amt">{{ \App\Support\JobPrices::rupiah($pkg['price']) }}<small>{{ $pkg['days'] }} hari</small></span>
                    </label>
                @endforeach
                <div x-show="pkg === 'reguler'">
                    <input type="hidden" name="accept_students" value="0">
                    <label class="pkg" :class="students && 'on'" for="j-students">
                        <input type="checkbox" id="j-students" name="accept_students" value="1" x-model="students" role="switch" aria-describedby="j-students-hint">
                        <span><b><i class="ph ph-student" aria-hidden="true"></i> Terima pelamar mahasiswa</b>
                            <small id="j-students-hint">Nyala: alumni dan mahasiswa bisa melamar. Matikan kalau posisi ini hanya untuk lulusan (alumni).</small></span>
                    </label>
                    @error('accept_students')<span class="err">{{ $message }}</span>@enderror
                </div>
                <p class="demo-note" x-show="pkg !== 'reguler'" x-cloak x-text="pkg === 'magang' ? 'Paket Magang hanya bisa dilamar mahasiswa.' : 'Paket Tenaga Ahli hanya bisa dilamar alumni.'"></p>
                @if ($customDays)
                    <div class="fld"><label for="j-days">Lama tayang (hari)</label>
                        <input class="box @error('days') is-err @enderror" type="number" id="j-days" name="days" inputmode="numeric" x-model="days"
                            :min="pkgs[pkg].days" :max="maxDays" :placeholder="pkgs[pkg].days" aria-describedby="j-days-hint">
                        <span class="demo-note" id="j-days-hint" x-text="'Minimal ' + pkgs[pkg].days + ' hari, maksimal ' + maxDays + ' hari. Tiap hari tambahan ' + rupiah(dayRate) + '.'"></span>
                        @error('days')<span class="err">{{ $message }}</span>@enderror</div>
                @endif
                @if ($featurable)
                    <label class="pkg" :class="featured && 'on'" for="j-featured">
                        <input type="checkbox" id="j-featured" name="featured" value="1" x-model="featured">
                        <span><b><i class="ph ph-star" aria-hidden="true"></i> Sorot lowongan ini</b>
                            <small>Tampil paling atas di daftar lowongan dengan tanda Disorot selama masa tayang.</small></span>
                        <span class="mono amt">+{{ \App\Support\JobPrices::rupiah(\App\Support\JobPrices::featured()) }}</span>
                    </label>
                    @error('featured')<span class="err">{{ $message }}</span>@enderror
                @endif
            </div>

            <div x-show="step === 3" x-cloak class="stack" style="gap:20px">
                @if ($bundles)
                    @if ($credits > 0)
                        <label class="pkg" :class="credit && 'on'" for="j-credit">
                            <input type="checkbox" id="j-credit" name="use_credit" value="1" x-model="credit">
                            <span><b><i class="ph ph-ticket" aria-hidden="true"></i> Pakai 1 kredit</b>
                                <small>Sisa {{ $credits }} kredit. Tanpa transfer, untuk paket Reguler atau Magang dengan masa tayang dasar dan tanpa Disorot.</small></span>
                        </label>
                        <p class="err" x-show="credit && !creditFits()" x-cloak>Kredit tidak bisa dipakai untuk pilihan ini. Ubah ke Reguler atau Magang tanpa tambahan hari dan tanpa Disorot, atau bayar dengan transfer.</p>
                    @else
                        <p class="demo-note">Sering memasang lowongan? <a class="textlink" href="{{ route('company.credits') }}">Beli bundel kredit lowongan</a> dengan harga lebih hemat.</p>
                    @endif
                    @error('use_credit')<span class="err">{{ $message }}</span>@enderror
                @endif
                @if ($free)
                    <div class="skk-notice is-ok" role="status"><i class="ph ph-gift" aria-hidden="true"></i><div><b>Gratis selama masa coba</b><p>Tidak perlu transfer atau bukti bayar{{ ($u = \App\Support\FreeMode::until()) ? ' sampai '.$u->translatedFormat('j F Y') : '' }}. Admin tetap mengecek lowongan sebelum tayang.</p></div></div>
                @else
                <x-payment-info x-show="!credit">
                    <span class="lbl" style="margin-top:8px">Jumlah</span>
                    <b class="mono" style="font-size:24px" x-text="rupiah(total())"></b>
                </x-payment-info>
                @endif
                <div class="price-lines" aria-labelledby="j-sum-h">
                    <b id="j-sum-h">Ringkasan harga</b>
                    <dl>
                        <div><dt x-text="'Paket ' + pkgs[pkg].label + ' (' + pkgs[pkg].days + ' hari)'"></dt><dd class="mono" x-text="rupiah(pkgs[pkg].price)"></dd></div>
                        @if ($customDays)
                            <div x-show="extraDays() > 0"><dt x-text="'Tambahan hari: ' + extraDays() + ' x ' + rupiah(dayRate)"></dt><dd class="mono" x-text="rupiah(extraDays() * dayRate)"></dd></div>
                        @endif
                        @if ($featurable)
                            <div x-show="featured"><dt>Lowongan Disorot</dt><dd class="mono" x-text="rupiah(featuredPrice)"></dd></div>
                        @endif
                        <div><dt>Bisa dilamar oleh</dt><dd x-text="who[audience()]">{{ $who['semua'] }}</dd></div>
                        <div class="total"><dt x-text="'Total, tayang ' + onAir() + ' hari'"></dt><dd class="mono" x-text="@js($free) ? 'Gratis' : (credit ? '1 kredit' : rupiah(total()))"></dd></div>
                    </dl>
                    <p class="demo-note">Harga akhir dihitung ulang oleh sistem saat dikirim.</p>
                </div>
                <div x-show="!credit" @if ($free) hidden @endif>
                    @unless ($free)<x-file-drop name="payment_proof" id="j-proof" label="Bukti transfer" accept="image/jpeg,image/png,application/pdf"
                        placeholder="Pilih foto atau PDF bukti transfer" hint="JPG, PNG, atau PDF, maksimal 2 MB" />@endunless
                </div>
            </div>

            <div class="form-actions">
                <button type="button" class="btn btn-line" x-show="step > 1" @click="go(step - 1)">Sebelumnya</button>
                <span x-show="step === 1"></span>
                <button type="button" class="btn btn-ink" x-show="step < 3" @click="go(step + 1)">Lanjut</button>
                <button type="submit" class="btn btn-accent" x-show="step === 3" x-cloak data-umami-event="pasang-lowongan">Kirim untuk Verifikasi</button>
            </div>
        </form>

        <aside class="preview" aria-label="Pratinjau lowongan">
            <span class="lbl">Pratinjau di daftar lowongan</span>
            <article class="job" :class="pkg === 'tenaga_ahli' && 'hot'">
                <div class="strip" x-show="pkg === 'tenaga_ahli'" aria-hidden="true"></div>
                <div class="body">
                    <div style="display:flex;justify-content:space-between;gap:10px">
                        <span class="badge b-avail" x-show="pkg === 'tenaga_ahli'">Tenaga Ahli</span>
                        @if ($featurable)<span class="badge b-featured" x-show="featured" x-cloak><i class="ph ph-star" aria-hidden="true"></i> Disorot</span>@endif
                        <span class="lbl" x-show="pkg !== 'tenaga_ahli'" x-text="pkgs[pkg].label"></span>
                        <span class="lbl" x-text="'Tayang ' + onAir() + ' hari'"></span>
                    </div>
                    <span class="badge b-plain" style="margin-top:10px" :data-audience="audience()"><i class="ph" :class="audienceIcons[audience()]" aria-hidden="true"></i> <span x-text="audiences[audience()]">{{ \App\Models\JobPosting::AUDIENCES['semua'] }}</span></span>
                    <h3 x-text="f.title || 'Judul posisi Anda'"></h3>
                    <p class="co">{{ $company->name }} · <span x-text="f.location"></span></p>
                    <dl>
                        <dt class="lbl">Jenjang min.</dt><dd x-text="f.jenjang || '-'"></dd>
                        <dt class="lbl">Pengalaman</dt><dd x-text="f.exp ? f.exp + ' thn' : 'Fresh grad'"></dd>
                        <dt class="lbl">Durasi</dt><dd x-text="(f.duration || '-') + ' bln'"></dd>
                    </dl>
                </div>
            </article>
            <div class="sum"><span>Total</span><b class="mono" x-text="@js($free) ? 'Gratis' : (credit ? '1 kredit' : rupiah(total()))"></b></div>
        </aside>
    </div>
</div>
</x-layouts.app>
