# Deploy Kabelota: Railway (hari ini) dan Hostinger (besok)

Disusun 20 Okt 2026. Semua langkah dijalankan oleh Anda. Saya tidak push, tidak mengubah Railway, dan tidak menyentuh akun Hostinger. Bagian yang belum bisa saya pastikan ditandai **[cek]**.

## 0. Sebelum apa pun (sekali, 10 menit)

1. **Tunggu agen "add-on + Bandingkan" selesai dan ter-merge** (sedang berjalan). Jangan push sebelum itu.
2. Di folder `app`:
   ```bash
   git status --short        # tidak boleh ada file penting yang belum di-commit
   php artisan test --compact
   npm run build
   ```
   `resources/views/testimonial-form.blade.php` punya 1 baris perubahan Anda yang belum di-commit. Commit atau buang dulu, supaya yang di server sama dengan yang Anda uji.
3. Cadangkan data Railway QA bila ada isian yang ingin disimpan (lihat 1.2).
4. Pastikan `.env` lokal tidak ikut di-commit (`git check-ignore .env` harus mencetak `.env`).

## 1. Railway hari ini (service QA/demo yang sudah ada)

Kode di server masih versi 15 Okt; `main` lokal ~90 commit di depan `origin`. Migrasi baru jalan otomatis saat start (`deploy/railway/start.sh` menjalankan `migrate --force`).

### 1.1 Variabel baru (Railway → service → Variables → Raw Editor)

Tambahkan bila belum ada (nilai contoh; sesuaikan):

| Variabel | Nilai | Catatan |
|---|---|---|
| `KABELOTA_PACKAGE` | `pro` (demo) atau sesuai kontrak | wajib; kosong = basic |
| `KABELOTA_ADDONS` | kosong (default) | isi daftar add-on hanya bila klien membelinya |
| `KABELOTA_CONTACT_EMAIL` | `kabelota.treasure@gmail.com` | tampil di Kontak dan footer |
| `KABELOTA_SOCIAL_TIKTOK` `_YOUTUBE` `_LINKEDIN` `_FACEBOOK` `_X` | URL `https://...` | opsional; ikon baru tampil bila diisi |
| `KABELOTA_HMTS_EXPORT_CONTACTS` | `true` (bawaan) | email dan telepon boleh ikut ekspor alumni HMTS, hanya yang setuju dan bila admin mencentang saat ekspor; `false` mematikan |
| `KABELOTA_BANK_NAME` `_NUMBER` `_HOLDER` | `Bank Sulteng` `0010201265690` `HMTS FT UNTAD` | rekening transfer (bawaan sama; tampil ke pembayar) |
| `MAIL_FROM_ADDRESS` | `kabelota.treasure@gmail.com` | **wajib sudah diverifikasi di Brevo**: Senders → Add a sender, lalu buka kotak masuk Gmail itu dan klik tautan verifikasinya. Tanpa itu email tidak terkirim. Lihat 1.4 |

Jangan ubah: `APP_KEY`, `KABELOTA_ADMIN_PASSWORD`, `BREVO_API_KEY`. Untuk demo di depan klien biarkan `KABELOTA_QUICK_LOGIN` sesuai kebutuhan, tetapi **wajib `false` saat launch**.

### 1.2 Cadangan cepat sebelum deploy (opsional, QA)

```bash
railway link            # pilih project + service
railway ssh
cp /data/database.sqlite /data/database.sqlite.bak-$(date +%Y%m%d)
exit
```

### 1.3 Kirim kode

Pilih satu:

- **Jika service tersambung ke GitHub** (cek Settings → Source): `git push origin main`, Railway membangun sendiri (3–6 menit). Catatan memori: sebelumnya auto-deploy **belum tersambung**; bila Source kosong, sambungkan repo `PROJECT-KABELOTA` branch `main`, atau pakai opsi di bawah.
- **Tanpa GitHub:** `railway up` dari folder `app` (mengunggah folder kerja; pastikan bersih dari file yang tidak ingin dikirim, `.gitignore` dihormati).

Pantau: Deployments → View logs sampai **Active**. Healthcheck `/up`.

### 1.4 Setelah Active (cek 10 menit)

