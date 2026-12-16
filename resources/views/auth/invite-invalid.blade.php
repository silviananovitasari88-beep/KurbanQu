{{-- resources/views/auth/invite-invalid.blade.php --}}
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>{{ $title }} — KurbanQu</title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="{{ asset('css/login.css') }}">
  <link rel="stylesheet" href="{{ asset('css/login-2fa.css') }}">
</head>
<body>
  <div class="wrapper">

    <div class="brand">
      <div class="brand-name">KurbanQu</div>
      <div class="brand-tag">Sistem Distribusi Kurban Berbasis QR</div>
    </div>

    <div class="card">
      <h1>{{ $title }}</h1>
      <p class="subtitle">{{ $message }}</p>

      <a href="{{ route('auth.login') }}" class="secondary">
        {{ !empty($canLogin) ? 'Masuk ke akun' : 'Ke halaman masuk' }}
      </a>
    </div>

  </div>
</body>
</html>
