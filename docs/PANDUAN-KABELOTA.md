# Buku Panduan Kabelota

Untuk pemilik platform, calon admin, dan siapa pun yang perlu memahami cara kerja Kabelota tanpa latar belakang teknis.

Versi November 2026. Beberapa fitur hanya ada di paket tertentu (Basic, Standard, atau Pro). Bagian seperti itu ditandai **[Standard]** atau **[Pro]**. Tanpa tanda berarti tersedia di semua paket.

---

## Daftar isi

1. Kabelota itu apa
2. Siapa saja penggunanya
3. Alur besar dalam satu halaman
4. Halaman publik (bisa dibuka tanpa akun)
5. Panduan untuk talenta
6. Panduan untuk perusahaan
7. Panduan untuk admin
8. Uang dan pembayaran
9. Keamanan dan data pribadi
10. Pertanyaan yang sering muncul
11. Kamus istilah

---

## 1. Kabelota itu apa

Kabelota mempertemukan **tenaga teknik sipil** (alumni dan mahasiswa) dengan **perusahaan** yang membutuhkan mereka, misalnya konsultan, kontraktor, dan pemilik proyek di Sulawesi Tengah. Nama Kabelota berasal dari bahasa Kaili dan berarti "kebaikan untuk bersama".

Prinsipnya:

- **Talenta tidak membayar** untuk mendaftar, membuat profil, melamar, atau menerima tawaran. Satu-satunya fitur berbayar untuk talenta adalah *tayang profil* (opsional).
- **Perusahaan membayar** saat memasang lowongan atau tender. Mencari talenta dan mengajukan rekrut tidak dipungut biaya.
- **Kontak talenta tidak pernah ditampilkan ke publik.** Nomor HP dan email baru terbuka untuk perusahaan setelah talenta mengambil tawaran kerja dari perusahaan itu.
- **Pembayaran masih manual**: transfer ke rekening resmi, unggah bukti, lalu admin memeriksa. Belum ada QRIS atau virtual account otomatis.

---

## 2. Siapa saja penggunanya

| Peran | Siapa | Yang bisa dilakukan |
|---|---|---|
| **Pengunjung** | Siapa saja tanpa akun | Melihat beranda, sebagian daftar talenta dan lowongan, halaman Tentang Kami, Untuk Talenta, Untuk Perusahaan |
| **Talenta, alumni** | Lulusan teknik sipil | Membuat profil, melamar lowongan, menerima tawaran, membeli tayang profil |
| **Talenta, mahasiswa** | Mahasiswa aktif | Sama seperti alumni, dengan label *Intern for Hire*, dan hanya melihat lowongan yang terbuka untuk mahasiswa |
| **Perusahaan (HRD)** | Konsultan, kontraktor, instansi | Mencari talenta, mengajukan rekrut, memasang lowongan dan tender, mengelola pelamar |
| **Admin** | Pengelola Kabelota | Memverifikasi perusahaan, pembayaran, dan SKK; mengatur harga; membaca pesan; memantau statistik |

Satu akun hanya punya satu peran. Akun admin tidak bisa masuk lewat halaman depan, hanya lewat alamat `/admin`.

---

## 3. Alur besar dalam satu halaman

**Jalur A: perusahaan mencari talenta (rekrut langsung)**

1. Perusahaan mendaftar, melengkapi profil, dan mengunggah NIB atau SBU.
2. Admin memeriksa dokumen, lalu menekan **Verifikasi**.
3. Perusahaan mencari talenta di **Cari Talenta**, lalu menekan **Ajukan Rekrut** pada profil yang cocok.
4. Talenta menerima pemberitahuan dan menjawab **Tertarik** atau **Tolak**.
5. Jika tertarik, perusahaan mengirim tawaran kerja final. Kontak talenta terbuka setelah talenta mengambil tawaran itu.
6. Perusahaan mengirim **Tawaran kerja** (posisi dan tanggal mulai). Tawaran berlaku 7 hari.
7. Talenta menekan **Ambil**. Semua proses lain milik talenta itu otomatis ditutup, karena ia sudah mendapat pekerjaan.

