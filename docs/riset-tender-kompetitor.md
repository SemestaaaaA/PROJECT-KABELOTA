# Riset kompetitor: Tender Proyek Kabelota

Disusun 20 Okt 2026 dari pencarian web ringkas. Banyak sumber berupa blog, agregator, atau materi vendor, jadi angka dan harga perlu dicek ke situs resmi sebelum dipakai di materi publik. Hal yang tidak berhasil dikonfirmasi ditandai "belum terkonfirmasi".

## 1. Apa yang mereka punya

| Platform | Fungsi utama | Yang relevan untuk Kabelota | Sumber |
|---|---|---|---|
| LPSE / SPSE / INAPROC (LKPP) | Pengadaan pemerintah elektronik: pengumuman paket, e-tender, registrasi penyedia | Penyedia (perusahaan) mendaftar dan menawar; SIKaP menyimpan kualifikasi dan riwayat kinerja penyedia. Per Juni 2026 sedang bermigrasi ke akun INAPROC (SPSE v5). Tidak ditemukan fitur pencarian atau pencocokan tenaga ahli perorangan | [Dokumen SIKaP](https://gerokgak.bulelengkab.go.id/informasi/download/sikap-dalam-pengembangan-sistem-pengadaan-secara-elektronik-77.pdf), [Surat pra-rilis SPSE v5 INAPROC](https://ukpbj.rembangkab.go.id/content/files/2026/06/Surat-Dinas-Pendaftaran-Akun-Pelaku-Usaha-Pra-Perilisan-SPSE-v.5-INAPROC.pdf), [Bimtek SPSE 4](https://www.kemhan.go.id/pusdatin/2017/05/23/bimtek-layanan-pengadaan-secara-elektronik-lpse-ta-2017.html) |
| SIKI-LPJK | Registri nasional sertifikat badan usaha dan tenaga kerja konstruksi (nomor registrasi sertifikat) | Sumber kebenaran SKK. Belum terkonfirmasi apakah ada pencarian publik per tenaga ahli; pencatatan tenaga dan pengalaman disebut pindah ke sistem terintegrasi (SIJKT) | [Peraturan LPJK 5/2017](https://pusparaja.kukarkab.go.id/upload/lpjk/Peraturan%20LPJK%20No%205%20Tahun%202017.pdf), [Bisnis.com: tata cara sertifikasi](https://ekonomi.bisnis.com/read/20200508/45/1238089/begini-tata-cara-peroleh-sertifikasi-tenaga-kerja-konstruksi) |
| JobStreet | Bursa kerja umum, pasang lowongan | Pemasangan dasar disebut gratis, ada paket berbayar; tidak khusus konstruksi dan tidak ada kuota per posisi | [Second Talent](https://www.secondtalent.com/resources/job-boards-to-hire-employees-in-indonesia/), [Manatal](https://www.manatal.com/blog/job-posting-indonesia) |
| Glints | Bursa kerja, fokus talenta muda | Ada pelacak pelamar (ATS), halaman perusahaan, rekomendasi kandidat, akses CV; detail harga Indonesia belum terkonfirmasi | [Fitgap: Glints](https://us.fitgap.com/products/glints) |
| KitaLulus | Bursa kerja untuk pekerja lapangan dan operasional | Pasang lowongan disebut gratis, jangkauan jutaan pencari kerja; fitur dan harga belum terkonfirmasi | [Manatal](https://www.manatal.com/blog/job-posting-indonesia), [Dealroom](https://app.dealroom.co/companies/kitalulus) |
| Upwork / Freelancer | Marketplace proyek lepas | Dana ditahan di escrow per milestone, pelamar membayar "Connects", fee sekitar 10% (belum terkonfirmasi resmi); Freelancer.com tidak berhasil ditemukan di pencarian | [Upwork Community](https://community.upwork.com/t5/Clients/Late-milestone-How-to-freeze-payment-until-work-delivered/td-p/836040), [AIProposer](https://aiproposer.com/guides/upwork-strategy/upwork-contract-milestones) |
| ConstructConnect | Penemuan proyek dan bid management (AS) | Undangan menawar, prakualifikasi subkontraktor dengan formulir standar atau kustom, penyaringan otomatis per bidang dan wilayah, undangan gratis untuk subkontraktor | [Bid Management](https://constructconnect.com/products/bid-management), [TrustRadius](https://www.trustradius.com/compare-products/constructconnect-bid-management-vs-procore) |
| Procore (Network, prakonstruksi) | Manajemen proyek, modul bid dan prakualifikasi | Terkuat untuk tim yang sudah memakai Procore setelah proyek dimenangkan; harga tahunan per volume konstruksi | [Blog ConstructConnect](https://www.constructconnect.com/blog/whats-the-difference-between-constructconnect-and-procore) (sumber vendor pesaing) |

Pola umum: bursa kerja umum murah tapi tidak paham SKK dan kuota; sistem pemerintah dan platform konstruksi AS kuat di prakualifikasi tetapi tidak menjual "tenaga ahli lokal siap tempat".

## 2. Yang belum dimiliki Kabelota (usulan fitur)

| Usulan | Alasan | Upaya | Prioritas |
|---|---|---|---|
| Ekspor daftar direkrut ke Excel/PDF untuk dokumen kualifikasi | Perusahaan harus melampirkan daftar personel ke dokumen penawaran | Rendah | Tinggi |
| Cek silang nomor SKK ke SIKI/LPJK (tautan atau input tervalidasi) | Menambah kepercayaan, mengurangi kerja admin | Sedang | Tinggi |
| Pengingat otomatis ke talenta yang SKK-nya habis sebelum tender berakhir | Sudah ada notifikasi SKK habis; tinggal hubungkan ke pelamar aktif | Rendah | Sedang |
| Perpanjangan masa tayang berbayar (tambah hari) setelah tayang | Hari tambahan kini hanya bisa dipilih saat draf | Sedang | Sedang |
| Duplikat tender dari riwayat | Proyek serupa berulang; hemat input 12+ posisi | Rendah | Sedang |
| Daftar singkat dan peringkat pelamar per posisi berdasarkan kecocokan SKK dan pendidikan | ATS Glints/JobStreet punya; data kecocokan sudah ada | Sedang | Sedang |
| Template Persyaratan Kualifikasi (bidang, jenjang, pengalaman) per jenis paket | Mempercepat pembuatan dan menyeragamkan | Sedang | Rendah |
| Badan usaha: prakualifikasi ringan (SBU, NIB) di profil perusahaan | Meniru prakualifikasi ConstructConnect | Sedang | Rendah |
| Pembayaran bertahap/escrow | Hanya jika model bisnis berubah; saat ini sekali bayar sudah sederhana | Tinggi | Tidak sekarang |

## 3. Pembeda Kabelota

| Pembeda | Dibanding |
|---|---|
| Kolam tenaga ahli lokal Sulawesi Tengah, bisa difilter lokasi | Bursa kerja nasional tidak spesifik daerah dan konstruksi |
| SKK diverifikasi admin, bukan klaim sepihak | JobStreet, Glints, KitaLulus tidak memverifikasi SKK |
| Kuota per posisi, penuh otomatis, tender tutup saat semua terisi | Bursa kerja umum hanya membuka lowongan tanpa hitung terisi |
| Verifikasi admin sebelum tayang (bukti bayar dan Persyaratan Kualifikasi) | Mengurangi tender palsu |
| Bayar sekali per tender (paket tetap, tambah blok per 20 orang) | Upwork memungut fee persentase dan Connects; Procore kontrak tahunan |
| Kecocokan SKK jenjang, bidang, pengalaman, dan pendidikan per posisi | ATS umum hanya mencocokkan kata kunci |
| Laporan penutupan PDF bernomor untuk arsip perusahaan | Jarang ada di bursa kerja |

## 4. Catatan keterbatasan

Pencarian standar tidak menemukan halaman harga resmi JobStreet, Glints, atau KitaLulus, dan tidak menemukan panduan pencarian tenaga di SIKI. Sebelum klaim pembeda dipakai di pitch, cek langsung situs resmi masing-masing.
