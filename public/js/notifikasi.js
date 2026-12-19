// Notifikasi aktivitas admin (gaya notifikasi IG), data dari /admin/api/audit-log
(function () {
  var CFG = window.KQ_NOTIF || { uid: 0, super: false };
  var URL_API = '/admin/api/audit-log';
  var KUNCI = 'kq_notif_seen_' + CFG.uid;

  var TAB = [
    ['semua', 'Semua'], ['hewan', 'Hewan & Mudhohi'], ['penerima', 'Penerima'],
    ['tracking', 'Tracking'], ['rekap', 'Rekap']
  ];
  if (CFG.super) TAB.push(['akun', 'Akun']);

  // aksi -> [kategori, frasa]
  var AKSI = {
    tambah_hewan: ['hewan', 'menambahkan hewan'],
    hapus_hewan: ['hewan', 'menghapus hewan'],
    tambah_mudhohi: ['hewan', 'menambahkan mudhohi'],
    hapus_mudhohi: ['hewan', 'menghapus mudhohi'],
    hapus_warga: ['penerima', 'menghapus penerima'],
    hapus_semua_penerima: ['penerima', 'menghapus semua penerima'],
    impor_penerima: ['penerima', 'mengimpor penerima'],
    distribusi_manual: ['penerima', 'menandai sudah diambil (manual)'],
    batal_distribusi: ['penerima', 'membatalkan pengambilan'],
    scan_distribusi: ['penerima', 'memindai QR penerima'],
    ubah_tracking: ['tracking', 'mengubah tahap tracking'],
    reset_tracking: ['tracking', 'mereset tracking'],
    mulai_periode: ['rekap', 'memulai periode baru'],
    ubah_periode: ['rekap', 'mengubah periode'],
    hapus_periode: ['rekap', 'menghapus periode'],
    reset_uji: ['rekap', 'mereset data uji'],
    login_berhasil: ['akun', 'berhasil login'],
    login_gagal: ['akun', 'gagal login'],
    '2fa_aktif': ['akun', 'mengaktifkan Authenticator'],
    '2fa_gagal': ['akun', 'salah memasukkan kode Authenticator'],
    '2fa_reset': ['akun', 'Authenticator direset'],
    admin_aktif: ['akun', 'akun admin diaktifkan'],
    admin_nonaktif: ['akun', 'akun admin dinonaktifkan'],
    undangan_dibuat: ['akun', 'membuat undangan admin'],
    undangan_dibatalkan: ['akun', 'membatalkan undangan admin'],
    undangan_dipakai: ['akun', 'menerima undangan dan mendaftar']
  };
  var IKON = { hewan: '\uD83D\uDC04', penerima: '\uD83C\uDFAB', tracking: '\uD83D\uDCCD', rekap: '\uD83D\uDCCA', akun: '\uD83D\uDD10' };
  var WARNA = { hewan: '#c8922a', penerima: '#5b9cf6', tracking: '#3fb97a', rekap: '#a78bfa', akun: '#f0883e' };
  var BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

  var kategori = 'semua', rows = [], punyaLagi = false, sudahDilihat = 0, sedangMuat = false;

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function simpanLihat(id) { try { localStorage.setItem(KUNCI, String(id)); } catch (e) { /* abaikan */ } }
  function bacaLihat() {
    try { var v = localStorage.getItem(KUNCI); return v === null ? null : parseInt(v, 10) || 0; } catch (e) { return null; }
  }

  function rel(d, sekarang) {
    var s = Math.max(0, Math.floor(((sekarang || Date.now()) - d.getTime()) / 1000));
    if (s < 60) return 'baru saja';
    if (s < 3600) return Math.floor(s / 60) + ' mnt';
    if (s < 86400) return Math.floor(s / 3600) + ' jam';
    if (s < 7 * 86400) return Math.floor(s / 86400) + ' hari';
    if (s < 30 * 86400) return Math.floor(s / (7 * 86400)) + ' mg';
    return Math.floor(s / (30 * 86400)) + ' bln';
  }

  function waktuLengkap(d) {
    var p = function (n) { return (n < 10 ? '0' : '') + n; };
    return d.getDate() + ' ' + BULAN[d.getMonth()] + ' ' + d.getFullYear() + ', ' + p(d.getHours()) + '.' + p(d.getMinutes());
  }

  function kelompok(d, sekarang) {
    var now = new Date(sekarang || Date.now());
    var awal = new Date(now.getFullYear(), now.getMonth(), now.getDate()).getTime();
    var t = d.getTime();
    if (t >= awal) return 'Hari ini';
    if (t >= awal - 86400000) return 'Kemarin';
    if (t >= awal - 7 * 86400000) return '7 hari terakhir';
    if (t >= awal - 30 * 86400000) return '30 hari terakhir';
    return 'Lebih lama';
  }

  function item(a) {
    var info = AKSI[a.aksi] || ['semua', String(a.aksi || '').replace(/_/g, ' ')];
    var kat = info[0];
    var d = a.created_at ? new Date(a.created_at) : null;
    var baru = a.id > sudahDilihat;
    return '<div class="kq-n-item' + (baru ? ' baru' : '') + '">' +
      '<div class="kq-n-ico" style="background:' + (WARNA[kat] || '#666') + '22;border-color:' + (WARNA[kat] || '#666') + '55;">' + (IKON[kat] || '\uD83D\uDD14') + '</div>' +
      '<div class="kq-n-txt">' +
        '<div><b>' + esc(a.aktor || 'sistem') + '</b> ' + esc(info[1]) +
          (a.detail ? ' <span class="kq-n-det">' + esc(a.detail) + '</span>' : '') +
          (d ? ' <span class="kq-n-rel">' + esc(rel(d)) + '</span>' : '') + '</div>' +
        (a.alasan ? '<div class="kq-n-alasan">Alasan: ' + esc(a.alasan) + '</div>' : '') +
        (d ? '<div class="kq-n-waktu">' + esc(waktuLengkap(d)) + '</div>' : '') +
      '</div>' + (baru ? '<span class="kq-n-dot"></span>' : '') + '</div>';
  }

  function gambarDaftar() {
    var isi = document.getElementById('kq-n-list');
    if (!isi) return;
    if (!rows.length) {
      isi.innerHTML = '<div class="kq-n-kosong">' + (sedangMuat ? 'Memuat\u2026' : 'Belum ada aktivitas.') + '</div>';
      return;
    }
    var html = '', terakhir = '';
    rows.forEach(function (a) {
      var g = a.created_at ? kelompok(new Date(a.created_at)) : 'Lebih lama';
      if (g !== terakhir) { html += '<div class="kq-n-grup">' + g + '</div>'; terakhir = g; }
      html += item(a);
    });
    if (punyaLagi) html += '<div style="padding:10px;text-align:center;"><button type="button" class="kq-n-more" data-aksi="lagi">Muat lebih banyak</button></div>';
    isi.innerHTML = html;
  }

  function gambarKerangka() {
    var panel = document.getElementById('kq-notif-panel');
    panel.innerHTML =
      '<div class="kq-n-head"><strong>Notifikasi</strong>' +
      '<button type="button" class="kq-n-x" data-aksi="tutup" aria-label="Tutup">\u2715</button></div>' +
      '<div class="kq-n-tabs">' + TAB.map(function (t) {
        return '<button type="button" class="kq-n-tab' + (t[0] === kategori ? ' aktif' : '') + '" data-kat="' + t[0] + '">' + esc(t[1]) + '</button>';
      }).join('') + '</div><div id="kq-n-list" class="kq-n-list"></div>';
  }

  async function ambil(tambah) {
    if (sedangMuat) return;
    sedangMuat = true;
    if (!tambah) { rows = []; gambarDaftar(); }
    try {
      var q = '?kategori=' + encodeURIComponent(kategori) + '&limit=20' +
        (tambah && rows.length ? '&before=' + rows[rows.length - 1].id : '');
      var res = await fetch(URL_API + q, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
      var j = await res.json();
      if (!res.ok || !j.success) throw new Error(j.message || 'gagal');
      rows = tambah ? rows.concat(j.data) : j.data;
      punyaLagi = !!j.has_more;
    } catch (e) {
      rows = []; punyaLagi = false;
      var isi = document.getElementById('kq-n-list');
      if (isi) isi.innerHTML = '<div class="kq-n-kosong">Gagal memuat notifikasi.</div>';
      sedangMuat = false;
      return;
    }
    sedangMuat = false;
    gambarDaftar();
  }

  function atur(badge) {
    var el = document.getElementById('kq-bell-badge');
    if (!el) return;
    el.hidden = !badge;
    el.textContent = badge > 99 ? '99+' : String(badge);
  }

  // cek jumlah yang belum dibaca (ringan: limit 1)
  async function cekBadge() {
    if (document.hidden) return;
    try {
      var after = bacaLihat();
      var res = await fetch(URL_API + '?kategori=semua&limit=1' + (after !== null ? '&after=' + after : ''),
        { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
      var j = await res.json();
      if (!res.ok || !j.success) return;
      if (after === null) { simpanLihat(j.terbaru_id || 0); atur(0); return; }
      atur(j.belum_dibaca || 0);
    } catch (e) { /* coba lagi nanti */ }
  }

  async function buka() {
    var panel = document.getElementById('kq-notif-panel');
    var lama = bacaLihat();
    sudahDilihat = lama === null ? 0 : lama;
    kategori = 'semua';
    gambarKerangka();
    panel.hidden = false;
    await ambil(false);
    var maks = rows.length ? rows[0].id : sudahDilihat;
    if (maks > sudahDilihat) simpanLihat(maks);
    atur(0);
  }

  function tutup() { var p = document.getElementById('kq-notif-panel'); if (p) p.hidden = true; }

  function pasang() {
    var tombol = document.getElementById('kq-bell');
    var panel = document.getElementById('kq-notif-panel');
    if (!tombol || !panel) return;

    var css = document.createElement('style');
    css.textContent =
      '.kq-bell{position:relative;width:38px;height:38px;border-radius:50%;border:1px solid var(--border2,#2a3140);background:var(--bg3,#1a2030);color:var(--text2,#aab);display:flex;align-items:center;justify-content:center;cursor:pointer}' +
      '.kq-bell:hover{color:var(--gold,#c8922a)}' +
      '.kq-bell-badge{position:absolute;top:-4px;right:-4px;min-width:18px;height:18px;padding:0 5px;border-radius:9px;background:#e5484d;color:#fff;font-size:10px;font-weight:800;display:flex;align-items:center;justify-content:center;box-sizing:border-box}' +
      '.kq-bell-badge[hidden]{display:none}' +
      '.kq-notif{position:absolute;right:0;top:48px;width:420px;max-width:calc(100vw - 24px);max-height:75vh;display:flex;flex-direction:column;background:var(--bg2,#11151d);border:1px solid var(--border2,#2a3140);border-radius:14px;box-shadow:0 12px 40px rgba(0,0,0,.5);z-index:1500;overflow:hidden}' +
      '.kq-notif[hidden]{display:none}' +
      '.kq-n-head{display:flex;justify-content:space-between;align-items:center;padding:14px 16px 8px;font-size:16px;color:var(--text,#fff)}' +
      '.kq-n-x{background:none;border:0;color:var(--text3,#889);font-size:16px;cursor:pointer;padding:4px 8px;border-radius:6px}' +
      '.kq-n-x:hover{background:var(--bg3,#1a2030);color:var(--text,#fff)}' +
      '.kq-n-tabs{display:flex;gap:8px;padding:6px 16px 12px;overflow-x:auto;scrollbar-width:none}' +
      '.kq-n-tab{flex:none;padding:7px 14px;border-radius:18px;border:0;background:var(--bg3,#1a2030);color:var(--text2,#aab);font-size:12px;font-weight:700;cursor:pointer}' +
      '.kq-n-tab.aktif{background:var(--text,#fff);color:var(--bg,#0b0f16)}' +
      '.kq-n-list{overflow-y:auto;padding-bottom:8px}' +
      '.kq-n-grup{padding:12px 16px 6px;font-size:13px;font-weight:800;color:var(--text,#fff)}' +
      '.kq-n-item{position:relative;display:flex;gap:12px;align-items:flex-start;padding:10px 16px}' +
      '.kq-n-item.baru{background:rgba(91,156,246,.07)}' +
      '.kq-n-ico{flex:none;width:40px;height:40px;border-radius:50%;border:1px solid;display:flex;align-items:center;justify-content:center;font-size:18px}' +
      '.kq-n-txt{flex:1;min-width:0;font-size:13px;line-height:1.45;color:var(--text2,#cfd3dc);word-break:break-word}' +
      '.kq-n-txt b{color:var(--text,#fff)}' +
      '.kq-n-det{color:var(--text,#fff);font-weight:600}' +
      '.kq-n-rel{color:var(--text3,#889)}' +
      '.kq-n-alasan{font-size:12px;color:var(--gold2,#e0b050);margin-top:2px}' +
      '.kq-n-waktu{font-size:11px;color:var(--text3,#889);margin-top:2px}' +
      '.kq-n-dot{flex:none;width:8px;height:8px;border-radius:50%;background:#5b9cf6;margin-top:16px}' +
      '.kq-n-kosong{padding:32px 16px;text-align:center;color:var(--text3,#889);font-size:13px}' +
      '.kq-n-more{padding:7px 16px;border-radius:8px;border:1px solid var(--border2,#2a3140);background:var(--bg3,#1a2030);color:var(--text2,#aab);font-size:12px;font-weight:700;cursor:pointer}' +
      '@media(max-width:600px){.kq-notif{position:fixed;left:8px;right:8px;top:64px;width:auto;max-width:none}}';
    document.head.appendChild(css);

    tombol.addEventListener('click', function (e) {
      e.stopPropagation();
      if (panel.hidden) buka(); else tutup();
    });
    panel.addEventListener('click', function (e) {
      e.stopPropagation();
      var t = e.target.closest('[data-kat],[data-aksi]');
      if (!t) return;
      if (t.dataset.aksi === 'tutup') return tutup();
      if (t.dataset.aksi === 'lagi') return ambil(true);
      if (t.dataset.kat) {
        kategori = t.dataset.kat;
        panel.querySelectorAll('.kq-n-tab').forEach(function (b) { b.classList.toggle('aktif', b === t); });
        ambil(false);
      }
    });
    document.addEventListener('click', tutup);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') tutup(); });

    cekBadge();
    setInterval(cekBadge, 30000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) cekBadge(); });
  }

  window.KQNotif = { _rel: rel, _kelompok: kelompok, _esc: esc };
  if (typeof document !== 'undefined' && document.getElementById) pasang();
})();