**Jalur B: talenta melamar lowongan**

1. Perusahaan terverifikasi memasang lowongan, memilih paket, lalu mentransfer dan mengunggah bukti.
2. Admin mencocokkan bukti dengan mutasi rekening, lalu menekan **Setujui**. Lowongan tayang.
3. Talenta menekan **Lamar**.
4. Perusahaan meninjau pelamar, lalu menolak (dengan alasan) atau mengirim **Tawaran kerja**.
5. Talenta menekan **Ambil**. Kontak pelamar baru terbuka pada tahap ini.

**Jalur C: tender proyek (banyak posisi sekaligus)**

1. Perusahaan menyusun tender berisi beberapa posisi (misalnya Tim Leader, Ahli Struktur, Surveyor), lengkap dengan kuota, syarat pendidikan, SKK, dan pengalaman.
2. Perusahaan mengunggah **Persyaratan Kualifikasi** (PDF) dan bukti transfer, lalu mengirim.
3. Admin memeriksa, lalu memilih **Setujui**, **Minta revisi**, atau **Tolak**.
4. Tender tayang. Talenta melamar per posisi, paling banyak 2 posisi per tender.
5. Posisi yang kuotanya terpenuhi tertutup sendiri. Tender yang semua posisinya terisi juga tertutup sendiri.
6. Setelah tender ditutup, perusahaan bisa mengunduh laporan tender dalam bentuk PDF.

---

## 4. Halaman publik

Halaman yang bisa dibuka tanpa akun. Untuk mendorong orang mendaftar, beberapa isi sengaja dibatasi bagi pengunjung.

| Halaman | Alamat | Isi | Batasan untuk pengunjung |
|---|---|---|---|
| Beranda | `/` | Pengantar, angka statistik dari database, alur kerja, tanya jawab | Tidak ada |
| Cari Talenta | `/talenta` | Kartu profil talenta, filter (konsentrasi, jenjang SKK, pengalaman, lokasi, ketersediaan) | Hanya 12 kartu dengan data terbatas, tanpa pencarian nama. Mengeklik kartu membuka popup masuk. |
| Profil talenta | `/talenta/...` | Pendidikan, pengalaman kerja, SKK, keahlian | Kontak dan dokumen tidak pernah tampil |
| Lowongan | `/lowongan` | Daftar lowongan aktif | Kartu 3 lowongan teratas tampil lengkap, sisanya terkunci. Halaman detail lowongan perlu masuk. |
| Tender | `/tender` | Daftar tender proyek yang tayang | Sama seperti lowongan |
| Halaman perusahaan | `/mitra/...` | Profil perusahaan dan lowongannya | Sama seperti lowongan |
| Tentang Kami | `/tentang` | Cerita Kabelota dan HMTS | Terbuka penuh |
| Untuk Talenta | `/untuk-talenta` | Penjelasan manfaat bagi talenta | Terbuka penuh |
| Untuk Perusahaan | `/untuk-perusahaan` | Penjelasan manfaat dan daftar harga | Terbuka penuh |
| Testimoni | `/testimoni` | Testimoni yang sudah disetujui admin | Terbuka penuh |
| Kontak | `/kontak` | Email, Instagram, WhatsApp admin, formulir pesan | Nomor WhatsApp disensor dan formulir terkunci sampai pengunjung masuk |
| Kebijakan Privasi, Syarat Penggunaan | `/kebijakan-privasi`, `/syarat-penggunaan` | Dokumen hukum | Terbuka penuh |

Tombol **Masuk** dan **Daftar** di pojok kanan atas membuka popup, bukan halaman baru. Situs punya mode terang dan gelap yang bisa diganti dari tombol di menu.

---

## 5. Panduan untuk talenta

### 5.1 Mendaftar

1. Tekan **Daftar**, pilih *Talenta*, isi nama, email, dan kata sandi minimal 8 karakter.
2. Centang persetujuan pengolahan data (wajib menurut UU Pelindungan Data Pribadi).
3. Buka email dan klik link verifikasi. Fitur talenta baru bisa dipakai setelah email terverifikasi.

