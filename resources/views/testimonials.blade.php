<x-layouts.app title="Testimoni · Kabelota">
<div class="wrap">
    <div class="page-h tm-head">
        <div>
            <span class="lbl">Testimoni</span>
            <x-cms key="testimonials.title" tag="h1" style="margin-top:10px">Kata mereka tentang Kabelota</x-cms>
            <x-cms key="testimonials.sub" tag="p">Cerita alumni, mahasiswa, dan perusahaan yang sudah memakai Kabelota. Setiap testimoni dibaca admin sebelum tayang.</x-cms>
        </div>
        <div class="tm-cta">
            @if ($canWrite)
                <a class="btn btn-accent" href="{{ route('testimonials.write') }}"><i class="ph ph-pencil-simple-line" aria-hidden="true"></i> {{ $mine ? 'Lihat testimoni saya' : 'Tulis testimoni' }}</a>
                @if ($mine)<span class="badge">{{ $mine->statusLabel() }}</span>@endif
            @elseif (! auth()->check())
                <button type="button" class="btn btn-line" @click="$store.auth.show({ tab: 'masuk', reason: 'Masuk untuk menulis testimoni.' })"><i class="ph ph-pencil-simple-line" aria-hidden="true"></i> Masuk untuk menulis testimoni</button>
            @endif
        </div>
    </div>
</div>

<section class="wrap" aria-label="Daftar testimoni" style="padding-top:32px">
@if ($testimonials->isEmpty())
    <div class="empty empty-rich">
        <i class="ph ph-chats-circle" aria-hidden="true"></i>
        <b>Belum ada testimoni</b>
        <p>Jadilah yang pertama berbagi pengalaman memakai Kabelota.</p>
    </div>
@else
    <div class="tm" x-data="testimonialCarousel({{ $testimonials->count() }})" role="group" aria-roledescription="carousel" aria-label="Testimoni pengguna"
        tabindex="0" @keydown.left.prevent="prev()" @keydown.right.prevent="next()" @keydown.home.prevent="go(0)" @keydown.end.prevent="go(count - 1)"
        @pointerdown="down($event)" @pointerup="up($event)" @pointercancel="startX = null">
        <div class="tm-stage">
            @foreach ($testimonials as $i => $t)
                <figure class="tm-slot" :data-pos="pos({{ $i }})" :aria-hidden="pos({{ $i }}) === 'active' ? 'false' : 'true'" @click="pick({{ $i }})"
                    role="group" aria-roledescription="slide" aria-label="{{ $i + 1 }} dari {{ $testimonials->count() }}">
                    <span class="tm-shadow" aria-hidden="true"></span>
                    <div class="tm-card"><div class="tm-in">
                        <div class="tm-who">
                            @if ($t->photoUrl())
                                <img class="tm-photo" src="{{ $t->photoUrl() }}" alt="" width="56" height="56" loading="lazy">
                            @else
                                <span class="tm-photo tm-initials" aria-hidden="true">{{ $t->initials() }}</span>
                            @endif
                            <figcaption>
                                <b>{{ $t->name }}</b>
                                <span>{{ $t->role }}</span>
                            </figcaption>
                        </div>
                        <div class="tm-rate">
                            <span class="tm-stars" style="--r: {{ $t->rating }}" role="img" aria-label="Skor {{ $t->ratingLabel() }}"></span>
                            <span class="tm-num">{{ $t->ratingLabel() }}</span>
                            @if ($t->is_sample)<span class="badge tm-sample">Contoh</span>@endif
                        </div>
                        <blockquote>{{ $t->quote }}</blockquote>
                    </div></div>
                </figure>
            @endforeach
        </div>
        @if ($testimonials->count() > 1)
            <div class="tm-nav">
                <button type="button" class="tm-arrow" @click="prev()" aria-label="Testimoni sebelumnya"><i class="ph ph-arrow-left" aria-hidden="true"></i></button>
                <div class="tm-dots">
                    @foreach ($testimonials as $i => $t)
                        <button type="button" @click="go({{ $i }})" :aria-current="active === {{ $i }} ? 'true' : null" aria-label="Testimoni {{ $i + 1 }}"></button>
                    @endforeach
                </div>
                <button type="button" class="tm-arrow" @click="next()" aria-label="Testimoni berikutnya"><i class="ph ph-arrow-right" aria-hidden="true"></i></button>
            </div>
        @endif
        <p class="sr-only" role="status" aria-live="polite" x-text="live"></p>
    </div>
@endif
</section>
</x-layouts.app>
