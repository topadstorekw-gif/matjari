// لوحة التحكم: الصفحة الرئيسية بشكل «المربعات» — المحل (نقطة البيع) والمتجر الأونلاين بأيقونات ملوّنة
// يُختار الشكل من إعدادات نقطة البيع (home_layout = list | tiles)، والبيانات من نفس admin/overview
(function () {
  const $ = id => document.getElementById(id);
  const home = $('home'), box = $('homeTiles');
  if (!home || !box) return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const num = v => Number(v || 0).toLocaleString('en', { minimumFractionDigits: 3, maximumFractionDigits: 3 });
  const svg = p => `<svg viewBox="0 0 24 24">${p}</svg>`;
  const IC = {
    pos: '<rect x="2" y="4" width="20" height="13" rx="2"/><path d="M8 21h8M12 17v4"/>',
    cash: '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/>',
    bag: '<path d="M6 3h12l2 4v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7z"/><path d="M4 7h16M9 11a3 3 0 0 0 6 0"/>',
    avg: '<path d="M3 3v18h18"/><path d="m7 15 4-4 3 3 5-6"/>',
    userPlus: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.5-4 3-6 6.5-6s6 2 6.5 6M19 8v6M16 11h6"/>',
    receipt: '<path d="M5 3h14v18l-3-2-2 2-2-2-2 2-2-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
    user: '<circle cx="12" cy="8" r="4"/><path d="M4 21c.6-4.4 3.8-7 8-7s7.4 2.6 8 7"/>',
    wallet: '<path d="M4 6h14a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4z"/><path d="M4 6V5a2 2 0 0 1 2-2h10M16 13h.01"/>',
    phone: '<rect x="6" y="2.5" width="12" height="19" rx="2.5"/><path d="M10.5 18.5h3"/>',
    cart: '<circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/><path d="M2 3h3l2.6 12.4a1 1 0 0 0 1 .8h9.7a1 1 0 0 0 1-.8L21 7H6"/>',
    truck: '<path d="M2 7h12v9H2zM14 10h4l3 3v3h-7z"/><circle cx="6.5" cy="17.5" r="1.8"/><circle cx="17.5" cy="17.5" r="1.8"/>',
    shield: '<path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6z"/><path d="m9 12 2 2 4-4"/>',
    move: '<path d="M7 4v16M7 4 4 7M7 4l3 3M17 20V4M17 20l-3-3M17 20l3-3"/>',
    tag: '<path d="M3 12V5h7l11 11-7 7z"/><circle cx="7.5" cy="9.5" r="1.3"/>',
    gear: '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.2 4.2l2.1 2.1M17.7 17.7l2.1 2.1M2 12h3M19 12h3M4.2 19.8l2.1-2.1M17.7 6.3l2.1-2.1"/>',
    chart: '<path d="M3 21h18"/><rect x="5" y="11" width="3" height="7" rx="1"/><rect x="10.5" y="6" width="3" height="12" rx="1"/><rect x="16" y="13" width="3" height="5" rx="1"/>',
    ret: '<path d="M9 14 4 9l5-5"/><path d="M4 9h11a5 5 0 0 1 0 10h-3"/>',
    box: '<path d="m12 3 8 4.5v9L12 21l-8-4.5v-9z"/><path d="m4 7.5 8 4.5 8-4.5M12 12v9"/>',
    cats: '<rect x="4" y="4" width="7" height="7" rx="1.5"/><rect x="13" y="4" width="7" height="7" rx="1.5"/><rect x="4" y="13" width="7" height="7" rx="1.5"/><rect x="13" y="13" width="7" height="7" rx="1.5"/>',
    image: '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 17-5-5-9 8"/>',
    users: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.5-4 3-6 6.5-6s6 2 6.5 6M16 4.5a3.5 3.5 0 0 1 0 7M18 14c2 .6 3.3 2.4 3.5 6"/>',
    star: '<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/>',
    q: '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6V14"/><path d="M12 17.5h.01"/>',
    store: '<rect x="3" y="3" width="18" height="5" rx="1.2"/><rect x="3" y="10" width="18" height="4" rx="1.2"/><rect x="3" y="16" width="18" height="5" rx="1.2"/>',
    coupon: '<path d="M3 9a3 3 0 0 0 0 6v4h18v-4a3 3 0 0 0 0-6V5H3z"/><path d="M14 5v14" stroke-dasharray="2 2"/>',
    slider: '<rect x="3" y="5" width="18" height="12" rx="2"/><path d="M8 21h8M12 17v4"/>',
    link: '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
    pulse: '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
    app: '<rect x="6" y="2.5" width="12" height="19" rx="2.5"/><path d="M9.5 9h5M9.5 12.5h5M9.5 16h3"/>',
    card: '<rect x="2.5" y="5" width="19" height="14" rx="2"/><path d="M2.5 10h19"/>',
    page: '<path d="M6 3h9l4 4v14H6z"/><path d="M14 3v5h5M9 13h7M9 17h5"/>',
    seo: '<circle cx="10.5" cy="10.5" r="6.5"/><path d="m20 20-4.8-4.8M8 11l1.8 1.8L13 9"/>',
    bell: '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 8 3 8H3s3-1 3-8"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
    db: '<path d="M4 7c0-1.7 3.6-3 8-3s8 1.3 8 3-3.6 3-8 3-8-1.3-8-3Z"/><path d="M4 7v5c0 1.7 3.6 3 8 3s8-1.3 8-3V7"/><path d="M4 12v5c0 1.7 3.6 3 8 3s8-1.3 8-3v-5"/>',
    hist: '<path d="M12 8v4l3 2"/><path d="M3.5 12a8.5 8.5 0 1 0 2.5-6"/><path d="M3 4v4h4"/>',
    lock: '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
    cal: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
    info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5h.01"/>',
  };
  // pos = صفحة في نقطة البيع، mgr = للمالك والمدير فقط (نفس صلاحيات القائمة)
  const SHOP = [
    { pos: 'sales', t: 'فواتير المحل', c: '#2563eb', i: 'receipt' },
    { pos: 'customers', t: 'عملاء المحل والآجل', c: '#f97316', i: 'user' },
    { pos: 'expenses', t: 'المصاريف', c: '#e11d48', i: 'wallet', mgr: 1 },
    { pos: 'used', t: 'الأجهزة المستعملة', c: '#475569', i: 'phone' },
    { pos: 'purchases', t: 'المشتريات', c: '#7c3aed', i: 'cart', mgr: 1 },
    { pos: 'suppliers', t: 'الموردين', c: '#0891b2', i: 'truck', mgr: 1 },
    { pos: 'serials', t: 'السيريال والضمان', c: '#0f766e', i: 'shield' },
    { pos: 'movements', t: 'حركة المخزون', c: '#ca8a04', i: 'move' },
    { pos: 'labels', t: 'ملصقات الباركود', c: '#0ea5e9', i: 'tag', mgr: 1 },
    { pos: 'reports', t: 'تقارير الشركة', c: '#16a34a', i: 'chart', mgr: 1 },
    { pos: 'settings', t: 'إعدادات نقطة البيع', c: '#64748b', i: 'gear', mgr: 1 },
  ];
  // v = صفحة اللوحة (data-v)، go = قسم داخلها، n = عدّاد القائمة الجانبية، lk = صلاحية خاصة
  const STORE = [
    { v: 'orders', t: 'الطلبات', c: '#ea580c', i: 'bag', n: 'newCount' },
    { v: 'returns', t: 'الإرجاع والاستبدال', c: '#dc2626', i: 'ret', n: 'rtPending' },
    { v: 'products', t: 'المنتجات', c: '#0d9488', i: 'box' },
    { v: 'categories', t: 'الأقسام', c: '#65a30d', i: 'cats' },
    { v: 'brands', t: 'العلامات التجارية', c: '#d97706', i: 'tag' },
    { v: 'media', t: 'الوسائط', c: '#6366f1', i: 'image' },
    { v: 'customers', t: 'العملاء', c: '#0284c7', i: 'users', n: 'custNew' },
    { v: 'reviews', t: 'التقييمات', c: '#f59e0b', i: 'star', n: 'rvPending' },
    { v: 'questions', t: 'أسئلة المنتجات', c: '#8b5cf6', i: 'q', n: 'pqPending' },
    { v: 'storefront', t: 'واجهة المتجر', c: '#0f766e', i: 'store' },
  ];
  const MORE = [
    { v: 'coupons', t: 'الكوبونات والعروض', c: '#db2777', i: 'coupon' },
    { v: 'storefront', go: 'slForm', t: 'البنرات والسلايدر', c: '#0369a1', i: 'slider' },
    { v: 'bio', t: 'صفحة Bio', c: '#9333ea', i: 'link' },
    { v: 'tracking', t: 'تتبع النشاط', c: '#059669', i: 'pulse', n: 'trkBadge', lk: 1 },
    { v: 'appmanage', t: 'التطبيق', c: '#4f46e5', i: 'app', lk: 1 },
    { v: 'settings', go: 'shippingCard', t: 'الشحن والدول', c: '#0e7490', i: 'truck' },
    { v: 'payments', t: 'بوابات الدفع', c: '#1d4ed8', i: 'card' },
    { v: 'pages', t: 'الصفحات والفوتر', c: '#475569', i: 'page' },
    { v: 'seo', t: 'SEO ومحركات البحث', c: '#16a34a', i: 'seo' },
    { v: 'notifications', t: 'الإشعارات', c: '#be185d', i: 'bell' },
    { v: 'backups', t: 'النسخ الاحتياطي', c: '#334155', i: 'db', lk: 1 },
    { v: 'changelog', t: 'سجل التحديثات', c: '#1e293b', i: 'hist' },
    { v: 'settings', t: 'الإعدادات', c: '#57534e', i: 'gear' },
  ];
  const RANGES = [['today', 'اليوم'], ['yesterday', 'أمس'], ['7', '7 أيام'], ['30', '30 يوم'], ['month', 'هذا الشهر'], ['custom', 'مخصص']];

  const inner = x => `${x.n ? `<span class="ht-n" data-src="${x.n}" hidden></span>` : ''}${x.lk || x.mgr ? `<span class="ht-lk" title="صلاحية خاصة">${svg(IC.lock)}</span>` : ''}<i style="background:${x.c}">${svg(IC[x.i])}</i><b>${esc(x.t)}</b>`;
  const posTile = x => `<a class="ht-t" href="#pos/${x.pos}"${x.mgr ? ' data-mgr="1"' : ''}>${inner(x)}</a>`;
  const vTile = x => `<button type="button" class="ht-t" data-v="${x.v}"${x.go ? ` data-go="${x.go}"` : ''}>${inner(x)}</button>`;
  const sec = t => `<div class="ht-sec"><h3>${t}</h3><hr></div>`;
  const kpi = (id, label, color, ic, money) => `<div class="ht-kpi"><div class="ht-kh">${label}<i style="background:${color}">${svg(IC[ic])}</i></div>
    <b><span id="htK${id}">—</span>${money ? '<small>د.ك</small>' : ''}</b><div class="ht-d"><em id="htD${id}"></em>عن الفترة السابقة</div><div class="ht-sub" id="htS${id}"></div></div>`;

  let built = false, range = '7', token = 0;
  function build() {
    if (built) return; built = true;
    box.innerHTML = `<div class="ht-hello">
        <div><h2>أهلاً بك، <span id="htName">${esc(window.AdminMe?.name || 'مدير المتجر')}</span></h2><p>ملخص المتجر ونقطة البيع معاً</p></div>
        <div class="ht-range" id="htRange">${RANGES.map(([k, l]) => `<button type="button" data-r="${k}"${k === range ? ' class="on"' : ''}>${k === 'custom' ? svg(IC.cal) : ''}${l}</button>`).join('')}</div>
      </div>
      <div class="ht-custom" id="htCustom" hidden><label>من <input type="date" id="htFrom"></label><label>إلى <input type="date" id="htTo"></label><button type="button" class="btn" id="htApply">عرض</button></div>
      <section class="ht-kpis">${kpi(1, 'المبيعات', '#16a34a', 'cash', 1)}${kpi(2, 'الطلبات والفواتير', '#2563eb', 'bag')}${kpi(3, 'متوسط قيمة الطلب', '#7c3aed', 'avg', 1)}${kpi(4, 'العملاء الجدد', '#ea580c', 'userPlus')}</section>
      ${sec('المحل — نقطة البيع')}
      <section class="ht-grid ht-shop"><a class="ht-t ht-big" href="#pos/sell"><i>${svg(IC.pos)}</i><div><b>بيع جديد</b><span>افتح شاشة الكاشير</span></div></a>${SHOP.map(posTile).join('')}</section>
      ${sec('المتجر الأونلاين')}
      <section class="ht-grid">${STORE.map(vTile).join('')}</section>
      ${sec('التسويق والإعدادات')}
      <section class="ht-grid">${MORE.map(vTile).join('')}</section>
      <p class="ht-hint">${svg(IC.info)}المربعات اللي عليها قفل صلاحيتها خاصة، والموظف ما يشوف إلا المسموح له. الأرقام الحمراء = جديد يحتاج متابعة.</p>`;
    $('htRange').addEventListener('click', e => {
      const b = e.target.closest('[data-r]');
      if (!b) return;
      range = b.dataset.r;
      $('htRange').querySelectorAll('button').forEach(x => x.classList.toggle('on', x === b));
      $('htCustom').hidden = range !== 'custom';
      if (range === 'custom') {
        if (!$('htTo').value) { $('htTo').value = day(0); $('htFrom').value = day(6); }
        return;
      }
      load();
    });
    $('htApply').addEventListener('click', () => { if ($('htFrom').value && $('htTo').value) load(); });
    // العدّادات الحمراء: نفس أرقام القائمة الجانبية
    box.querySelectorAll('.ht-n[data-src]').forEach(n => {
      const src = $(n.dataset.src);
      if (!src) return;
      const copy = () => { const t = src.textContent.trim(); n.textContent = t; n.hidden = src.hidden || !t || t === '0'; };
      copy();
      new MutationObserver(copy).observe(src, { attributes: true, attributeFilter: ['hidden'], childList: true, characterData: true, subtree: true });
    });
    perms();
  }

  // الصلاحيات: مربع صفحة اللوحة يظهر فقط إذا زرّها ظاهر في القائمة الجانبية، ومربعات نقطة البيع الخاصة للمالك والمدير
  function perms() {
    if (!built) return;
    const role = window.AdminMe?.role;
    box.querySelectorAll('.ht-t[data-mgr]').forEach(t => { t.hidden = !['owner', 'manager'].includes(role); });
    box.querySelectorAll('.ht-t[data-v]').forEach(t => {
      const go = t.dataset.go;
      const nav = document.querySelector(`.side .nav[data-v="${t.dataset.v}"]${go ? `[data-go="${go}"]` : ':not([data-go])'}`);
      t.hidden = !nav || nav.hidden;
    });
  }
  document.addEventListener('admin:ready', () => { if (built) { perms(); setTimeout(perms, 300); if (window.AdminMe) $('htName').textContent = AdminMe.name; } });

  // التاريخ بتوقيت الكويت (YYYY-MM-DD) قبل n أيام
  const day = n => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kuwait' }).format(new Date(Date.now() - n * 864e5));
  function query() {
    if (range === '7' || range === '30') return 'days=' + range;
    let f, t;
    if (range === 'today') f = t = day(0);
    else if (range === 'yesterday') f = t = day(1);
    else if (range === 'month') { t = day(0); f = t.slice(0, 8) + '01'; }
    else { f = $('htFrom').value; t = $('htTo').value; }
    return `from=${f}&to=${t}`;
  }

  function delta(el, v) {
    if (v === null || v === undefined) { el.textContent = '—'; el.className = ''; return; }
    el.textContent = (v >= 0 ? '▲ ' : '▼ ') + Math.abs(v) + '%';
    el.className = v < 0 ? 'dn' : 'up';
  }
  function draw(r) {
    const sp = r.split || { online: 0, pos: 0, online_count: 0, pos_count: 0 };
    $('htK1').textContent = num(r.sales); delta($('htD1'), r.sales_change);
    $('htS1').innerHTML = `<span>🛒 المتجر ${num(sp.online)}</span><span>🏪 المحل ${num(sp.pos)}</span>`;
    $('htK2').textContent = r.orders; delta($('htD2'), r.orders_change);
    $('htS2').innerHTML = `<span>🛒 طلبات ${sp.online_count}</span><span>🏪 فواتير ${sp.pos_count}</span>`;
    $('htK3').textContent = num(r.avg); delta($('htD3'), r.avg_change);
    $('htS3').innerHTML = `<span>🛒 ${num(sp.online_count ? sp.online / sp.online_count : 0)}</span><span>🏪 ${num(sp.pos_count ? sp.pos / sp.pos_count : 0)}</span>`;
    const pc = r.pos_customers || 0, total = r.customers + pc, prev = (r.customers_prev || 0) + (r.pos_customers_prev || 0);
    $('htK4').textContent = total; delta($('htD4'), prev > 0 ? Math.round((total / prev - 1) * 100) : null);
    $('htS4').innerHTML = `<span>🛒 حسابات ${r.customers}</span><span>🏪 المحل ${pc}</span>`;
    document.dispatchEvent(new CustomEvent('orders:newcount', { detail: r.new_orders }));
  }

  function set(on) {
    home.classList.toggle('ht-on', !!on);
    box.hidden = !on;
    if (on) build();
    try { localStorage.setItem('dash-home-layout', on ? 'tiles' : 'list'); } catch (e) { /* */ }
  }
  async function load() {
    build(); perms();
    const my = ++token;
    try {
      const r = await Api.get('admin/overview?' + query());
      if (my !== token) return;
      // تغيّر الشكل من إعدادات نقطة البيع على جهاز آخر
      if (r.layout !== 'tiles') { set(false); window.HomeList?.(); return; }
      draw(r);
    } catch (e) { /* يبقى آخر عرض */ }
  }
  window.HomeTiles = { on: () => home.classList.contains('ht-on'), set, load };
  try { if (localStorage.getItem('dash-home-layout') === 'tiles') set(true); } catch (e) { /* */ }
})();