### 5.2 Membuat profil (4 langkah)

Menu **Profil** membuka formulir 4 langkah. Isian tersimpan per langkah, dan talenta bisa kembali ke langkah sebelumnya kapan saja.

| Langkah | Isi |
|---|---|
| 1. Data diri | Alumni atau mahasiswa, nama, foto (dipotong bulat), domisili (ada pilihan *Lainnya*), nomor HP, email kontak, keanggotaan HMTS |
| 2. Pendidikan dan dokumen | Riwayat pendidikan (Vokasi, D3, D4, S1, S2, S3), CV, transkrip, SKK beserta jabatan kerja, jenjang, dan masa berlaku. Di paket Standard ke atas, gambar barcode atau QR SKK wajib diunggah. |
| 3. Pengalaman | Riwayat pekerjaan (posisi/jabatan, perusahaan, tahun), keahlian perangkat lunak |
| 4. Ketersediaan | Status (Tersedia, Terikat kontrak, Tidak tersedia), lokasi penempatan yang bersedia (ada pilihan *Lainnya*), lencana foto, persetujuan data |

Beberapa hal yang perlu diketahui talenta:

- **Status ketersediaan** bisa diganti cepat dari dasbor tanpa membuka formulir. Talenta berstatus *Terikat kontrak* atau *Tidak tersedia* tidak bisa menerima tawaran baru.
- **Lencana foto** bersifat opsional: cincin berwarna di sekeliling foto seperti di LinkedIn. Mahasiswa mendapat *#INTERNREADY* (biru muda). Alumni anggota HMTS mendapat *#OPENTOWORK* (kuning-oranye), alumni lain *#OPENTOWORK* (hijau muda). Lencana hanya tampil saat status talenta *Tersedia*. **[Standard]** Bila talenta mengisi SKK, lencana baru muncul setelah SKK-nya diverifikasi admin.
- **Unduh profil PDF**: tombol di halaman profil menghasilkan ringkasan profil bergaya Kabelota, tanpa lampiran dokumen seperti CV.
- **Dokumen** (CV, transkrip, barcode SKK) disimpan di tempat tertutup. Hanya pemiliknya, admin, dan perusahaan yang tawarannya sudah diterima yang bisa membukanya.

### 5.3 Menu talenta

| Menu | Fungsi |
|---|---|
| Dasbor | Ringkasan: tawaran masuk, lamaran, kelengkapan profil, saklar ketersediaan |
| Tawaran | Tawaran rekrut dari perusahaan. Jawab **Tertarik** atau **Tolak**, lalu **Ambil** bila tawaran kerja datang. |
| Lamaran | Status lamaran ke lowongan dan tender (Baru, Ditinjau, Ditolak, Tawaran kerja, Diambil, Ditutup) |
| Perusahaan saya | Perusahaan tempat talenta pernah diambil. **[Standard]** Tombol *Tambahkan ke pengalaman* menyalin pekerjaan itu ke profil. |
| Tayang | Membeli dan memakai paket tayang profil (lihat 8.3) |
| Akun | Ganti sandi dan email, sembunyikan profil, unduh data saya, hapus akun |

### 5.4 Arti status tawaran dan lamaran

| Status | Artinya |
|---|---|
| Menunggu jawaban | Perusahaan mengajukan rekrut, talenta belum menjawab |
| Tertarik | Talenta berminat. Perusahaan lanjut mengirim tawaran kerja final; kontak terbuka setelah talenta mengambilnya. |
| Baru / Ditinjau | Lamaran masuk / sedang dipelajari perusahaan |
| Tawaran kerja | Perusahaan menawarkan posisi dan tanggal mulai. Berlaku 7 hari. |
| Diambil | Talenta menerima pekerjaan. Proses lain miliknya ditutup otomatis. |
| Ditolak | Salah satu pihak menolak |
| Ditutup | Proses berhenti karena talenta mengambil tawaran lain atau lowongan ditutup |
| Kedaluwarsa | Tawaran kerja tidak dijawab dalam 7 hari |

---

## 6. Panduan untuk perusahaan