```bash
railway ssh
php artisan migrate:status | grep -c Pending      # harus 0
php artisan kabelota:preflight                    # semua OK
php artisan queue:restart
```

Lalu uji di domain `*.up.railway.app`:
1. Beranda dan `/testimoni` terbuka tanpa login; `/tender` sebagai tamu hanya 3 kartu terbatas.
2. Daftar akun uji baru, email verifikasi masuk (Brevo). Bila gagal: `MAIL_FROM_ADDRESS` harus sender terverifikasi. Memakai `kabelota.treasure@gmail.com` berarti sender itu harus ditambahkan dan diverifikasi di Brevo (Senders → Add a sender), dan kotak masuk Gmail itu harus bisa dibuka untuk klik tautan verifikasi.
3. Masuk admin `/admin/login` (2FA), buka **Testimoni** (ada 6 kartu contoh: sunting atau hapus; perintah `php artisan kabelota:seed-testimoni` menciptakannya lagi bila perlu; tidak otomatis ada di server baru), **Harga lowongan** (saklar Tayang berbayar default OFF), **Talenta → Ekspor alumni HMTS**.
4. Profil talenta: lencana cincin, kotak persetujuan HMTS opsional, unggah foto.

### 1.5 Rollback

Deployments → deployment sebelumnya → **Redeploy/Rollback**. Skema database hanya bertambah (migrasi tambahan), kode lama tetap berjalan; bila perlu pulihkan `database.sqlite.bak-*` dari 1.2.

### 1.6 Perhatian

- Serverless menidurkan service: jadwal (`schedule:work`) dan antrean tidak jalan saat tidur. Untuk demo di depan klien matikan Serverless atau buka situs 1 menit sebelumnya.
- 11 job gagal lama ada di tabel lokal saya, bukan di Railway; abaikan.
- Lencana, footer, testimoni memakai aset di `public/build`; dibuat otomatis oleh Dockerfile.

## 2. Hostinger besok (paket Unlimited, domain `kabelota.tech`)

**Penting:** paket Unlimited adalah **shared hosting (hPanel)**, bukan VPS. Tidak ada root, Docker, atau proses yang jalan terus. Kabelota tetap bisa jalan di sini, dengan tiga penyesuaian: (a) antrean dan penjadwal lewat **cron tiap menit** (email terkirim dengan jeda sampai 1 menit), (b) tidak ada `frankenphp`/`start.sh`, (c) aset front-end dibangun di laptop. **[cek]** Hal-hal berikut harus Anda konfirmasi di hPanel karena tidak bisa saya verifikasi dari sini: SSH tersedia di paket Anda (Advanced → SSH Access), PHP **8.3 atau lebih** tersedia (proyek butuh `^8.3`; sumber pihak ketiga menyebut pilihan sampai 8.3), cron minimum per 1 menit, dan batas proses/memori. Bila SSH tidak ada, pakai jalur "unggah ZIP" di 2.4. Bila ternyata batasannya terlalu ketat, opsi cadangan adalah VPS Hostinger memakai Dockerfile yang sama dengan Railway.

Akun: masuk hPanel dengan `kabelota.treasure@gmail.com`. Domain `kabelota.tech` (gratis 1 tahun) harus diklaim lewat hPanel (Domains → Claim free domain) sebelum dipakai. Mailbox gratis: Emails → buat mis. `halo@kabelota.tech`.

### 2.1 Persiapan di hPanel (±20 menit)

1. **Websites → Add website → Empty PHP/HTML** untuk `kabelota.tech`.
2. **Advanced → PHP Configuration:** versi **8.3**; aktifkan ekstensi: `gd`, `intl`, `zip`, `bcmath`, `exif`, `mbstring`, `fileinfo`, `pdo_mysql`, `opcache`; `upload_max_filesize=8M`, `post_max_size=20M`, `memory_limit=256M`.
3. **Databases → Management:** buat database MySQL; catat nama, user, sandi. Host biasanya `localhost`.
4. **Advanced → SSH Access:** aktifkan, catat host, port, user; tambahkan kunci publik Mac Anda (`cat ~/.ssh/id_ed25519.pub`).
5. **SSL:** pasang SSL gratis, aktifkan **Force HTTPS**.

