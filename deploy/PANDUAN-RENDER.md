# Panduan Render: deploy Kabelota (pengganti Railway)

Render menjalankan Dockerfile yang sama dengan Railway (web, queue worker, dan scheduler dalam satu kontainer lewat `deploy/railway/start.sh`). Berkas [render.yaml](../render.yaml) di root repo sudah berisi semua pengaturan non-rahasia. Ditulis 21 Okt 2026. Harga dan batas di bawah dari dokumentasi Render yang saya baca; **[cek]** di render.com/pricing sebelum membayar.

## Pilih paket (penting)

| Paket | Cocok untuk | Catatan |
|---|---|---|
| **Free** | hanya uji coba sesaat | tidur setelah 15 menit tanpa trafik (bangun ±1 menit), **tidak bisa memasang disk**: database SQLite dan semua unggahan **hilang** setiap deploy atau restart; antrean dan penjadwal ikut mati saat tidur |
| **Starter** (±US$7/bulan) + disk 1 GB (±US$0,25/GB/bulan) **[cek]** | demo ke klien dan QA | selalu menyala, disk permanen di `/data` untuk SQLite dan unggahan. **Ini yang dipakai `render.yaml`** |
| Postgres gratis Render | tidak dipakai | kedaluwarsa 30 hari, dan aplikasi memakai SQLite/MySQL, bukan Postgres |

Untuk produksi besar nanti: MySQL terpisah (Render tidak menyediakan MySQL terkelola; pakai MySQL luar seperti Hostinger atau PlanetScale-setara) atau tetap SQLite di disk selama trafik kecil.

## Langkah

1. **Akses repo privat.** Render → Account Settings → GitHub → hubungkan, lalu beri akses ke repo `SemestaaaaA/PROJECT-KABELOTA` (pilih repositori itu saja).
2. **Buat dari Blueprint:** Dashboard → **New → Blueprint** → pilih repo, branch `main`. Render membaca `render.yaml` dan menawarkan service `kabelota` (Starter + disk 1 GB). Klik **Apply**.
3. **Isi variabel rahasia** (muncul sebagai kosong karena `sync: false`):
   - `APP_KEY`: jalankan di laptop `php artisan key:generate --show`, tempel hasil (diawali `base64:`).
   - `APP_URL`: `https://kabelota.onrender.com` (sesuai URL yang diberikan Render; ganti dengan domain sendiri nanti).
   - `KABELOTA_ADMIN_PASSWORD`: sandi baru minimal 12 karakter, **bukan** sandi pribadi dan jangan dikirim ke chat.
   - `BREVO_API_KEY`: dari Brevo (SMTP & API). Pengirim `kabelota.treasure@gmail.com` harus sudah diverifikasi di Brevo (Senders), dan kotak masuk Gmail itu dibuka untuk klik tautan verifikasinya.
4. Simpan; Render membangun image (±5–8 menit). Pantau tab **Logs** sampai tertulis server berjalan dan status **Live**. Health check memakai `/up`.
5. **Admin pertama** dibuat otomatis (`kabelota:seed-if-empty`) dengan email `KABELOTA_ADMIN_EMAIL` (= `kabelota.treasure@gmail.com`) dan sandi dari langkah 3. Masuk di `https://<url>/admin/login` dan aktifkan 2FA.
6. **Dua admin lain** (HMTS `hmts.tadulako@gmail.com` dan Rinoya `rinoya.hmtiuntad@gmail.com`): daftar dulu di situs dengan email itu, lalu di tab **Shell** Render (service → Shell; paket Starter ke atas) jalankan:
   ```bash
   php artisan kabelota:make-admin hmts.tadulako@gmail.com
   php artisan kabelota:make-admin rinoya.hmtiuntad@gmail.com
   ```
7. **Cek akhir** di Shell:
   ```bash
   php artisan kabelota:preflight
   php artisan migrate:status | grep -c Pending   # harus 0
   ```
8. **Isi rekening/QRIS** di `/admin/rekening-pembayaran` (rekening bawaan sudah Bank Sulteng 0010201265690 a.n. HMTS FT UNTAD; unggah gambar QRIS statis). Isi tautan medsos lewat variabel `KABELOTA_SOCIAL_*` bila perlu.

## Domain sendiri
Render → service → Settings → **Custom Domains** → tambah `kabelota.tech` (atau subdomain) dan ikuti rekaman DNS yang ditampilkan; SSL otomatis. Setelah aktif, ubah `APP_URL` ke domain itu; menyimpan variabel membuat Render me-restart service otomatis.

## Pemakaian sehari-hari
- `render.yaml` menyalakan `autoDeploy`: setiap `git push origin main` membangun ulang. Migrasi jalan otomatis saat start.
- Cadangan: Render **Disks → Snapshots** (otomatis harian untuk disk **[cek]**), ditambah unduh `/data/database.sqlite` lewat Shell/SCP bila perlu.
- Log: tab Logs. Restart: Manual Deploy → Restart.

## Perhatian
- Migrasi terbaru **menghapus kolom nomor registrasi SKK** dan mencabut verifikasi SKK yang belum berbarcode. Di database baru di Render tidak ada data lama, jadi tidak ada yang hilang.
- Jangan ubah `DATA_DIR`/mount disk setelah ada data.
- Jangan pakai paket Free untuk data nyata.
- Bila Railway pulih dan Anda ingin kembali, `deploy/PANDUAN-RAILWAY.md` tetap berlaku.
