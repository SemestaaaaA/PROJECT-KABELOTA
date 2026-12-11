<?php

// WhatsApp admin as shown to people; the wa.me link uses the same number in international form (0 becomes 62).
$whatsapp = env('KABELOTA_CONTACT_WHATSAPP') ?: '0895-4024-50029';
$whatsappDigits = preg_replace('/\D+/', '', $whatsapp);

return [

    // Public counters (home page, Cari Talenta) stay hidden until this many talents are listed: a row of zeros undersells a new site.
    'stats_min_talents' => (int) env('KABELOTA_STATS_MIN_TALENTS', 10),
    'tagline' => 'Kebaikan untuk bersama',

    // Tombol "coba tanpa akun sebagai HRD / Talenta" di popup Masuk. Nyalakan untuk demo dan QA, matikan saat launch.
    'quick_login' => (bool) env('KABELOTA_QUICK_LOGIN', false),

    // Paket yang dibeli klien: basic, standard, atau pro. Fitur di luar paket tidak tampil sama sekali (menu,
    // tombol, dan rute hilang), datanya tetap tersimpan. Nilai kosong atau tidak dikenal dianggap basic.
    // Tidak diisi: pro hanya di lokal dan tes, di server lain basic (kabelota:preflight gagal di produksi).
    'package' => env('KABELOTA_PACKAGE', in_array(env('APP_ENV'), ['local', 'testing'], true) ? 'pro' : 'basic'),
    // Dihitung saat config dibaca (ikut config:cache), supaya preflight bisa membedakan "tidak diisi" dari "pro".
    'package_set' => filled(env('KABELOTA_PACKAGE')),

    // Fitur => paket minimal (urutan basic < standard < pro). Dicek lewat App\Support\Package::has().
    'features' => [
        'cms' => 'standard',                  // Mode edit teks halaman marketing
        'skk_verification' => 'standard',     // Gambar barcode/QR SKK wajib, antrean dan aksi verifikasi admin (cek LPJK), tanda "SKK Terverifikasi"
        'profile_completeness' => 'standard', // Indikator kelengkapan profil, tanda dan pengingat masa berlaku SKK
        'admin_profile' => 'standard',        // Profil admin lengkap (foto, notifikasi, sesi) dan Riwayat aktivitas
        'admin_dashboard' => 'pro',           // Dasbor bento dan widget analitik
        'hire_to_experience' => 'standard',   // Tombol "Tambahkan ke pengalaman" di Perusahaan saya (talenta)
        // War Tender: tender multi-posisi. Disembunyikan dulu untuk hosting pertama: add-on, jadi mati sampai
        // KABELOTA_ADDONS memuat 'war_tender'. Saat mati, menu dan tombol tender hilang dan semua rute tender 404.
        'war_tender' => ['tier' => 'basic', 'addon' => true],
        // Tayang profil berbayar: talenta membeli paket kredit tayang. Tetap mati sampai admin menyalakan saklarnya
        // di /admin/harga-lowongan (app_settings 'paid_listing'); saat mati semua profil tampil seperti biasa.
        'paid_listing' => 'basic',
        // Halaman Testimoni publik dan pengajuan testimoni oleh pengguna (tersedia di semua paket).
        'testimonials' => 'basic',
        // Disiapkan untuk fitur berikutnya (belum dibangun).
        'price_settings' => 'standard',
        'custom_duration' => 'standard',
        'featured_listing' => 'standard',
        'endorsement' => 'standard',
        'job_bundle' => 'pro',
        // Add-on: dijual terpisah per klien. Aktif hanya bila paket memenuhi 'tier' DAN kuncinya ada di
        // KABELOTA_ADDONS (lihat 'addons' di bawah).
        'shortlist' => ['tier' => 'standard', 'addon' => true],        // Simpan talenta ke Shortlist perusahaan
        'compare_talents' => ['tier' => 'pro', 'addon' => true],       // Bandingkan sampai 3 talenta berdampingan
        'saved_searches' => ['tier' => 'pro', 'addon' => true],        // Pencarian tersimpan + email talenta baru harian
        'company_members' => ['tier' => 'standard', 'addon' => true],  // Tim perusahaan: undang sampai 5 anggota
    ],

    // Add-on yang dibeli klien: daftar kunci fitur dipisah koma (mis. "shortlist,company_members"), "*" = semua.
    // Tidak diisi: tidak ada add-on aktif (paket biasa tidak berubah). Tes memakai "*" lewat phpunit.xml.
    // Kunci tak dikenal ditandai preflight.
    'addons' => array_values(array_filter(array_map('trim', explode(',', (string) env('KABELOTA_ADDONS', ''))))),

    // Server QA (APP_ENV=staging): pita "Versi QA" + tautan Google Form untuk melapor masalah.
    'qa_form_url' => env('KABELOTA_QA_FORM_URL'),

    // Foto situs. Ganti foto stok dengan foto asli: taruh file di public/images, lalu ubah 'src' dan 'alt' di sini.
    'photos' => [
        'hero' => ['src' => '/images/hero-jakarta-web.jpg', 'alt' => 'Pekerja berhelm kuning di perancah proyek gedung'],
        'talent' => ['src' => '/images/insinyur-banyumas-web.jpg', 'alt' => 'Barisan pekerja proyek berhelm kuning'],
        'company' => ['src' => '/images/tim-proyek-web.jpg', 'alt' => 'Pekerja proyek berompi oranye'],
        'cta' => ['src' => '/images/pekerja-tangga-web.jpg', 'alt' => 'Pekerja berompi oranye bekerja di samping tangga'],
        'companies_page' => ['src' => '/images/insinyur-banyumas-web.jpg', 'alt' => 'Barisan pekerja proyek berhelm kuning'],
        'about_page' => ['src' => '/images/tim-proyek-web.jpg', 'alt' => 'Barisan pekerja proyek berhelm kuning'],
    ],

    // Sandi akun admin dan HRD contoh untuk seeder. Wajib diisi di server (kosong hanya boleh di lokal).
    // Umami (cookie-free analytics). The script only loads when both values are set.
    'analytics' => [
        'host' => env('UMAMI_HOST'), // e.g. https://cloud.umami.is
        'website_id' => env('UMAMI_WEBSITE_ID'),
        // Umami > Website > Share URL: shows the visitor dashboard inside /admin.
        'share_url' => env('UMAMI_SHARE_URL'),
    ],

    // Receives alerts: failed jobs and failed backups.
    'ops_email' => env('KABELOTA_OPS_EMAIL') ?: 'kabelotaprojects@gmail.com',

    // The admin account ProductionSeeder creates on an empty database. To move an existing admin: kabelota:admin-email.
    'admin_email' => env('KABELOTA_ADMIN_EMAIL') ?: 'kabelotaprojects@gmail.com',
    'admin_password' => env('KABELOTA_ADMIN_PASSWORD'),

    'concentrations' => [
        'Struktur', 'Transportasi', 'Keairan', 'Geoteknik', 'Manajemen Konstruksi',
        'Lingkungan dan Sanitasi', 'Survei dan Pemetaan', 'Estimasi Biaya (QS)', 'K3 Konstruksi', 'Drafter/BIM',
    ],

    // Jabatan kerja SKK yang paling relevan untuk tender di Sulawesi Tengah (dikonfirmasi ulang ke klien).
    'jabatan_kerja' => [
        'Ahli Teknik Jalan' => 'Transportasi',
        'Ahli Teknik Jembatan' => 'Struktur',
        'Ahli Teknik Bangunan Gedung' => 'Struktur',
        'Ahli Sumber Daya Air' => 'Keairan',
        'Ahli Teknik Bendungan Besar' => 'Keairan',
        'Ahli Geoteknik' => 'Geoteknik',
        'Ahli K3 Konstruksi' => 'Manajemen Konstruksi',
        'Ahli Manajemen Konstruksi' => 'Manajemen Konstruksi',
    ],

    // KKNI: 1-3 Operator, 4-6 Teknisi/Analis, 7-9 Ahli. Daftar lengkap jabatan SKK: resources/data/skk-jabatan.json.
    'jenjang' => [1 => 'Operator', 2 => 'Operator', 3 => 'Operator', 4 => 'Teknisi/Analis', 5 => 'Teknisi/Analis', 6 => 'Teknisi/Analis', 7 => 'Ahli Muda', 8 => 'Ahli Madya', 9 => 'Ahli Utama'],

    'experience_options' => [1, 2, 3, 4, 5, 10, 15],

    // Pilihan dropdown di formulir Tender Proyek (war_tender). Setiap daftar punya opsi terakhir
    // "Lainnya (isi sendiri)", jadi perusahaan tetap bisa menulis nilai yang belum ada di sini.
    // Tambahkan nilai baru cukup di daftar ini. Jenjang SKK tetap Muda/Madya/Utama/Non SKK (App\Models\Tender).
    'tender_options' => [
        'positions' => [
            'Tim Leader MK',
            'Ahli Arsitek Bangunan Gedung',
            'Ahli Struktur Bangunan Gedung',
            'Ahli Geoteknik',
            'Ahli Mekanikal Elektrikal dan Plumbing',
            'Quality Engineer (Ahli Arsitek Bangunan Gedung)',
            'Quality Engineer (Ahli Struktur Bangunan Gedung)',
            'Quality Engineer (Ahli Geoteknik)',
            'Quality Engineer (Ahli Bahan Bangunan/Konstruksi)',
            'Quality Engineer (Ahli MEP)',
            'Quantity Engineer',
            'Health Safety Engineer (HSE)',
            'Inspector Engineer',
            'Operator Komputer',
            'Site Engineer',
            'Pelaksana Lapangan',
            'Surveyor',
            'Drafter',
            'Administrator Proyek',
            'Logistik',
        ],
        'education' => [
            'S1 Teknik Sipil',
            'S1 Teknik Arsitektur',
            'S1 Teknik Sipil/Arsitektur',
            'S1 Teknik Mesin/S1 Teknik Elektro',
            'D3 Teknik Sipil',
            'STM/SMK/SMA',
        ],
        // "Non SKK" di sini sama dengan jenjang Non SKK: posisi tanpa syarat SKK.
        'skk_fields' => [
            'Ahli Manajemen Konstruksi',
            'Ahli Arsitek',
            'Ahli Teknik Bangunan Gedung',
            'Ahli Geoteknik',
            'Ahli Teknik Mekanikal/Plumbing/Tenaga Listrik',
            'Ahli Quantity Surveyor',
            'Ahli K3 Konstruksi',
            'Non SKK',
        ],
        // Pengalaman minimal (tahun). "Lainnya" menerima angka 0 sampai 40.
        'experience' => [1, 2, 3, 5, 7, 10],
    ],

    'outside_region' => 'Luar Sulawesi Tengah',

    'locations' => [
        'Palu', 'Sigi', 'Donggala', 'Parigi Moutong', 'Poso', 'Morowali',
        'Morowali Utara', 'Banggai', 'Tolitoli', 'Buol', 'Tojo Una-Una', 'Luar Sulawesi Tengah',
    ],

    'packages' => [
        'magang' => ['label' => 'Magang', 'price' => 50000, 'days' => 14],
        'reguler' => ['label' => 'Reguler', 'price' => 100000, 'days' => 30],
        'tenaga_ahli' => ['label' => 'Tenaga Ahli', 'price' => 200000, 'days' => 30],
    ],

    // Harga bawaan lain. Dengan paket yang memuat price_settings, admin bisa mengubah semua harga di /admin/harga-lowongan.
    // Baca harga selalu lewat App\Support\JobPrices, jangan langsung dari config.
    'job_prices' => [
        'extra_day' => 10000, // per hari tayang di atas hari dasar paket (custom_duration)
        'featured' => 100000, // Lowongan Disorot (featured_listing)
        // Bundel kredit lowongan (job_bundle): jumlah kredit => diskon persen dari harga Reguler.
        'bundle_discount' => [5 => 20, 10 => 30],
        // War Tender (war_tender): harga paket tetap per tender, mencakup sampai tender_max_positions posisi
        // (dihitung per orang, yaitu jumlah kuota) dan tender_days hari tayang. Tiap tambahan blok sampai
        // tender_max_positions posisi menambah tender_extra_block_price. Hari tambahan memakai extra_day.
        // Admin bisa mengubah kedua harga di /admin/harga-lowongan; hari dan ukuran blok tetap dari sini.
        'tender_price' => 750000,
        'tender_extra_block_price' => 750000,
        'tender_days' => 30,
        'tender_max_positions' => 20,
    ],

    // Tayang profil berbayar (paid_listing). Harga bawaan per paket; admin bisa mengubahnya di /admin/harga-lowongan.
    // Baca lewat App\Support\PaidListing. Jumlah kredit, lama tayang, dan hari pengingat tidak diubah dari admin.
    'paid_listing' => [
        'price' => 50000,
        'credits' => 5,
        'days' => 14,
        'remind_day' => 12,
        // Batas simpanan kredit per talenta (kredit sekarang + paket yang menunggu). Cegah menimbun kredit.
        'max_stock' => (int) env('KABELOTA_LISTING_MAX_STOCK', 10),
    ],

    // Lama tayang terpanjang yang bisa dipilih perusahaan (custom_duration). Minimal = hari dasar paket.
    'max_days' => 90,

    'per_page' => 20,

    // HMTS membership levels. Confirm the exact terms with HMTS AD/ART.
    'hmts_statuses' => [
        'muda' => 'Anggota Muda',
        'biasa' => 'Anggota Biasa',
        'pengurus' => 'Pengurus',
        'purna' => 'Purna Pengurus',
        'alumni' => 'Alumni HMTS',
        'pasif' => 'Pasif',
    ],

    // Email and phone may be added to the HMTS alumni CSV export (approved by the owner; only consenting talents, and the
    // admin ticks the toggle per export). Set KABELOTA_HMTS_EXPORT_CONTACTS=false to switch it off (docs/sinkron-alumni-hmts.md).
    'hmts_export_contacts' => (bool) env('KABELOTA_HMTS_EXPORT_CONTACTS', true),

    'upload' => ['photo_kb' => 5120, 'document_kb' => 3072],

    'skills' => ['AutoCAD', 'Civil 3D', 'Revit', 'SAP2000', 'ETABS', 'SketchUp', 'MS Project', 'Primavera P6', 'HEC-RAS', 'Global Mapper', 'Excel (RAB)', 'Total Station'],

    // Riwayat pendidikan talenta. Jenjang berurutan dari terendah ke tertinggi (dipakai untuk "pendidikan tertinggi"
    // dan kecocokan syarat Pendidikan di Tender Proyek). Jurusan punya opsi "Lainnya (isi sendiri)" di formulir.
    // Vokasi (D1/D2, program vokasi) di bawah D3; D4 (Sarjana Terapan) di antara D3 dan S1.
    'education_levels' => ['Vokasi' => 'Pendidikan vokasi', 'D3' => 'Diploma 3', 'D4' => 'Sarjana Terapan', 'S1' => 'Sarjana', 'S2' => 'Magister', 'S3' => 'Doktor'],
    'majors' => [
        'Teknik Sipil',
        'Teknik Arsitektur',
        'Teknik Mesin',
        'Teknik Elektro',
        'Perencanaan Wilayah dan Kota',
        'Teknik Lingkungan',
        'Geologi',
        'Manajemen Konstruksi',
        'Teknik Geodesi',
    ],

    // Transfer account shown in the posting flow (shown to payers, not secret). Defaults are the real HMTS FT UNTAD
    // account; env overrides them and the admin page (Atur rekening pembayaran) overrides both.
    'bank' => [
        'name' => env('KABELOTA_BANK_NAME', 'Bank Sulteng'),
        'number' => env('KABELOTA_BANK_NUMBER', '0010201265690'),
        'holder' => env('KABELOTA_BANK_HOLDER', 'HMTS FT UNTAD'),
    ],

    'contact' => [
        'instagram' => 'https://www.instagram.com/hmts.tadulako/',
        'instagram_handle' => '@hmts.tadulako',
        // Optional social profiles (full https URL). The footer shows an icon only for the ones that are set.
        'tiktok' => env('KABELOTA_SOCIAL_TIKTOK'),
        'youtube' => env('KABELOTA_SOCIAL_YOUTUBE'),
        'linkedin' => env('KABELOTA_SOCIAL_LINKEDIN'),
        'facebook' => env('KABELOTA_SOCIAL_FACEBOOK'),
        'x' => env('KABELOTA_SOCIAL_X'),
        'email' => env('KABELOTA_CONTACT_EMAIL') ?: 'kabelota.treasure@gmail.com',
        'whatsapp' => $whatsapp,
        'whatsapp_url' => 'https://wa.me/'.(str_starts_with($whatsappDigits, '0') ? '62'.substr($whatsappDigits, 1) : $whatsappDigits),
    ],

    // Nama tampil tiap akun admin di kartu "Aktivitas admin" (email huruf kecil => label). Akun admin yang tidak
    // tercantum memakai namanya sendiri. Admin HMTS: isi KABELOTA_ADMIN_HMTS_EMAIL agar kartunya memakai nama HMTS.
    // Akun yang belum ada tidak mendapat kartu apa pun.
    'admin_labels' => array_filter([
        'kabelota.treasure@gmail.com' => 'Kabelota',
        'kabelotaprojects@gmail.com' => 'Kabelota (utama)',
        'rinoya.hmtiuntad@gmail.com' => 'Rinoya',
        mb_strtolower((string) env('KABELOTA_ADMIN_HMTS_EMAIL')) => 'HMTS',
    ], fn ($label, $email) => $email !== '', ARRAY_FILTER_USE_BOTH),

    // Situs LPJK untuk mencocokkan barcode/QR SKK oleh admin (skk_verification).
    'lpjk_url' => env('KABELOTA_LPJK_URL', 'https://lpjk.pu.go.id'),

    'faq' => [
        ['Apakah alumni dan mahasiswa perlu membayar?', 'Tidak. Talenta tidak pernah dipungut biaya, termasuk untuk melamar lowongan. Biaya hanya dikenakan ke perusahaan saat memasang lowongan.'],
        ['Bagaimana nomor HP dan email saya dilindungi?', 'Kontak tidak tampil di profil. Perusahaan mengirim tawaran lewat sistem, Anda memilih Terima atau Tolak, dan kontak hanya terbuka untuk perusahaan yang Anda terima.'],
        ['Apa itu SKK dan jenjang?', 'SKK (Sertifikat Kompetensi Kerja) Konstruksi menunjukkan jabatan kerja dan tingkat keahlian. Jenjang 4 sampai 6 untuk teknisi atau analis, jenjang 7 (Ahli Muda), 8 (Ahli Madya), dan 9 (Ahli Utama) untuk tenaga ahli. Dokumen tender biasanya menyebut jabatan dan jenjang minimal.'],
        // 'without' => [fitur, jawaban]: jawaban untuk paket tanpa fitur itu (lihat components/faq).
        ['Apakah Kabelota memeriksa SKK talenta?', 'Ya. Talenta mengisi satu SKK beserta gambar barcode atau QR-nya, lalu admin Kabelota mencocokkannya di situs LPJK. Gambar tersimpan terenkripsi dan hanya terlihat admin serta perusahaan yang sudah diizinkan. Sebelum dicek, SKK diberi label Belum diverifikasi. Kami tidak meminta scan sertifikat.',
            'without' => ['skk_verification', 'Tidak. Talenta mengisi sendiri satu SKK: jabatan kerja, jenjang, dan masa berlaku. Kami tidak mengumpulkan scan maupun barcode SKK. Perusahaan sebaiknya meminta sertifikat asli dan mengeceknya ke sistem LPJK saat seleksi.']],
        ['Bagaimana perusahaan diverifikasi?', 'Saat mendaftar, perusahaan mengunggah NIB atau SBU. Admin Kabelota mengeceknya sebelum akun bisa melihat profil lengkap dan mengunduh CV.'],
        ['Bagaimana cara membayar lowongan?', 'Pilih paket, transfer ke rekening Kabelota, lalu unggah bukti transfer. Lowongan tayang setelah admin mengecek bukti, biasanya di hari kerja yang sama.'],
        ['Saya belum punya SKK. Apakah tetap bisa mendaftar?', 'Bisa. Isi riwayat proyek dan pendidikan Anda. Banyak lowongan magang dan posisi pelaksana tidak mensyaratkan SKK, dan Anda bisa menambahkannya kapan saja.'],
        ['Saya masih mahasiswa. Apa bedanya dengan alumni?', 'Saat membuat profil, Anda memilih status Mahasiswa. Profil Anda diberi tanda Intern for Hire sehingga perusahaan yang mencari tenaga magang langsung menemukan Anda.'],
        ['Apakah lulusan kampus selain UNTAD boleh mendaftar?', 'Untuk tahap pilot, Kabelota fokus pada alumni dan mahasiswa Teknik Sipil Universitas Tadulako. Kampus lain akan dibuka setelah pilot dievaluasi.'],
        ['Berapa lama lowongan tayang?', 'Paket Magang tayang 14 hari, Reguler dan Tenaga Ahli 30 hari. Lowongan tertutup sendiri ketika masa tayangnya habis.'],
        ['Bagaimana cara menghapus akun dan data saya?', 'Masuk, buka Pengaturan akun, lalu pilih Hapus akun. Di halaman yang sama Anda juga bisa mengunduh salinan data. Kalau tidak bisa masuk, kirim permintaan lewat halaman Kontak. Data Anda dihapus sesuai UU No. 27 Tahun 2022 tentang Pelindungan Data Pribadi.'],
    ],
];
