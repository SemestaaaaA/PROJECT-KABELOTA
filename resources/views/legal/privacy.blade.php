<x-legal-page title="Kebijakan Privasi" updated="[tanggal berlaku]">
<p>Kabelota dikelola oleh [nama badan usaha pengelola] ("kami"). Kebijakan ini menjelaskan data apa yang kami kumpulkan, untuk apa, siapa yang bisa melihatnya, dan hak Anda atas data tersebut, sesuai Undang-Undang Nomor 27 Tahun 2022 tentang Pelindungan Data Pribadi.</p>

<h2>Data yang kami kumpulkan</h2>
<ul>
    <li><b>Akun:</b> nama, email, kata sandi (disimpan dalam bentuk terenkripsi satu arah), dan peran akun.</li>
    @feature('skk_verification')
    <li><b>Profil talenta:</b> status alumni atau mahasiswa, konsentrasi, IPK, tahun lulus atau semester, domisili, keanggotaan HMTS, keahlian, riwayat pekerjaan, satu SKK (jabatan kerja, jenjang, nomor registrasi, masa berlaku, dan gambar barcode bila diunggah), tautan LinkedIn atau portofolio bila diisi, foto, nomor HP, serta dokumen CV dan transkrip.</li>
    <li><b>Nomor registrasi SKK:</b> dikumpulkan hanya agar admin Kabelota bisa mengeceknya di situs LPJK. Nomor ini disimpan terenkripsi, hanya dilihat admin dan Anda sendiri (termasuk di unduhan data Anda), dan tidak dibagikan ke perusahaan. Kami tidak meminta scan sertifikat SKK.</li>
    <li><b>Gambar barcode SKK (opsional):</b> disimpan terenkripsi di penyimpanan privat dan tetap ada setelah verifikasi, sampai Anda menggantinya, menghapusnya, atau menghapus akun. Barcode atau QR ini dapat memuat nomor registrasi SKK. Selain admin dan Anda sendiri, perusahaan yang sudah masuk dapat melihatnya sebagai bukti hanya dalam dua keadaan: di profil Anda setelah SKK diverifikasi admin, dan di daftar pelamar saat Anda melamar lowongan atau posisi tender perusahaan itu.</li>
    @else
    <li><b>Profil talenta:</b> status alumni atau mahasiswa, konsentrasi, IPK, tahun lulus atau semester, domisili, keanggotaan HMTS, keahlian, riwayat pekerjaan, satu SKK (jabatan kerja, jenjang, dan masa berlaku), tautan LinkedIn atau portofolio bila diisi, foto, nomor HP, serta dokumen CV dan transkrip. Kami tidak mengumpulkan scan SKK maupun nomor registrasi SKK.</li>
    @endfeature
    <li><b>Profil perusahaan:</b> nama, NIB, dokumen legalitas, penanggung jawab rekrutmen, nomor HP, logo.</li>
    <li><b>Aktivitas:</b> tawaran rekrut, lamaran, pesan kontak, dan bukti transfer pembayaran lowongan.</li>
    <li><b>Teknis:</b> alamat IP dan data sesi yang diperlukan agar layanan berjalan aman.</li>
</ul>

<h2>Untuk apa data dipakai</h2>
<ul>
    <li>Menampilkan profil talenta kepada perusahaan yang mencari tenaga ahli.</li>
    <li>Menghubungkan talenta dan perusahaan lewat tawaran rekrut dan lamaran.</li>
    <li>Memverifikasi legalitas perusahaan dan pembayaran lowongan.</li>
    @feature('skk_verification')<li>Memverifikasi SKK talenta dengan mencocokkan nomor registrasinya di situs LPJK.</li>@endfeature
    <li>Mengirim email terkait akun, tawaran, dan lamaran.</li>
    <li>Menyusun statistik agregat yang tidak mengidentifikasi orang per orang.</li>
</ul>
<p>Dasar pemrosesannya adalah persetujuan yang Anda berikan saat mendaftar dan membuat profil, serta pelaksanaan layanan yang Anda minta.</p>

<h2>Siapa yang bisa melihat data Anda</h2>
<ul>
    <li><b>Publik:</b> nama, jabatan, konsentrasi, jenjang SKK, @feature('skk_verification') status verifikasi SKK (tanpa nomor registrasi), @endfeature pengalaman, domisili, keahlian, dan riwayat pekerjaan talenta.</li>
    <li><b>Perusahaan terverifikasi:</b> CV dan transkrip.</li>
    <li><b>Perusahaan yang sudah masuk:</b> tautan LinkedIn dan portofolio bila talenta mengisinya.</li>
    <li><b>Hanya perusahaan yang tawarannya Anda terima, atau yang menerima lamaran Anda:</b> nomor HP dan email.</li>
    <li><b>Admin Kabelota:</b> data yang diperlukan untuk verifikasi dan penanganan masalah.</li>
</ul>
<p><b>Pendataan alumni HMTS (opsional):</b> bila alumni mencentang izin di profilnya, nama, tahun lulus, konsentrasi, serta status dan jabatan HMTS dapat dibagikan ke pendataan alumni Himpunan Mahasiswa Teknik Sipil. Email, nomor HP, dan dokumen tidak ikut. Izin ini terpisah dari persetujuan utama, bisa dicabut kapan saja, dan tidak memengaruhi layanan lain.</p>
<p>Kami tidak menjual data pribadi. Dokumen disimpan di penyimpanan privat yang tidak bisa diakses langsung dari internet.</p>

<h2>Berapa lama data disimpan</h2>
<p>Data disimpan selama akun Anda aktif. Setelah akun dihapus, data pribadi dihapus dalam [jangka waktu], kecuali yang wajib disimpan lebih lama menurut peraturan, misalnya catatan transaksi pembayaran.</p>

<h2>Hak Anda</h2>
<ul>
    <li>Melihat dan memperbarui data lewat halaman profil.</li>
    <li>Meminta salinan data Anda.</li>
    <li>Menarik persetujuan dan meminta penghapusan akun beserta datanya.</li>
    <li>Mengajukan keberatan atas pemrosesan data.</li>
</ul>
<p>Salinan data dan penghapusan akun bisa Anda lakukan sendiri di <a class="textlink" href="{{ route('account') }}">Pengaturan akun</a> setelah masuk. Permintaan lain bisa diajukan lewat <a class="textlink" href="{{ route('contact') }}">halaman Kontak</a> dengan topik "Hapus data saya", atau ke [email petugas pelindungan data]. Kami menanggapi paling lambat [jangka waktu] hari kerja.</p>

<h2>Keamanan dan kebocoran data</h2>
<p>Kami memakai koneksi terenkripsi, pembatasan akses berdasarkan peran, dan penyimpanan dokumen privat. Kalau terjadi kegagalan pelindungan data, kami memberi tahu Anda dan otoritas terkait sesuai ketentuan UU PDP.</p>

<h2>Perubahan kebijakan</h2>
<p>Perubahan penting akan kami umumkan di situs ini dan lewat email sebelum berlaku.</p>
</x-legal-page>
