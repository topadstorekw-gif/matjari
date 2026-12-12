// نقطة البيع والمخزون داخل لوحة التحكم — النواة (تُحمَّل عند أول فتح من public/js/dashboard-pos.js)
// الأدوات المشتركة (Api, sheet, toast…) + المخزون: الرئيسية، المشتريات، الموردين، الجرد، الحركة، الملصقات.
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
    { id: 'home', label: 'المخزون', ic: I.home, tab: true },
    { id: 'purchases', label: 'المشتريات', ic: I.cart, tab: true, can: 'purchases' },
    { id: 'counts', label: 'الجرد', ic: I.clip, tab: true },
    { id: 'suppliers', label: 'الموردين', ic: I.truck, can: 'suppliers' },
    { id: 'movements', label: 'حركة المخزون', ic: I.move },
    { id: 'labels', label: 'ملصقات الباركود', ic: I.tag, can: 'edit_products' },
  ];
  // الشاشات الإضافية (البيع، الأرباح، المصاريف…) تُسجَّل من الملفات pos-*.js عبر POS.view و POS.nav
  const VIEWS = {};
  const DETAIL = ['product', 'purchase', 'supplier', 'count'];
  const TOP = { home: 'home', product: 'products', purchase: 'purchases', supplier: 'suppliers', count: 'counts' };
  const FULL = new Set();   // شاشات بدون عنوان علوي (شاشة البيع)
  const allowed = n => (!n.can || S.can[n.can]) && (!S.pinUser || S.pinUser.role !== 'cashier' || n.cashier);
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
    const h = path || current() || 'home';
    if (h.startsWith('product/')) { openProduct(h.split('/')[1]); return; }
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
    const views = { home: Home, purchases: Purchases, purchase: Purchase, suppliers: Suppliers, supplier: Supplier, counts: Counts, count: Count, movements: Movements, labels: Labels, ...VIEWS };
    const fn = views[name] || (S.pinUser?.role === 'cashier' && VIEWS.sell) || Home;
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
  async function Home(v, _, __, alive) {
    setTitle('المخزون');
    v.innerHTML = `<div class="grid">${'<div class="kpi skel" style="height:78px"></div>'.repeat(4)}</div>`;
    const d = await Api.get('overview');
    if (!alive()) return;
    if (!d.ready) { $('#pzNotReady').hidden = false; v.innerHTML = emptyState('شغّل «تحديث الآن» من لوحة التحكم أولاً.'); return; }
    const val = d.value;
    v.innerHTML = `
      ${val ? `<div class="grid">
        <div class="kpi"><span>قيمة المخزون (بالتكلفة)</span><b>${money(val.cost_value)}</b><small>د.ك · ${int(val.units)} قطعة</small></div>
        <div class="kpi"><span>قيمته بسعر البيع</span><b>${money(val.retail_value)}</b><small>د.ك</small></div>
        <div class="kpi good"><span>الربح المتوقع من المخزون</span><b>${money(val.expected_profit)}</b><small>د.ك</small></div>
        <button class="kpi ${d.dues.overdue > 0 ? 'bad' : ''}" data-go="suppliers"><span>ديون الموردين</span><b>${money(d.dues.total)}</b><small>${d.dues.overdue > 0 ? 'متأخر ' + money(d.dues.overdue) : 'د.ك'}</small></button>
      </div>` : ''}
      <div class="grid" style="margin-top:10px">
        <button class="kpi" data-filter=""><span>المنتجات</span><b>${int(d.products)}</b><small>${int(d.pos_only)} للمحل فقط</small></button>
        <button class="kpi ${d.low ? 'warn' : ''}" data-filter="low"><span>مخزون منخفض</span><b>${int(d.low)}</b><small>منتج</small></button>
        <button class="kpi ${d.out ? 'bad' : ''}" data-filter="out"><span>نفدت الكمية</span><b>${int(d.out)}</b><small>منتج</small></button>
        <button class="kpi" data-go="counts"><span>جرد مفتوح</span><b>${int(d.open_counts)}</b><small>${S.can.purchases ? int(d.draft_purchases) + ' فاتورة شراء مسودة' : ''}</small></button>
      </div>
      ${val && val.missing_cost ? `<div class="banner warn" style="margin:12px 0 0">${int(val.missing_cost)} منتج بدون تكلفة — قيمة المخزون والأرباح لن تكون دقيقة. <a href="#" data-filter="no_cost">أكمل التكلفة</a></div>` : ''}
      <div class="sec-t">اختصارات</div>
      <div class="grid">
        ${S.can.edit_products ? `<button class="btn o" data-act="new-product">${I.plus} منتج جديد</button>` : ''}
        ${S.can.purchases ? `<button class="btn o" data-go="purchase/new">${I.cart} فاتورة شراء</button>` : ''}
        <button class="btn o" data-act="new-count">${I.clip} جرد جديد</button>
        ${S.can.edit_products ? `<button class="btn o" data-go="labels">${I.tag} ملصقات</button>` : ''}
      </div>
      ${d.dues && d.dues.soon.length ? `<div class="sec-t">مواعيد سداد الموردين <a href="#suppliers">الكل</a></div><div class="list">${d.dues.soon.map(x => `
        <button class="li" data-go="supplier/${x.supplier_id}"><div class="tx"><b>${esc(x.supplier)}</b><small>${esc(x.number)} · يستحق ${dOnly(x.due_date)} ${x.due_date < today() ? '<span class="badge r">متأخر</span>' : ''}</small></div><div class="end"><b>${money(x.remaining)}</b><small>د.ك</small></div></button>`).join('')}</div>` : ''}
      <div class="sec-t">آخر حركات المخزون <a href="#movements">الكل</a></div>
      ${d.recent.length ? `<div class="list">${d.recent.map(moveRow).join('')}</div>` : emptyState('لا توجد حركات بعد.', I.move)}
      <div data-home-extra></div>`;
    for (const h of window.POS.hooks.home) h($('[data-home-extra]', v), d);
    $$('[data-filter]', v).forEach(b => b.onclick = e => { e.preventDefault(); openProducts(b.dataset.filter); });
    $('[data-act="new-product"]', v)?.addEventListener('click', () => openProduct());
    $('[data-act="new-count"]', v)?.addEventListener('click', newCount);
  }
  const moveRow = m => `<${m.product_id ? `button class="li" data-go="product/${m.product_id}"` : 'div class="li"'}>
      <div class="tx"><b>${esc(m.product || 'منتج محذوف')}</b><small><span class="badge">${esc(m.type_label)}</span>${m.ref ? `<span dir="ltr">${esc(m.ref)}</span>` : ''}${m.note && m.note !== m.ref ? `<span>${esc(m.note)}</span>` : ''}<span>${dt(m.at)}</span>${m.admin ? `<span>${esc(m.admin)}</span>` : ''}</small></div>
      <div class="end"><b class="${m.change > 0 ? 'pos-plus' : 'neg'}" dir="ltr">${signed(m.change)}</b><small>الرصيد ${int(m.after)}</small></div></${m.product_id ? 'button' : 'div'}>`;

  // ===== المنتجات =====
  function qtyPill(p) {
    if (p.is_service) return '<span class="qty-pill svc">خدمة</span>';
    return `<span class="qty-pill ${p.stock === 0 ? 'out' : p.stock <= p.low_stock ? 'low' : ''}">${int(p.stock)}</span>`;
  }
  const pBadges = p => `${!p.is_visible ? '<span class="badge y">المحل فقط</span>' : ''}${p.in_dashboard === false ? '<span class="badge b">مخفي من اللوحة</span>' : ''}`;
  const productRow = (p, attrs = '') => `<button class="li" ${attrs || `data-go="product/${p.id}"`}>
      <span class="th">${p.image ? `<img src="/${esc(p.image)}" alt="" loading="lazy">` : esc((p.name || '؟').trim().charAt(0))}</span>
      <span class="tx"><b>${esc(p.name)}</b><small><span>${money(p.price)} د.ك</span>${p.cost != null ? `<span>تكلفة ${money(p.cost)}</span>` : ''}${pBadges(p)}${p.barcode ? `<span dir="ltr">${esc(p.barcode)}</span>` : ''}</small></span>
      <span class="end">${qtyPill(p)}</span></button>`;

  // المنتجات تُدار من صفحة «المنتجات» في لوحة التحكم (نفس المحرر)
  function openProduct(id, preset) {
    try { if (preset) sessionStorage.setItem('pe-preset', JSON.stringify(preset)); else sessionStorage.removeItem('pe-preset'); } catch (e) {}
    location.hash = 'products/' + (id || 'new');
  }
  function openProducts(filter) { try { sessionStorage.setItem('p-filter', filter || ''); } catch (e) {} location.hash = 'products'; }

  function stockForm(p) {
    const s = sheet({ title: 'تعديل الكمية — ' + p.name_ar, body: `<form class="f">
        <p class="muted small">الكمية الحالية: <b>${int(p.stock)}</b>. للتعديل الكبير استخدم «الجرد».</p>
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

  // اختيار منتج (فاتورة الشراء، الجرد، الملصقات)
  function pickProduct({ title = 'اختر منتجاً', onPick, allowNew = true }) {
    const s = sheet({ title, wide: true, body: `<div class="toolbar"><label class="search">${I.search}<input type="search" placeholder="ابحث بالاسم أو الباركود" enterkeyhint="search"></label><button class="ib" data-scan>${I.scan}</button></div>
      ${allowNew && S.can.edit_products ? `<button class="btn o sm" data-new style="margin-bottom:10px">${I.plus} منتج جديد</button>` : ''}<div data-res>${skeleton(4)}</div>` });
    const res = $('[data-res]', s.el);
    const load = async q => {
      const d = await Api.get('products?' + qs({ q, per: 30 }));
      res.innerHTML = d.products.length ? `<div class="list">${d.products.map(p => productRow(p, `data-pick="${p.id}"`)).join('')}</div>` : emptyState('لا توجد نتائج.');
      $$('[data-pick]', res).forEach(b => b.onclick = () => { s.close(); onPick(d.products.find(x => String(x.id) === b.dataset.pick)); });
    };
    $('input', s.el).addEventListener('input', debounce(e => load(e.target.value.trim()).catch(fail), 300));
    $('[data-scan]', s.el).onclick = () => scan({ title, onCode: async c => { const p = await lookup(c); if (!p) throw new Error('المنتج غير موجود'); s.close(); onPick(p); return p.name; } });
    $('[data-new]', s.el)?.addEventListener('click', () => { s.close(); productForm(null, {}, p => onPick({ ...p, name: p.name_ar, price: p.selling_price })); });
    load('').catch(fail);
  }

  // ===== الموردين =====
  async function Suppliers(v, _, __, alive) {
    setTitle('الموردين');
    topBtn(`${I.plus}<span>مورد</span>`, () => supplierForm());
    v.innerHTML = `<div class="toolbar"><label class="search">${I.search}<input type="search" placeholder="ابحث باسم المورد أو الهاتف"></label></div><div data-list>${skeleton(5)}</div>`;
    const load = async q => {
      const [d, dues] = await Promise.all([Api.get('suppliers?' + qs({ q })), Api.get('suppliers/dues')]);
      if (!alive()) return;
      $('[data-list]', v).innerHTML = `<div class="grid g3" style="margin-bottom:12px"><div class="kpi"><span>مستحق للموردين</span><b>${money(dues.total)}</b><small>د.ك</small></div>
        <div class="kpi ${dues.overdue > 0 ? 'bad' : ''}"><span>متأخر السداد</span><b>${money(dues.overdue)}</b><small>د.ك</small></div><div class="kpi"><span>عدد الموردين</span><b>${int(d.suppliers.length)}</b></div></div>`
        + (d.suppliers.length ? `<div class="list">${d.suppliers.map(x => `<button class="li" data-go="supplier/${x.id}"><span class="th">${esc(x.name.charAt(0))}</span>
          <span class="tx"><b>${esc(x.name)}</b><small>${x.phone ? `<span dir="ltr">${esc(x.phone)}</span>` : ''}${x.contact_name ? `<span>${esc(x.contact_name)}</span>` : ''}</small></span>
          <span class="end"><b class="${x.balance > 0 ? 'neg' : ''}">${money(x.balance)}</b><small>${x.balance > 0 ? 'علينا له' : x.balance < 0 ? 'له علينا' : 'لا يوجد رصيد'}</small></span></button>`).join('')}</div>`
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
      <div class="grid g3"><div class="kpi"><span>المشتريات</span><b>${money(x.purchases)}</b><small>د.ك</small></div><div class="kpi"><span>المدفوع</span><b>${money(x.paid)}</b><small>د.ك</small></div>
        <div class="kpi ${x.balance > 0 ? 'bad' : 'good'}"><span>الرصيد</span><b>${money(x.balance)}</b><small>${x.balance > 0 ? 'علينا له' : 'د.ك'}</small></div></div>
      <div class="row" style="margin-top:12px"><button class="btn" data-act="pay">${I.cash} تسجيل دفعة</button><button class="btn o" data-go="purchase/new">${I.cart} فاتورة شراء</button>
        ${x.phone ? `<a class="btn o" href="tel:${esc(x.phone)}">${I.phone}</a><a class="btn o" href="https://wa.me/${esc(wa)}" target="_blank" rel="noopener">واتساب</a>` : ''}</div>
      ${d.open_purchases.length ? `<div class="sec-t">فواتير غير مسددة</div><div class="list">${d.open_purchases.map(o => `<button class="li" data-go="purchase/${o.id}"><div class="tx"><b dir="ltr" style="text-align:start">${esc(o.number)}</b><small><span>${dOnly(o.purchase_date)}</span>${o.due_date ? `<span>يستحق ${dOnly(o.due_date)}</span>${o.due_date < today() ? '<span class="badge r">متأخر</span>' : ''}` : ''}</small></div><div class="end"><b>${money(o.remaining)}</b><small>من ${money(o.total)}</small></div></button>`).join('')}</div>` : ''}
      <div class="sec-t">كشف الحساب</div>
      <div class="card">${d.statement.length ? `<div class="tbl-wrap"><table class="tbl"><thead><tr><th>التاريخ</th><th>البيان</th><th class="n">عليه</th><th class="n">دفعنا</th><th class="n">الرصيد</th></tr></thead><tbody>
        ${d.statement.map(l => `<tr><td class="small">${dOnly(l.date)}</td><td>${l.kind === 'purchase' ? `<a href="#purchase/${l.id}">${esc(l.title)}</a>` : esc(l.title)}${l.kind === 'payment' && S.can.delete_payments ? ` <button class="badge r" data-delpay="${l.id}">حذف</button>` : ''}</td><td class="n">${l.debit ? money(l.debit) : ''}</td><td class="n">${l.credit ? money(l.credit) : ''}</td><td class="n"><b>${money(l.balance)}</b></td></tr>`).join('')}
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
        <p class="muted small">الرصيد الحالي: <b>${money(x.balance)} د.ك</b></p>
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
    v.innerHTML = `<div class="toolbar"><label class="search">${I.search}<input type="search" placeholder="رقم الفاتورة أو المورد"></label></div>
      <div class="chips">${PSTATUS.map(([k, l]) => `<button class="chip ${k ? '' : 'on'}" data-f="${k}">${l}</button>`).join('')}</div><div data-list>${skeleton(5)}</div>`;
    let st = '', q = '', page = 1;
    const list = $('[data-list]', v);
    async function load(more) {
      if (!more) page = 1;
      const d = await Api.get('purchases?' + qs({ status: st, q, page }));
      if (!alive()) return;
      const html = d.purchases.map(p => `<button class="li" data-go="purchase/${p.id}"><span class="tx"><b><span dir="ltr">${esc(p.number)}</span> · ${esc(p.supplier || 'بدون مورد')}</b>
        <small>${pBadge(p.status)}<span>${dOnly(p.purchase_date)}</span>${p.status === 'ordered' && p.expected_at ? `<span>يصل ${dOnly(p.expected_at)}</span>` : ''}<span>${int(p.units)} قطعة</span>${p.supplier_ref ? `<span>فاتورة المورد ${esc(p.supplier_ref)}</span>` : ''}</small></span>
        <span class="end"><b>${money(p.total)}</b><small>د.ك</small></span></button>`).join('');
      if (!more) list.innerHTML = d.purchases.length ? `<div class="list">${html}</div>` : emptyState('لا توجد فواتير شراء.', I.cart);
      else $('.list', list).insertAdjacentHTML('beforeend', html);
      $('.more', list)?.remove();
      if (d.page < d.pages) { list.insertAdjacentHTML('beforeend', '<button class="btn o more">تحميل المزيد</button>'); $('.more', list).onclick = e => busy(e.target, () => { page++; return load(true); }); }
    }
    $('input', v).addEventListener('input', debounce(e => { q = e.target.value.trim(); load().catch(fail); }, 300));
    $$('.chip', v).forEach(c => c.onclick = () => { $$('.chip', v).forEach(x => x.classList.toggle('on', x === c)); st = c.dataset.f; load().catch(fail); });
    await load();
  }

  async function Purchase(v, id, sub, alive) {
    if (id === 'new') return purchaseEditor(v, null, alive);
    v.innerHTML = skeleton(4);
    const { purchase: p } = await Api.get('purchases/' + id);
    if (!alive()) return;
    if (sub === 'edit' && ['draft', 'ordered'].includes(p.status)) return purchaseEditor(v, p, alive);
    setTitle('فاتورة ' + p.number);
    const remaining = Math.max(0, p.total - p.paid_linked);
    v.innerHTML = `
      <div class="card"><div class="row"><b style="font-size:17px" dir="ltr">${esc(p.number)}</b>${pBadge(p.status)}<span class="sp"></span><span class="muted small">${dOnly(p.purchase_date)}</span></div>
        <p style="margin-top:6px">${p.supplier_id ? `<a href="#supplier/${p.supplier_id}"><b>${esc(p.supplier)}</b></a>` : '<span class="muted">بدون مورد</span>'}${p.supplier_ref ? ` · فاتورة المورد <b>${esc(p.supplier_ref)}</b>` : ''}</p>
        ${p.due_date ? `<p class="small muted">موعد السداد: ${dOnly(p.due_date)}</p>` : ''}${p.status === 'ordered' ? `<p class="small"><b>موعد الوصول: ${p.expected_at ? dOnly(p.expected_at) : 'غير محدد'}</b>${p.expected_at && p.expected_at < today() ? ' <span class="badge r">متأخرة</span>' : ''}</p>` : ''}${p.notes ? `<p class="small" style="margin-top:6px">${esc(p.notes)}</p>` : ''}
        <p class="small muted" style="margin-top:4px">${p.created_by ? 'أنشأها ' + esc(p.created_by) + ' · ' : ''}${p.received_at ? 'استُلمت ' + dt(p.received_at) : ''}</p></div>
      <div class="card"><h3>المنتجات (${int(p.units)} قطعة)</h3>
        <div class="tbl-wrap"><table class="tbl"><thead><tr><th>المنتج</th><th class="n">الكمية</th><th class="n">سعر الشراء</th>${p.status === 'received' ? '<th class="n">التكلفة الفعلية</th>' : ''}<th class="n">الإجمالي</th></tr></thead><tbody>
        ${p.items.map(i => `<tr><td>${i.product_id ? `<a href="#product/${i.product_id}">${esc(i.name)}</a>` : esc(i.name)}${i.expiry_date ? `<br><small class="muted">ينتهي ${dOnly(i.expiry_date)}</small>` : ''}${i.serials?.length ? `<br><small class="muted" dir="ltr">🔢 ${i.serials.map(esc).join('، ')}</small>` : ''}</td><td class="n">${int(i.qty)}</td><td class="n">${money(i.unit_cost)}</td>${p.status === 'received' ? `<td class="n"><b>${money(i.landed_cost)}</b></td>` : ''}<td class="n">${money(i.line_total)}</td></tr>`).join('')}
        </tbody></table></div>
        ${p.status === 'received' && p.extras_total - p.discount !== 0 ? '<p class="hint" style="margin-top:6px">التكلفة الفعلية = سعر الشراء + نصيب القطعة من الشحن والجمارك − الخصم.</p>' : ''}
        <div class="tot" style="margin-top:12px"><div><span>المجموع</span><b>${money(p.subtotal)}</b></div>
          ${p.extras.map(e => `<div><span>${esc(e.label)}</span><b>+ ${money(e.amount)}</b></div>`).join('')}
          ${p.discount ? `<div><span>خصم</span><b>− ${money(p.discount)}</b></div>` : ''}
          <div class="big"><span>الإجمالي</span><b>${kwd(p.total)}</b></div>
          ${p.status === 'received' && p.supplier_id ? `<div><span>مدفوع على الفاتورة</span><b>${money(p.paid_linked)}</b></div>` : ''}</div></div>
      ${p.payments.length ? `<div class="card"><h3>الدفعات</h3>${p.payments.map(x => `<div class="row small" style="padding:6px 0"><span>${dOnly(x.paid_on)} · ${esc(x.method_label)}${x.note ? ' · ' + esc(x.note) : ''}</span><span class="sp"></span><b>${money(x.amount)}</b></div>`).join('')}</div>` : ''}
      <div class="row" style="margin-top:14px">
        ${p.status === 'draft' ? `<button class="btn g" data-act="receive">✓ استلام البضاعة</button><button class="btn" data-act="order">📦 أمر شراء للمورد</button><button class="btn o" data-go="purchase/${p.id}/edit">${I.edit} تعديل</button><button class="btn d" data-act="delete">حذف</button>` : ''}
        ${p.status === 'ordered' ? `<button class="btn g" data-act="receive">✓ وصلت البضاعة</button><button class="btn o" data-act="wa">واتساب للمورد</button><a class="btn o" href="${esc(p.share_url)}" target="_blank" rel="noopener">${I.print} PDF</a><button class="btn o" data-act="order">موعد الوصول</button><button class="btn o" data-go="purchase/${p.id}/edit">${I.edit} تعديل</button><button class="btn d" data-act="cancel">إلغاء</button>` : ''}
        ${p.status === 'received' && p.supplier_id && remaining > 0 ? `<button class="btn" data-act="pay">${I.cash} دفعة للمورد</button>` : ''}
        ${p.status === 'received' ? `<button class="btn o" data-act="labels">${I.print} ملصقات للبضاعة</button><button class="btn d" data-act="cancel">إلغاء الفاتورة</button>` : ''}
      </div>`;
    $('[data-act="receive"]', v)?.addEventListener('click', () => receiveForm(p));
    $('[data-act="delete"]', v)?.addEventListener('click', async () => {
      if (!await confirmBox('حذف هذه المسودة نهائياً؟', 'حذف', true)) return;
      try { await Api.del('purchases/' + p.id); toast('تم الحذف', 'ok'); go('purchases'); } catch (e) { fail(e); }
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
    $('[data-act="labels"]', v)?.addEventListener('click', () => { S.labelItems = p.items.filter(i => i.product_id).map(i => ({ id: i.product_id, name: i.name, qty: i.qty, price: i.price })); go('labels'); });
  }
  // أمر الشراء (6، 9): موعد الوصول ثم الإرسال للمورد بالواتساب مع رابط PDF
  function orderForm(p) {
    const s = sheet({ title: 'أمر شراء ' + p.number, body: `<form class="f">
        <p class="small muted">تظهر في «الشحنات القادمة» حتى تستلمها، وتُحسب كمياتها «قادمة» في اقتراح الطلب.</p>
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
    const s = sheet({ title: 'عملاء ينتظرون هذه البضاعة', body: `<p class="small muted">وصلت بضاعة عليها طلبات حجز. أبلغ العملاء:</p><div class="list flat">${list.map(w => {
      const msg = `مرحباً ${w.customer || ''}، وصلت بضاعتك (${w.items}) — طلب ${w.number}. نتشرف بزيارتك.`;
      return `<div class="li"><span class="tx"><b>${esc(w.customer || 'عميل')}</b><small><span dir="ltr">${esc(w.number || '')}</span><span>${esc(w.items)}</span><span>${w.type === 'order' ? 'طلب المتجر (حجز مسبق)' : 'طلب المحل'}</span></small></span>
        <span class="end">${w.phone ? `<a class="btn o sm" href="https://wa.me/${esc(w.phone)}?text=${encodeURIComponent(msg)}" target="_blank" rel="noopener">واتساب</a>` : ''}<a class="btn o sm" href="${w.type === 'order' ? esc(w.link) : '#pos/sale/' + w.id}">فتح</a></span></div>`;
    }).join('')}</div>`, foot: '<button class="btn full" data-x>تم</button>' });
    $('[data-x]', s.el).onclick = () => s.close();
  }
  function receiveForm(p) {
    const ser = p.items.filter(i => i.track_serial);
    const s = sheet({ title: 'استلام ' + p.number, body: `<form class="f">
        <p>سيتم إضافة <b>${int(p.units)}</b> قطعة للمخزون وتحديث متوسط التكلفة.</p>
        ${ser.length ? `<div class="sec-t">الأرقام التسلسلية / IMEI</div>${ser.map(i => fl(`${esc(i.name)} (${int(i.qty)})`, `<textarea data-sn="${i.id}" rows="2" dir="ltr" placeholder="رقم في كل سطر — يمكن مسحها بالماسح">${esc((i.serials || []).join('\n'))}</textarea>`)).join('')}` : ''}
        <details class="pz-det"><summary>تواريخ الانتهاء (اختياري)</summary>${p.items.map(i => fl(esc(i.name), `<input type="date" data-exp="${i.id}" value="${esc(i.expiry_date || '')}">`)).join('')}</details>
        ${p.supplier_id ? `<div class="f2">${fl('دفعت للمورد الآن (اختياري)', `<input name="pay_amount" type="number" inputmode="decimal" step="0.001" min="0" placeholder="0.000">`, 'الإجمالي ' + money(p.total))}${fl('طريقة الدفع', '<select name="pay_method"><option value="cash">كاش</option><option value="knet">كي نت</option><option value="bank">تحويل بنكي</option><option value="other">أخرى</option></select>')}</div>
          <button type="button" class="btn o sm" data-all>دفعت المبلغ كاملاً</button>` : ''}
      </form>`, foot: '<button class="btn g full" data-save>✓ تأكيد الاستلام</button>' });
    const form = $('form', s.el);
    $('[data-all]', s.el)?.addEventListener('click', () => { form.pay_amount.value = p.total; });
    $('[data-save]', s.el).onclick = () => busy($('[data-save]', s.el), async () => {
      const lines = p.items.map(i => ({ id: i.id, expiry_date: $(`[data-exp="${i.id}"]`, s.el)?.value || null,
        serials: ($(`[data-sn="${i.id}"]`, s.el)?.value || '').split(/[\n,]+/).map(x => x.trim()).filter(Boolean) }));
      try {
        const r = await Api.post(`purchases/${p.id}/receive`, { ...formData(form), lines }); s.close(); toast(r.message, 'ok'); route();
        if (r.waiting?.length) waitingSheet(r.waiting);
      } catch (e) { fail(e); }
    });
  }

  // محرر فاتورة الشراء (جديدة أو مسودة)
  async function purchaseEditor(v, p, alive) {
    setTitle(p ? 'تعديل ' + p.number : 'فاتورة شراء جديدة');
    const sup = await Api.get('suppliers');
    if (!alive()) return;
    const st = {
      supplier_id: p?.supplier_id || '', supplier_ref: p?.supplier_ref || '', purchase_date: p?.purchase_date || today(), due_date: p?.due_date || '', notes: p?.notes || '',
      discount: p?.discount || '', extras: p?.extras?.length ? p.extras.map(e => ({ ...e })) : [],
      items: (p?.items || []).map(i => ({ product_id: i.product_id, variant_id: i.variant_id, name: i.name, qty: i.qty, unit_cost: i.unit_cost, price: '', cur_price: i.price, stock: i.stock })),
    };
    let suppliers = sup.suppliers;
    v.innerHTML = `
      <form class="f" novalidate data-head>
        <div class="card f">
          ${fl('المورد', `<div class="in-btn"><select name="supplier_id"><option value="">بدون مورد</option></select><button type="button" class="btn o" data-newsup>${I.plus}</button></div>`)}
          <div class="f2">${fl('رقم فاتورة المورد', `<input name="supplier_ref" maxlength="60" value="${esc(st.supplier_ref)}">`)}${fl('تاريخ الشراء', `<input name="purchase_date" type="date" value="${esc(st.purchase_date)}">`)}</div>
          ${fl('موعد السداد (اختياري)', `<input name="due_date" type="date" value="${esc(st.due_date)}">`, 'يظهر في «ديون الموردين» وينبهك عند التأخر')}
        </div>
      </form>
      <div class="card"><h3>المنتجات <span class="sp"></span></h3>
        <div class="row" style="margin-bottom:6px"><button type="button" class="btn o sm" data-add>${I.search} أضف منتجاً</button><button type="button" class="btn o sm" data-scan>${I.scan} مسح متتالي</button></div>
        <div data-items></div></div>
      <div class="card"><h3>مصاريف على الفاتورة <span class="sp"></span><button type="button" class="btn o sm" data-extra>${I.plus} شحن / جمارك</button></h3>
        <p class="hint">توزَّع على تكلفة المنتجات حسب قيمة كل منتج.</p><div data-extras class="f" style="margin-top:8px"></div>
        <div class="f2" style="margin-top:10px">${fl('خصم من المورد (د.ك)', `<input data-discount type="number" inputmode="decimal" step="0.001" min="0" value="${st.discount || ''}">`)}</div></div>
      <div class="card"><div class="tot" data-tot></div>${fl('ملاحظات', `<textarea data-notes maxlength="1000">${esc(st.notes)}</textarea>`)}</div>
      <div class="actbar"><button class="btn o" data-save="draft">حفظ مسودة</button><button class="btn g" data-save="receive">✓ حفظ واستلام</button></div>`;
    const head = $('[data-head]', v);
    const fillSup = () => { head.supplier_id.innerHTML = '<option value="">بدون مورد</option>' + suppliers.map(x => `<option value="${x.id}" ${String(x.id) === String(st.supplier_id) ? 'selected' : ''}>${esc(x.name)}</option>`).join(''); };
    fillSup();
    $('[data-newsup]', v).onclick = () => supplierForm(null, x => { suppliers.push(x); st.supplier_id = x.id; fillSup(); });
    const calc = () => {
      const sub = st.items.reduce((s, i) => s + (Number(i.qty) || 0) * (Number(i.unit_cost) || 0), 0);
      const ex = st.extras.reduce((s, e) => s + (Number(e.amount) || 0), 0);
      const disc = Number($('[data-discount]', v).value) || 0;
      const total = sub + ex - disc;
      const units = st.items.reduce((s, i) => s + (Number(i.qty) || 0), 0);
      $('[data-tot]', v).innerHTML = `<div><span>المجموع (${int(units)} قطعة)</span><b>${money(sub)}</b></div>${ex ? `<div><span>المصاريف</span><b>+ ${money(ex)}</b></div>` : ''}${disc ? `<div><span>الخصم</span><b>− ${money(disc)}</b></div>` : ''}<div class="big"><span>الإجمالي</span><b>${kwd(total)}</b></div>`;
      // التكلفة الفعلية المتوقعة لكل قطعة
      $$('[data-landed]', v).forEach(el => {
        const i = st.items[+el.dataset.landed];
        const line = (Number(i.qty) || 0) * (Number(i.unit_cost) || 0);
        const share = sub > 0 ? line / sub * (ex - disc) : 0;
        el.textContent = i.qty > 0 && (ex || disc) ? 'التكلفة الفعلية ≈ ' + money((Number(i.unit_cost) || 0) + share / i.qty) : '';
      });
    };
    const renderItems = () => {
      const box = $('[data-items]', v);
      box.innerHTML = st.items.length ? st.items.map((i, n) => `<div class="pi"><div class="pi-h"><b>${esc(i.name)}</b><button type="button" class="ib" data-rm="${n}" aria-label="حذف" style="width:36px;height:36px">${I.x}</button></div>
          <div class="pi-g">${fl('الكمية', `<input type="number" inputmode="numeric" min="1" data-k="qty" data-n="${n}" value="${i.qty}">`)}${fl('سعر الشراء', `<input type="number" inputmode="decimal" step="0.001" min="0" data-k="unit_cost" data-n="${n}" value="${i.unit_cost}">`)}${fl('سعر البيع الجديد', `<input type="number" inputmode="decimal" step="0.001" min="0" data-k="price" data-n="${n}" value="${i.price}" placeholder="${i.cur_price != null ? money(i.cur_price) : ''}">`)}</div>
          <small class="hint" data-landed="${n}"></small></div>`).join('') : emptyState('أضف المنتجات بالبحث أو بمسح الباركود.', I.box);
      $$('[data-k]', box).forEach(inp => inp.oninput = () => { st.items[+inp.dataset.n][inp.dataset.k] = inp.value; calc(); });
      $$('[data-rm]', box).forEach(b => b.onclick = () => { st.items.splice(+b.dataset.rm, 1); renderItems(); });
      calc();
    };
    const addItem = (prod, focus = true) => {
      const pid = prod.product_id || prod.id, vid = prod.variant_id || null;
      const ex = st.items.find(i => String(i.product_id) === String(pid) && (!vid || !i.variant_id || String(i.variant_id) === String(vid)));
      if (ex) ex.qty = (Number(ex.qty) || 0) + 1;
      else st.items.push({ product_id: pid, variant_id: vid, name: (prod.name || prod.name_ar) + (prod.variant ? ' — ' + prod.variant : ''), qty: 1, unit_cost: prod.cost ?? '', price: '', cur_price: prod.price ?? prod.selling_price, stock: prod.stock });
      renderItems();
      if (focus && !ex) setTimeout(() => $$('[data-k="unit_cost"]', v).pop()?.focus(), 50);
      return ex ? `${prod.name || prod.name_ar} × ${ex.qty}` : (prod.name || prod.name_ar);
    };
    const scanAdd = async c => { const prod = await lookup(c); if (!prod) throw new Error('المنتج غير موجود'); return addItem(prod, false); };
    S.onScan = { fn: scanAdd, continuous: true };
    $('[data-add]', v).onclick = () => pickProduct({ title: 'أضف منتجاً للفاتورة', onPick: p => addItem(p) });
    $('[data-scan]', v).onclick = () => scan({ title: 'مسح المنتجات', continuous: true, onCode: scanAdd });
    const renderExtras = () => {
      $('[data-extras]', v).innerHTML = st.extras.map((e, n) => `<div class="ex-row"><input data-ek="label" data-n="${n}" value="${esc(e.label)}" placeholder="شحن، جمارك…"><input type="number" inputmode="decimal" step="0.001" min="0" data-ek="amount" data-n="${n}" value="${e.amount}" placeholder="0.000"><button type="button" class="ib" data-erm="${n}" aria-label="حذف">${I.x}</button></div>`).join('');
      $$('[data-ek]', v).forEach(inp => inp.oninput = () => { st.extras[+inp.dataset.n][inp.dataset.ek] = inp.value; calc(); });
      $$('[data-erm]', v).forEach(b => b.onclick = () => { st.extras.splice(+b.dataset.erm, 1); renderExtras(); calc(); });
    };
    $('[data-extra]', v).onclick = () => { st.extras.push({ label: st.extras.length ? 'جمارك' : 'شحن', amount: '' }); renderExtras(); $$('[data-ek="amount"]', v).pop()?.focus(); };
    $('[data-discount]', v).oninput = calc;
    renderExtras(); renderItems();
    $$('[data-save]', v).forEach(b => b.onclick = () => busy(b, async () => {
      const h = formData(head);
      const body = { ...h, discount: $('[data-discount]', v).value, notes: $('[data-notes]', v).value,
        extras: st.extras.filter(e => e.label && Number(e.amount) > 0), receive: b.dataset.save === 'receive',
        items: st.items.map(i => ({ product_id: i.product_id, variant_id: i.variant_id || undefined, qty: i.qty, unit_cost: i.unit_cost === '' ? null : i.unit_cost, price: i.price === '' ? null : i.price })) };
      if (!body.items.length) return toast('أضف منتجاً واحداً على الأقل', 'err');
      if (body.receive && !await confirmBox(`استلام البضاعة سيضيف ${int(st.items.reduce((s, i) => s + (+i.qty || 0), 0))} قطعة للمخزون. متأكد؟`, 'استلام')) return;
      try {
        const r = await Api.post(p ? 'purchases/' + p.id : 'purchases', body);
        toast(r.message, 'ok');
        history.replaceState(null, '', '#purchase/' + r.purchase.id); route();
      } catch (e) { fieldErrors(head, e); }
    }));
  }

  // ===== الجرد =====
  async function Counts(v, _, __, alive) {
    setTitle('الجرد');
    topBtn(`${I.plus}<span>جرد جديد</span>`, newCount);
    v.innerHTML = skeleton(4);
    const d = await Api.get('counts');
    if (!alive()) return;
    v.innerHTML = `<div class="card"><p class="small muted">ابدأ جرداً ثم امسح المنتجات بكاميرا الجوال (كل مسحة = قطعة) أو اكتب الكمية. عند «الاعتماد» تتحدث الكميات وتُسجَّل الفروقات، وتُؤخذ نسخة احتياطية قبلها.</p></div>
      <div style="margin-top:12px">${d.counts.length ? `<div class="list">${d.counts.map(c => `<button class="li" data-go="count/${c.id}"><span class="tx"><b><span dir="ltr">${esc(c.number)}</span> · ${esc(c.title || c.kind_label)}</b>
        <small><span class="badge ${c.status === 'open' ? 'y' : c.status === 'applied' ? 'g' : 'r'}">${c.status_label}</span><span>${esc(c.kind_label)}</span><span>${int(c.items)} منتج</span><span>${dt(c.created_at)}</span>${c.admin ? `<span>${esc(c.admin)}</span>` : ''}</small></span></button>`).join('')}</div>` : emptyState('لا يوجد جرد بعد.', I.clip)}</div>`;
  }
  function newCount() {
    const s = sheet({ title: 'جرد جديد', body: `<form class="f">
        <div class="menu" style="gap:8px">
          ${[['partial', 'جرد جزئي', 'لقسم أو رف أو مجموعة منتجات — المنتجات غير المعدودة لا تتغير.'], ['surprise', 'جرد مفاجئ لقسم', 'كل منتجات القسم تُعد من الصفر، والعادّ لا يرى الكمية في النظام حتى الاعتماد.'], ['full', 'جرد شامل', 'كل المحل — يمكنك تصفير المنتجات التي لم تُعد عند الاعتماد.'], ['opening', 'جرد افتتاحي', 'أول مرة: الكمية + التكلفة لكل منتج، حتى يُحسب رأس المال من البداية.']]
            .map(([k, t, d], i) => `<label class="tgl"><span class="tx"><b>${t}</b><small>${d}</small></span><input type="radio" name="kind" value="${k}" ${i === 0 ? 'checked' : ''} style="position:static;opacity:1;pointer-events:auto;width:22px;height:22px"></label>`).join('')}
        </div>
        <div data-cat hidden>${fl('القسم', '<select name="category_id"><option value="">اختر القسم</option></select>')}</div>
        ${fl('اسم الجرد (اختياري)', '<input name="title" maxlength="150" placeholder="مثال: رف الإكسسوارات">')}
      </form>`, foot: '<button class="btn full" data-save>ابدأ الجرد</button>' });
    const f = $('form', s.el);
    let catsLoaded = false;
    $$('[name=kind]', f).forEach(r => r.onchange = async () => {
      const sur = f.querySelector('[name=kind]:checked').value === 'surprise';
      $('[data-cat]', f).hidden = !sur;
      if (sur && !catsLoaded) {
        catsLoaded = true;
        try { const c = await Api.get('/api/admin/categories'); f.category_id.innerHTML += (c.categories || []).map(x => `<option value="${x.id}">${esc(x.name || x.name_ar)}</option>`).join(''); } catch (e) { fail(e); }
      }
    });
    $('[data-save]', s.el).onclick = () => busy($('[data-save]', s.el), async () => {
      const kind = f.querySelector('[name=kind]:checked').value;
      if (kind === 'surprise' && !f.category_id.value) return toast('اختر القسم', 'err');
      try {
        const r = await Api.post('counts', kind === 'surprise' ? { kind: 'partial', category_id: +f.category_id.value, blind: true, title: f.title.value.trim() } : { kind, title: f.title.value.trim() });
        s.close(); go('count/' + r.count.id);
      } catch (e) { fail(e); }
    });
  }
  async function Count(v, id, _, alive) {
    v.innerHTML = skeleton(4);
    let c = (await Api.get('counts/' + id)).count;
    if (!alive()) return;
    setTitle((c.title || c.kind_label) + ' ' + c.number);
    const open = c.status === 'open';
    const sees = S.can.see_cost;
    const opening = c.kind === 'opening';
    const scanOne = async code => {
      const r = await Api.post(`counts/${c.id}/items`, { code, add: 1 });
      c = r.count; renderLines();
      return `${r.item.name}: ${int(r.item.counted)}`;
    };
    if (open) S.onScan = { fn: scanOne, continuous: true };
    v.innerHTML = `
      <div class="card"><div class="row"><span class="badge ${open ? 'y' : c.status === 'applied' ? 'g' : 'r'}">${c.status_label}</span><span class="muted small">${esc(c.kind_label)} · ${dt(c.created_at)}${c.admin ? ' · ' + esc(c.admin) : ''}</span></div>
        ${c.backup_name ? `<p class="small muted" style="margin-top:6px">نسخة احتياطية قبل الاعتماد: <span dir="ltr">${esc(c.backup_name)}</span></p>` : ''}</div>
      ${open ? `<div class="count-hero" style="margin-top:12px"><button class="btn" data-scan>${I.scan} امسح بالكاميرا</button><button class="btn o" data-add>${I.search} أضف منتجاً</button></div>` : ''}
      <div class="grid" style="margin-top:12px" data-totals></div>
      <div class="sec-t">المنتجات المعدودة</div><div data-lines></div>
      ${open ? `<div class="actbar">${S.can.apply_count ? '<button class="btn g" data-apply>✓ اعتماد الجرد</button>' : '<p class="muted small">المالك أو المدير يعتمد الجرد.</p>'}<button class="btn d" data-cancel>إلغاء</button></div>` : ''}`;
    function renderLines() {
      const t = c.totals;
      if (c.blind) {
        $('[data-totals]', v).innerHTML = `<div class="kpi"><span>منتجات القسم</span><b>${int(c.items)}</b></div><div class="kpi"><span>تم عدّها</span><b>${int(t.counted)}</b></div><p class="hint" style="grid-column:1/-1">جرد مفاجئ: الكمية في النظام تظهر بعد الاعتماد. المنتج غير المعدود يُعتبر صفراً.</p>`;
      } else $('[data-totals]', v).innerHTML = `<div class="kpi"><span>منتجات معدودة</span><b>${int(c.items)}</b></div><div class="kpi good"><span>زيادة</span><b>${signed(t.plus)}</b></div><div class="kpi bad"><span>نقص</span><b>${int(t.minus)}</b></div>`
        + (sees ? `<div class="kpi ${t.value < 0 ? 'bad' : 'good'}"><span>قيمة الفرق</span><b>${money(t.value)}</b><small>د.ك</small></div>` : `<div class="kpi"><span>مطابق</span><b>${int(t.matched)}</b></div>`);
      const box = $('[data-lines]', v);
      box.innerHTML = c.lines.length ? `<div class="list">${c.lines.map(l => `<div class="li"><span class="tx"><b>${esc(l.name)}</b><small>${l.system === null ? '' : `<span>في النظام ${int(l.system)}</span>${l.diff ? `<span class="badge ${l.diff > 0 ? 'g' : 'r'}" dir="ltr">${signed(l.diff)}</span>` : '<span class="badge">مطابق</span>'}`}${l.barcode ? `<span dir="ltr">${esc(l.barcode)}</span>` : ''}</small>
          ${open && opening && sees ? `<label class="small" style="display:flex;gap:6px;align-items:center;margin-top:6px">التكلفة <input type="number" inputmode="decimal" step="0.001" min="0" data-cost="${l.product_id}" value="${l.unit_cost ?? ''}" style="width:100px;height:34px;border:1px solid var(--line);border-radius:8px;padding:0 8px;background:var(--card)"></label>` : ''}</span>
          <span class="end">${open ? `<span class="stepper"><button data-dec="${l.product_id}">−</button><input type="number" inputmode="numeric" min="0" value="${l.counted}" data-set="${l.product_id}"><button data-inc="${l.product_id}">+</button></span>` : `<b>${int(l.counted)}</b><small>معدود</small>`}</span></div>`).join('')}</div>`
        : emptyState(open ? 'امسح أول منتج للبدء.' : 'لا توجد منتجات.', I.clip);
      if (!open) return;
      const setCount = async (pid, body) => { try { c = (await Api.post(`counts/${c.id}/items`, { product_id: +pid, ...body })).count; renderLines(); } catch (e) { fail(e); } };
      $$('[data-inc]', box).forEach(b => b.onclick = () => setCount(b.dataset.inc, { add: 1 }));
      $$('[data-dec]', box).forEach(b => b.onclick = () => setCount(b.dataset.dec, { add: -1 }));
      $$('[data-set]', box).forEach(i => i.onchange = () => setCount(i.dataset.set, { counted: Math.max(0, parseInt(i.value, 10) || 0) }));
      $$('[data-cost]', box).forEach(i => i.onchange = () => {
        const l = c.lines.find(x => String(x.product_id) === i.dataset.cost);
        setCount(i.dataset.cost, { counted: l.counted, unit_cost: i.value === '' ? null : i.value });
      });
    }
    renderLines();
    if (!open) return;
    $('[data-scan]', v).onclick = () => scan({ title: 'جرد: امسح كل قطعة', continuous: true, onCode: scanOne });
    $('[data-add]', v).onclick = () => pickProduct({ title: 'أضف منتجاً للجرد', allowNew: false, onPick: p => {
      const s = sheet({ title: p.name, body: `<form class="f">${fl('الكمية المعدودة', `<input name="counted" type="number" inputmode="numeric" min="0" value="${c.blind ? '' : p.stock ?? 0}">`, c.blind ? '' : 'في النظام: ' + int(p.stock))}
        ${opening && sees ? fl('التكلفة للقطعة', `<input name="unit_cost" type="number" inputmode="decimal" step="0.001" min="0" value="${p.cost ?? ''}">`) : ''}</form>`, foot: '<button class="btn full" data-save>حفظ</button>' });
      const save = () => busy($('[data-save]', s.el), async () => {
        const f = formData($('form', s.el));
        try { c = (await Api.post(`counts/${c.id}/items`, { product_id: p.id, counted: parseInt(f.counted, 10) || 0, ...(f.unit_cost !== undefined && f.unit_cost !== '' ? { unit_cost: f.unit_cost } : {}) })).count; s.close(); renderLines(); } catch (e) { fail(e); }
      });
      $('form', s.el).onsubmit = e => { e.preventDefault(); save(); };
      $('[data-save]', s.el).onclick = save;
    } });
    $('[data-cancel]', v).onclick = async () => {
      if (!await confirmBox('إلغاء الجرد؟ لن تتغير أي كمية.', 'إلغاء الجرد', true)) return;
      try { await Api.post(`counts/${c.id}/cancel`); toast('تم الإلغاء', 'ok'); go('counts'); } catch (e) { fail(e); }
    };
    $('[data-apply]', v)?.addEventListener('click', () => {
      const s = sheet({ title: 'اعتماد الجرد', body: `<form class="f">
          <p>سيتم ضبط كمية <b>${int(c.items)}</b> منتج على المعدود، وتسجيل الفروقات في حركة المخزون.</p>
          ${tgl('backup', 'نسخة احتياطية قبل الاعتماد', 'يُنصح بها — للرجوع إذا حصل خطأ.', true)}
          ${c.kind === 'full' ? tgl('zero_missing', 'تصفير المنتجات غير المعدودة', 'كل منتج له كمية في النظام ولم يُعد يصبح صفراً.', false) : ''}
        </form>`, foot: '<button class="btn g full" data-ok>✓ اعتماد</button>' });
      $('[data-ok]', s.el).onclick = () => busy($('[data-ok]', s.el), async () => {
        const f = formData($('form', s.el));
        const send = async (force) => Api.post(`counts/${c.id}/apply`, { ...f, force });
        try {
          const r = await send(false); s.close(); toast(r.message, 'ok'); route();
        } catch (e) {
          if (e.fields?.backup && await confirmBox(esc(e.message) + '<br>تعتمد بدون نسخة احتياطية؟', 'اعتماد بدون نسخة', true)) {
            try { const r = await Api.post(`counts/${c.id}/apply`, { ...f, backup: false }); s.close(); toast(r.message, 'ok'); route(); } catch (e2) { fail(e2); }
          } else fail(e);
        }
      });
    });
  }

  // ===== حركة المخزون =====
  async function Movements(v, _, __, alive) {
    setTitle('حركة المخزون');
    v.innerHTML = `<div class="row" style="margin-bottom:10px"><label class="fl" style="flex:1"><span>من</span><input type="date" data-from></label><label class="fl" style="flex:1"><span>إلى</span><input type="date" data-to></label></div>
      <div class="chips" data-types></div><div data-list>${skeleton(6)}</div>`;
    let type = '', page = 1;
    const list = $('[data-list]', v);
    async function load(more) {
      if (!more) page = 1;
      const d = await Api.get('movements?' + qs({ type, page, from: $('[data-from]', v).value, to: $('[data-to]', v).value }));
      if (!alive()) return;
      if (!$('[data-types]', v).children.length) {
        $('[data-types]', v).innerHTML = `<button class="chip on" data-t="">الكل</button>` + d.types.map(t => `<button class="chip" data-t="${t.id}">${t.label}</button>`).join('');
        $$('[data-t]', v).forEach(c => c.onclick = () => { $$('[data-t]', v).forEach(x => x.classList.toggle('on', x === c)); type = c.dataset.t; load().catch(fail); });
      }
      const html = d.movements.map(moveRow).join('');
      if (!more) list.innerHTML = d.movements.length ? `<div class="muted small" style="margin:0 4px 8px">${int(d.total)} حركة</div><div class="list">${html}</div>` : emptyState('لا توجد حركات.', I.move);
      else $('.list', list).insertAdjacentHTML('beforeend', html);
      $('.more', list)?.remove();
      if (d.page < d.pages) { list.insertAdjacentHTML('beforeend', '<button class="btn o more">تحميل المزيد</button>'); $('.more', list).onclick = e => busy(e.target, () => { page++; return load(true); }); }
    }
    $('[data-from]', v).onchange = $('[data-to]', v).onchange = () => load().catch(fail);
    await load();
  }

  // ===== ملصقات الباركود =====
  async function Labels(v) {
    setTitle('ملصقات الباركود');
    const items = S.labelItems || []; S.labelItems = null;
    const opts = { price: true, name: true, store: false, mode: 'thermal' };
    v.innerHTML = `<div class="card f">
        <div class="row"><button class="btn o sm" data-add>${I.plus} أضف منتجاً</button><button class="btn o sm" data-scan>${I.scan} مسح</button></div>
        <div data-items></div></div>
      <div class="card f"><h3>الإعدادات</h3>
        ${tgl('price', 'إظهار السعر', '', true)}${tgl('name', 'إظهار اسم المنتج', '', true)}${tgl('store', 'إظهار اسم المتجر', '', false)}
        ${fl('الطابعة', '<select data-mode><option value="thermal">طابعة ملصقات (50×30 ملم)</option><option value="a4">ورق A4 عادي</option></select>')}</div>
      <div class="card"><h3>معاينة</h3><div class="labels-prev" data-prev></div></div>
      <div class="actbar"><button class="btn" data-print>${I.print} طباعة الملصقات</button></div>`;
    const render = () => {
      $('[data-items]', v).innerHTML = items.length ? `<div class="list">${items.map((i, n) => `<div class="li"><span class="tx"><b>${esc(i.name)}</b></span><span class="stepper"><button data-dec="${n}">−</button><input type="number" min="1" value="${i.qty}" data-q="${n}"><button data-inc="${n}">+</button></span><button class="ib" data-rm="${n}" style="width:36px;height:36px">${I.x}</button></div>`).join('')}</div>` : emptyState('أضف المنتجات التي تريد طباعة ملصقات لها.', I.tag);
      $$('[data-inc]', v).forEach(b => b.onclick = () => { items[+b.dataset.inc].qty++; render(); });
      $$('[data-dec]', v).forEach(b => b.onclick = () => { const i = items[+b.dataset.dec]; i.qty = Math.max(1, i.qty - 1); render(); });
      $$('[data-q]', v).forEach(inp => inp.onchange = () => { items[+inp.dataset.q].qty = Math.max(1, parseInt(inp.value, 10) || 1); render(); });
      $$('[data-rm]', v).forEach(b => b.onclick = () => { items.splice(+b.dataset.rm, 1); render(); });
      $('[data-prev]', v).innerHTML = items.slice(0, 6).map(i => label({ name: i.name, barcode: i.barcode || '2000000000008', price: i.price, compare_at_price: i.compare_at_price }, S.boot.store.name)).join('') || '<p class="muted small">—</p>';
    };
    const label = (l, store) => `<div class="lbl">${opts.name ? `<div class="ln">${esc(l.name)}</div>` : ''}${PosBarcode.svg(l.barcode)}<div class="lc">${esc(l.barcode)}</div>${opts.price ? `<div class="lp">${money(l.price)} د.ك${l.compare_at_price ? `<s>${money(l.compare_at_price)}</s>` : ''}</div>` : ''}${opts.store ? `<div class="ls">${esc(store)}</div>` : ''}</div>`;
    const add = p => { const ex = items.find(i => i.id === p.id); ex ? ex.qty++ : items.push({ id: p.id, name: p.name || p.name_ar, qty: 1, price: p.price ?? p.selling_price, barcode: p.barcode, compare_at_price: p.compare_at_price }); render(); return p.name || p.name_ar; };
    S.onScan = { fn: async c => { const p = await lookup(c); if (!p) throw new Error('المنتج غير موجود'); return add(p); }, continuous: true };
    $('[data-add]', v).onclick = () => pickProduct({ title: 'أضف منتجاً', allowNew: false, onPick: add });
    $('[data-scan]', v).onclick = () => scan({ title: 'مسح للملصقات', continuous: true, onCode: S.onScan.fn });
    $$('.tgl input', v).forEach(i => i.onchange = () => { opts[i.name] = i.checked; render(); });
    $('[data-mode]', v).onchange = e => { opts.mode = e.target.value; };
    $('[data-print]', v).onclick = e => busy(e.target, async () => {
      if (!items.length) return toast('أضف منتجاً أولاً', 'err');
      const r = await Api.post('labels', { items: items.map(i => ({ id: i.id, qty: i.qty })) });
      let area = $('#printArea');
      if (!area) { area = document.createElement('div'); area.id = 'printArea'; document.body.appendChild(area); }
      area.className = 'pz' + (opts.mode === 'a4' ? ' a4' : '');
      area.innerHTML = r.labels.flatMap(l => Array(l.qty).fill(label(l, r.store))).join('');
      let pg = $('#pageStyle');
      if (!pg) { pg = document.createElement('style'); pg.id = 'pageStyle'; document.head.appendChild(pg); }
      pg.textContent = opts.mode === 'a4' ? '@media print { @page { size: A4; margin: 8mm; } }' : '@media print { @page { size: 50mm 30mm; margin: 0; } }';
      // تحديث الباركود المولّد للمنتجات التي لم يكن لها باركود
      r.labels.forEach(l => { const i = items.find(x => x.id === l.id); if (i) i.barcode = l.barcode; });
      render();
      setTimeout(() => window.print(), 100);
    }).catch(fail);
    render();
  }

  function Soon(v) {
    const n = NAV.find(x => x.id === (current() || 'home'));
    setTitle(n ? n.label : 'قريباً');
    v.innerHTML = `<div class="card" style="text-align:center;padding:30px 16px">${n ? n.ic : ''}<h3 style="justify-content:center;margin-top:8px">${esc(n ? n.label : '')} — ${esc(n?.soon || 'قريباً')}</h3>
      <p class="muted">هذه الشاشة ضمن المراحل القادمة من نقطة البيع. المرحلة الحالية: المخزون والتكلفة والمشتريات والموردين والجرد.</p></div>`;
  }

  // ===== واجهة للملفات الإضافية (pos-money.js, pos-sell.js, pos-more.js) =====
  window.POS = {
    $, $$, esc, money, kwd, int, signed, debounce, today, dt, dOnly, icon, I, Api, qs, S, toast, fail, sheet, confirmBox, fieldErrors, busy, tgl, fl, formData,
    emptyState, skeleton, NAV, go, route, current, setTitle, topBtn, scan, lookup, productRow, moveRow, pickProduct, productForm, openProduct, stockForm, roleName, buildNav, qtyPill, start,
    view(name, fn, o = {}) { VIEWS[name] = fn; if (o.detail) DETAIL.push(name); if (o.top) TOP[name] = o.top; if (o.full) FULL.add(name); },
    nav(items, after) {
      for (const n of items) {
        const i = after ? NAV.findIndex(x => x.id === after) : -1;
        i >= 0 ? NAV.splice(i + 1, 0, n) : NAV.push(n);
        after = n.id;
      }
    },
    hooks: { home: [], init: [], sale: [] },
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
