@props(['talent', 'shortlisted' => null, 'compare' => false])
{{-- shortlisted: null hides the Shortlist button; compare: checkbox for the compare form (needs Alpine `picked` above). --}}
@php($cert = $talent->primaryCertification)
@php($listed = $talent->isListed())
<article @class(['tcard', 'intern' => ! $talent->isAlumni(), 'is-listed' => $listed])>
    <div class="top">
        <x-avatar-ring :talent="$talent" :size="56" />
        <div>
            <h3><a class="card-link" href="{{ route('talents.show', $talent) }}">{{ $talent->name }}</a></h3>
            <p class="role">{{ $talent->headline }}</p>
            @if ($listed)<p class="skk-line"><span class="badge b-listed" data-listed title="Profil sedang ditayangkan"><i class="ph ph-megaphone-simple" aria-hidden="true"></i> Tayang</span></p>@endif
            @if ($talent->isAlumni() && \App\Support\Package::has('skk_verification'))<p class="skk-line"><x-skk-badge :talent="$talent" /></p>@endif
            @if ($edu = $talent->highestEducation())<p class="edu-line"><i class="ph ph-graduation-cap" aria-hidden="true"></i> {{ $edu->label() }}</p>@endif
            @if ($talent->isEndorsed())
                <p class="endorse-mini"><span class="badge b-endorsed"><i class="ph ph-hand-heart" aria-hidden="true"></i> Direkomendasikan HMTS</span>
                    @if ($talent->endorsement_note)<q>{{ \Illuminate\Support\Str::limit($talent->endorsement_note, 90) }}</q>@endif</p>
            @endif
            @php($skills = array_slice($talent->skills ?? [], 0, 2))
            @php($expired = $cert && ! $cert->isValid() && \App\Support\Package::has('profile_completeness'))
            @if ($skills || $expired)
                <div class="tags">
                    @if ($expired)<span class="tag tag-warn"><i class="ph ph-warning" aria-hidden="true"></i> SKK kedaluwarsa</span>@endif
                    @foreach ($skills as $skill)<span class="tag">{{ $skill }}</span>@endforeach
                    @if (count($talent->skills ?? []) > 2)<span class="tag tag-more">+{{ count($talent->skills) - 2 }}</span>@endif
                </div>
            @endif
        </div>
    </div>
    <div class="tblock">
        @if ($talent->isAlumni())
            <div><span class="lbl">Jenjang</span><span class="v">{{ $cert ? $cert->jenjang.' '.str_replace(['Ahli ', 'Teknisi/Analis'], ['', 'Tek.'], $cert->jenjangLabel()) : '-' }}</span></div>
            <div><span class="lbl">Pengalaman</span><span class="v">{{ $talent->experienceLabel(true) }}</span></div>
        @else
            <div><span class="lbl">Status</span><span class="v">Mhs</span></div>
            <div><span class="lbl">Semester</span><span class="v">{{ $talent->semester }}</span></div>
        @endif
        <div><span class="lbl">Lokasi</span><span class="v" style="font-family:var(--f-body);font-weight:600">{{ $talent->city }}</span></div>
    </div>
    <div class="st">
        @if ($talent->isAlumni())
            <x-avail-badge :status="$talent->availability" />
        @else
            <span class="badge b-intern"><i class="ph ph-student" aria-hidden="true"></i> Intern for Hire</span>
        @endif
        <span class="card-cta" aria-hidden="true">Lihat profil <i class="ph ph-arrow-right"></i></span>
    </div>
    @if ($shortlisted !== null || $compare)
        <div class="tcard-tools">
            @if ($compare)
                <label class="cmp-pick"><input type="checkbox" name="ids[]" value="{{ $talent->id }}" form="compare-form" x-model="picked"
                    :disabled="picked.length >= {{ \App\Http\Controllers\CompareTalentsController::MAX }} && ! picked.includes('{{ $talent->id }}')"> Bandingkan</label>
            @endif
            @if ($shortlisted !== null)<x-shortlist-button :talent="$talent" :on="$shortlisted" />@endif
        </div>
    @endif
</article>
