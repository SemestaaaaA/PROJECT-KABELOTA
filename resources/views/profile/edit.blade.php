@php
    use App\Support\ProfileChoices;
    use App\Models\TalentEducation;
    $t = $talent;
    $OTHER = ProfileChoices::OTHER;
    $val = fn ($key, $default = '') => old($key, $t?->{$key} ?? $default);
    // Up to five SKK, no scan of the certificate. Each row's barcode/QR image is required when the admin checks it
    // on the LPJK site (skk_verification); Basic never asks for the image.
    $skkCheck = \App\Support\Package::has('skk_verification');
    $certs = $t?->certifications ?? collect();
    $cert = $certs->first();
    $skkBlank = ['cert_id' => '', 'jabatan_kerja' => '', 'jabatan_kerja_other' => '', 'jenjang' => '', 'expires_at' => '', 'barcode' => null];
    $barcodeUrl = fn ($id) => ($c = $certs->firstWhere('id', (int) $id)) && $c->hasBarcode() ? route('skk.barcode', $c) : null;
    $skkRows = collect(old('skk') ?? $certs->map(function ($c) {
        [$sel, $other] = ProfileChoices::toForm('jabatan_kerja', $c->jabatan_kerja);

        return ['cert_id' => (string) $c->id, 'jabatan_kerja' => $sel, 'jabatan_kerja_other' => $other, 'jenjang' => (string) $c->jenjang, 'expires_at' => $c->expires_at->toDateString()];
    })->all())->filter(fn ($r) => is_array($r))->take(\App\Models\Certification::MAX)
        ->map(fn ($r) => array_map(fn ($v) => is_scalar($v) ? (string) $v : '', array_intersect_key($r, $skkBlank)) + $skkBlank)
        ->map(fn ($r) => ['barcode' => $skkCheck ? $barcodeUrl($r['cert_id']) : null] + $r)->values()->all() ?: [$skkBlank];
    [$concSel, $concOther] = ProfileChoices::toForm('concentration', $t?->concentration);
    [$citySel, $cityOther] = ProfileChoices::toForm('city', $t?->city);
    // Education rows as the form opens them; a typed-in jurusan reopens as Lainnya plus its text.
    $eduBlank = ['level' => 'S1', 'major' => '', 'major_other' => '', 'institution' => '', 'graduation_year' => ''];
    $educations = collect(old('educations') ?? $t?->educations->map(function ($e) {
        [$sel, $other] = ProfileChoices::toForm('major', $e->major);

        return ['level' => $e->level, 'major' => $sel, 'major_other' => $other, 'institution' => (string) $e->institution, 'graduation_year' => (string) $e->graduation_year];
    })->all() ?? [])->filter(fn ($e) => is_array($e))->take(TalentEducation::MAX)
        ->map(fn ($e) => array_map(fn ($v) => is_scalar($v) ? (string) $v : '', array_intersect_key($e, $eduBlank)) + $eduBlank)->values()->all() ?: [$eduBlank];
    $fieldErrors = collect($errors->getMessages())->filter(fn ($m, $k) => str_starts_with($k, 'educations.') || in_array($k, ['concentration_other', 'skills_other', 'skills_custom'], true) || str_starts_with($k, 'skills_custom.') || preg_match('/^skk(_barcode)?\.\d+/', $k))
        ->map(fn ($m) => $m[0]);
    $projects = old('projects', $t?->projects->map(fn ($p) => [
        'name' => $p->name, 'position' => $p->position, 'location' => $p->location,
        'year_start' => $p->year_start, 'description' => $p->description,
    ])->all() ?: [['name' => '', 'position' => '', 'location' => '', 'year_start' => '', 'description' => '']]);
    // Placements: the known ones as ticks, a typed-in one reopens as "Lainnya" plus its text.
    $storedPrefs = $t?->preferred_locations ?? [];
    $prefCustom = collect($storedPrefs)->first(fn ($l) => ! ProfileChoices::isKnown('location', (string) $l));
    $prefs = (array) old('preferred_locations', array_values(array_filter($storedPrefs, fn ($l) => ProfileChoices::isKnown('location', (string) $l))) + ($prefCustom ? [99 => $OTHER] : []));
    $prefOther = old('preferred_location_other', (string) $prefCustom);
    $skills = old('skills', array_values(array_filter($t?->skills ?? [], fn ($s) => ProfileChoices::isKnown('skills', $s))));
    $skillsOther = old('skills_other', implode(', ', ProfileChoices::customSkills($t?->skills)));
    $errorStep = collect([
        1 => ['type', 'name', 'phone', 'email', 'city', 'bio', 'photo', 'linkedin_url', 'website_url'],
        2 => ['concentration', 'gpa', 'graduation_year', 'educations', 'experience_since', 'semester', 'thesis_topic', 'cv', 'transcript', 'skills'],
        3 => ['skk', 'projects'],
        4 => ['availability', 'preferred_locations', 'preferred_location_other', 'show_ring', 'consent'],
    ])->search(fn ($keys) => collect($errors->keys())->contains(fn ($e) => collect($keys)->contains(fn ($k) => str_starts_with($e, $k))));
    $hasFile = fn ($col) => (bool) $t?->{$col};
    // ?langkah=1..4 opens a step directly (e.g. "Ubah ketersediaan" on the dashboard); anything else starts at 1.
    $askedStep = request()->query('langkah');
    $askedStep = is_string($askedStep) && in_array($askedStep, ['1', '2', '3', '4'], true) ? (int) $askedStep : 1;
