<x-page-tabs :items="array_values(array_filter([
    ['Dashboard', 'company.dashboard'],
    ['Lowongan Saya', 'company.jobs'],
    ['Tawaran Terkirim', 'company.offers'],
    ['Talenta Direkrut', 'company.hired'],
    \App\Support\Package::has('job_bundle') ? ['Kredit Lowongan', 'company.credits'] : null,
    ['Profil Perusahaan', 'company.profile'],
]))" />
