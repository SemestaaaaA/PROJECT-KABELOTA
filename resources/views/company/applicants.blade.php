<x-layouts.app :title="'Pelamar '.$job->title.' · Kabelota'">
<div class="wrap" style="max-width:1000px" x-data="{ pdf: null }" @keydown.escape.window="pdf = null">
    @if ($tender)
        <p style="padding-top:24px;font-size:14px"><a class="textlink" href="{{ route('company.tenders.show', $tender) }}">&lsaquo; {{ $tender->title }}</a></p>
    @else
        <p style="padding-top:24px;font-size:14px"><a class="textlink" href="{{ route('company.jobs') }}">&lsaquo; Lowongan saya</a></p>
    @endif
    <div class="page-h">
        @if ($tender)<span class="badge b-tender"><i class="ph ph-stack" aria-hidden="true"></i> Posisi di Tender Proyek</span>@endif
        <h1>{{ $job->title }}</h1>
        <p>{{ $tabs['semua'] }} pelamar. Tinjau dulu, lalu kirim tawaran kerja. Kontak pelamar terbuka setelah talenta mengambil tawaran kerja Anda.</p>
        @if ($tender)
            <p class="tender-meta">
                <span><i class="ph ph-users" aria-hidden="true"></i> Terisi <b class="mono">{{ $job->filled_count }}</b> dari {{ $job->quota }} orang</span>
                @if ($job->isFull())
                    <span class="badge b-off"><i class="ph ph-lock-simple" aria-hidden="true"></i> Terisi</span>
                @elseif ($offersClosed)
                    <span class="badge b-off"><i class="ph ph-lock-simple" aria-hidden="true"></i> Tender {{ mb_strtolower($tender->statusLabel()) }}</span>
                @else
                    <span class="badge b-ok"><i class="ph ph-door-open" aria-hidden="true"></i> Tersedia, sisa {{ $job->remainingSlots() }}</span>
                @endif
                <x-audience-badge :job="$job" />
            </p>
        @endif
    </div>
    <nav class="page-tabs" aria-label="Saring pelamar">
        @foreach (['semua' => 'Semua', 'baru' => 'Baru', 'ditinjau' => 'Ditinjau', 'tawaran' => 'Tawaran kerja', 'selesai' => 'Selesai'] as $key => $label)
            <a href="{{ $url($key) }}" @if ($filter === $key) aria-current="page" @endif>{{ $label }}@if ($tabs[$key])<span class="count">{{ $tabs[$key] }}</span>@endif</a>
        @endforeach
    </nav>

    @forelse ($applications as $app)
        @php($t = $app->talent)
        <article class="inbox-card applicant">
            <div class="inbox-head">
                <x-avatar-ring :talent="$t" :size="48" />
                <div>
                    <h2><a href="{{ route('talents.show', $t) }}">{{ $t->name }}</a></h2>
                    <p class="demo-note">{{ $t->headline }}</p>
                    <ul class="applicant-facts">
                        @if ($t->primaryCertification)
                            <li><i class="ph ph-certificate" aria-hidden="true"></i> Jenjang {{ $t->primaryCertification->jenjang }} <x-skk-badge :talent="$t" />@if (! $t->primaryCertification->isValid() && \App\Support\Package::has('profile_completeness')) <span class="tag tag-warn">SKK kedaluwarsa</span>@endif</li>
                        @endif
                        <li><i class="ph ph-hard-hat" aria-hidden="true"></i> {{ $t->isAlumni() ? ($t->experienceYears() === null ? 'Belum bekerja' : $t->experienceYears().' thn pengalaman') : 'Semester '.$t->semester }}</li>
                        <li><i class="ph ph-map-pin" aria-hidden="true"></i> {{ $t->city }}</li>
                        <li><i class="ph ph-clock" aria-hidden="true"></i> melamar {{ $app->created_at->diffForHumans() }}</li>
                    </ul>
                    @if ($tender)
                        @php($fit = \App\Support\TenderFit::checks($job, $t))
                        <ul class="fit-chips" aria-label="Kecocokan dengan syarat posisi">
                            <li class="fit-chip"><i class="ph {{ $t->isAlumni() ? 'ph-graduation-cap' : 'ph-student' }}" aria-hidden="true"></i> {{ $t->isAlumni() ? 'Alumni' : 'Mahasiswa' }}</li>
                            @foreach ($fit as $f)<li @class(['fit-chip', 'is-ok' => $f['ok']])><i class="ph {{ $f['ok'] ? 'ph-check-circle' : 'ph-minus-circle' }}" aria-hidden="true"></i> {{ $f['label'] }}</li>@endforeach
                        </ul>
                    @endif
                </div>
                <span class="badge {{ $app->badgeClass() }}">{{ $app->statusLabel() }}</span>
            </div>
            @if ($app->message)<p class="inbox-msg">{{ $app->message }}</p>@endif
            <div class="inbox-actions">
                @if ($t->cv_path)
                    <button type="button" class="btn btn-line btn-sm" @click="pdf = { title: 'CV {{ e(\Illuminate\Support\Str::before($t->name, ',')) }}', url: @js(route('talents.document', [$t, 'cv'])) }"><i class="ph ph-file-pdf" aria-hidden="true"></i> Lihat CV</button>
                @else
                    <span class="demo-note">CV belum diunggah</span>
                @endif
                {{-- Applied to this company's job or position: the SKK barcode is open as proof, verified or not. --}}
                @if ($t->primaryCertification?->hasBarcode())
                    <a class="btn btn-line btn-sm skk-proof" href="{{ route('skk.barcode', $t->primaryCertification) }}" target="_blank" rel="noopener"><i class="ph ph-qr-code" aria-hidden="true"></i> Barcode SKK (bukti)<span class="sr-only"> {{ $t->name }}, {{ $t->isSkkVerified() ? 'SKK terverifikasi' : 'SKK belum diverifikasi' }}, membuka tab baru</span></a>
                @endif
                @if ($app->status === 'baru')
                    <form method="post" action="{{ route('company.applications.update', $app) }}">@csrf
                        <input type="hidden" name="status" value="ditinjau">
                        <button class="btn btn-line btn-sm" type="submit"><i class="ph ph-eye" aria-hidden="true"></i> Tandai ditinjau</button>
                    </form>
                @endif
                @if (in_array($app->status, ['baru', 'ditinjau'], true))
                    <x-reject-applicant :application="$app" />
                @endif
                @if ($app->status === 'ditolak' && $app->companyCanChangeStatus())
                    <form method="post" action="{{ route('company.applications.update', $app) }}">@csrf
                        <input type="hidden" name="status" value="ditinjau">
                        <button class="btn btn-line btn-sm" type="submit"><i class="ph ph-arrow-counter-clockwise" aria-hidden="true"></i> Tinjau ulang</button>
                    </form>
                @endif
                @if ($app->canOfferJob() && $offersClosed)
                    <span class="demo-note"><i class="ph ph-lock-simple" aria-hidden="true"></i> {{ $job->isFull() ? 'Posisi sudah terisi, tawaran kerja tidak bisa dikirim.' : 'Tender sudah ditutup, tawaran kerja tidak bisa dikirim.' }}</span>
                @elseif ($app->canOfferJob())
                    <x-job-offer-form :record="$app" :position="$job->title" />
                @endif
                @if ($app->contactVisible())
                    <div class="contact-reveal">
                        <a href="tel:{{ $t->phone }}" class="mono"><i class="ph ph-phone" aria-hidden="true"></i> {{ $t->phone }}</a>
                        <a href="mailto:{{ $t->email }}" class="mono"><i class="ph ph-envelope-simple" aria-hidden="true"></i> {{ $t->email }}</a>
                    </div>
                @elseif (! in_array($app->status, ['ditolak', 'ditutup'], true))
                    <span class="demo-note"><i class="ph ph-lock-simple" aria-hidden="true"></i> Kontak terbuka setelah talenta mengambil tawaran.</span>
                @endif
            </div>
            @if ($app->isJobOffer())
                <p class="demo-note">Tawaran kerja <b>{{ $app->job_offer_position }}</b> terkirim. Menunggu jawaban talenta, {{ $app->job_offer_expires_at->isFuture() ? $app->jobOfferDaysLeft().' hari lagi' : 'batas jawab sudah lewat' }}.</p>
            @elseif ($app->status === 'diambil')
                <p class="demo-note">Talenta mengambil tawaran kerja <b>{{ $app->job_offer_position }}</b>.</p>
            @elseif ($app->status === 'ditutup' && $app->company_note)
                <p class="demo-note">Ditutup otomatis, talenta sudah diberi tahu: "{{ $app->company_note }}"</p>
            @elseif ($app->status === 'ditutup')
                <p class="demo-note">Ditutup otomatis: talenta mengambil tawaran kerja lain.@if ($app->closed_note) Pesan talenta: "{{ $app->closed_note }}"@endif</p>
            @elseif ($app->status === 'kedaluwarsa')
                <p class="demo-note">Tawaran kerja tidak dijawab dalam {{ \App\Services\HiringDecision::OFFER_DAYS }} hari. Anda bisa mengirimnya lagi.</p>
            @elseif ($app->status === 'ditolak' && $app->closed_note)
                <p class="demo-note">Alasan talenta: "{{ $app->closed_note }}"</p>
            @elseif ($app->status === 'ditolak' && $app->company_note)
                <p class="demo-note">Alasan Anda: "{{ $app->company_note }}"</p>
            @endif
        </article>
    @empty
        <div class="empty" style="margin-top:20px">
            @if ($filter !== 'semua')
                <b style="display:block;color:var(--ink);font-size:17px;margin-bottom:6px">Tidak ada pelamar di tab ini.</b>
                <a class="textlink" href="{{ $url() }}">Lihat semua pelamar</a>
            @else
                <b style="display:block;color:var(--ink);font-size:17px;margin-bottom:6px">Belum ada pelamar</b>
                Lowongan baru biasanya mendapat pelamar dalam beberapa hari. Sambil menunggu, Anda bisa mencari talenta dan mengajukan rekrut langsung.
            @endif
        </div>
    @endforelse

    <div class="modal-bg" x-show="pdf" x-cloak x-transition.opacity @click.self="pdf = null">
        <div class="sheet pdf-sheet" role="dialog" aria-modal="true" aria-labelledby="pdf-h" x-trap.noscroll="pdf">
            <header style="display:flex;justify-content:space-between;align-items:center;gap:10px">
                <h2 id="pdf-h" x-text="pdf?.title"></h2>
                <div style="display:flex;gap:8px">
                    <a class="btn btn-line btn-sm" :href="pdf ? pdf.url + '?unduh=1' : '#'"><i class="ph ph-download-simple" aria-hidden="true"></i> Unduh</a>
                    <button type="button" class="btn btn-ink btn-sm" @click="pdf = null">Tutup</button>
                </div>
            </header>
            <template x-if="pdf"><iframe :src="pdf.url" :title="pdf.title" class="pdf-frame"></iframe></template>
        </div>
    </div>
</div>
</x-layouts.app>
