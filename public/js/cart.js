// السلة: تُفتح من جهة اليسار، مشتركة بين كل صفحات المتجر
// مؤقتاً تُحفظ في متصفح الزائر، وتُنقل للخادم في خطوة السلة والطلبات
const Cart = (function () {
  const KEY = 'matjari-cart-v2';
  const MAX_QTY = 99;
  const fmt = n => Number(n).toFixed(3);

  // ===== البيانات =====
  // { id: { name, img, price, qty } }
  function read() {
    try {
      const data = JSON.parse(localStorage.getItem(KEY));
      return data && typeof data === 'object' ? data : {};
    } catch (e) { return {}; }
  }
  function write(data) {
    try { localStorage.setItem(KEY, JSON.stringify(data)); } catch (e) { /* التخزين غير متاح */ }
    refresh();
  }

  // «محفوظ لوقت لاحق»
  const SAVED_KEY = 'matjari-saved-v1';
  function readSaved() {
    try { return JSON.parse(localStorage.getItem(SAVED_KEY)) || {}; } catch (e) { return {}; }
  }
  function writeSaved(data) {
    try { localStorage.setItem(SAVED_KEY, JSON.stringify(data)); } catch (e) { /* التخزين غير متاح */ }
    refresh();
  }
  function saveForLater(id) {
    const data = read(), saved = readSaved();
    if (!data[id]) return;
    saved[id] = { ...data[id], qty: 1 };
    delete data[id];
    try { localStorage.setItem(KEY, JSON.stringify(data)); } catch (e) { /* */ }
    writeSaved(saved);
  }
  function moveToCart(id) {
    const data = read(), saved = readSaved();
    if (!saved[id]) return;
    data[id] = { ...saved[id], qty: Math.min((data[id]?.qty || 0) + 1, MAX_QTY) };
    delete saved[id];
    try { localStorage.setItem(SAVED_KEY, JSON.stringify(saved)); } catch (e) { /* */ }
    write(data);
  }
  function removeSaved(id) {
    const saved = readSaved();
    delete saved[id];
    writeSaved(saved);
  }
  const count = () => Object.values(read()).reduce((a, i) => a + i.qty, 0);
  const total = () => Object.values(read()).reduce((a, i) => a + i.qty * i.price, 0);

  // ===== تتبع السلة (لوحة التحكم ← التتبع): نجمع الأحداث المتتالية لنفس المنتج في حدث واحد =====
  const Track = (function () {
    const pend = {};
    const pid = id => { const m = String(id).match(/^db-(\d+)(?:-\d+)?$/); return m ? Number(m[1]) : 0; };
    function send(body) {
      try {
        const m = document.cookie.match('(?:^|; )XSRF-TOKEN=([^;]*)');
        if (!m) { if (typeof Api !== 'undefined') Api.post('track', body).catch(() => {}); return; }
        fetch('/api/track', { method: 'POST', keepalive: true, credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(m[1]) },
          body: JSON.stringify(body) }).catch(() => {});
      } catch (e) { /* التتبع لا يؤثر على السلة */ }
    }
    function flush(id) {
      const p = pend[id]; if (!p) return;
      clearTimeout(p.t); delete pend[id];
      if (p.event === 'cart_qty' && p.from === p.qty) return;
      send({ event: p.event, product_id: p.pid, qty: p.qty, from: p.from });
    }
    function queue(id, event, qty, from) {
      const n = pid(id); if (!n) return;
      const p = pend[id];
      if (p && p.event === event) { p.qty = event === 'cart_add' ? p.qty + qty : qty; clearTimeout(p.t); }
      else { flush(id); pend[id] = { event, pid: n, qty, from }; }
      pend[id].t = setTimeout(() => flush(id), 1500);
    }
    const flushAll = () => Object.keys(pend).forEach(flush);
    addEventListener('pagehide', flushAll);
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') flushAll(); });
    return {
      add: id => queue(id, 'cart_add', 1, null),
      qty: (id, from, to) => queue(id, 'cart_qty', to, from),
      remove: (id, qty) => { const n = pid(id); if (!n) return; flush(id); send({ event: 'cart_remove', product_id: n, qty }); }
    };
  })();

  function add(item) {
    const data = read();
    const cur = data[item.id];
    data[item.id] = { name: item.name, img: item.img, price: item.price, old: item.old || null, qty: Math.min((cur ? cur.qty : 0) + 1, MAX_QTY), ...(item.preorder ? { preorder: true } : {}) };
    write(data);
    Track.add(item.id);
  }
  // silent: تعديل من النظام (مثل تقليل الكمية للمتوفر) وليس من العميل
  function setQty(id, qty, silent) {
    const data = read();
    if (!data[id]) return;
    const from = data[id].qty;
    data[id].qty = Math.max(1, Math.min(qty, MAX_QTY));
    write(data);
    if (!silent && from !== data[id].qty) Track.qty(id, from, data[id].qty);
  }
  // تحديث سعر منتج في السلة (عندما يتغير سعره في المتجر)
  function setPrice(id, price, old) {
    const data = read();
    if (!data[id]) return;
    data[id].price = price;
    data[id].old = old || null;
    write(data);
  }
  // silent: تفريغ السلة بعد إتمام الطلب أو حذف منتج نفد (ليس حذفاً من العميل)
  function remove(id, silent) {
    const data = read();
    const qty = data[id] ? data[id].qty : 0;
    delete data[id];
    write(data);
    if (!silent && qty) Track.remove(id, qty);
  }

  // ===== النافذة الجانبية =====
  const overlay = document.createElement('div');
  overlay.className = 'cart-overlay';
  const drawer = document.createElement('aside');
  drawer.className = 'cart-drawer';
  drawer.setAttribute('role', 'dialog');
  drawer.setAttribute('aria-modal', 'true');
  drawer.setAttribute('aria-labelledby', 'cartTitle');
  drawer.setAttribute('aria-hidden', 'true');
  drawer.innerHTML = `
    <div class="cd-head">
      <h2 id="cartTitle">سلة التسوق <span class="cd-count"></span></h2>
      <button type="button" class="cd-close" aria-label="إغلاق السلة"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
    </div>
    <div class="cd-body">
      <ul class="cd-list"></ul>
      <div class="cd-empty">
        <svg viewBox="0 0 24 24"><path d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.5L21 8H6.2"/><circle cx="10" cy="20.5" r="1.3"/><circle cx="17" cy="20.5" r="1.3"/></svg>
        <b>سلتك فارغة</b>
        <p>تصفّح الأقسام وأضف ما يعجبك.</p>
      </div>
    </div>
    <div class="cd-foot">
      <div class="cd-sum"><span>المجموع</span><b class="cd-total"></b></div>
      <p class="cd-note">الشحن والخصومات تُحسب في صفحة الدفع.</p>
      <div class="cd-actions">
        <button type="button" class="cd-btn cd-continue">متابعة التسوق</button>
        <a href="/checkout" class="cd-btn cd-checkout">التوجه إلى الدفع</a>
      </div>
      <a href="/cart" class="cd-full"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 2-1.5L21 8H6.2"/><circle cx="10" cy="20.5" r="1.3"/><circle cx="17" cy="20.5" r="1.3"/></svg>عرض السلة كاملة</a>
    </div>`;
  document.body.append(overlay, drawer);

  const list = drawer.querySelector('.cd-list');
  let lastFocus = null;

  function render() {
    const data = read();
    const ids = Object.keys(data);
    drawer.classList.toggle('is-empty', !ids.length);
    drawer.querySelector('.cd-count').textContent = ids.length ? `(${count()})` : '';
    drawer.querySelector('.cd-total').textContent = `${fmt(total())} د.ك`;
    list.innerHTML = ids.map(id => {
      const i = data[id];
      return `<li class="cd-item" data-id="${id}">
        <span class="cd-img"><img src="${i.img}" alt=""></span>
        <div class="cd-info">
          <p class="cd-name">${i.name}</p>
          <span class="cd-unit">${fmt(i.price)} د.ك للقطعة</span>
          <div class="cd-row">
            <div class="cd-qty" role="group" aria-label="الكمية">
              <button type="button" class="q-plus" aria-label="زيادة الكمية"${i.qty >= MAX_QTY ? ' disabled' : ''}>+</button>
              <span class="q-val" aria-live="polite">${i.qty}</span>
              <button type="button" class="q-minus" aria-label="تقليل الكمية"${i.qty <= 1 ? ' disabled' : ''}>−</button>
            </div>
            <b class="cd-line">${fmt(i.qty * i.price)} د.ك</b>
          </div>
        </div>
        <button type="button" class="cd-del" aria-label="حذف ${i.name.replace(/"/g, '')} من السلة"><svg viewBox="0 0 24 24"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3"/></svg></button>
      </li>`;
    }).join('');
  }

  // تحديث أرقام السلة في الهيدر والشريط السفلي
  function refresh() {
    const n = count();
    const c = document.getElementById('cartCount');
    if (c) c.textContent = n;
    document.querySelectorAll('.nbar-count').forEach(b => { b.textContent = n > 0 ? n : ''; });
    if (drawer.classList.contains('open')) render();
    document.dispatchEvent(new CustomEvent('cart:change'));
  }

  function open() {
    lastFocus = document.activeElement;
    render();
    document.body.classList.remove('drawer-open', 'auth-open');
    drawer.classList.add('open');
    overlay.classList.add('open');
    drawer.setAttribute('aria-hidden', 'false');
    document.body.classList.add('cart-open');
    setTimeout(() => drawer.querySelector('.cd-close').focus({ preventScroll: true }), 60);   // النافذة لسه تدخل: لا تحرّك الصفحة لمكان الزر
  }
  function close() {
    drawer.classList.remove('open');
    overlay.classList.remove('open');
    drawer.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('cart-open');
    if (lastFocus && document.contains(lastFocus)) lastFocus.focus();
  }

  overlay.addEventListener('click', close);
  drawer.querySelector('.cd-close').addEventListener('click', close);
  drawer.querySelector('.cd-continue').addEventListener('click', close);
  drawer.querySelector('.cd-checkout').addEventListener('click', e => {
    if (!count()) e.preventDefault();
  });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && drawer.classList.contains('open')) close(); });

  list.addEventListener('click', e => {
    const item = e.target.closest('.cd-item');
    if (!item) return;
    const id = item.dataset.id;
    const qty = read()[id]?.qty || 1;
    if (e.target.closest('.q-plus')) setQty(id, qty + 1);
    else if (e.target.closest('.q-minus')) setQty(id, qty - 1);
    else if (e.target.closest('.cd-del')) {
      item.classList.add('removing');
      setTimeout(() => remove(id), 220);
    }
  });

  // كل أزرار السلة في الصفحة تفتحها
  document.addEventListener('click', e => {
    const t = e.target.closest('[data-open-cart]');
    if (!t) return;
    e.preventDefault();
    open();
  });

  // تنظيف صيغة السلة القديمة (كانت تحفظ الأعداد فقط)
  try { localStorage.removeItem('matjari-cart'); } catch (e) { /* لا شيء */ }
  refresh();

  const items = () => Object.entries(read()).map(([id, i]) => ({ id, ...i }));
  const saved = () => Object.entries(readSaved()).map(([id, i]) => ({ id, ...i }));
  return { add, setQty, setPrice, remove, count, total, items, saved, saveForLater, moveToCart, removeSaved, open, close, refresh, MAX_QTY };
})();
