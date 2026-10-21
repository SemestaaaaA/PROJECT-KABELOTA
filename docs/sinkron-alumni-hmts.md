# Sinkron data alumni ke web HMTS

Dokumen desain. Belum ada kode untuk fase 2.

## Fase 1 (sudah ada): CSV manual
Admin: Talenta > "Ekspor alumni HMTS (CSV)". Hanya alumni yang profilnya tampil. Kolom: Nama, Tahun lulus, Konsentrasi, Status keanggotaan, Jabatan HMTS. Bawaan hanya alumni yang mencentang "Izinkan data ini masuk pendataan alumni HMTS" (`talents.hmts_share_consent`). Tanpa dokumen dan nomor SKK. Email dan telepon boleh ikut (disetujui pemilik; bawaan aktif, `KABELOTA_HMTS_EXPORT_CONTACTS=false` mematikannya). Di jendela ekspor admin mencentang "Sertakan email dan telepon" setiap kali, bawaannya mati, dan hanya talenta yang setuju yang ikut. Ekspor dengan kontak diberi catatan di log aktivitas admin. Setiap ekspor tercatat di log aktivitas admin. Cukup bila pendataan hanya beberapa kali setahun.

## Fase 2 (disarankan): web HMTS menarik (pull)
`GET /api/hmts/alumni?updated_since=<ISO8601>`, baca-saja.
- Token bearer khusus, disimpan hashed, bisa dicabut dan diganti; rate limit; opsional batas IP.
- Isi: ID Kabelota + 5 field (nama, tahun lulus, konsentrasi, status keanggotaan, jabatan HMTS). Tanpa kontak, dokumen, SKK.
- Hanya alumni yang diverifikasi admin dan setuju dibagikan.
- Alumni yang mencabut persetujuan atau menghapus akun muncul sebagai `{"id": ..., "withdrawn": true}` pada panggilan berikutnya (selama `updated_since` mencakupnya), tanpa data lain.
- Bangun: 1 migrasi (tabel token), 1 controller resource, middleware token, tes. Satu konsumen, jadi token statis hashed cukup; Sanctum tidak wajib.

Mengapa pull: Kabelota tidak perlu kredensial atau skema web HMTS; gangguan satu sisi tidak merusak sisi lain; HMTS mengatur jadwal dan pencocokan duplikat.

## Tidak disarankan
- Push otomatis ke DB/API HMTS: butuh kredensial HMTS, rawan data ganda, penghapusan sulit dilacak.
- Berbagi satu database: dua pengendali data di satu skema, tanpa batas akses per kolom.

## Kewajiban penghapusan
Pencabutan persetujuan atau penghapusan akun wajib diikuti penghapusan di sisi HMTS. Tuliskan di kesepakatan pemrosesan data Kabelota-HMTS (batas waktu, mis. 14 hari setelah penanda `withdrawn`). Kebijakan Privasi sudah memuat paragraf pendataan alumni HMTS; sesuaikan bila kesepakatan berubah.

## Pencocokan duplikat
Kunci utama: ID Kabelota (disimpan HMTS pada rekam alumni). Rekam HMTS yang belum punya ID dicocokkan lewat nama + tahun lulus, lalu dikonfirmasi manual bila ada lebih dari satu kandidat atau nama mirip. Setelah cocok, ID Kabelota disimpan dan dipakai seterusnya.

## Pertanyaan untuk HMTS
1. Apakah email/telepon dibutuhkan? Bila ya, dasar hukum dan persetujuan tambahan apa yang HMTS punya?
2. Seberapa sering data perlu diperbarui (tahunan, bulanan, harian)? Menentukan CSV cukup atau perlu endpoint.
3. Siapa pengendali data (HMTS, Kabelota, atau bersama), dan siapa kontak pelindungan data di HMTS?
4. Siapa di HMTS yang memegang token, dan bagaimana rotasinya?
5. Bagaimana HMTS menangani penanda `withdrawn` dan dalam berapa hari?