### 6.1 Mendaftar dan verifikasi

1. Daftar sebagai *Perusahaan*, lalu verifikasi email.
2. Buka **Profil perusahaan**, isi nama, jenis, kota, NIB, penanggung jawab, nomor HP, dan logo. Unggah NIB atau SBU dalam bentuk PDF.
3. Tunggu admin memeriksa. Selama status *Menunggu verifikasi*, perusahaan bisa melihat-lihat, tetapi belum bisa mengajukan rekrut, membuka CV, atau memasang lowongan.
4. Bila ditolak, alasannya tampil di halaman profil. Perbaiki lalu simpan ulang untuk mengajukan lagi.

**Penting:** perusahaan yang sudah terverifikasi lalu mengganti **nama, NIB, atau dokumen legalitas** akan kembali ke antrean verifikasi. Ini disengaja, supaya lencana "Terverifikasi" tidak bisa dipindahkan ke identitas lain. Mengubah deskripsi, kontak, atau logo tidak memengaruhi status.

### 6.2 Menu perusahaan

| Menu | Fungsi |
|---|---|
| Dasbor | Angka utama: lowongan aktif, pelamar baru, tawaran, talenta yang sudah diambil |
| Cari Talenta | Pencarian lengkap dengan filter, tampilan kartu atau daftar |
| Tawaran | Rekrut yang sudah dikirim beserta statusnya |
| Lowongan saya | Lowongan per status. Bisa ditutup lebih awal. |
| Pelamar | Per lowongan, dengan tab status. Tolak dengan alasan atau kirim tawaran kerja. |
| Talenta direkrut | Daftar talenta yang sudah mengambil tawaran |
| Tender saya | Menyusun, mengirim, dan memantau tender proyek |
| Kredit **[Pro]** | Membeli bundel kredit lowongan |
| Shortlist *(add-on)* | Menyimpan talenta incaran |
| Bandingkan *(add-on)* | Membandingkan sampai 3 talenta berdampingan |
| Pencarian tersimpan *(add-on)* | Menyimpan filter dan menerima email harian bila ada talenta baru yang cocok |
| Tim *(add-on)* | Mengundang sampai 5 rekan kerja ke akun perusahaan |

### 6.3 Memasang lowongan

1. Tekan **Pasang Lowongan**, lalu isi judul posisi, konsentrasi, jenjang SKK minimal, pengalaman, durasi kontrak, lokasi, dan deskripsi.
2. Pilih paket: **Magang** (14 hari, untuk mahasiswa), **Reguler** (30 hari), atau **Tenaga Ahli** (30 hari, untuk alumni). Pada paket Reguler, perusahaan bisa memilih apakah mahasiswa boleh melamar.
3. **[Standard]** Tambahan opsional: hari tayang ekstra (sampai 90 hari) dan *Lowongan Disorot* (tampil paling atas).
4. Transfer sesuai total yang tertera ke rekening di halaman itu, lalu unggah bukti transfer (JPG, PNG, atau PDF, maksimal 2 MB).
5. Status lowongan menjadi *Menunggu verifikasi*. Setelah admin menyetujui, lowongan tayang dan invoice bisa diunduh.
6. Lowongan tertutup otomatis saat masa tayangnya habis.

Satu bukti transfer hanya bisa dipakai untuk satu pembayaran. Mengunggah file bukti yang sama untuk lowongan, bundel, atau tender lain akan ditolak sistem.

### 6.4 Menyusun tender proyek

1. **Tender saya → Buat tender.** Isi judul, deskripsi, dan lokasi proyek.
2. Tambahkan posisi per kelompok: *Tenaga Ahli*, *Sub Professional Staff*, dan *Tenaga Pendukung*. Setiap posisi punya kuota, pendidikan, bidang SKK, jenjang, dan pengalaman minimal. Setiap pilihan menyediakan *Lainnya (isi sendiri)*.
3. Tender bisa disimpan sebagai **draf** dan dilanjutkan kapan saja.
4. Saat siap, unggah Persyaratan Kualifikasi (PDF, maksimal 5 MB) dan bukti transfer, lalu tekan kirim. Tender masuk antrean dengan nomor urut.
5. Bila admin meminta revisi, tender bisa diperbaiki dan dikirim ulang tanpa membayar lagi.
6. Pelamar dilihat per posisi. Tawaran kerja dikirim dengan cara yang sama seperti lowongan.

