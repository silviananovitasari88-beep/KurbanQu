<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>Super Admin — KurbanQu</title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Syne:wght@600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

  <style>
    :root {
      --sa-gold: #c8922a;
      --sa-gold-dark: #8c6012;
      --sa-purple: #8b5cf6;
      --sa-card-bg: #1c150c;
    }
    body {
      background: #120d07;
      color: #ede2d3;
      font-family: 'Inter', sans-serif;
      margin: 0;
      padding: 0;
      display: block !important;
      overflow-y: auto !important;
      min-height: 100vh;
      width: 100%;
    }
    .sa-topbar {
      background: #1a1208;
      border-bottom: 1px solid rgba(200, 146, 42, 0.25);
      padding: 16px 28px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      flex-wrap: wrap;
      gap: 12px;
    }
    .sa-badge {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      background: linear-gradient(135deg, rgba(200, 146, 42, 0.25), rgba(140, 96, 18, 0.15));
      border: 1px solid rgba(200, 146, 42, 0.5);
      padding: 4px 12px;
      border-radius: 20px;
      font-size: 11px;
      font-weight: 800;
      color: #e8b84b;
      letter-spacing: 0.5px;
      text-transform: uppercase;
    }
    .sa-container {
      max-width: 1200px;
      margin: 28px auto;
      padding: 0 20px;
    }
    .sa-card {
      background: #1c150c;
      border: 1px solid rgba(200, 146, 42, 0.22);
      border-radius: 16px;
      padding: 24px;
      margin-bottom: 24px;
      box-shadow: 0 8px 32px rgba(0,0,0,0.4);
    }
    .sa-card-title {
      font-family: 'Syne', sans-serif;
      font-size: 18px;
      font-weight: 800;
      color: #ede2d3;
      display: flex;
      align-items: center;
      gap: 10px;
      margin-bottom: 6px;
    }
    .sa-card-sub {
      font-size: 12px;
      color: #9e8d77;
      margin-bottom: 20px;
    }
    .stats-row {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
      gap: 16px;
      margin-bottom: 24px;
    }
    .stat-box {
      background: #241a0e;
      border: 1px solid rgba(200, 146, 42, 0.25);
      border-radius: 12px;
      padding: 20px;
    }
    .stat-box-num {
      font-family: 'Syne', sans-serif;
      font-size: 32px;
      font-weight: 800;
      color: #e8b84b;
      line-height: 1;
      margin: 8px 0;
    }
    .btn-sa-gold {
      background: #c8922a;
      color: #1a1000;
      font-weight: 700;
      border: none;
      padding: 10px 20px;
      border-radius: 10px;
      cursor: pointer;
      font-size: 13px;
      display: inline-flex;
      align-items: center;
      gap: 6px;
      transition: all 0.2s;
    }
    .btn-sa-gold:hover {
      background: #e8b84b;
      transform: translateY(-1px);
    }
    .btn-sa-outline {
      background: transparent;
      color: #e8b84b;
      border: 1px solid rgba(200, 146, 42, 0.4);
      padding: 8px 14px;
      border-radius: 8px;
      font-size: 12px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.2s;
    }
    .btn-sa-outline:hover {
      background: rgba(200, 146, 42, 0.15);
      border-color: #e8b84b;
    }
    .btn-sa-danger {
      background: rgba(220, 53, 69, 0.15);
      color: #f87171;
      border: 1px solid rgba(220, 53, 69, 0.4);
      padding: 5px 12px;
      border-radius: 6px;
      font-size: 11px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.2s;
    }
    .btn-sa-danger:hover {
      background: #dc3545;
      color: #fff;
    }
    .sa-table {
      width: 100%;
      min-width: 650px;
      border-collapse: collapse;
      font-size: 13px;
    }
    .sa-table th {
      background: #281d0f;
      color: #c8922a;
      font-weight: 700;
      text-transform: uppercase;
      font-size: 11px;
      letter-spacing: 0.5px;
      padding: 12px 16px;
      text-align: left;
      border-bottom: 1px solid rgba(200, 146, 42, 0.2);
    }
    .sa-table td {
      padding: 12px 16px;
      border-bottom: 1px solid rgba(255, 255, 255, 0.05);
      color: #ede2d3;
    }
    .sa-table tr:hover td {
      background: rgba(200, 146, 42, 0.04);
    }
    .pill {
      display: inline-block;
      padding: 3px 8px;
      border-radius: 12px;
      font-size: 11px;
      font-weight: 700;
    }
    .pill-green { background: rgba(46, 125, 50, 0.2); color: #4ade80; border: 1px solid rgba(74, 222, 128, 0.3); }
    .pill-yellow { background: rgba(234, 179, 8, 0.2); color: #facc15; border: 1px solid rgba(250, 204, 21, 0.3); }
    .pill-red { background: rgba(239, 68, 68, 0.2); color: #f87171; border: 1px solid rgba(248, 113, 113, 0.3); }
    .otp-code-pill {
      font-family: monospace;
      font-size: 14px;
      font-weight: 800;
      background: #2e2213;
      color: #e8b84b;
      padding: 2px 8px;
      border-radius: 4px;
      border: 1px dashed rgba(200, 146, 42, 0.4);
    }
  </style>
</head>
<body>

  <!-- Topbar -->
  <header class="sa-topbar">
    <div style="display:flex; align-items:center; gap:16px;">
      <img src="{{ asset('assets/img/FIN.png') }}" width="44" alt="KurbanQu">
      <div>
        <div style="font-family:'Syne',sans-serif; font-size:18px; font-weight:800; color:#e8b84b; line-height:1.2;">
          KurbanQu — Super Admin Panel
        </div>
        <div style="font-size:12px; color:#a08d77;">
          Otorisasi Penuh &amp; Kontrol Akses Berbasis Peran (RBAC)
        </div>
      </div>
    </div>
    <div style="display:flex; align-items:center; gap:12px;">
      <span class="sa-badge">👑 Super Admin: {{ Auth::user()->username }}</span>
      <a href="{{ route('admin.dashboard') }}" class="btn-sa-outline" style="text-decoration:none;">
        📊 Buka Dasbor Panitia (Admin) →
      </a>
      <button onclick="logout()" class="btn-sa-danger" style="padding:8px 14px;">
        ⏻ Logout
      </button>
    </div>
  </header>

  <div class="sa-container">

    <!-- Overview Stats -->
    <div class="stats-row">
      <div class="stat-box">
        <div style="font-size:11px; font-weight:700; color:#c8922a; text-transform:uppercase;">🛡️ Admin Panitia Aktif</div>
        <div class="stat-box-num" id="stat-admin-count">0 / 5</div>
        <div style="font-size:11px; color:#a08d77;" id="stat-admin-status">Batas maksimal 5 akun</div>
      </div>
      <div class="stat-box">
        <div style="font-size:11px; font-weight:700; color:#c8922a; text-transform:uppercase;">📩 Undangan Menunggu</div>
        <div class="stat-box-num" id="stat-invite-count">0</div>
        <div style="font-size:11px; color:#a08d77;">Tautan aktif menunggu registrasi</div>
      </div>
      <div class="stat-box">
        <div style="font-size:11px; font-weight:700; color:#c8922a; text-transform:uppercase;">👥 Akses Publik (User)</div>
        <div class="stat-box-num" style="color:#4ade80;">Terbuka</div>
        <div style="font-size:11px; color:#a08d77;">Masyarakat akses tanpa login</div>
      </div>
    </div>

    <!-- Section: Buat Undangan Admin Baru -->
    <div class="sa-card">
      <div class="sa-card-title">
        <span>✉️</span> Buat Undangan Admin Baru
      </div>
      <div class="sa-card-sub">
        Calon Admin hanya dapat mendaftar jika menerima tautan undangan khusus dari Super Admin dan memverifikasi kode OTP dinamis.
      </div>

      <div style="display:flex; gap:12px; flex-wrap:wrap; align-items:center; max-width:680px;">
        <input type="email" id="inp-invite-email" placeholder="Masukkan alamat email calon admin..."
          style="flex:1; min-width:260px; padding:12px 16px; border-radius:10px; background:#241a0e; border:1px solid rgba(200,146,42,0.35); color:#ede2d3; font-size:13px; outline:none;">
        <button class="btn-sa-gold" id="btn-submit-invite" onclick="submitInvite()">
          <span>➕</span> Kirim Undangan Admin
        </button>
      </div>

      <!-- Result Link Box (bila berhasil dibuat) -->
      <div id="invite-result-box" style="display:none; margin-top:20px; background:#241a0e; border:1.5px dashed #c8922a; border-radius:12px; padding:16px;">
        <div style="font-size:12px; font-weight:700; color:#e8b84b; margin-bottom:6px;">
          ✓ Tautan Undangan Khusus Berhasil Dibuat:
        </div>
        <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
          <input type="text" id="result-invite-url" readonly
            style="flex:1; min-width:280px; padding:8px 12px; background:#1a1208; border:1px solid rgba(200,146,42,0.3); border-radius:6px; color:#4ade80; font-family:monospace; font-size:12px;">
          <button class="btn-sa-outline" onclick="copyInviteUrl()">📋 Salin Tautan</button>
        </div>
        <div style="font-size:11px; color:#a08d77; margin-top:8px;">
          Email telah dikirim ke calon admin. Anda juga dapat langsung menyalin dan mengirimkan tautan di atas secara mandiri.
        </div>
      </div>
    </div>

    <!-- Section: Daftar Admin Aktif (Maksimal 5) -->
    <div class="sa-card">
      <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px; flex-wrap:wrap; gap:10px;">
        <div class="sa-card-title" style="margin-bottom:0;">
          <span>🛡️</span> Daftar Akun Admin Panitia (Maks. 5)
        </div>
        <button class="btn-sa-outline" onclick="loadSuperAdminData()">🔄 Refresh Data</button>
      </div>
      <div class="sa-card-sub">
        Setiap admin memiliki wewenang mengelola data hewan, tracking kurban, scan verifikasi QR warga, dan stok daging.
      </div>

      <div style="overflow-x:auto;">
        <table class="sa-table">
          <thead>
            <tr>
              <th style="width:40px;">#</th>
              <th>Username</th>
              <th>Nama Lengkap</th>
              <th>Email</th>
              <th>Terdaftar Sejak</th>
              <th style="text-align:center; width:120px;">Aksi Otoritas</th>
            </tr>
          </thead>
          <tbody id="table-admins-body">
            <tr><td colspan="6" style="text-align:center; color:#9e8d77;">Memuat data admin...</td></tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Section: Daftar Undangan & Monitoring OTP Dinamis -->
    <div class="sa-card">
      <div class="sa-card-title">
        <span>🔑</span> Pemantauan Undangan &amp; Verifikasi OTP Dinamis
      </div>
      <div class="sa-card-sub">
        Super Admin memegang otorisasi penuh. Kode OTP dinamis yang sedang aktif dapat dipantau di sini untuk membantu verifikasi.
      </div>

      <div style="overflow-x:auto;">
        <table class="sa-table">
          <thead>
            <tr>
              <th>Email Calon Admin</th>
              <th>Status</th>
              <th>OTP Dinamis Aktif</th>
              <th>Masa Berlaku Tautan</th>
              <th>Tautan Khusus</th>
              <th style="text-align:center;">Aksi</th>
            </tr>
          </thead>
          <tbody id="table-invites-body">
            <tr><td colspan="6" style="text-align:center; color:#9e8d77;">Memuat riwayat undangan...</td></tr>
          </tbody>
        </table>
      </div>
    </div>

  </div>

  <script>
    const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]').content;

    async function loadSuperAdminData() {
      try {
        const res = await fetch('/super-admin/api/invitations', {
          headers: {
            'Accept': 'application/json',
            'X-CSRF-TOKEN': CSRF_TOKEN
          }
        });

        const data = await res.json();
        if (!data.success) return;

        // 1. Update stats
        const count = data.admin_count;
        const max = data.max_admin;
        document.getElementById('stat-admin-count').textContent = `${count} / ${max}`;
        document.getElementById('stat-admin-status').textContent = count >= max
          ? '⚠️ Kuota Penuh (5/5)'
          : `Tersisa slot untuk ${max - count} Admin baru`;

        const pendingCount = (data.invitations || []).filter(i => i.status === 'active').length;
        document.getElementById('stat-invite-count').textContent = pendingCount;

        // 2. Render Admin Table
        const tbodyAdmins = document.getElementById('table-admins-body');
        if (!data.admins || data.admins.length === 0) {
          tbodyAdmins.innerHTML = '<tr><td colspan="6" style="text-align:center; color:#9e8d77;">Belum ada admin terdaftar. Buat undangan pertama di atas.</td></tr>';
        } else {
          tbodyAdmins.innerHTML = data.admins.map((a, idx) => `
            <tr>
              <td>${idx + 1}</td>
              <td><strong style="color:#e8b84b;">${a.username}</strong></td>
              <td>${a.name || '-'}</td>
              <td>${a.email || '<span style="color:#a08d77;">(Belum ada email)</span>'}</td>
              <td style="font-size:12px; color:#a08d77;">${a.created_at ? a.created_at.slice(0, 10) : '-'}</td>
              <td style="text-align:center;">
                <button class="btn-sa-danger" onclick="revokeAdmin(${a.id}, '${a.username}')">
                  Cabut Akses
                </button>
              </td>
            </tr>
          `).join('');
        }

        // 3. Render Invitations Table
        const tbodyInvites = document.getElementById('table-invites-body');
        if (!data.invitations || data.invitations.length === 0) {
          tbodyInvites.innerHTML = '<tr><td colspan="6" style="text-align:center; color:#9e8d77;">Belum ada riwayat undangan.</td></tr>';
        } else {
          tbodyInvites.innerHTML = data.invitations.map(inv => {
            let pillClass = 'pill-yellow';
            if (inv.status === 'used') pillClass = 'pill-green';
            if (inv.status === 'expired') pillClass = 'pill-red';

            const otpDisplay = inv.active_otp
              ? `<span class="otp-code-pill">${inv.active_otp}</span>`
              : `<span style="color:#6b5a45; font-size:11px;">Belum diminta / Terpakai</span>`;

            return `
              <tr>
                <td><strong>${inv.email}</strong></td>
                <td><span class="pill ${pillClass}">${inv.status_label}</span></td>
                <td>${otpDisplay}</td>
                <td style="font-size:12px; color:#a08d77;">${inv.expires_at}</td>
                <td>
                  <button class="btn-sa-outline" style="font-size:11px; padding:4px 8px;" onclick="copyDirect('${inv.invite_url}')">
                    📋 Salin Tautan
                  </button>
                </td>
                <td style="text-align:center;">
                  ${inv.status === 'active' ? `
                    <button class="btn-sa-danger" style="font-size:10px;" onclick="cancelInvite(${inv.id})">
                      Batalkan
                    </button>
                  ` : '—'}
                </td>
              </tr>
            `;
          }).join('');
        }

      } catch (err) {
        console.error('Gagal memuat data super admin:', err);
      }
    }

    async function submitInvite() {
      const emailInput = document.getElementById('inp-invite-email');
      const email = emailInput.value.trim();
      if (!email) {
        alert('Harap masukkan alamat email calon admin.');
        emailInput.focus();
        return;
      }

      const btn = document.getElementById('btn-submit-invite');
      btn.disabled = true;
      btn.textContent = 'Memproses...';

      try {
        const res = await fetch('/super-admin/api/invite', {
          method: 'POST',
          headers: {
            'X-CSRF-TOKEN': CSRF_TOKEN,
            'Accept': 'application/json',
            'Content-Type': 'application/json'
          },
          body: JSON.stringify({ email: email })
        });

        const data = await res.json();

        if (data.success) {
          alert(data.message);
          emailInput.value = '';
          const resultBox = document.getElementById('invite-result-box');
          const resultUrl = document.getElementById('result-invite-url');
          if (resultBox && resultUrl) {
            resultUrl.value = data.invite_url;
            resultBox.style.display = 'block';
          }
          loadSuperAdminData();
        } else {
          alert('❌ ' + (data.message || 'Gagal mengirim undangan.'));
        }
      } catch (err) {
        alert('Terjadi kesalahan: ' + err.message);
      } finally {
        btn.disabled = false;
        btn.innerHTML = '<span>➕</span> Kirim Undangan Admin';
      }
    }

    function copyInviteUrl() {
      const input = document.getElementById('result-invite-url');
      input.select();
      navigator.clipboard.writeText(input.value);
      alert('Tautan undangan berhasil disalin ke clipboard!');
    }

    function copyDirect(url) {
      navigator.clipboard.writeText(url);
      alert('Tautan pendaftaran berhasil disalin:\n' + url);
    }

    async function cancelInvite(id) {
      if (!confirm('Batalkan undangan ini? Tautan tidak akan dapat dipakai lagi.')) return;
      try {
        const res = await fetch(`/super-admin/api/invite/${id}`, {
          method: 'DELETE',
          headers: {
            'X-CSRF-TOKEN': CSRF_TOKEN,
            'Accept': 'application/json'
          }
        });
        const data = await res.json();
        if (data.success) {
          alert(data.message);
          loadSuperAdminData();
        }
      } catch (e) {
        alert('Gagal membatalkan: ' + e.message);
      }
    }

    async function revokeAdmin(id, username) {
      if (!confirm(`⚠️ PERINGATAN: Cabut akses untuk Admin '${username}'?\n\nAdmin ini tidak akan dapat login lagi dan slot admin akan bertambah.`)) return;
      try {
        const res = await fetch(`/super-admin/api/admin/${id}`, {
          method: 'DELETE',
          headers: {
            'X-CSRF-TOKEN': CSRF_TOKEN,
            'Accept': 'application/json'
          }
        });
        const data = await res.json();
        if (data.success) {
          alert(data.message);
          loadSuperAdminData();
        } else {
          alert(data.message);
        }
      } catch (e) {
        alert('Gagal mencabut: ' + e.message);
      }
    }

    function logout() {
      fetch('/logout', {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': CSRF_TOKEN }
      }).then(() => window.location.href = '/login');
    }

    document.addEventListener('DOMContentLoaded', loadSuperAdminData);
  </script>
</body>
</html>
