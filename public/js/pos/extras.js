// نقطة البيع داخل لوحة التحكم — المرحلة 8: البحث الشامل (178)، اختصارات لوحة المفاتيح (34)، ملء الشاشة (40)،
// المرتجع والتالف (76)، شاشة العميل (43)، البحث بالصورة (44). تكرار الفاتورة (39) في sales.js والوضع الليلي (46) من اللوحة.
// الواجهات: systempos/search, search/image, sales/{id}/return, sell/lookup?variant_id=
(function () {
  'use strict';
  const P = window.POS;
  const { $, $$, esc, money, int, dt, icon, I, Api, qs, S, toast, fail, sheet, busy, fl, formData, fieldErrors, emptyState, go, setTitle, debounce } = P;
  const X = {
    cam: icon('<path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/>'),
    tv: icon('<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/>'),
    key: icon('<rect x="2" y="6" width="20" height="12" rx="2"/><path d="M6 10h.01M10 10h.01M14 10h.01M18 10h.01M7 14h10"/>'),
  };
  const img = p => p.image ? `<img src="/${esc(p.image)}" alt="" loading="lazy">` : `<span class="ph">${esc((p.name || '؟').charAt(0))}</span>`;
  const posOpen = () => { const el = document.getElementById('pos'); return el && !el.hidden; };

  // ===== البحث الشامل (178) + البحث بالصورة (44) =====
  function globalSearch(q0 = '') {
    const sh = sheet({ title: 'بحث شامل', wide: true, body: `<div class="sell-search"><span class="sico">${I.search}</span><input type="search" placeholder="منتج، باركود، فاتورة، طلب، عميل، جوال، جهاز صيانة، سيريال…" data-gq value="${esc(q0)}">
        <label class="ib" title="بحث بالصورة">${X.cam}<input type="file" accept="image/*" capture="environment" hidden data-gimg></label></div><div data-gr style="margin-top:12px"><p class="hint">اكتب حرفين على الأقل، أو التقط صورة المنتج للبحث بالشكل.</p></div>` });
    const inp = $('[data-gq]', sh.el), out = $('[data-gr]', sh.el);
    const link = it => `<a class="li" href="${esc(it.href)}" data-close><span class="tx"><b>${esc(it.title)}</b><small>${it.sub ? `<span>${esc(it.sub)}</span>` : ''}${it.at ? `<span>${dt(it.at)}</span>` : ''}</small></span>${it.amount != null ? `<span class="end"><b>${money(it.amount)}</b></span>` : ''}</a>`;
    let seq = 0;
    const run = async q => {
      const my = ++seq;
      if (q.length < 2) { out.innerHTML = '<p class="hint">اكتب حرفين على الأقل.</p>'; return; }
      const d = await Api.get('search?' + qs({ q }));
      if (my !== seq) return;
      out.innerHTML = d.groups.length ? d.groups.map(g => `<div class="sec-t">${esc(g.label)} <small class="muted">${int(g.items.length)}</small></div><div class="list">${g.items.map(link).join('')}</div>`).join('') : emptyState('لا توجد نتائج لـ «' + esc(q) + '».');
      $$('[data-close]', out).forEach(a => a.addEventListener('click', () => sh.close()));
    };
    inp.oninput = debounce(() => run(inp.value.trim()).catch(fail), 250);
    $('[data-gimg]', sh.el).onchange = async e => {
      const f = e.target.files[0];
      if (!f) return;
      out.innerHTML = '<p class="hint">جارٍ البحث بالصورة…</p>';
      try {
        const fd = new FormData(); fd.append('image', f);
        const d = await Api.post('search/image', fd);
        out.innerHTML = d.products.length ? `<div class="sec-t">أقرب المنتجات للصورة</div><div class="list">${d.products.map(p => `<div class="li"><span class="th">${img(p)}</span>
            <span class="tx"><b>${esc(p.name)}</b><small><span>تشابه ${int(p.score)}%</span><span>${p.is_external ? (p.stock > 0 ? 'منتج خارجي' : 'غير متوفر') : 'المخزون ' + int(p.stock)}</span></small></span>
            <span class="end"><b>${money(p.price)}</b><span class="row" style="justify-content:flex-end;margin-top:6px;flex-wrap:nowrap">${P.addToSale ? `<button class="btn g sm" data-add="${p.variant_id}">للفاتورة</button>` : ''}<a class="btn o sm" href="#products/${p.product_id}" data-close>عرض</a></span></span></div>`).join('')}</div>
            <p class="hint">النتيجة حسب الشكل والألوان — صوّر المنتج قريباً وعلى خلفية فاتحة لنتيجة أدق.</p>`
          : emptyState('لم نجد منتجات بصور مشابهة.');
        $$('[data-close]', out).forEach(a => a.addEventListener('click', () => sh.close()));
        $$('[data-add]', out).forEach(b => b.onclick = () => busy(b, async () => { await P.addToSale(+b.dataset.add); toast('أُضيف للفاتورة', 'ok'); sh.close(); }));
      } catch (er) { out.innerHTML = ''; fail(er); }
      e.target.value = '';
    };
    setTimeout(() => inp.focus(), 50);
    if (q0) run(q0).catch(fail);
  }
  P.globalSearch = globalSearch;

  // ===== ملء الشاشة (40) =====
  function toggleFull() {
    const d = document;
    if (d.fullscreenElement || d.webkitFullscreenElement) (d.exitFullscreen || d.webkitExitFullscreen).call(d);
    else { const el = d.documentElement; const fn = el.requestFullscreen || el.webkitRequestFullscreen; fn ? fn.call(el).catch(() => toast('المتصفح لا يدعم ملء الشاشة', 'err')) : toast('المتصفح لا يدعم ملء الشاشة — على الآيفون أضف اللوحة للشاشة الرئيسية', 'err'); }
  }
  P.toggleFull = toggleFull;

  // ===== اختصارات لوحة المفاتيح (34) =====
  const KEYS = [['Ctrl + K', 'بحث شامل'], ['Alt + N', 'بيع جديد'], ['Alt + F', 'ملء الشاشة'], ['Alt + D', 'شاشة العميل'], ['?', 'قائمة الاختصارات'],
    ['F2 أو /', 'البحث في شاشة البيع'], ['F4 أو Ctrl + Enter', 'الدفع'], ['F8', 'تعليق الفاتورة'], ['F9', 'العميل'], ['Ctrl + Z', 'تراجع'], ['Esc', 'إغلاق النافذة']];
  const help = () => sheet({ title: 'اختصارات لوحة المفاتيح', body: `<div class="tot">${KEYS.map(([k, l]) => `<div><span>${esc(l)}</span><b dir="ltr"><kbd>${esc(k)}</kbd></b></div>`).join('')}</div>` });
  document.addEventListener('keydown', e => {
    if (!posOpen() || document.documentElement.classList.contains('sheet-open')) return;
    const typing = /^(INPUT|TEXTAREA|SELECT)$/.test(document.activeElement?.tagName) || document.activeElement?.isContentEditable;
    const k = e.key.toLowerCase();
    if ((e.ctrlKey || e.metaKey) && k === 'k') { e.preventDefault(); globalSearch(); }
    else if (e.altKey && (k === 'n' || e.code === 'KeyN')) { e.preventDefault(); go('sell'); }
    else if (e.altKey && (k === 'f' || e.code === 'KeyF')) { e.preventDefault(); toggleFull(); }
    else if (e.altKey && (k === 'd' || e.code === 'KeyD')) { e.preventDefault(); openDisplay(); }
    else if (e.key === '?' && !typing) { e.preventDefault(); help(); }
  });
  const fb = document.getElementById('pzFind'); if (fb) fb.onclick = () => globalSearch();
  const ff = document.getElementById('pzFull'); if (ff) ff.onclick = toggleFull;

  // ===== شاشة العميل (43): نافذة ثانية (شاشة/تابلت مقابل العميل) تعرض الفاتورة الحالية مباشرة =====
  const ch = 'BroadcastChannel' in window ? new BroadcastChannel('pos-display') : null;
  P.display = msg => { try { localStorage.setItem('pos-display', JSON.stringify(msg)); } catch (e) {} ch?.postMessage(msg); };
  function openDisplay() {
    const w = window.open('/dashboard#pos/display', 'posDisplay', 'width=1024,height=700');
    if (!w) toast('اسمح بالنوافذ المنبثقة لفتح شاشة العميل', 'err');
    else toast('افتح النافذة على الشاشة المقابلة للعميل، ثم اضغطها لملء الشاشة', 'ok');
  }
  P.openDisplay = openDisplay;
  function Display(v) {
    setTitle('شاشة العميل');
    const store = S.boot?.store || {};
    v.innerHTML = `<div class="cdisp"><header>${store.logo ? `<img src="${esc(store.logo)}" alt="">` : ''}<b>${esc(store.name || '')}</b></header><div class="cd-body" data-cd></div>
      <footer>شكراً لتسوقكم معنا 🌟 <button class="btn o sm" data-fs>ملء الشاشة</button></footer></div>`;
    const body = $('[data-cd]', v);
    let timer;
    const paint = m => {
      if (!m || !v.isConnected) return;
      clearTimeout(timer);
      if (m.type === 'done') {
        body.innerHTML = `<div class="cd-done"><div class="ok">✓</div><h2>شكراً لك!</h2><div class="cd-big">${money(m.total)} <small>د.ك</small></div>${m.change > 0 ? `<div class="cd-ch">الباقي لك: <b>${money(m.change)}</b> د.ك</div>` : ''}</div>`;
        timer = setTimeout(() => paint({ type: 'cart', lines: [], total: 0 }), 8000);
        return;
      }
      body.innerHTML = m.lines?.length ? `${m.customer ? `<div class="cd-hi">أهلاً ${esc(m.customer)} 👋</div>` : ''}<div class="cd-lines">${m.lines.map(l => `<div><span><b>${esc(l.name)}</b>${l.variant ? ` <small>${esc(l.variant)}</small>` : ''}</span><span class="q">× ${int(l.qty)}</span><b>${money(l.total)}</b></div>`).join('')}</div>
        <div class="cd-tot">${m.disc ? `<div><span>الخصم</span><b>−${money(m.disc)}</b></div>` : ''}${m.saved > 0 ? `<div class="sv"><span>وفّرت</span><b>${money(m.saved)}</b></div>` : ''}<div class="big"><span>الإجمالي (${int(m.count)} قطعة)</span><b>${money(m.total)} <small>د.ك</small></b></div></div>`
        : `<div class="cd-wel"><h2>أهلاً وسهلاً 👋</h2><p>${esc(store.name || '')}</p></div>`;
    };
    try { paint(JSON.parse(localStorage.getItem('pos-display') || 'null') || { type: 'cart', lines: [] }); } catch (e) { paint({ type: 'cart', lines: [] }); }
    if (ch) ch.onmessage = e => paint(e.data);
    window.addEventListener('storage', e => { if (e.key === 'pos-display' && e.newValue) paint(JSON.parse(e.newValue)); });
    $('[data-fs]', v).onclick = toggleFull;
  }

  // ===== المرتجع والتالف (76) =====
  P.returnSale = (s, done) => {
    const items = s.items.filter(i => i.qty - i.returned_qty > 0);
    if (!items.length) return toast('كل الأصناف مرتجعة.', 'err');
    const sh = sheet({ title: 'مرتجع — ' + s.number, body: `<form class="f"><p class="hint">اختر الكمية المرتجعة لكل صنف. «تالف» = لا يرجع للبيع ويُسجَّل خسارة في حركة المخزون.</p>
      <div class="list">${items.map(i => `<div class="li"><span class="tx"><b>${esc(i.name)}</b><small>${i.variant ? `<span>${esc(i.variant)}</span>` : ''}<span>${int(i.qty - i.returned_qty)} × ${money(i.line_total / i.qty)}</span></small>
        ${i.variant_id && !i.is_service && !i.is_external ? `<label class="chk"><input type="checkbox" name="dmg_${i.id}"> تالف</label>` : ''}</span>
        <span class="end"><span class="stepper sm"><button type="button" data-m="${i.id}">−</button><input name="q_${i.id}" type="number" min="0" max="${i.qty - i.returned_qty}" value="0" inputmode="numeric" style="width:48px;text-align:center"><button type="button" data-p="${i.id}">+</button></span></span></div>`).join('')}</div>
      <div class="f2">${fl('إرجاع المبلغ', '<select name="method"><option value="cash">كاش</option><option value="knet">كي نت</option><option value="card">بطاقة</option><option value="bank">تحويل بنكي</option><option value="link">رابط دفع</option></select>', s.due > 0 ? 'يُخصم أولاً من الآجل المستحق' : '')}${fl('السبب', '<input name="reason" maxlength="300">')}</div>
      <div class="pay-total"><span>المبلغ المرتجع تقريباً</span><b data-rt>0.000</b><small>د.ك</small></div></form>`, foot: '<button class="btn d" data-ok>تأكيد المرتجع</button>' });
    const f = $('form', sh.el);
    // نفس حساب الخادم (Sales::returnItems): التوصيل على بضاعة المتجر فقط، والمنتج الخارجي بدون توصيل
    const sum = l => l.reduce((a, i) => a + i.line_total, 0);
    const all = sum(s.items), own = sum(s.items.filter(i => !i.is_external)), fee = +s.delivery_fee || 0;
    let factor = all ? s.total / all : 1, extF = factor;
    const isOwn = i => !i.is_external, mixed = fee > 0 && all > 0 && s.items.some(isOwn) && !s.items.every(isOwn);
    if (mixed) { extF = (s.total - fee) / all; factor = own > 0 ? extF + fee / own : extF; }
    // بضاعة المتجر كلها هدية (0): التوصيل يرجع مع آخر قطعة منها
    const left = items.filter(isOwn), qv = i => +f['q_' + i.id].value || 0;
    const giftFee = () => mixed && own <= 0 && left.length && left.every(i => qv(i) >= i.qty - i.returned_qty) ? fee : 0;
    const calc = () => { $('[data-rt]', f).textContent = money(items.reduce((a, i) => a + (+f['q_' + i.id].value || 0) * i.line_total / i.qty * (i.is_external ? extF : factor), giftFee())); };
    $$('[data-m],[data-p]', f).forEach(b => b.onclick = () => { const id = b.dataset.m || b.dataset.p; const el = f['q_' + id]; el.value = Math.max(0, Math.min(+el.max, (+el.value || 0) + (b.dataset.p ? 1 : -1))); calc(); });
    $$('input[type=number]', f).forEach(el => el.oninput = calc);
    $('[data-ok]', sh.el).onclick = e => busy(e.target, async () => {
      const body = { method: f.method.value, reason: f.reason.value.trim(), items: items.map(i => ({ item_id: i.id, qty: +f['q_' + i.id].value || 0, damaged: !!f['dmg_' + i.id]?.checked })).filter(x => x.qty > 0) };
      if (!body.items.length) return toast('اختر كمية صنف واحد على الأقل', 'err');
      try { const r = await Api.post(`sales/${s.id}/return`, body); toast(r.message, 'ok'); sh.close(); done(r.sale); } catch (er) { fieldErrors(f, er); }
    });
  };

  P.view('display', Display, { full: true });
  P.X8 = X;
})();
