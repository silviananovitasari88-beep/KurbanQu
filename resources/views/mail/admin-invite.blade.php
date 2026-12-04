<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <title>Undangan Registrasi Admin - KurbanQu</title>
</head>
<body style="font-family: 'Helvetica Neue', Arial, sans-serif; background-color: #f7f4ee; margin: 0; padding: 24px; color: #2d2013;">
  <table width="100%" border="0" cellspacing="0" cellpadding="0">
    <tr>
      <td align="center">
        <table width="600" style="background:#ffffff; border-radius:16px; overflow:hidden; border:1px solid #e7ded2; box-shadow:0 4px 16px rgba(0,0,0,0.06);" border="0" cellspacing="0" cellpadding="0">
          <tr>
            <td style="background:#241B0E; padding:28px 32px; text-align:center;">
              <h1 style="color:#e8b84b; margin:0; font-size:24px; font-weight:800; letter-spacing:1px;">KurbanQu</h1>
              <p style="color:#d4bfa0; margin:6px 0 0; font-size:13px;">Sistem Informasi & Distribusi Kurban Berbasis QR</p>
            </td>
          </tr>
          <tr>
            <td style="padding:32px;">
              <h2 style="color:#241B0E; font-size:20px; margin-top:0;">Halo, Calon Admin Panitia! 👋</h2>
              <p style="line-height:1.6; font-size:14px; color:#4a3824;">
                Anda telah diundang oleh <strong>Super Admin</strong> untuk bergabung sebagai <strong>Admin (Panitia)</strong> di platform KurbanQu untuk email <strong>{{ $email }}</strong>.
              </p>
              <p style="line-height:1.6; font-size:14px; color:#4a3824;">
                Sebagai Admin, Anda dapat mengelola data hewan kurban, mudhohi, live tracking proses, serta verifikasi scan QR kupon warga.
              </p>

              <div style="background:#fdf9f2; border:1.5px dashed #c8922a; border-radius:12px; padding:18px; margin:24px 0; text-align:center;">
                <p style="margin:0 0 14px; font-size:13px; color:#7a5230;">Klik tombol di bawah ini untuk memulai proses pendaftaran dan verifikasi OTP:</p>
                <a href="{{ $inviteUrl }}" target="_blank" style="display:inline-block; background:#c8922a; color:#ffffff; font-weight:700; text-decoration:none; padding:12px 28px; border-radius:8px; font-size:15px; box-shadow:0 2px 8px rgba(200,146,42,0.3);">
                  Buka Formulir Pendaftaran Admin →
                </a>
                <p style="margin:14px 0 0; font-size:12px; color:#9a8060;">
                  ⏳ Tautan undangan ini berlaku hingga <strong>{{ $expiresAt }}</strong>.
                </p>
              </div>

              <p style="font-size:12px; color:#856040; line-height:1.5;">
                Jika tombol di atas tidak berfungsi, salin dan buka tautan berikut di browser Anda:<br>
                <a href="{{ $inviteUrl }}" style="color:#c8922a; word-break:break-all;">{{ $inviteUrl }}</a>
              </p>

              <hr style="border:none; border-top:1px solid #ede8de; margin:24px 0;">
              <p style="font-size:11px; color:#a08a70; margin:0;">
                Jika Anda merasa tidak mengenali undangan ini, Anda dapat mengabaikan email ini. Tautan ini bersifat rahasia dan sekali pakai.
              </p>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
