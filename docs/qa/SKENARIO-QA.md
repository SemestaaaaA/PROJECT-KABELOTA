# Skenario uji Kabelota

Daftar tugas untuk anggota QA. Kerjakan sesuai peran yang dibagikan. Setiap kali ada yang aneh, isi Google Form "Laporan QA Kabelota" (satu form untuk satu temuan).

Server QA ditandai pita kuning **Versi QA** di atas. Jangan uji di link demo klien.

**Aturan umum**
- Uji di HP dulu, lalu laptop.
- Coba di mode terang dan gelap (ikon bulan/matahari, atau di menu ☰ di HP).
- Pakai email asli yang bisa kamu buka (untuk verifikasi email).
- Semua data di server QA boleh diacak-acak; server bisa direset kapan saja.

---

## A. Pengunjung (belum masuk)

| No | Tugas | Yang seharusnya terjadi |
|---|---|---|
| A1 | Buka beranda, gulir sampai bawah | Semua gambar tampil, tidak ada teks terpotong, tidak bisa digeser ke samping |
| A2 | Di HP, buka menu ☰ lalu pindah-pindah halaman | Menu terbuka/tertutup dengan benar, halaman aktif ditandai |
| A3 | Buka Cari Talenta tanpa masuk | Maksimal 12 kartu terbatas (inisial, jenjang, konsentrasi, kota), tanpa foto, kartu tidak bisa dibuka, klik membuka popup masuk |
| A4 | Pakai filter jenjang, pengalaman, lokasi; ganti Grid/List | Hasil berubah sesuai filter, badge jumlah filter benar |
| A5 | Coba buka alamat profil talenta langsung | Diarahkan ke popup/halaman masuk, tidak ada data profil di sumber halaman |
| A6 | Klik "Ajukan Rekrut" tanpa masuk | Diminta masuk dulu |
| A7 | Buka Lowongan dan tab Tender | 3 teratas tampil terbatas, sisanya terkunci (judul terpotong), klik membuka popup masuk; filter pencarian tamu tidak membocorkan data terkunci |
| A8 | Buka halaman Kontak sebagai tamu | Nomor WhatsApp tersensor tanpa tautan, formulir pesan terkunci dan mengajak masuk |
| A9 | Buka alamat asal-asalan, mis. `/abc123` | Halaman 404 Kabelota, ada tombol kembali ke beranda |

## B. Talenta (alumni atau mahasiswa)

| No | Tugas | Yang seharusnya terjadi |
|---|---|---|
| B1 | Daftar akun baru pakai email asli | Diarahkan ke halaman verifikasi, email verifikasi masuk (cek folder spam juga) |
| B2 | Klik link verifikasi di email | Akun aktif, masuk ke Buat Profil |
| B3 | Isi profil 4 langkah sampai selesai, unggah foto (≤5 MB) dan CV PDF (≤3 MB) | Bisa lanjut tiap langkah, pratinjau kartu ikut berubah, profil tersimpan |
| B4 | Coba unggah file terlalu besar atau bukan PDF | Muncul pesan error yang jelas, data lain tidak hilang |
| B5 | Buka profil sendiri, lihat CV lewat pratinjau | PDF terbuka di halaman, tombol unduh jalan |
| B6 | Ubah status ketersediaan (Tersedia / Terikat kontrak / Tidak tersedia) | Status berubah di profil dan di kartu pencarian; saat Tidak tersedia, perusahaan tidak bisa mengirim tawaran |
| B7 | Lamar satu lowongan | Muncul di "Lamaran Saya" dengan status Baru |
| B8 | Terima atau tolak tawaran rekrut (minta tim Perusahaan mengirim tawaran ke kamu) | Status tawaran berubah; kalau diterima, perusahaan bisa melihat kontakmu |
| B9 | Keluar, lalu Lupa kata sandi | Email reset masuk, sandi baru bisa dipakai |
| B10 | Coba buka `/perusahaan/tawaran` | Dikembalikan ke beranda dengan pesan "Halaman ini khusus akun perusahaan", bukan error |

## C. Perusahaan (HRD)

| No | Tugas | Yang seharusnya terjadi |
|---|---|---|
| C1 | Daftar lewat "Mewakili perusahaan?" | Akun perusahaan dibuat, diminta melengkapi profil perusahaan |
| C2 | Lengkapi profil perusahaan + logo + dokumen NIB/SBU | Tersimpan, status "Menunggu verifikasi" |
| C3 | Sebelum diverifikasi, coba Ajukan Rekrut | Diarahkan ke profil perusahaan dengan pesan bahwa fitur ini terbuka setelah diverifikasi |
| C4 | Setelah admin memverifikasi: Ajukan Rekrut ke talenta (anggota tim B) | Muncul di "Tawaran Terkirim"; talenta menerima email |
| C5 | Pasang lowongan, pilih paket, unggah bukti transfer | Status "Menunggu persetujuan" |
| C6 | Setelah admin menyetujui: cek lowongan tayang di /lowongan | Lowongan muncul |
| C7 | Buka Pelamar, ubah status lamaran ke Ditinjau lalu Diterima | Talenta menerima email; kontak talenta terlihat setelah Diterima |

## D. Admin (hanya anggota yang ditunjuk)

