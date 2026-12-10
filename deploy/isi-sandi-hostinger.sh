#!/usr/bin/env bash
# Mengisi sandi di .env server Hostinger tanpa menampilkannya di layar atau di chat.
# Jalankan dari laptop: bash deploy/isi-sandi-hostinger.sh
set -euo pipefail

# Alamat server tidak disimpan di repo. Isi sekali di laptop: export KABELOTA_SSH="user@ip-server" (port 65002).
if [ -z "${KABELOTA_SSH:-}" ]; then read -rp "Alamat SSH Hostinger (user@ip, lihat hPanel > SSH Access): " KABELOTA_SSH; fi
SSH=(ssh -i "$HOME/.ssh/hostinger_kabelota" -o IdentitiesOnly=yes -p 65002 "$KABELOTA_SSH")

read -rsp "Sandi database (dari hPanel > Databases): " DBPASS; echo
read -rsp "Sandi baru untuk login admin (minimal 12 karakter): " ADMINPASS; echo
if [ ${#ADMINPASS} -lt 12 ]; then echo "Sandi admin kurang dari 12 karakter. Ulangi."; exit 1; fi
read -rsp "API key Brevo (kosongkan lalu Enter kalau belum punya): " BREVO; echo

# Dikirim lewat stdin (tidak muncul di daftar proses server), lalu PHP menulis baris .env dengan tanda kutip yang aman.
printf '%s\n%s\n%s\n' "$DBPASS" "$ADMINPASS" "$BREVO" | "${SSH[@]}" 'cd ~/domains/kabelota-bridge.com/kabelota && php -r '"'"'
$in = explode("\n", stream_get_contents(STDIN));
$set = ["DB_PASSWORD" => $in[0] ?? "", "KABELOTA_ADMIN_PASSWORD" => $in[1] ?? "", "BREVO_API_KEY" => $in[2] ?? ""];
$env = file_get_contents(".env");
foreach ($set as $k => $v) {
    if ($k === "BREVO_API_KEY" && $v === "") continue;
    $q = "\"" . str_replace(["\\", "\""], ["\\\\", "\\\""], $v) . "\"";
    $env = preg_replace("/^" . $k . "=.*$/m", $k . "=" . addcslashes($q, "\\$"), $env);
}
file_put_contents(".env", $env);
'"'"' && php artisan config:clear >/dev/null && php artisan db:show >/dev/null 2>&1 && echo "BERHASIL: sandi tersimpan dan database tersambung." || echo "Sandi tersimpan, tapi database belum bisa tersambung. Cek lagi sandi database."'
