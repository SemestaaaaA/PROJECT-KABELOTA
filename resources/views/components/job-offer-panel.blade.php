@props(['record', 'others'])
@php
    $key = $record->typeKey().'-'.$record->id;
    $closing = $others->reject(fn ($other) => $other->is($record));
@endphp
<div class="job-offer" x-data="{ take: false, decline: false }">
    <p class="lbl"><i class="ph ph-handshake" aria-hidden="true"></i> Tawaran kerja{{ $record->job_offer_expires_at->isFuture() ? ' · berlaku '.$record->jobOfferDaysLeft().' hari lagi' : '' }}</p>
    <dl class="inbox-meta">
        <div><dt class="lbl">Posisi</dt><dd>{{ $record->job_offer_position }}</dd></div>
        @if ($record->job_offer_start_date)<div><dt class="lbl">Mulai</dt><dd class="mono">{{ $record->job_offer_start_date->translatedFormat('j M Y') }}</dd></div>@endif
        <div><dt class="lbl">Batas jawab</dt><dd class="mono">{{ $record->job_offer_expires_at->translatedFormat('j M Y') }}</dd></div>
    </dl>
    @if ($record->job_offer_note)<p class="inbox-msg">{{ $record->job_offer_note }}</p>@endif

    @if ($record->job_offer_expires_at->isPast())
        <p class="demo-note">Tawaran kerja ini sudah berakhir dan tidak bisa dijawab lagi.</p>
    @else
    <div class="inbox-actions">
        <button type="button" class="btn btn-accent" @click="take = true"><i class="ph ph-check" aria-hidden="true"></i> Ambil</button>
        <button type="button" class="btn btn-danger" @click="decline = ! decline">Tolak</button>
    </div>

    <form x-show="decline" x-cloak class="reject-box" method="post" action="{{ route('talent.job-offer.decline', [$record->typeKey(), $record->id]) }}">@csrf
        <div class="fld"><label for="jd-{{ $key }}">Alasan <span class="demo-note">(opsional, dikirim ke perusahaan)</span></label>
            <input class="box" id="jd-{{ $key }}" name="note" maxlength="300" placeholder="mis. Lokasi terlalu jauh"></div>
        <div style="display:flex;gap:8px"><button class="btn btn-danger btn-sm" type="submit">Tolak Tawaran Kerja</button><button type="button" class="btn btn-line btn-sm" @click="decline = false">Batal</button></div>
    </form>

    @php($farewell = 'Terima kasih atas kesempatannya. Saya sudah menerima tawaran kerja di tempat lain. Semoga kita bisa bekerja sama di proyek berikutnya.')
    <template x-teleport="body">
    <div class="modal-bg" x-show="take" x-cloak x-transition.opacity @click.self="take = false" @keydown.escape.window="take = false">
        <form class="sheet take-sheet" role="dialog" aria-modal="true" aria-labelledby="jt-{{ $key }}" method="post"
            action="{{ route('talent.job-offer.accept', [$record->typeKey(), $record->id]) }}" x-trap.noscroll="take" x-data="{ farewell: @js($farewell) }">@csrf
            <header>
                <span class="lbl take-kicker"><i class="ph ph-handshake" aria-hidden="true"></i> Ambil tawaran kerja</span>
                <h2 id="jt-{{ $key }}">Ambil tawaran sebagai {{ $record->job_offer_position }}?</h2>
            </header>
            <div class="content">
                <dl class="take-sum">
                    <div><dt class="lbl"><i class="ph ph-buildings" aria-hidden="true"></i>Perusahaan</dt><dd>{{ $record->companyName() }}</dd></div>
                    <div><dt class="lbl"><i class="ph ph-briefcase" aria-hidden="true"></i>Posisi</dt><dd>{{ $record->job_offer_position }}</dd></div>
                    @if ($record->job_offer_start_date)<div><dt class="lbl"><i class="ph ph-calendar-check" aria-hidden="true"></i>Mulai kerja</dt><dd class="mono">{{ $record->job_offer_start_date->translatedFormat('j M Y') }}</dd></div>@endif
                    <div><dt class="lbl"><i class="ph ph-hourglass-medium" aria-hidden="true"></i>Batas jawab</dt><dd class="mono">{{ $record->job_offer_expires_at->translatedFormat('j M Y') }}</dd></div>
                </dl>

                @if ($closing->isNotEmpty())
                    <section class="take-close" aria-labelledby="jc-{{ $key }}">
                        <h3 id="jc-{{ $key }}" class="lbl">Proses yang akan ditutup otomatis <span class="count">{{ $closing->count() }}</span></h3>
                        <ul class="take-close-list">
                            @foreach ($closing as $other)
                                <li>
                                    <i class="ph ph-x-circle" aria-hidden="true"></i>
                                    <span><b>{{ $other->companyName() }}</b><small>{{ $other->title() }}</small></span>
                                    @if ($other->companyId() === $record->companyId())<span class="badge b-plain">Perusahaan yang sama</span>@endif
                                </li>
                            @endforeach
                        </ul>
                    </section>
                    <div class="fld">
                        <label for="jf-{{ $key }}">Pesan perpisahan <span class="demo-note">(opsional)</span></label>
                        <textarea class="box" id="jf-{{ $key }}" name="farewell" rows="3" maxlength="500" x-model="farewell" aria-describedby="jfh-{{ $key }} jfc-{{ $key }}">{{ $farewell }}</textarea>
                        <div class="take-help">
                            <span class="demo-note" id="jfh-{{ $key }}">Dikirim sekali lewat email ke perusahaan di atas. Kosongkan bila tidak perlu.</span>
                            <span class="mono take-count" id="jfc-{{ $key }}" data-counter :class="farewell.length > 450 && 'is-near'"><span x-text="farewell.length">{{ mb_strlen($farewell) }}</span>/500<span class="sr-only"> karakter</span></span>
                        </div>
                    </div>
                @else
                    <p class="take-none"><i class="ph ph-check-circle" aria-hidden="true"></i> Tidak ada proses lain yang akan ditutup.</p>
                @endif

                <div class="take-note">
                    <i class="ph ph-info" aria-hidden="true"></i>
                    <div>
                        <p>Status ketersediaan Anda menjadi <b>Terikat kontrak</b>. Anda bisa mengubahnya lagi di Profil.</p>
                        @if ($record->typeKey() === 'lamaran')
                            <p>Nomor HP dan email Anda terbuka untuk {{ $record->companyName() }} setelah Anda mengambil tawaran ini.</p>
                        @endif
                    </div>
                </div>
            </div>
            <footer>
                <button type="button" class="btn btn-line" @click="take = false" autofocus>Batal</button>
                <button class="btn btn-accent" type="submit"><i class="ph ph-check" aria-hidden="true"></i> Ya, ambil tawaran ini</button>
            </footer>
        </form>
    </div>
    </template>
    @endif
</div>
