# Daftar Cek Deploy KurbanQu

Jangan online sebelum semua kotak ini tercentang.

## Sebelum upload
- [ ] `php artisan test` hijau semua
- [ ] `composer update` lalu `composer audit` (sebelumnya ada 107 advisories)
- [ ] `git ls-files .env` kosong (`.env` tidak ikut git); backup `.sql` tidak ikut git
- [ ] Hapus dari repo: `ADMIN_REGISTER_CODE`, akses lama OTP email, `super-admin/dashboard.blade.php` lama

## Server
- [ ] Domain diarahkan ke server (A record)
- [ ] HTTPS aktif (Let's Encrypt/Certbot, atau SSL bawaan hosting), HTTP dialihkan ke HTTPS
- [ ] PHP 8.2+, ekstensi: mbstring, openssl, pdo_mysql, gd/imagick (QR), ctype, json
- [ ] Document root ke folder `public/`, bukan akar proyek
- [ ] Database: pengguna khusus aplikasi (bukan root), password kuat

## `.env` (lihat `.env.production.example`)
- [ ] `APP_ENV=production`, `APP_DEBUG=false`
- [ ] `APP_URL=https://domain-kamu` (dipakai link undangan admin)
- [ ] `SESSION_SECURE_COOKIE=true`
- [ ] `php artisan key:generate`
- [ ] Bila di belakang proxy/CDN: atur trusted proxies agar HTTPS terbaca

## Perintah di server (berurutan)
```
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan admin:make-super          # password diketik sendiri, jangan ditulis di skrip
php artisan config:cache
php artisan route:cache
php artisan view:cache
```
Setelah mengubah `.env` atau rute: `php artisan optimize:clear` lalu cache ulang.

## Setelah online
- [ ] Login superadmin + Authenticator berhasil lewat HTTPS
- [ ] Coba buka `/admin/api/...` tanpa login: harus ditolak
- [ ] Coba `/.env` dari browser: harus 403/404
- [ ] Undang 1 admin lewat tautan, pastikan tautannya `https://domain-kamu/...`
- [ ] Atur backup database harian, simpan di tempat terpisah dan terenkripsi
- [ ] Setelah masa sidang selesai: `php artisan warga:anonimkan` (simulasi dulu, lalu `--yes`), atau matikan situs

## Anonimkan data
```
php artisan warga:anonimkan                      # simulasi, tidak mengubah apa pun
php artisan warga:anonimkan --yes                # nama, alamat, telepon
php artisan warga:anonimkan --yes --nkk          # plus No KK
php artisan warga:anonimkan --yes --izinkan-produksi   # bila APP_ENV=production
```
Wajib backup dulu. Perintah meminta ketikan `ANONIMKAN`, dan tidak bisa dibatalkan setelah selesai.
