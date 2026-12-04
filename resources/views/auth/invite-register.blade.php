<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>Verifikasi OTP Admin — KurbanQu</title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Syne:wght@600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="{{ asset('css/login.css') }}">

  <style>
    .invite-banner {
      background: rgba(200, 146, 42, 0.12);
      border: 1px solid rgba(200, 146, 42, 0.35);
      border-radius: 12px;
      padding: 14px 18px;
      margin-bottom: 20px;
      font-size: 13px;
      color: #ede2d3;
      line-height: 1.5;
    }
    .invite-email-badge {
      display: inline-block;
      background: #241B0E;
      color: #e8b84b;
      font-weight: 700;
      padding: 4px 12px;
      border-radius: 6px;
      font-size: 14px;
      margin-top: 6px;
      border: 1px solid rgba(200, 146, 42, 0.3);
    }
    .otp-section {
      background: #241B0E;
      border: 1.5px solid rgba(200, 146, 42, 0.4);
      border-radius: 14px;
      padding: 20px;
      margin-bottom: 20px;
      text-align: center;
    }
    .btn-otp {
      background: #c8922a;
      color: #1a1000;
      border: none;
      padding: 11px 22px;
      border-radius: 8px;
      font-weight: 700;
      font-size: 13px;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      transition: all 0.2s;
    }
    .btn-otp:hover {
      background: #e8b84b;
      transform: translateY(-1px);
    }
    .btn-otp:disabled {
      opacity: 0.6;
      cursor: not-allowed;
      transform: none;
    }
    .otp-input {
      letter-spacing: 10px;
      font-size: 28px;
      font-weight: 800;
      text-align: center;
      font-family: 'Courier New', monospace;
      color: #e8b84b;
      background: #18120b !important;
      border: 2px solid rgba(200, 146, 42, 0.5) !important;
      border-radius: 10px !important;
      padding: 12px !important;
      width: 100%;
      box-sizing: border-box;
    }
    .alert-box {
      padding: 12px 16px;
      border-radius: 8px;
      font-size: 13px;
      margin-bottom: 16px;
      display: none;
      line-height: 1.4;
    }
    .alert-box.success {
      background: rgba(46, 125, 50, 0.2);
      color: #4ade80;
      border: 1px solid rgba(74, 222, 128, 0.4);
    }
    .alert-box.error {
      background: rgba(220, 53, 69, 0.2);
      color: #f87171;
      border: 1px solid rgba(248, 113, 113, 0.4);
    }
  </style>
