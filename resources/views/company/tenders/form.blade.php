@php
    use App\Models\Tender;
    use App\Support\JobPrices;
    use App\Support\TenderPositions;

    $editing = $tender !== null;
    $revision = $editing && $tender->isPaid();
    $customDays = \App\Support\Package::has('custom_duration') && ! $revision;
    $limit = $revision && $tender->paid_positions ? min(Tender::MAX_POSITIONS, $tender->paid_positions) : Tender::MAX_POSITIONS;
    $field = fn (string $key, $fallback = '') => old($key, $editing ? $tender->{$key} : $fallback);

    // Rows in the posted shape (select value plus {field}_other): the posted ones after a validation error (plain
    // strings only), else the stored ones turned into select state, else one empty row.
    $clean = fn ($row) => is_array($row) ? collect(TenderPositions::formFields())->mapWithKeys(fn ($f) => [$f => is_scalar($row[$f] ?? null) ? (string) $row[$f] : ''])->all() : null;
    $posted = old('positions');
    $rows = is_array($posted)
        ? array_values(array_filter(array_map($clean, $posted)))
        : ($editing ? $tender->positions->map(fn ($p) => TenderPositions::toForm($p->only(TenderPositions::FIELDS)))->all() : [TenderPositions::toForm(['group' => 'ahli', 'quota' => 1, 'skk_level' => null, 'skk_field' => null])]);
    $rows = array_values(array_filter($rows, fn ($r) => array_key_exists($r['group'] ?? '', Tender::GROUPS)));

    $audience = ['ahli' => ['ph-graduation-cap', 'Hanya alumni'], 'sub_ahli' => ['ph-graduation-cap', 'Hanya alumni'], 'pendukung' => ['ph-users-three', 'Alumni dan mahasiswa']];
    $config = [
        'rows' => $rows,
        'other' => TenderPositions::OTHER,
        'nonSkk' => in_array(TenderPositions::NON_SKK, TenderPositions::options('skk_field'), true) ? TenderPositions::NON_SKK : '',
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
        <section class="tender-alert is-warn" aria-labelledby="tf-rev-h">
            <i class="ph ph-note-pencil" aria-hidden="true"></i>
            <div>
                <h2 id="tf-rev-h">Revisi tanpa biaya baru</h2>
                @if ($tender->revision_note)<blockquote class="tender-alert-quote"><span class="sr-only">Catatan admin: </span>{{ $tender->revision_note }}</blockquote>@endif
                <p>Pembayaran sebelumnya tetap berlaku untuk {{ $limit }} posisi dan {{ $tender->days }} hari tayang.</p>
            </div>
        </section>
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
                <p class="demo-note">Pilih dari daftar, atau pilih <b>Lainnya (isi sendiri)</b> bila nama posisi, pendidikan, atau bidang SKK belum ada.</p>
                <p class="demo-note">Satu baris per posisi. Kuota adalah jumlah orang untuk posisi itu. Total <b class="mono" x-text="headcount()">{{ TenderPositions::headcount(array_map(fn ($r) => ['quota' => (int) ($r['quota'] ?? 1) ?: 1], $rows)) }}</b> dari {{ $limit }} posisi.</p>
                <p class="err" role="alert" x-show="over()" x-cloak>Total kuota melebihi {{ $limit }} posisi. Kurangi kuota atau hapus posisi.</p>
            </div>

            @foreach (Tender::GROUPS as $gkey => $glabel)
                <section class="tender-group grp-{{ $gkey }}" aria-labelledby="tg-{{ $gkey }}-h">
                    <header class="tender-group-h">
                        <span class="grp-mark" aria-hidden="true"><i class="ph {{ Tender::GROUP_META[$gkey]['icon'] }}"></i></span>
                        <h3 id="tg-{{ $gkey }}-h">{{ $glabel }}</h3>
                        <span class="grp-count" x-text="groupCount('{{ $gkey }}') + ' orang · ' + inGroup('{{ $gkey }}').length + ' posisi'">0 orang · 0 posisi</span>
                        <span class="badge b-plain"><i class="ph {{ $audience[$gkey][0] }}" aria-hidden="true"></i> {{ $audience[$gkey][1] }}</span>
                    </header>
                    <p class="grp-empty" x-show="!inGroup('{{ $gkey }}').length">Belum ada posisi di kelompok ini. Lewati bila proyek tidak membutuhkannya.</p>
                    <ol class="tp-rows" x-show="inGroup('{{ $gkey }}').length">
                        <template x-for="(row, n) in inGroup('{{ $gkey }}')" :key="row.uid">
                            <li class="tp-row">
                                <fieldset>
                                    <legend class="sr-only" x-text="'Posisi ' + (n + 1) + ', {{ $glabel }}'"></legend>
                                    <div class="tp-row-h">
                                        <span class="tp-num mono" x-text="n + 1" aria-hidden="true"></span>
                                        <b class="tp-row-t" x-text="label(row) || 'Posisi baru'" aria-hidden="true"></b>
                                        <button type="button" class="btn btn-line tp-remove" @click="remove(row)" :aria-label="'Hapus posisi ' + (label(row) || (n + 1))">
                                            <i class="ph ph-trash" aria-hidden="true"></i><span>Hapus</span></button>
                                    </div>
                                    <input type="hidden" :name="name(row, 'group')" :value="row.group">
                                    <div class="tp-grid">
                                        @include('company.tenders._choice', ['field' => 'title', 'cls' => 'title', 'label' => 'Posisi', 'options' => TenderPositions::options('title'), 'empty' => 'Pilih posisi', 'otherLabel' => 'Tulis nama posisi'])
                                        @include('company.tenders._choice', ['field' => 'education', 'cls' => 'edu', 'label' => 'Pendidikan', 'options' => TenderPositions::options('education'), 'empty' => 'Tidak disyaratkan', 'otherLabel' => 'Tulis pendidikan'])
                                        <div class="fld tp-quota"><label :for="'tp-quota-' + row.uid">Kuota (orang)</label>
                                            <input class="box" type="number" inputmode="numeric" min="1" max="{{ $limit }}" required :id="'tp-quota-' + row.uid" :name="name(row, 'quota')" x-model="row.quota"
                                                :class="err(row, 'quota') && 'is-err'" @input="clear(row, 'quota')" :aria-describedby="err(row, 'quota') ? 'tp-quota-e-' + row.uid : null">
                                            <span class="err" :id="'tp-quota-e-' + row.uid" x-show="err(row, 'quota')" x-text="err(row, 'quota')"></span></div>
                                        <div class="fld tp-level"><label :for="'tp-level-' + row.uid">Jenjang SKK</label>
                                            <select class="box" :id="'tp-level-' + row.uid" :name="name(row, 'skk_level')" x-model="row.skk_level" @change="levelPicked(row)"
                                                :class="err(row, 'skk_level') && 'is-err'" :aria-describedby="err(row, 'skk_level') ? 'tp-level-e-' + row.uid : null">
                                                <option value="">Non SKK</option>
                                                @foreach (Tender::SKK_LEVELS as $level => $levelLabel)<option value="{{ $level }}">{{ $levelLabel }} (jenjang {{ $level }})</option>@endforeach
                                            </select>
                                            <span class="err" :id="'tp-level-e-' + row.uid" x-show="err(row, 'skk_level')" x-text="err(row, 'skk_level')"></span></div>
                                        @include('company.tenders._choice', ['field' => 'skk_field', 'cls' => 'skk', 'label' => 'Bidang SKK', 'options' => TenderPositions::options('skk_field'), 'empty' => 'Pilih bidang SKK', 'otherLabel' => 'Tulis bidang SKK', 'disabledWhen' => "row.skk_level === ''"])
                                        @include('company.tenders._choice', ['field' => 'experience_years', 'cls' => 'exp', 'label' => 'Pengalaman', 'options' => TenderPositions::options('experience_years'), 'suffix' => ' tahun', 'empty' => 'Tidak disyaratkan', 'otherLabel' => 'Jumlah tahun (0 sampai 40)', 'number' => true])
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
            <noscript><p class="err-box">Formulir posisi butuh JavaScript. Aktifkan JavaScript di peramban Anda.</p></noscript>
        </div>

        <aside class="tender-aside" aria-labelledby="tf-sum-h">
            <div class="price-lines">
                <b id="tf-sum-h">Ringkasan</b>
                <dl>
                    <div><dt>Posisi</dt><dd><span class="mono" x-text="headcount()">{{ TenderPositions::headcount(array_map(fn ($r) => ['quota' => (int) ($r['quota'] ?? 1) ?: 1], $rows)) }}</span> orang</dd></div>
                    @if ($revision)
                        <div><dt>Dibayar</dt><dd class="mono">{{ JobPrices::rupiah($tender->price) }}</dd></div>
                        <div><dt>Mencakup</dt><dd>{{ $limit }} posisi, {{ $tender->days }} hari</dd></div>
                        <div class="total"><dt>Biaya revisi</dt><dd class="mono">Rp0</dd></div>
                    @else
                        <div><dt>Paket sampai {{ JobPrices::tenderBlockSize() }} posisi, {{ JobPrices::tenderDays() }} hari</dt><dd class="mono">{{ JobPrices::rupiah(JobPrices::tenderPrice()) }}</dd></div>
                        {{-- Always shown (Rp0 when unused) so the card never jumps while typing. --}}
                        <div><dt>Tambahan posisi<span class="price-sub" x-text="blocks() + ' blok x {{ JobPrices::tenderBlockSize() }} posisi'">0 blok</span></dt><dd class="mono" x-text="rupiah(blocks() * {{ JobPrices::tenderExtraBlock() }})">Rp0</dd></div>
                        <div><dt>Tambahan hari tayang<span class="price-sub" x-text="extraDays() + ' hari x {{ JobPrices::rupiah(JobPrices::extraDay()) }}'">0 hari</span></dt><dd class="mono" x-text="rupiah({{ $customDays ? 'extraDays() * '.JobPrices::extraDay() : '0' }})">Rp0</dd></div>
                        <div class="total"><dt x-text="'Total, tayang ' + onAir() + ' hari'">Total</dt><dd class="mono" x-text="rupiah(total())">{{ JobPrices::rupiah(JobPrices::tenderPrice()) }}</dd></div>
                    @endif
                </dl>
                <p class="demo-note">{{ $revision ? 'Revisi dikirim ulang ke antrean tanpa pembayaran baru.' : 'Menyimpan draf gratis. Harga akhir dihitung ulang oleh sistem saat tender dikirim.' }}</p>
            </div>
            <ul class="tender-facts">
                <li><i class="ph ph-graduation-cap" aria-hidden="true"></i> Tenaga Ahli dan Sub Professional hanya bisa dilamar alumni.</li>
                <li><i class="ph ph-users-three" aria-hidden="true"></i> Tenaga Pendukung bisa dilamar alumni dan mahasiswa.</li>
                <li><i class="ph ph-shield-check" aria-hidden="true"></i> Tender tayang setelah admin memeriksa bukti bayar dan persyaratan kualifikasi.</li>
            </ul>
        </aside>

        <div class="form-actions tender-actions">
            <a class="btn btn-line" href="{{ $editing ? route('company.tenders.show', $tender) : route('company.tenders.index') }}">Batal</a>
            <div class="tender-actions-sum" aria-hidden="true"><span class="lbl" x-text="headcount() + ' posisi · {{ $revision ? 'biaya revisi' : 'total' }}'">Total</span> <b class="mono" @if (! $revision) x-text="rupiah(total())" @endif>{{ $revision ? 'Rp0' : JobPrices::rupiah(JobPrices::tenderPrice()) }}</b></div>
            <button type="submit" class="btn btn-accent" :disabled="over() || rows.length === 0"><i class="ph ph-floppy-disk" aria-hidden="true"></i> {{ $editing ? 'Simpan perubahan' : 'Simpan draf' }}</button>
        </div>
    </form>
</div>
</x-layouts.app>
