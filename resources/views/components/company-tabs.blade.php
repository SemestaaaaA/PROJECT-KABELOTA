@php($owner = (bool) auth()->user()?->isCompanyOwner())
<x-page-tabs :items="array_values(array_filter([
    ['Dashboard', 'company.dashboard'],
    ['Lowongan Saya', 'company.jobs'],
    \App\Support\Package::has('war_tender') ? ['Tender Proyek', 'company.tenders.index', null, 'company.tenders.*'] : null,
    ['Tawaran Terkirim', 'company.offers'],
    ['Talenta Direkrut', 'company.hired'],
    \App\Support\Package::has('shortlist') ? ['Shortlist', 'company.shortlist'] : null,
    \App\Support\Package::has('saved_searches') ? ['Pencarian Tersimpan', 'company.searches.index', null, 'company.searches.*'] : null,
    $owner && \App\Support\Package::has('job_bundle') ? ['Kredit Lowongan', 'company.credits'] : null,
    $owner && \App\Support\Package::has('company_members') ? ['Tim', 'company.team.index'] : null,
    $owner ? ['Profil Perusahaan', 'company.profile'] : null,
]))" />
