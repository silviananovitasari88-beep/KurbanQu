/* Stok: edit, hapus, pulihkan, reset uji coba. Muat setelah admin.js. */
(function () {
  'use strict';

  var API = '/admin/api/stok';
  var DATA = null;
  var tampilDihapus = false;
  var editingId = null;

  function esc(s) {
    return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;')
      .replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }
  function csrf() {
    var m = document.querySelector('meta[name="csrf-token"]');
    return m ? m.content : '';
  }
  function notify(msg, type) {
    if (window.KQ) { window.KQ.toast(msg, type || 'info'); return; }
    if (typeof window.toast === 'function') { window.toast(msg, type || 'info'); return; }
    var t = document.createElement('div');
    t.textContent = msg;
    t.style.cssText = 'position:fixed;bottom:24px;left:50%;transform:translateX(-50%);z-index:99999;padding:10px 18px;border-radius:10px;font-size:13px;font-weight:600;color:#fff;background:' +
      (type === 'error' ? '#c0392b' : '#2e7d32') + ';box-shadow:0 6px 20px rgba(0,0,0,.4)';
    document.body.appendChild(t);
    setTimeout(function () { t.remove(); }, 3200);
  }

  function call(method, url, body) {
    return fetch(url, {
      method: method,
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() },
      body: body ? JSON.stringify(body) : undefined
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (j) {
        if (!r.ok || !j.success) throw new Error(j.message || (j.errors && Object.values(j.errors)[0][0]) || 'Permintaan gagal');
        return j;
      });
    });
  }

  // angka ringkasan
  function setText(id, v) { var e = document.getElementById(id); if (e) e.textContent = v; }
  function applyCounters(d) {
    var sisa = d.stok_tersedia || 0, masuk = d.total_masuk || 0, keluar = d.total_keluar || 0;
    setText('dash-stok-angka', sisa);
    setText('dash-stok-detail', '(Total Masuk: ' + masuk + ' · Sudah Diambil: ' + keluar + ')');
    setText('s-stok', sisa);
    setText('s-stok-sub', 'Masuk: ' + masuk + ' · Keluar: ' + keluar);
    setText('topbar-stok-num', sisa);
    setText('badge-stok-sidebar', sisa);
    setText('mstok-sisa', sisa);
    setText('mstok-masuk', masuk);
    setText('mstok-keluar', keluar);
    var dd = document.getElementById('dist-stok-display');
    if (dd) dd.innerHTML = sisa + ' <span style="font-size:12px;font-weight:500;color:var(--text3);">paket</span>';
    var w = document.getElementById('scanner-stok-warning');
    if (w) w.style.display = sisa <= 0 ? 'flex' : 'none';
  }

  // toolbar filter dan reset
  function ensureToolbar() {
    var list = document.getElementById('mstok-riwayat-list');
    if (!list) return null;
    list.style.maxHeight = '280px';
    var bar = document.getElementById('mstok-crud-bar');
    if (!bar) {
      bar = document.createElement('div');
      bar.id = 'mstok-crud-bar';
      bar.style.cssText = 'display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:8px;flex-wrap:wrap;';
      bar.innerHTML =
        '<label style="font-size:11px;color:var(--text3);display:inline-flex;align-items:center;gap:6px;cursor:pointer;">' +
          '<input type="checkbox" id="mstok-show-del"> Tampilkan yang dihapus</label>' +
        '<button id="mstok-reset-uji" class="btn btn-ghost btn-sm" style="font-size:11px;color:var(--red);display:none;">🧪 Reset Uji Coba</button>';
      list.parentNode.insertBefore(bar, list);
      bar.querySelector('#mstok-show-del').addEventListener('change', function (e) {
        tampilDihapus = e.target.checked; render();
      });
      bar.querySelector('#mstok-reset-uji').addEventListener('click', resetUji);
    }
    var rb = document.getElementById('mstok-reset-uji');
    if (rb) rb.style.display = DATA && DATA.mode_uji ? '' : 'none';
    return list;
  }

  var TIPE = {
    masuk:       { l: 'Masuk',   c: 'var(--blue)',  bg: 'rgba(91,156,246,0.12)',  s: '+' },
    keluar:      { l: 'Keluar',  c: 'var(--amber)', bg: 'rgba(232,184,75,0.12)',  s: '−' },
    batal:       { l: 'Batal',   c: 'var(--green)', bg: 'rgba(78,203,113,0.12)',  s: '+' },
    penyesuaian: { l: 'Koreksi', c: '#a09cf8',      bg: 'rgba(160,156,248,0.12)', s: '±' }
  };
  var BTN = 'border:1px solid var(--border);background:var(--bg3);color:var(--text2);border-radius:6px;padding:3px 7px;font-size:11px;cursor:pointer;';

  function rowHtml(l) {
    var t = TIPE[l.tipe] || TIPE.masuk;
    var diganti = l.dibatalkan && l.alasan_batal === 'Diganti oleh edit';
    var waktu = l.created_at ? String(l.created_at).slice(0, 16) : '—';
    var sign = l.tipe === 'penyesuaian' ? (l.delta >= 0 ? '+' : '−') : t.s;
    var ket = l.keterangan || (l.tipe === 'masuk' ? 'Penambahan stok' : 'Pengambilan daging');
    var redup = l.dibatalkan ? 'opacity:.5;' : '';
    var coret = l.dibatalkan ? 'text-decoration:line-through;' : '';

    if (editingId === l.id) {
      return '<div data-id="' + l.id + '" style="display:flex;align-items:center;gap:6px;padding:9px 12px;border-bottom:1px solid var(--border);background:var(--bg4);flex-wrap:wrap;">' +
        '<input type="number" min="1" id="edit-jml" value="' + l.jumlah + '" style="width:80px;padding:5px 8px;font-size:12px;background:var(--bg3);border:1px solid var(--border);color:var(--text);border-radius:6px;">' +
        '<input type="text" id="edit-ket" value="' + esc(l.keterangan || '') + '" maxlength="150" placeholder="Keterangan" style="flex:1;min-width:120px;padding:5px 8px;font-size:12px;background:var(--bg3);border:1px solid var(--border);color:var(--text);border-radius:6px;">' +
        '<button data-act="simpan" style="' + BTN + 'background:var(--gold);color:#1a1000;border-color:var(--gold);font-weight:700;">Simpan</button>' +
        '<button data-act="batal-edit" style="' + BTN + '">Batal</button></div>';
    }

    var aksi = '';
    if (!l.dibatalkan && l.bisa_ubah) {
      aksi = '<button data-act="edit" title="Ubah" style="' + BTN + '">✏️</button> ' +
             '<button data-act="hapus" title="Hapus" style="' + BTN + '">🗑️</button>';
    } else if (l.dibatalkan && !diganti) {
      aksi = '<button data-act="pulihkan" style="' + BTN + 'color:var(--green);">↩ Pulihkan</button>';
    }
    var sub = l.dibatalkan
      ? '<span style="color:var(--red);">' + (diganti ? 'Diganti oleh edit' : 'Dihapus' + (l.alasan_batal ? ': ' + esc(l.alasan_batal) : '')) + '</span>'
      : 'Sisa setelahnya: <strong style="color:var(--gold);">' + (l.stok_sesudah == null ? '—' : l.stok_sesudah) + '</strong> paket' +
        (l.diganti_dari ? ' · <em>hasil edit</em>' : '');

    return '<div data-id="' + l.id + '" style="display:flex;align-items:center;gap:10px;padding:9px 12px;border-bottom:1px solid var(--border);font-size:12px;' + redup + '">' +
      '<span style="background:' + t.bg + ';color:' + t.c + ';padding:2px 7px;border-radius:6px;font-size:10px;font-weight:700;white-space:nowrap;">' +
        sign + ' ' + l.jumlah + ' (' + t.l + ')</span>' +
      '<div style="flex:1;min-width:0;"><div style="font-weight:600;color:var(--text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;' + coret + '" title="' + esc(ket) + '">' + esc(ket) + '</div>' +
      '<div style="font-size:10px;color:var(--text3);">' + sub + '</div></div>' +
      '<div style="display:flex;flex-direction:column;align-items:flex-end;gap:4px;">' +
        '<div style="font-size:10px;color:var(--text3);white-space:nowrap;">' + esc(waktu) + '</div>' +
        (aksi ? '<div style="display:flex;gap:4px;">' + aksi + '</div>' : '') + '</div></div>';
  }

  function render() {
    if (!DATA) return;
    applyCounters(DATA);
    var list = ensureToolbar();
    if (!list) return;
    var rows = (DATA.riwayat || []).filter(function (l) { return tampilDihapus || !l.dibatalkan; });
    list.innerHTML = rows.length
      ? rows.map(rowHtml).join('')
      : '<div class="empty-state" style="padding:16px;font-size:12px;"><div class="empty-ico" style="font-size:20px;">📦</div>Belum ada riwayat mutasi stok. Tambahkan stok pertama!</div>';
    var ed = list.querySelector('#edit-jml');
    if (ed) { ed.focus(); ed.select(); }
  }

  function setData(d) { DATA = d; render(); }

  function refresh() {
    return fetch(API, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) { if (j && j.success && j.data) setData(j.data); })
      .catch(function () {});
  }

  // aksi
  function aksi(promise, ok) {
    return promise.then(function (j) {
      if (j.data) setData(j.data); else refresh();
      notify(j.message || ok || 'Berhasil', 'success');
    }).catch(function (e) { notify(e.message, 'error'); });
  }

  function resetUji() {
    KQ.open({
      icon: 'flask', danger: true, title: 'Reset stok uji coba?',
      message: 'Semua riwayat stok dihapus permanen dan stok kembali 0.',
      fields: [{ name: 'konfirmasi', label: 'Ketik RESET untuk konfirmasi', phrase: 'RESET', placeholder: 'RESET' }],
      okText: 'Reset stok'
    }).then(function (v) {
      if (!v) return;
      editingId = null;
      aksi(call('POST', API + '/reset-uji', { konfirmasi: 'RESET' }));
    });
  }

  document.addEventListener('click', function (ev) {
    var btn = ev.target.closest && ev.target.closest('#mstok-riwayat-list [data-act]');
    if (!btn) return;
    var row = btn.closest('[data-id]');
    var id = row ? parseInt(row.getAttribute('data-id'), 10) : 0;
    var act = btn.getAttribute('data-act');

    if (act === 'edit')        { editingId = id; render(); }
    else if (act === 'batal-edit') { editingId = null; render(); }
    else if (act === 'simpan') {
      var jml = parseInt(document.getElementById('edit-jml').value, 10);
      var ket = document.getElementById('edit-ket').value.trim();
      if (!jml || jml < 1) { notify('Jumlah minimal 1', 'error'); return; }
      editingId = null;
      aksi(call('PUT', API + '/mutasi/' + id, { jumlah: jml, keterangan: ket }));
    }
    else if (act === 'hapus') {
      KQ.open({
        icon: 'trash', danger: true, title: 'Hapus entri stok?',
        message: 'Entri disembunyikan dari perhitungan. Bisa dipulihkan lagi dari riwayat.',
        fields: [{ name: 'alasan', label: 'Alasan (opsional)', placeholder: 'Contoh: salah input', maxlength: 150 }],
        okText: 'Hapus'
      }).then(function (v) {
        if (!v) return;
        aksi(call('DELETE', API + '/mutasi/' + id, { alasan: v.alasan || '' }));
      });
    }
    else if (act === 'pulihkan') {
      aksi(call('POST', API + '/mutasi/' + id + '/pulihkan'));
    }
  });

  // render ulang daftar setelah admin.js selesai merender
  var _fetch = window.fetch.bind(window);
  window.fetch = function (input, init) {
    var url = typeof input === 'string' ? input : (input && input.url) || '';
    var p = _fetch(input, init);
    if (url.indexOf(API) === 0 && !(init && init._stokCrud)) {
      p.then(function (res) {
        return res.clone().json().then(function (j) {
          if (j && j.data && j.data.riwayat) setTimeout(function () { setData(j.data); }, 30);
        });
      }).catch(function () {});
    }
    return p;
  };

  // segarkan tiap 8 dtk saat modal terbuka, 20 dtk di latar
  setInterval(function () {
    if (document.hidden) return;
    var m = document.getElementById('modal-tambah-stok');
    if (m && m.classList.contains('open') && editingId === null) refresh();
  }, 8000);
  setInterval(function () { if (!document.hidden && editingId === null) refresh(); }, 20000);

  // saat modal dibuka
  var _open = window.openModalTambahStok;
  if (typeof _open === 'function') {
    window.openModalTambahStok = function () {
      var r = _open.apply(this, arguments);
      editingId = null;
      setTimeout(function () { ensureToolbar(); refresh(); }, 50);
      return r;
    };
  }

  refresh();
})();