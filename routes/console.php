<?php

use App\Models\Certification;
use App\Models\JobPosting;
use App\Models\User;
use App\Notifications\SkkBarcodeNeeded;
use App\Notifications\SkkExpiring;
use App\Services\HiringDecision;
use App\Support\Package;
use App\Support\PaidListing;
use App\Support\PhpPatch;
use App\Support\SavedSearchAlerts;
use App\Support\TenderClosing;
use App\Support\TenderDigest;
use App\Support\Testimonials;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

Artisan::command('kabelota:make-admin {email}', function (string $email) {
    $user = User::where('email', $email)->first();

    if (! $user) {
        $this->error("Akun {$email} tidak ditemukan. Minta orangnya daftar dulu.");

        return 1;
    }

    $user->forceFill(['role' => 'admin', 'email_verified_at' => $user->email_verified_at ?? now()])->save();
    $this->info("{$email} sekarang admin. Panel: ".url('/admin'));
})->purpose('Jadikan akun yang sudah terdaftar sebagai admin (untuk anggota QA)');

/*
 * Move the existing admin account to a new email (ProductionSeeder never touches an admin that already exists).
 * Without --password a random 16-character password is generated and printed once. It is never logged.
 * The email is trimmed and lowercased, and "already used" ignores case.
 */
Artisan::command('kabelota:admin-email {email} {--password=} {--user=}', function (string $email) {
    $email = mb_strtolower(trim($email));
    if (Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:120']])->fails()) {
        $this->error("{$email} bukan alamat email yang valid.");

        return 1;
    }

    $admins = User::where('role', 'admin')->when($this->option('user'), fn ($q, $id) => $q->whereKey($id))->get();
    if ($admins->isEmpty()) {
        $this->error($this->option('user') ? 'Akun admin dengan ID '.$this->option('user').' tidak ditemukan.' : 'Belum ada akun admin.');

        return 1;
    }
    if ($admins->count() > 1) {
        $this->error('Ada '.$admins->count().' akun admin. Pilih salah satu dengan --user=ID:');
        $admins->each(fn (User $u) => $this->line("  {$u->id}  {$u->email}"));

        return 1;
    }
    $admin = $admins->first();

    if (User::whereRaw('lower(email) = ?', [$email])->whereKeyNot($admin->id)->exists()) {
        $this->error("{$email} sudah dipakai akun lain.");

        return 1;
    }

    $given = $this->option('password');
    if (filled($given) && strlen($given) < 12) {
        $this->error('Sandi minimal 12 karakter.');

        return 1;
    }
    $password = filled($given) ? $given : Str::password(16);

    $old = $admin->email;
    $admin->forceFill(['email' => $email, 'email_verified_at' => now(), 'password' => $password, 'remember_token' => Str::random(60)])->save();

    $this->info("Akun admin dipindah: {$old} -> {$email} (email terverifikasi). Masuk di ".url('/admin/login'));
    if (blank($given)) {
        $this->warn('Sandi baru, ditampilkan sekali. Simpan di pengelola sandi:');
        $this->line('  '.$password);
    } else {
        $this->info('Sandi diganti dengan nilai --password.');
    }

    return 0;
})->purpose('Pindahkan akun admin ke email baru dan atur sandi kuat');

Artisan::command('kabelota:close-expired', function () {
    $closed = JobPosting::where('status', 'aktif')->whereDate('closes_at', '<', today())->update(['status' => 'ditutup']);
    $tenders = TenderClosing::expireDue();
    $this->info("{$closed} lowongan dan {$tenders} tender ditutup karena masa tayang habis.");
})->purpose('Tutup lowongan dan Tender Proyek yang masa tayangnya sudah habis');

Artisan::command('kabelota:saved-search-alerts', function () {
    $sent = SavedSearchAlerts::run();
    $this->info(Package::has('saved_searches') ? "{$sent} email pencarian tersimpan terkirim." : 'Pencarian tersimpan tidak aktif di paket ini.');
})->purpose('Kirim email harian talenta baru untuk Pencarian Tersimpan perusahaan');

