@php($me = auth()->user())
<x-page-tabs :items="[
    ['Dasbor', 'talent.dashboard'],
    ['Tawaran', 'talent.offers', $me->pendingOfferCount()],
    ['Lamaran', 'talent.applications', $me->pendingApplicationOfferCount()],
    ['Profil', 'profile.edit'],
]" />
