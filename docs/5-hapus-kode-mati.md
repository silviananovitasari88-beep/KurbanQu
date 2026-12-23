# Hapus kode mati (tahap 11)

Jalankan di folder proyek, SETELAH menimpa AdminController.php dan bootstrap/app.php:

    git rm app/Console/Kernel.php
    git rm app/Console/Commands/TestReminderJob.php
    git rm app/Jobs/SendWhatsAppPaymentReminder.php
    git rm app/Mail/AdminInviteMail.php app/Mail/AdminOtpMail.php
    git rm app/Http/Controllers/PenerimaController.php
    git rm app/Http/Middleware/AdminAuthMiddleware.php
    git rm app/Models/Admin.php app/Models/Distribusi.php app/Models/Hewan.php
    git rm app/Models/Mudhohi.php app/Models/QR.php app/Models/Tracking.php app/Models/Warga.php
    git rm app/Models/Concerns/PerPeriode.php

Alasan: tidak ada rute/pemanggil (aplikasi memakai DB::table), dan job WhatsApp
memakai model Booking dari proyek lain yang tidak ada di sini.
Lalu: php artisan route:list  (harus tanpa error) dan php artisan test --coverage