Artisan::command('kabelota:tender-digest', function () {
    $sent = TenderDigest::sendDue();
    $this->info("{$sent} ringkasan pelamar tender terkirim.");
})->purpose('Kirim ringkasan pelamar baru Tender Proyek, paling banyak satu email per tender per 6 jam');

Artisan::command('kabelota:job-offers', function (HiringDecision $hiring) {
    $reminded = $hiring->remindDue();
    $expired = $hiring->expireDue();
    $this->info("{$reminded} pengingat terkirim, {$expired} tawaran kerja kedaluwarsa.");
})->purpose('Ingatkan talenta dan tutup tawaran kerja yang lewat 7 hari');

Artisan::command('kabelota:remind-skk', function () {
    // SKK validity reminders are part of profile_completeness; the schedule keeps running, it just does nothing.
    if (! Package::has('profile_completeness')) {
        $this->info('Pengingat SKK tidak termasuk paket '.Package::label().', dilewati.');

        return 0;
    }

    $due = Certification::query()
        ->whereNull('reminded_at')
        ->whereBetween('expires_at', [today(), today()->addDays(30)])
        ->with('talent.user')
        ->get();

    foreach ($due as $certification) {
        $certification->talent?->user?->notify(new SkkExpiring($certification));
        $certification->update(['reminded_at' => now()]);
    }

    // With admin verification: SKKs without a barcode/QR image cannot be verified, so ask for it (at most every 14 days).
    $missing = Package::has('skk_verification')
        ? Certification::query()->whereNull('barcode_path')
            ->where(fn ($q) => $q->whereNull('barcode_reminded_at')->orWhere('barcode_reminded_at', '<', now()->subDays(14)))
            ->with('talent.user')->get()
        : collect();
    foreach ($missing as $certification) {
        $certification->talent?->user?->notify(new SkkBarcodeNeeded($certification));
        $certification->update(['barcode_reminded_at' => now()]);
    }

    $this->info("{$due->count()} pengingat SKK dikirim, {$missing->count()} pengingat barcode SKK.");
})->purpose('Email talenta yang SKK-nya habis dalam 30 hari atau belum punya barcode');

Artisan::command('kabelota:profile-listings', function () {
    // Runs even with sales switched off: listings bought earlier still get their reminder and end notice.
    if (! Package::has('paid_listing')) {
        $this->info('Tayang profil tidak termasuk paket '.Package::label().', dilewati.');

        return 0;
    }

    $reminded = PaidListing::remindDue();
    $ended = PaidListing::expireDue();
    $this->info("{$reminded} pengingat tayang terkirim, {$ended} tayang profil selesai.");
})->purpose('Ingatkan talenta di hari ke-12 tayang profil dan beri tahu saat masa tayang selesai');

Schedule::command('kabelota:close-expired')->dailyAt('00:10');
Schedule::command('kabelota:job-offers')->dailyAt('07:30');
Schedule::command('kabelota:tender-digest')->hourly();
Schedule::command('kabelota:profile-listings')->hourly();
Schedule::command('kabelota:remind-skk')->dailyAt('08:00');
Schedule::command('kabelota:saved-search-alerts')->dailyAt('07:00');

// Database dump + uploaded files, kept on the 'backups' disk (see config/backup.php).
Schedule::command('backup:clean')->dailyAt('01:00');
Schedule::command('backup:run')->dailyAt('01:30');
Schedule::command('backup:monitor')->dailyAt('09:00');

Artisan::command('kabelota:seed-if-empty', function () {
    if (User::exists()) {
        $this->info('Database sudah berisi data, seeding dilewati.');

        return 0;
    }

    $this->call('db:seed', ['--force' => true]);
})->purpose('Isi database hanya saat pertama kali deploy (masih kosong)');

