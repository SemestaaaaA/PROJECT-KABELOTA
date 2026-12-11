@php
    $OTHER = \App\Support\ProfileChoices::OTHER;
    $known = in_array($job->concentration, config('kabelota.concentrations'), true);
    $conc = old('concentration', $job->concentration === null ? '' : ($known ? $job->concentration : $OTHER));
@endphp
<x-layouts.app title="Perbaiki Lowongan · Kabelota">
<div class="wrap" style="max-width:820px">
    <div class="page-h">
        <span class="badge b-contract">Perlu revisi</span>
        <h1 style="margin-top:12px">Perbaiki lowongan</h1>
        <p>{{ $job->title }} · paket {{ $job->packageLabel() }}. Pembayaran dan paket tetap, tidak perlu bayar ulang.</p>
    </div>

    <section class="tender-alert is-warn" aria-labelledby="jr-h" style="margin-top:20px">
        <i class="ph ph-note-pencil" aria-hidden="true"></i>
        <div>
            <h2 id="jr-h">Catatan dari admin</h2>
            <blockquote class="tender-alert-quote">{{ $job->revision_note ?: 'Periksa lagi isian lowongan Anda.' }}</blockquote>
            <p>Ubah bagian yang diminta, lalu tekan Kirim perbaikan. Admin mengecek lagi, biasanya di hari kerja yang sama.</p>
        </div>
    </section>

    <form method="post" action="{{ route('jobs.posting.resubmit', $job) }}" class="formcard stack" style="margin-top:20px;gap:16px" x-data="{ conc: @js((string) $conc) }">@csrf
        <div class="fld"><label for="r-title">Judul posisi</label>
            <input class="box @error('title') is-err @enderror" id="r-title" name="title" value="{{ old('title', $job->title) }}" maxlength="140" required>
            @error('title')<span class="err">{{ $message }}</span>@enderror</div>
        <div class="two">
            <div class="fld"><label for="r-loc">Lokasi</label>
                <select class="box @error('location') is-err @enderror" id="r-loc" name="location">
                    @foreach (config('kabelota.locations') as $l)<option @selected(old('location', $job->location) === $l)>{{ $l }}</option>@endforeach
                </select>
                @error('location')<span class="err">{{ $message }}</span>@enderror</div>
            <div class="fld"><label for="r-dur">Durasi kontrak (bulan)</label>
                <input class="box @error('duration_months') is-err @enderror" id="r-dur" name="duration_months" inputmode="numeric" value="{{ old('duration_months', $job->duration_months) }}">
                @error('duration_months')<span class="err">{{ $message }}</span>@enderror</div>
        </div>
        <div class="fld"><label for="r-conc">Konsentrasi</label>
            <select class="box @error('concentration') is-err @enderror" id="r-conc" name="concentration" x-model="conc">
                <option value="">Semua konsentrasi</option>
                @foreach (config('kabelota.concentrations') as $k)<option>{{ $k }}</option>@endforeach
                <option value="{{ $OTHER }}">Lainnya (isi sendiri)</option>
            </select>
            <input class="box @error('concentration_other') is-err @enderror" style="margin-top:8px" name="concentration_other" value="{{ old('concentration_other', $known ? '' : $job->concentration) }}" maxlength="60" aria-label="Konsentrasi lain" x-show="conc === @js($OTHER)" x-cloak :disabled="conc !== @js($OTHER)">
            @error('concentration_other')<span class="err">{{ $message }}</span>@enderror</div>
        <div class="two">
            <div class="fld"><label for="r-jen">Jenjang SKK minimal</label>
                <select class="box" id="r-jen" name="min_jenjang">
                    <option value="">Tidak disyaratkan</option>
                    @foreach (config('kabelota.jenjang') as $lvl => $label)<option value="{{ $lvl }}" @selected((string) old('min_jenjang', $job->min_jenjang) === (string) $lvl)>{{ $lvl }} · {{ $label }}</option>@endforeach
                </select></div>
            <div class="fld"><label for="r-exp">Pengalaman minimal (tahun)</label>
                <input class="box @error('min_experience') is-err @enderror" id="r-exp" name="min_experience" inputmode="numeric" value="{{ old('min_experience', $job->min_experience) }}" placeholder="Kosongkan kalau untuk fresh graduate">
                @error('min_experience')<span class="err">{{ $message }}</span>@enderror</div>
        </div>
        <div class="fld"><label for="r-desc">Deskripsi pekerjaan</label>
            <textarea class="box @error('description') is-err @enderror" id="r-desc" name="description" rows="7" maxlength="3000">{{ old('description', $job->description) }}</textarea>
            @error('description')<span class="err">{{ $message }}</span>@enderror</div>
        <div style="display:flex;gap:10px;flex-wrap:wrap">
            <button class="btn btn-accent" type="submit"><i class="ph ph-paper-plane-tilt" aria-hidden="true"></i> Kirim perbaikan</button>
            <a class="btn btn-line" href="{{ route('company.jobs') }}">Nanti saja</a>
        </div>
    </form>
</div>
</x-layouts.app>
