// login.js — KurbanQu: password -> kode Authenticator -> (aktivasi 2FA)

const eyeIcon = `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
  <path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7z"/>
  <circle cx="12" cy="12" r="3"/>
</svg>`;

const eyeOffIcon = `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
  <path d="M17.94 17.94A10.94 10.94 0 0 1 12 19c-7 0-11-7-11-7a18.5 18.5 0 0 1 4.22-5.06M9.9 4.24A10.94 10.94 0 0 1 12 5c7 0 11 7 11 7a18.5 18.5 0 0 1-2.16 3.19M14.12 14.12a3 3 0 1 1-4.24-4.24"/>
  <path d="M1 1l22 22"/>
</svg>`;

const $ = (id) => document.getElementById(id);

// ---- Tampilkan/sembunyikan password ----
(() => {
  const btn = $('togglePass');
  const input = $('password');
  let visible = false;

  btn.addEventListener('click', () => {
    visible = !visible;
    input.type = visible ? 'text' : 'password';
    btn.innerHTML = visible ? eyeOffIcon : eyeIcon;
    btn.setAttribute('aria-label', visible ? 'Sembunyikan password' : 'Tampilkan password');
  });
})();

// ---- Tahap tampilan ----
const panels = {
  login:    $('loginForm'),
  code:     $('codeForm'),
  setup:    $('setupForm'),
  recovery: $('recoveryBox')
};

const copy = {
  login:    ['Selamat Datang Kembali', 'Masukkan kredensial Anda untuk mengakses akun.'],
  code:     ['Verifikasi Dua Langkah', 'Masukkan kode 6 digit dari aplikasi Google Authenticator.'],
  setup:    ['Aktifkan Authenticator', 'Scan QR dengan Google Authenticator, lalu masukkan kode 6 digit yang muncul.'],
  recovery: ['Simpan Kode Cadangan', 'Kode ini hanya tampil sekali. Simpan di tempat aman, dipakai bila HP hilang.']
};

let redirectTo = '/admin/dashboard';
let pakaiCadangan = false;

function replay(el) {
  el.style.animation = 'none';
  void el.offsetHeight;
  el.style.animation = '';
}

function msg(text) {
  const m = $('msg');
  m.textContent = text || '';
  m.classList.toggle('show', !!text);
}

function show(name) {
  Object.entries(panels).forEach(([k, el]) => el.classList.toggle('hidden', k !== name));
  $('formTitle').textContent    = copy[name][0];
  $('formSubtitle').textContent = copy[name][1];
  msg('');
  replay(panels[name]);

  const first = panels[name].querySelector('input');
  if (first) first.focus();
}

// ---- Kirim ke server ----
async function post(url, body) {
  try {
    const res = await fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
      },
      body: JSON.stringify(body)
    });
    const data = await res.json().catch(() => ({}));
    return { ok: res.ok, status: res.status, data };
  } catch (err) {
    return { ok: false, status: 0, data: {} };
  }
}

function gagal(r) {
  if (r.data.restart) show('login');

  msg(r.data.message
    || (r.status === 419 ? 'Halaman kedaluwarsa. Muat ulang lalu coba lagi.'
    : r.status === 0 ? 'Tidak bisa terhubung ke server. Periksa koneksi Anda.'
    : 'Terjadi kesalahan. Coba lagi.'));
}

// Cegah kirim ganda saat menunggu respons
async function handle(e, fn) {
  e.preventDefault();
  const btn = e.target.querySelector('button[type="submit"]');
  btn.disabled = true;
  msg('');
  try {
    await fn();
  } finally {
    btn.disabled = false;
  }
}

async function salin(teks, btn) {
  try {
    await navigator.clipboard.writeText(teks);
  } catch (err) {
    // Fallback untuk koneksi tanpa HTTPS
    const t = document.createElement('textarea');
    t.value = teks;
    document.body.appendChild(t);
    t.select();
    document.execCommand('copy');
    t.remove();
  }
  const lama = btn.textContent;
  btn.textContent = 'Tersalin';
  setTimeout(() => { btn.textContent = lama; }, 1500);
}

// ---- Langkah 1: password ----
$('loginForm').addEventListener('submit', (e) => handle(e, async () => {
  const username = $('username').value.trim();
  const password = $('password').value;
  if (!username || !password) return msg('Username dan password wajib diisi.');

  const r = await post('/auth/login', { username, password });
  if (!r.ok) return gagal(r);

  $('password').value = '';
  if (r.data.next === 'setup') {
    await mulaiSetup();
  } else {
    show('code');
  }
}));

// ---- Langkah 2: kode ----
$('codeForm').addEventListener('submit', (e) => handle(e, async () => {
  const code = $('code').value.trim();
  if (!code) return msg('Masukkan kodenya dulu.');

  const r = await post('/auth/2fa', { code });
  if (!r.ok) {
    $('code').value = '';
    return gagal(r);
  }
  window.location.href = r.data.redirect ?? '/admin/dashboard';
}));

$('useRecovery').addEventListener('click', (e) => {
  e.preventDefault();
  pakaiCadangan = !pakaiCadangan;

  const c = $('code');
  c.value = '';
  c.maxLength = pakaiCadangan ? 9 : 6;
  c.inputMode = pakaiCadangan ? 'text' : 'numeric';
  c.placeholder = pakaiCadangan ? 'xxxx-xxxx' : '6 digit kode Authenticator';
  e.target.textContent = pakaiCadangan ? 'Pakai kode Authenticator' : 'Pakai kode cadangan';
  msg('');
  c.focus();
});

// ---- Aktivasi Authenticator ----
async function mulaiSetup() {
  let res;
  try {
    res = await fetch('/auth/2fa/setup', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } });
  } catch (err) {
    return gagal({ status: 0, data: {} });
  }
  const data = await res.json().catch(() => ({}));
  if (!res.ok) return gagal({ status: res.status, data });

  $('qrBox').innerHTML = data.qr_svg;   // SVG dibuat server sendiri
  $('secretText').textContent = data.secret;
  show('setup');
}

$('setupForm').addEventListener('submit', (e) => handle(e, async () => {
  const code = $('setupCode').value.trim();
  if (!code) return msg('Masukkan kode dari aplikasi dulu.');

  const r = await post('/auth/2fa/setup', { code });
  if (!r.ok) {
    $('setupCode').value = '';
    return gagal(r);
  }

  redirectTo = r.data.redirect ?? '/admin/dashboard';
  $('codeList').innerHTML = '';
  r.data.recovery_codes.forEach((k) => {
    const li = document.createElement('li');
    li.textContent = k;
    $('codeList').appendChild(li);
  });
  show('recovery');
}));

$('copySecret').addEventListener('click', (e) => salin($('secretText').textContent, e.target));

$('copyCodes').addEventListener('click', (e) => {
  const semua = [...$('codeList').children].map((li) => li.textContent).join('\n');
  salin(semua, e.target);
});

$('doneBtn').addEventListener('click', () => { window.location.href = redirectTo; });

document.querySelectorAll('[data-back]').forEach((a) => {
  a.addEventListener('click', (e) => {
    e.preventDefault();
    show('login');
  });
});

show('login');
