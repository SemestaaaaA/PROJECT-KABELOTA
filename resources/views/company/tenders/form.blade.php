@php
    use App\Models\Tender;
    use App\Support\JobPrices;
    use App\Support\TenderPositions;

    $editing = $tender !== null;
    $revision = $editing && $tender->isPaid();
    $customDays = \App\Support\Package::has('custom_duration') && ! $revision;
    $limit = $revision && $tender->paid_positions ? min(Tender::MAX_POSITIONS, $tender->paid_positions) : Tender::MAX_POSITIONS;
    $field = fn (string $key, $fallback = '') => old($key, $editing ? $tender->{$key} : $fallback);

    // Rows: the posted ones after a validation error (plain strings only), else the stored ones, else one empty row.
    $clean = fn ($row) => is_array($row) ? collect(TenderPositions::FIELDS)->mapWithKeys(fn ($f) => [$f => is_scalar($row[$f] ?? null) ? (string) $row[$f] : ''])->all() : null;
    $posted = old('positions');
    $rows = is_array($posted)
        ? array_values(array_filter(array_map($clean, $posted)))
        : ($editing ? $tender->positions->map(fn ($p) => $p->only(TenderPositions::FIELDS))->all() : [['group' => 'ahli', 'quota' => 1]]);
    $rows = array_values(array_filter($rows, fn ($r) => array_key_exists($r['group'] ?? '', Tender::GROUPS)));

    $audience = ['ahli' => ['ph-graduation-cap', 'Hanya alumni'], 'sub_ahli' => ['ph-graduation-cap', 'Hanya alumni'], 'pendukung' => ['ph-users-three', 'Alumni dan mahasiswa']];
    $config = [
        'rows' => $rows,
        'groups' => Tender::GROUPS,
        'days' => $customDays ? (string) $field('days', '') : '',
        'errors' => collect($errors->getMessages())->filter(fn ($m, $k) => str_starts_with($k, 'positions.'))->all(),
        'maxRows' => Tender::MAX_POSITIONS,
        'limit' => $limit,
        'price' => [
            'base' => JobPrices::tenderPrice(), 'block' => JobPrices::tenderExtraBlock(), 'size' => JobPrices::tenderBlockSize(),
            'baseDays' => JobPrices::tenderDays(), 'maxDays' => max(JobPrices::tenderDays(), JobPrices::maxDays()),
            'rate' => JobPrices::extraDay(), 'custom' => $customDays, 'fixedDays' => $revision ? $tender->days : JobPrices::tenderDays(),
        ],
    ];
    $title = $editing ? 'Ubah Tender Proyek' : 'Pasang Tender Proyek';
