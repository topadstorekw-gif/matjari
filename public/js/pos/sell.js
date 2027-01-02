// نقطة البيع داخل لوحة التحكم — شاشة البيع (ملء الشاشة): العميل، المنتجات، الدفع كاش/كي نت/مقسّم/آجل،
// طريقة الاستلام: في المحل الآن / استلام لاحقاً (دفع جزئي) / توصيل مع مندوب / عرض سعر، الإيصال وواتساب، المعلّقة، قفل PIN
// الواجهات: systempos/sell/*, sales, sales/hold, sales/held, customers/lookup, pin/*
(function () {
  'use strict';
  const P = window.POS;
  const { $, $$, esc, money, int, icon, I, Api, qs, S, toast, fail, sheet, confirmBox, fieldErrors, busy, tgl, fl, CC, ccOptions, splitPhone, phoneField, phoneValue, emptyState, skeleton, go, setTitle, topBtn, debounce } = P;
  const X = {
    hold: icon('<rect x="6" y="5" width="4" height="14" rx="1"/><rect x="14" y="5" width="4" height="14" rx="1"/>'),
    undo: icon('<path d="M9 14 4 9l5-5"/><path d="M4 9h11a5 5 0 0 1 0 10h-3"/>'),
    trash: icon('<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>'),
    user: icon('<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>'),
    tagp: icon('<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.5"/>'),
    lock: icon('<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>'),
    list: icon('<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>'),
    big: icon('<path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/>'),
    wa: icon('<path d="M3 21l1.6-4.6A8.5 8.5 0 1 1 8 19.6z"/>'),
    pct: icon('<path d="M19 5 5 19"/><circle cx="7" cy="7" r="2.5"/><circle cx="17" cy="17" r="2.5"/>'),
    check: icon('<path d="m5 12 5 5L20 7"/>'),
  };
  const BASE = '/api/admin/systempos/';
  const r3 = n => Math.round((Number(n) || 0) * 1000) / 1000;
  const store = (k, v) => { try { v === undefined ? localStorage.removeItem(k) : localStorage.setItem(k, JSON.stringify(v)); } catch (e) {} };
  const load = (k, d) => { try { const v = localStorage.getItem(k); return v ? JSON.parse(v) : d; } catch (e) { return d; } };
  const uid = () => Date.now().toString(36) + Math.random().toString(36).slice(2, 8);
  const custCard = (c, hint) => c
    ? `<span class="cu-av">${esc((c.name || 'ع').trim().charAt(0))}</span><span class="cu-tx"><b>${esc(c.name || 'عميل')}</b><small dir="ltr">+${esc(c.phone)}</small>${c.address ? `<small class="cu-ad">📍 ${esc(c.address)}</small>` : ''}</span>${c.due > 0 ? `<span class="badge r">عليه ${money(c.due)}</span>` : ''}<span class="cu-go">تغيير</span>`
    : `<span class="cu-av">${X.user}</span><span class="cu-tx"><b>إضافة عميل</b><small>${hint}</small></span><span class="cu-go">＋ اختيار</span>`;
  const img = p => p && p.image ? `<img src="/${esc(p.image)}" alt="" loading="lazy">` : `<span class="ph">${esc((p?.name || '؟').trim().charAt(0))}</span>`;

  // ===== حالة شاشة البيع: عدة فواتير مفتوحة (188) محفوظة على الجهاز =====
  const T = {
    tabs: load('pos-tabs', []),
    active: load('pos-tab', 0),
    boot: null,
    undo: [],
    pendingQty: null,
    prefs: load('pos-prefs', { method: 'cash', print: true, wa: false, big: null, lang: 'ar' }),
  };
  const newTab = () => ({ id: uid(), ref: uid(), lines: [], customer: null, discount: 0, discount_reason: '', note: '', held_id: null, label: '' });
  if (!T.tabs.length) T.tabs = [newTab()];
  if (T.active >= T.tabs.length) T.active = 0;
  const tab = () => T.tabs[T.active];
  const save = () => { store('pos-tabs', T.tabs); store('pos-tab', T.active); };
  const savePrefs = () => store('pos-prefs', T.prefs);
  const snapshot = () => { T.undo.push(JSON.stringify(tab())); if (T.undo.length > 30) T.undo.shift(); };

  function roundTotal(v) {
    const r = T.boot?.settings?.rounding || {};
    const step = parseFloat(r.step);
    if (!step || r.step === 'none') return r3(v);
    const n = v / step;
    return r3((r.mode === 'down' ? Math.floor(n + 1e-9) : Math.round(n)) * step);
  }
  function totals(t = tab()) {
    let sub = 0, count = 0, lineDisc = 0, list = 0;
    for (const l of t.lines) {
      const unit = l.unit != null && l.unit !== '' ? Number(l.unit) : l.price;
      sub += unit * l.qty - (Number(l.discount) || 0);
      list += l.price * l.qty;
      lineDisc += (Number(l.discount) || 0);
      count += l.qty;
    }
    sub = r3(sub);
    const disc = Math.min(sub, r3(t.discount));
    const before = r3(sub - disc);
    const total = roundTotal(before);
    return { sub, disc, total, rounding: r3(total - before), count, saved: r3(list - total > 0 ? list - before : 0) };
  }
  const payload = (t = tab()) => ({
    items: t.lines.map(l => ({ variant_id: l.variant_id, qty: l.qty, price: l.unit != null && l.unit !== '' ? Number(l.unit) : undefined, discount: Number(l.discount) || 0, note: l.note || undefined, serials: l.serials?.length ? l.serials : undefined })),
    discount: t.discount || 0, discount_reason: t.discount_reason || undefined, note: t.note || undefined,
    customer: t.customer ? { phone: t.customer.phone, name: t.customer.name, address: t.customer.address || undefined } : undefined, held_id: t.held_id || undefined,
  });

  function addProduct(p, qty, serial, fromScan) {
    qty = qty || T.pendingQty || 1;
    T.pendingQty = null;
    if (p.is_external && p.stock <= 0) { toast(`غير متوفر للبيع: ${p.name}`, 'err'); return; }   // منتج خارجي متوقف
    const t = tab();
    snapshot();
    const ex = t.lines.find(l => l.variant_id === p.variant_id && !l.note && (l.unit == null || l.unit === ''));
    const have = (ex ? ex.qty : 0) + qty;
    if (!p.is_external && !p.is_service && p.stock < have) toast(`الكمية في المخزون ${int(p.stock)} فقط: ${p.name}`, 'err');
    if (ex && serial && (ex.serials || []).includes(serial)) { toast('هذا الرقم التسلسلي في الفاتورة: ' + serial, 'err'); return; }
    if (ex) { ex.qty += qty; ex.stock = p.stock; t.lines.splice(t.lines.indexOf(ex), 1); t.lines.unshift(ex); }
    else t.lines.unshift({ key: uid(), variant_id: p.variant_id, product_id: p.product_id, name: p.name, variant: p.variant, price: p.price, unit: null, qty, discount: 0, note: '', image: p.image, stock: p.stock, is_service: p.is_service, is_external: !!p.is_external, min_price: p.min_price ?? null, barcode: p.barcode,
      track_serial: !!p.track_serial, warranty_months: p.warranty_months || null, serials: [] });
    // جهاز مستعمل: أول سيريال متاح غير موجود في الفاتورة يُضاف تلقائياً
    if (!serial && p.used?.serials?.length && qty === 1) { const l0 = ex || t.lines[0]; serial = p.used.serials.find(x => !(l0.serials || []).includes(x)) || null; }
    // الرقم التسلسلي الممسوح يُضاف للسطر (20)
    if (serial) { const l = ex || t.lines[0]; l.serials = [...(l.serials || []), serial]; }
    save();
    renderCart(true);
    if (serial || fromScan) beep();   // صوت المسح فقط، لا صوت عند الضغط على منتج
  }
  let actx;
  function beep() { try { actx = actx || new AudioContext(); const o = actx.createOscillator(), g = actx.createGain(); o.frequency.value = 1200; g.gain.value = .05; o.connect(g).connect(actx.destination); o.start(); o.stop(actx.currentTime + .06); } catch (e) {} }

  async function addByCode(code) {
    code = String(code).trim();
    let qty = null;
    const m = code.match(/^(\d{1,4})\*(.+)$/);
    if (m) { qty = +m[1]; code = m[2]; }
    const r = await Api.get('sell/lookup?' + qs({ code }));
    if (!r.product) { toast('لا يوجد منتج بهذا الباركود: ' + code, 'err'); return null; }
    const sn = r.product.serial;
    addProduct(r.product, sn ? 1 : qty, sn ? sn.serial : null, true);
    return null;
  }

  // ===== منتج بخيارات: بطاقة واحدة، والكاشير يحدد اللون أو السعة عند البيع =====
  const hex = c => /^#[0-9a-f]{3,8}$/i.test(c || '') ? c : '#888';
  function optDots(p) {
    const c = p.options.groups.find(g => g.type === 'c');
    return `<span class="vo-d">${c ? c.vals.slice(0, 4).map(x => `<i style="background:${hex(x.c)}"></i>`).join('') + (c.vals.length > 4 ? `<em dir="ltr">+${c.vals.length - 4}</em>` : '') : `<em>${int(p.options.variants.length)} خيارات</em>`}</span>`;
  }
  function pickOption(p, add, closed) {
    const { groups, variants } = p.options, last = groups.length - 1;
    const sel = groups.map(g => g.vals.length === 1 && groups.length > 1 ? g.vals[0].id : null);   // نوع فيه قيمة وحدة محدد من نفسه
    const can = v => v.is_service || v.stock > 0, keys = v => v.key.split('-');
    const fits = (gi, id) => variants.filter(v => { const k = keys(v); return k[gi] === id && k.every((x, j) => j === gi || !sel[j] || sel[j] === x); });
    document.activeElement?.blur?.();   // قارئ الباركود يكمل شغله والنافذة مفتوحة، وإدخاله لا يضغط بطاقة المنتج مرة ثانية
    // متوفر لكن ليس مع باقي الاختيارات: الضغط يختاره ويلغي ما يخالفه (ليس «نفد»)
    const other = (gi, id) => variants.some(v => keys(v)[gi] === id && can(v));
    const s = sheet({ title: groups.length > 1 ? 'اختر الخيارات' : 'اختر ' + groups[0].name, onClose: () => { window.removeEventListener('hashchange', s.close); closed && closed(); } });
    window.addEventListener('hashchange', s.close);   // الرجوع لصفحة ثانية في اللوحة يسكّر النافذة
    s.el.classList.add('vo-s');
    const draw = () => {
      const top = s.body.scrollTop;
      s.body.innerHTML = `<div class="vo-h"><span class="vo-i">${img(p)}</span><span><b>${esc(p.name)}</b><small>${groups.length > 1 ? 'آخر اختيار يضيفه للفاتورة' : 'اضغط الخيار ويدخل الفاتورة'}</small></span></div>
        ${groups.map((g, gi) => `<div class="vo-g">${groups.length > 1 ? `<h4>${esc(g.name)}</h4>` : ''}<div class="vo-w">${g.vals.map(x => {
          const f = fits(gi, x.id), ok = f.filter(can), n = f.reduce((a, v) => a + Math.max(0, v.stock), 0), low = ok.length && !p.is_external && !p.is_service && n <= Math.max(...f.map(v => v.low_stock || 0));
          const pr = (ok.length ? ok : f).map(v => v.price);
          return `<button type="button" class="vo-c ${ok.length ? '' : 'no'}" data-g="${gi}" data-o="${esc(x.id)}" aria-pressed="${sel[gi] === x.id}">
            ${x.image ? `<span class="vo-t"><img src="/${esc(x.image)}" alt="" loading="lazy"></span>` : g.type === 'c' ? `<i style="background:${hex(x.c)}"></i>` : ''}
            <span><b><bdi>${esc(x.t)}</bdi></b><small class="${low ? 'low' : ''}">${!ok.length ? (other(gi, x.id) ? 'غير متوفر مع اختيارك' : p.is_external ? 'غير متوفر' : 'نفد') : p.is_service ? 'خدمة' : p.is_external ? 'متوفر' : 'المتوفر ' + int(n)}${p.from && gi === last && pr.length && (ok.length || !other(gi, x.id)) ? ` · ${money(Math.min(...pr))}` : ''}</small></span></button>`;
        }).join('')}</div></div>`).join('')}`;
      s.body.scrollTop = top;
      $$('[data-o]', s.body).forEach(b => b.onclick = () => {
        const gi = +b.dataset.g, id = b.dataset.o;
        if (sel[gi] === id) { if (groups[gi].vals.length > 1) { sel[gi] = null; draw(); } return; }   // ضغطة ثانية تلغي الاختيار
        if (!other(gi, id)) { toast((p.is_external ? 'غير متوفر للبيع: ' : 'نفدت الكمية: ') + groups[gi].vals.find(x => x.id === id).t, 'err'); return; }
        if (!fits(gi, id).some(can)) groups.forEach((g, j) => { if (g.vals.length > 1) sel[j] = null; });
        sel[gi] = id;
        if (sel.some(x => !x)) return draw();
        const v = variants.find(x => x.key === sel.join('-'));
        s.close();
        v && add(v);
      });
    };
    draw();
  }

  // ===== الشاشة =====
  let root = null;
  async function Sell(v, _, __, alive) {
    setTitle('البيع');
    root = v;
    v.innerHTML = `<div class="sell">
      <section class="sell-l">
        <div class="sell-search"><span class="sico">${I.search}</span><input type="search" placeholder="ابحث بالاسم أو امسح الباركود… (3* = كمية 3)" autocomplete="off" enterkeyhint="search" data-q>
          <button class="ib" data-scan aria-label="مسح بالكاميرا">${I.scan}</button></div>
        <div class="sell-filters"><div class="chips sell-cats" data-cats></div><select class="sell-brand" data-brand aria-label="العلامة التجارية" hidden></select></div>
        <div class="pgrid" data-grid>${'<div class="pcard skel"></div>'.repeat(8)}</div>
      </section>
      <aside class="sell-r">
        <div class="itabs" data-tabs></div>
        <button class="cust" data-cust></button>
        <div class="lines" data-lines></div>
        <div class="sell-tot" data-tot></div>
        <div class="sell-acts">
          <button class="btn g pay" data-pay>دفع</button>
          <div class="sell-tools">
            <button class="btn o" data-undo>${X.undo}<span>تراجع</span></button>
            <button class="btn o" data-disc>${X.pct}<span>خصم على الفاتورة</span></button>
            <button class="btn o" data-hold>${X.hold}<span>تعليق</span></button>
            <button class="btn o" data-held>${X.list}<span>المعلّقة</span><span class="badge r" data-heldn hidden></span></button>
            <button class="btn o" data-clear>${X.trash}<span>مسح الفاتورة</span></button>
          </div>
        </div>
      </aside>
      <button class="sell-bar" data-bar></button>
    </div>`;
    const q = $('[data-q]', v), grid = $('[data-grid]', v);
    T.boot = await Api.get('sell/boot');
    if (!alive()) return;
    const big = T.prefs.big ?? T.boot.settings.big_touch;
    document.documentElement.classList.toggle('big-touch', !!big);
    $('[data-heldn]', v).hidden = !T.boot.held; $('[data-heldn]', v).textContent = T.boot.held;
    // العميل لا يبقى محفوظاً: عند كل دخول لشاشة البيع يختاره الكاشير بنفسه (عدا الفواتير المعلّقة المسترجعة)
    T.tabs.forEach(x => { if (!x.held_id) x.customer = null; });
    save();
    // الأقسام
    const cats = T.boot.categories.filter(c => !c.parent_id);
    let cat = '';
    $('[data-cats]', v).innerHTML = `<button class="chip on" data-c="">جميع المنتجات</button>${cats.map(c => `<button class="chip" data-c="${c.id}">${esc(c.name)}</button>`).join('')}`;
    $$('[data-c]', v).forEach(c => c.onclick = () => { $$('[data-c]', v).forEach(x => x.classList.toggle('on', x === c)); cat = c.dataset.c; q.value = ''; search(); });
    // فلتر العلامة التجارية
    let brand = '';
    const bs = $('[data-brand]', v), brands = T.boot.brands || [];
    bs.hidden = !brands.length;
    bs.innerHTML = `<option value="">كل العلامات التجارية</option>${brands.map(b => `<option value="${b.id}">${esc(b.name)}</option>`).join('')}`;
    bs.onchange = () => { brand = bs.value; bs.classList.toggle('on', !!brand); search().catch(fail); };
    let products = [];
    const showImg = T.boot.settings.show_images;
    const cardHtml = p => `<button class="pcard ${!p.is_service && p.stock <= 0 ? 'out' : ''}" ${p.options ? `data-p="${p.product_id}"` : `data-v="${p.variant_id}"`}>
      ${showImg ? `<span class="pimg">${img(p)}</span>` : ''}<b${p.variant ? ' class="pvn"' : ''}>${esc(p.name)}${p.variant ? ` <small>${esc(p.variant)}</small>` : ''}${p.used?.ram ? ` <small dir="ltr">${esc(p.used.ram)}</small>` : ''}</b>${p.options ? optDots(p) : ''}
      <span class="pp"><span>${p.from ? '<small>من</small> ' : ''}${money(p.price)}</span>${p.is_external ? (p.stock > 0 ? '<small>متوفر</small>' : '<small class="neg">غير متوفر</small>') : p.is_service ? '<small>خدمة</small>' : `<small class="${p.stock <= 0 ? 'neg' : p.stock <= p.low_stock ? 'warn-t' : ''}">${int(p.stock)}</small>`}</span></button>`;
    function paint(list, empty) {
      products = list;
      grid.innerHTML = list.length ? list.map(cardHtml).join('') : emptyState(empty);
      bindCards();
    }
    function bindCards() {
      const back = () => { if (root === v && v.isConnected && matchMedia('(min-width: 900px)').matches) q.focus({ preventScroll: true }); };
      $$('[data-v]', grid).forEach(b => b.onclick = () => { const p = products.find(x => x.variant_id == b.dataset.v); p && addProduct(p); back(); });
      $$('[data-p]', grid).forEach(b => b.onclick = () => { const p = products.find(x => x.options && x.product_id == b.dataset.p); p && pickOption(p, addProduct, back); });
    }
    let seq = 0, page = 1, pages = 1, more = null;
    // جميع المنتجات (مع البحث والقسم والعلامة)، والمزيد عند الوصول لآخر القائمة
    async function search(next) {
      const term = q.value.trim().replace(/^\d{1,4}\*/, '');
      const my = ++seq;
      page = next ? page + 1 : 1;
      const r = await Api.get('sell/products?' + qs({ q: term, category: cat, brand, per: 60, page, group: 1 }));
      if (my !== seq || !alive()) return;
      pages = r.pages;
      if (next) { products = products.concat(r.products); grid.insertAdjacentHTML('beforeend', r.products.map(cardHtml).join('')); bindCards(); }
      else paint(r.products, term || cat || brand ? 'لا توجد نتائج.' : 'لا توجد منتجات بعد.');
      if (more) more.disconnect();
      if (page < pages) {
        grid.insertAdjacentHTML('beforeend', '<div class="pmore" data-more></div>');
        const m = $('[data-more]', grid);
        more = new IntersectionObserver(es => { if (es[0].isIntersecting) { more.disconnect(); m.outerHTML = ''; search(true).catch(fail); } }, { root: grid, rootMargin: '300px' });
        more.observe(m);
      }
    }
    const ds = debounce(() => search().catch(fail), 220);
    q.oninput = () => {
      const m = q.value.match(/^(\d{1,4})\*$/);
      if (m) { T.pendingQty = +m[1]; toast('الكمية القادمة: ' + m[1]); q.value = ''; return; }
      ds();
    };
    q.onkeydown = async e => {
      if (e.key !== 'Enter') return;
      e.preventDefault();
      const val = q.value.trim();
      if (!val) return;
      // باركود أو SKU كامل ← إضافة مباشرة، وإلا أول نتيجة
      if (/^(\d{1,4}\*)?[\w\-.]{3,}$/.test(val) && !/\s/.test(val)) {
        const code = val;
        q.value = '';
        const before = tab().lines.length + (tab().lines[0]?.qty || 0);
        try { await addByCode(code); } catch (er) { fail(er); }
        if (tab().lines.length + (tab().lines[0]?.qty || 0) === before) { q.value = code.replace(/^\d{1,4}\*/, ''); search().catch(fail); }
        return;
      }
      if (products.length === 1 || (products[0] && q.value.trim())) {
        const p = products[0], clear = () => { q.value = ''; search().catch(fail); };
        if (!p.options) { addProduct(p); clear(); return; }
        // كتب اسم اللون نفسه («مسكة أسود»)، فالخيار معروف
        const one = p.options.variants.find(x => x.variant_id === p.options.match && (x.is_service || x.stock > 0));
        if (one) { addProduct(one); clear(); } else pickOption(p, x => { addProduct(x); clear(); }, () => q.isConnected && q.focus({ preventScroll: true }));
      }
    };
    $('[data-scan]', v).onclick = () => P.scan({ title: 'مسح للبيع', continuous: true, onCode: c => addByCode(c).then(() => 'أُضيف ✓') });
    S.onScan = { fn: c => addByCode(c), continuous: true };
    // الأزرار
    $('[data-undo]', v).onclick = () => { const s = T.undo.pop(); if (!s) return toast('لا يوجد ما يمكن التراجع عنه'); T.tabs[T.active] = JSON.parse(s); save(); renderCart(); };
    $('[data-clear]', v).onclick = async () => { if (!tab().lines.length || await confirmBox('مسح كل أصناف هذه الفاتورة؟', 'مسح', true)) { snapshot(); Object.assign(tab(), newTab(), { id: tab().id }); save(); renderCart(); } };
    $('[data-disc]', v).onclick = () => discountSheet();
    $('[data-hold]', v).onclick = e => holdSale(e.currentTarget);
    $('[data-held]', v).onclick = () => heldSheet();
    $('[data-cust]', v).onclick = () => customerSheet();
    $('[data-pay]', v).onclick = () => paySheet();
    $('[data-bar]', v).onclick = () => $('.sell', v).classList.toggle('show-cart');
    topBtn(`${X.tagp}<span>سعر</span>`, () => priceCheck());
    if (P.openDisplay) topBtn(P.X8.tv, () => P.openDisplay()).title = 'شاشة العميل (Alt+D)';
    topBtn(`${X.big}`, () => { T.prefs.big = !document.documentElement.classList.contains('big-touch'); savePrefs(); document.documentElement.classList.toggle('big-touch', T.prefs.big); }).title = 'لمس كبير';
    if (T.pin?.required || S.pinUser) topBtn(`${X.lock}<span>${esc(S.pinUser?.name || 'قفل')}</span>`, () => lockNow());
    // اختصارات لوحة المفاتيح
    keys = e => {
      if (!root?.isConnected) { document.removeEventListener('keydown', keys); return; }
      if (document.documentElement.classList.contains('sheet-open')) return;
      if (e.key === 'F2' || (e.key === '/' && document.activeElement !== q)) { e.preventDefault(); q.focus(); q.select(); }
      else if (e.key === 'F4' || (e.key === 'Enter' && e.ctrlKey)) { e.preventDefault(); paySheet(); }
      else if (e.key === 'F8') { e.preventDefault(); holdSale($('[data-hold]', v)); }
      else if (e.key === 'F9') { e.preventDefault(); customerSheet(); }
      else if ((e.ctrlKey || e.metaKey) && e.key === 'z' && document.activeElement !== q) { e.preventDefault(); $('[data-undo]', v).click(); }
    };
    document.addEventListener('keydown', keys);
    renderCart();
    await search();
    if (matchMedia('(min-width: 900px)').matches) q.focus();
  }
  let keys = null;

  function renderCart(bump) {
    if (!root?.isConnected) return;
    const t = tab(), tt = totals(t);
    $('[data-tabs]', root).innerHTML = T.tabs.map((x, i) => {
      const n = x.lines.reduce((a, l) => a + l.qty, 0);
      return `<button class="itab ${i === T.active ? 'on' : ''}" data-i="${i}">${esc(x.label || x.customer?.name || 'فاتورة ' + (i + 1))}${n ? ` <small>${n}</small>` : ''}${x.held_id ? ' ⏸' : ''}</button>`;
    }).join('') + (T.tabs.length < 8 ? '<button class="itab add" data-add title="فاتورة جديدة">+</button>' : '');
    $$('[data-i]', root).forEach(b => b.onclick = () => {
      const i = +b.dataset.i;
      if (i === T.active && T.tabs.length > 1 && !tab().lines.length) { T.tabs.splice(i, 1); T.active = Math.max(0, i - 1); }
      else T.active = i;
      T.undo = []; save(); renderCart();
    });
    $('[data-add]', root)?.addEventListener('click', () => { T.tabs.push(newTab()); T.active = T.tabs.length - 1; T.undo = []; save(); renderCart(); });
    const c = t.customer;
    const cb = $('[data-cust]', root); cb.classList.toggle('has', !!c); cb.innerHTML = custCard(c, 'اختياري — اضغط F9');
    $('[data-lines]', root).innerHTML = t.lines.length ? t.lines.map(l => {
      const unit = l.unit != null && l.unit !== '' ? Number(l.unit) : l.price;
      const lt = r3(unit * l.qty - (Number(l.discount) || 0));
      return `<div class="ln" data-k="${l.key}"><button class="ln-main" data-edit><span class="ln-n"><b>${esc(l.name)}</b>${l.variant ? `<small>${esc(l.variant)}</small>` : ''}${l.note ? `<small class="muted">📝 ${esc(l.note)}</small>` : ''}${l.track_serial || l.serials?.length ? `<small class="${(l.serials || []).length === l.qty ? 'muted' : 'neg'}">🔢 الأرقام التسلسلية ${int((l.serials || []).length)}/${int(l.qty)}</small>` : ''}${l.warranty_months ? `<small class="muted">🛡 ضمان ${int(l.warranty_months)} شهر</small>` : ''}</span>
        <span class="ln-p"><b>${money(lt)}</b><small>${unit !== l.price ? `<s>${money(l.price)}</s> ` : ''}${money(unit)}${l.discount > 0 ? ' − ' + money(l.discount) : ''}</small></span></button>
        <span class="stepper sm"><button data-minus aria-label="نقص">−</button><b>${int(l.qty)}</b><button data-plus aria-label="زيادة">+</button></span></div>`;
    }).join('') : `<div class="empty small">${I.cart}<div>الفاتورة فارغة — امسح باركود أو اختر منتجاً</div></div>`;
    $$('.ln', root).forEach(row => {
      const l = t.lines.find(x => x.key === row.dataset.k);
      $('[data-plus]', row).onclick = () => { snapshot(); l.qty++; if (!l.is_service && !l.is_external && l.stock < l.qty) toast(`المتوفر ${int(l.stock)} فقط`, 'err'); save(); renderCart(); };
      $('[data-minus]', row).onclick = () => { snapshot(); l.qty--; if (l.qty < 1) t.lines.splice(t.lines.indexOf(l), 1); save(); renderCart(); };
      $('[data-edit]', row).onclick = () => lineSheet(l);
    });
    $('[data-tot]', root).innerHTML = `<div class="tot">
      ${tt.disc || tt.sub !== tt.total ? `<div><span>المجموع</span><b>${money(tt.sub)}</b></div>` : ''}
      ${tt.disc ? `<div><span>خصم${t.discount_reason ? ' <small class="muted">(' + esc(t.discount_reason) + ')</small>' : ''}</span><b class="neg">−${money(tt.disc)}</b></div>` : ''}
      ${tt.rounding ? `<div><span>تقريب</span><b>${tt.rounding > 0 ? '+' : ''}${money(tt.rounding)}</b></div>` : ''}
      <div class="big"><span>الإجمالي <small class="muted">${int(tt.count)} قطعة</small></span><b>${money(tt.total)}</b></div></div>`;
    $('[data-pay]', root).innerHTML = `دفع <b>${money(tt.total)}</b>`;
    $('[data-pay]', root).disabled = !t.lines.length;
    $('[data-bar]', root).innerHTML = `<span>${I.cart} <b>${int(tt.count)}</b></span><span>الفاتورة</span><b>${money(tt.total)} د.ك</b>`;
    if (bump) { const b = $('[data-bar]', root); b.classList.remove('bump'); void b.offsetWidth; b.classList.add('bump'); }
    P.display?.({ type: 'cart', lines: t.lines.map(l => { const u = l.unit != null && l.unit !== '' ? Number(l.unit) : l.price; return { name: l.name, variant: l.variant, qty: l.qty, total: r3(u * l.qty - (Number(l.discount) || 0)) }; }),
      total: tt.total, disc: tt.disc, saved: tt.saved, count: tt.count, customer: t.customer?.name || null });
  }

  // ===== تعديل سطر: الكمية، السعر، الخصم، ملاحظة =====
  function lineSheet(l) {
    const s = sheet({ title: l.name + (l.variant ? ' — ' + l.variant : ''), body: `<form class="f">
      <div class="row"><span class="th lg">${img(l)}</span><div class="kv" style="flex:1"><div><span>سعر البيع</span><b>${money(l.price)}</b></div>${l.is_service || l.is_external ? '' : `<div><span>المخزون</span><b>${int(l.stock)}</b></div>`}${l.barcode ? `<div><span>الباركود</span><b dir="ltr">${esc(l.barcode)}</b></div>` : ''}</div></div>
      ${fl('الكمية', `<div class="stepper"><button type="button" data-m>−</button><input name="qty" type="number" min="1" inputmode="numeric" value="${l.qty}"><button type="button" data-p>+</button></div>`)}
      <div class="f2">${fl('سعر القطعة', `<input name="unit" type="number" step="0.001" min="0" inputmode="decimal" value="${l.unit ?? ''}" placeholder="${money(l.price)}">`, 'تغيير السعر يحتاج سبب خصم')}
      ${fl('خصم على السطر (د.ك)', `<input name="discount" type="number" step="0.001" min="0" inputmode="decimal" value="${l.discount || ''}">`)}</div>
      ${l.min_price != null ? `<p class="hint">التكلفة: ${money(l.min_price)} — لا تبع بأقل منها.</p>` : ''}
      ${fl('ملاحظة على الصنف', `<input name="note" maxlength="190" value="${esc(l.note || '')}" placeholder="مثال: لون أزرق، تغليف هدية">`)}
      ${l.track_serial || l.serials?.length ? fl('الأرقام التسلسلية / IMEI' + (l.track_serial ? ' (إلزامي: رقم لكل قطعة)' : ''), `<textarea name="serials" rows="3" dir="ltr" placeholder="رقم في كل سطر">${esc((l.serials || []).join('\n'))}</textarea>`, 'امسح الرقم بالماسح وهو هنا، أو اكتبه') : ''}
    </form>`, foot: '<button class="btn d" data-del>حذف</button><button class="btn" data-ok>تم</button>' });
    const f = $('form', s.el);
    $('[data-m]', f).onclick = () => { f.qty.value = Math.max(1, (+f.qty.value || 1) - 1); };
    $('[data-p]', f).onclick = () => { f.qty.value = (+f.qty.value || 0) + 1; };
    $('[data-ok]', s.el).onclick = () => {
      snapshot();
      l.qty = Math.max(1, parseInt(f.qty.value, 10) || 1);
      l.unit = f.unit.value === '' ? null : r3(f.unit.value);
      l.discount = r3(f.discount.value);
      l.note = f.note.value.trim();
      if (f.serials) l.serials = [...new Set(f.serials.value.split(/[\n,]+/).map(x => x.trim()).filter(Boolean))];
      if ((l.unit != null && l.unit < l.price) || l.discount > 0) {
        if (!tab().discount_reason) { save(); renderCart(); s.close(); discountSheet(true); return; }
      }
      save(); renderCart(); s.close();
    };
    f.onsubmit = e => { e.preventDefault(); $('[data-ok]', s.el).click(); };
    $('[data-del]', s.el).onclick = () => { snapshot(); tab().lines.splice(tab().lines.indexOf(l), 1); save(); renderCart(); s.close(); };
  }

  // ===== خصم على الفاتورة مع سبب (62) =====
  function discountSheet(reasonOnly) {
    const t = tab(), tt = totals(t);
    const reasons = ['عميل دائم', 'عرض', 'تعويض', 'كمية', 'موظف', 'تقريب'];
    const s = sheet({ title: reasonOnly ? 'سبب الخصم' : 'خصم على الفاتورة', body: `<form class="f">
      ${reasonOnly ? '' : `<div class="f2">${fl('مبلغ (د.ك)', `<input name="amount" type="number" step="0.001" min="0" inputmode="decimal" value="${t.discount || ''}">`)}${fl('أو نسبة %', '<input name="pct" type="number" step="0.1" min="0" max="100" inputmode="decimal">')}</div>
      <div class="chips" style="padding:0">${[5, 10, 15, 20].map(p => `<button type="button" class="chip" data-p="${p}">${p}%</button>`).join('')}</div>`}
      ${fl('سبب الخصم (إلزامي)', `<input name="reason" maxlength="190" value="${esc(t.discount_reason || '')}" required>`)}
      <div class="chips" style="padding:0">${reasons.map(r => `<button type="button" class="chip" data-r="${r}">${r}</button>`).join('')}</div>
    </form>`, foot: `${!reasonOnly && t.discount ? '<button class="btn o" data-rm>إزالة الخصم</button>' : ''}<button class="btn" data-ok>تطبيق</button>` });
    const f = $('form', s.el);
    $$('[data-p]', f).forEach(c => c.onclick = () => { f.pct.value = c.dataset.p; f.amount.value = r3(tt.sub * c.dataset.p / 100); });
    f.pct && (f.pct.oninput = () => { f.amount.value = f.pct.value ? r3(tt.sub * f.pct.value / 100) : ''; });
    $$('[data-r]', f).forEach(c => c.onclick = () => { f.reason.value = c.dataset.r; });
    $('[data-rm]', s.el)?.addEventListener('click', () => { snapshot(); t.discount = 0; t.discount_reason = ''; save(); renderCart(); s.close(); });
    $('[data-ok]', s.el).onclick = () => {
      const amt = reasonOnly ? t.discount : r3(f.amount.value);
      if (amt > tt.sub) return toast('الخصم أكبر من المجموع', 'err');
      if (!f.reason.value.trim()) return fieldErrors(f, { fields: { reason: ['اكتب سبب الخصم.'] }, message: 'اكتب سبب الخصم.' });
      snapshot(); t.discount = amt; t.discount_reason = f.reason.value.trim(); save(); renderCart(); s.close();
    };
    f.onsubmit = e => { e.preventDefault(); $('[data-ok]', s.el).click(); };
  }

  // ===== العميل من رقم الجوال (190، 36) =====
  function customerSheet(onDone) {
    const t = tab();
    const [ccv, locv] = t.customer?.phone ? splitPhone(t.customer.phone) : [T.prefs.cc || '965', ''];
    const s = sheet({ title: 'العميل', body: `<div class="cs">
      <div class="cs-top"><select name="cc" class="cs-cc" aria-label="الدولة">${ccOptions(ccv)}</select>
      <label class="cs-search">${I.search}<input name="q" type="search" inputmode="tel" autocomplete="off" placeholder="اكتب رقم الجوال…" value="${esc(locv)}"></label></div>
      <div data-res class="cs-res"><p class="cs-tip">ابدأ بكتابة رقم الجوال — النتائج تظهر مباشرة</p></div>
    </div>`, foot: `${t.customer ? '<button class="btn o" data-rm>إزالة العميل</button>' : ''}<button class="btn o" data-x>إغلاق</button>` });
    const box = $('.cs', s.el), q = $('[name=q]', box), res = $('[data-res]', box);
    const done = c => { t.customer = { phone: c.phone, name: c.name || '', id: c.id || null, due: c.due || 0, address: c.address || '' }; save(); renderCart(); s.close(); onDone && onDone(); };
    const ccSel = $('[name=cc]', box);
    // الرقم الدولي الكامل: رمز الدولة المختار + الرقم (أو الرقم كاملاً إن كُتب بـ 00 / مع الرمز)
    const fullPhone = d => {
      if (d.startsWith('00')) return d.slice(2);
      const cc = ccSel.value, len = CC.find(x => x[0] === cc)?.[3] || 8;
      return d.startsWith(cc) && d.length > len ? d : cc + d.replace(/^0+/, '');
    };
    const minLen = () => Math.min(CC.find(x => x[0] === ccSel.value)?.[3] || 8, 8);
    const row = c => `<button type="button" class="cs-row" data-id="${c.id}"><span class="cu-av">${esc((c.name || 'ع').trim().charAt(0))}</span>
      <span class="cs-tx"><b>${esc(c.name || 'عميل')}</b><small dir="ltr">+${esc(c.phone)}</small>${c.address ? `<small class="cs-ad">📍 ${esc(c.address)}</small>` : ''}</span>
      ${c.due > 0 ? `<span class="badge r">عليه ${money(c.due)}</span>` : c.count ? `<span class="badge">${int(c.count)} فاتورة</span>` : ''}<span class="cs-pick">اختيار</span></button>`;
    const addForm = d => `<div class="cs-new"><div class="cs-new-h">${X.user}<span><b>العميل غير موجود</b><small>أضفه الآن برقم <span dir="ltr">+${esc(fullPhone(d))}</span></small></span></div>
      ${fl('اسم العميل', '<input name="nm" maxlength="150" placeholder="اختياري">')}
      ${fl('عنوان التوصيل', '<textarea name="ad" rows="2" maxlength="500" placeholder="اختياري — المنطقة، القطعة، الشارع، المنزل"></textarea>', 'يظهر في الفاتورة')}
      <button type="button" class="btn" data-new>＋ إضافة العميل</button></div>`;
    // listFor = النص الذي جُلبت له النتائج الحالية (حتى لا نختار من نتائج قديمة لرقم ناقص)
    let seq = 0, list = [], listFor = null;
    // العميل الذي رقمه يطابق الرقم المكتوب بالكامل (وليس رقماً مشابهاً فيه نفس الأرقام)
    const exactOf = d => d.length >= minLen() ? list.find(c => c.phone === fullPhone(d)) : null;
    const run = async () => {
      const v = q.value.trim(), d = v.replace(/\D/g, ''), my = ++seq;
      if (v.length < 2 && d.length < 3) { list = []; listFor = v; res.innerHTML = '<p class="cs-tip">ابدأ بكتابة رقم الجوال — النتائج تظهر مباشرة</p>'; return; }
      res.innerHTML = '<p class="cs-tip">جاري البحث…</p>';
      try {
        const r = await Api.get('customers?' + qs({ q: /^\+?[\d\s]+$/.test(v) ? d : v }));
        if (my !== seq) return;
        list = r.customers.slice(0, 8); listFor = v;
        const ex = exactOf(d), exact = !!ex;
        // المطابق تماماً أولاً، والباقي «رقم مشابه» حتى لا يُختار بالغلط
        if (ex) list = [ex, ...list.filter(c => c !== ex)];
        const similar = d.length >= minLen() ? list.filter(c => c !== ex) : [];
        res.innerHTML = (list.length ? `<div class="cs-list">${list.map(c => similar.includes(c) ? row(c).replace('<span class="cs-pick">', '<span class="badge r">رقم مختلف</span><span class="cs-pick">') : row(c)).join('')}</div>` : '')
          + (d.length >= minLen() && !exact ? addForm(d)
            : !list.length ? `<p class="cs-tip">لا يوجد عميل — ${d.length ? `أكمل رقم الجوال (${minLen()} أرقام) لإضافته` : 'ابحث برقم الجوال لإضافة عميل جديد'}</p>` : '');
        $$('.cs-row', res).forEach(b => b.onclick = () => done(list.find(c => c.id === +b.dataset.id)));
        const nb = $('[data-new]', res);
        if (nb) {
          const nm = $('[name=nm]', res);
          nm.onkeydown = e => { if (e.key === 'Enter') { e.preventDefault(); nb.click(); } };
          nb.onclick = () => busy(nb, async () => {
            try {
              const r2 = await Api.post('customers', { phone: fullPhone(d), name: nm.value.trim() || undefined, address: $('[name=ad]', res).value.trim() || undefined });
              toast('تمت إضافة العميل'); done({ ...r2.customer, phone: r2.customer.phone || fullPhone(d) });
            } catch (e) { fail(e); }
          });
        }
      } catch (e) { if (my === seq) res.innerHTML = ''; }
    };
    const look = debounce(run, 250);
    q.oninput = look;
    ccSel.onchange = () => { T.prefs.cc = ccSel.value; savePrefs(); look(); q.focus(); };
    q.onkeydown = e => {
      if (e.key !== 'Enter') return;
      e.preventDefault();
      // Enter يختار فقط العميل الذي رقمه يطابق الرقم المكتوب بالكامل — بعد تحديث النتائج إن كانت لرقم ناقص
      (async () => {
        if (listFor !== q.value.trim()) await run();
        const hit = exactOf(q.value.replace(/\D/g, ''));
        if (hit) return done(hit);
        const nm = $('[name=nm]', res); if (nm) nm.focus();
      })();
    };
    if (q.value) look();
    setTimeout(() => q.focus(), 50);
    $('[data-rm]', s.el)?.addEventListener('click', () => { t.customer = null; save(); renderCart(); s.close(); });
    $('[data-x]', s.el).onclick = () => s.close();
  }

  // ===== تعليق الفاتورة واسترجاعها (31) =====
  async function holdSale(btn) {
    const t = tab();
    if (!t.lines.length) return toast('الفاتورة فارغة');
    await busy(btn, async () => {
      try {
        const r = await Api.post('sales/hold', { ...payload(t), label: t.label || t.customer?.name || undefined, held_id: undefined });
        if (t.held_id) await Api.del('sales/held/' + t.held_id).catch(() => {});
        toast(r.message, 'ok');
        T.tabs.splice(T.active, 1);
        if (!T.tabs.length) T.tabs.push(newTab());
        T.active = Math.min(T.active, T.tabs.length - 1);
        T.boot.held++;
        $('[data-heldn]', root).hidden = false; $('[data-heldn]', root).textContent = T.boot.held;
        save(); renderCart();
      } catch (e) { fail(e); }
    });
  }
  async function heldSheet() {
    const s = sheet({ title: 'الفواتير المعلّقة', body: skeleton(3) });
    const r = await Api.get('sales/held');
    T.boot.held = r.held.length;
    $('[data-heldn]', root) && ($('[data-heldn]', root).hidden = !r.held.length, $('[data-heldn]', root).textContent = r.held.length);
    s.body.innerHTML = r.held.length ? `<div class="list">${r.held.map(h => `<div class="li"><span class="tx"><b>${esc(h.label || 'فاتورة')}</b><small><span>${int(h.count)} قطعة</span>${h.customer?.phone ? `<span dir="ltr">+${esc(h.customer.phone)}</span>` : ''}<span>${esc(h.who || '')}</span><span>${P.dt(h.updated_at)}</span></small></span>
      <span class="end"><b>${money(h.total)}</b><span class="row"><button class="btn sm" data-open="${h.id}">فتح</button><button class="btn o sm" data-drop="${h.id}">${X.trash}</button></span></span></div>`).join('')}</div>` : emptyState('لا توجد فواتير معلّقة.', X.hold);
    $$('[data-open]', s.el).forEach(b => b.onclick = () => {
      const h = r.held.find(x => x.id == b.dataset.open);
      const nt = { ...newTab(), held_id: h.id, label: h.label, note: h.note || '', discount: h.discount, discount_reason: h.discount_reason === 'معلّقة' ? '' : (h.discount_reason || ''),
        customer: h.customer?.phone ? { phone: h.customer.phone, name: h.customer.name || '' } : null,
        lines: h.items.map(i => ({ key: uid(), variant_id: i.variant_id, name: i.name, variant: i.variant, price: i.list_price, unit: i.price !== i.list_price ? i.price : null, qty: i.qty, discount: i.discount, note: i.note || '', stock: 99999, is_service: false })) };
      if (!tab().lines.length) T.tabs[T.active] = nt; else { T.tabs.push(nt); T.active = T.tabs.length - 1; }
      save(); renderCart(); s.close();
    });
    $$('[data-drop]', s.el).forEach(b => b.onclick = async () => {
      if (!await confirmBox('حذف هذه الفاتورة المعلّقة؟', 'حذف', true)) return;
      try { await Api.del('sales/held/' + b.dataset.drop); s.close(); heldSheet(); } catch (e) { fail(e); }
    });
  }

  // ===== الدفع (33، 35، 50–53، 64) =====
  function paySheet() {
    const t = tab();
    if (!t.lines.length) return toast('الفاتورة فارغة');

    const tt = totals(t);
    const credit = T.boot.settings.credit;
    const methods = [['cash', 'كاش'], ['knet', 'كي نت'], ['card', 'بطاقة'], ['split', 'مقسّم']];
    // مكان الدفع (المحل / عند الاستلام) + الحالة (مدفوع / غير مدفوع) + طريقة الدفع — تبدأ كل مرة «في المحل + مدفوع»
    let where = 'shop', paid = true;
    let method = ['cash', 'knet', 'card', 'split'].includes(T.prefs.method) ? T.prefs.method : 'cash';
    // التوصيل مع «عند الاستلام»: الرسوم على العميل تُضاف للإجمالي، وأجرة المندوب للأرباح فقط (لا تظهر للعميل)
    const dDef = T.boot.delivery || T.boot.settings.delivery || { fee: 0, cost: null };
    let dlvOn = T.prefs.dlv !== false;
    const base = tt.total;
    let total = base;
    const notes = [1, 5, 10, 20].map(n => Math.ceil(base / n) * n).filter((v, i, a) => v > base && a.indexOf(v) === i).slice(0, 4);
    const s = sheet({ title: 'الدفع', wide: true, body: `<div class="paybox">
      <div class="pay-total"><span data-tl>المطلوب</span><b data-tb>${money(total)}</b><small>د.ك${tt.saved > 0 ? ` · وفّر العميل ${money(tt.saved)}` : ''}</small></div>
      <div class="pay-opts">
        <div class="pay-opt"><span class="pay-opt-l">مكان الدفع</span><div class="seg" data-wseg><button type="button" data-w="shop">🏪 في المحل</button><button type="button" data-w="cod">🚚 عند الاستلام</button></div></div>
        <div class="pay-opt"><span class="pay-opt-l">حالة الدفع</span><div class="seg" data-pseg><button type="button" data-p="1">✓ مدفوع</button><button type="button" data-p="0">⏳ غير مدفوع</button></div></div>
      </div>
      <div class="seg" data-ms>${methods.map(([k, l]) => `<button type="button" data-m="${k}" class="${k === method ? 'on' : ''}">${l}</button>`).join('')}</div>
      <form class="f" data-f>
        <div class="dlv-box" data-dlv hidden>
        <div class="dlv-h">${tgl('dlv_on', '🛵 توصيل مع مندوب', 'رسوم التوصيل تنضاف على الفاتورة', dlvOn)}</div>
        <div class="f2" data-dlvf>${fl('رسوم التوصيل على العميل', `<input name="dlv_fee" type="number" step="0.001" min="0" inputmode="decimal" value="${dDef.fee ?? 0}">`, 'تظهر في الفاتورة')}
          ${fl('أجرة المندوب عليك', `<input name="dlv_cost" type="number" step="0.001" min="0" inputmode="decimal" value="${dDef.cost ?? ''}" placeholder="0">`, 'لا تظهر للعميل — تنخصم من الأرباح')}</div>
        <div class="dlv-net" data-dlvnet></div>
      </div>
        <div data-cash>${fl('المبلغ المستلم', `<input name="tendered" type="number" step="0.001" min="0" inputmode="decimal" placeholder="${money(total)}">`)}
          <div class="notes"><button type="button" class="btn o" data-n="${total}">المبلغ بالضبط</button>${notes.map(n => `<button type="button" class="btn o" data-n="${n}">${n}</button>`).join('')}</div>
          <div class="change" data-change></div></div>
        <div data-card hidden>${fl('رقم العملية (اختياري)', '<input name="ref" maxlength="60" inputmode="numeric">')}</div>
        <div data-split hidden><div class="f2">${['cash', 'knet', 'card'].map(m => fl(P.methodName(m), `<input name="sp_${m}" type="number" step="0.001" min="0" inputmode="decimal">`)).join('')}${credit ? fl('آجل (الباقي)', '<input name="sp_credit" disabled>') : ''}</div><div class="change" data-sleft></div></div>
        <div data-unpaid hidden><p class="hint" data-uhint></p>${fl('دفعة مقدمة كاش (اختياري)', '<input name="advance" type="number" step="0.001" min="0" inputmode="decimal">')}</div>
        <button type="button" class="cust ${t.customer ? 'has' : ''}" data-cust2>${custCard(t.customer, 'لإرسال الفاتورة على واتساب أو للبيع غير المدفوع')}</button>
        ${fl('ملاحظة على الفاتورة', `<input name="note" maxlength="500" value="${esc(t.note || '')}">`)}
        <div class="row wrap">${tgl('print', 'طباعة الإيصال', '', T.prefs.print)}${tgl('wa', 'إرسال على واتساب', T.boot.whatsapp ? 'يُرسل تلقائياً' : 'يفتح واتساب', T.prefs.wa)}</div>
        <div class="pay-opt"><span class="pay-opt-l">حجم الفاتورة (للطباعة وواتساب)</span><div class="seg sm" data-paper>${paperBtns(T.prefs.paper)}</div></div>
        <div class="seg sm" data-lang>${[['ar', 'عربي'], ['en', 'English']].map(([k, l]) => `<button type="button" data-l="${k}" class="${(T.prefs.lang || 'ar') === k ? 'on' : ''}">${l}</button>`).join('')}</div>
      </form></div>`,
    foot: `<button class="btn g full big" data-ok>إتمام البيع</button>` });
    const f = $('[data-f]', s.el);
    const show = () => {
      $$('[data-w]', s.el).forEach(b => b.classList.toggle('on', b.dataset.w === where));
      $$('[data-p]', s.el).forEach(b => b.classList.toggle('on', (b.dataset.p === '1') === paid));
      $$('[data-m]', s.el).forEach(b => b.classList.toggle('on', b.dataset.m === method));
      $('[data-ms]', s.el).hidden = !paid;
      $('[data-cash]', f).hidden = !paid || method !== 'cash';
      $('[data-card]', f).hidden = !paid || !['knet', 'card'].includes(method);
      $('[data-split]', f).hidden = !paid || method !== 'split';
      $('[data-unpaid]', f).hidden = paid;
      $('[data-uhint]', f).innerHTML = where === 'cod'
        ? 'تُحفظ الفاتورة <b>مستحقة</b> حتى الدفع عند الاستلام، ثم اضغط «تحصيل» في صفحة الفاتورة فتصبح مدفوعة.' + (t.customer ? '' : '<br><small class="muted">إضافة العميل اختيارية.</small>')
        : 'تُحفظ الفاتورة <b>مستحقة</b> وتُحصَّل لاحقاً من صفحة الفاتورة.' + (t.customer ? '' : '<br><small class="muted">إضافة العميل اختيارية.</small>');
      $('[data-ok]', s.el).textContent = paid ? (where === 'cod' ? 'إتمام البيع (عند الاستلام — مدفوع)' : 'إتمام البيع') : 'حفظ الفاتورة (غير مدفوعة)';
      $('[data-dlv]', s.el).hidden = where !== 'cod';
      calc();
    };
    const dlv = () => where === 'cod' && dlvOn;
    const calc = () => {
      dlvOn = f.dlv_on.checked;
      $('[data-dlvf]', s.el).hidden = !dlvOn;
      const fee = dlv() ? r3(+f.dlv_fee.value || 0) : 0, cost = r3(+f.dlv_cost.value || 0);
      total = r3(base + fee);
      $('[data-tb]', s.el).textContent = money(total);
      $('[data-tl]', s.el).textContent = fee > 0 ? `المطلوب (منها توصيل ${money(fee)})` : 'المطلوب';
      const net = r3(fee - cost);
      $('[data-dlvnet]', s.el).innerHTML = dlv() ? `<span>صافي التوصيل لك</span><b class="${net < 0 ? 'neg' : 'pos'}">${net < 0 ? '−' : ''}${money(Math.abs(net))}</b>` : '';
      $('[data-dlvnet]', s.el).hidden = !dlv();
      const exact = $('[data-n]', f); if (exact) exact.dataset.n = total;
      f.tendered.placeholder = money(total);
      const ten = f.tendered.value === '' ? total : +f.tendered.value;
      const ch = r3(ten - total);
      $('[data-change]', f).innerHTML = ten < total ? `<span class="neg">ناقص ${money(total - ten)}</span>` : `<span>الباقي للعميل</span><b>${money(ch)}</b>`;
      const sp = ['cash', 'knet', 'card'].reduce((a, m) => a + (+f['sp_' + m].value || 0), 0);
      const left = r3(total - sp);
      if (f.sp_credit) f.sp_credit.value = left > 0 ? money(left) : '';
      $('[data-sleft]', f).innerHTML = left > 0 ? `<span>المتبقي</span><b class="${credit ? '' : 'neg'}">${money(left)}</b>` : left < 0 ? `<span>الباقي للعميل (من الكاش)</span><b>${money(-left)}</b>` : '<span>✓ مكتمل</span>';
    };
    $$('[data-m]', s.el).forEach(b => b.onclick = () => { method = b.dataset.m; show(); });
    $$('[data-w]', s.el).forEach(b => b.onclick = () => { where = b.dataset.w; show(); });
    $$('[data-p]', s.el).forEach(b => b.onclick = () => { paid = b.dataset.p === '1'; show(); });
    $$('[data-n]', f).forEach(b => b.onclick = () => { f.tendered.value = r3(b.dataset.n); calc(); });
    $$('[data-pp]', f).forEach(b => b.onclick = () => { T.prefs.paper = b.dataset.pp; $$('[data-pp]', f).forEach(x => x.classList.toggle('on', x === b)); });
    $$('[data-l]', f).forEach(b => b.onclick = () => { T.prefs.lang = b.dataset.l; $$('[data-l]', f).forEach(x => x.classList.toggle('on', x === b)); });
    f.oninput = calc;
    $('[data-cust2]', f).onclick = () => customerSheet(() => { t.note = f.note.value; s.close(); paySheet(); });
    show();
    if (matchMedia('(min-width: 700px)').matches) setTimeout(() => (method === 'cash' ? f.tendered : null)?.focus(), 80);
    f.onsubmit = e => { e.preventDefault(); $('[data-ok]', s.el).click(); };
    $('[data-ok]', s.el).onclick = e => busy(e.target, async () => {
      // المنتجات التي تتطلب رقماً تسلسلياً لكل قطعة (البيع الفوري)
      const miss = t.lines.find(l => l.track_serial && (l.serials || []).length !== l.qty);
      if (miss) { toast('اكتب الأرقام التسلسلية: ' + miss.name, 'err'); s.close(); lineSheet(miss); return; }
      let payments;
      if (!paid) payments = [...(+f.advance.value > 0 ? [{ method: 'cash', amount: r3(f.advance.value) }] : []), { method: where === 'cod' ? 'cod' : 'credit' }];
      else if (method === 'cash') payments = [{ method: 'cash', amount: f.tendered.value === '' ? total : r3(f.tendered.value) }];
      else if (method === 'knet' || method === 'card') payments = [{ method, amount: total, ref: f.ref.value || undefined }];
      else {
        payments = ['cash', 'knet', 'card'].map(m => ({ method: m, amount: r3(f['sp_' + m].value) })).filter(p => p.amount > 0);
        if (credit && payments.reduce((a, p) => a + p.amount, 0) < total - 0.0005) payments.push({ method: 'credit' });
      }
      if (where === 'cod') T.prefs.dlv = dlvOn;
      T.prefs.method = method; T.prefs.print = f.print.checked; T.prefs.wa = f.wa.checked; savePrefs();
      t.note = f.note.value.trim();
      const body = { ...payload(t), payments, client_ref: t.ref, lang: T.prefs.lang || 'ar', unpaid: !paid || undefined, cod: where === 'cod' || undefined,
        delivery: dlv() ? { enabled: true, fee: r3(+f.dlv_fee.value || 0), cost: f.dlv_cost.value === '' ? 0 : r3(f.dlv_cost.value) } : undefined };
      try {
        const r = await submitSale(body);
        if (!r) return;
        s.close();
        done(r.sale, { print: f.print.checked, wa: f.wa.checked });
      } catch (er) { fieldErrors(f, er); }
    });
  }
  async function submitSale(body) {
    try { return await Api.post('sales', body); } catch (e) {
      if (e.fields?.below_cost) {
        if (!T.boot.supervisor) { toast(e.fields.below_cost[0], 'err'); return null; }
        if (!await confirmBox(esc(e.fields.below_cost[0]) + '<br><br>هل تريد التجاوز كمشرف؟', 'بيع بأقل من التكلفة', true)) return null;
        return Api.post('sales', { ...body, override: true });
      }
      if (e.fields?.discount_reason) { discountSheet(true); }
      throw e;
    }
  }
  const paperOf = p => (p === 'a4' || p === '80') ? p : (T.boot.settings.receipt?.paper === 'a4' ? 'a4' : '80');
  const paperBtns = cur => [['80', '🧾 إيصال 80mm'], ['a4', '📄 ورقة A4']].map(([k, l]) => `<button type="button" data-pp="${k}" class="${paperOf(cur) === k ? 'on' : ''}">${l}</button>`).join('');
  // صندوق «إرسال الفاتورة على واتساب»: الحجم (80mm / A4) + رقم العميل برمز الدولة + زر الإرسال
  function waBox(sale) {
    return `<div class="wa-box" data-wab>
      <div class="wa-h">${X.wa}<b>إرسال الفاتورة على واتساب</b></div>
      <div class="seg sm" data-wpaper>${paperBtns(T.prefs.paper)}</div>
      ${phoneField('wphone', sale.customer?.phone || '', '')}
      <div class="wa-st" data-wst hidden></div>
      <button type="button" class="btn wa-btn full" data-wsend>${X.wa} إرسال الفاتورة</button></div>`;
  }
  function wireWa(el, sale, auto) {
    const box = $('[data-wab]', el), st = $('[data-wst]', box), btn = $('[data-wsend]', box);
    let paper = paperOf(T.prefs.paper);
    $$('[data-pp]', box).forEach(b => b.onclick = () => { paper = T.prefs.paper = b.dataset.pp; savePrefs(); $$('[data-pp]', box).forEach(x => x.classList.toggle('on', x === b)); });
    const status = (html, cls) => { st.hidden = false; st.className = 'wa-st ' + (cls || ''); st.innerHTML = html; };
    const send = async manual => {
      const phone = phoneValue(box, 'wphone');
      if (!phone) { status('اكتب رقم جوال العميل', 'err'); $('[name=wphone]', box).focus(); return; }
      status('جاري الإرسال…');
      try {
        const r = await Api.post(`sales/${sale.id}/whatsapp`, { phone, paper });
        if (r.sent) { status(`✓ تم إرسال الفاتورة (${paper === 'a4' ? 'A4' : '80mm'}) إلى <span dir="ltr">+${esc(phone)}</span>`, 'ok'); btn.innerHTML = `${X.wa} إعادة الإرسال`; return; }
        // واتساب غير مربوط بالخادم: زر يفتح المحادثة جاهزة (بدون تحويل تلقائي)
        status(`${esc(r.message)} <a class="btn sm wa-btn" href="${esc(r.wa_link)}" target="_blank" rel="noopener">فتح واتساب</a>`);
        if (manual && r.wa_link) window.open(r.wa_link, '_blank');
      } catch (e) { status(esc(e.fields?.phone?.[0] || e.message || 'تعذّر الإرسال'), 'err'); }
    };
    btn.onclick = () => busy(btn, () => send(true));
    if (auto) send(false);
  }
  function done(sale, o) {
    P.display?.({ type: 'done', total: sale.total, paid: sale.paid, change: sale.change, number: sale.number });
    // فاتورة جديدة مكان المكتملة
    T.tabs.splice(T.active, 1);
    if (!T.tabs.length) T.tabs.push(newTab());
    T.active = Math.min(T.active, T.tabs.length - 1);
    T.undo = [];
    save(); renderCart();
    $('.sell', root)?.classList.remove('show-cart');
    // الطباعة التلقائية بإطار مخفي فقط — لا تنتقل لصفحة الفاتورة
    if (o.print || T.boot.settings.receipt?.auto_print) printReceipt(sale, T.prefs.paper, true);
    const s = sheet({ title: 'تم البيع ✓', body: `<div class="done-box">
      <div class="done-ic">${X.check}</div><b class="done-n">${esc(sale.number)}</b>
      ${sale.change > 0 ? `<div class="pay-total"><span>الباقي للعميل</span><b>${money(sale.change)}</b><small>د.ك</small></div>` : `<div class="pay-total"><span>الإجمالي</span><b>${money(sale.total)}</b><small>د.ك</small></div>`}
      ${sale.due > 0 ? `<p class="neg">غير مدفوع (مستحق): ${money(sale.due)} د.ك</p>` : ''}
    </div>${waBox(sale)}`, foot: `<button class="btn o" data-print>${I.print} طباعة</button><button class="btn" data-new>بيع جديد</button>` });
    wireWa(s.el, sale, o.wa && !!sale.customer?.phone);
    $('[data-print]', s.el).onclick = () => printReceipt(sale, T.prefs.paper);
    $('[data-new]', s.el).onclick = () => { s.close(); $('[data-q]', root)?.focus(); };
    setTimeout(() => $('[data-new]', s.el)?.focus(), 50);
  }
  function printReceipt(sale, paper, auto) {
    if (!sale.receipt_url) return;
    const url = sale.receipt_url + '?print=1' + (paper === 'a4' || paper === '80' ? '&paper=' + paper : '');
    if (matchMedia('(max-width: 899px)').matches && /iPhone|iPad|Android/i.test(navigator.userAgent)) { if (!auto) window.open(url, '_blank'); return; }
    let f = $('#rcptFrame');
    if (!f) { f = document.createElement('iframe'); f.id = 'rcptFrame'; f.style.cssText = 'position:fixed;width:0;height:0;border:0;opacity:0'; document.body.appendChild(f); }
    f.src = url;
  }
  // نافذة الإرسال على واتساب (من صفحة الفاتورة)
  function waSheet(sale) {
    const s = sheet({ title: 'إرسال الفاتورة', body: waBox(sale) });
    wireWa(s.el, sale, false);
    setTimeout(() => $('[name=wphone]', s.el)?.focus(), 60);
  }
  const sendWa = (id, phone, sale) => waSheet(sale || { id, customer: phone ? { phone } : null });
  P.printReceipt = printReceipt; P.sendWa = sendWa; P.waSheet = waSheet;
  // تكرار فاتورة سابقة (46) — يُستدعى من تفاصيل الفاتورة
  // إضافة منتج للفاتورة من خارج شاشة البيع (البحث الشامل / بالصورة)
  P.addToSale = async variantId => { const r = await Api.get('sell/lookup?' + qs({ variant_id: variantId })); if (!r.product) return toast('المنتج غير متوفر', 'err'); if (root?.isConnected) addProduct(r.product); else { tab().lines.push({ key: uid(), ...r.product, unit: null, qty: 1, discount: 0, note: '' }); save(); go('sell'); } };
  P.repeatSale = sale => {
    const nt = { ...newTab(), customer: sale.customer?.phone ? { phone: sale.customer.phone, name: sale.customer.name || '' } : null,
      lines: sale.items.filter(i => i.variant_id).map(i => ({ key: uid(), variant_id: i.variant_id, product_id: i.product_id, name: i.name, variant: i.variant, price: i.list_price, unit: null, qty: i.qty - i.returned_qty, discount: 0, note: '', image: i.image, stock: 99999, is_service: i.is_service, is_external: i.is_external })).filter(l => l.qty > 0) };
    if (!tab().lines.length) T.tabs[T.active] = nt; else { T.tabs.push(nt); T.active = T.tabs.length - 1; }
    save(); go('sell');
  };

  // ===== فحص السعر (54) =====
  function priceCheck() {
    const s = sheet({ title: 'فحص السعر', body: `<div class="sell-search"><span class="sico">${I.search}</span><input type="search" placeholder="امسح أو اكتب الباركود / الاسم" data-pq><button class="ib" data-ps>${I.scan}</button></div><div data-pr style="margin-top:12px"></div>` });
    const inp = $('[data-pq]', s.el), out = $('[data-pr]', s.el);
    const prev = S.onScan;
    const showP = p => {
      out.innerHTML = p ? `<div class="price-big"><span class="th lg">${img(p)}</span><b>${esc(p.name)}${p.variant ? ' — ' + esc(p.variant) : ''}</b><div class="pp-big">${money(p.price)} <small>د.ك</small></div>
        ${p.compare_at && p.compare_at > p.price ? `<s class="muted">${money(p.compare_at)}</s>` : ''}<div class="muted">${p.is_external ? (p.stock > 0 ? 'متوفر' : 'غير متوفر') : p.is_service ? 'خدمة' : 'المخزون: ' + int(p.stock)}</div>
        <button class="btn" data-addp>إضافة للفاتورة</button></div>` : emptyState('غير موجود.');
      $('[data-addp]', out)?.addEventListener('click', () => { addProduct(p); s.close(); });
    };
    const byCode = async c => { const r = await Api.get('sell/lookup?' + qs({ code: c })); showP(r.product); };
    S.onScan = { fn: c => byCode(c).then(() => null), continuous: true };
    const done = () => { S.onScan = prev; };
    new MutationObserver((_, o) => { if (!s.el.isConnected) { done(); o.disconnect(); } }).observe($('#pzSheets'), { childList: true });
    inp.onkeydown = e => { if (e.key === 'Enter') { e.preventDefault(); const v = inp.value.trim(); if (!v) return; byCode(v).then(async () => { if (!out.querySelector('.price-big')) { const r = await Api.get('sell/products?' + qs({ q: v, per: 12 })); out.innerHTML = r.products.length ? `<div class="list">${r.products.map(p => `<button class="li" data-v="${p.variant_id}"><span class="tx"><b>${esc(p.name)}</b><small><span>${esc(p.variant || '')}</span><span>${p.is_external ? (p.stock > 0 ? 'متوفر' : 'غير متوفر') : 'المخزون ' + int(p.stock)}</span></small></span><span class="end"><b>${money(p.price)}</b></span></button>`).join('')}</div>` : emptyState('لا توجد نتائج.'); $$('[data-v]', out).forEach(b => b.onclick = () => showP(r.products.find(x => x.variant_id == b.dataset.v))); } }).catch(fail); } };
    $('[data-ps]', s.el).onclick = () => P.scan({ title: 'فحص السعر', onCode: c => byCode(c) });
  }

  // ===== قفل PIN وتبديل الكاشير (129، 130، 204) =====
  T.pin = null;
  let idleTimer = null, lockEl = null;
  function lockNow() {
    if (S.pinToken) Api.post('pin/logout', {}).catch(() => {});
    S.pinToken = null; S.pinUser = null; store('pos-pin'); try { localStorage.removeItem('pos-pin'); } catch (e) {}
    lock();
  }
  function lock() {
    if (lockEl) return;
    lockEl = document.createElement('div');
    lockEl.className = 'pin-lock';
    lockEl.innerHTML = `<div class="pin-box"><div class="brand-mark">${X.lock}</div><b>أدخل رمز الكاشير</b><small class="muted">${esc(S.boot?.store?.name || '')}</small>
      <div class="pin-dots"><i></i><i></i><i></i><i></i><i></i><i></i></div><div class="pin-err"></div>
      <div class="pin-pad">${[1, 2, 3, 4, 5, 6, 7, 8, 9, 'C', 0, '⌫'].map(k => `<button data-k="${k}">${k}</button>`).join('')}</div>
      <button class="btn g full" data-go>دخول</button>
      ${window.AdminMe?.role === 'owner' ? `<button type="button" class="pin-forgot" data-forgot>نسيت الرمز؟</button>
      <div class="pin-reset" hidden><small class="muted">اكتب كلمة مرور لوحة التحكم لإيقاف رمز الكاشير، وبعدها حط رموزاً جديدة من الإعدادات.</small>
        <input class="in" type="password" autocomplete="current-password" aria-label="كلمة مرور لوحة التحكم" data-rpw>
        <button type="button" class="btn full" data-rgo>إيقاف رمز الكاشير</button></div>` : ''}</div>`;
    (document.getElementById('pzLayer') || document.body).appendChild(lockEl);
    document.documentElement.classList.add('locked');
    let pin = '';
    const dots = $$('.pin-dots i', lockEl);
    const paint = () => dots.forEach((d, i) => d.classList.toggle('on', i < pin.length));
    const submit = async () => {
      if (pin.length < 4) return;
      try {
        const r = await Api.post('pin/login', { pin, device: (S.register || '') + ' ' + navigator.platform });
        S.pinToken = r.token; S.pinUser = r.user;
        window.PosDevice = !!r.pos_device;   // جهاز الكاشير: باقي لوحة التحكم مقفل (PosDeviceLock)
        try { localStorage.setItem('pos-pin', r.token); } catch (e) {}
        lockEl.remove(); lockEl = null; document.documentElement.classList.remove('locked');
        document.removeEventListener('keydown', kb);
        toast('أهلاً ' + r.user.name, 'ok');
        P.buildNav(); P.route();
        armIdle(r.idle_minutes);
      } catch (e) { pin = ''; paint(); $('.pin-err', lockEl).textContent = e.message; lockEl.querySelector('.pin-box').classList.add('shake'); setTimeout(() => lockEl?.querySelector('.pin-box').classList.remove('shake'), 400); }
    };
    const press = k => {
      if (k === 'C') pin = ''; else if (k === '⌫') pin = pin.slice(0, -1); else if (pin.length < 6) pin += k;
      paint(); $('.pin-err', lockEl).textContent = '';
      if (pin.length === 6) submit();
    };
    $$('[data-k]', lockEl).forEach(b => b.onclick = () => press(b.dataset.k));
    $('[data-go]', lockEl).onclick = submit;
    const fg = $('[data-forgot]', lockEl);
    if (fg) {
      const box = $('.pin-reset', lockEl), pw = $('[data-rpw]', lockEl);
      fg.onclick = () => { box.hidden = false; fg.hidden = true; $('.pin-pad', lockEl).hidden = true; $('[data-go]', lockEl).hidden = true; pw.focus(); };
      const reset = async () => {
        if (!pw.value) { pw.focus(); return; }
        try {
          const r = await Api.post('pin/reset', { password: pw.value });
          toast(r.message, 'ok');
          setTimeout(() => location.reload(), 900);
        } catch (e) { pw.value = ''; $('.pin-err', lockEl).textContent = e.message; pw.focus(); }
      };
      $('[data-rgo]', lockEl).onclick = reset;
      pw.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); reset(); } });
    }
    const kb = e => { if (e.target.matches && e.target.matches('[data-rpw]')) return; if (/^\d$/.test(e.key)) press(e.key); else if (e.key === 'Backspace') press('⌫'); else if (e.key === 'Enter') submit(); };
    document.addEventListener('keydown', kb);
  }
  function armIdle(min) {
    if (!min) return;
    const reset = () => { clearTimeout(idleTimer); idleTimer = setTimeout(() => { if (S.pinUser) { toast('خروج تلقائي لعدم الاستخدام'); lockNow(); } }, min * 60000); };
    ['pointerdown', 'keydown', 'touchstart'].forEach(ev => document.addEventListener(ev, reset, { passive: true }));
    reset();
  }
  P.lock = lock; P.lockNow = lockNow;
  P.hooks.init.push(async () => {
    if (!S.boot.ready) return;
    try {
      const st = await Api.get('pin/status');
      T.pin = st;
      if (st.user) { S.pinUser = st.user; armIdle(st.idle_minutes); }
      else if (S.pinToken) { S.pinToken = null; try { localStorage.removeItem('pos-pin'); } catch (e) {} }
      if (st.required && !st.user) lock();
      if (S.pinUser?.role === 'cashier' && !P.current()) history.replaceState(null, '', '#pos/sell');
    } catch (e) { /* قبل التحديث */ }
  });
  // اسم الجهاز (لكل كاشير وورديته)
  P.registerName = () => S.register || 'main';

  P.view('sell', Sell, { full: true });
  P.NAV.unshift({ id: 'sell', label: 'البيع', ic: I.pos, tab: true, cashier: true });
})();
