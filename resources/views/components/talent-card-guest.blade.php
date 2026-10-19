{{-- Guest view of a talent: only what is safe without an account. No photo, full name, endorsement or SKK detail is rendered. --}}
@props(['talent'])
@php($cert = $talent->isAlumni() ? $talent->primaryCertification : null)
<article @class(['tcard', 'tcard-guest', 'intern' => ! $talent->isAlumni()]) data-guest-talent>
    <div class="top">
        <div class="av" aria-hidden="true">{{ mb_substr($talent->guestName(), 0, 1) }}</div>
        <div>
            <h3><button type="button" class="card-link" @click="$store.auth.show({ tab: 'masuk', reason: 'Masuk untuk melihat profil lengkap talenta.' })">{{ $talent->guestName() }}<span class="sr-only">, masuk untuk melihat profil</span></button></h3>
            <p class="role">{{ $talent->concentration ?: 'Teknik Sipil' }}</p>
        </div>
    </div>
    <div class="tblock">
        @if ($talent->isAlumni())
            <div><span class="lbl">Jenjang</span><span class="v">{{ $cert ? $cert->jenjang.' '.str_replace(['Ahli ', 'Teknisi/Analis'], ['', 'Tek.'], $cert->jenjangLabel()) : '-' }}</span></div>
        @else
            <div><span class="lbl">Status</span><span class="v">Mhs</span></div>
        @endif
        <div><span class="lbl">Lokasi</span><span class="v" style="font-family:var(--f-body);font-weight:600">{{ $talent->city }}</span></div>
    </div>
    <div class="st">
        @if ($talent->isAlumni())
            <x-avail-badge :status="$talent->availability" />
        @else
            <span class="badge b-intern"><i class="ph ph-student" aria-hidden="true"></i> Intern for Hire</span>
        @endif
        <span class="card-cta" aria-hidden="true"><i class="ph ph-lock-simple"></i> Masuk</span>
    </div>
</article>
