<x-layouts.app title="Tawaran Terkirim · Kabelota">
<div class="wrap" style="max-width:1000px">
    <div class="page-h">
        <h1>Tawaran terkirim</h1>
        <p>Kontak talenta terbuka setelah talenta menekan Tertarik. Dari sana Anda bisa mengirim tawaran kerja final.</p>
    </div>
    <x-company-tabs />

    @if ($offers->isNotEmpty() || $filtered)
        <x-list-filters id="of-form" action="{{ route('company.offers') }}" label="Saring tawaran" :filtered="$filtered">
            <input type="hidden" name="urut" value="{{ $sort }}"><input type="hidden" name="arah" value="{{ $dir }}">
            <div class="fld lf-q"><label for="of-q">Cari</label>
                <div class="box-icon"><i class="ph ph-magnifying-glass" aria-hidden="true"></i><input class="box" type="search" id="of-q" name="q" value="{{ $filters['q'] }}" maxlength="100" placeholder="Nama talenta atau posisi"></div></div>
            <div class="fld"><label for="of-status">Status</label>
                <select class="box" id="of-status" name="status">
                    <option value="">Semua status</option>
                    @foreach (\App\Models\RecruitmentOffer::STATUSES as $value => $label)
                        <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                    @endforeach
                </select></div>
            <div class="fld"><label for="of-from">Dikirim dari</label><input class="box" type="date" id="of-from" name="dari" value="{{ $filters['dari']?->toDateString() }}"></div>
            <div class="fld"><label for="of-to">Sampai</label><input class="box" type="date" id="of-to" name="sampai" value="{{ $filters['sampai']?->toDateString() }}"></div>
            <div class="lf-actions">
                <button class="btn btn-ink" type="submit"><i class="ph ph-funnel" aria-hidden="true"></i> Terapkan</button>
                @if ($filtered)<a class="btn btn-line" href="{{ route('company.offers', ['urut' => $sort, 'arah' => $dir]) }}">Hapus filter</a>@endif
            </div>
        </x-list-filters>
        <p class="lf-count demo-note" role="status">{{ $offers->total() }} tawaran{{ $filtered ? ' cocok dengan filter' : '' }}</p>
    @endif

    @if ($offers->isEmpty() && $filtered)
        <div class="empty empty-rich" style="margin-top:16px">
            <i class="ph ph-funnel-x" aria-hidden="true"></i>
            <b>Tidak ada tawaran yang cocok</b>
            <p>Coba kata kunci lain, pilih status lain, atau perlebar rentang tanggal.</p>
            <div class="empty-actions"><a class="btn btn-line" href="{{ route('company.offers') }}">Hapus filter</a></div>
        </div>
    @elseif ($offers->isEmpty())
        <div class="empty" style="margin-top:20px">
            <b style="display:block;color:var(--ink);font-size:17px;margin-bottom:6px">Belum ada tawaran</b>
            Cari talenta lalu tekan Ajukan Rekrut di profilnya. <a class="textlink" href="{{ route('talents.index') }}">Cari talenta</a>
        </div>
    @else
        <div class="tlist-wrap" style="margin-top:12px">
            <table class="tlist">
                <thead><tr>
                    <x-sort-th key="talenta" label="Talenta" :sort="$sort" :dir="$dir" />
                    <x-sort-th key="posisi" label="Posisi" :sort="$sort" :dir="$dir" />
                    <x-sort-th key="status" label="Status" :sort="$sort" :dir="$dir" />
                    <th>Kontak</th>
                    <x-sort-th key="dikirim" label="Dikirim" :sort="$sort" :dir="$dir" first="desc" />
                </tr></thead>
                <tbody>
                @foreach ($offers as $offer)
                    <tr>
                        <td><a href="{{ route('talents.show', $offer->talent) }}"><b>{{ $offer->talent->name }}</b></a><div class="demo-note">{{ $offer->talent->headline }}</div></td>
                        <td>{{ $offer->position }}</td>
                        <td><span class="badge {{ $offer->badgeClass() }}">{{ $offer->statusLabel() }}</span>
                            @if ($offer->response_note)<div class="demo-note" style="margin-top:4px">"{{ $offer->response_note }}"</div>@endif
                            @if ($offer->isJobOffer())<div class="demo-note" style="margin-top:4px">Tawaran kerja {{ $offer->job_offer_position }}, {{ $offer->job_offer_expires_at->isFuture() ? $offer->jobOfferDaysLeft().' hari lagi' : 'batas jawab sudah lewat' }}</div>@endif
                            @if ($offer->status === 'ditutup')<div class="demo-note" style="margin-top:4px">Talenta mengambil kerja lain.@if ($offer->closed_note) "{{ $offer->closed_note }}"@endif</div>@endif
                            @if ($offer->status === 'ditolak' && $offer->closed_note)<div class="demo-note" style="margin-top:4px">"{{ $offer->closed_note }}"</div>@endif
                            @if ($offer->canOfferJob())<div style="margin-top:8px"><x-job-offer-form :record="$offer" :position="$offer->position" /></div>@endif
                        </td>
                        <td>
                            @if ($offer->contactVisible())
                                <div class="contact-reveal">
                                    <a href="tel:{{ $offer->talent->phone }}" class="mono"><i class="ph ph-phone" aria-hidden="true"></i> {{ $offer->talent->phone }}</a>
                                    <a href="mailto:{{ $offer->talent->email }}" class="mono"><i class="ph ph-envelope-simple" aria-hidden="true"></i> {{ $offer->talent->email }}</a>
                                </div>
                            @else
                                <span class="demo-note"><i class="ph ph-lock-simple" aria-hidden="true"></i> {{ in_array($offer->status, \App\Models\RecruitmentOffer::OPEN_STATUSES, true) ? 'Terbuka setelah talenta mengambil tawaran kerja' : 'Tetap tersembunyi' }}</span>
                            @endif
                        </td>
                        <td class="mono" style="white-space:nowrap">{{ $offer->created_at->translatedFormat('j M Y') }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        {{ $offers->links('pagination::kabelota') }}
    @endif
</div>
</x-layouts.app>