@endphp
<x-layouts.app title="Profil Saya · Kabelota">
<div class="wrap" @kb-file-invalid="const s = $event.target.closest('[data-step]'); if (s) step = +s.dataset.step" x-data="{
        step: {{ $errorStep ?: $askedStep }},
        steps: ['Data diri', 'Pendidikan & dokumen', 'Pengalaman', 'Ketersediaan'],
        OTHER: @js($OTHER),
        levels: @js(array_keys(config('kabelota.education_levels'))),
        maxEdu: {{ TalentEducation::MAX }},
        type: @js($val('type', 'alumni')),
        name: @js($val('name')),
        city: @js(old('city', $citySel)),
        cityOther: @js(old('city_other', $cityOther)),
        avail: @js(old('availability', $t?->availability?->value ?? 'tersedia')),
        ring: @js((bool) old('show_ring', $t?->show_ring ?? false)),
        skkVerified: @js((bool) $t?->isSkkVerified()),
        prefOtherOn: @js(in_array($OTHER, $prefs, true)),
        bio: @js($val('bio')),
        conc: @js(old('concentration', $concSel)),
        concOther: @js(old('concentration_other', $concOther)),
        educations: @js($educations).map((e, i) => ({ ...e, uid: i + 1 })),
        uid: {{ count($educations) }},
        errs: @js((object) $fieldErrors->all()),
        err(k) { return this.errs[k] || '' },
        clr(k) { delete this.errs[k] },
        since: @js($val('experience_since')),
        sem: @js($val('semester')),
        member: @js((bool) old('hmts_member', $t && $t->hmts_status !== 'pasif')),
        hmts: @js(old('hmts_status', $t && $t->hmts_status !== 'pasif' ? $t->hmts_status : '')),
        skills: @js(array_values((array) $skills)),
        skillsOther: @js(is_string($skillsOther) ? $skillsOther : ''),
        skillsOtherOn: @js(filled($skillsOther)),
        skks: @js($skkRows).map((r, i) => ({ ...r, uid: i + 1, picked: '', remove: false })),
        skkUid: {{ count($skkRows) }},
        maxSkk: {{ \App\Models\Certification::MAX }},
        addSkk() {
            if (this.skks.length >= this.maxSkk) return;
            const uid = ++this.skkUid;
            this.skks.push({ cert_id: '', jabatan_kerja: '', jabatan_kerja_other: '', jenjang: '', expires_at: '', barcode: null, uid, picked: '', remove: false });
            this.$nextTick(() => document.getElementById('skk-j-' + uid)?.focus());
        },
        removeSkk(i) {
            this.skks.splice(i, 1);
            Object.keys(this.errs).filter(k => /^skk(_barcode)?\./.test(k)).forEach(k => delete this.errs[k]);
            this.$nextTick(() => document.getElementById('skk-add')?.focus());
        },
        skkFilled() { return this.skks.filter(r => this.pick(r.jabatan_kerja, r.jabatan_kerja_other)) },
        projects: @js(array_values($projects)),
        photo: @js($t?->photoUrl()),
        files: { cv: @js($hasFile('cv_path')), transcript: @js($hasFile('transcript_path')) },
        go(n) { this.step = n; window.scrollTo({ top: 0, behavior: 'smooth' }) },
        initials() { return (this.name || 'Nama Anda').replace(/^(Muh\.|Moh\.)\s*/, '').split(/\s+/).slice(0, 2).map(w => w[0] || '').join('').toUpperCase() },
        pick(sel, other) { return sel === this.OTHER ? (other || '').trim() : sel },
        concText() { return this.pick(this.conc, this.concOther) },
        cityText() { return this.pick(this.city, this.cityOther) },
        ringVariant() { return this.type === 'mahasiswa' ? 'intern' : (this.member && this.hmts ? 'hmts' : 'open') },
        ringWaitsSkk() { return this.type === 'alumni' && !!this.jabatanText() && !this.skkVerified },
        ringOn() { return this.ring && this.avail === 'tersedia' && !this.ringWaitsSkk() },
        jabatanText() { const r = [...this.skkFilled()].sort((a, b) => (+b.jenjang || 0) - (+a.jenjang || 0))[0]; return r ? this.pick(r.jabatan_kerja, r.jabatan_kerja_other) : '' },
        headline() {
            const conc = this.concText();
            if (this.type === 'alumni') return this.jabatanText() || (conc ? 'Tenaga ahli ' + conc.toLowerCase() : 'Jabatan atau keahlian utama');
            return conc ? 'Mahasiswa, konsentrasi ' + conc.toLowerCase() : 'Mahasiswa';
        },
        eduFilled() { return this.educations.filter(e => e.level && this.pick(e.major, e.major_other)) },
        highestEdu() {
            const e = this.eduFilled().sort((a, b) => this.levels.indexOf(b.level) - this.levels.indexOf(a.level))[0];
            return e ? e.level + ' ' + this.pick(e.major, e.major_other) + (e.graduation_year ? ', ' + e.graduation_year : ' (sedang menempuh)') : '';
        },
        addEdu() {
            if (this.educations.length >= this.maxEdu) return;
            const top = Math.max(-1, ...this.educations.map(e => this.levels.indexOf(e.level)));
            const uid = ++this.uid;
            this.educations.push({ level: this.levels[Math.min(top + 1, this.levels.length - 1)], major: '', major_other: '', institution: '', graduation_year: '', uid });
            this.$nextTick(() => document.getElementById('ed-l-' + uid)?.focus());
        },
        removeEdu(i) {
            this.educations.splice(i, 1);
            // Server messages are keyed by the old row numbers; drop them so none lands on the wrong row.
            Object.keys(this.errs).filter(k => k.startsWith('educations.')).forEach(k => delete this.errs[k]);
            this.$nextTick(() => document.getElementById('ed-add')?.focus());
        },
        topJenjang() { return Math.max(0, ...this.skkFilled().map(r => +r.jenjang || 0)) || null },
        years() { return this.since ? Math.max(0, {{ now()->year }} - +this.since) : null },
        checklist() {
            const alumni = this.type === 'alumni';
            return [
                ['Foto profil', !!this.photo],
                ['Ringkasan singkat', !!this.bio.trim()],
                ['Riwayat pendidikan', this.eduFilled().length > 0],
                ['CV (PDF)', this.files.cv],
                ['Keahlian software', this.skills.length > 0 || (this.skillsOtherOn && !!this.skillsOther.trim())],
                [alumni ? 'SKK' : 'Transkrip nilai', alumni ? !!this.jabatanText() : this.files.transcript],
                [alumni ? 'Riwayat pekerjaan' : 'Riwayat organisasi dan kerja praktik', this.projects.some(p => p.name)],
            ];
        },
        percent() { const c = this.checklist(); return Math.round(c.filter(i => i[1]).length / c.length * 100) },
        async pickPhoto(e) { const f = await window.kbStabilizeFile(e.target); if (f) this.photo = URL.createObjectURL(f) },
    }">
    <div class="page-h">
        <h1>{{ $t ? 'Edit profil' : 'Buat profil' }}</h1>
        <p>Profil ini yang dilihat perusahaan saat mencari talenta. Nomor HP, email, dan dokumen tetap tersembunyi sampai Anda menerima tawaran.</p>
    </div>

    <nav class="steps-nav" aria-label="Langkah">
        <template x-for="(label, i) in steps" :key="i">
            <button type="button" @click="go(i + 1)" :aria-current="step === i + 1 ? 'step' : null" :class="step > i + 1 && 'done'">
                <span class="mono" x-text="i + 1"></span> <span x-text="label"></span>
            </button>
        </template>
    </nav>

    @if ($errors->any())
        <div class="err-box" role="alert" style="margin-bottom:16px">Ada {{ $errors->count() }} isian yang perlu diperbaiki. Kolom yang bermasalah ditandai merah.</div>
    @endif

    @feature('profile_completeness')
    <div class="mobile-progress" aria-hidden="true">
        <span>Kelengkapan profil</span><b class="mono" x-text="percent() + '%'"></b>
        <div class="bar"><span :style="'width:' + percent() + '%'"></span></div>
    </div>
    @endfeature

    <div class="wizard">
    <form method="post" action="{{ route('profile.store') }}" enctype="multipart/form-data" class="formcard" novalidate>
        @csrf

        {{-- 1. Data diri --}}
        <div data-step="1" x-show="step === 1" class="stack" style="gap:20px">
            <fieldset style="border:0;padding:0;margin:0">
                <legend class="fld-legend">Status saya sekarang</legend>
                <div class="status-pick">
                    <label :class="type === 'alumni' && 'on'"><input type="radio" name="type" value="alumni" x-model="type"><i class="ph ph-hard-hat" aria-hidden="true"></i><b>Alumni</b><span class="demo-note">Sudah lulus. Profil tampil sebagai tenaga ahli.</span></label>
                    <label :class="type === 'mahasiswa' && 'on'"><input type="radio" name="type" value="mahasiswa" x-model="type"><i class="ph ph-student" aria-hidden="true"></i><b>Mahasiswa</b><span class="demo-note">Masih kuliah. Profil diberi tanda Intern for Hire.</span></label>
                </div>
            </fieldset>
            <div class="photo-row">
                <label class="photo-pick" for="p-photo">
                    <template x-if="photo"><img :src="photo" alt="Pratinjau foto profil, dipotong bulat"></template>
                    <template x-if="!photo"><span class="mono" x-text="initials()"></span></template>
                </label>
                <div class="fld" style="flex:1">
                    <label for="p-photo">Foto profil <span class="demo-note">(opsional, disarankan)</span></label>
                    <input class="sr-only" id="p-photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" data-downscale @change="pickPhoto">
                    <label for="p-photo" class="btn btn-line btn-sm @error('photo') is-err @enderror" style="justify-self:start"><i class="ph ph-camera" aria-hidden="true"></i> <span x-text="photo ? 'Ganti Foto' : 'Pilih Foto'">Pilih Foto</span></label>
                    <span class="demo-note">Foto wajah dengan latar polos, JPG atau PNG maksimal 5 MB. Bagian tengah dipotong bulat seperti pratinjau ini.</span>
                    @error('photo')<span class="err">{{ $message }}</span>@enderror
                </div>
            </div>
            <div class="fld"><label for="p-name">Nama lengkap dan gelar</label>
                <input class="box @error('name') is-err @enderror" id="p-name" name="name" x-model="name" placeholder="mis. Nurul Hikmah Saleh, S.T." autocomplete="name">
                @error('name')<span class="err">{{ $message }}</span>@enderror</div>
            <div class="two">
                <div class="fld"><label for="p-phone">Nomor HP (WhatsApp)</label>
                    <input class="box @error('phone') is-err @enderror" id="p-phone" name="phone" value="{{ old('phone', $t?->phone) }}" inputmode="tel" autocomplete="tel" placeholder="08xx">
                    <span class="demo-note"><i class="ph ph-lock-simple" aria-hidden="true"></i> Tidak tampil di profil publik.</span>
                    @error('phone')<span class="err">{{ $message }}</span>@enderror</div>
                <div class="fld"><label for="p-email">Email</label>
                    <input class="box @error('email') is-err @enderror" id="p-email" name="email" type="email" value="{{ old('email', $t?->email ?? auth()->user()->email) }}" autocomplete="email">
                    <span class="demo-note">Email kontak untuk perusahaan, boleh beda dengan email login.</span>
                    @error('email')<span class="err">{{ $message }}</span>@enderror</div>
            </div>
            <div class="fld"><label for="p-city">Domisili</label>
                <select class="box @error('city') is-err @enderror" id="p-city" name="city" x-model="city">
                    <option value="">Pilih kabupaten atau kota</option>
                    @foreach (config('kabelota.locations') as $l)<option>{{ $l }}</option>@endforeach
                    <option value="{{ $OTHER }}">Lainnya (isi sendiri)</option>
                </select>
                @error('city')<span class="err">{{ $message }}</span>@enderror
                <div class="fld-other" x-show="city === OTHER" x-cloak>
                    <label for="p-city-o">Tulis kabupaten atau kota</label>
                    <input class="box @error('city_other') is-err @enderror" id="p-city-o" name="city_other" x-model="cityOther" :disabled="city !== OTHER" maxlength="{{ ProfileChoices::LIMITS['city'] }}" autocomplete="address-level2" placeholder="mis. Makassar" @error('city_other') aria-invalid="true" @enderror aria-describedby="p-city-oe">
                    @error('city_other')<span class="err" id="p-city-oe">{{ $message }}</span>@enderror
                </div></div>
            <fieldset class="hmts" style="margin:0">
                <legend class="fld-legend">Keanggotaan Himpunan Mahasiswa Teknik Sipil (HMTS)</legend>
                <input type="hidden" name="hmts_member" value="0">
                <label class="switch"><input type="checkbox" name="hmts_member" value="1" x-model="member"><span class="track" aria-hidden="true"></span> Saya terdaftar sebagai anggota HMTS</label>
                <div class="two" x-show="member" x-cloak style="margin-top:10px">
                    <div class="fld"><label for="p-hmts">Status keanggotaan</label>
                        <select class="box @error('hmts_status') is-err @enderror" id="p-hmts" name="hmts_status" x-model="hmts">
                            <option value="">Pilih status</option>
                            @foreach (collect(config('kabelota.hmts_statuses'))->except('pasif') as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                        </select>
                        @error('hmts_status')<span class="err">{{ $message }}</span>@enderror</div>
                    <div class="fld"><label for="p-hmts-pos">Jabatan <span class="demo-note">(opsional)</span></label>
                        <input class="box" id="p-hmts-pos" name="hmts_position" value="{{ old('hmts_position', $t?->hmts_position) }}" placeholder="mis. Koordinator Bidang Keilmuan 2025/2026"></div>
                </div>
                <p class="demo-note" x-show="!member" style="margin-top:6px">Kalau tidak dicentang, status keanggotaan tercatat sebagai Pasif.</p>
            </fieldset>
            <div class="fld"><label for="p-bio">Ringkasan singkat</label>
                <textarea class="box" id="p-bio" name="bio" rows="3" maxlength="500" x-model="bio" placeholder="mis. Berpengalaman di pengawasan jalan nasional, terbiasa dengan laporan MC dan kurva S."></textarea>
                <span class="demo-note"><span x-text="bio.length"></span>/500 karakter. Dua atau tiga kalimat sudah cukup.</span></div>
            <div class="two">
                <div class="fld"><label for="p-li">LinkedIn <span class="demo-note">(opsional)</span></label>
                    <input class="box @error('linkedin_url') is-err @enderror" id="p-li" name="linkedin_url" type="url" inputmode="url" maxlength="200" value="{{ old('linkedin_url', $t?->linkedin_url) }}" placeholder="https://www.linkedin.com/in/nama-anda" autocomplete="url" spellcheck="false" aria-describedby="p-li-h" @error('linkedin_url') aria-invalid="true" @enderror>
                    @error('linkedin_url')<span class="err">{{ $message }}</span>@enderror</div>
                <div class="fld"><label for="p-web">Portofolio atau situs web <span class="demo-note">(opsional)</span></label>
                    <input class="box @error('website_url') is-err @enderror" id="p-web" name="website_url" type="url" inputmode="url" maxlength="200" value="{{ old('website_url', $t?->website_url) }}" placeholder="https://portofolio-anda.com" spellcheck="false" aria-describedby="p-li-h" @error('website_url') aria-invalid="true" @enderror>
                    @error('website_url')<span class="err">{{ $message }}</span>@enderror</div>
            </div>
            <p class="demo-note" id="p-li-h" style="margin-top:-12px"><i class="ph ph-lock-simple" aria-hidden="true"></i> Hanya terlihat oleh perusahaan yang sudah masuk. Alamat harus diawali https://.</p>
        </div>

        {{-- 2. Pendidikan & dokumen --}}
        <div data-step="2" x-show="step === 2" x-cloak class="stack" style="gap:20px">
            <div class="two">
                <div class="fld"><label for="p-conc">Konsentrasi</label>
                    <select class="box @error('concentration') is-err @enderror" id="p-conc" name="concentration" x-model="conc">
                        <option value="">Pilih konsentrasi</option>
                        @foreach (config('kabelota.concentrations') as $k)<option>{{ $k }}</option>@endforeach
                        <option value="{{ $OTHER }}">Lainnya (isi sendiri)</option>
                    </select>
                    @error('concentration')<span class="err">{{ $message }}</span>@enderror
                    <div class="fld-other" x-show="conc === OTHER" x-cloak>
                        <label for="p-conc-o">Tulis konsentrasi</label>
                        <input class="box" id="p-conc-o" name="concentration_other" x-model="concOther" :disabled="conc !== OTHER" maxlength="{{ ProfileChoices::LIMITS['concentration'] }}" autocomplete="off" placeholder="mis. Teknik Pantai"
                            @input="clr('concentration_other')" :class="err('concentration_other') && 'is-err'" :aria-invalid="err('concentration_other') ? 'true' : null" aria-describedby="p-conc-oe">
                        <span class="err" id="p-conc-oe" x-show="err('concentration_other')" x-text="err('concentration_other')"></span>
                    </div></div>
                <div class="fld"><label for="p-gpa">IPK <span class="demo-note">(opsional)</span></label>
                    <input class="box @error('gpa') is-err @enderror" id="p-gpa" name="gpa" inputmode="decimal" value="{{ $val('gpa') }}" placeholder="mis. 3.45">
                    @error('gpa')<span class="err">{{ $message }}</span>@enderror</div>
            </div>
            <div class="two" x-show="type === 'alumni'">
                <div class="fld"><label for="p-since">Mulai bekerja di konstruksi <span class="demo-note">(opsional)</span></label>
                    <input class="box @error('experience_since') is-err @enderror" id="p-since" name="experience_since" inputmode="numeric" x-model="since" placeholder="mis. 2020">
                    <span class="demo-note" x-show="years() !== null" x-text="'Terhitung ' + years() + ' tahun pengalaman.'"></span>
                    <span class="demo-note" x-show="years() === null">Kosongkan kalau belum bekerja. Bisa diisi nanti.</span>
                    @error('experience_since')<span class="err">{{ $message }}</span>@enderror</div>
            </div>
            <div class="two" x-show="type === 'mahasiswa'" x-cloak>
                <div class="fld"><label for="p-sem">Semester sekarang</label>
                    <input class="box @error('semester') is-err @enderror" id="p-sem" name="semester" inputmode="numeric" x-model="sem" placeholder="mis. 7">
                    @error('semester')<span class="err">{{ $message }}</span>@enderror</div>
                <div class="fld"><label for="p-ta">Topik tugas akhir <span class="demo-note">(opsional)</span></label>
                    <input class="box" id="p-ta" name="thesis_topic" value="{{ $val('thesis_topic') }}"></div>
            </div>

            <fieldset class="edu" style="border:0;padding:0;margin:0">
                <legend class="fld-legend">Riwayat pendidikan</legend>
                <p class="demo-note" style="margin:-4px 0 10px">Mulai dari pendidikan yang paling relevan. Perusahaan melihat pendidikan tertinggi di kartu Anda.</p>
                <div class="stack" style="gap:10px">
                <template x-for="(e, i) in educations" :key="e.uid">
                    <fieldset class="rep edu-row">
                        <legend class="sr-only" x-text="'Pendidikan ' + (i + 1)"></legend>
                        <div class="edu-grid">
                            <div class="fld"><label :for="'ed-l-' + e.uid">Jenjang</label>
                                <select class="box" :id="'ed-l-' + e.uid" :name="'educations[' + i + '][level]'" x-model="e.level" @change="clr('educations.' + i + '.level')"
                                    :class="err('educations.' + i + '.level') && 'is-err'" :aria-invalid="err('educations.' + i + '.level') ? 'true' : null" :aria-describedby="'ed-le-' + e.uid">
                                    @foreach (config('kabelota.education_levels') as $lvl => $label)<option value="{{ $lvl }}">{{ $lvl }} · {{ $label }}</option>@endforeach
                                </select>
                                <span class="err" :id="'ed-le-' + e.uid" x-show="err('educations.' + i + '.level')" x-text="err('educations.' + i + '.level')"></span></div>
                            <div class="fld"><label :for="'ed-m-' + e.uid">Jurusan</label>
                                <select class="box" :id="'ed-m-' + e.uid" :name="'educations[' + i + '][major]'" x-model="e.major" @change="clr('educations.' + i + '.major')"
                                    :class="err('educations.' + i + '.major') && 'is-err'" :aria-invalid="err('educations.' + i + '.major') ? 'true' : null" :aria-describedby="'ed-me-' + e.uid">
                                    <option value="">Pilih jurusan</option>
                                    @foreach (config('kabelota.majors') as $m)<option>{{ $m }}</option>@endforeach
                                    <option value="{{ $OTHER }}">Lainnya (isi sendiri)</option>
                                </select>
                                <span class="err" :id="'ed-me-' + e.uid" x-show="err('educations.' + i + '.major')" x-text="err('educations.' + i + '.major')"></span>
                                <div class="fld-other" x-show="e.major === OTHER" x-cloak>
                                    <label :for="'ed-mo-' + e.uid">Tulis nama jurusan</label>
                                    <input class="box" :id="'ed-mo-' + e.uid" :name="'educations[' + i + '][major_other]'" x-model="e.major_other" :disabled="e.major !== OTHER"
                                        maxlength="{{ ProfileChoices::LIMITS['major'] }}" autocomplete="off" placeholder="mis. Teknik Kelautan" @input="clr('educations.' + i + '.major_other')"
                                        :class="err('educations.' + i + '.major_other') && 'is-err'" :aria-invalid="err('educations.' + i + '.major_other') ? 'true' : null" :aria-describedby="'ed-moe-' + e.uid">
                                    <span class="err" :id="'ed-moe-' + e.uid" x-show="err('educations.' + i + '.major_other')" x-text="err('educations.' + i + '.major_other')"></span>
                                </div></div>
                        </div>
                        <div class="two">
                            <div class="fld"><label :for="'ed-u-' + e.uid">Universitas atau kampus <span class="demo-note">(opsional)</span></label>
                                <input class="box" :id="'ed-u-' + e.uid" :name="'educations[' + i + '][institution]'" x-model="e.institution" maxlength="{{ ProfileChoices::LIMITS['institution'] }}" autocomplete="off" placeholder="mis. Universitas Tadulako"
                                    @input="clr('educations.' + i + '.institution')" :class="err('educations.' + i + '.institution') && 'is-err'" :aria-describedby="'ed-ue-' + e.uid">
                                <span class="err" :id="'ed-ue-' + e.uid" x-show="err('educations.' + i + '.institution')" x-text="err('educations.' + i + '.institution')"></span></div>
                            <div class="fld"><label :for="'ed-y-' + e.uid">Tahun lulus <span class="demo-note" x-show="type === 'mahasiswa'">(kosongkan kalau sedang menempuh)</span></label>
                                <input class="box" :id="'ed-y-' + e.uid" :name="'educations[' + i + '][graduation_year]'" x-model="e.graduation_year" inputmode="numeric" maxlength="4" autocomplete="off" placeholder="mis. 2021"
                                    @input="clr('educations.' + i + '.graduation_year')" :class="err('educations.' + i + '.graduation_year') && 'is-err'" :aria-invalid="err('educations.' + i + '.graduation_year') ? 'true' : null" :aria-describedby="'ed-ye-' + e.uid">
                                <span class="err" :id="'ed-ye-' + e.uid" x-show="err('educations.' + i + '.graduation_year')" x-text="err('educations.' + i + '.graduation_year')"></span></div>
                        </div>
                        <button type="button" class="linkbtn edu-del" x-show="educations.length > 1" @click="removeEdu(i)" :aria-label="'Hapus pendidikan ' + (i + 1)"><i class="ph ph-trash" aria-hidden="true"></i> Hapus</button>
                    </fieldset>
                </template>
                </div>
                @foreach (array_unique(array_merge($errors->get('educations'), $errors->get('graduation_year'))) as $msg)<span class="err" style="display:block;margin-top:8px">{{ $msg }}</span>@endforeach
                <button type="button" id="ed-add" class="btn btn-line btn-sm" style="margin-top:10px" x-show="educations.length < maxEdu" @click="addEdu()"><i class="ph ph-plus" aria-hidden="true"></i> Tambah pendidikan</button>
                <p class="demo-note" x-show="educations.length >= maxEdu" x-cloak style="margin-top:10px">Sudah {{ TalentEducation::MAX }} pendidikan, batas maksimal.</p>
            </fieldset>

            <fieldset style="border:0;padding:0;margin:0">
                <legend class="fld-legend">Keahlian software dan alat</legend>
                <div class="chip-picks">
                    @foreach (config('kabelota.skills') as $skill)
                        <label :class="skills.includes(@js($skill)) && 'on'"><input type="checkbox" name="skills[]" value="{{ $skill }}" x-model="skills"> {{ $skill }}</label>
                    @endforeach
                    <label :class="skillsOtherOn && 'on'"><input type="checkbox" x-model="skillsOtherOn" aria-controls="p-skills-o" @change="skillsOtherOn && $nextTick(() => $refs.skillsOther.focus())"> Lainnya</label>
                </div>
                <div class="fld fld-other" x-show="skillsOtherOn" x-cloak>
                    <label for="p-skills-o">Keahlian lain</label>
                    <input class="box" id="p-skills-o" x-ref="skillsOther" name="skills_other" x-model="skillsOther" :disabled="!skillsOtherOn" maxlength="300" autocomplete="off" placeholder="mis. Plaxis, GeoStudio"
                        @input="clr('skills_other'); clr('skills_custom')" :class="(err('skills_other') || err('skills_custom')) && 'is-err'" :aria-invalid="(err('skills_other') || err('skills_custom')) ? 'true' : null" aria-describedby="p-skills-oh p-skills-oe">
                    <span class="demo-note" id="p-skills-oh">Pisahkan dengan koma, paling banyak {{ ProfileChoices::MAX_CUSTOM_SKILLS }} item.</span>
                    <span class="err" id="p-skills-oe" x-show="err('skills_other') || err('skills_custom') || Object.keys(errs).some(k => k.startsWith('skills_custom.'))"
                        x-text="err('skills_other') || err('skills_custom') || errs[Object.keys(errs).find(k => k.startsWith('skills_custom.'))]"></span>
                </div>
            </fieldset>

            <div class="docs">
                <span class="fld-legend">Dokumen (PDF, maksimal 3 MB)</span>
                <x-doc-input name="cv" label="CV" hint="Riwayat hidup lengkap" :has="$hasFile('cv_path')" />
                <div x-show="type === 'mahasiswa'" x-cloak><x-doc-input name="transcript" label="Transkrip nilai" hint="Dari SIAKAD" :has="$hasFile('transcript_path')" /></div>
                <p class="demo-note"><i class="ph ph-lock-simple" aria-hidden="true"></i> Dokumen disimpan privat. Hanya perusahaan terverifikasi yang bisa mengunduh, dan Anda sendiri.</p>
            </div>
        </div>

        {{-- 3. Pengalaman --}}
        <div data-step="3" x-show="step === 3" x-cloak class="stack" style="gap:20px">
            <div x-show="type === 'alumni'" class="stack" style="gap:14px">
                <span class="fld-legend">SKK Konstruksi <span class="demo-note">(lewati kalau belum punya)</span></span>
                @if ($skkCheck)
                    <p class="demo-note" style="margin-top:-6px">Isi sampai {{ \App\Models\Certification::MAX }} SKK. Ketik di kotak jabatan untuk mencari dari daftar SKK Konstruksi; jenjangnya terisi otomatis. Admin Kabelota mencocokkan gambar barcode atau QR setiap SKK di situs LPJK. Kami tidak meminta scan sertifikat.</p>
                    @if ($t?->skk_review_note && $cert)
                        <div class="err-box" role="alert"><b>SKK ditolak admin.</b> {{ $t->skk_review_note }} Perbaiki datanya di bawah, lalu simpan profil.</div>
                    @elseif ($t?->isSkkVerified() && $cert)
                        <p class="demo-note"><i class="ph ph-seal-check" aria-hidden="true"></i> SKK Anda sudah terverifikasi. Kalau datanya diubah, admin akan mengecek ulang.</p>
                    @endif
                @else
                    <p class="demo-note" style="margin-top:-6px">Isi sampai {{ \App\Models\Certification::MAX }} SKK. Ketik di kotak jabatan untuk mencari dari daftar SKK Konstruksi; jenjangnya terisi otomatis. Kami tidak meminta scan sertifikat maupun barcode-nya.</p>
                @endif
                <template x-for="(r, i) in skks" :key="r.uid">
                <div class="rep skk-row">
                    <div class="skk-row-h">
                        <span class="lbl" x-text="'SKK ' + (i + 1)"></span>
                        <button type="button" class="btn btn-line btn-sm" x-show="skks.length > 1 || r.jabatan_kerja" @click="skks.length > 1 ? removeSkk(i) : Object.assign(r, { jabatan_kerja: '', jabatan_kerja_other: '', jenjang: '', expires_at: '' })" :aria-label="'Hapus SKK ' + (i + 1)"><i class="ph ph-trash" aria-hidden="true"></i> Hapus</button>
                    </div>
                    <input type="hidden" :name="`skk[${i}][cert_id]`" :value="r.cert_id">
                    <input type="hidden" :name="`skk[${i}][jabatan_kerja]`" :value="r.jabatan_kerja">
                    <div class="fld skk-pick" x-data="skkPicker({ url: @js(route('skk.catalog', ['v' => \App\Support\SkkCatalog::version()])), row: r, other: OTHER })" @click.outside="close()" @focusout="$el.contains($event.relatedTarget) || close()">
                        <label :for="'skk-j-' + r.uid">Jabatan kerja</label>
                        <div class="skk-search">
                            <i class="ph ph-magnifying-glass" aria-hidden="true"></i>
                            <input class="box" type="text" role="combobox" autocomplete="off" :id="'skk-j-' + r.uid" x-model="q" @focus="focusIn()" @input="typed(); clr(`skk.${i}.jabatan_kerja`)" @keydown="key($event)"
                                placeholder="Ketik, mis. jalan, gedung, K3" :aria-expanded="open ? 'true' : 'false'" :aria-controls="'skk-list-' + r.uid" aria-autocomplete="list"
                                :class="err(`skk.${i}.jabatan_kerja`) && 'is-err'">
                        </div>
                        <div class="skk-list" :id="'skk-list-' + r.uid" role="listbox" x-show="open" x-cloak x-transition.opacity.duration.120ms>
                            <p class="skk-empty" x-show="loading">Memuat daftar jabatan…</p>
                            <template x-for="g in groups()" :key="g.k">
                                <div role="group" :aria-label="g.k">
                                    <p class="skk-group" x-text="g.k"></p>
                                    <template x-for="o in g.items" :key="o.j">
                                        <button type="button" role="option" class="skk-opt" :aria-selected="active === o.i ? 'true' : 'false'" @mousedown.prevent @click="choose(o)" @mouseenter="active = o.i">
                                            <span class="skk-opt-j" x-text="o.j"></span>
                                            <span class="skk-opt-m" x-text="o.s + ' · Jenjang ' + o.l"></span>
                                        </button>
                                    </template>
                                </div>
                            </template>
                            <p class="skk-empty" x-show="!loading && q.trim() && !results().length">Tidak ada jabatan yang cocok.</p>
                            <button type="button" class="skk-own" @mousedown.prevent @click="writeOwn()"><i class="ph ph-pencil-simple" aria-hidden="true"></i> <span x-text="q.trim() ? 'Tulis sendiri: ' + q.trim() : 'Jabatan saya tidak ada di daftar'"></span></button>
                        </div>
                        <div class="fld-other" x-show="r.jabatan_kerja === OTHER" x-cloak>
                            <label :for="'skk-jo-' + r.uid">Tulis jabatan kerja</label>
                            <input class="box" data-other :id="'skk-jo-' + r.uid" :name="`skk[${i}][jabatan_kerja_other]`" x-model="r.jabatan_kerja_other" :disabled="r.jabatan_kerja !== OTHER" maxlength="{{ ProfileChoices::LIMITS['jabatan_kerja'] }}" autocomplete="off" placeholder="mis. Ahli Teknik Lingkungan"
                                @input="clr(`skk.${i}.jabatan_kerja_other`)" :class="err(`skk.${i}.jabatan_kerja_other`) && 'is-err'">
                        </div>
                        <template x-for="k in [`skk.${i}.jabatan_kerja`, `skk.${i}.jabatan_kerja_other`]" :key="k"><span class="err" x-show="err(k)" x-text="err(k)"></span></template>
                    </div>
                    <div class="two">
                        <div class="fld"><label :for="'skk-l-' + r.uid">Jenjang</label>
                            <select class="box" :id="'skk-l-' + r.uid" :name="`skk[${i}][jenjang]`" x-model="r.jenjang">
                                <option value="">Pilih jenjang</option>
                                @foreach (config('kabelota.jenjang') as $lvl => $label)<option value="{{ $lvl }}">{{ $lvl }} · {{ $label }}</option>@endforeach
                            </select></div>
                        <div class="fld"><label :for="'skk-e-' + r.uid">Berlaku sampai</label><input class="box" type="date" :id="'skk-e-' + r.uid" :name="`skk[${i}][expires_at]`" x-model="r.expires_at"></div>
                    </div>
                    @if ($skkCheck)
                    <div class="fld">
                        <span class="lbl">Gambar barcode atau QR SKK <span class="demo-note">(wajib kalau mengisi SKK)</span></span>
                        <div class="barcode-current" x-show="r.barcode" x-cloak>
                            <img :src="r.barcode" alt="Barcode SKK yang tersimpan" width="72" height="72" loading="lazy">
                            <label class="switch"><input type="checkbox" :name="`skk[${i}][barcode_remove]`" value="1" x-model="r.remove"><span class="track" aria-hidden="true"></span> Hapus gambar ini</label>
                        </div>
                        <div class="err-box" role="status" x-show="r.cert_id && !r.barcode" x-cloak><b>SKK Anda belum punya barcode.</b> Unggah gambarnya supaya admin bisa memverifikasi. Sampai itu, SKK tampil sebagai Belum diverifikasi.</div>
                        <input class="sr-only" :id="'skk-b-' + r.uid" :name="`skk_barcode[${i}]`" type="file" accept="image/jpeg,image/png,image/webp" data-downscale :aria-describedby="'skk-b-h'" @change="r.picked = $event.target.files[0]?.name || ''; clr(`skk_barcode.${i}`)">
                        <label :for="'skk-b-' + r.uid" class="btn btn-line btn-sm" :class="err(`skk_barcode.${i}`) && 'is-err'" style="justify-self:start"><i class="ph ph-qr-code" aria-hidden="true"></i> <span x-text="r.barcode ? 'Ganti gambar' : 'Pilih gambar'"></span></label>
                        <span class="demo-note" x-show="r.picked" x-text="'Dipilih: ' + r.picked"></span>
                        <span class="err" x-show="err(`skk_barcode.${i}`)" x-text="err(`skk_barcode.${i}`)"></span>
                    </div>
                    @endif
                </div>
                </template>
                <button type="button" id="skk-add" class="btn btn-line btn-sm" style="justify-self:start" x-show="skks.length < maxSkk" @click="addSkk()"><i class="ph ph-plus" aria-hidden="true"></i> Tambah SKK <span class="demo-note" x-text="'(' + skks.length + '/' + maxSkk + ')'"></span></button>
                @if ($skkCheck)
                    <p class="demo-note" id="skk-b-h">Barcode dipakai admin untuk mengecek SKK Anda di LPJK, dan hanya terlihat oleh admin (serta perusahaan yang sudah diizinkan: setelah SKK diverifikasi atau saat Anda melamar lowongannya). Foto bagian barcode saja, JPG, PNG, atau WebP maksimal 2 MB. Disimpan terenkripsi.</p>
                @endif
                @foreach (collect($errors->get('skk'))->merge($errors->get('skk_barcode'))->flatten()->unique() as $msg)<span class="err">{{ $msg }}</span>@endforeach
            </div>

            <div style="display:grid;gap:10px">
                <span class="fld-legend" x-text="type === 'alumni' ? 'Riwayat pekerjaan' : 'Riwayat organisasi dan kerja praktik'"></span>
                <template x-for="(p, i) in projects" :key="i">
                    <div class="rep">
                        <div class="fld"><label :for="'pr-n-' + i" x-text="type === 'alumni' ? 'Nama pekerjaan atau paket' : 'Nama kegiatan'"></label><input class="box" :id="'pr-n-' + i" :name="'projects[' + i + '][name]'" x-model="p.name" :placeholder="type === 'alumni' ? 'mis. Preservasi Jalan Ruas Tawaeli - Toboli' : 'mis. Asisten Laboratorium Mekanika Tanah'"></div>
                        <div class="three">
                            <div class="fld"><label :for="'pr-p-' + i">Posisi/jabatan</label><input class="box" :id="'pr-p-' + i" :name="'projects[' + i + '][position]'" x-model="p.position"></div>
                            <div class="fld"><label :for="'pr-l-' + i">Lokasi</label><input class="box" :id="'pr-l-' + i" :name="'projects[' + i + '][location]'" x-model="p.location"></div>
                            <div class="fld"><label :for="'pr-y-' + i">Tahun</label><input class="box" inputmode="numeric" :id="'pr-y-' + i" :name="'projects[' + i + '][year_start]'" x-model="p.year_start"></div>
                        </div>
                        <div class="fld"><label :for="'pr-d-' + i">Uraian tugas <span class="demo-note">(opsional)</span></label><textarea class="box" rows="2" :id="'pr-d-' + i" :name="'projects[' + i + '][description]'" x-model="p.description"></textarea></div>
                        <button type="button" class="linkbtn" x-show="projects.length > 1" @click="projects.splice(i, 1)"><i class="ph ph-trash" aria-hidden="true"></i> Hapus</button>
                    </div>
                </template>
                @foreach ($errors->get('projects.*') as $msgs)<span class="err">{{ $msgs[0] }}</span>@endforeach
                <button type="button" class="btn btn-line btn-sm" style="justify-self:start" @click="projects.push({ name: '', position: '', location: '', year_start: '', description: '' })"><i class="ph ph-plus" aria-hidden="true"></i> Tambah pengalaman</button>
            </div>
        </div>

        {{-- 4. Ketersediaan --}}
        <div data-step="4" x-show="step === 4" x-cloak class="stack" style="gap:20px">
            <fieldset style="border:0;padding:0;margin:0">
                <legend class="fld-legend">Status ketersediaan</legend>
                <div class="checks">
                    @foreach (\App\Enums\Availability::cases() as $a)
                        <label><input type="radio" name="availability" value="{{ $a->value }}" x-model="avail" @checked(old('availability', $t?->availability?->value ?? 'tersedia') === $a->value)> {{ $a->label() }}</label>
                    @endforeach
                </div>
            </fieldset>
            {{-- "Di mana saja" ticks every listed location in one go, so the talent shows up in every location filter. --}}
            <fieldset style="border:0;padding:0;margin:0" x-data="{ all: false, sync() { const b = [...$el.querySelectorAll('.pref-loc')]; this.all = b.length > 0 && b.every(c => c.checked); } }" x-init="sync()">
                <legend class="fld-legend">Bersedia ditempatkan di</legend>
                <label class="pref-anywhere"><input type="checkbox" x-model="all" @change="$el.closest('fieldset').querySelectorAll('.pref-loc').forEach(c => c.checked = all)"> <span><b>Di mana saja</b> <span class="demo-note">Pilih semua lokasi sekaligus</span></span></label>
                <div class="checks cols">
                    @foreach (config('kabelota.locations') as $l)
                        <label><input class="pref-loc" type="checkbox" name="preferred_locations[]" value="{{ $l }}" @checked(in_array($l, $prefs, true)) @change="sync()"> {{ $l }}</label>
                    @endforeach
                    <label><input type="checkbox" name="preferred_locations[]" value="{{ $OTHER }}" x-model="prefOtherOn" aria-controls="p-pref-o" @checked(in_array($OTHER, $prefs, true)) @change="prefOtherOn && $nextTick(() => $refs.prefOther.focus())"> Lainnya (isi sendiri)</label>
                </div>
                <div class="fld fld-other" x-show="prefOtherOn" x-cloak>
                    <label for="p-pref-o">Tulis lokasi lain</label>
                    <input class="box @error('preferred_location_other') is-err @enderror" id="p-pref-o" x-ref="prefOther" name="preferred_location_other" value="{{ $prefOther }}" :disabled="!prefOtherOn" maxlength="{{ ProfileChoices::LIMITS['location'] }}" autocomplete="off" placeholder="mis. Kalimantan Timur" @error('preferred_location_other') aria-invalid="true" @enderror>
                    @error('preferred_location_other')<span class="err">{{ $message }}</span>@enderror
                </div>
                @error('preferred_locations')<span class="err">{{ $message }}</span>@enderror
                @error('preferred_locations.*')<span class="err">{{ $message }}</span>@enderror
            </fieldset>
            <div class="ring-toggle">
                <input type="hidden" name="show_ring" value="0">
                <label class="switch"><input type="checkbox" name="show_ring" value="1" x-model="ring" aria-describedby="p-ring-h"><span class="track" aria-hidden="true"></span> <span>Tampilkan lencana cincin di foto (<span x-text="type === 'mahasiswa' ? '#INTERNREADY' : '#OPENTOWORK'">#OPENTOWORK</span>)</span></label>
                <span class="demo-note" id="p-ring-h">Cincin berwarna bertulisan di sekeliling foto, terlihat di kartu, profil, dan PDF. Foto Anda tidak diubah. Hanya tampil saat status Tersedia<span x-show="type === 'alumni'">, dan bila Anda mengisi SKK, setelah SKK diverifikasi admin</span>.</span>
                <span class="demo-note" x-show="ring && avail !== 'tersedia'" x-cloak><i class="ph ph-info" aria-hidden="true"></i> Cincin disembunyikan selama status bukan Tersedia.</span>
                <span class="demo-note" x-show="ring && avail === 'tersedia' && ringWaitsSkk()" x-cloak><i class="ph ph-hourglass-medium" aria-hidden="true"></i> Cincin muncul setelah SKK Anda diverifikasi admin.</span>
            </div>
            <div>
                <label class="consent"><input type="checkbox" name="consent" value="1" @checked(old('consent', (bool) $t)) aria-describedby="p-consent-more"> Saya setuju data saya diproses sesuai Kebijakan Privasi Kabelota (UU No. 27 Tahun 2022). Nama, foto, pendidikan, keahlian, dan SKK saya tampil di profil untuk perusahaan yang sudah masuk. Nomor HP, email, dan dokumen (CV, transkrip) hanya dibuka untuk perusahaan yang tawarannya saya terima. Saya dapat menarik persetujuan dan menghapus akun kapan saja.</label>
                <details class="consent-more" id="p-consent-more">
                    <summary>Apa artinya?</summary>
                    <ul>
                        <li><b>Tampil di profil</b> untuk perusahaan yang sudah masuk: nama, foto, pendidikan, keahlian, dan SKK (tanpa gambar barcode). Tamu hanya melihat kartu ringkas tanpa foto.</li>
                        <li><b>Dibuka setelah Anda menerima tawaran:</b> nomor HP, email, dan dokumen (CV, transkrip).</li>
                        <li><b>Pendataan alumni HMTS (opsional):</b> hanya bila Anda mencentangnya, nama, tahun lulus, konsentrasi, serta status dan jabatan HMTS dibagikan ke pendataan alumni Himpunan Mahasiswa Teknik Sipil. Email dan nomor HP boleh ikut dalam data itu bila Anda mencentangnya; dokumen dan nomor SKK tidak pernah ikut.</li>
                        <li><b>Hak Anda:</b> menarik persetujuan, menghapus akun, dan mengunduh data Anda kapan saja di <a class="textlink" href="{{ route('account') }}">Pengaturan akun</a>. Rinciannya di <a class="textlink" href="{{ route('privacy') }}">Kebijakan Privasi</a>.</li>
                    </ul>
                </details>
            </div>
            <div x-show="type === 'alumni'" x-cloak>
                <input type="hidden" name="hmts_share_consent" value="0">
                <label class="consent"><input type="checkbox" name="hmts_share_consent" value="1" @checked(old('hmts_share_consent', $t?->hmts_share_consent)) aria-describedby="p-hmts-share-h"> Izinkan data ini masuk pendataan alumni HMTS <span class="demo-note">(opsional)</span></label>
                <span class="demo-note" id="p-hmts-share-h">Nama, tahun lulus, konsentrasi, serta status dan jabatan HMTS Anda dibagikan ke pendataan alumni Himpunan Mahasiswa Teknik Sipil. Email dan nomor HP Anda juga dapat ikut dalam pendataan itu, hanya bila Anda mencentang izin ini. Boleh dikosongkan; profil tetap tersimpan, dan Anda bisa mencabutnya kapan saja.</span>
            </div>
            @error('consent')<span class="err">{{ $message }}</span>@enderror
        </div>

        <div class="form-actions">
            <button type="button" class="btn btn-line" x-show="step > 1" @click="go(step - 1)"><i class="ph ph-arrow-left" aria-hidden="true"></i> Sebelumnya</button>
            <span x-show="step === 1"></span>
            <button type="button" class="btn btn-ink" x-show="step < 4" @click="go(step + 1)">Lanjut <i class="ph ph-arrow-right" aria-hidden="true"></i></button>
            <button type="submit" class="btn btn-accent" x-show="step === 4" x-cloak>Simpan dan Lihat Profil</button>
        </div>
    </form>

    <aside class="preview" aria-label="Pratinjau kartu talenta">
        <span class="lbl">Pratinjau di hasil pencarian</span>
        <article class="tcard" :class="type === 'mahasiswa' && 'intern'">
            <div class="top">
                <span class="avr" :class="ringOn() && 'has-ring'" style="--avr:48px" aria-hidden="true">
                    <span class="av">
                        <template x-if="photo"><img :src="photo" alt=""></template>
                        <template x-if="!photo"><span x-text="initials()"></span></template>
                    </span>
                    @foreach (array_keys(\App\Support\AvatarRing::VARIANTS) as $variant)
                        <template x-if="ringOn() && ringVariant() === @js($variant)"><x-ring-svg :variant="$variant" /></template>
                    @endforeach
                </span>
                <div><h3 x-text="name || 'Nama Anda'"></h3><p class="role" x-text="headline()"></p>
                    <p class="edu-line" x-show="highestEdu()"><i class="ph ph-graduation-cap" aria-hidden="true"></i> <span x-text="highestEdu()"></span></p></div>
            </div>
            <div class="tblock">
                <template x-if="type === 'alumni'"><div><span class="lbl">Jenjang</span><span class="v" x-text="topJenjang() || '-'"></span></div></template>
                <template x-if="type === 'alumni'"><div><span class="lbl">Pengalaman</span><span class="v" x-text="years() !== null ? years() + ' thn' : '-'"></span></div></template>
                <template x-if="type === 'mahasiswa'"><div><span class="lbl">Status</span><span class="v">Mhs</span></div></template>
                <template x-if="type === 'mahasiswa'"><div><span class="lbl">Semester</span><span class="v" x-text="sem || '-'"></span></div></template>
                <div><span class="lbl">Lokasi</span><span class="v" style="font-family:var(--f-body);font-weight:600" x-text="cityText() || '-'"></span></div>
            </div>
            <div class="st">
                <span class="badge b-avail" x-show="type === 'alumni'">Tersedia</span>
                <span class="badge b-intern" x-show="type === 'mahasiswa'"><i class="ph ph-student" aria-hidden="true"></i> Intern for Hire</span>
            </div>
        </article>

        @feature('profile_completeness')
        <div class="meter">
            <div class="meter-h"><b>Kelengkapan profil</b><span class="mono" x-text="percent() + '%'"></span></div>
            <div class="bar" role="progressbar" aria-label="Kelengkapan profil" :aria-valuenow="percent()" aria-valuemin="0" aria-valuemax="100"><span :style="'width:' + percent() + '%'"></span></div>
            <ul>
                <template x-for="[label, done] in checklist()" :key="label">
                    <li :class="done && 'done'"><i class="ph" :class="done ? 'ph-check-circle' : 'ph-circle'" aria-hidden="true"></i> <span x-text="label"></span></li>
                </template>
            </ul>
            <p class="demo-note">Profil yang lengkap lebih mudah dinilai HRD, terutama CV dan SKK.</p>
        </div>
        @endfeature
    </aside>
    </div>
</div>
</x-layouts.app>
