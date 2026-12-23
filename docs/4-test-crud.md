# Test CRUD (tahap 10)

Jalankan semuanya:

    $env:XDEBUG_MODE="coverage"
    php artisan test --coverage

Satu file saja:

    php artisan test tests/Feature/StokKurbanTest.php

Laporan HTML per file (untuk Lampiran 1):

    php artisan test --coverage-html storage/coverage

Lalu buka storage\coverage\index.html.

Pemetaan ke Bab IV:

| File test | Modul |
|---|---|
| CrudHewanMudhohiTest | CRUD hewan dan mudhohi |
| CrudPenerimaTest | CRUD penerima (impor, daftar, hapus) |
| DistribusiScanTest | Distribusi manual/QR, batalkan, scan, stok berkurang otomatis |
| StokKurbanTest | Stok: tambah, atur, ubah, hapus lunak, pulihkan |
| TrackingPengaturanTest | Tracking, validasi scan, pengaturan |
| WargaQrTest | Login warga, antrian, kartu QR |
| PeriodeAuditTest | Periode kurban dan riwayat aktivitas |

Catatan: hapus periode dan reset uji (jalur sukses) memakai perintah khusus MySQL,
jadi hanya jalur penjagaannya yang diuji di sqlite. Uji jalur suksesnya manual.