---

## 7. Panduan untuk admin

### 7.1 Masuk ke panel

- Alamat: `https://<domain>/admin`.
- Di server sungguhan, admin wajib memakai **verifikasi dua langkah (2FA)** dengan aplikasi authenticator seperti Google Authenticator. Kode diminta setiap kali masuk.
- Jangan pernah membagikan sandi atau kode 2FA. Satu orang, satu akun admin.

### 7.2 Peta menu admin

| Kelompok | Menu | Untuk apa |
|---|---|---|
| (atas) | **Ringkasan** | Antrean tindakan, angka 30 hari terakhir, grafik pendaftaran, pendapatan, pengunjung. **[Pro]** tampilan dasbor lengkap. |
| Pengguna | **Perusahaan** | Memeriksa NIB/SBU, lalu Verifikasi atau Tolak |
| Pengguna | **Talenta** | Melihat profil, **[Standard]** Verifikasi SKK atau Tolak SKK, memberi atau mencabut rekomendasi HMTS, ekspor alumni HMTS (CSV) |
| Rekrutmen | **Lowongan** | Memeriksa bukti transfer, lalu Setujui atau Tolak |
| Rekrutmen | **Tender Proyek** | Memeriksa Persyaratan Kualifikasi dan bukti bayar, lalu Setujui, Minta revisi, atau Tolak |
| Rekrutmen | **Lamaran**, **Tawaran Rekrut** | Memantau proses rekrutmen (hanya baca) |
| Pembayaran | **Bundel kredit**, **Pembelian tayang** | Memeriksa bukti transfer bundel kredit dan paket tayang |
| Konten dan pesan | **Pesan Kontak** | Membaca pesan dari halaman Kontak, Balas email, Tandai dibaca |
| Konten dan pesan | **Testimoni**, **Logo Mitra** | Menyetujui testimoni dan mengatur logo mitra di beranda |
| Pengaturan | **Harga lowongan** | Mengubah harga paket, hari tambahan, Disorot, tender, bundel, dan saklar tayang profil |
| Pengaturan | **Rekening pembayaran** | Mengubah rekening tujuan transfer yang tampil ke pembayar |
| Pengaturan | **Riwayat aktivitas** **[Standard]** | Catatan siapa melakukan apa di panel admin |

Ikon lonceng di pojok kanan atas berisi pemberitahuan baru, misalnya "Bukti bayar lowongan masuk" atau "Perusahaan menunggu verifikasi".

### 7.3 Rutinitas harian yang disarankan

1. Buka **Ringkasan** dan lihat *Antrean tindakan*. Semua yang menunggu keputusan admin ada di sana.
2. **Verifikasi perusahaan.** Buka dokumen NIB/SBU dan cocokkan nama serta nomor NIB dengan isian profil. Bila perlu, cek di situs OSS. Tolak dengan alasan yang jelas bila tidak cocok.
3. **Cek pembayaran.** Buka **Bukti transfer** dan cocokkan nominal, tanggal, dan nama pengirim dengan mutasi rekening. Jangan menyetujui hanya karena gambarnya terlihat meyakinkan, karena bukti transfer mudah dipalsukan. Patokannya adalah mutasi rekening.
4. **[Standard] Verifikasi SKK.** Buka gambar barcode SKK, lalu cek di situs LPJK bahwa nama, jabatan kerja, jenjang, dan masa berlakunya cocok.
5. **Tender.** Periksa apakah Persyaratan Kualifikasi masuk akal dan pembayaran sesuai. Gunakan *Minta revisi* untuk kesalahan kecil dan *Tolak* untuk yang jelas tidak layak.
6. **Pesan Kontak.** Balas lewat tombol *Balas email*, lalu tandai dibaca.

### 7.4 Pengaturan harga dan fitur

