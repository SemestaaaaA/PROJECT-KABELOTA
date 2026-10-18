{{-- "Pasang Tender Proyek" (war_tender), same behaviour as x-post-job-button: a company goes to the form (an unverified
     one is sent to its profile there), anyone else gets the sign-up popup. Wrap it in @feature('war_tender'). --}}
@if (auth()->user()?->isCompany())
    <a {{ $attributes }} href="{{ route('company.tenders.create') }}">Pasang Tender Proyek</a>
@else
    <button type="button" {{ $attributes }} @click="$store.auth.show({ tab: 'daftar', role: 'perusahaan', reason: 'Daftarkan perusahaan Anda untuk memasang Tender Proyek.' })">Pasang Tender Proyek</button>
@endif
