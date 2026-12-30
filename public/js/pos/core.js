// نقطة البيع والمخزون داخل لوحة التحكم — النواة (تُحمَّل عند أول فتح من public/js/dashboard-pos.js)
// الأدوات المشتركة (Api, sheet, toast…) + المخزون: الرئيسية، المشتريات، الموردين، الحركة، الملصقات.
// المنتجات نفسها تُدار من صفحة «المنتجات» في اللوحة. الواجهات: /api/admin/systempos/* (routes/systempos.php)
(function () {
  'use strict';
  const $ = (s, el = document) => el.querySelector(s);
  const $$ = (s, el = document) => [...el.querySelectorAll(s)];
  const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const money = n => (Math.round((Number(n) || 0) * 1000) / 1000).toLocaleString('en-US', { minimumFractionDigits: 3, maximumFractionDigits: 3 });
  const kwd = n => `${money(n)} <small class="muted">د.ك</small>`;
  const int = n => (Number(n) || 0).toLocaleString('en-US');
  const signed = n => (n > 0 ? '+' : '') + int(n);
  const debounce = (fn, ms) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };
  const today = () => new Date(Date.now() + 3 * 3600e3).toISOString().slice(0, 10);   // الكويت UTC+3
  const dt = s => {
    if (!s) return '';
    const d = new Date(/T|Z/.test(s) ? s : String(s).replace(' ', 'T') + 'Z');
    if (isNaN(d)) return esc(s);
    return d.toLocaleString('ar-KW-u-nu-latn', { timeZone: 'Asia/Kuwait', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' });
  };
  const dOnly = s => s ? new Date(s + 'T12:00:00').toLocaleDateString('ar-KW-u-nu-latn', { day: 'numeric', month: 'short', year: 'numeric' }) : '';
  const icon = (d) => `<svg viewBox="0 0 24 24">${d}</svg>`;
  const I = {
    home: icon('<path d="M3 11.5 12 4l9 7.5"/><path d="M5.5 10v9a1 1 0 0 0 1 1H10v-5h4v5h3.5a1 1 0 0 0 1-1v-9"/>'),
    box: icon('<path d="m12 3 8 4.5v9L12 21l-8-4.5v-9z"/><path d="m4 7.5 8 4.5 8-4.5M12 12v9"/>'),
    cart: icon('<path d="M3 4h2l2.2 10.2a1 1 0 0 0 1 .8h8.9a1 1 0 0 0 1-.8L20 8H6.2"/><circle cx="9" cy="19" r="1.4"/><circle cx="17" cy="19" r="1.4"/>'),
    truck: icon('<path d="M3 6h11v10H3zM14 9h4l3 3v4h-7"/><circle cx="7" cy="17.5" r="1.6"/><circle cx="17" cy="17.5" r="1.6"/>'),
    clip: icon('<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1M9 10l2 2 4-4M9 16h6"/>'),
    more: icon('<circle cx="5" cy="12" r="1.4"/><circle cx="12" cy="12" r="1.4"/><circle cx="19" cy="12" r="1.4"/>'),
    users: icon('<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.5-4 3-6 6.5-6s6 2 6.5 6M16 4.5a3.5 3.5 0 0 1 0 7M18 14c2 .6 3.3 2.4 3.5 6"/>'),
    move: icon('<path d="M7 4v16M7 4 4 7M7 4l3 3M17 20V4M17 20l-3-3M17 20l3-3"/>'),
    tag: icon('<path d="M3 12V5h7l11 11-7 7z"/><circle cx="7.5" cy="9.5" r="1.3"/>'),
    pos: icon('<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/>'),
    chart: icon('<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>'),
    plus: icon('<path d="M12 5v14M5 12h14"/>'),
    search: icon('<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>'),
    scan: icon('<path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3"/><path d="M7 9v6M10 9v6M13 9v6M16 9v6"/>'),
    x: icon('<path d="M6 6l12 12M18 6 6 18"/>'),
    dash: icon('<rect x="3" y="3" width="8" height="8" rx="1.5"/><rect x="13" y="3" width="8" height="5" rx="1.5"/><rect x="13" y="10" width="8" height="11" rx="1.5"/><rect x="3" y="13" width="8" height="8" rx="1.5"/>'),
    print: icon('<path d="M7 9V3h10v6M7 17H5a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-2"/><rect x="7" y="14" width="10" height="7" rx="1"/>'),
    edit: icon('<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m14 6 4 4"/>'),
    phone: icon('<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a1 1 0 0 1-1 1A16 16 0 0 1 4 5a1 1 0 0 1 1-1z"/>'),
    cash: icon('<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/>'),
  };

  // ===== الاتصال بالخادم =====
  const BASE = '/api/admin/systempos/';
  const Api = (function () {
    const cookie = n => { const m = document.cookie.match('(?:^|; )' + n + '=([^;]*)'); return m ? decodeURIComponent(m[1]) : null; };
    async function req(method, path, body, retried) {
      const url = path.startsWith('/') ? path : BASE + path;
      const headers = { Accept: 'application/json' };
      if (S.pinToken) headers['X-POS-User'] = S.pinToken;
      if (S.register) headers['X-POS-Register'] = S.register;
      const isForm = body instanceof FormData;
      if (method !== 'GET') {
        if (!cookie('XSRF-TOKEN')) await fetch('/api/csrf', { credentials: 'same-origin' });
        if (!isForm) headers['Content-Type'] = 'application/json';
        headers['X-XSRF-TOKEN'] = cookie('XSRF-TOKEN') || '';
      }
      let res;
      try {
        res = await fetch(url, { method, headers, credentials: 'same-origin', body: method === 'GET' ? undefined : isForm ? body : JSON.stringify(body || {}) });
      } catch (e) { throw new Error('تعذّر الاتصال بالخادم. تحقق من الإنترنت.'); }
      const data = await res.json().catch(() => ({}));
      if (res.status === 419 && !retried) { await fetch('/api/csrf', { credentials: 'same-origin' }); return req(method, path, body, true); }
      if (res.status === 401) { location.reload(); throw new Error('انتهت الجلسة.'); }
      if (res.status === 423 && data.error?.code === 'pin_required') { S.pinToken = null; try { localStorage.removeItem('pos-pin'); } catch (e) {} window.POS?.lock?.(); }
      if (!res.ok) throw Object.assign(new Error(data.error?.message || 'حدث خطأ. حاول مرة أخرى.'), { status: res.status, fields: data.error?.fields, code: data.error?.code });
      return data;
    }
    return { get: p => req('GET', p), post: (p, b) => req('POST', p, b), put: (p, b) => req('PUT', p, b), del: p => req('DELETE', p) };
  })();
  const qs = o => Object.entries(o).filter(([, v]) => v !== '' && v != null).map(([k, v]) => k + '=' + encodeURIComponent(v)).join('&');

  const S = { boot: null, can: {}, onScan: null, pinToken: null, pinUser: null, register: null };
  // الحذف النهائي للمالك فقط، وممنوع إذا كاشير أو مشرف فاتح برمزه (نفس الفحص في PosCashier)
  S.canDel = () => S.boot?.admin?.role === 'owner' && !['cashier', 'supervisor'].includes(S.pinUser?.role);
  try { S.pinToken = localStorage.getItem('pos-pin') || null; S.register = localStorage.getItem('pos-register') || null; } catch (e) {}

  // ===== تنبيهات ونوافذ =====
  function toast(msg, kind = '') {
    const t = document.createElement('div');
    t.className = 'toast ' + kind; t.textContent = msg;
    const box = $('#pzToasts');
    box.appendChild(t);
    while (box.children.length > 2) box.firstChild.remove();
    setTimeout(() => t.remove(), kind === 'err' ? 4000 : 2000);
  }
  const fail = e => toast(e.message || 'حدث خطأ', 'err');
  const stack = [];
  function sheet({ title, body = '', foot = '', wide = false, onClose }) {
    const el = document.createElement('div');
    el.className = 'sheet' + (wide ? ' wide' : '');
    el.setAttribute('role', 'dialog');
    el.innerHTML = `<div class="sheet-h"><b>${esc(title)}</b><button class="ib" data-x aria-label="إغلاق">${I.x}</button></div><div class="sheet-b"></div>${foot ? `<div class="sheet-f">${foot}</div>` : ''}`;
    const b = $('.sheet-b', el);
    typeof body === 'string' ? (b.innerHTML = body) : b.appendChild(body);
    $('#pzSheets').appendChild(el);
    $('#pzShade').hidden = false;
    document.documentElement.classList.add('sheet-open');
    const s = { el, body: b, foot: $('.sheet-f', el), close };
    stack.push(s);
    function close() {
      if (!el.isConnected) return;
      el.remove(); stack.splice(stack.indexOf(s), 1);
      if (!stack.length) { $('#pzShade').hidden = true; document.documentElement.classList.remove('sheet-open'); }
      onClose && onClose();
    }
    $('[data-x]', el).onclick = close;
    setTimeout(() => { const f = $('input:not([type=checkbox]):not([type=file]),select,textarea', b); if (f && matchMedia('(min-width: 700px)').matches) f.focus(); }, 60);
    return s;
  }
  $('#pzShade').addEventListener('click', () => stack.length && stack[stack.length - 1].close());
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && stack.length && !document.documentElement.classList.contains('scanning')) stack[stack.length - 1].close(); });
  function confirmBox(text, ok = 'تأكيد', danger = false) {
    return new Promise(res => {
      let done = false;
      const s = sheet({ title: 'تأكيد', body: `<p style="font-size:16px;line-height:1.7">${text}</p>`,
        foot: `<button class="btn o" data-no>رجوع</button><button class="btn ${danger ? 'd' : ''}" data-ok>${esc(ok)}</button>`,
        onClose: () => !done && res(false) });
      $('[data-no]', s.el).onclick = () => s.close();
      $('[data-ok]', s.el).onclick = () => { done = true; s.close(); res(true); };
    });
  }
  // أخطاء الحقول تحت كل حقل
  function fieldErrors(form, e) {
    $$('.fl.bad', form).forEach(f => { f.classList.remove('bad'); $('.err', f)?.remove(); });
    if (!e.fields) return fail(e);
    let first = null;
    for (const [k, msgs] of Object.entries(e.fields)) {
      const inp = form.querySelector(`[name="${k.split('.')[0]}"]`);
      const fl = inp && inp.closest('.fl');
      if (fl) { fl.classList.add('bad'); fl.insertAdjacentHTML('beforeend', `<span class="err">${esc(msgs[0])}</span>`); first = first || inp; }
    }
    first ? first.scrollIntoView({ block: 'center', behavior: 'smooth' }) : fail(e);
    toast(e.message, 'err');
  }
  async function busy(btn, fn) {
    if (btn.disabled) return;
    btn.disabled = true;
    const old = btn.innerHTML;
    btn.innerHTML = '…';
    try { return await fn(); } finally { btn.disabled = false; btn.innerHTML = old; }
  }
  const tgl = (name, title, sub, on) => `<label class="tgl"><span class="tx"><b>${title}</b><small>${sub}</small></span><input type="checkbox" name="${name}" ${on ? 'checked' : ''}><i></i></label>`;
  // ===== رقم الجوال برمز الدولة (الكويت افتراضياً) =====
  const CC = [['965', '🇰🇼', 'الكويت', 8], ['966', '🇸🇦', 'السعودية', 9], ['971', '🇦🇪', 'الإمارات', 9], ['973', '🇧🇭', 'البحرين', 8], ['974', '🇶🇦', 'قطر', 8],
    ['968', '🇴🇲', 'عُمان', 8], ['20', '🇪🇬', 'مصر', 10], ['962', '🇯🇴', 'الأردن', 9], ['961', '🇱🇧', 'لبنان', 8], ['964', '🇮🇶', 'العراق', 10], ['963', '🇸🇾', 'سوريا', 9],
    ['970', '🇵🇸', 'فلسطين', 9], ['967', '🇾🇪', 'اليمن', 9], ['249', '🇸🇩', 'السودان', 9], ['212', '🇲🇦', 'المغرب', 9], ['216', '🇹🇳', 'تونس', 8], ['213', '🇩🇿', 'الجزائر', 9],
    ['91', '🇮🇳', 'الهند', 10], ['92', '🇵🇰', 'باكستان', 10], ['880', '🇧🇩', 'بنغلاديش', 10], ['94', '🇱🇰', 'سريلانكا', 9], ['977', '🇳🇵', 'نيبال', 10], ['63', '🇵🇭', 'الفلبين', 10],
    ['90', '🇹🇷', 'تركيا', 10], ['98', '🇮🇷', 'إيران', 10], ['44', '🇬🇧', 'بريطانيا', 10], ['1', '🇺🇸', 'أمريكا/كندا', 10]];
  // القائمة المنسدلة: دول الخليج فقط (العلم + اسم الدولة)، والقائمة الكاملة تبقى لقراءة الأرقام المحفوظة — ورقم محفوظ من دولة أخرى تظهر دولته معها
  const GCC = ['965', '966', '971', '973', '974', '968'];
  const ccOptions = sel => CC.filter(x => GCC.includes(x[0]) || x[0] === sel).map(([k, f, n]) => `<option value="${k}" ${k === sel ? 'selected' : ''}>${f} ${n}</option>`).join('');
  // يقسم رقماً محفوظاً (965xxxxxxxx) إلى [رمز الدولة، الرقم المحلي]
  const splitPhone = full => {
    const d = String(full || '').replace(/\D/g, '').replace(/^00/, '');
    if (!d) return ['965', ''];
    const c = CC.map(x => x[0]).sort((a, b) => b.length - a.length).find(k => d.startsWith(k) && d.length > k.length + 5);
    return c ? [c, d.slice(c.length)] : ['965', d];
  };
  // حقل جوال: قائمة رمز الدولة + الرقم — name للرقم، و name + '_cc' للرمز
  const phoneField = (name, full = '', attrs = '') => {
    const [cc, local] = splitPhone(full);
    return `<span class="ph-f"><select name="${name}_cc" aria-label="الدولة">${ccOptions(cc)}</select>`
      + `<input name="${name}" type="tel" inputmode="tel" dir="ltr" autocomplete="off" value="${esc(local)}" placeholder="${cc === '965' ? '50000000' : 'رقم الجوال'}" ${attrs}></span>`;
  };
  // الرقم الكامل الدولي (بدون +) من حقل phoneField داخل root، أو '' إن كان فارغاً
  const phoneValue = (root, name = 'phone') => {
    const el = root.querySelector(`[name="${name}"]`); if (!el) return '';
    let d = el.value.replace(/\D/g, '');
    if (!d) return '';
    if (d.startsWith('00')) return d.slice(2);          // كتب الرقم الدولي كاملاً
    const cc = root.querySelector(`[name="${name}_cc"]`)?.value || '965';
    if (d.startsWith(cc) && d.length > (CC.find(x => x[0] === cc)?.[3] || 8)) return d;   // كتب الرمز مع الرقم
    return cc + d.replace(/^0+/, '');
  };
  const fl = (label, input, hint = '') => `<label class="fl"><span>${label}</span>${input}${hint ? `<small class="hint">${hint}</small>` : ''}</label>`;
  const formData = form => {
    const o = {};
    for (const el of form.elements) {
      if (!el.name) continue;
      o[el.name] = el.type === 'checkbox' ? el.checked : el.value.trim();
    }
    return o;
  };
  const emptyState = (msg, ic = I.box) => `<div class="empty">${ic}<div>${msg}</div></div>`;
  const skeleton = n => `<div class="list">${'<div class="skel"></div>'.repeat(n)}</div>`;

  // ===== التنقل =====
  const NAV = [
    { id: 'purchases', label: 'المشتريات', ic: I.cart, tab: true, can: 'purchases' },
    { id: 'suppliers', label: 'الموردين', ic: I.truck, can: 'suppliers' },
    { id: 'movements', label: 'حركة المخزون', ic: I.move },
    { id: 'labels', label: 'ملصقات الباركود', ic: I.tag, can: 'edit_products' },
  ];
  // الشاشات الإضافية (البيع، الأرباح، المصاريف…) تُسجَّل من الملفات pos-*.js عبر POS.view و POS.nav
  const VIEWS = {};
  const DETAIL = ['product', 'purchase', 'supplier'];
  const TOP = { product: 'products', purchase: 'purchases', supplier: 'suppliers' };
  const FULL = new Set();   // شاشات بدون عنوان علوي (شاشة البيع)
  const allowed = n => (!n.can || S.can[n.can]) && (!S.pinUser || S.pinUser.role !== 'cashier' || n.cashier) && (!n.mgr || S.pinUser?.role !== 'supervisor');
  // عناصر «نقطة البيع» في القائمة الجانبية للوحة (ثابتة في dashboard.html): نُخفي غير المسموح
  function buildNav() {
    $$('[data-pos]').forEach(b => { const n = NAV.find(x => x.id === b.dataset.pos); if (n) b.hidden = !allowed(n); });
  }
  document.addEventListener('click', e => {
    const g = e.target.closest('.pz [data-go]');
    if (g) { e.preventDefault(); go(g.dataset.go); }
  });
  const roleName = r => ({ owner: 'المالك', manager: 'مدير', staff: 'موظف' }[r] || '');

  const current = () => { const h = decodeURIComponent(location.hash.slice(1)); return h.startsWith('pos/') ? h.slice(4) : ''; };
  function go(path) {
    if (current() === path) route(); else location.hash = 'pos/' + path;
  }
  let token = 0;
  function route(path) {
    const h = path || current() || 'sell';
    // pos/product/ID يحوّل لمحرر المنتج باستبدال سطر السجل (وإلا زر الرجوع يعيد التحويل ولا يرجع)
    if (h.startsWith('product/')) { try { sessionStorage.removeItem('pe-preset'); } catch (e) {} location.replace('#products/' + (h.split('/')[1] || 'new')); return; }
    const [name, id, sub] = h.split('/');
    const t = ++token;
    while (stack.length) stack[stack.length - 1].close();
    S.onScan = null;
    $('#pzAct').innerHTML = '';
    const top = TOP[name] || name;
    $$('.side [data-pos]').forEach(b => b.classList.toggle('on', b.dataset.pos === top));
    const detail = DETAIL.includes(name);
    const full = FULL.has(name);
    $('#pos').classList.toggle('full', full);
    document.documentElement.classList.toggle('pz-full', full);
    $('#pzClose').hidden = !full;
    $('#pzBack').hidden = !detail;
    $('#pzBack').onclick = () => history.length > 1 ? history.back() : go(top);
    const v = $('#pzView');
    v.innerHTML = '';
    window.scrollTo(0, 0);
    const views = { purchases: Purchases, purchase: Purchase, suppliers: Suppliers, supplier: Supplier, movements: Movements, labels: Labels, ...VIEWS };
    // صفحة «المخزون» (home) حُذفت بطلب المالك: أي رابط قديم أو غير معروف يفتح شاشة البيع
    if (!views[name]) { location.replace('#pos/sell'); return; }
    const fn = views[name];
    const n = NAV.find(x => x.id === top);
    if (n && !allowed(n)) {
      if (S.pinUser?.role === 'cashier' && VIEWS.sell && name !== 'sell') { go('sell'); return; }
      setTitle('غير مسموح'); v.innerHTML = emptyState('ليست لديك صلاحية لهذه الصفحة.'); return;
    }
    Promise.resolve(fn(v, id, sub, () => t === token)).catch(e => { if (t === token) { v.innerHTML = emptyState(esc(e.message)); } });
  }
  const setTitle = t => { $('#pzTitle').textContent = t; const tt = document.getElementById('ttl'); if (tt) tt.textContent = 'نقطة البيع'; };
  const topBtn = (html, fn) => { const b = document.createElement('button'); b.className = 'btn sm'; b.innerHTML = html; b.onclick = fn; $('#pzAct').appendChild(b); return b; };

  // ===== المسح =====
  function scan(opts) { return PosScanner.open(opts); }
  async function lookup(code) {
    const r = await Api.get('products/lookup?' + qs({ code }));
    return r.product;
  }
  // زر المسح في الأعلى: الصفحة الحالية تقرر ماذا تفعل، وإلا يفتح المنتج
  async function defaultScan(code) {
    const p = await lookup(code);
    if (p) { openProduct(p.id); return p.name; }
    if (S.can.edit_products) {
      setTimeout(async () => { if (await confirmBox(`الباركود <b dir="ltr">${esc(code)}</b> غير موجود. تضيف منتجاً جديداً به؟`, 'إضافة منتج')) openProduct(null, { barcode: code }); }, 50);
      return 'منتج جديد';
    }
    throw new Error('المنتج غير موجود');
  }
  $('#pzScan').onclick = () => scan({ title: 'مسح الباركود', continuous: !!S.onScan?.continuous, onCode: c => (S.onScan?.fn || defaultScan)(c) });
  PosScanner.listenWedge(code => $('#pos').hidden ? null : Promise.resolve((S.onScan?.fn || defaultScan)(code)).then(m => m && toast(m, 'ok')).catch(fail));

  // ===== الرئيسية =====
  // ===== المنتجات =====
  function qtyPill(p) {
    if (p.is_external) return p.stock > 0 ? '<span class="qty-pill svc">متوفر</span>' : '<span class="qty-pill out">غير متوفر</span>';
    if (p.is_service) return '<span class="qty-pill svc">خدمة</span>';
    return `<span class="qty-pill ${p.stock === 0 ? 'out' : p.stock <= p.low_stock ? 'low' : ''}">${int(p.stock)}</span>`;
  }
  const pBadges = p => `${!p.is_visible ? '<span class="badge y">المحل فقط</span>' : ''}${p.in_dashboard === false ? '<span class="badge b">مخفي من اللوحة</span>' : ''}`;
  const productRow = (p, attrs = '') => `<button class="li" ${attrs || `data-go="product/${p.id}"`}>
      <span class="th">${p.image ? `<img src="/${esc(p.image)}" alt="" loading="lazy">` : esc((p.name || '؟').trim().charAt(0))}</span>
      <span class="tx"><b${p.wrap ? ' class="pvn"' : ''}>${esc(p.name)}</b><small><span>${money(p.price)} د.ك</span>${p.cost != null ? `<span>تكلفة ${money(p.cost)}</span>` : ''}${pBadges(p)}${p.barcode ? `<span dir="ltr">${esc(p.barcode)}</span>` : ''}</small></span>
      <span class="end">${qtyPill(p)}</span></button>`;

  // المنتجات تُدار من صفحة «المنتجات» في لوحة التحكم (نفس المحرر)
  function openProduct(id, preset) {
    try { if (preset) sessionStorage.setItem('pe-preset', JSON.stringify(preset)); else sessionStorage.removeItem('pe-preset'); } catch (e) {}
    location.hash = 'products/' + (id || 'new');
  }
  function openProducts(filter) { try { sessionStorage.setItem('p-filter', filter || ''); } catch (e) {} location.hash = 'products'; }

  function stockForm(p) {
    const s = sheet({ title: 'تعديل الكمية — ' + p.name_ar, body: `<form class="f">
        <p class="muted small">الكمية الحالية: <b>${int(p.stock)}</b></p>
        <div class="chips"><button type="button" class="chip on" data-m="add">إضافة</button><button type="button" class="chip" data-m="subtract">خصم</button><button type="button" class="chip" data-m="set">ضبط على رقم</button></div>
        ${fl('الكمية', '<input name="qty" type="number" inputmode="numeric" min="0" required>')}
        ${fl('السبب (يظهر في حركة المخزون)', '<input name="note" maxlength="300" required placeholder="مثال: وجدنا كرتون إضافي">')}
      </form>`, foot: '<button class="btn full" data-save>حفظ</button>' });
    let mode = 'add';
    $$('[data-m]', s.el).forEach(c => c.onclick = () => { $$('[data-m]', s.el).forEach(x => x.classList.toggle('on', x === c)); mode = c.dataset.m; });
    const form = $('form', s.el);
    const save = () => busy($('[data-save]', s.el), async () => {
      try {
        await Api.post(`products/${p.id}/stock`, { ...formData(form), mode });
        s.close(); toast('تم تعديل الكمية', 'ok'); route();
      } catch (e) { fieldErrors(form, e); }
    });
    form.onsubmit = e => { e.preventDefault(); save(); };
    $('[data-save]', s.el).onclick = save;
  }

  // نموذج المنتج: جديد أو تعديل (ميزات 210 و211 و28)
  function productForm(p = null, preset = {}, onSaved) {
    const isNew = !p;
    const d = p || { is_visible: true, in_dashboard: true, is_service: false, low_stock_threshold: 5, ...preset };
    const cats = S.boot.categories.map(c => `<option value="${c.id}" ${String(c.id) === String(d.category_id) ? 'selected' : ''}>${esc(c.name)}</option>`).join('');
    const s = sheet({ title: isNew ? 'منتج جديد' : 'تعديل المنتج', wide: true, body: `<form class="f" novalidate>
        <div class="row" style="align-items:flex-start;flex-wrap:nowrap;gap:12px">
          <label class="img-pick" title="صورة المنتج">${d.image ? `<img src="/${esc(d.image)}" alt="">` : '+ صورة'}<input type="file" accept="image/*" hidden></label>
          <div class="f" style="flex:1;min-width:0">${fl('اسم المنتج', `<input name="name_ar" required maxlength="200" value="${esc(d.name_ar || '')}">`)}</div>
        </div>
        <div class="f2">
          ${fl('سعر البيع (د.ك)', `<input name="price" type="number" inputmode="decimal" step="0.001" min="0" required value="${d.price ?? ''}">`)}
          ${fl('سعر الخصم (اختياري)', `<input name="sale_price" type="number" inputmode="decimal" step="0.001" min="0" value="${d.sale_price ?? ''}">`)}
          ${S.can.see_cost ? fl('التكلفة (سعر الشراء)', `<input name="cost" type="number" inputmode="decimal" step="0.001" min="0" value="${d.cost ?? ''}">`, isNew ? '' : 'تتحدث تلقائياً من فواتير الشراء (متوسط)') : ''}
          ${isNew ? fl('الكمية الحالية', '<input name="stock_qty" type="number" inputmode="numeric" min="0" value="0">') : ''}
        </div>
        ${fl('الباركود', `<div class="in-btn"><input name="barcode" dir="ltr" maxlength="64" value="${esc(d.barcode || '')}" placeholder="امسح أو اكتب أو ولّد"><button type="button" class="btn o" data-scanbc aria-label="مسح">${I.scan}</button><button type="button" class="btn o" data-gen>توليد</button></div>`)}
        <div class="f2">
          ${fl('القسم', `<select name="category_id"><option value="">بدون قسم</option>${cats}</select>`)}
          ${fl('تنبيه عند كمية', `<input name="low_stock_threshold" type="number" inputmode="numeric" min="0" value="${d.low_stock_threshold ?? 5}">`)}
        </div>
        ${tgl('is_visible', 'يظهر في المتجر', 'أوقفه لمنتج يُباع في المحل فقط — يبقى محسوباً في المخزون ورأس المال.', d.is_visible)}
        ${tgl('in_dashboard', 'يظهر في لوحة التحكم', 'أوقفه ليظهر في نقطة البيع فقط ولا يظهر في منتجات لوحة تحكم المتجر.', d.in_dashboard)}
        ${tgl('is_service', 'خدمة بدون مخزون', 'مثل: تركيب، صيانة، توصيل — تُباع بدون كمية.', d.is_service)}
        <details><summary class="muted small" style="cursor:pointer;padding:6px 2px">خيارات إضافية</summary><div class="f2" style="margin-top:10px">
          ${fl('الاسم بالإنجليزي', `<input name="name_en" dir="ltr" maxlength="200" value="${esc(d.name_en || '')}">`)}
          ${fl('SKU', `<input name="sku" dir="ltr" maxlength="60" value="${esc(d.sku || '')}" placeholder="يُولَّد تلقائياً">`)}
        </div></details>
      </form>`, foot: `<button class="btn o" data-x2>إلغاء</button><button class="btn" data-save>${isNew ? 'إضافة المنتج' : 'حفظ'}</button>` });
    const form = $('form', s.el);
    let mediaId = null;
    $('[data-x2]', s.el).onclick = () => s.close();
    $('input[type=file]', s.el).onchange = async e => {
      const file = e.target.files[0]; if (!file) return;
      const box = $('.img-pick', s.el);
      box.firstChild.nodeType === 3 ? (box.firstChild.textContent = '…') : null;
      const fd = new FormData(); fd.append('file', file);
      try {
        const r = await Api.post('/api/admin/media', fd);
        mediaId = r.file.id;
        const url = r.file.thumb || r.file.url || r.file.path;
        box.innerHTML = `<img src="${esc(String(url).startsWith('/') || /^https?:/.test(url) ? url : '/' + url)}" alt=""><input type="file" accept="image/*" hidden>`;
        $('input[type=file]', box).onchange = $('input[type=file]', s.el).onchange;
      } catch (err) { fail(err); }
    };
    $('[data-gen]', s.el).onclick = e => busy(e.target, async () => { const r = await Api.get('barcode/new'); form.barcode.value = r.barcode; }).catch(fail);
    $('[data-scanbc]', s.el).onclick = () => scan({ title: 'مسح باركود المنتج', onCode: c => { form.barcode.value = c; return c; } });
    const svc = form.is_service;
    const syncSvc = () => { if (form.stock_qty) form.stock_qty.closest('.fl').hidden = svc.checked; };
    svc.onchange = syncSvc; syncSvc();
    const save = () => busy($('[data-save]', s.el), async () => {
      const body = formData(form);
      if (mediaId) body.media_id = mediaId;
      try {
        const r = await Api.post(isNew ? 'products' : 'products/' + p.id, body);
        s.close(); toast(r.message, 'ok');
        if (onSaved) onSaved(r.product); else openProduct(r.product.id);
      } catch (e) { fieldErrors(form, e); }
    });
    form.onsubmit = e => { e.preventDefault(); save(); };
    $('[data-save]', s.el).onclick = save;
  }

  // اختيار منتج (فاتورة الشراء، الملصقات)
  function pickProduct({ title = 'اختر منتجاً', onPick, allowNew = true, used = false }) {
    let src = 'products';
    const s = sheet({ title, wide: true, body: `${used ? `<div class="chips" data-src style="margin-bottom:10px"><button type="button" class="chip on" data-s="products">منتجات المتجر</button><button type="button" class="chip" data-s="used">المستعمل</button></div>` : ''}<div class="toolbar"><label class="search">${I.search}<input type="search" placeholder="ابحث بالاسم أو الباركود" enterkeyhint="search"></label><button class="ib" data-scan>${I.scan}</button></div>
      ${allowNew && S.can.edit_products ? `<button class="btn o sm" data-new style="margin-bottom:10px">${I.plus} منتج جديد</button>` : ''}<div data-res>${skeleton(4)}</div>` });
    const res = $('[data-res]', s.el);
    const load = async q => {
      const d = src === 'used' ? await Api.get('used?' + qs({ q, status: 'in' })).then(r => ({ products: r.devices.map(x => ({ ...x, image: x.image && x.image.replace(/^\/+/, '') })) })) : await Api.get('products?' + qs({ q, per: 30, options: 1 }));
      res.innerHTML = d.products.length ? `<div class="list">${d.products.map((p, k) => productRow(p.variant ? { ...p, name: p.name + ' — ' + p.variant, wrap: true } : p, `data-pick="${k}"`)).join('')}</div>` : emptyState('لا توجد نتائج.');
      $$('[data-pick]', res).forEach(b => b.onclick = () => { s.close(); onPick(d.products[+b.dataset.pick]); });
    };
    $('input', s.el).addEventListener('input', debounce(e => load(e.target.value.trim()).catch(fail), 300));
    $$('[data-s]', s.el).forEach(b => b.onclick = () => { src = b.dataset.s; $$('[data-s]', s.el).forEach(x => x.classList.toggle('on', x === b)); res.innerHTML = skeleton(4); load($('input', s.el).value.trim()).catch(fail); });
    $('[data-scan]', s.el).onclick = () => scan({ title, onCode: async c => { const p = await lookup(c); if (!p) throw new Error('المنتج غير موجود'); s.close(); onPick(p); return p.name; } });
    $('[data-new]', s.el)?.addEventListener('click', () => { s.close(); productForm(null, {}, p => onPick({ ...p, name: p.name_ar, price: p.selling_price })); });
    load('').catch(fail);
  }

  // ===== الموردين =====
  // رصيد المورد بكلام واضح
  const supBal = b => b > 0.0005 ? ['bad', 'مطلوب منك للمورد', money(b)] : b < -0.0005 ? ['good', 'مطلوب من المورد لك', money(-b)] : ['', 'خالص — لا شيء مطلوب', money(0)];
  async function Suppliers(v, _, __, alive) {
    setTitle('الموردين');
    topBtn(`${I.plus}<span>مورد</span>`, () => supplierForm());
    v.innerHTML = `<div class="toolbar"><label class="search">${I.search}<input type="search" placeholder="ابحث باسم المورد أو الهاتف"></label></div><div data-list>${skeleton(5)}</div>`;
    const load = async q => {
      const [d, dues] = await Promise.all([Api.get('suppliers?' + qs({ q })), Api.get('suppliers/dues')]);
      if (!alive()) return;
      const sum = k => d.suppliers.reduce((a, x) => a + (+x[k] || 0), 0);
      const owe = d.suppliers.reduce((a, x) => a + Math.max(0, x.balance), 0), owed = d.suppliers.reduce((a, x) => a + Math.max(0, -x.balance), 0);
      $('[data-list]', v).innerHTML = `<div class="grid g4" style="margin-bottom:12px">
          <div class="kpi"><span>قيمة المشتريات كاملة</span><b>${money(sum('purchases'))}</b><small>من كل الموردين</small></div>
          <div class="kpi"><span>المدفوع للموردين</span><b>${money(sum('paid'))}</b><small>د.ك</small></div>
          <div class="kpi ${owe > 0 ? 'bad' : ''}"><span>مطلوب منك للموردين</span><b>${money(owe)}</b><small>${dues.overdue > 0 ? 'متأخر ' + money(dues.overdue) : 'د.ك'}</small></div>
          <div class="kpi ${owed > 0 ? 'good' : ''}"><span>مطلوب من الموردين لك</span><b>${money(owed)}</b><small>د.ك</small></div></div>`
        + (d.suppliers.length ? `<div class="list">${d.suppliers.map(x => { const [c, l, a] = supBal(x.balance); return `<button class="li" data-go="supplier/${x.id}"><span class="th">${esc(x.name.charAt(0))}</span>
          <span class="tx"><b>${esc(x.name)}</b><small><span>المشتريات ${money(x.purchases)}</span><span>المدفوع ${money(x.paid)}</span>${x.phone ? `<span dir="ltr">${esc(x.phone)}</span>` : ''}</small></span>
          <span class="end"><b class="${c === 'bad' ? 'neg' : c === 'good' ? 'pos-plus' : ''}">${a}</b><small>${l}</small></span></button>`; }).join('')}</div>`
          : emptyState('لا يوجد موردين بعد. أضف أول مورد.', I.truck));
    };
    $('input', v).addEventListener('input', debounce(e => load(e.target.value.trim()).catch(fail), 300));
    await load('');
  }
  function supplierForm(x = null, onSaved) {
    const d = x || {};
    const s = sheet({ title: x ? 'تعديل المورد' : 'مورد جديد', body: `<form class="f" novalidate>
        ${fl('اسم المورد / الشركة', `<input name="name" required maxlength="150" value="${esc(d.name || '')}">`)}
        <div class="f2">${fl('الهاتف', `<input name="phone" type="tel" dir="ltr" maxlength="30" value="${esc(d.phone || '')}">`)}${fl('اسم المسؤول', `<input name="contact_name" maxlength="120" value="${esc(d.contact_name || '')}">`)}</div>
        ${fl('البريد', `<input name="email" type="email" dir="ltr" maxlength="150" value="${esc(d.email || '')}">`)}
        ${fl('العنوان', `<input name="address" maxlength="300" value="${esc(d.address || '')}">`)}
        ${fl('ملاحظات', `<textarea name="notes" maxlength="1000">${esc(d.notes || '')}</textarea>`)}
        ${x ? tgl('is_active', 'مورد نشط', 'أوقفه لإخفائه من قائمة اختيار الموردين.', d.is_active) : ''}
      </form>`, foot: '<button class="btn full" data-save>حفظ</button>' });
    const form = $('form', s.el);
    const save = () => busy($('[data-save]', s.el), async () => {
      try {
        const r = await Api.post(x ? 'suppliers/' + x.id : 'suppliers', formData(form));
        s.close(); toast(r.message, 'ok');
        onSaved ? onSaved(r.supplier) : x ? route() : go('supplier/' + r.supplier.id);
      } catch (e) { fieldErrors(form, e); }
    });
    form.onsubmit = e => { e.preventDefault(); save(); };
    $('[data-save]', s.el).onclick = save;
  }
  async function Supplier(v, id, _, alive) {
    setTitle('المورد');
    v.innerHTML = skeleton(4);
    const d = await Api.get('suppliers/' + id);
    if (!alive()) return;
    const x = d.supplier;
    setTitle(x.name);
    topBtn(`${I.edit}<span>تعديل</span>`, () => supplierForm(x));
    const wa = x.phone ? x.phone.replace(/\D/g, '') : '';
    v.innerHTML = `
      <div class="grid g3"><div class="kpi"><span>قيمة المشتريات كاملة</span><b>${money(x.purchases)}</b><small>كل فواتير الشراء المستلمة من هذا المورد</small></div>
        <div class="kpi"><span>المدفوع للمورد</span><b>${money(x.paid)}</b><small>د.ك</small></div>
        ${(([c, l, a]) => `<div class="kpi ${c}"><span>${l}</span><b>${a}</b><small>${c === 'bad' ? 'باقي عليك تدفعه' : c === 'good' ? 'دفعت أكثر من المشتريات' : 'د.ك'}</small></div>`)(supBal(x.balance))}</div>
      <div class="row" style="margin-top:12px"><button class="btn" data-act="pay">${I.cash} تسجيل دفعة</button><button class="btn o" data-go="purchase/new">${I.cart} فاتورة شراء</button>
        ${x.phone ? `<a class="btn o" href="tel:${esc(x.phone)}">${I.phone}</a><a class="btn o" href="https://wa.me/${esc(wa)}" target="_blank" rel="noopener">واتساب</a>` : ''}</div>
      ${d.open_purchases.length ? `<div class="sec-t">فواتير غير مسددة</div><div class="list">${d.open_purchases.map(o => `<button class="li" data-go="purchase/${o.id}"><div class="tx"><b dir="ltr" style="text-align:start">${esc(o.number)}</b><small><span>${dOnly(o.purchase_date)}</span>${o.due_date ? `<span>يستحق ${dOnly(o.due_date)}</span>${o.due_date < today() ? '<span class="badge r">متأخر</span>' : ''}` : ''}</small></div><div class="end"><b>${money(o.remaining)}</b><small>من ${money(o.total)}</small></div></button>`).join('')}</div>` : ''}
      <div class="sec-t">كشف الحساب</div>
      <div class="card">${d.statement.length ? `<div class="tbl-wrap"><table class="tbl"><thead><tr><th>التاريخ</th><th>البيان</th><th class="n">مشتريات</th><th class="n">دفعنا</th><th class="n">الباقي للمورد</th></tr></thead><tbody>
        ${d.statement.map(l => `<tr><td class="small">${dOnly(l.date)}</td><td>${l.kind === 'purchase' ? `<a href="#pos/purchase/${l.id}">${esc(l.title)}</a>` : esc(l.title)}${l.kind === 'payment' && S.can.delete_payments ? ` <button class="badge r" data-delpay="${l.id}">حذف</button>` : ''}</td><td class="n">${l.debit ? money(l.debit) : ''}</td><td class="n">${l.credit ? money(l.credit) : ''}</td><td class="n"><b>${money(l.balance)}</b></td></tr>`).join('')}
        </tbody></table></div>` : '<p class="muted">لا توجد حركات بعد.</p>'}</div>
      ${x.notes || x.address || x.email ? `<div class="card"><h3>بيانات المورد</h3><p class="small">${[x.contact_name, x.email, x.address, x.notes].filter(Boolean).map(esc).join('<br>')}</p></div>` : ''}`;
    $('[data-act="pay"]', v).onclick = () => payForm(x, d.open_purchases, d.methods);
    $$('[data-delpay]', v).forEach(b => b.onclick = async () => {
      if (!await confirmBox('حذف هذه الدفعة من كشف حساب المورد؟', 'حذف', true)) return;
      try { await Api.del('payments/' + b.dataset.delpay); toast('تم حذف الدفعة', 'ok'); route(); } catch (e) { fail(e); }
    });
  }
  function payForm(x, open, methods, preset = {}) {
    const s = sheet({ title: 'دفعة للمورد — ' + x.name, body: `<form class="f" novalidate>
        <p class="muted small">${supBal(x.balance)[1]}: <b>${supBal(x.balance)[2]} د.ك</b></p>
        ${fl('المبلغ (د.ك)', `<input name="amount" type="number" inputmode="decimal" step="0.001" min="0" required value="${preset.amount ?? (x.balance > 0 ? x.balance : '')}">`)}
        <div class="f2">${fl('طريقة الدفع', `<select name="method">${methods.map(m => `<option value="${m.id}">${m.label}</option>`).join('')}</select>`)}${fl('التاريخ', `<input name="paid_on" type="date" value="${today()}">`)}</div>
        ${fl('عن فاتورة (اختياري)', `<select name="purchase_id"><option value="">دفعة عامة (تسدد الأقدم أولاً)</option>${open.map(o => `<option value="${o.id}" ${String(preset.purchase_id) === String(o.id) ? 'selected' : ''}>${esc(o.number)} — باقي ${money(o.remaining)}</option>`).join('')}</select>`)}
        ${fl('ملاحظة', '<input name="note" maxlength="300">')}
      </form>`, foot: '<button class="btn full" data-save>تسجيل الدفعة</button>' });
    const form = $('form', s.el);
    const save = () => busy($('[data-save]', s.el), async () => {
      try { const r = await Api.post(`suppliers/${x.id}/payments`, formData(form)); s.close(); toast(r.message, 'ok'); route(); } catch (e) { fieldErrors(form, e); }
    });
    form.onsubmit = e => { e.preventDefault(); save(); };
    $('[data-save]', s.el).onclick = save;
  }

  // ===== المشتريات =====
  const PSTATUS = [['', 'الكل'], ['draft', 'مسودة'], ['ordered', 'قادمة'], ['received', 'مستلمة'], ['cancelled', 'ملغاة']];
  const pBadge = st => `<span class="badge ${st === 'received' ? 'g' : st === 'draft' ? 'y' : st === 'ordered' ? 'b' : 'r'}">${{ draft: 'مسودة', ordered: 'أمر شراء · قادمة', received: 'مستلمة', cancelled: 'ملغاة' }[st]}</span>`;
  async function Purchases(v, _, __, alive) {
    setTitle('فواتير الشراء');
    topBtn(`${I.plus}<span>فاتورة</span>`, () => go('purchase/new'));
    const owner = S.canDel();   // التحديد هنا للحذف فقط
    v.innerHTML = `<div class="toolbar"><label class="search">${I.search}<input type="search" placeholder="رقم الفاتورة، المورد، المنتج، IMEI أو السيريال"></label></div>
      <div class="inv-bar2"><div class="chips">${PSTATUS.map(([k, l]) => `<button class="chip ${k ? '' : 'on'}" data-f="${k}">${l}</button>`).join('')}</div>
        ${owner ? '<label class="inv-all"><input type="checkbox" data-all> تحديد الكل</label>' : ''}</div><div data-list>${skeleton(5)}</div>
      <div class="inv-selbar" data-selbar hidden></div>`;
    let st = '', q = '', page = 1, total = 0, allSel = false;
    const sel = new Map();
    const list = $('[data-list]', v);
    function selBar() {
      const bar = $('[data-selbar]', v); const all = $('[data-all]', v); if (all) all.checked = allSel;
      if (!allSel && !sel.size) { bar.hidden = true; return; }
      const n = allSel ? total : sel.size;
      const sum = allSel ? null : [...sel.values()].reduce((a, p) => a + (+p.total || 0), 0);
      bar.hidden = false;
      bar.innerHTML = `<span class="sb-n"><b>${int(n)}</b> ${allSel ? 'فاتورة شراء (كل الفلتر)' : 'فاتورة شراء محددة'}</span>
        ${sum !== null ? `<span class="sb-k"><small>المجموع</small><b>${money(sum)}</b></span>` : ''}
        <button class="btn sm sb-del" data-bdel>🗑 حذف ${allSel ? 'الكل' : 'المحدد'} نهائياً</button><button class="btn o sm" data-unsel>إلغاء التحديد</button>`;
      $('[data-unsel]', bar).onclick = () => { allSel = false; sel.clear(); $$('[data-ck]', v).forEach(c => c.checked = false); selBar(); };
      $('[data-bdel]', bar).onclick = async e => {
        const btn = e.currentTarget;
        if (!await confirmBox(`<b>حذف ${int(n)} فاتورة شراء نهائياً؟</b><br>الفواتير المستلمة: تنخصم كمياتها من المخزون ويرجع متوسط التكلفة، وتنحذف دفعاتها للمورد.<br><b class="neg">لا يمكن التراجع.</b>`, `حذف ${int(n)} فاتورة`, true)) return;
        await busy(btn, async () => { try { const r = await Api.post('purchases/bulk-delete', allSel ? { all: true, status: st, q } : { ids: [...sel.keys()] }); toast(r.message, r.failed ? '' : 'ok'); await load(); } catch (er) { fail(er); } });
      };
    }
    list.addEventListener('change', e => {
      const c = e.target.closest('[data-ck]'); if (!c) return;
      const pid = +c.dataset.ck;
      if (allSel && !c.checked) { allSel = false; list._rows.forEach((x, k) => k !== pid && sel.set(k, x)); }
      else if (c.checked) sel.set(pid, list._rows.get(pid)); else sel.delete(pid);
      selBar();
    });
    $('[data-all]', v)?.addEventListener('change', e => { allSel = e.target.checked; sel.clear(); $$('[data-ck]', v).forEach(c => c.checked = allSel); selBar(); });
    list._rows = new Map();
    async function load(more) {
      if (!more) page = 1;
      const d = await Api.get('purchases?' + qs({ status: st, q, page }));
      if (!alive()) return;
      if (!more) { total = d.total; list._rows.clear(); sel.clear(); allSel = false; selBar(); }
      d.purchases.forEach(p => list._rows.set(p.id, p));
      const html = d.purchases.map(p => `${owner ? `<div class="inv-row"><label class="inv-ck" title="تحديد"><input type="checkbox" data-ck="${p.id}" ${allSel ? 'checked' : ''}></label>` : ''}<button class="li" data-go="purchase/${p.id}"><span class="tx"><b><span dir="ltr">${esc(p.number)}</span> · ${esc(p.supplier || 'بدون مورد')}</b>
        <small>${pBadge(p.status)}<span>${dOnly(p.purchase_date)}</span>${p.status === 'ordered' && p.expected_at ? `<span>يصل ${dOnly(p.expected_at)}</span>` : ''}<span>${int(p.units)} قطعة</span>${p.supplier_ref ? `<span>فاتورة المورد ${esc(p.supplier_ref)}</span>` : ''}</small>${snHits(p.hits)}</span>
        <span class="end"><b>${money(p.total)}</b><small>د.ك</small></span></button>${owner ? '</div>' : ''}`).join('');
      if (!more) list.innerHTML = d.purchases.length ? `<div class="list ${owner ? 'pu-sel' : ''}">${html}</div>` : emptyState('لا توجد فواتير شراء.', I.cart);
      else $('.list', list).insertAdjacentHTML('beforeend', html);
      $('.more', list)?.remove();
      if (d.page < d.pages) { list.insertAdjacentHTML('beforeend', '<button class="btn o more">تحميل المزيد</button>'); $('.more', list).onclick = e => busy(e.target, () => { page++; return load(true); }); }
    }
    $('input', v).addEventListener('input', debounce(e => { q = e.target.value.trim(); load().catch(fail); }, 300));
    $$('.chip', v).forEach(c => c.onclick = () => { $$('.chip', v).forEach(x => x.classList.toggle('on', x === c)); st = c.dataset.f; load().catch(fail); });
    await load();
  }

  // IMEI / السيريال: نص (سطر لكل رقم) ← قائمة، وعدّادها في محرر فاتورة الشراء
  const snList = t => [...new Set(String(t || '').split(/[\n,،]+/).map(x => x.trim()).filter(Boolean))];
  const snCount = i => { const c = snList(i.serials).length; return c ? `${int(c)} / ${int(i.qty || 0)}` : ''; };
  // نتائج البحث في المشتريات/المبيعات: «IMEI ... في هذه الفاتورة» أو المنتج المطابق
  const snHits = h => h?.length ? `<span class="sn-hits">${h.map(x => x.serial ? `<span class="sn-hit">🔢 <b dir="ltr">${esc(x.serial)}</b> في هذه الفاتورة · ${esc(x.name)}</span>` : `<span class="sn-hit p">📦 ${esc(x.name)}${x.qty ? ' × ' + int(x.qty) : ''}</span>`).join('')}</span>` : '';
  window.PosSnHits = snHits;

  async function Purchase(v, id, sub, alive) {
    if (id === 'new') return purchaseEditor(v, null, alive);
    v.innerHTML = skeleton(4);
    const { purchase: p } = await Api.get('purchases/' + id);
    if (!alive()) return;
    if (sub === 'edit' && ['draft', 'ordered'].includes(p.status)) return purchaseEditor(v, p, alive);
    setTitle('فاتورة ' + p.number);
    const remaining = Math.max(0, p.total - p.paid_linked);
    v.innerHTML = `
      <div class="po-head">
        <div><span class="po-tag">${pBadge(p.status)}</span><h2 dir="ltr" style="text-align:right">${esc(p.number)}</h2>
          <p>${p.supplier_id ? `<a href="#pos/supplier/${p.supplier_id}" style="color:#fff"><b>${esc(p.supplier)}</b></a>` : 'بدون مورد'}${p.supplier_ref ? ` · فاتورة المورد <b>${esc(p.supplier_ref)}</b>` : ''} · ${dOnly(p.purchase_date)}</p></div>
        <div class="po-head-t"><span>الإجمالي</span><b>${money(p.total)}</b><small>${int(p.units)} قطعة</small></div>
      </div>
      ${p.due_date || p.status === 'ordered' || p.notes || p.created_by || p.received_at ? `<div class="card small">
        ${p.due_date ? `<p>موعد السداد: <b>${dOnly(p.due_date)}</b></p>` : ''}${p.status === 'ordered' ? `<p><b>موعد الوصول: ${p.expected_at ? dOnly(p.expected_at) : 'غير محدد'}</b>${p.expected_at && p.expected_at < today() ? ' <span class="badge r">متأخرة</span>' : ''}</p>` : ''}${p.notes ? `<p style="margin-top:4px">📝 ${esc(p.notes)}</p>` : ''}
        <p class="muted" style="margin-top:4px">${p.created_by ? 'أنشأها ' + esc(p.created_by) : ''}${p.created_by && p.received_at ? ' · ' : ''}${p.received_at ? 'استُلمت ' + dt(p.received_at) : ''}</p></div>` : ''}
      <div class="card"><h3>المنتجات <small class="muted">${int(p.units)} قطعة · ${int(p.items.length)} منتج</small></h3>
        <div class="po-vlines">${p.items.map(i => `<div class="po-vline">${thumb(i.image, i.name)}
          <span class="tx"><b>${i.product_id ? `<a href="#pos/product/${i.product_id}">${esc(i.name)}</a>` : esc(i.name)}</b>
            <small><span>${int(i.qty)} × ${money(i.unit_cost)}</span>${p.status === 'received' && i.landed_cost !== i.unit_cost ? `<span>التكلفة الفعلية <b>${money(i.landed_cost)}</b></span>` : ''}${i.price != null ? `<span>سعر البيع ${money(i.price)}</span>` : ''}${i.barcode ? `<span dir="ltr">${esc(i.barcode)}</span>` : ''}</small>${i.serials?.length ? `<span class="sn-chips">${i.serials.map(x => { const sale = i.serial_sales?.[x];
            return `<span class="sn-chip ${sale ? 'sold' : ''}"><b dir="ltr">${esc(x)}</b>${sale ? (sale.order ? `<a href="#orders/${sale.id}">مباع ← طلب <span dir="ltr">#${esc(sale.number)}</span></a>` : `<a href="#pos/sale/${sale.id}">مباع ← <span dir="ltr">${esc(sale.number || '#' + sale.id)}</span></a>`) : `<small>${p.status === 'received' ? 'في المخزون' : 'لم يُستلم'}</small>`}</span>`; }).join('')}</span>` : ''}</span>
          <b class="po-vt">${money(i.line_total)}</b></div>`).join('')}</div>
        ${p.status === 'received' && p.extras_total - p.discount !== 0 ? '<p class="hint" style="margin-top:6px">التكلفة الفعلية = سعر الشراء + نصيب القطعة من الشحن والجمارك − الخصم.</p>' : ''}
        <div class="tot" style="margin-top:12px"><div><span>المجموع</span><b>${money(p.subtotal)}</b></div>
          ${p.extras.map(e => `<div><span>${esc(e.label)}</span><b>+ ${money(e.amount)}</b></div>`).join('')}
          ${p.discount ? `<div><span>خصم</span><b>− ${money(p.discount)}</b></div>` : ''}
          <div class="big"><span>الإجمالي</span><b>${kwd(p.total)}</b></div>
          ${p.status === 'received' && p.supplier_id ? `<div><span>مدفوع على الفاتورة</span><b>${money(p.paid_linked)}</b></div>` : ''}</div></div>
      <div class="card"><h3>📎 فاتورة المورد <small class="muted">صورة أو PDF للرجوع لها</small></h3><div data-files></div></div>
      ${p.payments.length ? `<div class="card"><h3>الدفعات</h3>${p.payments.map(x => `<div class="row small" style="padding:6px 0"><span>${dOnly(x.paid_on)} · ${esc(x.method_label)}${x.note ? ' · ' + esc(x.note) : ''}</span><span class="sp"></span><b>${money(x.amount)}</b></div>`).join('')}</div>` : ''}
      <div class="row" style="margin-top:14px">
        ${p.status === 'draft' ? `<button class="btn g" data-act="receive">✓ استلام البضاعة</button><button class="btn" data-act="order">📦 أمر شراء للمورد</button><button class="btn o" data-go="purchase/${p.id}/edit">${I.edit} تعديل</button><button class="btn d" data-act="delete">حذف</button>` : ''}
        ${p.status === 'ordered' ? `<button class="btn g" data-act="receive">✓ وصلت البضاعة</button><button class="btn o" data-act="wa">واتساب للمورد</button><a class="btn o" href="${esc(p.share_url)}" target="_blank" rel="noopener">${I.print} PDF</a><button class="btn o" data-act="order">موعد الوصول</button><button class="btn o" data-go="purchase/${p.id}/edit">${I.edit} تعديل</button><button class="btn d" data-act="cancel">إلغاء</button>` : ''}
        ${p.status === 'received' && p.supplier_id && remaining > 0 ? `<button class="btn" data-act="pay">${I.cash} دفعة للمورد</button>` : ''}
        ${p.status === 'received' ? `<button class="btn o" data-act="labels">${I.print} ملصقات للبضاعة</button><button class="btn d" data-act="cancel">إلغاء الفاتورة</button>` : ''}
        ${p.status !== 'draft' && S.canDel() ? '<button class="btn d" data-act="purge">🗑 حذف نهائي</button>' : ''}
      </div>`;
    attachBox($('[data-files]', v), [...(p.attachments || [])], async files => {
      try { const r = await Api.post(`purchases/${p.id}/files`, { attachments: files }); toast(r.message, 'ok'); } catch (er) { fail(er); }
    });
    $('[data-act="receive"]', v)?.addEventListener('click', () => receiveForm(p));
    $('[data-act="delete"]', v)?.addEventListener('click', async () => {
      if (!await confirmBox('حذف هذه المسودة نهائياً؟', 'حذف', true)) return;
      try { await Api.del('purchases/' + p.id); toast('تم الحذف', 'ok'); go('purchases'); } catch (e) { fail(e); }
    });
    $('[data-act="purge"]', v)?.addEventListener('click', async e => {
      const btn = e.currentTarget;
      if (!await confirmBox(`<b>حذف فاتورة الشراء ${esc(p.number)} نهائياً؟</b>${p.status === 'received' ? '<br>تنخصم كمياتها من المخزون ويرجع متوسط التكلفة، وتنحذف دفعاتها للمورد.' : ''}<br><b class="neg">لا يمكن التراجع.</b>`, 'حذف نهائي', true)) return;
      await busy(btn, async () => { try { const r = await Api.post(`purchases/${p.id}/purge`); toast(r.message, 'ok'); go('purchases'); } catch (er) { fail(er); } });
    });
    $('[data-act="order"]', v)?.addEventListener('click', () => orderForm(p));
    $('[data-act="wa"]', v)?.addEventListener('click', () => sendPo(p));
    $('[data-act="cancel"]', v)?.addEventListener('click', async () => {
      if (!await confirmBox(p.status === 'ordered' ? 'إلغاء أمر الشراء؟ لن يتغير المخزون.' : 'إلغاء الفاتورة سيخصم كمياتها من المخزون ويرجع متوسط التكلفة. متأكد؟', 'إلغاء الفاتورة', true)) return;
      try { await Api.post(`purchases/${p.id}/cancel`); toast('تم إلغاء الفاتورة', 'ok'); route(); } catch (e) { fail(e); }
    });
    $('[data-act="pay"]', v)?.addEventListener('click', async () => {
      try { const d = await Api.get('suppliers/' + p.supplier_id); payForm(d.supplier, d.open_purchases, d.methods, { purchase_id: p.id, amount: d.open_purchases.find(o => o.id === p.id)?.remaining ?? remaining }); } catch (e) { fail(e); }
    });
    $('[data-act="labels"]', v)?.addEventListener('click', () => { S.labelItems = p.items.filter(i => i.product_id).map(i => ({ id: i.product_id, vid: i.variant_id, name: i.name, qty: i.qty, price: i.price })); go('labels'); });
  }
  // أمر الشراء (6، 9): موعد الوصول ثم الإرسال للمورد بالواتساب مع رابط PDF
  function orderForm(p) {
    const s = sheet({ title: 'أمر شراء ' + p.number, body: `<form class="f">
        <p class="small muted">تظهر في «فواتير الشراء» بحالة «قادمة» حتى تستلمها.</p>
        ${fl('موعد الوصول المتوقع', `<input name="expected_at" type="date" value="${esc(p.expected_at || '')}">`)}</form>`,
      foot: '<button class="btn full" data-save>حفظ وإرسال للمورد</button>' });
    $('[data-save]', s.el).onclick = () => busy($('[data-save]', s.el), async () => {
      try { const r = await Api.post(`purchases/${p.id}/order`, formData($('form', s.el))); s.close(); toast(r.message, 'ok'); sendPo(r.purchase); route(); } catch (e) { fail(e); }
    });
  }
  function sendPo(p) {
    const phone = (p.supplier_phone || '').replace(/\D/g, '');
    const text = `أمر شراء ${p.number}${p.expected_at ? '\nموعد الوصول المطلوب: ' + p.expected_at : ''}\n${p.items.map(i => `• ${i.name} × ${i.qty}`).join('\n')}\n\n${p.share_url}`;
    window.open(`https://wa.me/${phone}?text=${encodeURIComponent(text)}`, '_blank', 'noopener');
  }
  // طلبات تنتظر البضاعة (10): واتساب لكل عميل
  function waitingSheet(list) {
    const s = sheet({ title: 'عملاء ينتظرون هذه البضاعة', body: `<p class="small muted">وصلت بضاعة عليها طلبات حجز مسبق من المتجر. أبلغ العملاء:</p><div class="list flat">${list.map(w => {
      const msg = `مرحباً ${w.customer || ''}، وصلت بضاعتك (${w.items}) — طلب ${w.number}. نتشرف بزيارتك.`;
      return `<div class="li"><span class="tx"><b>${esc(w.customer || 'عميل')}</b><small><span dir="ltr">${esc(w.number || '')}</span><span>${esc(w.items)}</span><span>طلب المتجر (حجز مسبق)</span></small></span>
        <span class="end">${w.phone ? `<a class="btn o sm" href="https://wa.me/${esc(w.phone)}?text=${encodeURIComponent(msg)}" target="_blank" rel="noopener">واتساب</a>` : ''}<a class="btn o sm" href="${esc(w.link)}">فتح</a></span></div>`;
    }).join('')}</div>`, foot: '<button class="btn full" data-x>تم</button>' });
    $('[data-x]', s.el).onclick = () => s.close();
  }
  function receiveForm(p) {
    const ser = p.items.filter(i => i.track_serial || i.serials?.length);
    const s = sheet({ title: 'استلام ' + p.number, body: `<form class="f">
        <p>سيتم إضافة <b>${int(p.units)}</b> قطعة للمخزون وتحديث متوسط التكلفة.</p>
        ${ser.length ? `<div class="sec-t">الأرقام التسلسلية / IMEI</div>${ser.map(i => fl(`${esc(i.name)} (${int(i.qty)})`, `<textarea data-sn="${i.id}" rows="2" dir="ltr" placeholder="رقم في كل سطر — يمكن مسحها بالماسح">${esc((i.serials || []).join('\n'))}</textarea>`)).join('')}` : ''}
        ${p.supplier_id ? `<div class="f2">${fl('دفعت للمورد الآن (اختياري)', `<input name="pay_amount" type="number" inputmode="decimal" step="0.001" min="0" placeholder="0.000">`, 'الإجمالي ' + money(p.total))}${fl('طريقة الدفع', '<select name="pay_method"><option value="cash">كاش</option><option value="knet">كي نت</option><option value="bank">تحويل بنكي</option><option value="other">أخرى</option></select>')}</div>
          <button type="button" class="btn o sm" data-all>دفعت المبلغ كاملاً</button>` : ''}
      </form>`, foot: '<button class="btn g full" data-save>✓ تأكيد الاستلام</button>' });
    const form = $('form', s.el);
    $('[data-all]', s.el)?.addEventListener('click', () => { form.pay_amount.value = p.total; });
    $('[data-save]', s.el).onclick = () => busy($('[data-save]', s.el), async () => {
      const lines = ser.map(i => ({ id: i.id,
        serials: ($(`[data-sn="${i.id}"]`, s.el)?.value || '').split(/[\n,]+/).map(x => x.trim()).filter(Boolean) }));
      try {
        const r = await Api.post(`purchases/${p.id}/receive`, { ...formData(form), lines }); s.close(); toast(r.message, 'ok'); route();
        if (r.waiting?.length) waitingSheet(r.waiting);
      } catch (e) { fail(e); }
    });
  }

  // ===== مرفقات فاتورة الشراء (صورة / PDF فاتورة المورد) =====
  // box: عنصر تُرسم فيه القائمة، files: [{file, name, type}]، onChange(files) بعد كل إضافة/حذف
  function attachBox(box, files, onChange) {
    const url = f => BASE + 'purchases/files/' + f.file;
    const draw = () => {
      box.innerHTML = `<div class="po-files">${files.map((f, n) => `<div class="po-file"><a href="${url(f)}" target="_blank" rel="noopener" title="${esc(f.name)}">${f.type === 'pdf' ? '<span class="po-pdf">PDF</span>' : `<img src="${url(f)}" alt="" loading="lazy">`}<small>${esc(f.name)}</small></a>
          <button type="button" class="ib po-frm" data-frm="${n}" aria-label="حذف">${I.x}</button></div>`).join('')}
        <label class="po-fadd"><input type="file" accept="image/*,application/pdf" multiple hidden><span>📎</span><b>${files.length ? 'إرفاق ملف آخر' : 'إرفاق فاتورة المورد'}</b><small>صورة أو PDF</small></label></div>`;
      $$('[data-frm]', box).forEach(b => b.onclick = async () => {
        if (!await confirmBox('حذف هذا المرفق؟', 'حذف', true)) return;
        files.splice(+b.dataset.frm, 1); draw(); onChange(files);
      });
      $('input[type=file]', box).onchange = async e => {
        const picked = [...e.target.files];
        if (files.length + picked.length > 10) return toast('الحد 10 ملفات لكل فاتورة', 'err');
        const lbl = $('.po-fadd b', box); lbl.textContent = 'جارٍ الرفع…';
        for (const f of picked) {
          const fd = new FormData(); fd.append('file', f);
          try { const r = await Api.post('purchases/files', fd); files.push(r.file); } catch (er) { fail(er); }
        }
        draw(); onChange(files);
      };
    };
    draw();
  }

  // محرر فاتورة الشراء (جديدة أو مسودة) — بطاقات منتجات بالصور + بحث مباشر + ملخص جانبي
  const thumb = (img, name) => `<span class="po-th">${img ? `<img src="/${esc(img)}" alt="" loading="lazy">` : `<b>${esc((name || '؟').trim().charAt(0))}</b>`}</span>`;
  async function purchaseEditor(v, p, alive) {
    setTitle(p ? 'تعديل ' + p.number : 'فاتورة شراء جديدة');
    const sup = await Api.get('suppliers');
    if (!alive()) return;
    const st = {
      supplier_id: p?.supplier_id || '', supplier_ref: p?.supplier_ref || '', purchase_date: p?.purchase_date || today(), due_date: p?.due_date || '', notes: p?.notes || '',
      discount: p?.discount || '', extras: p?.extras?.length ? p.extras.map(e => ({ ...e })) : [],
      items: (p?.items || []).map(i => ({ product_id: i.product_id, variant_id: i.variant_id, name: i.name, qty: i.qty, unit_cost: i.unit_cost, price: '', cur_price: i.price, stock: i.stock, image: i.image, barcode: i.barcode, serials: (i.serials || []).join('\n') })),
    };
    let suppliers = sup.suppliers;
    v.innerHTML = `
      <div class="po-head">
        <div><span class="po-tag">${p ? 'مسودة ' + esc(p.number) : 'فاتورة شراء جديدة'}</span><h2>البضاعة الواردة</h2><p class="po-hint">أضف المنتجات وسعر الشراء، وعند الاستلام تدخل المخزون ويتحدث متوسط التكلفة.</p></div>
        <div class="po-head-t"><span>الإجمالي</span><b data-htot>0.000</b><small data-hunits>0 قطعة</small></div>
      </div>
      <div class="po-wrap">
        <div class="po-main">
          <div class="card po-add">
            <div class="po-search"><span class="sico">${I.search}</span><input type="search" placeholder="ابحث عن منتج بالاسم أو الباركود وأضفه…" autocomplete="off" enterkeyhint="search" data-q>
              <button type="button" class="ib" data-scan title="مسح متتالي بالكاميرا">${I.scan}</button></div>
            <div class="po-res" data-res hidden></div>
            <div class="po-add-b"><button type="button" class="btn o sm" data-add>${I.box} تصفّح المنتجات</button>${S.can.edit_products ? `<button type="button" class="btn o sm" data-newp>${I.plus} منتج جديد</button>` : ''}</div>
          </div>
          <div class="po-sec"><h3>المنتجات <small data-cnt></small></h3></div>
          <div data-items class="po-items"></div>
        </div>
        <aside class="po-side">
          <form class="card f" novalidate data-head>
            <h3>${I.truck} المورد</h3>
            ${fl('اختر المورد', `<div class="in-btn"><select name="supplier_id"><option value="">بدون مورد</option></select><button type="button" class="btn o" data-newsup title="مورد جديد">${I.plus}</button></div>`)}
            <div class="f2">${fl('رقم فاتورة المورد', `<input name="supplier_ref" maxlength="60" value="${esc(st.supplier_ref)}" placeholder="اختياري">`)}${fl('تاريخ الشراء', `<input name="purchase_date" type="date" value="${esc(st.purchase_date)}">`)}</div>
            ${fl('موعد السداد (اختياري)', `<input name="due_date" type="date" value="${esc(st.due_date)}">`, 'يظهر في «ديون الموردين» وينبهك عند التأخر')}
          </form>
          <div class="card"><h3>📎 فاتورة المورد <small class="muted">ارفقها للرجوع لها</small></h3><div data-files></div></div>
          <div class="card"><h3>مصاريف وخصم <span class="sp"></span><button type="button" class="btn o sm" data-extra>${I.plus} شحن / جمارك</button></h3>
            <div data-extras class="f"></div>
            <p class="hint" style="margin:6px 0 10px">المصاريف والخصم توزَّع على تكلفة القطع حسب قيمتها.</p>
            ${fl('خصم من المورد (د.ك)', `<input data-discount type="number" inputmode="decimal" step="0.001" min="0" value="${st.discount || ''}" placeholder="0.000">`)}</div>
          <div class="card po-sum"><h3>الملخص</h3><div class="tot" data-tot></div>
            ${fl('ملاحظات', `<textarea data-notes maxlength="1000" rows="2" placeholder="اختياري">${esc(st.notes)}</textarea>`)}
            <div class="po-btns"><button class="btn g big" data-save="receive">✓ حفظ واستلام البضاعة</button><button class="btn o" data-save="draft">حفظ كمسودة</button></div></div>
        </aside>
      </div>
      <div class="po-bar"><span><small>الإجمالي</small><b data-btot>0.000</b></span><button class="btn o" data-save="draft">مسودة</button><button class="btn g" data-save="receive">✓ حفظ واستلام</button></div>`;
    const files = [...(p?.attachments || [])], files0 = JSON.stringify(files);
    attachBox($('[data-files]', v), files, () => {});
    const head = $('[data-head]', v);
    const fillSup = () => { head.supplier_id.innerHTML = '<option value="">بدون مورد</option>' + suppliers.map(x => `<option value="${x.id}" ${String(x.id) === String(st.supplier_id) ? 'selected' : ''}>${esc(x.name)}</option>`).join(''); };
    fillSup();
    head.supplier_id.onchange = () => { st.supplier_id = head.supplier_id.value; };
    $('[data-newsup]', v).onclick = () => supplierForm(null, x => { suppliers.push(x); st.supplier_id = x.id; fillSup(); });
    const num = x => Number(x) || 0;
    const calc = () => {
      const sub = st.items.reduce((s, i) => s + num(i.qty) * num(i.unit_cost), 0);
      const ex = st.extras.reduce((s, e) => s + num(e.amount), 0);
      const disc = num($('[data-discount]', v).value);
      const total = sub + ex - disc;
      const units = st.items.reduce((s, i) => s + num(i.qty), 0);
      const sell = st.items.reduce((s, i) => s + num(i.qty) * num(i.price !== '' ? i.price : i.cur_price), 0);
      $('[data-tot]', v).innerHTML = `<div><span>المنتجات (${int(units)} قطعة)</span><b>${money(sub)}</b></div>${ex ? `<div><span>المصاريف</span><b>+ ${money(ex)}</b></div>` : ''}${disc ? `<div><span>الخصم</span><b class="pos">− ${money(disc)}</b></div>` : ''}<div class="big"><span>الإجمالي</span><b>${kwd(total)}</b></div>
        ${sell > 0 && sub > 0 ? `<div class="po-exp"><span>الربح المتوقع عند بيعها</span><b class="${sell - total < 0 ? 'neg' : 'pos'}">${money(sell - total)}</b></div>` : ''}`;
      $('[data-htot]', v).textContent = money(total); $('[data-btot]', v).textContent = money(total);
      $('[data-hunits]', v).textContent = `${int(units)} قطعة · ${int(st.items.length)} منتج`;
      $('[data-cnt]', v).textContent = st.items.length ? `${int(st.items.length)} منتج` : '';
      st.items.forEach((i, n) => {
        const el = $(`[data-line="${n}"]`, v);
        if (!el) return;
        const line = num(i.qty) * num(i.unit_cost);
        const share = sub > 0 ? line / sub * (ex - disc) : 0;
        const landed = num(i.qty) > 0 ? num(i.unit_cost) + share / num(i.qty) : 0;
        const pr = num(i.price !== '' ? i.price : i.cur_price);
        const m = pr > 0 && landed > 0 ? Math.round((pr - landed) / pr * 100) : null;
        $('[data-lt]', el).textContent = money(line);
        $('[data-meta]', el).innerHTML = `${(ex || disc) && num(i.qty) ? `<span>التكلفة الفعلية ${money(landed)}</span>` : ''}${m !== null ? `<span class="po-m ${m < 0 ? 'neg' : m < 15 ? 'warn' : 'pos'}">هامش ${m}%</span>` : ''}${pr > 0 && landed > 0 ? `<span>ربح القطعة ${money(pr - landed)}</span>` : ''}`;
      });
    };
    const renderItems = () => {
      const box = $('[data-items]', v);
      box.innerHTML = st.items.length ? st.items.map((i, n) => `<div class="po-line" data-line="${n}">
          ${thumb(i.image, i.name)}
          <div class="po-l-main">
            <div class="po-l-top"><b>${esc(i.name)}</b><button type="button" class="ib po-rm" data-rm="${n}" aria-label="حذف">${I.x}</button></div>
            <div class="po-l-info">${i.barcode ? `<span dir="ltr">${esc(i.barcode)}</span>` : ''}${i.stock != null ? `<span>في المخزون ${int(i.stock)}</span>` : ''}${i.cur_price != null ? `<span>سعر البيع الحالي ${money(i.cur_price)}</span>` : ''}</div>
            <div class="po-l-in">
              <label class="po-f"><span>الكمية</span><span class="po-step"><button type="button" data-st="-1" data-n="${n}">−</button><input type="number" inputmode="numeric" min="1" data-k="qty" data-n="${n}" value="${i.qty}"><button type="button" data-st="1" data-n="${n}">+</button></span></label>
              <label class="po-f"><span>سعر الشراء للقطعة</span><input type="number" inputmode="decimal" step="0.001" min="0" data-k="unit_cost" data-n="${n}" value="${i.unit_cost}" placeholder="0.000"></label>
              <label class="po-f"><span>سعر البيع الجديد</span><input type="number" inputmode="decimal" step="0.001" min="0" data-k="price" data-n="${n}" value="${i.price}" placeholder="${i.cur_price != null ? money(i.cur_price) : 'بدون تغيير'}"></label>
              <div class="po-f po-lt"><span>الإجمالي</span><b data-lt>0.000</b></div>
            </div>
            <label class="po-f po-sn"><span>IMEI / السيريال <small data-snc="${n}">${snCount(i)}</small></span><textarea rows="2" dir="ltr" data-k="serials" data-n="${n}" placeholder="اختياري — رقم لكل جهاز في سطر (يمكن مسحه بالماسح)">${esc(i.serials || '')}</textarea></label>
            <div class="po-l-meta" data-meta></div>
          </div></div>`).join('') : `<div class="po-empty">${I.cart}<b>لا توجد منتجات بعد</b><span>ابحث بالأعلى أو امسح الباركود لإضافة البضاعة</span></div>`;
      $$('[data-k]', box).forEach(inp => inp.oninput = () => {
        const i = st.items[+inp.dataset.n];
        i[inp.dataset.k] = inp.value;
        // عدد أرقام IMEI أكبر من الكمية ← تزيد الكمية تلقائياً
        if (inp.dataset.k === 'serials') { const c = snList(i.serials).length; if (c > num(i.qty)) { i.qty = c; $(`[data-line="${inp.dataset.n}"] [data-k="qty"]`, v).value = c; } }
        const cnt = $(`[data-snc="${inp.dataset.n}"]`, v); if (cnt) cnt.textContent = snCount(i);
        calc();
      });
      $$('[data-st]', box).forEach(b => b.onclick = () => { const i = st.items[+b.dataset.n]; i.qty = Math.max(1, num(i.qty) + +b.dataset.st); $(`[data-line="${b.dataset.n}"] [data-k="qty"]`, v).value = i.qty; const c = $(`[data-snc="${b.dataset.n}"]`, v); if (c) c.textContent = snCount(i); calc(); });
      $$('[data-rm]', box).forEach(b => b.onclick = () => { st.items.splice(+b.dataset.rm, 1); renderItems(); });
      calc();
    };
    const addItem = (prod, focus = true) => {
      if (prod.is_external) { toast('منتج خارجي — لا يدخل المشتريات: ' + (prod.name || prod.name_ar), 'err'); return ''; }
      const pid = prod.product_id || prod.id, vid = prod.variant_id || null;
      const ex = st.items.find(i => String(i.product_id) === String(pid) && (!vid || !i.variant_id || String(i.variant_id) === String(vid)));
      if (ex) ex.qty = num(ex.qty) + 1;
      else st.items.push({ product_id: pid, variant_id: vid, name: (prod.name || prod.name_ar) + (prod.variant ? ' — ' + prod.variant : ''), qty: 1, unit_cost: prod.cost ?? '', price: '', cur_price: prod.price ?? prod.selling_price, stock: prod.stock, image: prod.image, barcode: prod.barcode, serials: '' });
      renderItems();
      const n = ex ? st.items.indexOf(ex) : st.items.length - 1;
      const el = $(`[data-line="${n}"]`, v);
      if (el) { el.classList.add('po-new'); if (focus) { el.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); if (!ex) setTimeout(() => $('[data-k="unit_cost"]', el)?.focus(), 60); } }
      return ex ? `${prod.name || prod.name_ar} × ${ex.qty}` : (prod.name || prod.name_ar);
    };
    // بحث مباشر بالصور
    const q = $('[data-q]', v), res = $('[data-res]', v);
    let found = [], seq = 0;
    const search = debounce(async () => {
      const t = q.value.trim(), my = ++seq;
      if (!t) { res.hidden = true; return; }
      const d = await Api.get('products?' + qs({ q: t, per: 8, options: 1 }));
      if (my !== seq || !alive()) return;
      found = d.products;
      res.hidden = false;
      res.innerHTML = found.length ? found.map((x, k) => `<button type="button" class="po-hit" data-h="${k}">${thumb(x.image, x.name)}<span class="tx"><b${x.variant ? ' class="pvn"' : ''}>${esc(x.name)}${x.variant ? ' — ' + esc(x.variant) : ''}</b><small>${x.barcode ? `<span dir="ltr">${esc(x.barcode)}</span>` : ''}<span>${x.is_external ? 'منتج خارجي' : 'المخزون ' + int(x.stock ?? 0)}</span>${x.cost != null ? `<span>آخر تكلفة ${money(x.cost)}</span>` : ''}</small></span><span class="po-plus">${I.plus}</span></button>`).join('') : `<p class="muted small" style="padding:10px">لا توجد نتائج لـ «${esc(t)}»</p>`;
      $$('[data-h]', res).forEach(b => b.onclick = () => { addItem(found[+b.dataset.h]); q.value = ''; res.hidden = true; });
    }, 250);
    q.oninput = () => search();
    q.onkeydown = async e => {
      if (e.key === 'Escape') { q.value = ''; res.hidden = true; }
      if (e.key !== 'Enter') return;
      e.preventDefault();
      const t = q.value.trim();
      if (!t) return;
      const prod = /^\S{4,}$/.test(t) ? await lookup(t).catch(() => null) : null;
      if (prod) { addItem(prod, false); q.value = ''; res.hidden = true; return; }
      if (found[0]) { addItem(found[0]); q.value = ''; res.hidden = true; }
    };
    document.addEventListener('click', function off(e) { if (!v.isConnected) return document.removeEventListener('click', off); if (!e.target.closest('.po-add')) res.hidden = true; });
    const scanAdd = async c => { const prod = await lookup(c); if (!prod) throw new Error('المنتج غير موجود'); return addItem(prod, false); };
    S.onScan = { fn: scanAdd, continuous: true };
    $('[data-add]', v).onclick = () => pickProduct({ title: 'أضف منتجاً للفاتورة', onPick: x => addItem(x) });
    $('[data-newp]', v)?.addEventListener('click', () => productForm(null, {}, x => addItem({ ...x, name: x.name_ar, price: x.selling_price })));
    $('[data-scan]', v).onclick = () => scan({ title: 'مسح المنتجات', continuous: true, onCode: scanAdd });
    const renderExtras = () => {
      $('[data-extras]', v).innerHTML = st.extras.map((e, n) => `<div class="ex-row"><input data-ek="label" data-n="${n}" value="${esc(e.label)}" placeholder="شحن، جمارك…"><input type="number" inputmode="decimal" step="0.001" min="0" data-ek="amount" data-n="${n}" value="${e.amount}" placeholder="0.000"><button type="button" class="ib" data-erm="${n}" aria-label="حذف">${I.x}</button></div>`).join('');
      $$('[data-ek]', v).forEach(inp => inp.oninput = () => { st.extras[+inp.dataset.n][inp.dataset.ek] = inp.value; calc(); });
      $$('[data-erm]', v).forEach(b => b.onclick = () => { st.extras.splice(+b.dataset.erm, 1); renderExtras(); calc(); });
    };
    $('[data-extra]', v).onclick = () => { st.extras.push({ label: st.extras.length ? 'جمارك' : 'شحن', amount: '' }); renderExtras(); $$('[data-ek="amount"]', v).pop()?.focus(); };
    $('[data-discount]', v).oninput = calc;
    renderExtras(); renderItems();
    if (!st.items.length && matchMedia('(min-width: 900px)').matches) q.focus();
    $$('[data-save]', v).forEach(b => b.onclick = () => busy(b, async () => {
      const h = formData(head);
      const body = { ...h, discount: $('[data-discount]', v).value, notes: $('[data-notes]', v).value,
        extras: st.extras.filter(e => e.label && Number(e.amount) > 0), receive: b.dataset.save === 'receive',
        items: st.items.map(i => ({ product_id: i.product_id, variant_id: i.variant_id || undefined, qty: i.qty, unit_cost: i.unit_cost === '' ? null : i.unit_cost, price: i.price === '' ? null : i.price, serials: snList(i.serials) })) };
      if (!body.items.length) return toast('أضف منتجاً واحداً على الأقل', 'err');
      if (body.receive && !await confirmBox(`استلام البضاعة سيضيف ${int(st.items.reduce((s, i) => s + (+i.qty || 0), 0))} قطعة للمخزون. متأكد؟`, 'استلام')) return;
      try {
        const r = await Api.post(p ? 'purchases/' + p.id : 'purchases', body);
        if (JSON.stringify(files) !== files0) await Api.post(`purchases/${r.purchase.id}/files`, { attachments: files }).catch(fail);
        toast(r.message, 'ok');
        history.replaceState(null, '', '#pos/purchase/' + r.purchase.id); route();
      } catch (e) { fieldErrors(head, e); }
    }));
  }

  // ===== حركة المخزون: جدول (النوع، المنتج، التغيير، الكمية الجديدة، التاريخ، المرجع، العميل/المورد) =====
  const MV_GROUPS = [['', 'الكل'], ['purchase,purchase_cancel', 'مشتريات'], ['pos_sale,pos_void,pos_return,damaged,online_order,preorder,order_change,reserve,unreserve', 'مبيعات'],
    ['manual,dashboard,app,new,opening,count', 'معدّل'], ['deleted', 'محذوف']];
  const MV_SHORT = { purchase: 'شراء', purchase_cancel: 'إلغاء شراء', pos_sale: 'بيع', online_order: 'بيع أونلاين', preorder: 'حجز مسبق', pos_void: 'إلغاء بيع', pos_return: 'مرتجع', damaged: 'تالف',
    order_change: 'تعديل طلب', manual: 'تعديل يدوي', dashboard: 'تعديل يدوي', app: 'تعديل يدوي', new: 'منتج جديد', opening: 'تعديل يدوي', count: 'جرد', deleted: 'حذف منتج', reserve: 'حجز', unreserve: 'إلغاء حجز' };
  // لون كل نوع: مشتريات (أزرق) · مبيعات (برتقالي) · معدّل (رمادي) · محذوف (أحمر)
  const MV_KIND = t => /^purchase/.test(t) ? 'buy' : t === 'deleted' ? 'del' : /^(pos_|online_order|preorder|order_change|damaged|reserve|unreserve)/.test(t) ? 'sell' : 'edit';
  const mvRef = m => !m.ref ? '' : m.ref_type === 'sale' ? `<a href="#pos/sale/${m.ref_id}" dir="ltr">${esc(m.ref)}</a>` : m.ref_type === 'purchase' ? `<a href="#pos/purchase/${m.ref_id}" dir="ltr">${esc(m.ref)}</a>`
    : m.ref_type === 'order' ? `<a href="/dashboard#orders/${m.ref_id}" target="_blank" dir="ltr">${esc(m.ref)}</a>` : `<span dir="ltr">${esc(m.ref)}</span>`;
  const mvDt = s => { const d = new Date(/T|Z/.test(s) ? s : String(s).replace(' ', 'T') + 'Z'); if (isNaN(d)) return esc(s);
    const f = d.toLocaleString('en-GB', { timeZone: 'Asia/Kuwait', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false }); return f.replace(',', ''); };
  const mvTr = m => { const k = MV_KIND(m.type);
    return `<div class="mv-r k-${k}"><span class="mv-t">${esc(MV_SHORT[m.type] || m.type_label)}</span>
      <span class="mv-m">${m.product_id ? `<a class="mv-n" href="#pos/product/${m.product_id}">${esc(m.product)}</a>` : `<b class="mv-n gone">${esc(m.product || 'منتج محذوف')}</b>`}
        <small><span dir="ltr">${mvDt(m.at)}</span>${m.ref ? `<span>${mvRef(m)}</span>` : ''}${m.party ? `<span>${esc(m.party)}</span>` : ''}</small></span>
      <span class="mv-q"><b class="${m.change > 0 ? 'up' : 'down'}" dir="ltr">${m.change > 0 ? '+' : ''}${int(m.change)}</b><small>الرصيد ${int(m.after)}</small></span></div>`; };
  // يُستخدم في صفحة «حركة المخزون» وفي «تقارير الشركة»
  async function moveTable(v, alive, range) {
    let type = '', page = 1;
    v.insertAdjacentHTML('beforeend', `<div class="chips mv-chips" data-types>${MV_GROUPS.map(([k, l]) => `<button class="chip ${k === type ? 'on' : ''}" data-t="${k}">${l}</button>`).join('')}</div><div data-list>${skeleton(6)}</div>`);
    const list = $('[data-list]', v);
    async function load(more) {
      if (!more) { page = 1; list.innerHTML = skeleton(6); }
      const [from, to] = range();
      const d = await Api.get('movements?' + qs({ type, page, from, to }));
      if (!alive()) return;
      const html = d.movements.map(mvTr).join('');
      if (!more) list.innerHTML = d.movements.length ? `<div class="mv-cnt">${int(d.total)} حركة</div><div class="mv-list">${html}</div>` : emptyState('لا توجد حركات في هذه الفترة.', I.move);
      else $('.mv-list', list).insertAdjacentHTML('beforeend', html);
      $('.more', list)?.remove();
      if (d.page < d.pages) { list.insertAdjacentHTML('beforeend', '<button class="btn o more">تحميل المزيد</button>'); $('.more', list).onclick = e => busy(e.target, () => { page++; return load(true); }); }
    }
    $$('[data-t]', v).forEach(c => c.onclick = () => { $$('[data-t]', v).forEach(x => x.classList.toggle('on', x === c)); type = c.dataset.t; load().catch(fail); });
    await load();
    return () => load().catch(fail);
  }
  async function Movements(v, _, __, alive) {
    setTitle('حركة المخزون');
    v.innerHTML = `<div class="row" style="margin-bottom:10px"><label class="fl" style="flex:1"><span>من</span><input type="date" data-from></label><label class="fl" style="flex:1"><span>إلى</span><input type="date" data-to></label></div>`;
    const reload = await moveTable(v, alive, () => [$('[data-from]', v).value, $('[data-to]', v).value]);
    $('[data-from]', v).onchange = $('[data-to]', v).onchange = reload;
  }

  // ===== ملصقات الباركود =====
  async function Labels(v) {
    setTitle('ملصقات الباركود');
    const items = S.labelItems || []; S.labelItems = null;
    // المقاس ووزن الخط يُحفظان على الجهاز
    const SIZES = { thermal25: '@page { size: 50mm 25mm; margin: 0; }', thermal: '@page { size: 50mm 30mm; margin: 0; }', a4: '@page { size: A4; margin: 8mm; }' };
    const WEIGHTS = [['300', 'ضعيف'], ['400', 'عادي'], ['700', 'Bold'], ['900', 'عريض']];
    const saved = (k, ok, d) => { try { const x = localStorage.getItem(k); return ok(x) ? x : d; } catch (e) { return d; } };
    const look = (() => { try { return JSON.parse(localStorage.getItem('pos-lbl-look')) || {}; } catch (e) { return {}; } })();
    const opts = { align: ['right', 'center', 'left'].includes(look.align) ? look.align : 'center', invName: !!look.invName, invPrice: !!look.invPrice,
      price: true, name: true, store: false, mode: saved('pos-lbl-mode', x => x in SIZES, 'thermal25'), weight: saved('pos-lbl-weight', x => WEIGHTS.some(w => w[0] === x), '700') };
    v.innerHTML = `<div class="card f">
        <div class="row"><button class="btn o sm" data-add>${I.plus} أضف منتجاً</button><button class="btn o sm" data-scan>${I.scan} مسح</button></div>
        <div data-items></div></div>
      <div class="card f"><h3>الإعدادات</h3>
        ${tgl('price', 'إظهار السعر', '', true)}${tgl('name', 'إظهار اسم المنتج', '', true)}${tgl('store', 'إظهار اسم المتجر', '', false)}
        ${fl('مقاس الملصق', `<select data-mode>${[['thermal25', 'طابعة ملصقات 50×25 ملم (5 × 2.5 سم)'], ['thermal', 'طابعة ملصقات 50×30 ملم'], ['a4', 'ورق A4 عادي']].map(([k, t]) => `<option value="${k}"${opts.mode === k ? ' selected' : ''}>${t}</option>`).join('')}</select>`)}
        <div class="fld"><label>محاذاة الكتابة</label><div class="chips lbl-w" data-align>${[['right', 'يمين'], ['center', 'وسط'], ['left', 'يسار']].map(([k, t]) => `<button type="button" class="chip${opts.align === k ? ' on' : ''}" data-al="${k}">${t}</button>`).join('')}</div></div>
        ${tgl('invName', 'خلفية سوداء خلف الاسم', 'الاسم بالأبيض على أسود', opts.invName)}${tgl('invPrice', 'خلفية سوداء خلف السعر', 'السعر بالأبيض على أسود', opts.invPrice)}
        <div class="fld"><label>الخط (Cairo)</label><div class="chips lbl-w" data-weight>${WEIGHTS.map(([w, t]) => `<button type="button" class="chip${opts.weight === w ? ' on' : ''}" data-w="${w}" style="font-family:Cairo,sans-serif;font-weight:${w}">${t}</button>`).join('')}</div></div></div>
      <div class="card"><h3>معاينة</h3><div class="labels-prev" data-prev></div></div>
      <div class="actbar"><button class="btn" data-print>${I.print} طباعة الملصقات</button></div>`;
    const render = () => {
      $('[data-items]', v).innerHTML = items.length ? `<div class="list">${items.map((i, n) => `<div class="li${i.vid && i.name.includes(' — ') ? ' li-v' : ''}"><span class="tx"><b${i.vid && i.name.includes(' — ') ? ' class="pvn"' : ''}>${esc(i.name)}</b></span><span class="stepper"><button data-dec="${n}">−</button><input type="number" min="1" value="${i.qty}" data-q="${n}"><button data-inc="${n}">+</button></span><button class="ib" data-rm="${n}" style="width:36px;height:36px">${I.x}</button></div>`).join('')}</div>` : emptyState('أضف المنتجات التي تريد طباعة ملصقات لها.', I.tag);
      $$('[data-inc]', v).forEach(b => b.onclick = () => { items[+b.dataset.inc].qty++; render(); });
      $$('[data-dec]', v).forEach(b => b.onclick = () => { const i = items[+b.dataset.dec]; i.qty = Math.max(1, i.qty - 1); render(); });
      $$('[data-q]', v).forEach(inp => inp.onchange = () => { items[+inp.dataset.q].qty = Math.max(1, parseInt(inp.value, 10) || 1); render(); });
      $$('[data-rm]', v).forEach(b => b.onclick = () => { items.splice(+b.dataset.rm, 1); render(); });
      const pv = $('[data-prev]', v); pv.className = 'labels-prev lbl-' + opts.mode; pv.style.setProperty('--lw', opts.weight);
      pv.innerHTML = items.slice(0, 6).map(i => label({ name: i.name, barcode: i.barcode || '2000000000008', price: i.price, compare_at_price: i.compare_at_price }, S.boot.store.name)).join('') || '<p class="muted small">—</p>';
    };
    const label = (l, store) => `<div class="lbl al-${opts.align}${opts.invName ? ' inv-n' : ''}${opts.invPrice ? ' inv-p' : ''}">${opts.name ? `<div class="ln">${esc(l.name)}</div>` : ''}${PosBarcode.svg(l.barcode)}<div class="lc">${esc(l.barcode)}</div>${opts.price ? `<div class="lp">${money(l.price)} د.ك${l.compare_at_price ? `<s>${money(l.compare_at_price)}</s>` : ''}</div>` : ''}${opts.store ? `<div class="ls">${esc(store)}</div>` : ''}</div>`;
    const add = p => { const vr = p.variant ? p.variant_id : null, ex = items.find(i => i.id === p.id && (vr === null || i.vid === vr)); ex ? ex.qty++ : items.push({ id: p.id, vid: vr, name: (p.name || p.name_ar) + (p.variant ? ' — ' + p.variant : ''), qty: 1, price: p.price ?? p.selling_price, barcode: p.barcode, compare_at_price: p.compare_at_price }); render(); return p.name || p.name_ar; };
    S.onScan = { fn: async c => { const p = await lookup(c); if (!p) throw new Error('المنتج غير موجود'); return add(p); }, continuous: true };
    $('[data-add]', v).onclick = () => pickProduct({ title: 'أضف منتجاً', allowNew: false, used: true, onPick: add });
    $('[data-scan]', v).onclick = () => scan({ title: 'مسح للملصقات', continuous: true, onCode: S.onScan.fn });
    const keepLook = () => { try { localStorage.setItem('pos-lbl-look', JSON.stringify({ align: opts.align, invName: opts.invName, invPrice: opts.invPrice })); } catch (e) {} };
    $$('.tgl input', v).forEach(i => i.onchange = () => { opts[i.name] = i.checked; keepLook(); render(); });
    $$('[data-al]', v).forEach(b => b.onclick = () => { opts.align = b.dataset.al; keepLook(); $$('[data-al]', v).forEach(x => x.classList.toggle('on', x === b)); render(); });
    $('[data-mode]', v).onchange = e => { opts.mode = e.target.value; try { localStorage.setItem('pos-lbl-mode', opts.mode); } catch (x) {} render(); };
    $$('[data-w]', v).forEach(b => b.onclick = () => {
      opts.weight = b.dataset.w; try { localStorage.setItem('pos-lbl-weight', opts.weight); } catch (x) {}
      $$('[data-w]', v).forEach(x => x.classList.toggle('on', x === b)); render();
    });
    $('[data-print]', v).onclick = e => busy(e.target, async () => {
      if (!items.length) return toast('أضف منتجاً أولاً', 'err');
      const r = await Api.post('labels', { items: items.map(i => ({ id: i.id, qty: i.qty, ...(i.vid ? { variant_id: i.vid } : {}) })) });
      let area = $('#printArea');
      if (!area) { area = document.createElement('div'); area.id = 'printArea'; document.body.appendChild(area); }
      area.className = 'pz lbl-' + opts.mode + (opts.mode === 'a4' ? ' a4' : ''); area.style.setProperty('--lw', opts.weight);
      area.innerHTML = r.labels.flatMap(l => Array(l.qty).fill(label(l, r.store))).join('');
      let pg = $('#pageStyle');
      if (!pg) { pg = document.createElement('style'); pg.id = 'pageStyle'; document.head.appendChild(pg); }
      pg.textContent = '@media print { ' + SIZES[opts.mode] + ' }';
      // تحديث الباركود المولّد للمنتجات التي لم يكن لها باركود
      r.labels.forEach(l => { const i = items.find(x => x.id === l.id && (!l.variant_id || x.vid === l.variant_id)); if (i) i.barcode = l.barcode; });
      render();
      // ننتظر تحميل خط Cairo قبل الطباعة
      try { await Promise.race([document.fonts.load(`${opts.weight} 10pt Cairo`, 'ملصق 123'), new Promise(ok => setTimeout(ok, 1500))]); } catch (x) {}
      setTimeout(() => window.print(), 100);
    }).catch(fail);
    render();
  }

  // ===== واجهة للملفات الإضافية (pos-money.js, pos-sell.js, pos-more.js) =====
  window.POS = {
    moveTable, $, $$, esc, money, kwd, int, signed, debounce, today, dt, dOnly, icon, I, Api, qs, S, toast, fail, sheet, confirmBox, fieldErrors, busy, tgl, fl, formData, CC, ccOptions, splitPhone, phoneField, phoneValue,
    emptyState, skeleton, NAV, go, route, current, setTitle, topBtn, scan, lookup, productRow, pickProduct, productForm, openProduct, stockForm, roleName, buildNav, qtyPill, start,
    view(name, fn, o = {}) { VIEWS[name] = fn; if (o.detail) DETAIL.push(name); if (o.top) TOP[name] = o.top; if (o.full) FULL.add(name); },
    nav(items, after) {
      for (const n of items) {
        const i = after ? NAV.findIndex(x => x.id === after) : -1;
        i >= 0 ? NAV.splice(i + 1, 0, n) : NAV.push(n);
        after = n.id;
      }
    },
    hooks: { init: [] },
  };
  async function start() {
    {
      S.boot = await Api.get('boot');
    }
    S.can = S.boot.can;
    $('#pzNotReady').hidden = S.boot.ready;
    for (const h of window.POS.hooks.init) await h();
    buildNav();
  }
})();
