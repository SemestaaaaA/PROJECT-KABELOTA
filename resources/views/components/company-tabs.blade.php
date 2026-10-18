<x-page-tabs :items="array_values(array_filter([
    ['Dashboard', 'company.dashboard'],
    ['Lowongan Saya', 'company.jobs'],
    \App\Support\Package::has('war_tender') ? ['Tender Proyek', 'company.tenders.index', null, 'company.tenders.*'] : null,
    ['Tawaran Terkirim', 'company.offers'],
    ['Talenta Direkrut', 'company.hired'],
    \App\Support\Package::has('job_bundle') ? ['Kredit Lowongan', 'company.credits'] : null,
    ['Profil Perusahaan', 'company.profile'],
]))" />