- Halaman **Harga lowongan** memakai tombol plus-minus. Setiap perubahan langsung berlaku untuk pembelian baru. Transaksi yang sudah masuk tetap memakai harga lama.
- **Saklar tayang profil berbayar** juga ada di halaman ini. Saat mati, semua profil tampil seperti biasa dan menu Tayang tidak terlihat oleh talenta baru.
- Fitur yang tidak termasuk paket yang dibeli klien tidak tampil sama sekali, baik menu maupun halamannya. Untuk mengaktifkan fitur di luar paket, hubungi tim pengembang.

### 7.5 **[Standard]** Mode edit teks

Admin yang sedang masuk bisa mengubah teks di halaman pemasaran (beranda, Tentang Kami, Untuk Talenta, Untuk Perusahaan) langsung dari halamannya. Sistem menampilkan perbandingan sebelum dan sesudah, lalu menyimpan riwayat sehingga versi lama bisa dikembalikan.

---

## 8. Uang dan pembayaran

### 8.1 Harga bawaan

Admin bisa mengubah semua angka ini di **Harga lowongan**.

| Produk | Harga | Masa tayang |
|---|---|---|
| Lowongan Magang | Rp50.000 | 14 hari |
| Lowongan Reguler | Rp100.000 | 30 hari |
| Lowongan Tenaga Ahli | Rp200.000 | 30 hari |
| Hari tambahan **[Standard]** | Rp10.000/hari | Sampai 90 hari |
| Lowongan Disorot **[Standard]** | +Rp100.000 | Selama tayang |
| Bundel 5 kredit lowongan **[Pro]** | Diskon 20% dari 5 × Reguler | 1 kredit = 1 lowongan Reguler atau Magang |
| Bundel 10 kredit lowongan **[Pro]** | Diskon 30% dari 10 × Reguler | sama |
| Tender proyek | Rp750.000 | Sampai 20 orang, 30 hari. Tiap tambahan sampai 20 orang +Rp750.000. |
| Tayang profil talenta | Rp50.000 | 5 kali tayang, masing-masing 14 hari |

### 8.2 Alur pembayaran manual

```
Pembeli memilih produk → transfer ke rekening resmi → unggah bukti
        → status "Menunggu verifikasi" → admin cocokkan dengan mutasi
        → Setujui (produk aktif, invoice bisa diunduh) atau Tolak (dengan alasan)
```

- Rekening tujuan diatur di **Rekening pembayaran**.
- Harga selalu dihitung oleh sistem. Pembeli tidak bisa mengubah harga lewat formulir.
- Satu file bukti transfer hanya bisa dipakai sekali di seluruh sistem.

### 8.3 Tayang profil (talenta)

Talenta yang ingin profilnya tampil paling atas di Cari Talenta bisa membeli paket tayang. Satu paket berisi 5 kredit, dan setiap kredit menayangkan profil selama 14 hari. Talenta memilih sendiri kapan kredit dipakai. Pengingat dikirim menjelang masa tayang habis. Fitur ini hanya berjalan bila admin menyalakan saklarnya. **[Standard]** Talenta yang mengisi SKK harus menunggu SKK-nya diverifikasi admin sebelum bisa tayang.

---

## 9. Keamanan dan data pribadi

Kabelota sudah melewati dua putaran uji keamanan internal (laporan teknis ada di folder `docs/keamanan`). Hal-hal yang dijaga sistem:

- **Kontak tersembunyi.** Email dan nomor HP talenta tidak muncul di halaman publik, hasil pencarian, maupun peta situs. Kontak baru terbuka setelah talenta mengambil tawaran kerja.
- **Dokumen tertutup.** CV, transkrip, barcode SKK, NIB, dan bukti transfer tidak bisa diakses lewat link langsung.
- **Batas percobaan masuk.** Setelah 5 kali salah sandi dari satu perangkat, login dikunci sementara. Setelah 20 kali salah dalam satu jam dari mana pun, akun itu dikunci selama satu jam. Pemilik akun bisa langsung masuk lagi dengan *Lupa sandi*.
- **Ganti sandi mengeluarkan perangkat lain.** Bila akun dibobol, mengganti sandi langsung mengeluarkan penyusup.
- **Admin wajib 2FA** di server sungguhan.
- **Hak pengguna (UU PDP).** Setiap pengguna bisa mengunduh datanya sendiri (menu Akun → Unduh data saya), menyembunyikan profil, dan menghapus akunnya sendiri.

