@php($me = auth()->user())
<x-page-tabs :items="array_values(array_filter([
    ['Dasbor', 'talent.dashboard'],
    ['Tawaran', 'talent.offers', $me->pendingOfferCount()],
    ['Lamaran', 'talent.applications', $me->pendingApplicationOfferCount()],
    ['Perusahaan saya', 'talent.companies'],
    ($me->talent && \App\Support\PaidListing::available($me->talent)) || (! $me->talent && \App\Support\PaidListing::enabled()) ? ['Tayang', 'talent.listing'] : null,
    ['Profil', 'profile.edit'],
]))" />
