// لوحة التحكم - بيانات تجريبية للتصميم (تُستبدل ببيانات الخادم لاحقاً)
(function () {
  const $ = id => document.getElementById(id);
  const byCode = code => COUNTRIES.find(c => c.code === code);
  const flag = code => `<span class="flag" title="${byCode(code).name}">${flagSVG(code)}</span>`;
  const kwd = v => v.toLocaleString('en', { minimumFractionDigits: 3, maximumFractionDigits: 3 }) + ' د.ك';

  // ===== البيانات =====
  const STATUS = {
    'جديد': 'p-new', 'قيد التجهيز': 'p-pr', 'تم الشحن': 'p-sh', 'مكتمل': 'p-ok', 'ملغي': 'p-x'
  };
  // [رقم الطلب، العميل، الدولة، المنتج، الكمية، الحالة، الإجمالي، الوقت]
  const ORDERS = [
    ['#M-1048', 'سلمان العتيبي', 'KW', 'سماعة لاسلكية', 2, 'قيد التجهيز', 34.5, 'اليوم 17:12'],
    ['#M-1047', 'نورة القحطاني', 'SA', 'ريد ماجيك 10 برو', 1, 'جديد', 289, 'اليوم 16:40'],
    ['#M-1046', 'خالد الهاجري', 'KW', 'شاحن سريع 65W', 3, 'جديد', 12.9, 'اليوم 15:03'],
    ['#M-1045', 'محمد البلوشي', 'OM', 'ساعة ذكية', 1, 'تم الشحن', 21.5, 'اليوم 12:25'],
    ['#M-1044', 'ريم الدوسري', 'QA', 'كابل Type-C', 4, 'مكتمل', 9.8, 'أمس 21:50'],
    ['#M-1043', 'عبدالله المنصوري', 'AE', 'يد تحكم ألعاب', 1, 'مكتمل', 18.7, 'أمس 19:11'],
    ['#M-1042', 'فهد السبيعي', 'SA', 'ريد ماجيك 10 برو أسود', 1, 'تم الشحن', 279, 'أمس 14:36'],
    ['#M-1041', 'أحمد الرشيدي', 'KW', 'شاحن سريع 65W', 1, 'ملغي', 7.5, 'قبل يومين'],
    ['#M-1040', 'هند الكندري', 'KW', 'ريد ماجيك 10 برو', 1, 'مكتمل', 289, 'قبل يومين'],
    ['#M-1039', 'سعود العنزي', 'SA', 'سماعة + كابل', 2, 'مكتمل', 29.2, 'قبل 3 أيام']
  ];
  // [المنتج، الصورة أو الحرف، القسم، السعر، المخزون، ظاهر؟]
  const PRODUCTS = [
    ['ريد ماجيك 10 برو', 'images/cat-1.webp', 'هواتف الألعاب', 289, 6, true],
    ['ريد ماجيك 10 برو أسود', 'images/cat-2.webp', 'هواتف الألعاب', 279, 3, true],
    ['سماعة لاسلكية', 'س', 'سماعات', 17.25, 14, true],
    ['شاحن سريع 65W', 'ش', 'شواحن وكابلات', 4.3, 48, true],
    ['كابل Type-C', 'ك', 'شواحن وكابلات', 2.45, 2, true],
    ['ساعة ذكية', 'س', 'ساعات ذكية', 21.5, 0, false],
    ['يد تحكم ألعاب', 'ي', 'أجهزة الألعاب', 18.7, 22, true]
  ];
  const TOP = [['شاحن سريع 65W', 142], ['سماعة لاسلكية', 97], ['كابل Type-C', 81], ['ريد ماجيك 10 برو', 44]];
  const SHARE = [['KW', 46], ['SA', 28], ['AE', 12], ['QA', 8], ['OM', 6]];

  // عدد الطلبات الجديدة في القائمة
  const updateNewCount = () => { $('newCount').textContent = ORDERS.filter(o => o[5] === 'جديد').length; };

  // ===== صف الطلب =====
  function statusCell(o, i, editable) {
    if (!editable) return `<span class="pill ${STATUS[o[5]]}">${o[5]}</span>`;
    return `<select class="status-sel pill ${STATUS[o[5]]}" data-i="${i}" aria-label="حالة الطلب ${o[0]}">` +
      Object.keys(STATUS).map(s => `<option${s === o[5] ? ' selected' : ''}>${s}</option>`).join('') + '</select>';
  }
  function orderRow(o, full) {
    const i = ORDERS.indexOf(o);
    return '<tr>' +
      `<td><span class="id">${o[0]}</span></td>` +
      `<td>${o[1]}</td>` +
      `<td><span class="cty-cell">${flag(o[2])}${full ? byCode(o[2]).name : ''}</span></td>` +
      (full ? `<td>${o[3]} × ${o[4]}</td>` : '') +
      `<td>${statusCell(o, i, full)}</td>` +
      `<td class="num">${kwd(o[6])}</td>` +
      (full ? `<td>${o[7]}</td>` : '') +
      '</tr>';
  }

  // أحدث الطلبات
  function drawLatest() {
    $('t1').innerHTML = '<thead><tr><th>الطلب</th><th>العميل</th><th>الدولة</th><th>الحالة</th><th class="num">الإجمالي</th></tr></thead><tbody>' +
      ORDERS.slice(0, 6).map(o => orderRow(o, false)).join('') + '</tbody>';
  }

  // صفحة الطلبات مع البحث والفلترة
  $('os').innerHTML += Object.keys(STATUS).map(s => `<option>${s}</option>`).join('');
  $('oc').innerHTML += COUNTRIES.map(c => `<option value="${c.code}">${c.name}</option>`).join('');
  function drawOrders() {
    const q = $('oq').value.trim(), s = $('os').value, c = $('oc').value;
    const list = ORDERS.filter(o => (!q || (o[0] + o[1]).includes(q)) && (!s || o[5] === s) && (!c || o[2] === c));
    $('t2').innerHTML = '<thead><tr><th>الطلب</th><th>العميل</th><th>الدولة</th><th>المنتج</th><th>الحالة</th><th class="num">الإجمالي</th><th>الوقت</th></tr></thead><tbody>' +
      (list.length ? list.map(o => orderRow(o, true)).join('') : '<tr><td colspan="7" style="text-align:center;color:var(--mut)">لا توجد طلبات مطابقة</td></tr>') +
      '</tbody>';
    $('ocnt').textContent = `${list.length} من ${ORDERS.length} طلب (أمثلة)`;
  }
  ['oq', 'os', 'oc'].forEach(id => $(id).addEventListener('input', drawOrders));
  $('t2').addEventListener('change', e => {
    const sel = e.target.closest('.status-sel');
    if (!sel) return;
    const o = ORDERS[+sel.dataset.i];
    o[5] = sel.value;
    sel.className = `status-sel pill ${STATUS[o[5]]}`;
    drawLatest();
    updateNewCount();
  });

  // المنتجات
  function drawProducts() {
    $('t3').innerHTML = '<thead><tr><th>المنتج</th><th>القسم</th><th class="num">السعر</th><th>المخزون</th><th>الظهور</th></tr></thead><tbody>' +
      PRODUCTS.map(p => {
        const col = p[4] === 0 ? 'var(--r)' : p[4] <= 5 ? 'var(--c1)' : 'var(--g)';
        const thumb = p[1].includes('/') ? `<img src="${p[1]}" alt="">` : p[1];
        return `<tr><td><div class="pr"><span class="thumb">${thumb}</span><b>${p[0]}</b></div></td>` +
          `<td>${p[2]}</td><td class="num">${kwd(p[3])}</td>` +
          `<td><div class="st"><span class="tr"><i style="width:${Math.min(100, p[4] * 2.5)}%;background:${col}"></i></span><span>${p[4]}</span></div></td>` +
          `<td><button class="tg${p[5] ? ' on' : ''}" aria-label="الظهور في المتجر: ${p[0]}" aria-pressed="${p[5]}"></button></td></tr>`;
      }).join('') + '</tbody>';
  }
  $('t3').addEventListener('click', e => {
    const b = e.target.closest('.tg');
    if (!b) return;
    b.classList.toggle('on');
    b.setAttribute('aria-pressed', b.classList.contains('on'));
  });

  // تنبيهات المخزون والأكثر مبيعاً والدول
  $('al').innerHTML = PRODUCTS.filter(p => p[4] <= 5).map(p =>
    `<div><span>${p[0]}</span><span class="pill ${p[4] === 0 ? 'p-x' : 'p-pr'}">${p[4] === 0 ? 'نفد' : 'متبقي ' + p[4]}</span></div>`
  ).join('');
  $('top').innerHTML = TOP.map(t =>
    `<div class="bar"><div class="t"><span>${t[0]}</span><b>${t[1]}</b></div><div class="tr"><i style="width:${t[1] / TOP[0][1] * 100}%"></i></div></div>`
  ).join('');
  $('cty').innerHTML = SHARE.map(([code, v]) =>
    `<div class="bar"><div class="t"><span>${flag(code)}${byCode(code).name}</span><b>${v}%</b></div><div class="tr"><i style="width:${v / SHARE[0][1] * 100}%"></i></div></div>`
  ).join('');

  // ===== رسم المبيعات =====
  function series(n, seed, base) {
    const a = [];
    for (let i = 0; i < n; i++) {
      const v = base + Math.sin((i + seed) * 0.9) * base * .22 + Math.cos(i * 1.7 + seed) * base * .12 + i * base * .012;
      a.push(Math.round(v * 10) / 10);
    }
    return a;
  }
  function chart(n) {
    const cur = series(n, 2, 150), prev = series(n, 5, 135);
    const W = 640, H = 250, l = 44, r = 12, t = 12, b = 26;
    const mx = Math.ceil(Math.max(...cur, ...prev) / 40) * 40, iw = W - l - r, ih = H - t - b;
    const x = i => W - r - i * iw / (n - 1);   // اليوم على اليمين (RTL)
    const y = v => t + ih - v / mx * ih;
    let s = '';
    for (let g = 0; g <= 4; g++) {
      const gv = mx / 4 * g, gy = y(gv);
      s += `<line x1="${l}" x2="${W - r}" y1="${gy}" y2="${gy}" stroke="var(--grid)"/><text x="${l - 6}" y="${gy + 4}" text-anchor="end">${gv}</text>`;
    }
    const pts = a => a.map((v, i) => `${x(i)},${y(v)}`).join(' ');
    s += `<path d="M${x(0)},${y(0)} L${pts(cur).split(' ').join(' L')} L${x(n - 1)},${y(0)}Z" fill="var(--c1)" opacity=".12" stroke="none"/>`;
    s += `<polyline points="${pts(prev)}" fill="none" stroke="var(--c2)" stroke-width="1.6" stroke-dasharray="4 4" opacity=".8"/>`;
    s += `<polyline points="${pts(cur)}" fill="none" stroke="var(--c1)" stroke-width="2.4"/>`;
    s += `<circle cx="${x(0)}" cy="${y(cur[0])}" r="4.5" fill="var(--c1)" stroke="var(--card)" stroke-width="2"/>`;
    const step = n > 14 ? 5 : n > 7 ? 3 : 1;
    for (let i = 0; i < n; i += step) s += `<text x="${x(i)}" y="${H - 8}" text-anchor="middle">${i === 0 ? 'اليوم' : 'قبل ' + i + ' ي'}</text>`;
    $('chart').innerHTML = s;

    const tot = cur.reduce((a, c) => a + c, 0), pv = prev.reduce((a, c) => a + c, 0), ord = Math.round(tot / 17.5);
    $('k1').textContent = tot.toLocaleString('en', { maximumFractionDigits: 0 }) + ' د.ك';
    $('k2').textContent = ord;
    $('k3').textContent = (tot / ord).toFixed(1) + ' د.ك';
    $('k4').textContent = Math.round(ord * .38);
    $('d1').textContent = '▲ ' + Math.round((tot / pv - 1) * 100) + '%';
    $('topLbl').textContent = `آخر ${n} يوم`;
  }
  $('range').addEventListener('click', e => {
    const b = e.target.closest('button');
    if (!b) return;
    $('range').querySelectorAll('button').forEach(x => x.classList.toggle('on', x === b));
    chart(+b.dataset.n);
  });

  // ===== التنقل بين الصفحات =====
  const TITLES = { home: 'الرئيسية', orders: 'الطلبات', products: 'المنتجات', categories: 'الأقسام', brands: 'العلامات التجارية', media: 'الوسائط', settings: 'الإعدادات' };
  function closeSide() { $('side').classList.remove('open'); $('shade').classList.remove('on'); }
  function view(v, el) {
    document.querySelectorAll('.view').forEach(s => { s.hidden = s.id !== v; });
    document.querySelectorAll('.nav').forEach(n => n.classList.toggle('on', n === el || (v !== 'soon' && n.dataset.v === v)));
    const title = v === 'soon' ? (el && el.dataset.title) || 'قريباً' : TITLES[v];
    $('ttl').textContent = title;
    if (v === 'soon') $('soonTitle').textContent = title + ' · قريباً';
    if (v === 'settings') loadSettings();
    document.dispatchEvent(new CustomEvent('dash:view', { detail: v }));
    closeSide();
    history.replaceState(null, '', v === 'home' || v === 'soon' ? location.pathname : '#' + v);
    window.scrollTo(0, 0);
  }
  document.addEventListener('click', e => {
    const b = e.target.closest('[data-v]');
    if (b) view(b.dataset.v, b.classList.contains('nav') ? b : null);
  });
  $('burger').addEventListener('click', () => { $('side').classList.add('open'); $('shade').classList.add('on'); });
  $('shade').addEventListener('click', closeSide);
  document.addEventListener('keydown', e => { if (e.key === 'Escape') closeSide(); });

  // البحث العام في الشريط العلوي يفتح صفحة الطلبات
  $('gsearch').addEventListener('keydown', e => {
    if (e.key !== 'Enter') return;
    $('oq').value = $('gsearch').value;
    view('orders');
    drawOrders();
  });

  // الوضع الليلي
  const root = document.documentElement;
  try { const t = localStorage.getItem('admin-theme'); if (t) root.dataset.theme = t; } catch (e) {}
  $('themeBtn').addEventListener('click', () => {
    const dark = root.dataset.theme === 'dark' || (!root.dataset.theme && matchMedia('(prefers-color-scheme: dark)').matches);
    root.dataset.theme = dark ? 'light' : 'dark';
    try { localStorage.setItem('admin-theme', root.dataset.theme); } catch (e) {}
  });

  // ===== الإعدادات =====
  const sForm = $('settingsForm');
  const toggles = [...sForm.querySelectorAll('.tg[data-key]')];
  let canEdit = true, settingsLoaded = false;

  const setToggle = (btn, on) => { btn.classList.toggle('on', on); btn.setAttribute('aria-checked', on); };
  const isOn = btn => btn.getAttribute('aria-checked') === 'true';
  function updateWarn() { $('accountsWarn').hidden = toggles.some(isOn); }
  function settingsMsg(text, type) { const m = $('settingsMsg'); m.textContent = text; m.className = 'save-msg ' + (type || ''); }

  toggles.forEach(btn => btn.addEventListener('click', () => {
    if (!canEdit) return;
    setToggle(btn, !isOn(btn));
    updateWarn();
    settingsMsg('لديك تغييرات غير محفوظة.');
  }));
  sForm.addEventListener('input', e => {
    e.target.closest('.fld')?.classList.remove('invalid');
    settingsMsg('لديك تغييرات غير محفوظة.');
  });

  function fillSettings({ store, customer_accounts: acc }) {
    $('sNameAr').value = store.name_ar || '';
    $('sNameEn').value = store.name_en || '';
    $('sEmail').value = store.email || '';
    $('sPhone').value = store.phone || '';
    toggles.forEach(btn => setToggle(btn, !!acc[btn.dataset.key]));
    updateWarn();
  }

  async function loadSettings() {
    if (settingsLoaded) return;
    settingsMsg('جارٍ التحميل…');
    try {
      fillSettings(await Api.get('admin/settings'));
      settingsLoaded = true;
      settingsMsg('');
    } catch (err) { settingsMsg(err.message, 'err'); }
  }

  sForm.addEventListener('submit', async e => {
    e.preventDefault();
    if (!canEdit) return;
    sForm.querySelectorAll('.fld.invalid').forEach(f => f.classList.remove('invalid'));
    const payload = {
      store: { name_ar: $('sNameAr').value.trim(), name_en: $('sNameEn').value.trim(), email: $('sEmail').value.trim(), phone: $('sPhone').value.trim() },
      customer_accounts: Object.fromEntries(toggles.map(b => [b.dataset.key, isOn(b)]))
    };
    const btn = $('settingsSave');
    btn.disabled = true;
    settingsMsg('جارٍ الحفظ…');
    try {
      const r = await Api.put('admin/settings', payload);
      fillSettings(r);
      settingsMsg('✓ ' + r.message, 'ok');
    } catch (err) {
      // إظهار الخطأ تحت الحقل نفسه
      Object.entries(err.fields || {}).forEach(([name, msgs]) => {
        const fld = sForm.querySelector(`[name="${name}"]`)?.closest('.fld');
        if (fld) { fld.classList.add('invalid'); fld.querySelector('.ferr').textContent = msgs[0]; }
      });
      sForm.querySelector('.fld.invalid .fi')?.focus();
      settingsMsg(err.message, 'err');
    } finally { btn.disabled = false; }
  });

  // ===== التحقق من تسجيل دخول المدير =====
  const ROLES = { owner: 'المالك', manager: 'مدير', staff: 'موظف' };
  Api.get('admin/auth/me')
    .then(({ admin }) => {
      $('meName').textContent = admin.name;
      $('meSub').textContent = `${admin.role_ar || ROLES[admin.role] || admin.role} · ${admin.username || admin.email}`;
      $('meAv').textContent = admin.name.trim().charAt(0) || 'م';
      $('helloName').textContent = admin.name;
      // الموظف يرى الإعدادات بدون تعديل
      canEdit = admin.role !== 'staff';
      $('settingsReadonly').hidden = canEdit;
      $('settingsSave').hidden = !canEdit;
      sForm.querySelectorAll('input, .tg').forEach(el => { el.disabled = !canEdit; });
      root.classList.remove('auth-pending');
      window.AdminMe = admin;
      checkSystem(admin);
      document.dispatchEvent(new CustomEvent('admin:ready', { detail: admin }));
    })
    .catch(() => { location.replace('admin.html'); });

  // ===== تحديث قاعدة البيانات بعد رفع نسخة جديدة =====
  async function checkSystem(admin) {
    try {
      const r = await Api.get('admin/system/status');
      if (!r.pending.length) return;
      $('sysBar').hidden = false;
      if (admin.role !== 'owner') {
        $('sysBtn').hidden = true;
        $('sysText').textContent = 'رفعت نسخة جديدة من المتجر وتحتاج قاعدة البيانات إلى تحديث. اطلب من مالك المتجر الدخول والضغط على «تحديث الآن».';
      }
    } catch (e) { /* */ }
  }
  $('sysBtn').addEventListener('click', async () => {
    const btn = $('sysBtn');
    btn.disabled = true;
    btn.textContent = 'جارٍ التحديث…';
    try {
      const r = await Api.post('admin/system/migrate');
      $('sysBar').classList.add('ok');
      $('sysBar').querySelector('b').textContent = '✓ ' + r.message;
      $('sysText').textContent = 'سيتم تحديث الصفحة الآن…';
      btn.hidden = true;
      setTimeout(() => location.reload(), 1200);
    } catch (e) {
      $('sysText').textContent = e.message;
      btn.disabled = false;
      btn.textContent = 'حاول مرة أخرى';
    }
  });

  $('logoutBtn').addEventListener('click', async () => {
    try {
      await Api.post('admin/auth/logout');
    } catch (e) {
      // حتى لو فشل الطلب نرجع لصفحة الدخول
    } finally {
      location.replace('admin.html');
    }
  });

  drawLatest(); drawOrders(); drawProducts(); chart(14); updateNewCount();
  // فتح صفحة مباشرة من الرابط، مثل dashboard.html#categories
  const fromHash = () => {
    const v = location.hash.slice(1);
    if (TITLES[v] && $(v).hidden) view(v, document.querySelector(`.nav[data-v="${v}"]`));
  };
  window.addEventListener('hashchange', fromHash);
  fromHash();
})();