Kewajiban admin:

- Jangan mengunduh dokumen pengguna ke perangkat pribadi kecuali benar-benar perlu, dan hapus setelah selesai.
- Jangan mengirim data talenta ke pihak lain di luar alur resmi. Ekspor CSV alumni HMTS hanya memuat talenta yang memberi persetujuan.
- Laporkan ke tim pengembang bila ada yang mencurigakan, misalnya banyak bukti transfer serupa atau akun perusahaan yang berganti identitas berulang kali.

---

## 10. Pertanyaan yang sering muncul

**Talenta tidak menerima email verifikasi.**
Minta ia memeriksa folder Spam atau Promosi. Di halaman verifikasi ada tombol untuk mengirim ulang email.

**Perusahaan bertanya kenapa belum bisa memasang lowongan.**
Perusahaan itu belum terverifikasi, atau baru saja mengganti nama, NIB, atau dokumen sehingga kembali ke antrean. Periksa menu **Perusahaan** di admin.

**Pembeli mengaku sudah transfer, tetapi uangnya belum ada di mutasi.**
Jangan disetujui dulu. Minta pembeli menunggu atau mengirim bukti dari aplikasi banknya. Status yang menunggu tidak merugikan siapa pun.

**Bukti transfer ditolak sistem dengan pesan "sudah pernah dipakai".**
File yang sama sudah dipakai untuk pembayaran lain. Pembeli harus mengunggah bukti dari transfer yang baru.

**Talenta lupa sandi atau akunnya terkunci.**
Gunakan *Lupa sandi* di popup Masuk. Link reset dikirim ke email dan hanya bisa dipakai sekali.

**Profil talenta tidak muncul di pencarian.**
Kemungkinan ia menyembunyikan profilnya di menu Akun. Minta ia membuka Akun dan menampilkan profilnya kembali.

**Tender sudah dibayar tapi perlu diperbaiki.**
Admin memilih *Minta revisi*. Perusahaan memperbaiki dan mengirim ulang tanpa membayar lagi.

---

## 11. Kamus istilah

| Istilah | Arti |
|---|---|
| **SKK** | Sertifikat Kompetensi Kerja konstruksi, diterbitkan lewat LPJK. Pengganti SKA. |
| **Jenjang** | Tingkat SKK (KKNI): 4–6 Teknisi/Analis, 7 Ahli Muda, 8 Ahli Madya, 9 Ahli Utama |
| **LPJK** | Lembaga Pengembangan Jasa Konstruksi, tempat mengecek keaslian SKK |
| **NIB / SBU** | Nomor Induk Berusaha / Sertifikat Badan Usaha, dokumen legalitas perusahaan |
| **HMTS** | Himpunan Mahasiswa Teknik Sipil FT UNTAD, mitra penyelenggara |
| **Intern for Hire** | Label untuk mahasiswa yang terbuka untuk magang |
| **Ajukan Rekrut** | Perusahaan menyatakan minat pada seorang talenta |
| **Tawaran kerja** | Tawaran resmi berisi posisi dan tanggal mulai, berlaku 7 hari |
| **Ambil** | Talenta menerima tawaran kerja |
| **Tayang profil** | Fitur berbayar agar profil talenta tampil paling atas |
| **Disorot** | Lowongan yang ditampilkan paling atas dengan penanda khusus |
| **Kredit lowongan** | Lowongan prabayar yang dibeli dalam bundel dengan diskon |
| **Persyaratan Kualifikasi** | Dokumen PDF tender berisi KAK, undangan, atau dokumen pemilihan |
| **2FA** | Verifikasi dua langkah: sandi ditambah kode dari aplikasi di HP |
| **UU PDP** | Undang-Undang No. 27 Tahun 2022 tentang Pelindungan Data Pribadi |
