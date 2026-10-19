@php($me = auth()->user())
<x-page-tabs :items="array_values(array_filter([
    ['Dasbor', 'talent.dashboard'],
    ['Tawaran', 'talent.offers', $me->pendingOfferCount()],
    ['Lamaran', 'talent.applications', $me->pendingApplicationOfferCount()],
    ['Perusahaan saya', 'talent.companies'],
    \App\Support\PaidListing::enabled() ? ['Tayang', 'talent.listing'] : null,
    ['Profil', 'profile.edit'],
]))" />
