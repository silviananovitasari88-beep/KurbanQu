/* Pop-up pengganti alert/confirm/prompt. Muat sebelum admin.js.
   KQ.open, KQ.confirm, KQ.alert, KQ.toast, KQ.guard */
(function () {
  'use strict';
  if (window.KQ) return;

  var ICONS = {
    trash:  '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3"/>',
    help:   '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6M12 17h.01"/>',
    info:   '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
    warn:   '<path d="M12 4 3 20h18L12 4zM12 10v4M12 17h.01"/>',
    check:  '<circle cx="12" cy="12" r="9"/><path d="m8 12.5 3 3 5-6"/>',
    edit:   '<path d="M4 20h4L19 9a2.8 2.8 0 0 0-4-4L4 16v4zM13.5 6.5l4 4"/>',
    flask:  '<path d="M9 3h6M10 3v6L5 19a1.5 1.5 0 0 0 1.4 2h11.2A1.5 1.5 0 0 0 19 19l-5-10V3"/>',
    logout: '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3M10 17l-5-5 5-5M5 12h11"/>',
    plus:   '<path d="M12 5v14M5 12h14"/>'
  };
  var TONES = {
    gold:  { c: 'var(--gold, #c8922a)',  bg: 'rgba(200,146,42,.14)' },
    red:   { c: 'var(--red, #e05555)',   bg: 'rgba(224,85,85,.14)' },
    green: { c: 'var(--green, #4ecb71)', bg: 'rgba(78,203,113,.14)' }
  };

  var css = document.createElement('style');
  css.textContent =
    '.kq-ov{position:fixed;inset:0;z-index:100000;display:flex;align-items:center;justify-content:center;padding:18px;' +
      'background:rgba(8,6,3,.62);backdrop-filter:blur(3px);opacity:0;transition:opacity .18s ease;}' +
    '.kq-ov.in{opacity:1}' +
    '.kq-card{position:relative;width:360px;max-width:100%;max-height:92vh;overflow:auto;text-align:center;' +
      'background:var(--bg2,#17130d);border:1px solid var(--border,#2e271a);border-radius:20px;padding:30px 26px 20px;' +
      'box-shadow:0 24px 60px rgba(0,0,0,.55);color:var(--text,#f3ede0);' +
      'transform:translateY(8px) scale(.96);transition:transform .2s cubic-bezier(.2,.9,.3,1.2);}' +
    '.kq-ov.in .kq-card{transform:none}' +
    '.kq-x{position:absolute;top:12px;right:12px;width:30px;height:30px;border:none;border-radius:50%;background:transparent;' +
      'color:var(--text3,#9a8a70);font-size:20px;line-height:1;cursor:pointer;transition:background .15s,color .15s;}' +
    '.kq-x:hover{background:var(--bg3,#1f1a12);color:var(--text,#f3ede0)}' +
    '.kq-ico{width:64px;height:64px;margin:0 auto 16px;border-radius:50%;display:flex;align-items:center;justify-content:center;}' +
    '.kq-ico svg{width:30px;height:30px;fill:none;stroke:currentColor;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round}' +
    '.kq-title{margin:0 0 6px;font-size:18px;font-weight:800;line-height:1.3;color:var(--text,#f3ede0)}' +
    '.kq-msg{margin:0 0 4px;font-size:13px;line-height:1.55;color:var(--text3,#9a8a70);white-space:pre-line}' +
    '.kq-fields{margin-top:16px;text-align:left;display:flex;flex-direction:column;gap:12px}' +
    '.kq-f label{display:block;font-size:11px;font-weight:700;letter-spacing:.4px;text-transform:uppercase;color:var(--text3,#9a8a70);margin-bottom:5px}' +
    '.kq-f input[type=text],.kq-f input[type=number],.kq-f textarea{width:100%;box-sizing:border-box;padding:10px 12px;font:inherit;font-size:14px;' +
      'background:var(--bg3,#1f1a12);border:1px solid var(--border,#2e271a);border-radius:10px;color:var(--text,#f3ede0);outline:none;transition:border-color .15s}' +
    '.kq-f input:focus,.kq-f textarea:focus{border-color:var(--gold,#c8922a)}' +
    '.kq-f textarea{resize:vertical;min-height:64px}' +
    '.kq-f.chk label{display:flex;align-items:center;gap:8px;text-transform:none;letter-spacing:0;font-size:13px;font-weight:500;color:var(--text2,#cfc4ad);cursor:pointer;margin:0}' +
    '.kq-err{display:none;margin-top:4px;font-size:11px;color:var(--red,#e05555)}' +
    '.kq-f.bad .kq-err{display:block}.kq-f.bad input,.kq-f.bad textarea{border-color:var(--red,#e05555)}' +
    '.kq-ok{display:block;width:100%;margin-top:20px;padding:11px 16px;border-radius:999px;background:transparent;font:inherit;font-size:14px;' +
      'font-weight:700;cursor:pointer;border:1.5px solid var(--kq-c);color:var(--kq-c);transition:background .15s,color .15s,opacity .15s}' +
    '.kq-ok:hover:not(:disabled){background:var(--kq-c);color:#1a1000}' +
    '.kq-ok:disabled{opacity:.4;cursor:not-allowed}' +
    '.kq-cancel{display:inline-block;margin-top:10px;padding:6px 10px;border:none;background:none;font:inherit;font-size:13px;color:var(--text3,#9a8a70);cursor:pointer}' +
    '.kq-cancel:hover{color:var(--text,#f3ede0)}' +
    '@media(prefers-reduced-motion:reduce){.kq-ov,.kq-card{transition:none}}';
  document.head.appendChild(css);

  function el(tag, cls, html) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (html != null) e.innerHTML = html;
    return e;
  }

  var queue = [], showing = false;

  function open(opts) {
    opts = opts || {};
    return new Promise(function (resolve) {
      queue.push({ o: opts, resolve: resolve });
      next();
    });
  }
  function next() {
    if (showing || !queue.length) return;
    showing = true;
    var job = queue.shift();
    render(job.o, function (val) { showing = false; job.resolve(val); setTimeout(next, 30); });
  }

  function render(o, done) {
    var tone = TONES[o.tone || (o.danger ? 'red' : 'gold')] || TONES.gold;
    var prevFocus = document.activeElement;
    var ov = el('div', 'kq-ov');
    var card = el('div', 'kq-card');
    card.setAttribute('role', 'dialog');
    card.setAttribute('aria-modal', 'true');
    card.style.setProperty('--kq-c', tone.c);

    var x = el('button', 'kq-x', '&times;'); x.type = 'button'; x.setAttribute('aria-label', 'Tutup');
    var ico = el('div', 'kq-ico', '<svg viewBox="0 0 24 24">' + (ICONS[o.icon] || ICONS[o.danger ? 'warn' : 'help']) + '</svg>');
    ico.style.background = tone.bg; ico.style.color = tone.c;
    var title = el('h3', 'kq-title'); title.textContent = o.title || 'Konfirmasi';
    card.appendChild(x); card.appendChild(ico); card.appendChild(title);
    if (o.message) { var m = el('p', 'kq-msg'); m.textContent = o.message; card.appendChild(m); }

    var form = el('form'); form.noValidate = true;
    var inputs = [];
    if (o.fields && o.fields.length) {
      var wrap = el('div', 'kq-fields');
      o.fields.forEach(function (f, i) {
        var box = el('div', 'kq-f' + (f.type === 'checkbox' ? ' chk' : ''));
        var id = 'kq-f-' + i + '-' + Date.now();
        var input;
        if (f.type === 'checkbox') {
          var lb = el('label'); input = el('input'); input.type = 'checkbox'; input.checked = !!f.value;
          lb.appendChild(input); lb.appendChild(document.createTextNode(f.label || '')); box.appendChild(lb);
        } else {
          var l = el('label'); l.setAttribute('for', id); l.textContent = f.label || ''; box.appendChild(l);
          input = f.type === 'textarea' ? el('textarea') : el('input');
          if (f.type !== 'textarea') input.type = f.type === 'number' ? 'number' : 'text';
          input.id = id; input.value = f.value != null ? f.value : '';
          if (f.placeholder) input.placeholder = f.placeholder;
          if (f.maxlength) input.maxLength = f.maxlength;
          input.autocomplete = 'off';
          box.appendChild(input);
        }
        var err = el('div', 'kq-err'); err.textContent = f.error || 'Wajib diisi'; box.appendChild(err);
        wrap.appendChild(box);
        inputs.push({ f: f, input: input, box: box });
      });
      form.appendChild(wrap);
    }

    var ok = el('button', 'kq-ok'); ok.type = 'submit'; ok.textContent = o.okText || 'OK';
    form.appendChild(ok);
    card.appendChild(form);
    if (!o.hideCancel) {
      var cancel = el('button', 'kq-cancel'); cancel.type = 'button'; cancel.textContent = o.cancelText || 'Batal';
      card.appendChild(cancel);
      cancel.addEventListener('click', function () { close(null); });
    }
    ov.appendChild(card);
    document.body.appendChild(ov);
    requestAnimationFrame(function () { ov.classList.add('in'); });

    // OK mati sampai frasa konfirmasi cocok
    function phraseOk() {
      return inputs.every(function (r) {
        return !r.f.phrase || String(r.input.value).trim() === String(r.f.phrase);
      });
    }
    function sync() { ok.disabled = !phraseOk(); }
    inputs.forEach(function (r) { r.input.addEventListener('input', function () { r.box.classList.remove('bad'); sync(); }); });
    sync();

    var closed = false;
    function close(val) {
      if (closed) return; closed = true;
      document.removeEventListener('keydown', onKey, true);
      ov.classList.remove('in');
      setTimeout(function () {
        ov.remove();
        try { if (prevFocus && prevFocus.focus) prevFocus.focus(); } catch (e) {}
        done(val);
      }, 160);
    }
    function onKey(e) {
      if (e.key === 'Escape') { e.preventDefault(); close(null); }
    }
    document.addEventListener('keydown', onKey, true);
    x.addEventListener('click', function () { close(null); });
    ov.addEventListener('mousedown', function (e) { if (e.target === ov) close(null); });

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      if (ok.disabled) return;
      var bad = false, out = {};
      inputs.forEach(function (r) {
        var v = r.f.type === 'checkbox' ? r.input.checked : String(r.input.value).trim();
        if (r.f.required && !v) { r.box.classList.add('bad'); bad = true; }
        if (!bad && r.f.pattern && v && !new RegExp(r.f.pattern).test(v)) {
          r.box.classList.add('bad'); r.box.querySelector('.kq-err').textContent = r.f.error || 'Format tidak sesuai'; bad = true;
        }
        out[r.f.name] = v;
      });
      if (bad) { var first = form.querySelector('.bad input, .bad textarea'); if (first) first.focus(); return; }
      close(inputs.length ? out : true);
    });

    setTimeout(function () {
      var t = inputs.length ? inputs.find(function (r) { return r.f.type !== 'checkbox'; }) : null;
      if (t) { t.input.focus(); if (t.input.select) t.input.select(); } else ok.focus();
    }, 60);
  }

  function confirmFn(opts) {
    return open(Object.assign({ okText: 'Ya, lanjutkan' }, opts)).then(function (v) { return !!v; });
  }
  function alertFn(opts) {
    if (typeof opts === 'string') opts = { message: opts };
    var msg = String(opts.message || '');
    var low = msg.toLowerCase();
    var gagal = /gagal|error|tidak (valid|bisa|dapat)|❌|✗/.test(low);
    return open(Object.assign({
      title: gagal ? 'Terjadi kendala' : 'Pemberitahuan',
      icon: gagal ? 'warn' : 'info', tone: gagal ? 'red' : 'gold',
      okText: 'Mengerti', hideCancel: true
    }, opts));
  }

  function toast(msg, type) {
    var t = document.getElementById('toast');
    if (t) {
      t.innerHTML = (type === 'success' ? '✓ ' : type === 'error' ? '✗ ' : 'ℹ ') + String(msg).replace(/</g, '&lt;');
      t.className = 'toast ' + (type || 'info') + ' show';
      clearTimeout(toast._t);
      toast._t = setTimeout(function () { t.classList.remove('show'); }, 3200);
      return;
    }
    var n = el('div');
    n.textContent = msg;
    n.style.cssText = 'position:fixed;bottom:24px;left:50%;transform:translateX(-50%);z-index:100001;padding:10px 18px;border-radius:12px;font-size:13px;font-weight:600;' +
      'background:var(--bg2,#17130d);border:1px solid var(--border,#2e271a);color:' + (type === 'error' ? 'var(--red,#e05555)' : 'var(--gold,#c8922a)') + ';box-shadow:0 8px 24px rgba(0,0,0,.5)';
    document.body.appendChild(n);
    setTimeout(function () { n.remove(); }, 3200);
  }

  // Bungkus fungsi lama yang memakai confirm() sinkron: tangkap pesannya, tampilkan pop-up, lalu jalankan ulang
  function guard(name, opt) {
    opt = opt || {};
    var orig = window[name];
    if (typeof orig !== 'function' || orig.__kqGuard) return false;
    var wrapped = function () {
      var self = this, args = arguments, asked = null;
      var nativeConfirm = window.confirm;
      window.confirm = function (m) { if (asked === null) asked = String(m == null ? '' : m); return false; };
      var r;
      try { r = orig.apply(self, args); } finally { window.confirm = nativeConfirm; }
      if (asked === null) return r;

      var msg = asked;
      if (opt.skipFirstLine) msg = msg.split('\n').slice(1).join('\n').replace(/^\s+/, '');
      msg = msg.replace(/^[⚠️\s]+/, '');
      var fields = opt.reason
        ? [{ name: 'alasan', label: 'Alasan (tercatat di riwayat)', type: 'text', required: true, placeholder: 'Contoh: data uji coba', maxlength: 150 }]
        : [];
      open({
        icon: opt.icon || (opt.danger ? 'trash' : 'help'),
        title: opt.title || 'Konfirmasi',
        message: msg, fields: fields, danger: !!opt.danger,
        okText: opt.okText || 'Ya, lanjutkan'
      }).then(function (v) {
        if (!v) return;
        var prevAlasan = window.__alasanAudit;
        if (opt.reason) window.__alasanAudit = v.alasan;
        window.confirm = function () { return true; };
        try { orig.apply(self, args); }
        finally { window.confirm = nativeConfirm; if (opt.reason) window.__alasanAudit = prevAlasan || null; }
      });
    };
    wrapped.__kqGuard = true;
    window[name] = wrapped;
    return true;
  }

  window.KQ = { open: open, confirm: confirmFn, alert: alertFn, toast: toast, guard: guard };

  // alert() bawaan jadi pop-up
  window.alert = function (m) { alertFn(String(m == null ? '' : m)); };
})();