{{-- Talents hired per tender ($tender->positions.applications loaded with diambil only). Contact is open: they took the job offer. --}}
@php($hires = $tender->positions->flatMap(fn ($p) => $p->applications->map(fn ($a) => ['position' => $p, 'app' => $a])))
<section class="tender-hired" aria-label="Talenta direkrut di {{ $tender->title }}">
    <h3 class="tender-hired-h"><i class="ph ph-user-check" aria-hidden="true"></i> Talenta direkrut <span class="count">{{ $hires->count() }}</span></h3>
    @if ($hires->isEmpty())
        <p class="demo-note">Belum ada talenta yang mengambil tawaran kerja di tender ini.</p>
    @else
        <table class="tp-table">
            <caption class="sr-only">Talenta direkrut</caption>
            <thead><tr><th scope="col">Nama</th><th scope="col">Posisi</th><th scope="col">Mulai kerja</th><th scope="col">Kontak</th></tr></thead>
            <tbody>
                @foreach ($hires as $h)
                    @php($t = $h['app']->talent)
                    <tr>
                        <td class="tp-cell-title" data-label="Nama">{{ $t->name }}</td>
                        <td data-label="Posisi">{{ $h['position']->title }}</td>
                        <td class="mono" data-label="Mulai kerja">{{ $h['app']->job_offer_start_date?->translatedFormat('j M Y') ?? '-' }}</td>
                        <td data-label="Kontak"><span class="tender-hired-contact">
                            <a href="tel:{{ $t->phone }}" class="mono">{{ $t->phone }}</a>
                            <a href="mailto:{{ $t->email }}" class="mono">{{ $t->email }}</a>
                        </span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>