Artisan::command('kabelota:preflight', function () {
    $checks = [];
    $add = function (string $level, string $item, string $fix = '') use (&$checks) {
        $checks[] = [$level, $item, $fix];
    };
    $placeholder = fn (?string $v, array $bad) => blank($v) || Str::contains((string) $v, $bad);

    $php = PhpPatch::status();
    $php['ok'] ? $add('ok', $php['message']) : $add(app()->isProduction() ? 'fail' : 'warn', $php['message'], 'Perbarui PHP (image Docker: bangun ulang tanpa cache; Hostinger: pilih PHP 8.3 terbaru di hPanel; lokal: update lewat Herd)');

    app()->isProduction() ? $add('ok', 'APP_ENV=production') : $add('fail', 'APP_ENV='.app()->environment(), 'Set APP_ENV=production');
    config('app.debug') ? $add('fail', 'APP_DEBUG menyala', 'Set APP_DEBUG=false') : $add('ok', 'APP_DEBUG=false');
    filled(config('app.key')) ? $add('ok', 'APP_KEY terisi') : $add('fail', 'APP_KEY kosong', 'php artisan key:generate --show');
    str_starts_with((string) config('app.url'), 'https://') ? $add('ok', 'APP_URL memakai https') : $add('fail', 'APP_URL bukan https: '.config('app.url'), 'Isi domain asli, mis. https://kabelota.id');
    // Filament's JS/CSS is gitignored and published by a Composer script, which cannot run where proc_open is disabled
    // (Hostinger). Without it the admin panel loads but its modals do nothing, e.g. "Aktifkan" on the 2FA set-up page.
    $missingAssets = array_filter(['js/filament/filament/app.js', 'js/filament/actions/actions.js', 'js/filament/schemas/schemas.js', 'css/filament/filament/app.css'], fn (string $p) => ! is_file(public_path($p)));
    $missingAssets ? $add('fail', 'Aset panel admin (Filament) belum dipasang: '.implode(', ', $missingAssets), 'php artisan filament:assets') : $add('ok', 'Aset panel admin terpasang');
    is_file(public_path('build/manifest.json')) ? $add('ok', 'Aset situs (public/build) ada') : $add('fail', 'public/build/manifest.json tidak ada', 'npm run build di laptop, lalu unggah public/build');
    $package = trim((string) config('kabelota.package'));
    match (true) {
        ! Package::valid() && $package === '' => $add('fail', 'KABELOTA_PACKAGE kosong, semua fitur paket mati (dianggap basic)', 'Isi basic, standard, atau pro sesuai kontrak'),
        ! Package::valid() => $add('fail', "KABELOTA_PACKAGE tidak dikenal: $package (dianggap basic)", 'Isi basic, standard, atau pro sesuai kontrak'),
        ! config('kabelota.package_set', true) => $add(app()->isProduction() ? 'fail' : 'warn', 'KABELOTA_PACKAGE belum diisi, memakai bawaan '.Package::label(), 'Isi basic, standard, atau pro sesuai kontrak'),
        default => $add('ok', 'Paket: '.Package::label()),
    };
    $addons = Package::enabledAddons();
    $add('ok', $addons ? 'Add-on aktif: '.implode(', ', $addons) : 'Add-on: tidak ada');
    if ($unknown = Package::unknownAddons()) {
        $add('warn', 'KABELOTA_ADDONS berisi kunci tidak dikenal: '.implode(', ', $unknown), 'Pakai '.implode(', ', Package::addonKeys()).' atau *');
    }
    config('kabelota.quick_login') ? $add('fail', 'Masuk cepat (HRD/Talenta tanpa akun) menyala', 'Set KABELOTA_QUICK_LOGIN=false') : $add('ok', 'Masuk cepat mati');
    config('session.secure') ? $add('ok', 'Cookie sesi hanya lewat https') : $add('warn', 'SESSION_SECURE_COOKIE belum true');
    config('queue.default') === 'sync' ? $add('warn', 'QUEUE_CONNECTION=sync, email memperlambat halaman') : $add('ok', 'Queue: '.config('queue.default'));

    $mailer = config('mail.default');
    in_array($mailer, ['log', 'array'], true) ? $add('fail', "MAIL_MAILER=$mailer (email tidak terkirim)", 'Pakai brevo atau smtp') : $add('ok', "Mailer: $mailer");
    if ($mailer === 'brevo' && blank(config('services.brevo.key'))) {
        $add('fail', 'BREVO_API_KEY kosong');
    }
    $placeholder(config('mail.from.address'), ['example.com', '.test', 'hello@']) ? $add('fail', 'MAIL_FROM_ADDRESS belum diisi alamat asli') : $add('ok', 'Pengirim email: '.config('mail.from.address'));
    config('kabelota.ops_email') === 'admin@kabelota.id' ? $add('warn', 'KABELOTA_OPS_EMAIL masih alamat placeholder lama', 'Kosongkan (bawaan kabelotaprojects@gmail.com) atau isi email yang dibaca admin') : $add('ok', 'Alert ke '.config('kabelota.ops_email'));

    $placeholder(config('kabelota.bank.holder'), ['placeholder']) || str_contains((string) config('kabelota.bank.number'), '0000000')
        ? $add('fail', 'Rekening pembayaran masih placeholder', 'Isi KABELOTA_BANK_NAME/NUMBER/HOLDER')
        : $add('ok', 'Rekening: '.config('kabelota.bank.name'));
    str_contains((string) config('kabelota.contact.whatsapp'), '0000-0000') ? $add('fail', 'WhatsApp kontak masih placeholder', 'Isi KABELOTA_CONTACT_WHATSAPP') : $add('ok', 'WhatsApp kontak terisi');

    foreach (['privacy', 'terms'] as $page) {
        $found = preg_match_all('/\[[^\]]{3,60}\]/', file_get_contents(resource_path("views/legal/$page.blade.php")));
        $found ? $add('fail', "Halaman legal $page masih punya $found isian [kurung siku]", 'Lengkapi bersama klien + ahli hukum') : $add('ok', "Halaman legal $page lengkap");
    }
    str_contains(file_get_contents(resource_path('views/components/legal-page.blade.php')), 'draft-note')
        ? $add('fail', 'Banner "Draf" masih tampil di halaman legal', 'Hapus div.draft-note di components/legal-page.blade.php setelah ditinjau ahli hukum')
        : $add('ok', 'Halaman legal tanpa banner draf');
    str_contains(file_get_contents(resource_path('views/about.blade.php')), 'draft-note')
        ? $add('warn', 'Narasi Tentang Kami masih ditandai draf', 'Konfirmasi ke HMTS, lalu hapus p.draft-note di about.blade.php')
        : $add('ok', 'Narasi Tentang Kami final');
    str_contains((string) config('kabelota.photos.hero.src'), 'hero-jakarta') ? $add('warn', 'Foto hero masih foto stok', 'Ganti di config/kabelota.php > photos') : $add('ok', 'Foto hero sudah diganti');

    is_link(public_path('storage')) ? $add('ok', 'storage:link ada') : $add('fail', 'public/storage belum ada', 'php artisan storage:link');
    config('backup.backup.destination.disks') === ['backups']
        ? $add('warn', 'Backup hanya di server yang sama', 'Arahkan BACKUP_DISK ke S3/R2 atau unduh rutin')
        : $add('ok', 'Backup ke: '.implode(', ', config('backup.backup.destination.disks')));

    $admins = User::where('role', 'admin')->get();
    $admins->isEmpty() ? $add('fail', 'Belum ada akun admin', 'php artisan db:seed --force (ProductionSeeder)') : $add('ok', $admins->count().' akun admin');
    $noMfa = $admins->whereNull('app_authentication_secret')->count();
    $noMfa ? $add('warn', "$noMfa admin belum memasang 2FA", 'Akan diminta saat login pertama') : $add('ok', 'Semua admin memakai 2FA');

    $icons = ['ok' => '<info>OK  </info>', 'warn' => '<comment>CEK </comment>', 'fail' => '<error>GAGAL</error>'];
    foreach ($checks as [$level, $item, $fix]) {
        $this->line($icons[$level].' '.$item.($fix ? "  → $fix" : ''));
    }

    $fails = collect($checks)->where(0, 'fail')->count();
    $this->newLine();
    $fails ? $this->error("$fails hal harus dibereskan sebelum launch.") : $this->info('Siap launch. Periksa juga baris CEK di atas.');

    return $fails ? 1 : 0;
})->purpose('Cek setelan sebelum launch produksi');

Artisan::command('kabelota:seed-testimoni', function () {
    $made = Testimonials::seedSamples();
    $this->info("{$made} testimoni contoh dibuat. Ganti dengan testimoni asli di /admin/testimoni.");
})->purpose('Buat 6 testimoni contoh berlabel Contoh (aman diulang, tidak menimpa yang sudah ada)');