### 2.2 Siapkan paket dari laptop (di folder `app`)

```bash
git status --short                      # bersih
php artisan test --compact
npm ci && npm run build                 # membuat public/build (tidak ada di git)
composer install --no-dev --optimize-autoloader   # opsional, hanya untuk jalur ZIP
```

### 2.3 Jalur SSH (disarankan)

```bash
ssh -p <port> <user>@<host>
cd ~/domains/kabelota.tech
git clone https://github.com/SemestaaaaA/PROJECT-KABELOTA.git kabelota   # repo privat: pakai deploy key atau token
cd kabelota
composer install --no-dev --optimize-autoloader
```

Jika `composer` tidak ada: unduh `composer.phar` ke folder itu dan pakai `php composer.phar install ...`.

Arahkan situs ke `public/` (aplikasi tetap di luar `public_html`):

```bash
cd ~/domains/kabelota.tech
mv public_html public_html.bak
ln -s ~/domains/kabelota.tech/kabelota/public public_html
```

Jika hPanel menolak symlink atau domain tidak melayani isinya, ganti dengan: salin isi `kabelota/public/*` ke `public_html/` dan ubah dua jalur di `public_html/index.php` (`__DIR__.'/../vendor/autoload.php'` dan `.../bootstrap/app.php`) menjadi `__DIR__.'/../kabelota/...'`.

Unggah aset hasil build (tidak ada di git), dari laptop:

```bash
rsync -av -e "ssh -p <port>" public/build/ <user>@<host>:~/domains/kabelota.tech/kabelota/public/build/
```

### 2.4 Jalur ZIP (tanpa SSH)

Buat arsip dari folder `app` **termasuk** `vendor/` (hasil `composer install --no-dev` di 2.2) dan `public/build/`, **tanpa** `.env`, `node_modules`, `storage/logs`. Unggah lewat File Manager ke `~/domains/kabelota.tech/kabelota/`, ekstrak, lalu arahkan docroot seperti di 2.3. Perintah `artisan` di bawah dijalankan lewat terminal hPanel (bila ada) atau, bila tidak ada, lewat satu rute sementara yang Anda hapus sesudahnya (hindari bila bisa; lebih baik pastikan SSH ada).

### 2.5 `.env` produksi

Buat `~/domains/kabelota.tech/kabelota/.env` (jangan commit, jangan tempel ke chat):

```
APP_NAME=Kabelota
APP_ENV=production
APP_KEY=                      # php artisan key:generate --show (di laptop), tempel hasilnya
APP_DEBUG=false
APP_URL=https://kabelota.tech   # WAJIB persis domain yang dibuka pengunjung (lihat catatan di bawah)
APP_LOCALE=id
LOG_CHANNEL=single
LOG_LEVEL=warning
DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=...
DB_USERNAME=...
DB_PASSWORD=...
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local
KABELOTA_PACKAGE=pro          # sesuai kontrak
KABELOTA_DEMO=false
KABELOTA_QUICK_LOGIN=false
KABELOTA_ADMIN_EMAIL=kabelotaprojects@gmail.com
KABELOTA_ADMIN_PASSWORD=...   # min 12 karakter, acak; nilai contoh dari templat ditolak seeder
KABELOTA_OPS_EMAIL=kabelotaprojects@gmail.com
KABELOTA_CONTACT_EMAIL=kabelota.treasure@gmail.com
BACKUP_DISK=backups
```

> **Catatan keamanan `APP_URL` (sejak pentest ronde 2, K-13):** semua link (halaman, email, reset sandi) dibangun dari `APP_URL`, dan di produksi aplikasi hanya melayani host `APP_URL`. Host lain dijawab 400. Jadi kalau situs juga dibuka lewat `www.kabelota.tech`, buat pengalihan 301 dari `www` ke `kabelota.tech` di hPanel (Domains → Redirects). Jangan biarkan dua host melayani aplikasi. Setelah mengganti domain, ubah `APP_URL` lalu jalankan `php artisan config:cache`.

