// نقطة البيع داخل لوحة التحكم — شاشة البيع (ملء الشاشة): العميل، المنتجات، الدفع كاش/كي نت/مقسّم/آجل،
// طريقة الاستلام: في المحل الآن / استلام لاحقاً (دفع جزئي) / توصيل مع مندوب / عرض سعر، الإيصال وواتساب، المعلّقة، قفل PIN
// الواجهات: systempos/sell/*, sales (kind: sale|later|delivery|quote), sales/hold, sales/held, customers/lookup, pin/*
(function () {
  'use strict';
  const P = window.POS;
  const { $, $$, esc, money, int, icon, I, Api, qs, S, toast, fail, sheet, confirmBox, fieldErrors, busy, tgl, fl, emptyState, skeleton, go, setTitle, topBtn, debounce } = P;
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
  const img = p => p && p.image ? `<img src="/${esc(p.image)}" alt="" loading="lazy">` : `<span class="ph">${esc((p?.name || '؟').trim().charAt(0))}</span>`;

  // ===== حالة شاشة البيع: عدة فواتير مفتوحة (188) محفوظة على الجهاز =====
  const T = {
    tabs: load('pos-tabs', []),
    active: load('pos-tab', 0),
    boot: null,
    undo: [],
    pendingQty: null,
    prefs: load('pos-prefs', { method: 'cash', print: true, wa: false, big: null, lang: 'ar', dm: 'cash' }),
  };
  const newTab = () => ({ id: uid(), ref: uid(), lines: [], customer: null, discount: 0, discount_reason: '', note: '', held_id: null, label: '', ful: 'now' });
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
    customer: t.customer ? { phone: t.customer.phone, name: t.customer.name } : undefined, held_id: t.held_id || undefined, quote_id: t.quote_id || undefined,
  });

  function addProduct(p, qty, serial) {
    qty = qty || T.pendingQty || 1;
    T.pendingQty = null;
    const t = tab();
    snapshot();
    const ex = t.lines.find(l => l.variant_id === p.variant_id && !l.note && (l.unit == null || l.unit === ''));
    const have = (ex ? ex.qty : 0) + qty;
    if (!p.is_service && p.stock < have) toast(`الكمية في المخزون ${int(p.stock)} فقط: ${p.name}`, 'err');
    if (ex && serial && (ex.serials || []).includes(serial)) { toast('هذا الرقم التسلسلي في الفاتورة: ' + serial, 'err'); return; }
    if (ex) { ex.qty += qty; ex.stock = p.stock; t.lines.splice(t.lines.indexOf(ex), 1); t.lines.unshift(ex); }
    else t.lines.unshift({ key: uid(), variant_id: p.variant_id, product_id: p.product_id, name: p.name, variant: p.variant, price: p.price, unit: null, qty, discount: 0, note: '', image: p.image, stock: p.stock, is_service: p.is_service, min_price: p.min_price ?? null, barcode: p.barcode,
      reserved: p.reserved || 0, track_serial: !!p.track_serial, warranty_months: p.warranty_months || null, serials: [] });
    // الرقم التسلسلي الممسوح يُضاف للسطر (20)
    if (serial) { const l = ex || t.lines[0]; l.serials = [...(l.serials || []), serial]; }
    save();
    renderCart(true);
    beep();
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
    if (sn && sn.status !== 'in_stock') { toast('الرقم التسلسلي ' + (sn.status === 'sold' ? 'مباع مسبقاً' : 'غير متاح') + ': ' + sn.serial, 'err'); return null; }
    addProduct(r.product, sn ? 1 : qty, sn ? sn.serial : null);
    return null;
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
        <div class="chips sell-cats" data-cats></div>
        <div class="pgrid" data-grid>${'<div class="pcard skel"></div>'.repeat(8)}</div>
      </section>
      <aside class="sell-r">
        <div class="itabs" data-tabs></div>
        <button class="cust" data-cust></button>
        <div class="lines" data-lines></div>
        <div class="sell-tot" data-tot></div>
        <div class="sell-acts">
          <button class="btn o sm" data-undo title="تراجع">${X.undo}</button>
          <button class="btn o sm" data-disc title="خصم">${X.pct}</button>
          <button class="btn o sm" data-hold title="تعليق">${X.hold}</button>
          <button class="btn o sm" data-held title="المعلّقة">${X.list}<span class="badge r" data-heldn hidden></span></button>
          <button class="btn o sm" data-clear title="مسح الفاتورة">${X.trash}</button>
          <button class="btn g pay" data-pay>دفع</button>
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
    // الأقسام
    const cats = T.boot.categories.filter(c => !c.parent_id);
    let cat = '';
    $('[data-cats]', v).innerHTML = `<button class="chip on" data-c="">الأكثر مبيعاً</button>${cats.map(c => `<button class="chip" data-c="${c.id}">${esc(c.name)}</button>`).join('')}`;
    $$('[data-c]', v).forEach(c => c.onclick = () => { $$('[data-c]', v).forEach(x => x.classList.toggle('on', x === c)); cat = c.dataset.c; q.value = ''; search(); });
    let products = [];
    const showImg = T.boot.settings.show_images;
    const cardHtml = p => `<button class="pcard ${!p.is_service && p.stock <= 0 ? 'out' : ''}" data-v="${p.variant_id}">
      ${showImg ? `<span class="pimg">${img(p)}</span>` : ''}<b>${esc(p.name)}${p.variant ? ` <small>${esc(p.variant)}</small>` : ''}</b>
      <span class="pp"><span>${money(p.price)}</span>${p.is_service ? '<small>خدمة</small>' : `<small class="${p.stock <= 0 ? 'neg' : p.stock <= p.low_stock ? 'warn-t' : ''}">${int(p.stock)}</small>`}</span></button>`;
    function paint(list, empty) {
      products = list;
      grid.innerHTML = list.length ? list.map(cardHtml).join('') : emptyState(empty);
      $$('[data-v]', grid).forEach(b => b.onclick = () => { const p = products.find(x => x.variant_id == b.dataset.v); p && addProduct(p); if (matchMedia('(min-width: 900px)').matches) q.focus(); });
    }
    let seq = 0;
    async function search() {
      const term = q.value.trim().replace(/^\d{1,4}\*/, '');
      const my = ++seq;
      if (!term && !cat) { paint(T.boot.best, 'ابحث عن منتج أو امسح الباركود. ستظهر هنا الأصناف الأكثر مبيعاً.'); return; }
      const r = await Api.get('sell/products?' + qs({ q: term, category: cat, per: 48 }));
      if (my === seq && alive()) paint(r.products, 'لا توجد نتائج.');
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
      if (products.length === 1 || (products[0] && q.value.trim())) { addProduct(products[0]); q.value = ''; search().catch(fail); }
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
    $('[data-cust]', root).innerHTML = c ? `${X.user}<span><b>${esc(c.name || 'عميل')}</b> <small dir="ltr">+${esc(c.phone)}</small>${c.due > 0 ? ` <span class="badge r">عليه ${money(c.due)}</span>` : ''}</span>` : `${X.user}<span class="muted">إضافة عميل (اختياري) — F9</span>`;
    $('[data-lines]', root).innerHTML = t.lines.length ? t.lines.map(l => {
      const unit = l.unit != null && l.unit !== '' ? Number(l.unit) : l.price;
      const lt = r3(unit * l.qty - (Number(l.discount) || 0));
      return `<div class="ln" data-k="${l.key}"><button class="ln-main" data-edit><span class="ln-n"><b>${esc(l.name)}</b>${l.variant ? `<small>${esc(l.variant)}</small>` : ''}${l.note ? `<small class="muted">📝 ${esc(l.note)}</small>` : ''}${l.track_serial || l.serials?.length ? `<small class="${(l.serials || []).length === l.qty ? 'muted' : 'neg'}">🔢 الأرقام التسلسلية ${int((l.serials || []).length)}/${int(l.qty)}</small>` : ''}${l.warranty_months ? `<small class="muted">🛡 ضمان ${int(l.warranty_months)} شهر</small>` : ''}</span>
        <span class="ln-p"><b>${money(lt)}</b><small>${unit !== l.price ? `<s>${money(l.price)}</s> ` : ''}${money(unit)}${l.discount > 0 ? ' − ' + money(l.discount) : ''}</small></span></button>
        <span class="stepper sm"><button data-minus aria-label="نقص">−</button><b>${int(l.qty)}</b><button data-plus aria-label="زيادة">+</button></span></div>`;
    }).join('') : `<div class="empty small">${I.cart}<div>الفاتورة فارغة — امسح باركود أو اختر منتجاً</div></div>`;
    $$('.ln', root).forEach(row => {
      const l = t.lines.find(x => x.key === row.dataset.k);
      $('[data-plus]', row).onclick = () => { snapshot(); l.qty++; if (!l.is_service && l.stock < l.qty) toast(`المتوفر ${int(l.stock)} فقط`, 'err'); save(); renderCart(); };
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
      <div class="row"><span class="th lg">${img(l)}</span><div class="kv" style="flex:1"><div><span>سعر البيع</span><b>${money(l.price)}</b></div>${l.is_service ? '' : `<div><span>المخزون</span><b>${int(l.stock)}</b></div>`}${l.barcode ? `<div><span>الباركود</span><b dir="ltr">${esc(l.barcode)}</b></div>` : ''}</div></div>
      ${fl('الكمية', `<div class="stepper"><button type="button" data-m>−</button><input name="qty" type="number" min="1" inputmode="numeric" value="${l.qty}"><button type="button" data-p>+</button></div>`)}
      <div class="f2">${fl('سعر القطعة', `<input name="unit" type="number" step="0.001" min="0" inputmode="decimal" value="${l.unit ?? ''}" placeholder="${money(l.price)}">`, 'تغيير السعر يحتاج سبب خصم')}
      ${fl('خصم على السطر (د.ك)', `<input name="discount" type="number" step="0.001" min="0" inputmode="decimal" value="${l.discount || ''}">`)}</div>
      ${l.min_price != null ? `<p class="hint">التكلفة: ${money(l.min_price)} — لا تبع بأقل منها.</p>` : ''}
      ${fl('ملاحظة على الصنف', `<input name="note" maxlength="190" value="${esc(l.note || '')}" placeholder="مثال: لون أزرق، تغليف هدية">`)}
      ${l.track_serial || l.serials?.length ? fl('الأرقام التسلسلية / IMEI' + (l.track_serial ? ' (إلزامي: رقم لكل قطعة)' : ''), `<textarea name="serials" rows="3" dir="ltr" placeholder="رقم في كل سطر">${esc((l.serials || []).join('\n'))}</textarea>`, 'امسح الرقم بالماسح وهو هنا، أو اكتبه') : ''}
      ${l.reserved ? `<p class="hint">محجوز للعملاء: ${int(l.reserved)} قطعة</p>` : ''}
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
    const s = sheet({ title: 'العميل', body: `<form class="f">
      ${fl('رقم الجوال', `<input name="phone" type="tel" inputmode="tel" dir="ltr" value="${esc(t.customer?.phone ? '+' + t.customer.phone : '')}" placeholder="50000000">`, '8 أرقام للكويت، أو الرقم الدولي كاملاً')}
      <div data-info></div>
      ${fl('الاسم', `<input name="name" maxlength="150" value="${esc(t.customer?.name || '')}">`)}
    </form>`, foot: `${t.customer ? '<button class="btn o" data-rm>إزالة العميل</button>' : ''}<button class="btn" data-ok>تم</button>` });
    const f = $('form', s.el), info = $('[data-info]', f);
    let prof = null;
    const look = debounce(async () => {
      const d = f.phone.value.replace(/\D/g, '');
      if (d.length < 8) { info.innerHTML = ''; return; }
      try {
        const r = await Api.get('customers/lookup?' + qs({ phone: f.phone.value }));
        if (r.customer) {
          prof = r.customer;
          if (!f.name.value) f.name.value = prof.name || '';
          info.innerHTML = `<div class="card mini"><b>${esc(prof.name || 'عميل')}</b> ${prof.account ? '<span class="badge b">حساب في المتجر</span>' : ''}
            <div class="kv"><div><span>مشتريات المحل</span><b>${int(prof.pos.count)} · ${money(prof.pos.total)}</b></div><div><span>طلبات أونلاين</span><b>${int(prof.online.count)} · ${money(prof.online.total)}</b></div>
            ${prof.due > 0 ? `<div><span>عليه آجل</span><b class="neg">${money(prof.due)}</b></div>` : ''}${prof.open_orders.count ? `<div><span>طلبات/حجوزات مفتوحة</span><b>${int(prof.open_orders.count)}</b></div>` : ''}</div>
            ${prof.notes ? `<p class="small muted">${esc(prof.notes)}</p>` : ''}</div>`;
        } else if (r.suggest) {
          prof = null;
          if (!f.name.value && r.suggest.name) f.name.value = r.suggest.name;
          info.innerHTML = `<div class="card mini"><b>عميل جديد في المحل</b> ${r.suggest.account ? '<span class="badge b">له حساب في المتجر</span>' : ''}<div class="small muted">طلبات أونلاين: ${int(r.suggest.online.count)} · ${money(r.suggest.online.total)} د.ك</div></div>`;
        } else { prof = null; info.innerHTML = '<p class="small muted">عميل جديد — سيُحفظ مع الفاتورة.</p>'; }
      } catch (e) { info.innerHTML = ''; }
    }, 300);
    f.phone.oninput = look;
    if (f.phone.value) look();
    $('[data-rm]', s.el)?.addEventListener('click', () => { t.customer = null; save(); renderCart(); s.close(); });
    $('[data-ok]', s.el).onclick = () => {
      const d = f.phone.value.replace(/\D/g, '');
      if (!d) { t.customer = null; save(); renderCart(); s.close(); onDone && onDone(); return; }
      if (d.length < 8) return fieldErrors(f, { fields: { phone: ['رقم غير صحيح.'] }, message: 'رقم الجوال غير صحيح.' });
      const phone = d.length === 8 ? '965' + d : d.replace(/^00/, '');
      t.customer = { phone, name: f.name.value.trim() || prof?.name || '', id: prof?.id || null, due: prof?.due || 0 };
      save(); renderCart(); s.close(); onDone && onDone();
    };
    f.onsubmit = e => { e.preventDefault(); $('[data-ok]', s.el).click(); };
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
    const methods = [['cash', 'كاش'], ['knet', 'كي نت'], ['card', 'بطاقة'], ['split', 'مقسّم'], ...(credit ? [['credit', 'آجل']] : [])];
    let method = T.prefs.method === 'credit' && !credit ? 'cash' : T.prefs.method;
    const total = tt.total;
    const notes = [1, 5, 10, 20].map(n => Math.ceil(total / n) * n).filter((v, i, a) => v > total && a.indexOf(v) === i).slice(0, 4);
    const FUL = [['now', 'بيع الآن'], ['pickup', 'استلام لاحقاً'], ['delivery', 'توصيل'], ['quote', 'عرض سعر']];
    let ful = t.ful || 'now', dm = T.prefs.dm || 'cash';
    const couriers = T.boot.couriers || [];
    const today = new Date(Date.now() + 3 * 3600e3).toISOString().slice(0, 10);
    const s = sheet({ title: 'الدفع', wide: true, body: `<div class="paybox">
      <div class="seg" data-fs>${FUL.map(([k, l]) => `<button type="button" data-fu="${k}" class="${k === ful ? 'on' : ''}">${l}</button>`).join('')}</div>
      <div class="pay-total"><span data-tl>المطلوب</span><b data-tb>${money(total)}</b><small>د.ك${tt.saved > 0 ? ` · وفّر العميل ${money(tt.saved)}` : ''}</small></div>
      <div class="seg" data-ms>${methods.map(([k, l]) => `<button type="button" data-m="${k}" class="${k === method ? 'on' : ''}">${l}</button>`).join('')}</div>
      <form class="f" data-f>
        <div data-cash>${fl('المبلغ المستلم', `<input name="tendered" type="number" step="0.001" min="0" inputmode="decimal" placeholder="${money(total)}">`)}
          <div class="notes"><button type="button" class="btn o" data-n="${total}">المبلغ بالضبط</button>${notes.map(n => `<button type="button" class="btn o" data-n="${n}">${n}</button>`).join('')}</div>
          <div class="change" data-change></div></div>
        <div data-card hidden>${fl('رقم العملية (اختياري)', '<input name="ref" maxlength="60" inputmode="numeric">')}</div>
        <div data-split hidden><div class="f2">${['cash', 'knet', 'card'].map(m => fl(P.methodName(m), `<input name="sp_${m}" type="number" step="0.001" min="0" inputmode="decimal">`)).join('')}${credit ? fl('آجل (الباقي)', '<input name="sp_credit" disabled>') : ''}</div><div class="change" data-sleft></div></div>
        <div data-ord hidden>
          <div data-dlv hidden>
            <div class="f2">${fl('المندوب', `<select name="courier_id"><option value="">بدون مندوب</option>${couriers.map(c => `<option value="${c.id}" data-fee="${c.fee}">${esc(c.name)}</option>`).join('')}</select>`, couriers.length ? '' : 'أضف المناديب من «المناديب»')}
              ${fl('رسوم التوصيل (د.ك)', `<input name="fee" type="number" step="0.001" min="0" inputmode="decimal" value="${t.fee ?? 0}">`)}</div>
            ${fl('عنوان التوصيل', `<input name="address" maxlength="300" value="${esc(t.address || '')}" placeholder="المنطقة، القطعة، الشارع، المنزل">`)}
            <div class="f2">${fl('المنطقة', `<input name="area" maxlength="100" value="${esc(t.area || '')}" list="pzAreas">`)}${fl('يوم التوصيل', `<input name="ddate" type="date" min="${today}" value="${today}">`)}</div>
            ${fl('فترة التوصيل', `<select name="slot"><option value="">أي وقت</option>${['صباحاً 9–12', 'ظهراً 12–4', 'مساءً 4–8', 'ليلاً 8–11'].map(x => `<option>${x}</option>`).join('')}</select>`)}
          </div>
          <div data-pick hidden>${fl('موعد الاستلام (اختياري)', `<input name="due" type="date" min="${today}">`)}<p class="hint">تُحجز القطع من المخزون حتى يستلمها العميل، والباقي يُحصَّل عند الاستلام من «الاستلام والتوصيل».</p></div>
          <div data-qt hidden>${fl('صالح حتى', `<input name="valid" type="date" min="${today}">`)}<p class="hint">عرض السعر لا يخصم من المخزون ولا يسجل دفعاً، ويتحول لفاتورة من «عروض الأسعار».</p></div>
          <div data-dep>
            <div class="seg sm" data-dms>${[['cash', 'كاش'], ['knet', 'كي نت'], ['card', 'بطاقة']].map(([k, l]) => `<button type="button" data-dm="${k}" class="${k === dm ? 'on' : ''}">${l}</button>`).join('')}</div>
            ${fl('المبلغ المدفوع الآن (د.ك)', '<input name="paid" type="number" step="0.001" min="0" inputmode="decimal" value="0">')}
            <div class="notes"><button type="button" class="btn o" data-pall>المبلغ كامل</button><button type="button" class="btn o" data-pnone>لا شيء (عند الاستلام)</button></div>
            <div class="change" data-left></div>
          </div>
        </div>
        <div data-credit hidden><p class="hint">يُسجَّل المبلغ ديناً على العميل ويُحصَّل لاحقاً من «العملاء». يمكن دفع جزء مقدماً:</p>${fl('دفعة مقدمة كاش (اختياري)', '<input name="advance" type="number" step="0.001" min="0" inputmode="decimal">')}</div>
        <button type="button" class="cust" data-cust2>${t.customer ? `${X.user}<span><b>${esc(t.customer.name || 'عميل')}</b> <small dir="ltr">+${esc(t.customer.phone)}</small></span>` : `${X.user}<span class="muted">إضافة عميل (لإرسال الفاتورة على واتساب أو للآجل)</span>`}</button>
        ${fl('ملاحظة على الفاتورة', `<input name="note" maxlength="500" value="${esc(t.note || '')}">`)}
        <div class="row wrap">${tgl('print', 'طباعة الإيصال', '', T.prefs.print)}${tgl('wa', 'إرسال على واتساب', T.boot.whatsapp ? 'يُرسل تلقائياً' : 'يفتح واتساب', T.prefs.wa)}</div>
        <div class="seg sm" data-lang>${[['ar', 'عربي'], ['en', 'English']].map(([k, l]) => `<button type="button" data-l="${k}" class="${(T.prefs.lang || 'ar') === k ? 'on' : ''}">${l}</button>`).join('')}</div>
      </form></div>`,
    foot: `<button class="btn g full big" data-ok>إتمام البيع</button>` });
    const f = $('[data-f]', s.el);
    const show = () => {
      const now = ful === 'now';
      $$('[data-fu]', s.el).forEach(b => b.classList.toggle('on', b.dataset.fu === ful));
      $$('[data-m]', s.el).forEach(b => b.classList.toggle('on', b.dataset.m === method));
      $('[data-ms]', s.el).hidden = !now;
      $('[data-cash]', f).hidden = !now || method !== 'cash';
      $('[data-card]', f).hidden = !now || !['knet', 'card'].includes(method);
      $('[data-split]', f).hidden = !now || method !== 'split';
      $('[data-credit]', f).hidden = !now || method !== 'credit';
      $('[data-ord]', f).hidden = now;
      $('[data-dlv]', f).hidden = ful !== 'delivery';
      $('[data-pick]', f).hidden = ful !== 'pickup';
      $('[data-qt]', f).hidden = ful !== 'quote';
      $('[data-dep]', f).hidden = ful === 'quote';
      $$('[data-dm]', f).forEach(b => b.classList.toggle('on', b.dataset.dm === dm));
      $('[data-ok]', s.el).textContent = { now: 'إتمام البيع', pickup: 'تسجيل الطلب — استلام لاحقاً', delivery: 'تسجيل الطلب — توصيل', quote: 'حفظ عرض السعر' }[ful];
      calc();
    };
    const grand = () => r3(total + (ful === 'delivery' ? (+f.fee.value || 0) : 0));
    const calc = () => {
      $('[data-tb]', s.el).textContent = money(grand());
      $('[data-tl]', s.el).textContent = ful === 'delivery' ? 'المطلوب مع التوصيل' : ful === 'quote' ? 'قيمة العرض' : 'المطلوب';
      const oleft = r3(grand() - (+f.paid.value || 0));
      $('[data-left]', f).innerHTML = oleft > 0 ? `<span>المتبقي عند ${ful === 'delivery' ? 'التوصيل' : 'الاستلام'}</span><b>${money(oleft)}</b>` : oleft < 0 ? '<span class="neg">المدفوع أكبر من المطلوب</span>' : '<span>✓ مدفوع بالكامل</span>';
      const ten = f.tendered.value === '' ? total : +f.tendered.value;
      const ch = r3(ten - total);
      $('[data-change]', f).innerHTML = ten < total ? `<span class="neg">ناقص ${money(total - ten)}</span>` : `<span>الباقي للعميل</span><b>${money(ch)}</b>`;
      const sp = ['cash', 'knet', 'card'].reduce((a, m) => a + (+f['sp_' + m].value || 0), 0);
      const left = r3(total - sp);
      if (f.sp_credit) f.sp_credit.value = left > 0 ? money(left) : '';
      $('[data-sleft]', f).innerHTML = left > 0 ? `<span>المتبقي</span><b class="${credit ? '' : 'neg'}">${money(left)}</b>` : left < 0 ? `<span>الباقي للعميل (من الكاش)</span><b>${money(-left)}</b>` : '<span>✓ مكتمل</span>';
    };
    $$('[data-m]', s.el).forEach(b => b.onclick = () => { method = b.dataset.m; show(); if (method === 'credit' && !t.customer) customerSheet(() => { s.close(); paySheet(); }); });
    $$('[data-n]', f).forEach(b => b.onclick = () => { f.tendered.value = r3(b.dataset.n); calc(); });
    $$('[data-fu]', s.el).forEach(b => b.onclick = () => { ful = b.dataset.fu; t.ful = ful; save(); show(); if (ful !== 'now' && ful !== 'quote' && !t.customer) customerSheet(() => { s.close(); paySheet(); }); });
    $$('[data-dm]', f).forEach(b => b.onclick = () => { dm = b.dataset.dm; show(); });
    f.courier_id.onchange = () => { const o = f.courier_id.selectedOptions[0]; if (o && o.dataset.fee) f.fee.value = r3(o.dataset.fee); calc(); };
    $('[data-pall]', f).onclick = () => { f.paid.value = grand(); calc(); };
    $('[data-pnone]', f).onclick = () => { f.paid.value = 0; calc(); };
    $$('[data-l]', f).forEach(b => b.onclick = () => { T.prefs.lang = b.dataset.l; $$('[data-l]', f).forEach(x => x.classList.toggle('on', x === b)); });
    f.oninput = calc;
    $('[data-cust2]', f).onclick = () => customerSheet(() => { t.note = f.note.value; s.close(); paySheet(); });
    show();
    if (matchMedia('(min-width: 700px)').matches) setTimeout(() => (method === 'cash' ? f.tendered : null)?.focus(), 80);
    const submitOrder = () => submitOrderFrom(s, f, ful, dm);
    f.onsubmit = e => { e.preventDefault(); $('[data-ok]', s.el).click(); };
    $('[data-ok]', s.el).onclick = e => busy(e.target, async () => {
      if (ful !== 'now') return submitOrder();
      // المنتجات التي تتطلب رقماً تسلسلياً لكل قطعة (البيع الفوري)
      const miss = t.lines.find(l => l.track_serial && (l.serials || []).length !== l.qty);
      if (miss) { toast('اكتب الأرقام التسلسلية: ' + miss.name, 'err'); s.close(); lineSheet(miss); return; }
      let payments;
      if (method === 'cash') payments = [{ method: 'cash', amount: f.tendered.value === '' ? total : r3(f.tendered.value) }];
      else if (method === 'knet' || method === 'card') payments = [{ method, amount: total, ref: f.ref.value || undefined }];
      else if (method === 'split') {
        payments = ['cash', 'knet', 'card'].map(m => ({ method: m, amount: r3(f['sp_' + m].value) })).filter(p => p.amount > 0);
        if (credit && payments.reduce((a, p) => a + p.amount, 0) < total - 0.0005) payments.push({ method: 'credit' });
      } else payments = [...(+f.advance.value > 0 ? [{ method: 'cash', amount: r3(f.advance.value) }] : []), { method: 'credit' }];
      if (method === 'credit' && !t.customer) return customerSheet(() => { s.close(); paySheet(); });
      T.prefs.method = method; T.prefs.print = f.print.checked; T.prefs.wa = f.wa.checked; savePrefs();
      t.note = f.note.value.trim();
      const body = { ...payload(t), payments, client_ref: t.ref, lang: T.prefs.lang || 'ar' };
      try {
        const r = await submitSale(body);
        if (!r) return;
        s.close();
        done(r.sale, { print: f.print.checked, wa: f.wa.checked });
      } catch (er) { fieldErrors(f, er); }
    });
  }
  // طلب مفتوح من شاشة البيع: استلام لاحقاً (later) / توصيل (delivery) / عرض سعر (quote)
  async function submitOrderFrom(s, f, ful, dm) {
    const t = tab();
    if (ful !== 'quote' && !t.customer) return customerSheet(() => { s.close(); paySheet(); });
    const kind = { pickup: 'later', delivery: 'delivery', quote: 'quote' }[ful];
    const paid = r3(f.paid.value);
    t.note = f.note.value.trim();
    if (kind === 'delivery') { t.address = f.address.value.trim(); t.area = f.area.value.trim(); t.fee = f.fee.value; }
    const body = { ...payload(t), kind, client_ref: t.ref, lang: T.prefs.lang || 'ar', payments: kind !== 'quote' && paid > 0 ? [{ method: dm, amount: paid }] : [] };
    if (kind === 'later' && f.due.value) body.due_date = f.due.value;
    if (kind === 'quote' && f.valid.value) body.due_date = f.valid.value;
    if (kind === 'delivery') Object.assign(body, { delivery: { address: t.address, area: t.area, slot: f.slot.value.trim() }, due_date: f.ddate.value || undefined, courier_id: f.courier_id.value || undefined, delivery_fee: r3(f.fee.value) });
    T.prefs.dm = dm; T.prefs.print = f.print.checked; T.prefs.wa = f.wa.checked; savePrefs();
    try {
      const r = await submitSale(body);
      if (!r) return;
      s.close();
      done(r.sale, { print: f.print.checked && kind !== 'quote', wa: f.wa.checked });
    } catch (er) {
      const map = { 'delivery.address': 'address', courier_id: 'courier_id', 'customer.phone': null };
      if (er.fields && 'customer.phone' in er.fields) return customerSheet(() => { s.close(); paySheet(); });
      if (er.fields) er.fields = Object.fromEntries(Object.entries(er.fields).map(([k, v]) => [map[k] || k, v]));
      fieldErrors(f, er);
    }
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
  function done(sale, o) {
    P.display?.({ type: 'done', total: sale.total, paid: sale.paid, change: sale.change, number: sale.number });
    // فاتورة جديدة مكان المكتملة
    T.tabs.splice(T.active, 1);
    if (!T.tabs.length) T.tabs.push(newTab());
    T.active = Math.min(T.active, T.tabs.length - 1);
    T.undo = [];
    save(); renderCart();
    $('.sell', root)?.classList.remove('show-cart');
    if (o.print || T.boot.settings.receipt?.auto_print) printReceipt(sale);
    if (o.wa && sale.customer?.phone) sendWa(sale.id);
    const open = sale.status === 'open';
    const s = sheet({ title: open ? (sale.kind === 'quote' ? 'تم حفظ عرض السعر ✓' : 'تم تسجيل الطلب ✓') : 'تم البيع ✓', body: `<div class="done-box">
      <div class="done-ic">${X.check}</div><b class="done-n">${esc(sale.number)}</b>${open ? `<span class="badge b">${esc(sale.kind_label || '')}</span>` : ''}
      ${open && sale.kind !== 'quote' ? `<div class="kv" style="width:100%"><div><span>الإجمالي</span><b>${money(sale.total)}</b></div><div><span>المدفوع</span><b>${money(sale.paid)}</b></div><div><span>المتبقي</span><b class="${sale.left > 0 ? 'neg' : ''}">${money(sale.left)}</b></div>${sale.courier ? `<div><span>المندوب</span><b>${esc(sale.courier.name)}</b></div>` : ''}</div>` : ''}
      ${open ? '' : sale.change > 0 ? `<div class="pay-total"><span>الباقي للعميل</span><b>${money(sale.change)}</b><small>د.ك</small></div>` : `<div class="pay-total"><span>الإجمالي</span><b>${money(sale.total)}</b><small>د.ك</small></div>`}
      ${sale.due > 0 ? `<p class="neg">آجل على العميل: ${money(sale.due)} د.ك</p>` : ''}
    </div>`, foot: `<button class="btn o" data-print>${I.print} طباعة</button><button class="btn o" data-wa>${X.wa} واتساب</button><button class="btn" data-new>بيع جديد</button>` });
    $('[data-print]', s.el).onclick = () => printReceipt(sale);
    $('[data-wa]', s.el).onclick = e => busy(e.target, () => sendWa(sale.id, sale.customer?.phone || null));
    $('[data-new]', s.el).onclick = () => { s.close(); $('[data-q]', root)?.focus(); };
    setTimeout(() => $('[data-new]', s.el)?.focus(), 50);
  }
  function printReceipt(sale) {
    if (!sale.receipt_url) return;
    const url = sale.receipt_url + '?print=1';
    if (matchMedia('(max-width: 899px)').matches && /iPhone|iPad|Android/i.test(navigator.userAgent)) { window.open(url, '_blank'); return; }
    let f = $('#rcptFrame');
    if (!f) { f = document.createElement('iframe'); f.id = 'rcptFrame'; f.style.cssText = 'position:fixed;width:0;height:0;border:0;opacity:0'; document.body.appendChild(f); }
    f.src = url;
  }
  async function sendWa(id, phone) {
    const ask = () => {
      const s = sheet({ title: 'إرسال على واتساب', body: `<form class="f">${fl('رقم جوال العميل', '<input name="phone" type="tel" dir="ltr" inputmode="tel" placeholder="50000000">')}</form>`, foot: '<button class="btn" data-ok>إرسال</button>' });
      $('[data-ok]', s.el).onclick = ev => busy(ev.target, async () => {
        try { const r = await Api.post(`sales/${id}/whatsapp`, { phone: $('[name=phone]', s.el).value }); if (r.wa_link) window.open(r.wa_link, '_blank'); toast(r.message, r.sent ? 'ok' : ''); s.close(); } catch (er) { fieldErrors($('form', s.el), er); }
      });
    };
    if (phone === null) return ask();
    try {
      const r = await Api.post(`sales/${id}/whatsapp`, {});
      if (r.wa_link) window.open(r.wa_link, '_blank');
      toast(r.message, r.sent ? 'ok' : '');
    } catch (e) { e.fields?.phone ? ask() : fail(e); }
  }
  P.printReceipt = printReceipt; P.sendWa = sendWa;
  // تكرار فاتورة سابقة (46) — يُستدعى من تفاصيل الفاتورة
  // إضافة منتج للفاتورة من خارج شاشة البيع (البحث الشامل / بالصورة)
  P.addToSale = async variantId => { const r = await Api.get('sell/lookup?' + qs({ variant_id: variantId })); if (!r.product) return toast('المنتج غير متوفر', 'err'); if (root?.isConnected) addProduct(r.product); else { tab().lines.push({ key: uid(), ...r.product, unit: null, qty: 1, discount: 0, note: '' }); save(); go('sell'); } };
  P.repeatSale = sale => {
    const nt = { ...newTab(), quote_id: sale.kind === 'quote' ? sale.id : null, label: sale.kind === 'quote' ? sale.number : '', customer: sale.customer?.phone ? { phone: sale.customer.phone, name: sale.customer.name || '' } : null,
      lines: sale.items.filter(i => i.variant_id).map(i => ({ key: uid(), variant_id: i.variant_id, product_id: i.product_id, name: i.name, variant: i.variant, price: i.list_price, unit: null, qty: i.qty - i.returned_qty, discount: 0, note: '', image: i.image, stock: 99999, is_service: i.is_service })).filter(l => l.qty > 0) };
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
        ${p.compare_at && p.compare_at > p.price ? `<s class="muted">${money(p.compare_at)}</s>` : ''}<div class="muted">${p.is_service ? 'خدمة' : 'المخزون: ' + int(p.stock)}</div>
        <button class="btn" data-addp>إضافة للفاتورة</button></div>` : emptyState('غير موجود.');
      $('[data-addp]', out)?.addEventListener('click', () => { addProduct(p); s.close(); });
    };
    const byCode = async c => { const r = await Api.get('sell/lookup?' + qs({ code: c })); showP(r.product); };
    S.onScan = { fn: c => byCode(c).then(() => null), continuous: true };
    const done = () => { S.onScan = prev; };
    new MutationObserver((_, o) => { if (!s.el.isConnected) { done(); o.disconnect(); } }).observe($('#pzSheets'), { childList: true });
    inp.onkeydown = e => { if (e.key === 'Enter') { e.preventDefault(); const v = inp.value.trim(); if (!v) return; byCode(v).then(async () => { if (!out.querySelector('.price-big')) { const r = await Api.get('sell/products?' + qs({ q: v, per: 12 })); out.innerHTML = r.products.length ? `<div class="list">${r.products.map(p => `<button class="li" data-v="${p.variant_id}"><span class="tx"><b>${esc(p.name)}</b><small><span>${esc(p.variant || '')}</span><span>المخزون ${int(p.stock)}</span></small></span><span class="end"><b>${money(p.price)}</b></span></button>`).join('')}</div>` : emptyState('لا توجد نتائج.'); $$('[data-v]', out).forEach(b => b.onclick = () => showP(r.products.find(x => x.variant_id == b.dataset.v))); } }).catch(fail); } };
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
      <button class="btn g full" data-go>دخول</button></div>`;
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
    const kb = e => { if (/^\d$/.test(e.key)) press(e.key); else if (e.key === 'Backspace') press('⌫'); else if (e.key === 'Enter') submit(); };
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
      if (S.pinUser?.role === 'cashier' && (!P.current() || P.current() === 'home')) history.replaceState(null, '', '#pos/sell');
    } catch (e) { /* قبل التحديث */ }
  });
  // اسم الجهاز (لكل كاشير وورديته)
  P.registerName = () => S.register || 'main';

  P.view('sell', Sell, { full: true });
  P.nav([{ id: 'sell', label: 'البيع', ic: I.pos, tab: true, cashier: true }], 'home');
})();
