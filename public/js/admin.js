// صفحة دخول لوحة التحكم - متصلة بالخادم
(function () {
  const $ = id => document.getElementById(id);
  const root = document.documentElement;

  // ===== الاتصال بالخادم (js/api.js) =====
  const api = (path, body) => (body === undefined ? Api.get('admin/auth/' + path) : Api.post('admin/auth/' + path, body));
  const goDashboard = () => { location.href = '/dashboard'; };
  // رابط صفحة الدخول (/admin أو الرابط السري): يُرسل مع الدخول، ونتذكره للرجوع إليه بعد تسجيل الخروج
  const GATE = location.pathname.replace(/^\/+|\/+$/g, '');
  try { localStorage.setItem('mj-admin-gate', '/' + GATE); } catch (e) {}

  // رابط الاستعادة من البريد يرجع هنا: ?reset=1 نموذج كلمة المرور الجديدة، و ?reset=invalid رابط منتهي
  const RESET = new URLSearchParams(location.search).get('reset');

  // إذا كان المدير مسجلاً بالفعل، افتح لوحة التحكم مباشرة (إلا إذا جاء من رابط الاستعادة)
  if (!RESET) api('me').then(goDashboard).catch(() => {});

  // ===== التنقل بين الشاشات =====
  function go(name) {
    ['login', 'otp', 'forgot', 'reset'].forEach(k => { $('v-' + k).hidden = k !== name; });
    const first = document.querySelector('#v-' + name + ' input');
    if (first) first.focus();
  }
  document.querySelectorAll('[data-go]').forEach(b => b.addEventListener('click', () => go(b.dataset.go)));

  function showMsg(id, text, ok) { const m = $(id); m.classList.toggle('ok', !!ok); m.textContent = text; m.classList.add('on'); }
  function clearMsg(id) { $(id).classList.remove('on'); }
  async function busy(btn, text, fn) {
    const old = btn.textContent;
    btn.disabled = true; btn.textContent = text;
    try { await fn(); } finally { btn.disabled = false; btn.textContent = old; }
  }

  // إظهار / إخفاء كلمة المرور
  const EYE = $('eye').innerHTML;
  const EYE_OFF = '<svg viewBox="0 0 24 24"><path d="M3 3l18 18M10.6 5.1A9.8 9.8 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4.1M6.6 6.6A17 17 0 0 0 2 12s3.6 7 10 7a9.6 9.6 0 0 0 5.4-1.6"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>';
  $('eye').addEventListener('click', function () {
    const p = $('p'), show = p.type === 'password';
    p.type = show ? 'text' : 'password';
    this.innerHTML = show ? EYE_OFF : EYE;
    this.classList.toggle('on', show);
    this.setAttribute('aria-label', show ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور');
  });

  // تنبيه Caps Lock
  ['keydown', 'keyup'].forEach(ev => $('p').addEventListener(ev, e => {
    if (e.getModifierState) $('caps').hidden = !e.getModifierState('CapsLock');
  }));

  // ===== 1) تسجيل الدخول =====
  ['u', 'p'].forEach(id => $(id).addEventListener('input', () => $(id).classList.remove('invalid')));
  $('v-login').addEventListener('submit', e => {
    e.preventDefault();
    clearMsg('e1');
    const u = $('u'), p = $('p');
    u.classList.toggle('invalid', !u.value.trim());
    p.classList.toggle('invalid', !p.value);
    if (!u.value.trim() || !p.value) {
      showMsg('e1', 'اكتب البريد الإلكتروني أو اسم المستخدم وكلمة المرور.');
      (u.value.trim() ? p : u).focus();
      return;
    }
    busy($('b1'), 'جارٍ التحقق…', async () => {
      try {
        const r = await api('login', { login: u.value.trim(), password: p.value, remember: $('rm').checked, gate: GATE });
        if (!r.twoFactor) return goDashboard();
        $('hint').textContent = r.emailHint || 'بريدك الإلكتروني';
        go('otp');
        startTimer();
      } catch (err) {
        p.classList.add('invalid');
        p.select();
        showMsg('e1', err.message);
      }
    });
  });

  // ===== 2) رمز التحقق =====
  const box = $('otp'), cells = [];
  for (let i = 0; i < 6; i++) {
    const x = document.createElement('input');
    x.type = 'text'; x.inputMode = 'numeric'; x.maxLength = 1;
    x.autocomplete = i ? 'off' : 'one-time-code';
    x.setAttribute('aria-label', 'الخانة ' + (i + 1));
    x.addEventListener('input', () => {
      x.value = x.value.replace(/\D/g, '');
      if (x.value && cells[i + 1]) cells[i + 1].focus();
      clearMsg('e2');
      if (cells.every(c => c.value)) $('v-otp').requestSubmit();   // إرسال تلقائي عند اكتمال الرمز
    });
    x.addEventListener('keydown', e => {
      if (e.key === 'Backspace' && !x.value && cells[i - 1]) cells[i - 1].focus();
      if (e.key === 'ArrowLeft' && cells[i - 1]) cells[i - 1].focus();
      if (e.key === 'ArrowRight' && cells[i + 1]) cells[i + 1].focus();
    });
    x.addEventListener('paste', e => {
      const t = (e.clipboardData.getData('text') || '').replace(/\D/g, '').slice(0, 6);
      if (!t) return;
      e.preventDefault();
      cells.forEach((y, j) => { y.value = t[j] || ''; });
      cells[Math.min(t.length, 5)].focus();
      if (t.length === 6) $('v-otp').requestSubmit();
    });
    cells.push(x); box.appendChild(x);
  }
  $('v-otp').addEventListener('submit', e => {
    e.preventDefault();
    clearMsg('e2');
    const code = cells.map(c => c.value).join('');
    if (code.length < 6) { showMsg('e2', 'أدخل الرمز كاملاً (6 أرقام).'); return; }
    if ($('b2').disabled) return;
    busy($('b2'), 'جارٍ التأكيد…', async () => {
      try {
        await api('verify', { code });
        goDashboard();
      } catch (err) {
        showMsg('e2', err.message);
        cells.forEach(c => { c.value = ''; });
        cells[0].focus();
        if (err.status === 401) setTimeout(() => go('login'), 1500);
      }
    });
  });

  // إعادة الإرسال بعد 30 ثانية
  let timer, sec = 0;
  function startTimer() {
    clearInterval(timer);
    sec = 30;
    const tick = () => {
      $('cd').textContent = sec > 0 ? `(بعد ${sec} ث)` : '';
      $('rs').disabled = sec > 0;
      if (sec <= 0) clearInterval(timer);
      sec--;
    };
    tick();
    timer = setInterval(tick, 1000);
  }
  $('rs').addEventListener('click', async () => {
    if (sec > 0) return;
    clearMsg('e2');
    try {
      await api('resend', {});
      cells.forEach(c => { c.value = ''; });
      cells[0].focus();
      showMsg('e2', 'تم إرسال رمز جديد.', true);
      startTimer();
    } catch (err) { showMsg('e2', err.message); }
  });

  // ===== 3) استعادة كلمة المرور =====
  $('v-forgot').addEventListener('submit', e => {
    e.preventDefault();
    clearMsg('e3');
    const v = $('fe').value.trim();
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v)) { showMsg('e3', 'اكتب بريداً إلكترونياً صحيحاً.'); $('fe').focus(); return; }
    busy($('b3'), 'جارٍ الإرسال…', async () => {
      try {
        const r = await api('forgot', { email: v, gate: GATE });
        showMsg('e3', r.message, true);
      } catch (err) { showMsg('e3', err.message); }
    });
  });

  // ===== 4) كلمة مرور جديدة من رابط البريد =====
  const cleanUrl = () => history.replaceState(null, '', location.pathname);
  $('v-reset').addEventListener('submit', e => {
    e.preventDefault();
    clearMsg('e4');
    const a = $('np').value, b = $('np2').value;
    if (a.length < 8 || !/[A-Za-z]/.test(a) || !/\d/.test(a)) { showMsg('e4', 'كلمة المرور 8 أحرف على الأقل، وفيها حروف إنجليزية وأرقام إنجليزية (0-9).'); $('np').focus(); return; }
    if (a !== b) { showMsg('e4', 'تأكيد كلمة المرور غير مطابق.'); $('np2').focus(); return; }
    busy($('b4'), 'جارٍ الحفظ…', async () => {
      try {
        const r = await api('reset', { password: a, password_confirmation: b });
        $('v-reset').reset();
        cleanUrl();
        go('login');
        showMsg('e1', r.message, true);
      } catch (err) {
        if (err.status !== 410) { showMsg('e4', err.message); return; }
        cleanUrl();
        go('forgot');
        showMsg('e3', err.message);
      }
    });
  });
  if (RESET === '1') go('reset');
  else if (RESET) {
    cleanUrl();
    go('forgot');
    showMsg('e3', 'انتهت صلاحية الرابط أو استُخدم من قبل. اطلب رابطاً جديداً.');
  }

  // ===== الوضع الليلي / النهاري =====
  try { const t = localStorage.getItem('admin-theme'); if (t) root.dataset.theme = t; } catch (e) {}
  function isDark() {
    return root.dataset.theme === 'dark' || (!root.dataset.theme && matchMedia('(prefers-color-scheme: dark)').matches);
  }
  function label() { $('th').textContent = isDark() ? 'الوضع النهاري' : 'الوضع الليلي'; }
  label();
  $('th').addEventListener('click', () => {
    root.dataset.theme = isDark() ? 'light' : 'dark';
    try { localStorage.setItem('admin-theme', root.dataset.theme); } catch (e) {}
    label();
  });

  $('year').textContent = new Date().getFullYear();
})();