Email, pilih satu:
- **Brevo API** (aman dari batas SMTP): `MAIL_MAILER=brevo`, `BREVO_API_KEY=...`, `MAIL_FROM_ADDRESS=` sender terverifikasi.
- **Mailbox Hostinger** (mis. `halo@kabelota.tech`): `MAIL_MAILER=smtp`, `MAIL_HOST=smtp.hostinger.com`, `MAIL_PORT=465`, `MAIL_SCHEME=smtps`, `MAIL_USERNAME` dan `MAIL_FROM_ADDRESS` = alamat mailbox, `MAIL_PASSWORD`. **[cek]** host dan port di hPanel → Emails → Connect apps & devices. SPF/DKIM untuk `kabelota.tech` diatur Hostinger otomatis bila DNS-nya di Hostinger.

Opsional: `KABELOTA_SOCIAL_*`, `KABELOTA_HMTS_EXPORT_CONTACTS=false` (mematikan kontak di ekspor alumni).

### 2.6 Inisialisasi (sekali)

```bash
cd ~/domains/kabelota.tech/kabelota
chmod -R u+rwX storage bootstrap/cache
php artisan storage:link --force
php artisan migrate --force
php artisan kabelota:seed-if-empty      # membuat akun admin saja
php artisan filament:assets
php artisan optimize
php artisan kabelota:preflight          # semua OK
```

Pastikan `php` di SSH adalah 8.3+ (`php -v`); bila tidak, pakai binary dari PHP selector hPanel **[cek path]**, mis. `/opt/alt/php83/usr/bin/php`.

### 2.7 Cron (hPanel → Advanced → Cron Jobs), tiap menit

Ganti `PHP` dengan path binary yang benar dari 2.6:

```
* * * * * cd /home/<user>/domains/kabelota.tech/kabelota && PHP artisan schedule:run >> /dev/null 2>&1
* * * * * cd /home/<user>/domains/kabelota.tech/kabelota && PHP artisan queue:work --stop-when-empty --max-time=50 --tries=3 >> /dev/null 2>&1
```

Cek 2 menit kemudian: daftar akun uji, email harus masuk dalam ±1 menit.

### 2.8 Uji sesudah live

Sama seperti 1.4 (nomor 1–4), ditambah: `https://kabelota.tech` redirect HTTPS; `/admin/login` dengan 2FA; `/up` membalas 200; unggah foto profil lalu muat ulang (tes `storage:link`); Google sitemap `/sitemap.xml`.

### 2.9 Cadangan dan pembaruan

- Hostinger membuat backup harian; tambahkan dump mingguan: `mysqldump -u <user> -p <db> > ~/backup-$(date +%F).sql`.
- Rilis baru: `git pull && composer install --no-dev -o && php artisan migrate --force && php artisan optimize && php artisan queue:restart`, lalu unggah `public/build` baru bila CSS/JS berubah.

### 2.10 Risiko di shared hosting (jujur)

| Risiko | Dampak | Cara kecil mengatasinya |
|---|---|---|
| Antrean tiap menit, bukan seketika | Email verifikasi telat ≤ 1 menit | Dapat diterima; bila tidak, VPS |
| Tidak ada worker permanen | Tidak untuk fitur realtime/chat (add-on chat belum dibangun) | VPS bila chat dibangun |
| Batas proses/memori hosting | PDF besar atau banyak unggahan bersamaan bisa lambat | Pantau; naik ke Business/VPS bila perlu |
| Versi PHP maks 8.3 | Aman (proyek `^8.3`) **asal minimal 8.3.36** (patch PHP2Shell, RCE tanpa login). Cek `php -v` di SSH dan `kabelota:preflight` | Pilih PHP 8.3 di hPanel; bila patch belum tersedia, tunda go-live |
| Docroot dan symlink bergantung kebijakan Hostinger | Perlu pola alternatif di 2.3 | Ada cadangan salin-file |

## 3. Setelah keduanya hidup

- Isi `KABELOTA_SOCIAL_*` bila akunnya sudah ada; ganti 6 testimoni contoh dengan testimoni asli.
- Sambungkan Umami (`UMAMI_*`) bila dipakai.
- Kolom kontak di ekspor alumni HMTS sudah disetujui pemilik (bawaan aktif, per ekspor dipilih admin, hanya yang setuju).
- Catat tanggal perpanjangan Hostinger (paket promo 48 bulan, perpanjangan Rp121.900/bln sesuai penawaran) dan domain.
