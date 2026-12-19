# Skenario Demo Sidang KurbanQu (±15 menit)

Persiapan H-1: database kosong lalu `php artisan migrate`, buat superadmin (`php artisan admin:make-super`), impor `data_demo_kurbanqu.xlsx`, siapkan 2 HP (HP Superadmin, HP Admin baru) dengan Google Authenticator, buka wifi stabil. Cadangan: rekaman layar tiap langkah.

| # | Langkah | Yang dikatakan |
|---|---------|----------------|
| 1 | Buka halaman login, masukkan email + password superadmin, lalu kode 6 digit Authenticator | "Panitia kurban memegang data warga. Password saja tidak cukup, jadi login admin memakai kode yang berganti tiap 30 detik di HP. Password bocor pun penyerang tetap tidak bisa masuk." |
| 2 | Tunjukkan profil di sidebar dan menu Kelola Admin | "Ada satu superadmin dan maksimal lima admin aktif. Tidak ada pendaftaran publik." |
| 3 | Undang admin: isi nama, klik Undang, lalu Kirim via WhatsApp | "Admin baru tidak mendaftar sendiri. Superadmin mengirim tautan sekali pakai lewat WhatsApp. Nomor HP tidak disimpan di sistem." |
| 4 | Buka tautan di HP kedua, buat password, scan QR Authenticator, tampilkan kode pemulihan | "Saat daftar, admin memasangkan Authenticator dan menerima kode pemulihan sekali pakai kalau HP hilang." |
| 5 | Tunjukkan admin baru muncul aktif, lalu nonaktifkan | "Admin tidak dihapus, hanya dinonaktifkan, sehingga jejak aksinya tetap ada." |
| 6 | Menu Penerima: tunjukkan daftar impor, No KK tersamar (`9999••••••••1234`) | "No KK ditampilkan tersamar di layar. Data hasil impor dipakai untuk membuat QR tiap penerima." |
| 7 | Hewan dan Mudhohi: tunjukkan 5 sapi, 18 domba, 53 mudhohi | "Satu sapi dipakai 7 mudhohi. Hewan dicatat per periode." |
| 8 | Stok: lihat stok, koreksi stok, lalu tunjukkan riwayat | "Setiap koreksi stok butuh konfirmasi dan tercatat di riwayat." |
| 9 | Distribusi: scan QR warga dengan HP, tampil hasil, lalu status berubah | "Petugas memindai QR. Sistem menandai sudah mengambil, jadi satu jatah tidak bisa diambil dua kali." |
| 10 | Tracking: ubah status proses (pemotongan, pengemasan, dst) | "Warga bisa melihat tahap proses secara langsung." |
| 11 | Rekap: tunjukkan rekap tahunan dan tabel per RT dari file contoh | "Panitia melihat berapa yang sudah diambil per periode. Rekap per RT memudahkan tindak lanjut." (catatan: rekap per RT baru dalam file Excel, belum di aplikasi) |
| 12 | Audit log: tunjukkan siapa melakukan apa | "Semua aksi penting tercatat dan catatan ini tidak bisa diubah." |
| 13 | Penutup | "Ke depan: uji coba Iduladha Mei 2027 dengan 50-100 KK, setelah surat resmi kampus ke DKM." |

Jangan ditunjukkan: file `.env`, isi database mentah, kode pemulihan asli.
Kalau error saat demo: refresh, lalu lanjut ke langkah berikutnya dan jelaskan memakai rekaman.
