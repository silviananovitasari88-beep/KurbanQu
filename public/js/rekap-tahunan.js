/* Rekap & statistik per periode, data dari database. Muat setelah admin.js. */
(function () {
  'use strict';

  var CSRF = function () {
    var m = document.querySelector('meta[name="csrf-token"]');
    return m ? m.content : '';
  };

  function esc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  function notify(msg, type) {
    if (window.KQ) window.KQ.toast(msg, type || 'info');
    else if (typeof window.toast === 'function') window.toast(msg, type || 'info');
    else alert(msg);
  }

  // alasan wajib untuk aksi hapus
  window.__alasanAudit = null;
  var _fetch = window.fetch.bind(window);
  window.fetch = function (input, init) {
    init = init || {};
    var url = typeof input === 'string' ? input : (input && input.url) || '';
    var method = String(init.method || 'GET').toUpperCase();
    var perluHeader = url.indexOf('/admin/api/') === 0 || url.indexOf('/simpan-penerima') === 0;
    if (window.__alasanAudit && perluHeader && method !== 'GET') {
      init.headers = Object.assign({}, init.headers || {}, {
        'X-Alasan': encodeURIComponent(window.__alasanAudit)
      });
    }
    var hasil = _fetch(input, init);
    if (method !== 'GET' && url.indexOf('/admin/api/') === 0 && url.indexOf('/admin/api/rekap') !== 0 &&
        typeof window.refreshRekapTren === 'function') {
      hasil.then(function () { window.refreshRekapTren(); }, function () {});
    }
    var m = url.match(/^\/admin\/api\/distribusi\/([^/]+)\/(manual|batalkan)/);
    if (m && method === 'POST') hasil.then(function (r) { sinkronDistribusi(m[2], init, r); }, function () {});
    return hasil;
  };

  // samakan status ambil di tabel distribusi, daftar penerima, dan dashboard
  async function sinkronDistribusi(aksi, init, res) {
    try {
      var j = await res.clone().json();
      if (!j.success) return;
      var nkk = '';
      try { nkk = String(JSON.parse(init.body).warga_no_kk || '').replace(/\D/g, ''); } catch (e) {}
      var metode = '';
      try { metode = JSON.parse(init.body).metode || ''; } catch (e) {}
      if (nkk && typeof loadPenerima === 'function') {
        var p = loadPenerima().find(function (x) { return String(x.nkk || '').replace(/\D/g, '') === nkk; });
        if (p) {
          var key = String(p.id_penerima);
          if (aksi === 'manual') {
            penerimaClaimedSet.add(key);
            penerimaClaimMethod[key] = metode === 'QR' ? 'QR' : 'Manual';
          } else {
            penerimaClaimedSet.delete(key);
            delete penerimaClaimMethod[key];
          }
          savePenerimaDistState();
        }
      }
      if (typeof refreshDistribusiSnapshot === 'function') await refreshDistribusiSnapshot();
      if (typeof updateDistStats === 'function') updateDistStats();
      if (typeof renderDashboard === 'function') renderDashboard();
      if (currentPage === 'tabel' && typeof renderTabelDistribusi === 'function') renderTabelDistribusi();
      if (currentPage === 'upload' && typeof renderPenerimaPage === 'function') renderPenerimaPage();
    } catch (e) { /* tidak mengganggu alur utama */ }
  }

  // confirm bawaan jadi pop-up + alasan
  function pasangGuard() {
    if (!window.KQ) return;
    KQ.guard('deleteHewan',       { title: 'Hapus data hewan?',          okText: 'Hapus',       danger: true, icon: 'trash', reason: true });
    KQ.guard('deleteWarga',       { title: 'Hapus data penerima?',       okText: 'Hapus',       danger: true, icon: 'trash', reason: true, skipFirstLine: true });
    KQ.guard('clearAllPenerima',  { title: 'Hapus semua penerima?',      okText: 'Hapus semua', danger: true, icon: 'trash', reason: true });
    KQ.guard('logout',            { title: 'Keluar dari akun?',          okText: 'Keluar',      icon: 'logout' });
    KQ.guard('submitKoreksiStokAction', { title: 'Setel ulang stok?',    okText: 'Setel ulang', icon: 'edit' });
  }
  pasangGuard();

  // impor: alasan hanya untuk mode ganti seluruh daftar
  (function () {
    var asli = window.importConfirm;
    if (typeof asli !== 'function' || !window.KQ) return;
    window.importConfirm = function () {
      var self = this, args = arguments;
      var mode = document.querySelector('input[name="import-mode"]:checked');
      if (mode && mode.value === 'replace') {
        KQ.open({
          icon: 'edit', danger: true, title: 'Ganti seluruh daftar?',
          message: 'Daftar penerima periode ini akan diganti dengan isi file.',
          fields: [{ name: 'alasan', label: 'Alasan (tercatat di riwayat)', required: true, placeholder: 'Contoh: salah unggah file', maxlength: 150 }],
          okText: 'Ganti daftar'
        }).then(function (v) {
          if (!v) return;
          window.__alasanAudit = v.alasan;
          try { asli.apply(self, args); } finally { window.__alasanAudit = null; }
        });
        return;
      }
      return asli.apply(this, arguments);
    };
  })();

  // rekap per periode
  var REKAP_DATA = [];
  var REKAP_SEL = null;
  var MODE_UJI = false;
  var AUDIT_LIMIT = 20;
  var AUDIT_ID = null;

  if (window.PAGE_TITLES) {
    window.PAGE_TITLES.rekap = ['Rekap & Statistik', 'Ringkasan pelaksanaan kurban per periode'];
  }

  function getJson(url) {
    return _fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.json(); });
  }

  // rentang tahun mengikuti data
  var TREND_YEARS = [];
  var lastSig = null;

  function setTrendYears(rows) {
    var ys = rows.map(function (p) { return parseInt(p.tahun, 10); }).filter(function (n) { return isFinite(n); });
    TREND_YEARS = [];
    if (!ys.length) return;
    var lo = Math.min.apply(null, ys), hi = Math.max.apply(null, ys);
    if (hi - lo > 9) lo = hi - 9;               // maksimal 10 tahun terakhir
    for (var y = lo; y <= hi; y++) TREND_YEARS.push(String(y));
  }
  function rentang() {
    if (!TREND_YEARS.length) return '';
    var a = TREND_YEARS[0], b = TREND_YEARS[TREND_YEARS.length - 1];
    return ' (' + (a === b ? a : a + '–' + b) + ')';
  }
  function niceStep(x) {
    var steps = [1, 2, 5], mag = 1;
    for (;;) {
      for (var i = 0; i < steps.length; i++) if (steps[i] * mag >= x) return steps[i] * mag;
      mag *= 10;
    }
  }

  function trendSvg(series, unit, minMax) {
    var width = 760, height = 228, left = 90, right = 744, top = 32, bottom = 178;
    var plotWidth = right - left, plotHeight = bottom - top;
    var n = TREND_YEARS.length;
    var values = [];
    series.forEach(function (item) {
      item.values.forEach(function (value) {
        if (typeof value === 'number' && isFinite(value)) values.push(value);
      });
    });
    var maxValue = Math.max.apply(null, [minMax || 4].concat(values));
    var tickStep = niceStep(maxValue / 4);
    var maxY = Math.ceil(maxValue / tickStep) * tickStep;
    var glowId = 'trendGlow-' + unit.toLowerCase();
    var xAt = function (index) { return n < 2 ? (left + right) / 2 : left + plotWidth * index / (n - 1); };
    var yAt = function (value) { return bottom - value / maxY * plotHeight; };
    var grid = '';
    for (var value = 0; value <= maxY; value += tickStep) {
      var y = yAt(value);
      grid += '<line x1="' + left + '" y1="' + y + '" x2="' + right + '" y2="' + y + '" stroke="rgba(255,255,255,.10)" stroke-dasharray="4 5"/>' +
        '<text x="' + (left - 10) + '" y="' + (y + 4) + '" text-anchor="end" fill="var(--text2)" font-size="11">' + value + '</text>';
    }

    var xLabels = TREND_YEARS.map(function (year, index) {
      return '<text x="' + xAt(index) + '" y="' + (bottom + 24) + '" text-anchor="middle" fill="var(--text2)" font-size="11">' + year + '</text>';
    }).join('');
    var paths = '', points = '';
    series.forEach(function (item, seriesIndex) {
      var segment = [];
      function flushSegment() {
        if (segment.length > 1) {
          paths += '<path d="' + segment.map(function (point, index) {
            return (index ? 'L' : 'M') + point.x + ',' + point.y;
          }).join(' ') + '" fill="none" stroke="' + item.color + '" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" filter="url(#' + glowId + ')"/>';
        }
        segment = [];
      }
      item.values.forEach(function (pointValue, index) {
        if (typeof pointValue !== 'number' || !isFinite(pointValue)) {
          flushSegment();
          return;
        }
        var x = xAt(index), y = yAt(pointValue);
        var pointX = x + (series.length > 1 ? (seriesIndex - (series.length - 1) / 2) * 5 : 0);
        segment.push({ x: x, y: y });
        var labelWidth = Math.max(26, String(pointValue).length * 8 + 10);
        var offset = series.length > 1 ? (seriesIndex - (series.length - 1) / 2) * 20 : 0;
        var labelX = Math.max(left + labelWidth / 2, Math.min(right - labelWidth / 2, x + offset));
        var labelY = Math.max(5, y - 23 - (series.length > 1 && seriesIndex === 1 ? 9 : 0));
        points += '<g class="trend-point" tabindex="0" role="img" aria-label="' +
          esc(TREND_YEARS[index] + ': ' + item.label + ', ' + pointValue + ' ' + unit) + '">' +
          '<circle class="trend-hit-area" cx="' + pointX + '" cy="' + y + '" r="13" fill="transparent" pointer-events="all"/>' +
          '<circle class="trend-dot" cx="' + pointX + '" cy="' + y + '" r="4.5" fill="' + item.color + '" stroke="var(--bg2)" stroke-width="2"/>' +
          '<g class="trend-value"><rect x="' + (labelX - labelWidth / 2) + '" y="' + labelY + '" width="' + labelWidth + '" height="19" rx="6" fill="' + item.color + '" opacity=".20"/>' +
          '<text x="' + labelX + '" y="' + (labelY + 13) + '" text-anchor="middle" fill="var(--text)" font-size="11" font-weight="700">' + pointValue + '</text></g></g>';
      });
      flushSegment();
    });

    var css = '.trend-point{cursor:pointer;outline:none}' +
      '.trend-value{opacity:0;transform:translateY(5px);transition:opacity .22s ease,transform .22s ease;pointer-events:none}' +
      '.trend-dot{transform-box:fill-box;transform-origin:center;transition:transform .2s ease}' +
      '.trend-point:hover .trend-value,.trend-point:focus-visible .trend-value,.trend-point--shown .trend-value{opacity:1;transform:translateY(0)}' +
      '.trend-point:hover .trend-dot,.trend-point:focus-visible .trend-dot,.trend-point--shown .trend-dot{transform:scale(1.35)}' +
      '@media(prefers-reduced-motion:reduce){.trend-value,.trend-dot{transition:none}}';

    return '<svg viewBox="0 0 ' + width + ' ' + height + '" style="display:block;width:100%;height:auto;" role="img" aria-label="Grafik tren ' + esc(unit) + '">' +
      '<style>' + css + '</style>' +
      '<defs><filter id="' + glowId + '" x="-30%" y="-30%" width="160%" height="160%"><feGaussianBlur stdDeviation="2.5" result="blur"/><feMerge><feMergeNode in="blur"/><feMergeNode in="SourceGraphic"/></feMerge></filter></defs>' +
      '<text x="12" y="' + (top + plotHeight / 2) + '" text-anchor="middle" fill="var(--text3)" font-size="10" transform="rotate(-90 12 ' + (top + plotHeight / 2) + ')">' + esc(unit) + '</text>' +
      grid + paths + points + xLabels + '</svg>';
  }

  function chartCard(title, subtitle, series, unit, minMax, actions) {
    var legend = series.map(function (item) {
      return '<span style="display:inline-flex;align-items:center;gap:7px;font-size:12px;color:var(--text2);">' +
        '<span style="width:18px;border-top:2px solid ' + item.color + ';display:inline-block;"></span>' + esc(item.label) + '</span>';
    }).join('');
    var ada = series.some(function (s) {
      return s.values.some(function (v) { return typeof v === 'number' && isFinite(v); });
    });
    return '<div class="card" style="margin-bottom:18px;"><div class="card-header" style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">' +
      '<div><div class="card-title">' + esc(title) + '</div><div style="font-size:11px;color:var(--text3);margin-top:4px;">' + esc(subtitle) + '</div></div>' +
      '<span style="font-size:10px;font-weight:700;letter-spacing:.4px;padding:5px 8px;border-radius:20px;background:var(--green-bg);color:var(--green);white-space:nowrap;">DATA REALTIME</span>' + (actions || '') + '</div>' +
      '<div class="card-body" style="padding-top:8px;">' +
      (ada
        ? trendSvg(series, unit, minMax) +
          '<div style="display:flex;justify-content:center;gap:22px;flex-wrap:wrap;margin-top:4px;">' + legend + '</div>' +
          '<div style="font-size:10px;color:var(--text3);text-align:center;margin-top:8px;">Arahkan kursor ke titik untuk melihat angka. Tahun tanpa catatan tidak diplot.</div>'
        : '<div class="empty-state" style="padding:24px;">Belum ada data untuk grafik ini.</div>') +
      '</div></div>';
  }

  function bindTrendPointInteractions(container) {
    // desktop: hover (CSS). layar sentuh: ketuk titik
    var canHover = window.matchMedia && window.matchMedia('(hover: hover)').matches;
    if (canHover) return;
    Array.prototype.forEach.call(container.querySelectorAll('.trend-point'), function (point) {
      point.addEventListener('click', function () {
        var was = point.classList.contains('trend-point--shown');
        Array.prototype.forEach.call(container.querySelectorAll('.trend-point--shown'), function (p) {
          p.classList.remove('trend-point--shown');
        });
        if (!was) point.classList.add('trend-point--shown');
      });
    });
  }

  function trendTeks(list) {
    if (list.length < 2) return '';
    var diff = list[list.length - 1].penerima - list[list.length - 2].penerima;
    var warna = diff > 0 ? 'var(--green)' : diff < 0 ? 'var(--red)' : 'var(--text3)';
    var panah = diff > 0 ? '\u2191' : diff < 0 ? '\u2193' : '\u2192';
    return '<span style="font-size:11px;font-weight:700;color:' + warna + ';margin-left:8px;">' +
      panah + ' ' + (diff > 0 ? '+' : '') + diff + ' dari tahun lalu</span>';
  }

  function labelPeriode(p) {
    return p.tahun + (p.hijriah ? ' (' + p.hijriah + ')' : '') + (p.aktif ? ' \u2014 aktif' : ' \u2014 arsip');
  }

  function btnIkon(onclick, ikon, judul) {
    return '<button onclick="' + onclick + '" title="' + esc(judul) + '" aria-label="' + esc(judul) + '" ' +
      'style="width:34px;height:34px;border:1px solid var(--border2);background:var(--bg3);border-radius:9px;cursor:pointer;font-size:14px;">' + ikon + '</button>';
  }

  async function renderRekap() {
    var el = document.getElementById('rekap-content');
    if (!el) return;

    try {
      var j = await getJson('/admin/api/rekap-tahunan');
      REKAP_DATA = (j && j.data) || [];
      MODE_UJI = !!(j && j.mode_uji);
    } catch (e) {
      el.innerHTML = '<div class="empty-state"><div class="empty-ico">\u26A0\uFE0F</div>Gagal memuat rekap. Coba muat ulang halaman.</div>';
      return;
    }

    lastSig = JSON.stringify(REKAP_DATA);
    setTrendYears(REKAP_DATA);

    if (!REKAP_DATA.length) {
      el.innerHTML = '<div class="empty-state"><div class="empty-ico">\uD83D\uDCCA</div>Belum ada periode kurban.<br><button onclick="mulaiPeriodeBaru()" style="margin-top:14px;padding:8px 16px;font-size:12px;font-weight:700;border:none;background:var(--gold);color:#fff;border-radius:8px;cursor:pointer;">+ Buat periode pertama</button></div>';
      return;
    }


    var aktif = REKAP_DATA.filter(function (p) { return p.aktif; })[0] || REKAP_DATA[REKAP_DATA.length - 1];
    if (!REKAP_SEL || !REKAP_DATA.some(function (p) { return p.tahun === REKAP_SEL; })) REKAP_SEL = aktif.tahun;
    var sel = REKAP_DATA.filter(function (p) { return p.tahun === REKAP_SEL; })[0];

    AUDIT_ID = sel.id;
    var sub = document.querySelector('#pg-rekap > div:first-child > div:nth-child(2)');
    if (sub) sub.textContent = 'Ringkasan pelaksanaan kurban ' + (sel.hijriah || sel.tahun);

    var total = sel.penerima, diambil = sel.diambil, belum = total - diambil;
    var pct = total ? Math.round(diambil / total * 100) : 0;
    var circ = 2 * Math.PI * 48, off = circ - (pct / 100) * circ;

    var opsi = REKAP_DATA.slice().reverse().map(function (p) {
      return '<option value="' + esc(p.tahun) + '"' + (p.tahun === REKAP_SEL ? ' selected' : '') + '>' + esc(labelPeriode(p)) + '</option>';
    }).join('');

    var badgeArsip = sel.aktif ? '' :
      '<span style="background:rgba(160,156,248,0.15);color:#a09cf8;border-radius:20px;padding:4px 12px;font-size:11px;font-weight:700;">\uD83D\uDD12 Arsip \u2014 hanya dilihat</span>';

    var tracking;
    if (sel.aktif && window.TIMELINE) {
      tracking = '<div style="display:grid;grid-template-columns:repeat(5,1fr);gap:8px;">' +
        window.TIMELINE.map(function (t) {
          var bg = t.status === 'done' ? 'rgba(200,146,42,0.1)' : t.status === 'active' ? 'rgba(232,184,75,0.07)' : 'var(--bg3)';
          var bd = t.status === 'done' ? 'rgba(200,146,42,0.2)' : t.status === 'active' ? 'rgba(232,184,75,0.15)' : 'var(--border)';
          var wl = t.status === 'done' ? 'var(--gold2)' : t.status === 'active' ? 'var(--amber)' : 'var(--text3)';
          return '<div style="text-align:center;background:' + bg + ';border:1px solid ' + bd + ';border-radius:10px;padding:10px 4px;">' +
            '<div style="font-size:18px;margin-bottom:4px;">' + (t.status === 'done' ? '\u2705' : t.icon) + '</div>' +
            '<div style="font-size:10px;font-weight:700;color:' + (t.status === 'pending' ? 'var(--text3)' : 'var(--text)') + ';">' + esc(t.label) + '</div>' +
            '<div style="font-size:9px;font-weight:700;margin-top:3px;color:' + wl + ';">' + esc(t.time) + '</div></div>';
        }).join('') + '</div>';
    } else {
      tracking = '<div class="empty-state" style="padding:20px;">Status proses hanya dilacak untuk periode yang sedang aktif.</div>';
    }

    var trendRows = REKAP_DATA.filter(function (p) {
      return TREND_YEARS.indexOf(String(p.tahun)) !== -1;
    });
    var trendByYear = {};
    trendRows.forEach(function (p) { trendByYear[String(p.tahun)] = p; });

    function actualTrendValues(key) {
      return TREND_YEARS.map(function (year) {
        var row = trendByYear[year];
        if (!row || row[key] === null || row[key] === undefined || !isFinite(Number(row[key]))) return null;
        return Number(row[key]);
      });
    }

    var grafHewan = chartCard(
      'Tren Jumlah Hewan Kurban' + rentang(),
      'Perkembangan sapi, kambing, dan domba sesuai data yang diinput admin.',
      [
        { label: 'Sapi', color: '#c8922a', values: actualTrendValues('sapi') },
        { label: 'Kambing', color: '#4ecb71', values: actualTrendValues('kambing') },
        { label: 'Domba', color: '#a09cf8', values: actualTrendValues('domba') }
      ],
      'Ekor', 4
    );
    var grafMudhohi = chartCard(
      'Tren Jumlah Mudhohi' + rentang(),
      'Sapi memakai jumlah peserta yang tercatat; kambing dan domba dihitung satu orang per ekor.',
      [{ label: 'Mudhohi', color: '#f0ebe3', values: actualTrendValues('mudhohi') }],
      'Orang', 7
    );
    var grafPenerima = chartCard(
      'Tren Jumlah Penerima Daging Kurban' + rentang(),
      'Jumlah paket daging yang dibagikan setiap tahun.',
      [{ label: 'Paket daging', color: '#4ecb71', values: actualTrendValues('penerima') }],
      'Bungkus', 10,
      trendTeks(trendRows)
    );


    el.innerHTML =
      '<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:18px;">' +
        '<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">' +
          '<label style="font-size:12px;color:var(--text3);font-weight:600;">Periode</label>' +
          '<select id="rekap-periode" onchange="rekapPilihPeriode(this.value)" style="background:var(--bg3);border:1px solid var(--border2);border-radius:9px;padding:8px 12px;font-size:13px;color:var(--text);font-family:inherit;">' + opsi + '</select>' +
          btnIkon('rekapEditPeriode()', '\u270F\uFE0F', 'Edit label periode') +
          (MODE_UJI ? btnIkon('rekapHapusPeriode()', '\uD83D\uDDD1\uFE0F', sel.aktif ? 'Batalkan periode ini' : 'Hapus periode ini') : '') +
          badgeArsip +
        '</div>' +
        '<div style="display:flex;gap:8px;flex-wrap:wrap;">' +
          (MODE_UJI ? '<button onclick="rekapResetUji()" style="padding:6px 12px;font-size:11px;font-weight:700;border:1px dashed var(--red);background:transparent;color:var(--red);border-radius:8px;cursor:pointer;">\uD83E\uDDEA Reset Uji Coba</button>' : '') +
          '<button onclick="downloadSemuaDataTahunan()" style="padding:6px 12px;font-size:11px;font-weight:700;border:1px solid var(--text3);background:var(--bg3);color:var(--text2);border-radius:8px;cursor:pointer;">\u2193 Download Semua</button>' +
          '<button onclick="mulaiPeriodeBaru()" style="padding:6px 14px;font-size:12px;font-weight:700;border:none;background:var(--gold);color:#fff;border-radius:8px;cursor:pointer;">+ Mulai Periode Baru</button>' +
        '</div>' +
      '</div>' +

      '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:18px;margin-bottom:18px;">' +
        '<div class="card"><div class="card-header"><div class="card-title">\uD83D\uDCCA Progress Distribusi ' + esc(sel.tahun) + '</div></div>' +
          '<div class="card-body" style="display:flex;align-items:center;gap:24px;">' +
            '<div class="rekap-ring"><svg width="120" height="120" viewBox="0 0 120 120">' +
              '<circle cx="60" cy="60" r="48" fill="none" stroke="var(--bg4)" stroke-width="10"/>' +
              '<circle cx="60" cy="60" r="48" fill="none" stroke="var(--gold)" stroke-width="10" stroke-linecap="round" stroke-dasharray="' + circ.toFixed(2) + '" stroke-dashoffset="' + off.toFixed(2) + '" style="transform:rotate(-90deg);transform-origin:60px 60px;"/></svg>' +
              '<div class="rekap-ring-label"><div class="rekap-ring-num">' + pct + '%</div><div class="rekap-ring-sub">selesai</div></div></div>' +
            '<div style="flex:1;">' +
              '<div style="margin-bottom:14px;"><div style="font-size:32px;font-weight:800;color:var(--green);">' + diambil + '</div><div style="font-size:12px;color:var(--text3);">Sudah diambil</div></div>' +
              '<div style="margin-bottom:10px;"><div style="font-size:32px;font-weight:800;color:var(--amber);">' + belum + '</div><div style="font-size:12px;color:var(--text3);">Belum diambil</div></div>' +
              '<div style="font-size:11px;color:var(--text3);padding-top:8px;border-top:1px solid var(--border);">dari <strong style="color:var(--text);">' + total + '</strong> total penerima terdaftar</div>' +
            '</div></div></div>' +
        '<div class="card"><div class="card-header"><div class="card-title">\uD83D\uDCCD Status Proses Kurban</div></div><div class="card-body">' + tracking + '</div></div>' +
      '</div>' +

      grafHewan + grafMudhohi + grafPenerima +

      '<div class="card"><div class="card-header"><div>' +
        '<div class="card-title">\uD83D\uDD52 Riwayat Perubahan Data</div>' +
        '<div style="font-size:11px;color:var(--text3);margin-top:2px;">Tercatat otomatis. Tidak bisa diubah atau dihapus.</div></div></div>' +
        '<div id="audit-list" style="max-height:320px;overflow-y:auto;"><div class="empty-state" style="padding:20px;">Memuat riwayat\u2026</div></div></div>';

    bindTrendPointInteractions(el);
    muatAudit();
  }

  // riwayat perubahan
  var AKSI = {
    tambah_hewan: 'Tambah hewan',
    hapus_hewan: 'Hapus hewan',
    hapus_warga: 'Hapus penerima',
    hapus_semua_penerima: 'Hapus semua penerima',
    impor_penerima: 'Impor penerima',
    mulai_periode: 'Mulai periode baru',
    ubah_periode: 'Ubah periode'
  };

  function ringkas(a) {
    var l = a.lama || {}, b = a.baru || {};
    if (a.aksi === 'hapus_warga' && l.nama_kk) return 'Penerima ' + l.nama_kk + ' (KK ' + (a.data_id || '') + ')';
    if (a.aksi === 'hapus_hewan' && l.jenis) return 'Hewan #' + (a.data_id || '') + ' (' + l.jenis + ')';
    if (a.aksi === 'tambah_hewan' && b.jenis) return 'Hewan #' + (a.data_id || '') + ' (' + b.jenis + ')';
    if (a.aksi === 'mulai_periode' && b.tahun) return 'Periode ' + b.tahun + (b.hijriah ? ' (' + b.hijriah + ')' : '');
    if (a.aksi === 'ubah_periode' && b.tahun) return (l.tahun || '') + ' \u2192 ' + b.tahun + (b.hijriah ? ' (' + b.hijriah + ')' : '');
    if (a.aksi === 'impor_penerima') return (b.baru || 0) + ' baru, ' + (b.diperbarui || 0) + ' diperbarui' + (b.mode === 'replace' ? ' (ganti seluruh daftar)' : '');
    if (a.aksi === 'hapus_semua_penerima') return (b.distribusi_terhapus || 0) + ' data penerima';
    return '';
  }

  async function muatAudit() {
    var box = document.getElementById('audit-list');
    if (!box) return;
    try {
      var j = await getJson('/admin/api/audit-log?limit=' + AUDIT_LIMIT + (AUDIT_ID ? '&periode=' + encodeURIComponent(AUDIT_ID) : ''));
      var rows = (j && j.data) || [];
      if (!rows.length) {
        box.innerHTML = '<div class="empty-state" style="padding:20px;">Belum ada perubahan tercatat.</div>';
        return;
      }
      box.innerHTML = rows.map(function (a) {
        var waktu = String(a.created_at || '').replace('T', ' ').slice(0, 19);
        var detail = ringkas(a);
        return '<div style="padding:10px 16px;border-bottom:1px solid var(--border);">' +
          '<div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;">' +
            '<strong style="font-size:12px;">' + esc(AKSI[a.aksi] || a.aksi) + '</strong>' +
            '<span style="font-size:11px;color:var(--text3);">' + esc(waktu) + '</span></div>' +
          '<div style="font-size:11px;color:var(--text3);margin-top:2px;">oleh <b style="color:var(--text2);">' + esc(a.aktor) + '</b>' +
            (detail ? ' \u00B7 ' + esc(detail) : '') + '</div>' +
          (a.alasan ? '<div style="font-size:11px;color:var(--gold2);margin-top:2px;">Alasan: ' + esc(a.alasan) + '</div>' : '') +
          '</div>';
      }).join('') +
        (j.has_more
          ? '<div style="padding:12px;text-align:center;"><button onclick="rekapAuditMore()" style="padding:6px 14px;font-size:12px;font-weight:700;border:1px solid var(--border2);background:var(--bg3);color:var(--text2);border-radius:8px;cursor:pointer;">Muat lebih banyak (' + (j.total - rows.length) + ' lagi)</button></div>'
          : '');
    } catch (e) {
      box.innerHTML = '<div class="empty-state" style="padding:20px;">Gagal memuat riwayat.</div>';
    }
  }

  window.rekapAuditMore = function () { AUDIT_LIMIT += 20; muatAudit(); };

  setInterval(function () {
    var pg = document.getElementById('pg-rekap');
    if (pg && pg.classList.contains('active')) muatAudit();
  }, 10000);

  // aksi halaman rekap
  window.rekapPilihPeriode = function (tahun) {
    REKAP_SEL = tahun;
    AUDIT_LIMIT = 20;
    renderRekap();
  };

  function bersihkanCacheBrowser() {
    // hapus salinan daftar penerima di browser
    ['STORAGE_PENERIMA', 'STORAGE_CONFIRMED_WARGA', 'STORAGE_WARGA_LOGIN', 'STORAGE_PENERIMA_ID',
     'STORAGE_DIST_CLAIMED', 'STORAGE_DIST_DOWNLOADED', 'STORAGE_DIST_METHOD', 'STORAGE_DIST_TIME']
      .forEach(function (nama) {
        try {
          var kunci = (new Function('return typeof ' + nama + ' !== "undefined" ? ' + nama + ' : null'))();
          if (kunci) localStorage.removeItem(kunci);
        } catch (e) { /* dilewati */ }
      });
  }

  async function kirim(method, url, body, alasan, ulang) {
    var headers = { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF() };
    if (alasan) headers['X-Alasan'] = encodeURIComponent(alasan);
    var res = await _fetch(url, { method: method, credentials: 'same-origin', headers: headers, body: body ? JSON.stringify(body) : undefined });
    if (res.status === 419 && !ulang) {
      // token kedaluwarsa: ambil token baru lalu ulang sekali
      var h = await _fetch(location.href, { credentials: 'same-origin' }).then(function (r) { return r.text(); });
      var m = h.match(/name="csrf-token"\s+content="([^"]+)"/);
      if (m) {
        var meta = document.querySelector('meta[name="csrf-token"]');
        if (meta) meta.content = m[1];
        return kirim(method, url, body, alasan, true);
      }
    }
    if (res.status === 401 || res.status === 419) {
      KQ.alert({ title: 'Sesi habis', icon: 'warn', tone: 'red', message: 'Silakan login lagi, lalu ulangi aksinya.' })
        .then(function () { location.href = '/login'; });
      throw new Error('Sesi habis (kode ' + res.status + ')');
    }
    var j = await res.json().catch(function () { return {}; });
    if (!res.ok || !j.success) {
      throw new Error((j.message || (j.errors && Object.values(j.errors)[0][0]) || 'Permintaan gagal') + ' (kode ' + res.status + ')');
    }
    return j;
  }

  function gagal(e) {
    if (/^Sesi habis/.test(String(e && e.message))) return;
    KQ.alert({ title: 'Aksi gagal', icon: 'warn', tone: 'red', message: String(e && e.message || e) });
  }

  var FIELD_ALASAN = { name: 'alasan', label: 'Alasan (tercatat di riwayat)', required: true, placeholder: 'Contoh: awal pelaksanaan tahun ini', maxlength: 150 };

  window.mulaiPeriodeBaru = async function () {
    var v = await KQ.open({
      icon: 'plus', title: 'Mulai periode baru',
      message: 'Periode sekarang menjadi arsip (hanya dilihat).\nTracking dan stok direset ke awal.\nHalaman kerja kosong, siap diisi.',
      fields: [
        { name: 'tahun', label: 'Tahun', type: 'number', required: true, placeholder: 'Contoh: 2027', pattern: '^\\d{4}$', error: 'Isi 4 angka, contoh 2027' },
        { name: 'hijriah', label: 'Tahun Hijriah (opsional)', placeholder: 'Contoh: 1448 H', maxlength: 20 },
        FIELD_ALASAN
      ],
      okText: 'Mulai periode'
    });
    if (!v) return;
    try {
      var j = await kirim('POST', '/admin/api/periode/mulai', { tahun: v.tahun, hijriah: v.hijriah || null }, v.alasan);
      bersihkanCacheBrowser();
      notify(j.message, 'success');
      setTimeout(function () { (window.__kqSkipLogout && window.__kqSkipLogout(), location.reload()); }, 900);
    } catch (e) {
      gagal(e);
    }
  };

  window.rekapEditPeriode = async function () {
    var sel = REKAP_DATA.filter(function (p) { return p.tahun === REKAP_SEL; })[0];
    if (!sel) return;
    var v = await KQ.open({
      icon: 'edit', title: 'Edit periode', message: 'Ubah label tahun atau Hijriah.',
      fields: [
        { name: 'tahun', label: 'Tahun', type: 'number', required: true, value: sel.tahun, pattern: '^\\d{4}$', error: 'Isi 4 angka' },
        { name: 'hijriah', label: 'Tahun Hijriah', value: sel.hijriah || '', maxlength: 20 },
        FIELD_ALASAN
      ],
      okText: 'Simpan'
    });
    if (!v) return;
    try {
      var j = await kirim('PUT', '/admin/api/periode/' + sel.id, { tahun: v.tahun, hijriah: v.hijriah || null }, v.alasan);
      REKAP_SEL = String(j.data && j.data.tahun || v.tahun);
      notify(j.message, 'success');
      renderRekap();
    } catch (e) {
      gagal(e);
    }
  };

  window.rekapHapusPeriode = async function () {
    var sel = REKAP_DATA.filter(function (p) { return p.tahun === REKAP_SEL; })[0];
    if (!sel) return;
    var v = await KQ.open({
      icon: 'trash', danger: true,
      title: (sel.aktif ? 'Batalkan periode ' : 'Hapus periode ') + sel.tahun + '?',
      message: 'Hewan, mudhohi, distribusi, dan riwayat periode ini dihapus permanen.' +
        (sel.aktif ? '\nPeriode sebelumnya akan aktif kembali. Stok dan status proses tidak ikut dipulihkan.' : ''),
      fields: [{ name: 'konfirmasi', label: 'Ketik ' + sel.tahun + ' untuk konfirmasi', phrase: String(sel.tahun), placeholder: String(sel.tahun) }],
      okText: 'Hapus'
    });
    if (!v) return;
    try {
      var j = await kirim('DELETE', '/admin/api/periode/' + sel.id, { konfirmasi: v.konfirmasi });
      bersihkanCacheBrowser();
      notify(j.message, 'success');
      setTimeout(function () { (window.__kqSkipLogout && window.__kqSkipLogout(), location.reload()); }, 900);
    } catch (e) {
      gagal(e);
    }
  };

  // simpan pengaturan: tampilkan alasan gagal dari server
  window.saveSettings = async function () {
    var tgl = document.getElementById('setting-tanggal-kurban');
    var lok = document.getElementById('setting-lokasi-pengambilan');
    var btn = document.querySelector('#pg-settings .btn-gold');
    if (btn) btn.textContent = 'Menyimpan...';
    try {
      var j = await kirim('POST', '/admin/api/settings', {
        tanggal_kurban: tgl && tgl.value ? tgl.value : null,
        lokasi_pengambilan: lok && lok.value ? lok.value.trim() : ''
      });
      notify(j.message, 'success');
      var el = document.getElementById('dash-tgl-kurban');
      if (el) el.textContent = tgl && tgl.value && window.formatDateIndo ? formatDateIndo(tgl.value) : 'Belum Diatur';
    } catch (e) {
      gagal(e);
    } finally {
      if (btn) btn.textContent = 'Simpan Pengaturan';
    }
  };

  window.rekapResetUji = async function () {
    var v = await KQ.open({
      icon: 'flask', danger: true, title: 'Reset semua data uji coba?',
      message: 'Semua periode, hewan, mudhohi, distribusi, riwayat perubahan, dan riwayat stok dihapus. Mulai lagi dari satu periode kosong.',
      fields: [
        { name: 'konfirmasi', label: 'Ketik RESET untuk konfirmasi', phrase: 'RESET', placeholder: 'RESET' },
        { name: 'hapus_penerima', type: 'checkbox', label: 'Ikut hapus data penerima (warga)' }
      ],
      okText: 'Reset semua'
    });
    if (!v) return;
    try {
      var j = await kirim('POST', '/admin/api/periode/reset-uji', { konfirmasi: v.konfirmasi, hapus_penerima: !!v.hapus_penerima });
      bersihkanCacheBrowser();
      notify(j.message, 'success');
      setTimeout(function () { (window.__kqSkipLogout && window.__kqSkipLogout(), location.reload()); }, 900);
    } catch (e) {
      gagal(e);
    }
  };

  window.downloadSemuaDataTahunan = function () {
    if (!REKAP_DATA.length) { notify('Belum ada data', 'info'); return; }
    var rows = [
      ['KurbanQu - Rekapitulasi per Periode'],
      ['Dibuat: ' + new Date().toLocaleDateString('id-ID')],
      [],
      ['Tahun', 'Hijriah', 'Status', 'Total Hewan', 'Sapi', 'Kambing', 'Domba', 'Total Penerima', 'Sudah Diambil', 'Belum Diambil']
    ];
    REKAP_DATA.forEach(function (p) {
      rows.push([p.tahun, p.hijriah || '-', p.aktif ? 'Aktif' : 'Arsip', p.total_hewan, p.sapi, p.kambing, p.domba,
        p.penerima, p.diambil, p.penerima - p.diambil]);
    });
    var csv = rows.map(function (r) {
      return r.map(function (c) { return '"' + String(c).replace(/"/g, '""') + '"'; }).join(',');
    }).join('\n');
    var blob = new Blob(['\uFEFF' + csv], { type: 'text/csv;charset=utf-8;' });
    var a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'kurbanqu_rekap_per_periode.csv';
    a.click();
    notify('Rekap semua periode diunduh', 'success');
  };


  // cek perubahan tiap 5 dtk (dilewati saat kursor di titik)
  setInterval(async function () {
    var pg = document.getElementById('pg-rekap');
    if (!pg || !pg.classList.contains('active') || document.hidden) return;
    var el = document.getElementById('rekap-content');
    if (el && el.querySelector('.trend-point:hover')) return;
    try {
      var j = await getJson('/admin/api/rekap-tahunan');
      var sig = JSON.stringify((j && j.data) || []);
      if (sig !== lastSig) renderRekap();
    } catch (e) { /* abaikan, coba lagi di siklus berikut */ }
  }, 5000);

  // segarkan langsung setelah admin menyimpan/menghapus
  var _refreshTimer = null;
  window.refreshRekapTren = function () {
    clearTimeout(_refreshTimer);
    _refreshTimer = setTimeout(function () {
      var pg = document.getElementById('pg-rekap');
      if (pg && pg.classList.contains('active')) renderRekap();
    }, 600);
  };

  // gantikan fungsi lama di admin.js
  window.renderRekap = renderRekap;
  window.showTambahDataTahunan = function () {
    notify('Rekap tahunan sekarang otomatis dari database, tidak perlu input manual.', 'info');
  };
})();