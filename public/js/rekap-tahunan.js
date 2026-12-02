/* ============================================================
   KurbanQu — Rekap & Statistik per Periode (otomatis dari database)
   Dimuat SETELAH admin.js. Menggantikan renderRekap() yang lama
   (input manual "+ Input Data Tahunan" tidak dipakai lagi).
   ============================================================ */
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
    if (typeof window.toast === 'function') window.toast(msg, type || 'info');
    else alert(msg);
  }

  // ─── 1) Alasan wajib untuk aksi hapus (dicatat di riwayat perubahan) ───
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
    return _fetch(input, init);
  };

  function mintaAlasan(judul) {
    var a = prompt(judul + '\n\nAlasan (wajib, akan tercatat di riwayat perubahan):');
    if (!a || !a.trim()) {
      notify('Dibatalkan: alasan wajib diisi', 'error');
      return null;
    }
    return a.trim();
  }

  function bungkusDenganAlasan(namaFungsi, judul) {
    var asli = window[namaFungsi];
    if (typeof asli !== 'function') return;
    window[namaFungsi] = function () {
      var a = mintaAlasan(judul);
      if (!a) return;
      window.__alasanAudit = a;
      try { return asli.apply(this, arguments); }
      finally { window.__alasanAudit = null; }
    };
  }

  bungkusDenganAlasan('deleteHewan', 'Hapus data hewan');
  bungkusDenganAlasan('deleteWarga', 'Hapus data penerima');
  bungkusDenganAlasan('clearAllPenerima', 'Hapus SEMUA penerima periode ini');

  // Impor: alasan hanya diminta kalau mode "Ganti seluruh daftarr"
  (function () {
    var asli = window.importConfirm;
    if (typeof asli !== 'function') return;
    window.importConfirm = function () {
      var mode = document.querySelector('input[name="import-mode"]:checked');
      if (mode && mode.value === 'replace') {
        var a = mintaAlasan('Ganti seluruh daftar penerima periode ini');
        if (!a) return;
        window.__alasanAudit = a;
        try { return asli.apply(this, arguments); }
        finally { window.__alasanAudit = null; }
      }
      return asli.apply(this, arguments);
    };
  })();

  // ─── 2) Rekap per periode ───
  var REKAP_DATA = [];
  var REKAP_SEL = null;

  if (window.PAGE_TITLES) {
    window.PAGE_TITLES.rekap = ['Rekap & Statistik', 'Ringkasan pelaksanaan kurban per periode'];
  }

  function getJson(url) {
    return _fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.json(); });
  }

  var TREND_YEARS = ['2020', '2021', '2022', '2023', '2024', '2025'];

  function trendSvg(series, unit, axisMax, tickStep) {
    var width = 760, height = 228, left = 90, right = 744, top = 32, bottom = 178;
    var plotWidth = right - left, plotHeight = bottom - top;
    var values = [];
    series.forEach(function (item) {
      item.values.forEach(function (value) {
        if (typeof value === 'number' && isFinite(value)) values.push(value);
      });
    });
    var maxValue = Math.max.apply(null, [axisMax, tickStep].concat(values));
    var maxY = Math.ceil(maxValue / tickStep) * tickStep;
    var glowId = 'trendGlow-' + unit.toLowerCase();
    var xAt = function (index) { return left + plotWidth * index / (TREND_YEARS.length - 1); };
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
        points += '<g class="trend-point" tabindex="0" role="button" aria-expanded="false" aria-label="' +
          esc(TREND_YEARS[index] + ': ' + item.label + ', ' + pointValue + ' ' + unit + '. Klik untuk menampilkan nilai.') + '">' +
          '<circle class="trend-hit-area" cx="' + pointX + '" cy="' + y + '" r="6" fill="transparent" pointer-events="all"/>' +
          '<circle class="trend-dot" cx="' + pointX + '" cy="' + y + '" r="4.5" fill="' + item.color + '" stroke="var(--bg2)" stroke-width="2"/>' +
          '<g class="trend-value"><rect x="' + (labelX - labelWidth / 2) + '" y="' + labelY + '" width="' + labelWidth + '" height="19" rx="6" fill="' + item.color + '" opacity=".20"/>' +
          '<text x="' + labelX + '" y="' + (labelY + 13) + '" text-anchor="middle" fill="var(--text)" font-size="11" font-weight="700">' + pointValue + '</text></g></g>';
      });
      flushSegment();
    });

    return '<svg viewBox="0 0 ' + width + ' ' + height + '" style="display:block;width:100%;height:auto;" role="img" aria-label="Grafik tren ' + esc(unit) + ' tahun 2020 sampai 2025">' +
      '<style>.trend-point{cursor:pointer;outline:none}.trend-value{opacity:0;transition:opacity .28s ease;pointer-events:none}.trend-point--shown .trend-value{opacity:1}.trend-point:focus .trend-dot{stroke:var(--text);stroke-width:3}@media(prefers-reduced-motion:reduce){.trend-value{transition:none}}</style>' +
      '<defs><filter id="' + glowId + '" x="-30%" y="-30%" width="160%" height="160%"><feGaussianBlur stdDeviation="2.5" result="blur"/><feMerge><feMergeNode in="blur"/><feMergeNode in="SourceGraphic"/></feMerge></filter></defs>' +
      '<text x="12" y="' + (top + plotHeight / 2) + '" text-anchor="middle" fill="var(--text3)" font-size="10" transform="rotate(-90 12 ' + (top + plotHeight / 2) + ')">' + esc(unit) + '</text>' +
      grid + paths + points + xLabels + '</svg>';
  }

  function chartCard(title, subtitle, series, unit, axisMax, tickStep, simulated, actions) {
    var legend = series.map(function (item) {
      return '<span style="display:inline-flex;align-items:center;gap:7px;font-size:12px;color:var(--text2);">' +
        '<span style="width:18px;border-top:2px solid ' + item.color + ';display:inline-block;"></span>' + esc(item.label) + '</span>';
    }).join('');
    return '<div class="card" style="margin-bottom:18px;"><div class="card-header" style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;">' +
      '<div><div class="card-title">' + esc(title) + '</div><div style="font-size:11px;color:var(--text3);margin-top:4px;">' + esc(subtitle) + '</div></div>' +
      '<span style="font-size:10px;font-weight:700;letter-spacing:.4px;padding:5px 8px;border-radius:20px;background:' + (simulated ? 'var(--amber-bg)' : 'var(--green-bg)') + ';color:' + (simulated ? 'var(--amber)' : 'var(--green)') + ';white-space:nowrap;">' +
      (simulated ? 'DATA SIMULASI' : 'DATA TERCATAT') + '</span>' + (actions || '') + '</div>' +
      '<div class="card-body" style="padding-top:8px;">' + trendSvg(series, unit, axisMax, tickStep) +
      '<div style="display:flex;justify-content:center;gap:22px;flex-wrap:wrap;margin-top:4px;">' + legend + '</div>' +
      '<div style="font-size:10px;color:var(--text3);text-align:center;margin-top:8px;">' +
      (simulated ? 'Contoh ilustrasi skala RW, bukan catatan aktual.' : 'Tahun tanpa catatan lengkap tidak diplot.') + '</div></div></div>';
  }

  function bindTrendPointInteractions(container) {
    Array.prototype.forEach.call(container.querySelectorAll('.trend-point'), function (point) {
      function toggleValue() {
        var shown = point.classList.toggle('trend-point--shown');
        point.setAttribute('aria-expanded', shown ? 'true' : 'false');
      }

      point.addEventListener('click', toggleValue);
      point.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' || event.key === ' ') {
          event.preventDefault();
          toggleValue();
        }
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

  async function renderRekap() {
    var el = document.getElementById('rekap-content');
    if (!el) return;

    try {
      var j = await getJson('/admin/api/rekap-tahunan');
      REKAP_DATA = (j && j.data) || [];
    } catch (e) {
      el.innerHTML = '<div class="empty-state"><div class="empty-ico">\u26A0\uFE0F</div>Gagal memuat rekap. Coba muat ulang halaman.</div>';
      return;
    }

    if (!REKAP_DATA.length) {
      var contohHewan = [
        { sapi: 1, kambing: 3, domba: 1 },
        { sapi: 2, kambing: 3, domba: 2 },
        { sapi: 2, kambing: 4, domba: 2 },
        { sapi: 2, kambing: 5, domba: 2 },
        { sapi: 3, kambing: 4, domba: 2 },
        { sapi: 2, kambing: 5, domba: 3 }
      ];
      var pesertaSapiContoh = [[5], [6, 5], [7, 6], [6, 7], [7, 6, 6], [7, 5]];
      var mudhohiContoh = contohHewan.map(function (stat, index) {
        return pesertaSapiContoh[index].reduce(function (total, count) { return total + count; }, 0) + stat.kambing + stat.domba;
      });
      el.innerHTML = '<div class="empty-state"><div class="empty-ico">\uD83D\uDCCA</div>Belum ada periode kurban. Grafik berikut hanya simulasi.</div>' +
        chartCard('Tren Jumlah Hewan Kurban (2020\u20132025)', 'Perkembangan sapi, kambing, dan domba di lingkungan RW.', [
          { label: 'Sapi', color: '#c8922a', values: contohHewan.map(function (p) { return p.sapi; }) },
          { label: 'Kambing', color: '#4ecb71', values: contohHewan.map(function (p) { return p.kambing; }) },
          { label: 'Domba', color: '#a09cf8', values: contohHewan.map(function (p) { return p.domba; }) }
        ], 'Ekor', 4, 1, true) +
        chartCard('Tren Jumlah Mudhohi (2020\u20132025)', 'Simulasi memakai peserta sapi per ekor; kambing dan domba satu orang per ekor.', [
          { label: 'Mudhohi', color: '#f0ebe3', values: mudhohiContoh }
        ], 'Orang', 28, 7, true) +
        chartCard('Tren Jumlah Penerima Daging Kurban (2020\u20132025)', 'Jumlah paket daging yang dibagikan setiap tahun.', [
          { label: 'Paket daging', color: '#4ecb71', values: [150, 190, 235, 280, 330, 375] }
        ], 'Bungkus', 400, 100, true);
      bindTrendPointInteractions(el);
      return;
    }

    var aktif = REKAP_DATA.filter(function (p) { return p.aktif; })[0] || REKAP_DATA[REKAP_DATA.length - 1];
    if (!REKAP_SEL || !REKAP_DATA.some(function (p) { return p.tahun === REKAP_SEL; })) REKAP_SEL = aktif.tahun;
    var sel = REKAP_DATA.filter(function (p) { return p.tahun === REKAP_SEL; })[0];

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
    var hasAnimalTrend = trendRows.length > 0;
    var hasMudhohiTrend = trendRows.some(function (p) {
      return p.mudhohi !== null && p.mudhohi !== undefined && isFinite(Number(p.mudhohi));
    });
    var hasPenerimaTrend = trendRows.length > 0;

    function actualTrendValues(key) {
      return TREND_YEARS.map(function (year) {
        var row = trendByYear[year];
        if (!row || row[key] === null || row[key] === undefined || !isFinite(Number(row[key]))) return null;
        return Number(row[key]);
      });
    }

    var simulatedAnimals = [
      { sapi: 1, kambing: 3, domba: 1 },
      { sapi: 2, kambing: 3, domba: 2 },
      { sapi: 2, kambing: 4, domba: 2 },
      { sapi: 2, kambing: 5, domba: 2 },
      { sapi: 3, kambing: 4, domba: 2 },
      { sapi: 2, kambing: 5, domba: 3 }
    ];
    var simulatedCowParticipants = [[5], [6, 5], [7, 6], [6, 7], [7, 6, 6], [7, 5]];
    var simulatedMudhohi = simulatedAnimals.map(function (stat, index) {
      return simulatedCowParticipants[index].reduce(function (total, count) { return total + count; }, 0) + stat.kambing + stat.domba;
    });
    var hewanData = hasAnimalTrend ? {
      sapi: actualTrendValues('sapi'),
      kambing: actualTrendValues('kambing'),
      domba: actualTrendValues('domba')
    } : {
      sapi: simulatedAnimals.map(function (p) { return p.sapi; }),
      kambing: simulatedAnimals.map(function (p) { return p.kambing; }),
      domba: simulatedAnimals.map(function (p) { return p.domba; })
    };
    var mudhohiData = hasMudhohiTrend ? actualTrendValues('mudhohi') : simulatedMudhohi;
    var penerimaData = hasPenerimaTrend ? actualTrendValues('penerima') : [150, 190, 235, 280, 330, 375];

    var grafHewan = chartCard(
      'Tren Jumlah Hewan Kurban (2020\u20132025)',
      'Perkembangan sapi, kambing, dan domba di lingkungan RW.',
      [
        { label: 'Sapi', color: '#c8922a', values: hewanData.sapi },
        { label: 'Kambing', color: '#4ecb71', values: hewanData.kambing },
        { label: 'Domba', color: '#a09cf8', values: hewanData.domba }
      ],
      'Ekor', 4, 1, !hasAnimalTrend
    );
    var grafMudhohi = chartCard(
      'Tren Jumlah Mudhohi (2020\u20132025)',
      'Sapi memakai jumlah peserta yang tercatat; kambing dan domba dihitung satu orang per ekor.',
      [{ label: 'Mudhohi', color: '#f0ebe3', values: mudhohiData }],
      'Orang', 28, 7, !hasMudhohiTrend
    );
    var grafPenerima = chartCard(
      'Tren Jumlah Penerima Daging Kurban (2020\u20132025)',
      'Jumlah paket daging yang dibagikan setiap tahun.',
      [{ label: 'Paket daging', color: '#4ecb71', values: penerimaData }],
      'Bungkus', 400, 100, !hasPenerimaTrend,
      hasPenerimaTrend ? trendTeks(trendRows) : ''
    );

    el.innerHTML =
      '<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:18px;">' +
        '<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">' +
          '<label style="font-size:12px;color:var(--text3);font-weight:600;">Periode</label>' +
          '<select id="rekap-periode" onchange="rekapPilihPeriode(this.value)" style="background:var(--bg3);border:1px solid var(--border2);border-radius:9px;padding:8px 12px;font-size:13px;color:var(--text);font-family:inherit;">' + opsi + '</select>' +
          badgeArsip +
        '</div>' +
        '<div style="display:flex;gap:8px;flex-wrap:wrap;">' +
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

  // ─── 3) Riwayat perubahan (diperbarui otomatis tiap 10 detik) ───
  var AKSI = {
    tambah_hewan: 'Tambah hewan',
    hapus_hewan: 'Hapus hewan',
    hapus_warga: 'Hapus penerima',
    hapus_semua_penerima: 'Hapus semua penerima',
    impor_penerima: 'Impor penerima',
    mulai_periode: 'Mulai periode baru'
  };

  function ringkas(a) {
    var l = a.lama || {}, b = a.baru || {};
    if (a.aksi === 'hapus_warga' && l.nama_kk) return 'Penerima ' + l.nama_kk + ' (KK ' + (a.data_id || '') + ')';
    if (a.aksi === 'hapus_hewan' && l.jenis) return 'Hewan #' + (a.data_id || '') + ' (' + l.jenis + ')';
    if (a.aksi === 'tambah_hewan' && b.jenis) return 'Hewan #' + (a.data_id || '') + ' (' + b.jenis + ')';
    if (a.aksi === 'mulai_periode' && b.tahun) return 'Periode ' + b.tahun + (b.hijriah ? ' (' + b.hijriah + ')' : '');
    if (a.aksi === 'impor_penerima') return (b.baru || 0) + ' baru, ' + (b.diperbarui || 0) + ' diperbarui' + (b.mode === 'replace' ? ' (ganti seluruh daftar)' : '');
    if (a.aksi === 'hapus_semua_penerima') return (b.distribusi_terhapus || 0) + ' data penerima';
    return '';
  }

  async function muatAudit() {
    var box = document.getElementById('audit-list');
    if (!box) return;
    try {
      var j = await getJson('/admin/api/audit-log?limit=50');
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
      }).join('');
    } catch (e) {
      box.innerHTML = '<div class="empty-state" style="padding:20px;">Gagal memuat riwayat.</div>';
    }
  }

  setInterval(function () {
    var pg = document.getElementById('pg-rekap');
    if (pg && pg.classList.contains('active')) muatAudit();
  }, 10000);

  // ─── 4) Aksi di halaman rekap ───
  window.rekapPilihPeriode = function (tahun) {
    REKAP_SEL = tahun;
    renderRekap();
  };

  window.mulaiPeriodeBaru = async function () {
    var tahun = prompt('Tahun periode baru (contoh: 2027):');
    if (!tahun) return;
    tahun = tahun.trim();
    if (!/^\d{4}$/.test(tahun)) { notify('Tahun harus 4 angka, contoh 2027', 'error'); return; }
    var hijriah = prompt('Tahun Hijriah (boleh dikosongkan, contoh: 1448 H):') || '';
    var alasan = mintaAlasan('Mulai periode ' + tahun);
    if (!alasan) return;

    var ok = confirm(
      'Mulai periode ' + tahun + '?\n\n' +
      '\u2022 Data periode sekarang menjadi ARSIP (hanya dilihat)\n' +
      '\u2022 Status proses (tracking) dan stok daging di-reset ke awal\n' +
      '\u2022 Halaman kerja kosong, siap diisi data ' + tahun + '\n\n' +
      'Lanjutkan?'
    );
    if (!ok) return;

    try {
      var res = await _fetch('/admin/api/periode/mulai', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': CSRF(),
          'X-Alasan': encodeURIComponent(alasan)
        },
        body: JSON.stringify({ tahun: tahun, hijriah: hijriah.trim() || null })
      });
      var j = await res.json().catch(function () { return {}; });
      if (!res.ok || !j.success) {
        var pesan = j.message || (j.errors && Object.values(j.errors)[0][0]) || 'Gagal memulai periode baru';
        throw new Error(pesan);
      }

      // Bersihkan salinan daftar penerima di browser supaya tidak tercampur periode lama
      ['STORAGE_PENERIMA', 'STORAGE_CONFIRMED_WARGA', 'STORAGE_WARGA_LOGIN', 'STORAGE_PENERIMA_ID',
       'STORAGE_DIST_CLAIMED', 'STORAGE_DIST_DOWNLOADED', 'STORAGE_DIST_METHOD', 'STORAGE_DIST_TIME']
        .forEach(function (nama) {
          try {
            var kunci = (new Function('return typeof ' + nama + ' !== "undefined" ? ' + nama + ' : null'))();
            if (kunci) localStorage.removeItem(kunci);
          } catch (e) { /* dilewati */ }
        });

      notify(j.message, 'success');
      setTimeout(function () { location.reload(); }, 900);
    } catch (e) {
      notify(e.message || 'Gagal memulai periode baru', 'error');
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

  // Menggantikan fungsi lama dari admin.js
  window.renderRekap = renderRekap;
  window.showTambahDataTahunan = function () {
    notify('Rekap tahunan sekarang otomatis dari database, tidak perlu input manual.', 'info');
  };
})();