</head>
<body>

  <div class="wrapper" style="max-width: 440px;">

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
      <div class="brand-tag">Aktivasi Akun Panitia (Admin)</div>
    </div>

    {{-- Card --}}
    <div class="card">
      <h1 style="font-family:'Syne',sans-serif; font-size:22px; font-weight:800; color:#e8b84b; margin-bottom:6px;">
        Verifikasi OTP Admin
      </h1>
      <p class="subtitle" style="margin-bottom:18px; color:#cbb497;">
        Cukup masukkan kode OTP yang dikirim ke email Anda untuk langsung masuk ke dasbor panitia (tanpa perlu buat username &amp; password).
      </p>

      {{-- Info Undangan --}}
      <div class="invite-banner">
        <div>Email Undangan:</div>
        <div class="invite-email-badge">📧 {{ $email }}</div>
        <div style="margin-top:8px; font-size:11px; color:#cbb497;">
          ⏳ Masa berlaku: s/d <strong>{{ $expiresAt }}</strong>
        </div>
      </div>

      @if($isFull)
        <div style="background:rgba(220,53,69,0.15); border:1px solid #f87171; color:#f87171; padding:16px; border-radius:10px; font-size:13px; text-align:center;">
          ⚠️ <strong>Kuota Penuh:</strong> Batas maksimal {{ $maxAdmin }} Admin telah tercapai. Silakan hubungi Super Admin untuk mencabut salah satu akun sebelum melanjutkan.
        </div>
      @else

        <div id="alertBox" class="alert-box"></div>

        {{-- Section: Request OTP --}}
        <div class="otp-section">
          <p style="font-size:13px; color:#ede2d3; margin:0 0 14px; line-height:1.5;">
            Tekan tombol di bawah untuk meminta kode OTP 6 digit:
          </p>
          <button type="button" class="btn-otp" id="btnSendOtp" onclick="requestOtp()">
            <span>📩</span> <span id="btnOtpText">Kirim Kode OTP</span>
          </button>
          <div id="otpNotice" style="font-size:12px; color:#4ade80; margin-top:12px; display:none;"></div>
        </div>

        {{-- Form Input OTP --}}
        <form id="inviteRegisterForm" onsubmit="handleRegister(event)" novalidate>
          <div class="field" style="margin-bottom:20px;">
            <label style="font-size:12px; font-weight:700; color:#e8b84b; display:block; margin-bottom:8px; text-transform:uppercase;" for="regOtp">
              Masukkan 6 Digit Kode OTP:
            </label>
            <input id="regOtp" class="otp-input" type="text" maxlength="6" placeholder="------" required autocomplete="one-time-code">
          </div>

          <button type="submit" class="submit" id="btnSubmitRegister" style="font-size:14px; font-weight:700;">
            ✓ Verifikasi &amp; Masuk ke Dashboard →
          </button>
        </form>

      @endif

      <div class="divider"><span>atau</span></div>

      <a href="{{ route('home') }}" class="secondary">← Kembali ke Beranda Warga</a>
    </div>

  </div>

  <script>
    const TOKEN = "{{ $token }}";
    const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]').content;
    let otpCooldown = 0;
    let cooldownTimer = null;

    function showAlert(msg, type = 'error') {
      const box = document.getElementById('alertBox');
      if (!box) return;
      box.textContent = msg;
      box.className = 'alert-box ' + type;
      box.style.display = 'block';
    }

    function hideAlert() {
      const box = document.getElementById('alertBox');
      if (box) box.style.display = 'none';
    }

    async function requestOtp() {
      if (otpCooldown > 0) return;

      const btn = document.getElementById('btnSendOtp');
      const text = document.getElementById('btnOtpText');
      const notice = document.getElementById('otpNotice');

      btn.disabled = true;
      text.textContent = 'Mengirim OTP...';
      hideAlert();

      try {
        const res = await fetch(`/invite/register/${TOKEN}/send-otp`, {
          method: 'POST',
          headers: {
            'X-CSRF-TOKEN': CSRF_TOKEN,
            'Accept': 'application/json',
            'Content-Type': 'application/json'
          }
        });

        const data = await res.json();

        if (data.success) {
          showAlert(data.message, 'success');

          if (data.otp_preview) {
            notice.style.display = 'block';
            notice.innerHTML = `🔑 <strong>OTP (Mode Dev):</strong> <span style="font-family:monospace; font-size:18px; font-weight:800; background:#1c150c; padding:3px 10px; border-radius:6px; color:#e8b84b; border:1px solid #e8b84b;">${data.otp_preview}</span>`;
            document.getElementById('regOtp').value = data.otp_preview;
          } else {
            notice.style.display = 'none';
          }

          otpCooldown = 60;
          text.textContent = `Kirim Ulang (${otpCooldown}s)`;
          clearInterval(cooldownTimer);
          cooldownTimer = setInterval(() => {
            otpCooldown--;
            if (otpCooldown <= 0) {
              clearInterval(cooldownTimer);
              btn.disabled = false;
              text.textContent = 'Kirim Ulang OTP';
            } else {
              text.textContent = `Kirim Ulang (${otpCooldown}s)`;
            }
          }, 1000);

          document.getElementById('regOtp').focus();

        } else {
          showAlert(data.message || 'Gagal mengirim kode OTP.', 'error');
          btn.disabled = false;
          text.textContent = 'Kirim Kode OTP';
        }
      } catch (err) {
        showAlert('Terjadi kesalahan jaringan: ' + err.message, 'error');
        btn.disabled = false;
        text.textContent = 'Kirim Kode OTP';
      }
    }

    async function handleRegister(e) {
      e.preventDefault();
      hideAlert();

      const otp = document.getElementById('regOtp').value.trim();

      if (!otp || otp.length !== 6) {
        showAlert('Harap masukkan 6 digit kode OTP.', 'error');
        document.getElementById('regOtp').focus();
        return;
      }

      const submitBtn = document.getElementById('btnSubmitRegister');
      submitBtn.disabled = true;
      submitBtn.textContent = 'Memverifikasi OTP & Membuka Dashboard...';

      try {
        const res = await fetch(`/invite/register/${TOKEN}/verify`, {
          method: 'POST',
          headers: {
            'X-CSRF-TOKEN': CSRF_TOKEN,
            'Accept': 'application/json',
            'Content-Type': 'application/json'
          },
          body: JSON.stringify({
            otp_code: otp
          })
        });

        const data = await res.json();

        if (data.success) {
          showAlert(data.message, 'success');
          setTimeout(() => {
            window.location.href = data.redirect || '/admin/dashboard';
          }, 800);
        } else {
          showAlert(data.message || 'Verifikasi gagal.', 'error');
          submitBtn.disabled = false;
          submitBtn.textContent = '✓ Verifikasi & Masuk ke Dashboard →';
        }
      } catch (err) {
        showAlert('Terjadi kesalahan jaringan: ' + err.message, 'error');
        submitBtn.disabled = false;
        submitBtn.textContent = '✓ Verifikasi & Masuk ke Dashboard →';
      }
    }
  </script>
</body>
</html>