@endphp
<x-layouts.app :title="$title.' · Kabelota'">
<div class="wrap" x-data="tenderForm(@js($config))">
    <a class="back-link" href="{{ $editing ? route('company.tenders.show', $tender) : route('company.tenders.index') }}"><i class="ph ph-arrow-left" aria-hidden="true"></i> {{ $editing ? 'Kembali ke tender' : 'Tender Proyek' }}</a>
    <div class="page-h">
        <h1>{{ $title }}</h1>
        <p>Atas nama <b>{{ $company->name }}</b>. Satu tender berisi banyak posisi, dibayar sekali. Simpan sebagai draf dulu; biaya baru dibayar saat dikirim untuk verifikasi.</p>
    </div>

    @if ($revision)
        <div class="tender-note is-warn" role="note">
            <i class="ph ph-note-pencil" aria-hidden="true"></i>
            <div><b>Revisi tanpa biaya baru</b>
                <p>Pembayaran sebelumnya tetap berlaku untuk {{ $limit }} posisi dan {{ $tender->days }} hari tayang.@if ($tender->revision_note) Catatan admin: {{ $tender->revision_note }}@endif</p></div>
        </div>
    @endif

    @if ($errors->any())
        <div class="err-box" role="alert" style="margin-bottom:16px">Ada isian yang perlu diperbaiki. Kolom yang bermasalah ditandai merah.@error('positions') {{ $message }}@enderror</div>
    @endif

    <form method="post" action="{{ $editing ? route('company.tenders.update', $tender) : route('company.tenders.store') }}" class="tender-layout" novalidate>
        @csrf
        @if ($editing) @method('PUT') @endif

        <div class="tender-main">
            <section class="formcard tender-card" aria-labelledby="tf-info-h">
                <h2 class="tender-sec-h" id="tf-info-h">Informasi tender</h2>
                <div class="fld"><label for="tf-title">Judul tender</label>
                    <input class="box @error('title') is-err @enderror" id="tf-title" name="title" value="{{ $field('title') }}" maxlength="160" required
                        aria-describedby="tf-title-hint" placeholder="mis. Konsultan MK Gedung Rawat Inap RSUD Undata">
                    <span class="demo-note" id="tf-title-hint">Tampil sebagai judul di halaman tender.</span>
                    @error('title')<span class="err">{{ $message }}</span>@enderror</div>
                <div class="two">
                    <div class="fld"><label for="tf-project">Nama proyek</label>
                        <input class="box @error('project_name') is-err @enderror" id="tf-project" name="project_name" value="{{ $field('project_name') }}" maxlength="200" required
                            placeholder="mis. Pembangunan Gedung Rawat Inap Tahap II">
                        @error('project_name')<span class="err">{{ $message }}</span>@enderror</div>
                    <div class="fld"><label for="tf-loc">Lokasi</label>
                        <select class="box @error('location') is-err @enderror" id="tf-loc" name="location">
                            @foreach (config('kabelota.locations') as $l)<option @selected($field('location', 'Palu') === $l)>{{ $l }}</option>@endforeach
                        </select>
                        @error('location')<span class="err">{{ $message }}</span>@enderror</div>
                </div>
                @if ($customDays)
                    <div class="fld tf-days"><label for="tf-days">Lama tayang (hari)</label>
                        <input class="box @error('days') is-err @enderror" type="number" id="tf-days" name="days" inputmode="numeric" x-model="days"
                            min="{{ JobPrices::tenderDays() }}" max="{{ JobPrices::maxDays() }}" placeholder="{{ JobPrices::tenderDays() }}" aria-describedby="tf-days-hint">
                        <span class="demo-note" id="tf-days-hint">Paket sudah termasuk {{ JobPrices::tenderDays() }} hari. Tiap hari tambahan {{ JobPrices::rupiah(JobPrices::extraDay()) }}, maksimal {{ JobPrices::maxDays() }} hari.</span>
                        @error('days')<span class="err">{{ $message }}</span>@enderror</div>
                @endif
                <div class="fld"><label for="tf-desc">Deskripsi</label>
                    <textarea class="box @error('description') is-err @enderror" id="tf-desc" name="description" rows="5" maxlength="5000" required
                        placeholder="Lingkup pekerjaan, masa pelaksanaan, lokasi penempatan, fasilitas, dan dokumen yang perlu disiapkan pelamar.">{{ $field('description') }}</textarea>
                    @error('description')<span class="err">{{ $message }}</span>@enderror</div>
            </section>

            <div class="tender-pos-h">
                <h2 class="tender-sec-h">Posisi yang dicari</h2>
                <p class="demo-note">Satu baris per posisi. Kuota adalah jumlah orang untuk posisi itu. Total <b class="mono" x-text="headcount()">{{ TenderPositions::headcount($rows) }}</b> dari {{ $limit }} posisi.</p>
                <p class="err" role="alert" x-show="over()" x-cloak>Total kuota melebihi {{ $limit }} posisi. Kurangi kuota atau hapus posisi.</p>
            </div>

            @foreach (Tender::GROUPS as $gkey => $glabel)
                <section class="tender-group" aria-labelledby="tg-{{ $gkey }}-h">
                    <header class="tender-group-h">
                        <h3 id="tg-{{ $gkey }}-h">{{ $glabel }}</h3>
                        <span class="badge b-plain"><i class="ph {{ $audience[$gkey][0] }}" aria-hidden="true"></i> {{ $audience[$gkey][1] }}</span>
                        <span class="demo-note tg-count" x-text="inGroup('{{ $gkey }}').length ? groupCount('{{ $gkey }}') + ' orang' : 'Belum ada posisi'"></span>
                    </header>
                    <ol class="tp-rows" x-show="inGroup('{{ $gkey }}').length">
                        <template x-for="(row, n) in inGroup('{{ $gkey }}')" :key="row.uid">
                            <li class="tp-row">
                                <fieldset>
                                    <legend class="tp-legend"><span class="tp-num mono" x-text="n + 1" aria-hidden="true"></span><span class="sr-only" x-text="'Posisi ' + (n + 1) + ', {{ $glabel }}'"></span></legend>
                                    <input type="hidden" :name="name(row, 'group')" :value="row.group">
                                    <div class="tp-grid">
                                        <div class="fld tp-title"><label :for="'tp-title-' + row.uid">Posisi</label>
                                            <input class="box" :id="'tp-title-' + row.uid" :name="name(row, 'title')" x-model="row.title" maxlength="140" required
                                                :class="err(row, 'title') && 'is-err'" @input="clear(row, 'title')" :aria-invalid="err(row, 'title') ? 'true' : null" :aria-describedby="err(row, 'title') ? 'tp-title-e-' + row.uid : null">
                                            <span class="err" :id="'tp-title-e-' + row.uid" x-show="err(row, 'title')" x-text="err(row, 'title')"></span></div>
                                        <div class="fld tp-edu"><label :for="'tp-edu-' + row.uid">Pendidikan</label>
                                            <input class="box" :id="'tp-edu-' + row.uid" :name="name(row, 'education')" x-model="row.education" maxlength="120" list="tp-edu-list"
                                                :class="err(row, 'education') && 'is-err'" :aria-describedby="err(row, 'education') ? 'tp-edu-e-' + row.uid : null">
                                            <span class="err" :id="'tp-edu-e-' + row.uid" x-show="err(row, 'education')" x-text="err(row, 'education')"></span></div>
                                        <div class="fld tp-level"><label :for="'tp-level-' + row.uid">Jenjang SKK</label>
                                            <select class="box" :id="'tp-level-' + row.uid" :name="name(row, 'skk_level')" x-model="row.skk_level" @change="clear(row, 'skk_field')"
                                                :class="err(row, 'skk_level') && 'is-err'" :aria-describedby="err(row, 'skk_level') ? 'tp-level-e-' + row.uid : null">
                                                <option value="">Non SKK</option>
                                                @foreach (Tender::SKK_LEVELS as $level => $levelLabel)<option value="{{ $level }}">{{ $levelLabel }} (jenjang {{ $level }})</option>@endforeach
                                            </select>
                                            <span class="err" :id="'tp-level-e-' + row.uid" x-show="err(row, 'skk_level')" x-text="err(row, 'skk_level')"></span></div>
                                        <div class="fld tp-skk"><label :for="'tp-skk-' + row.uid">Bidang SKK</label>
                                            <input class="box" :id="'tp-skk-' + row.uid" :name="name(row, 'skk_field')" x-model="row.skk_field" maxlength="160" list="tp-skk-list"
                                                :disabled="row.skk_level === ''" :placeholder="row.skk_level === '' ? 'Tidak disyaratkan' : 'mis. Ahli Teknik Jalan'"
                                                :class="err(row, 'skk_field') && 'is-err'" @input="clear(row, 'skk_field')" :aria-describedby="err(row, 'skk_field') ? 'tp-skk-e-' + row.uid : null">
                                            <span class="err" :id="'tp-skk-e-' + row.uid" x-show="err(row, 'skk_field')" x-text="err(row, 'skk_field')"></span></div>
                                        <div class="fld tp-exp"><label :for="'tp-exp-' + row.uid">Pengalaman (tahun)</label>
                                            <input class="box" type="number" inputmode="numeric" min="0" max="40" :id="'tp-exp-' + row.uid" :name="name(row, 'experience_years')" x-model="row.experience_years"
                                                :class="err(row, 'experience_years') && 'is-err'" :aria-describedby="err(row, 'experience_years') ? 'tp-exp-e-' + row.uid : null">
                                            <span class="err" :id="'tp-exp-e-' + row.uid" x-show="err(row, 'experience_years')" x-text="err(row, 'experience_years')"></span></div>
                                        <div class="fld tp-quota"><label :for="'tp-quota-' + row.uid">Kuota (orang)</label>
                                            <input class="box" type="number" inputmode="numeric" min="1" max="{{ $limit }}" required :id="'tp-quota-' + row.uid" :name="name(row, 'quota')" x-model="row.quota"
                                                :class="err(row, 'quota') && 'is-err'" @input="clear(row, 'quota')" :aria-describedby="err(row, 'quota') ? 'tp-quota-e-' + row.uid : null">
                                            <span class="err" :id="'tp-quota-e-' + row.uid" x-show="err(row, 'quota')" x-text="err(row, 'quota')"></span></div>
                                        <button type="button" class="btn btn-line tp-remove" @click="remove(row)" :aria-label="'Hapus posisi ' + (row.title || (n + 1))">
                                            <i class="ph ph-trash" aria-hidden="true"></i><span class="tp-remove-label">Hapus</span></button>
                                    </div>
                                </fieldset>
                            </li>
                        </template>
                    </ol>
                    <button type="button" class="btn btn-line tp-add" id="tp-add-{{ $gkey }}" @click="add('{{ $gkey }}')" :disabled="full()">
                        <i class="ph ph-plus" aria-hidden="true"></i> Tambah posisi
                    </button>
                </section>
            @endforeach
            <p class="sr-only" aria-live="polite" x-text="announce"></p>
            <datalist id="tp-edu-list">@foreach (TenderPositions::EDUCATION as $e)<option value="{{ $e }}"></option>@endforeach</datalist>
            <datalist id="tp-skk-list">@foreach (array_keys(config('kabelota.jabatan_kerja')) as $j)<option value="{{ $j }}"></option>@endforeach</datalist>
            <noscript><p class="err-box">Formulir posisi butuh JavaScript. Aktifkan JavaScript di peramban Anda.</p></noscript>
        </div>

        <aside class="tender-aside" aria-labelledby="tf-sum-h">
            <div class="price-lines">
                <b id="tf-sum-h">Ringkasan</b>
                <dl>
                    <div><dt>Posisi</dt><dd><span class="mono" x-text="headcount()">{{ TenderPositions::headcount($rows) }}</span> orang</dd></div>
                    @if ($revision)
                        <div><dt>Dibayar</dt><dd class="mono">{{ JobPrices::rupiah($tender->price) }}</dd></div>
                        <div><dt>Mencakup</dt><dd>{{ $limit }} posisi, {{ $tender->days }} hari</dd></div>
                        <div class="total"><dt>Biaya revisi</dt><dd class="mono">Rp0</dd></div>
                    @else
                        <div><dt>Paket sampai {{ JobPrices::tenderBlockSize() }} posisi, {{ JobPrices::tenderDays() }} hari</dt><dd class="mono">{{ JobPrices::rupiah(JobPrices::tenderPrice()) }}</dd></div>
                        <div x-show="blocks() > 0" x-cloak><dt x-text="'Tambahan ' + blocks() + ' x {{ JobPrices::tenderBlockSize() }} posisi'"></dt><dd class="mono" x-text="rupiah(blocks() * {{ JobPrices::tenderExtraBlock() }})"></dd></div>
                        @if ($customDays)
                            <div x-show="extraDays() > 0" x-cloak><dt x-text="'Tambahan ' + extraDays() + ' hari x {{ JobPrices::rupiah(JobPrices::extraDay()) }}'"></dt><dd class="mono" x-text="rupiah(extraDays() * {{ JobPrices::extraDay() }})"></dd></div>
                        @endif
                        <div class="total"><dt x-text="'Total, tayang ' + onAir() + ' hari'">Total</dt><dd class="mono" x-text="rupiah(total())">{{ JobPrices::rupiah(JobPrices::tenderPrice()) }}</dd></div>
                    @endif
                </dl>
                <p class="demo-note">{{ $revision ? 'Revisi dikirim ulang ke antrean tanpa pembayaran baru.' : 'Menyimpan draf gratis. Harga akhir dihitung ulang oleh sistem saat tender dikirim.' }}</p>
            </div>
            <ul class="tender-facts">
                <li><i class="ph ph-graduation-cap" aria-hidden="true"></i> Tenaga Ahli dan Sub Professional hanya bisa dilamar alumni.</li>
                <li><i class="ph ph-users-three" aria-hidden="true"></i> Tenaga Pendukung bisa dilamar alumni dan mahasiswa.</li>
                <li><i class="ph ph-shield-check" aria-hidden="true"></i> Tender tayang setelah admin memeriksa bukti bayar dan dokumen tender.</li>
            </ul>
        </aside>

        <div class="form-actions tender-actions">
            <a class="btn btn-line" href="{{ $editing ? route('company.tenders.show', $tender) : route('company.tenders.index') }}">Batal</a>
            <div class="tender-actions-sum" aria-hidden="true">@unless ($revision)<span class="lbl">Total</span> <b class="mono" x-text="rupiah(total())">{{ JobPrices::rupiah(JobPrices::tenderPrice()) }}</b>@endunless</div>
            <button type="submit" class="btn btn-accent" :disabled="over() || rows.length === 0"><i class="ph ph-floppy-disk" aria-hidden="true"></i> {{ $editing ? 'Simpan perubahan' : 'Simpan draf' }}</button>
        </div>
    </form>
</div>
</x-layouts.app>
