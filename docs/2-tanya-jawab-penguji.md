# Contoh Pertanyaan Penguji dan Jawaban

**1. Kenapa pakai Google Authenticator, bukan OTP email/SMS?**
Kode dibuat di HP admin dan tidak dikirim lewat jaringan, jadi tidak bisa dicegat. Tidak butuh pulsa atau layanan pihak ketiga, dan bekerja tanpa sinyal. Sebelumnya kami memakai OTP email, tetapi bergantung pada keamanan email dan layanan kirim.

**2. Bagaimana No KK dilindungi?**
Saat ini: halaman admin hanya bisa dibuka setelah login + kode Authenticator, semua API admin dikunci, percobaan login dibatasi, No KK tersamar di layar, dan output pengguna di-escape untuk mencegah XSS. Rencana: No KK disimpan sebagai hash, nama/alamat/telepon dienkripsi. Data demo ini fiktif, jadi tidak ada data warga asli di sidang.

**3. Apa yang terjadi kalau HP admin hilang?**
Admin memakai kode pemulihan sekali pakai yang diberikan saat daftar. Kalau tidak ada, superadmin mereset 2FA admin itu (`admin:reset-2fa` atau tombol di Kelola Admin), dan admin memasang ulang. Setiap reset tercatat di audit log.

**4. Kalau HP superadmin yang hilang?**
Pakai kode pemulihannya. Jika tidak ada, reset lewat server dengan `php artisan admin:reset-2fa`, hanya bisa oleh yang memegang akses server.

**5. Kalau kode Authenticator dicuri atau diulang (replay)?**
Kode yang sudah dipakai ditolak (`two_factor_last_ts`), jadi kode yang disadap tidak bisa dipakai ulang.

**6. Apakah bisa dibobol dari luar?**
Tidak ada yang 100% aman. Lapisan yang kami pasang: 2FA, pembatasan percobaan, rute admin terkunci, undangan sekali pakai, audit log. Saat online: HTTPS, `APP_DEBUG=false`, cookie aman. Yang belum: enkripsi data di database (tahap lanjutan).

**7. Kenapa admin tidak boleh dihapus?**
Agar jejak audit tetap utuh. Admin dinonaktifkan, dan sesinya langsung tidak berlaku.

**8. Kenapa dibatasi 5 admin?**
Prinsip hak akses minimum: makin sedikit akun, makin kecil permukaan serangan. Jumlah ini sesuai ±30 panitia yang bergantian, bukan semuanya jadi admin.

**9. Bagaimana kalau dua petugas memindai QR yang sama?**
Status pengambilan disimpan di database. Pemindaian kedua menampilkan "sudah diambil".

**10. Kenapa tidak pakai data asli?**
Data warga adalah data pribadi. Kami belum punya izin resmi, jadi demo memakai data fiktif yang strukturnya sama. Uji coba nyata menunggu surat kampus dan persetujuan DKM.

**11. Bagaimana kalau internet masjid mati?**
Aplikasi butuh internet. Cadangannya daftar penerima yang diekspor. Sesuai wawancara DKM, sistem ini awalnya berperan sebagai cadangan, bukan pengganti.

**12. Apa batasan sistem saat ini?**
Rekap per RT dan kategori panitia/mudhohi masih rancangan, enkripsi data belum dipasang, dan uji beban belum dilakukan pada banyak pengguna bersamaan.
