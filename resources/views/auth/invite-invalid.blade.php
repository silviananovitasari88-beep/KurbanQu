<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>{{ $title ?? 'Tautan Tidak Valid' }} — KurbanQu</title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Syne:wght@600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="{{ asset('css/login.css') }}">
</head>
<body>

  <div class="wrapper" style="max-width: 440px;">

    <div class="brand">
      <div class="logo-badge">
        <svg viewBox="0 0 24 24" fill="#241B0E" aria-hidden="true">
          <ellipse cx="12" cy="15.2" rx="5" ry="4"/>
          <ellipse cx="5"  cy="9"    rx="2" ry="2.6" transform="rotate(-15 5 9)"/>
          <ellipse cx="9"  cy="6"    rx="2" ry="2.6" transform="rotate(-5 9 6)"/>
          <ellipse cx="15" cy="6"    rx="2" ry="2.6" transform="rotate(5 15 6)"/>
          <ellipse cx="19" cy="9"    rx="2" ry="2.6" transform="rotate(15 19 9)"/>
        </svg>
      </div>
      <div class="brand-name">KurbanQu</div>
      <div class="brand-tag">Sistem Autentikasi Admin</div>
    </div>

    <div class="card" style="text-align:center; padding:36px 28px;">
      <div style="font-size:48px; margin-bottom:12px;">⚠️</div>
      <h1 style="font-family:'Syne',sans-serif; font-size:22px; font-weight:800; color:#241B0E; margin-bottom:10px;">
        {{ $title ?? 'Tautan Tidak Valid' }}
      </h1>
      <p style="font-size:14px; color:#7a5230; line-height:1.6; margin-bottom:24px;">
        {{ $message ?? 'Tautan undangan yang Anda buka tidak dapat digunakan lagi atau belum terdaftar di sistem.' }}
      </p>

      <div style="display:flex; flex-direction:column; gap:10px;">
        <a href="{{ route('auth.login') }}" class="submit" style="text-decoration:none; text-align:center; display:block;">
          Menuju Halaman Login
        </a>
        <a href="{{ route('home') }}" class="secondary" style="text-decoration:none; font-size:13px;">
          ← Kembali ke Beranda Publik
        </a>
      </div>
    </div>

  </div>

</body>
</html>
