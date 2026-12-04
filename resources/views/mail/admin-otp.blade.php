<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <title>Kode OTP Verifikasi Admin - KurbanQu</title>
</head>
<body style="font-family: 'Helvetica Neue', Arial, sans-serif; background-color: #f7f4ee; margin: 0; padding: 24px; color: #2d2013;">
  <table width="100%" border="0" cellspacing="0" cellpadding="0">
    <tr>
      <td align="center">
        <table width="560" style="background:#ffffff; border-radius:16px; overflow:hidden; border:1px solid #e7ded2; box-shadow:0 4px 16px rgba(0,0,0,0.06);" border="0" cellspacing="0" cellpadding="0">
          <tr>
            <td style="background:#241B0E; padding:24px 28px; text-align:center;">
              <h1 style="color:#e8b84b; margin:0; font-size:22px; font-weight:800; letter-spacing:1px;">KurbanQu</h1>
              <p style="color:#d4bfa0; margin:4px 0 0; font-size:12px;">Verifikasi Keamanan Pendaftaran Admin</p>
            </td>
          </tr>
          <tr>
            <td style="padding:28px;">
              <h2 style="color:#241B0E; font-size:18px; margin-top:0;">Kode OTP Pendaftaran Anda</h2>
              <p style="line-height:1.6; font-size:14px; color:#4a3824;">
                Gunakan kode OTP dinamis berikut untuk menyelesaikan registrasi akun Admin KurbanQu untuk email <strong>{{ $email }}</strong>:
              </p>

              <div style="background:#f5efe4; border:2px solid #e8b84b; border-radius:12px; padding:20px; margin:20px 0; text-align:center;">
                <div style="font-family: 'Courier New', monospace; font-size:36px; font-weight:800; letter-spacing:8px; color:#241B0E;">
                  {{ $otpCode }}
                </div>
                <div style="font-size:12px; font-weight:600; color:#c8922a; margin-top:8px;">
                  Berlaku selama 10 menit (sampai {{ $expiresAt }})
                </div>
              </div>

              <p style="font-size:13px; color:#6b5238; line-height:1.5;">
                ⚠️ <strong>PENTING:</strong> Jangan berikan kode OTP ini kepada siapapun demi keamanan sistem distribusi kurban.
              </p>

              <hr style="border:none; border-top:1px solid #ede8de; margin:20px 0;">
              <p style="font-size:11px; color:#a08a70; margin:0;">
                Email ini dikirim otomatis oleh sistem KurbanQu karena ada permintaan OTP registrasi admin.
              </p>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