| No | Tugas | Yang seharusnya terjadi |
|---|---|---|
| D1 | Masuk ke `/admin` | Dasbor tampil dengan angka |
| D2 | Verifikasi satu perusahaan, tolak satu dengan alasan | Perusahaan menerima email, status berubah di web |
| D3 | Setujui satu lowongan setelah melihat bukti transfer | Lowongan tayang |
| D4 | Buka Pesan Kontak | Pesan dari A8 ada |
| D5 | Buka dokumen talenta (CV/SKK) dari panel | PDF terbuka |

## F. Fitur baru: Tender Proyek

| No | Tugas | Yang seharusnya terjadi |
|---|---|---|
| F1 | Perusahaan terverifikasi: klik **Buat Tender Proyek** di halaman /tender | Formulir terbuka; label memakai "Persyaratan Kualifikasi", bukan "Dokumen tender" |
| F2 | Isi tender dengan 3 kelompok posisi (ahli, sub ahli, pendukung), kuota berbeda, pilihan "Lainnya" | Harga dan nomor antrean terhitung, tersimpan sebagai menunggu |
| F3 | Admin: setujui satu, minta revisi satu, tolak satu (alasan wajib) | Email ke perusahaan, status berubah |
| F4 | Talenta alumni: lihat kecocokan syarat tender, lalu lamar posisi (maks 2) | Daftar cek syarat tampil, lamaran masuk |
| F5 | Perusahaan: kirim tawaran, talenta menekan Ambil | Kuota terisi, posisi penuh menutup lamaran lain |
| F6 | Tutup tender, buka Riwayat, unduh **laporan PDF** | PDF bergaya Kabelota, nomor dokumen, posisi terisi/kosong |

## G. Fitur baru: profil, SKK, dan tayang

| No | Tugas | Yang seharusnya terjadi |
|---|---|---|
| G1 | Alumni: isi SKK **tanpa** barcode | Ditolak dengan pesan "Unggah gambar barcode atau QR SKK Anda" |
| G2 | Unggah barcode SKK, admin verifikasi | Label "Belum diverifikasi" berubah jadi terverifikasi; nomor registrasi **tidak ada** di mana pun |
| G3 | Nyalakan lencana cincin, set status Tersedia | Cincin muncul di foto; mati bila status bukan Tersedia atau SKK belum terverifikasi |
| G4 | Unduh profil PDF | Tanpa kontak dan dokumen, cincin tergambar |
| G5 | Saklar ketersediaan cepat di dasbor/profil | Tersimpan, toast muncul |
| G6 | (Admin nyalakan saklar Tayang berbayar) Talenta beli paket, unggah bukti, admin setujui, tayangkan | Lencana "Tayang", naik peringkat, 5 kredit berkurang 1, berlaku 14 hari |

## H. Fitur baru: pembayaran, testimoni, dan perusahaan

| No | Tugas | Yang seharusnya terjadi |
|---|---|---|
| H1 | Buka halaman pembayaran lowongan/kredit/tender | Rekening Bank Sulteng a.n. HMTS FT UNTAD, tombol salin nomor, QRIS bisa diperbesar |
| H2 | Buka /testimoni (tamu), geser carousel dengan panah, klik, dan keyboard | Kartu aktif naik dan terang, skor "4,5/5" tampil, nyaman di HP |
| H3 | Login talenta/perusahaan: tulis testimoni sendiri | Status menunggu, tidak tampil publik sebelum admin menyetujui |
| H4 | Perusahaan (add-on aktif): shortlist, bandingkan 2–3 talenta | Kartu terpisah dengan lencana VS, nilai terbaik ditandai ikon dan teks |
| H5 | Cek footer di HP dan laptop | Ikon medsos bisa disentuh, logo penyelenggara/powered/sponsor rapi |

## I. Admin baru

| No | Tugas | Yang seharusnya terjadi |
|---|---|---|
| I1 | Dashboard: notifikasi dan pesan | Dua tombol kecil dengan jumlah, klik membuka popup (Esc menutup) |
| I2 | Dashboard: Perlu tindakan, Penting dilihat, Pendapatan, Aktivitas admin | Angka sesuai data, antrean terlama di atas |
| I3 | Sidebar: lipat/buka, tombol Lihat situs | Mode ikon tersimpan, tautan kembali ke situs jalan |
| I4 | Rekening pembayaran: ubah bank/nomor, unggah QRIS, pulihkan versi lama | Berlaku di halaman pembayaran dan invoice PDF |
| I5 | Lihat dan ubah Talenta/Lowongan/Perusahaan | Halaman ringkasan, bagian terkelompok, Hapus ada di menu Lainnya dengan konfirmasi |
| I6 | Ekspor alumni HMTS (CSV) | Kolom: Nama, Tahun lulus, Konsentrasi, Status, Jabatan; kontak hanya bila dicentang dan talenta setuju |
| I7 | Setujui atau tolak testimoni | Email terkirim, hanya yang disetujui tampil publik |

## E. Uji bebas (15 menit)

Pakai web seperti pengguna biasa tanpa skenario. Coba hal-hal "nakal": klik tombol dua kali cepat, tekan Kembali di tengah formulir, isi kolom dengan teks sangat panjang, ganti ukuran layar, putar HP ke landscape.
