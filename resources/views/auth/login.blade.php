{{-- resources/views/auth/login.blade.php --}}
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>Masuk — KurbanQu</title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

  <link rel="stylesheet" href="{{ asset('css/login.css') }}">
  <link rel="stylesheet" href="{{ asset('css/login-2fa.css') }}">
</head>
<body>

  <div class="user-sidebar">
    <a href="{{ route('admin.login') }}" class="sidebar-button" title="Login Admin">
      <span>🔐</span>
      <small class="sidebar-label">Admin</small>
    </a>
  </div>

  <div class="wrapper">

    {{-- Brand --}}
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
      <div class="brand-tag">Sistem Distribusi Kurban Berbasis QR</div>
    </div>

    {{-- Card --}}
    <div class="card">
      <h1 id="formTitle">Selamat Datang Kembali</h1>
      <p class="subtitle" id="formSubtitle">Masukkan kredensial Anda untuk mengakses akun.</p>
      <p class="error-msg" id="msg" role="alert"></p>

      {{-- Langkah 1: username + password --}}
      <form id="loginForm" class="form-section" novalidate>

        <div class="field">
          <label class="sr-only" for="username">Username</label>
          <div class="input-wrap">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <circle cx="12" cy="8" r="4"/>
              <path d="M4 20c0-4.4 3.6-7 8-7s8 2.6 8 7"/>
            </svg>
            <input id="username" type="text" placeholder="Masukkan username Anda" autocomplete="username" required>
          </div>
        </div>

        <div class="field">
          <label class="sr-only" for="password">Password</label>
          <div class="input-wrap">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <rect x="5" y="11" width="14" height="9" rx="2"/>
              <path d="M8 11V8a4 4 0 0 1 8 0v3"/>
            </svg>
            <input id="password" type="password" placeholder="Masukkan password Anda" autocomplete="current-password" required>
            <button type="button" class="toggle-pass" id="togglePass" aria-label="Tampilkan password">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7z"/>
                <circle cx="12" cy="12" r="3"/>
              </svg>
            </button>
          </div>
        </div>

        <button type="submit" class="submit">Masuk</button>
      </form>

      {{-- Langkah 2: kode Authenticator / kode cadangan --}}
      <form id="codeForm" class="form-section hidden" novalidate>

        <div class="field">
          <label class="sr-only" for="code">Kode verifikasi</label>
          <div class="input-wrap">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
            </svg>
            <input id="code" type="text" inputmode="numeric" maxlength="6" placeholder="6 digit kode Authenticator" autocomplete="one-time-code" required>
          </div>
        </div>

        <button type="submit" class="submit">Verifikasi</button>
        <a href="#" class="secondary" id="useRecovery">Pakai kode cadangan</a>
        <a href="#" class="secondary" data-back>Kembali</a>
      </form>

      {{-- Aktivasi Authenticator (akun yang belum punya 2FA) --}}
      <form id="setupForm" class="form-section hidden" novalidate>

        <div class="qr-box" id="qrBox" aria-label="QR code Authenticator"></div>
        <p class="hint">Tidak bisa scan? Ketik kunci ini manual di aplikasi:</p>
        <div class="secret-row">
          <code id="secretText"></code>
          <button type="button" class="mini" id="copySecret">Salin</button>
        </div>

        <div class="field">
          <label class="sr-only" for="setupCode">Kode dari aplikasi</label>
          <div class="input-wrap">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
            </svg>
            <input id="setupCode" type="text" inputmode="numeric" maxlength="6" placeholder="6 digit kode dari aplikasi" autocomplete="one-time-code" required>
          </div>
        </div>

        <button type="submit" class="submit">Aktifkan</button>
        <a href="#" class="secondary" data-back>Kembali</a>
      </form>

      {{-- Kode cadangan, tampil sekali --}}
      <div id="recoveryBox" class="form-section hidden">
        <ul class="codes" id="codeList"></ul>
        <button type="button" class="mini wide" id="copyCodes">Salin semua kode</button>
        <button type="button" class="submit" id="doneBtn">Saya sudah menyimpan, lanjut</button>
      </div>
    </div>

    <p class="footer-link" id="footerLink">
      Lupa password atau HP hilang? Hubungi superadmin.
    </p>

  </div>

  <script src="{{ asset('js/login.js') }}"></script>
</body>
</html>
