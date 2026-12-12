// نقطة البيع — المرحلة 3: الفواتير، العملاء والآجل، الورديات والدرج، الكاشيرية وسجل النشاط
(function () {
  'use strict';
  const P = window.POS;
  const { $, $$, esc, money, int, dt, dOnly, today, icon, I, Api, qs, S, toast, fail, sheet, confirmBox, fieldErrors, busy, tgl, fl, formData, emptyState, skeleton, go, setTitle, topBtn, debounce } = P;
  const X = {
    inv: icon('<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>'),
    users: I.users,
    clock: icon('<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'),
    shield: icon('<path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6z"/>'),
    log: icon('<path d="M4 5h16M4 10h16M4 15h10M4 20h7"/>'),
    wa: icon('<path d="M3 21l1.6-4.6A8.5 8.5 0 1 1 8 19.6z"/>'),
  };
  const ST = { completed: ['مكتملة', 'g'], void: ['ملغاة', 'r'], open: ['مفتوحة', 'y'], held: ['معلّقة', 'b'] };
  const badge = s => `<span class="badge ${ST[s]?.[1] || ''}">${ST[s]?.[0] || esc(s)}</span>`;
  const methodName = m => P.methodName ? P.methodName(m) : m;
  function pager(box, d, more) {
    $('.more', box)?.remove();
    if (d.page < d.pages) { box.insertAdjacentHTML('beforeend', '<button class="btn o more">تحميل المزيد</button>'); $('.more', box).onclick = e => busy(e.target, more); }
  }

  // ===== الفواتير =====
  async function Sales(v, _, __, alive) {
    setTitle('فواتير المحل');
    let f = { status: '', due: '', date: '', q: '' }, page = 1;
    v.innerHTML = `<div class="toolbar"><input type="search" class="search" placeholder="رقم الفاتورة أو اسم/جوال العميل" data-q></div>
      <div class="chips">${[['', 'الكل'], ['today', 'اليوم'], ['due', 'آجل'], ['void', 'ملغاة'], ['open', 'مفتوحة']].map(([k, l]) => `<button class="chip ${k ? '' : 'on'}" data-f="${k}">${l}</button>`).join('')}</div>
      <div data-list>${skeleton(6)}</div>`;
    const list = $('[data-list]', v);
    async function load(more) {
      if (!more) page = 1;
      const d = await Api.get('sales?' + qs({ ...f, page }));
      if (!alive()) return;
      const html = d.sales.map(s => `<button class="li" data-go="sale/${s.id}"><span class="tx"><b>${esc(s.number || '—')} ${s.status !== 'completed' ? badge(s.status) : ''} ${s.kind !== 'sale' ? `<span class="badge b">${esc(s.kind_label)}</span>` : ''}</b>
        <small>${s.customer ? `<span>${esc(s.customer)}</span>` : ''}<span>${dt(s.at)}</span>${s.who ? `<span>${esc(s.who)}</span>` : ''}</small></span>
        <span class="end"><b>${money(s.total)}</b>${s.due > 0 ? `<small class="neg">آجل ${money(s.due)}</small>` : s.refunded > 0 ? `<small>مرتجع ${money(s.refunded)}</small>` : '<small>د.ك</small>'}</span></button>`).join('');
      if (!more) list.innerHTML = `<div class="muted small" style="margin:0 4px 8px">${int(d.total)} فاتورة</div>` + (d.sales.length ? `<div class="list">${html}</div>` : emptyState('لا توجد فواتير.', X.inv));
      else $('.list', list).insertAdjacentHTML('beforeend', html);
      pager(list, d, () => { page++; return load(true); });
    }
    $('[data-q]', v).oninput = debounce(e => { f.q = e.target.value.trim(); load().catch(fail); }, 300);
    $$('[data-f]', v).forEach(c => c.onclick = () => {
      $$('[data-f]', v).forEach(x => x.classList.toggle('on', x === c));
      const k = c.dataset.f;
      f = { q: f.q, status: ['void', 'open'].includes(k) ? k : '', due: k === 'due' ? 1 : '', date: k === 'today' ? today() : '' };
      load().catch(fail);
    });
    await load();
  }
  async function Sale(v, id, _, alive) {
    setTitle('فاتورة');
    v.innerHTML = skeleton(5);
    const { sale: s } = await Api.get('sales/' + id);
    if (!alive()) return;
    setTitle(s.number || 'فاتورة');
    const sees = s.items.some(i => 'unit_cost' in i);
    const cost = s.items.reduce((a, i) => a + (i.unit_cost || 0) * (i.qty - i.returned_qty), 0);
    v.innerHTML = `
      ${s.void ? `<div class="banner bad">ملغاة: ${esc(s.void.reason)} — ${esc(s.void.by || '')} ${dt(s.void.at)}</div>` : ''}
      <div class="grid">
        <div class="kpi"><span>الإجمالي</span><b>${money(s.total)}</b><small>${badge(s.status)} ${s.kind !== 'sale' ? esc(s.kind_label) : ''}</small></div>
        <div class="kpi ${s.due > 0 ? 'bad' : 'good'}"><span>${s.due > 0 ? 'المتبقي (آجل)' : 'المدفوع'}</span><b>${money(s.due > 0 ? s.due : s.paid)}</b><small>${s.change > 0 ? 'الباقي للعميل ' + money(s.change) : 'د.ك'}</small></div>
        ${sees ? `<div class="kpi good"><span>الربح</span><b>${money(s.total - s.refunded - cost)}</b><small>التكلفة ${money(cost)}</small></div>` : ''}
        <div class="kpi"><span>العميل</span><b style="font-size:16px">${s.customer ? esc(s.customer.name || '') || '—' : '—'}</b><small dir="ltr">${s.customer?.phone ? '+' + esc(s.customer.phone) : ''}</small></div>
      </div>
      <div class="card" style="margin-top:12px"><h3>الأصناف</h3><div class="list flat">${s.items.map(i => `<div class="li"><span class="th">${i.image ? `<img src="/${esc(i.image)}" alt="">` : I.box}</span>
        <span class="tx"><b>${esc(i.name)}</b><small>${i.variant ? `<span>${esc(i.variant)}</span>` : ''}<span>${int(i.qty)} × ${money(i.unit_price)}</span>${i.unit_price < i.list_price ? `<span><s>${money(i.list_price)}</s></span>` : ''}${i.discount > 0 ? `<span>خصم ${money(i.discount)}</span>` : ''}${i.returned_qty ? `<span class="badge y">مرتجع ${int(i.returned_qty)}</span>` : ''}${i.note ? `<span>📝 ${esc(i.note)}</span>` : ''}${i.serials?.length ? `<span dir="ltr">🔢 ${i.serials.map(esc).join('، ')}</span>` : ''}${i.warranty_until ? `<span class="badge ${i.warranty_until >= today() ? 'g' : ''}">ضمان حتى ${dOnly(i.warranty_until)}</span>` : ''}${sees && i.unit_cost != null ? `<span>تكلفة ${money(i.unit_cost)}</span>` : ''}</small></span>
        <span class="end"><b>${money(i.line_total)}</b></span></div>`).join('')}</div>
        <div class="tot" style="margin-top:10px">${s.discount ? `<div><span>المجموع</span><b>${money(s.subtotal)}</b></div><div><span>خصم ${s.discount_reason ? '(' + esc(s.discount_reason) + ')' : ''}</span><b class="neg">−${money(s.discount)}</b></div>` : ''}
        ${s.rounding ? `<div><span>تقريب</span><b>${money(s.rounding)}</b></div>` : ''}${s.refunded ? `<div><span>مرتجع</span><b class="neg">−${money(s.refunded)}</b></div>` : ''}<div class="big"><span>الإجمالي</span><b>${money(s.total)}</b></div></div></div>
      <div class="card"><h3>المدفوعات</h3>${s.payments.length ? `<div class="tot">${s.payments.map(p => `<div><span>${esc(p.method_label)} ${p.kind !== 'payment' ? `<small class="muted">(${({ debt: 'تحصيل آجل', deposit: 'عربون', refund: 'مرتجع' })[p.kind] || p.kind})</small>` : ''} <small class="muted">${dt(p.at)}${p.ref ? ' · ' + esc(p.ref) : ''}</small></span><b class="${p.amount < 0 ? 'neg' : ''}">${money(p.amount)}</b></div>`).join('')}</div>` : '<p class="muted small">لا توجد مدفوعات.</p>'}</div>
      <div class="card"><div class="kv"><div><span>الكاشير</span><b>${esc(s.cashier || '—')}</b></div><div><span>الجهاز</span><b>${esc(s.register || '—')}</b></div><div><span>التاريخ</span><b>${dt(s.completed_at || s.created_at)}</b></div>${s.note ? `<div><span>ملاحظة</span><b>${esc(s.note)}</b></div>` : ''}</div></div>
      <div class="actbar wrap">
        ${s.receipt_url ? `<button class="btn o" data-print>${I.print} طباعة</button><a class="btn o" href="${esc(s.receipt_url)}/pdf" target="_blank">PDF</a><button class="btn o" data-wa>${X.wa} واتساب</button>` : ''}
        ${s.status === 'completed' && P.repeatSale ? '<button class="btn o" data-rep>تكرار الفاتورة</button>' : ''}
        ${s.due > 0 ? '<button class="btn g" data-pay>تحصيل الآجل</button>' : ''}
        ${s.status === 'completed' && P.returnSale && s.items.some(i => i.qty > i.returned_qty) ? '<button class="btn o" data-ret>مرتجع</button>' : ''}
        ${(s.status === 'completed' || s.status === 'open') && s.kind !== 'quote' ? '<button class="btn d" data-void>إلغاء الفاتورة</button>' : ''}
      </div>`;
    $('[data-print]', v)?.addEventListener('click', () => P.printReceipt(s));
    $('[data-wa]', v)?.addEventListener('click', e => busy(e.currentTarget, () => P.sendWa(s.id, s.customer?.phone || null)));
    $('[data-rep]', v)?.addEventListener('click', () => P.repeatSale(s));
    $('[data-ret]', v)?.addEventListener('click', () => P.returnSale(s, () => go('sale/' + s.id)));
    $('[data-pay]', v)?.addEventListener('click', () => payDebt(s, () => go('sale/' + s.id)));
    $('[data-void]', v)?.addEventListener('click', () => {
      const sh = sheet({ title: 'إلغاء الفاتورة ' + s.number, body: `<form class="f"><p>تُرجع البضاعة للمخزون، ويُسجَّل المبلغ المدفوع كمرتجع من نفس طريقة الدفع. يحتاج صلاحية مشرف.</p>${fl('السبب (إلزامي)', '<input name="reason" required minlength="3" maxlength="300">')}</form>`, foot: '<button class="btn d" data-ok>إلغاء الفاتورة</button>' });
      $('[data-ok]', sh.el).onclick = e => busy(e.target, async () => {
        try { const r = await Api.post(`sales/${s.id}/void`, formData($('form', sh.el))); toast(r.message, 'ok'); sh.close(); go('sale/' + s.id); } catch (er) { fieldErrors($('form', sh.el), er); }
      });
    });
    for (const h of P.hooks.sale) h(v, s);   // المرحلة 4: الاستلام والتوصيل وعرض السعر (orders.js)
  }
  function payDebt(s, done) {
    const sh = sheet({ title: 'تحصيل ' + (s.number || ''), body: `<form class="f"><div class="pay-total"><span>المتبقي</span><b>${money(s.due)}</b><small>د.ك</small></div>
      ${fl('المبلغ', `<input name="amount" type="number" step="0.001" min="0" inputmode="decimal" value="${s.due}">`)}
      ${fl('طريقة الدفع', '<select name="method"><option value="cash">كاش</option><option value="knet">كي نت</option><option value="card">بطاقة</option><option value="bank">تحويل بنكي</option><option value="link">رابط دفع</option></select>')}
      ${fl('مرجع (اختياري)', '<input name="ref" maxlength="60">')}</form>`, foot: '<button class="btn g" data-ok>تحصيل</button>' });
    $('[data-ok]', sh.el).onclick = e => busy(e.target, async () => {
      try { const r = await Api.post(`sales/${s.id}/pay`, formData($('form', sh.el))); toast(r.message, 'ok'); sh.close(); done(); } catch (er) { fieldErrors($('form', sh.el), er); }
    });
  }

  // ===== العملاء والآجل (36، 37، 38، 209) =====
  async function Customers(v, _, __, alive) {
    setTitle('العملاء');
    topBtn(`${I.plus}<span>عميل</span>`, () => customerForm(null, c => go('customer/' + c.id)));
    let q = '', due = false, page = 1;
    v.innerHTML = `<div class="toolbar"><input type="search" class="search" placeholder="الاسم أو رقم الجوال" data-q></div>
      <div class="chips"><button class="chip on" data-d="">الكل</button><button class="chip" data-d="1">عليهم آجل</button></div><div data-list>${skeleton(6)}</div>`;
    const list = $('[data-list]', v);
    async function load(more) {
      if (!more) page = 1;
      const d = await Api.get('customers?' + qs({ q, due: due ? 1 : '', page }));
      if (!alive()) return;
      const html = d.customers.map(c => `<button class="li" data-go="customer/${c.id}"><span class="th">${esc((c.name || '؟').charAt(0))}</span><span class="tx"><b>${esc(c.name || 'بدون اسم')} ${c.linked ? '<span class="badge b">حساب متجر</span>' : ''}</b>
        <small><span dir="ltr">+${esc(c.phone)}</span><span>${int(c.count)} فاتورة</span>${c.last ? `<span>${dt(c.last)}</span>` : ''}</small></span>
        <span class="end">${c.due > 0 ? `<b class="neg">${money(c.due)}</b><small>آجل</small>` : `<b>${money(c.spent)}</b><small>مشتريات</small>`}</span></button>`).join('');
      if (!more) list.innerHTML = `<div class="muted small" style="margin:0 4px 8px">${int(d.total)} عميل${d.due_total > 0 ? ` · مجموع الآجل <b class="neg">${money(d.due_total)}</b> د.ك` : ''}</div>` + (d.customers.length ? `<div class="list">${html}</div>` : emptyState('لا يوجد عملاء بعد. يُضاف العميل تلقائياً عند كتابة رقمه في البيع.', X.users));
      else $('.list', list).insertAdjacentHTML('beforeend', html);
      pager(list, d, () => { page++; return load(true); });
    }
    $('[data-q]', v).oninput = debounce(e => { q = e.target.value.trim(); load().catch(fail); }, 300);
    $$('[data-d]', v).forEach(c => c.onclick = () => { $$('[data-d]', v).forEach(x => x.classList.toggle('on', x === c)); due = !!c.dataset.d; load().catch(fail); });
    await load();
  }
  function customerForm(c, done) {
    const s = sheet({ title: c ? 'تعديل العميل' : 'عميل جديد', body: `<form class="f">${fl('رقم الجوال', `<input name="phone" type="tel" dir="ltr" required value="${esc(c ? '+' + c.phone : '')}">`)}
      ${fl('الاسم', `<input name="name" maxlength="150" value="${esc(c?.name || '')}">`)}${fl('البريد', `<input name="email" type="email" dir="ltr" value="${esc(c?.email || '')}">`)}
      ${fl('ملاحظات', `<textarea name="notes" maxlength="1000">${esc(c?.notes || '')}</textarea>`, 'تظهر للكاشير عند اختيار العميل')}</form>`, foot: '<button class="btn" data-ok>حفظ</button>' });
    $('[data-ok]', s.el).onclick = e => busy(e.target, async () => {
      try { const r = await Api.post('customers', { ...formData($('form', s.el)), id: c?.id }); toast(r.message, 'ok'); s.close(); done(r.customer); } catch (er) { fieldErrors($('form', s.el), er); }
    });
  }
  async function Customer(v, id, _, alive) {
    setTitle('العميل');
    v.innerHTML = skeleton(5);
    const { customer: c } = await Api.get('customers/' + id);
    if (!alive()) return;
    setTitle(c.name || '+' + c.phone);
    topBtn(`${I.edit}<span>تعديل</span>`, () => customerForm(c, () => go('customer/' + id)));
    v.innerHTML = `<div class="grid">
        <div class="kpi ${c.due > 0 ? 'bad' : ''}"><span>عليه آجل</span><b>${money(c.due)}</b><small>د.ك</small></div>
        <div class="kpi"><span>إجمالي المشتريات</span><b>${money(c.total_spent)}</b><small>محل + أونلاين</small></div>
        <div class="kpi"><span>المحل</span><b>${int(c.pos.count)}</b><small>${money(c.pos.total)} د.ك</small></div>
        <div class="kpi"><span>أونلاين</span><b>${int(c.online.count)}</b><small>${money(c.online.total)} د.ك</small></div></div>
      <div class="card" style="margin-top:12px"><div class="kv"><div><span>الجوال</span><b dir="ltr"><a href="tel:+${esc(c.phone)}">+${esc(c.phone)}</a></b></div>${c.email ? `<div><span>البريد</span><b>${esc(c.email)}</b></div>` : ''}
        ${c.account ? `<div><span>حساب المتجر</span><b>${esc(c.account.name || '')} — منذ ${dt(c.account.since)}</b></div>` : ''}${c.open_orders.count ? `<div><span>حجوزات/طلبات مفتوحة</span><b>${int(c.open_orders.count)} (مدفوع ${money(c.open_orders.paid)})</b></div>` : ''}
        ${c.notes ? `<div><span>ملاحظات</span><b>${esc(c.notes)}</b></div>` : ''}</div></div>
      <div class="actbar wrap">${c.due > 0 ? '<button class="btn g" data-pay>تحصيل الآجل</button><button class="btn o" data-remind>تذكير واتساب</button>' : ''}<button class="btn o" data-st>كشف الحساب</button><a class="btn o" href="https://wa.me/${esc(c.phone)}" target="_blank">${X.wa} محادثة</a></div>
      <div class="sec-t">فواتير المحل</div>${c.sales.length ? `<div class="list">${c.sales.map(s => `<button class="li" data-go="sale/${s.id}"><span class="tx"><b>${esc(s.number || '—')} ${s.status !== 'completed' ? badge(s.status) : ''}</b><small><span>${dt(s.at)}</span>${s.kind !== 'sale' ? `<span>${esc(s.kind_label)}</span>` : ''}</small></span><span class="end"><b>${money(s.total)}</b>${s.due > 0 ? `<small class="neg">آجل ${money(s.due)}</small>` : ''}</span></button>`).join('')}</div>` : '<p class="muted small">لا توجد.</p>'}
      ${c.orders.length ? `<div class="sec-t">طلبات الموقع والتطبيق</div><div class="list">${c.orders.map(o => `<a class="li" href="/dashboard#orders/${o.id}" target="_blank"><span class="tx"><b>#${esc(o.number)}</b><small><span>${dt(o.at)}</span><span>${esc(o.status)}</span></small></span><span class="end"><b>${money(o.total)}</b></span></a>`).join('')}</div>` : ''}
      ${c.products.length ? `<div class="sec-t">ماذا يشتري</div><div class="chips">${c.products.map(p => `<span class="chip">${esc(p.name)} × ${int(p.qty)}</span>`).join('')}</div>` : ''}`;
    $('[data-pay]', v)?.addEventListener('click', () => {
      const s = sheet({ title: 'تحصيل آجل ' + (c.name || ''), body: `<form class="f"><div class="pay-total"><span>المستحق</span><b>${money(c.due)}</b><small>د.ك</small></div>
        ${fl('المبلغ', `<input name="amount" type="number" step="0.001" min="0" value="${c.due}" inputmode="decimal">`, 'يُوزَّع على أقدم الفواتير أولاً')}
        ${fl('طريقة الدفع', '<select name="method"><option value="cash">كاش</option><option value="knet">كي نت</option><option value="card">بطاقة</option><option value="bank">تحويل بنكي</option><option value="link">رابط دفع</option></select>')}</form>`, foot: '<button class="btn g" data-ok>تحصيل</button>' });
      $('[data-ok]', s.el).onclick = e => busy(e.target, async () => { try { const r = await Api.post(`customers/${id}/pay`, formData($('form', s.el))); toast(r.message, 'ok'); s.close(); go('customer/' + id); } catch (er) { fieldErrors($('form', s.el), er); } });
    });
    $('[data-remind]', v)?.addEventListener('click', e => busy(e.currentTarget, async () => { try { const r = await Api.post(`customers/${id}/remind`, {}); if (r.wa_link) window.open(r.wa_link, '_blank'); toast(r.message, r.sent ? 'ok' : ''); } catch (er) { fail(er); } }));
    $('[data-st]', v).onclick = async () => {
      const s = sheet({ title: 'كشف حساب ' + (c.name || ''), wide: true, body: skeleton(4) });
      const d = await Api.get(`customers/${id}/statement`);
      let bal = 0;
      s.body.innerHTML = d.rows.length ? `<div class="tbl-wrap"><table class="tbl"><tr><th>التاريخ</th><th>البيان</th><th class="n">مدين</th><th class="n">دائن</th><th class="n">الرصيد</th></tr>
        ${d.rows.map(r => { bal += r.debit - r.credit; return `<tr><td>${dt(r.date)}</td><td>${esc(r.label)}</td><td class="n">${r.debit ? money(r.debit) : ''}</td><td class="n">${r.credit ? money(r.credit) : ''}</td><td class="n"><b>${money(bal)}</b></td></tr>`; }).join('')}</table></div>
        <div class="tot" style="margin-top:10px"><div class="big"><span>الرصيد المستحق</span><b class="${d.balance > 0 ? 'neg' : ''}">${money(d.balance)}</b></div></div>` : emptyState('لا توجد حركات.');
    };
  }

  // ===== الورديات والدرج (77–82، 167) =====
  async function Shifts(v, _, __, alive) {
    setTitle('الوردية والدرج');
    v.innerHTML = skeleton(4);
    const [cur, hist] = await Promise.all([Api.get('shifts/current'), Api.get('shifts')]);
    if (!alive()) return;
    const sh = cur.shift;
    const line = (l, val, cls = '') => `<div class="${cls}"><span>${l}</span><b>${money(val)}</b></div>`;
    v.innerHTML = `${sh ? `<div class="card"><h3>${X.clock} الوردية المفتوحة ${esc(sh.number)} <span class="badge g">مفتوحة</span></h3>
        <div class="kv"><div><span>فتحها</span><b>${esc(sh.cashier || sh.admin || '')} — ${dt(sh.opened_at)}</b></div><div><span>الجهاز</span><b>${esc(sh.register)}</b></div></div>
        <div class="grid" style="margin-top:10px"><div class="kpi"><span>المتوقع في الدرج</span><b>${money(sh.expected)}</b><small>كاش</small></div>
          <div class="kpi"><span>مبيعات الوردية</span><b>${money(cur.summary.sales.total)}</b><small>${int(cur.summary.sales.count)} فاتورة</small></div></div>
        <div class="tot" style="margin-top:10px">${line('رصيد الفتح', sh.opening)}${line('كاش محصّل', sh.cash_payments)}${sh.moves.map(m => line(esc(m.label), m.amount)).join('')}${line('المتوقع', sh.expected, 'big')}</div>
        ${cur.summary.methods.length ? `<div class="tot" style="margin-top:10px">${cur.summary.methods.map(m => line(methodName(m.method), m.amount)).join('')}</div>` : ''}
        <div class="actbar wrap"><button class="btn o" data-dr="cash_in">إدخال للدرج</button><button class="btn o" data-dr="cash_out">سحب من الدرج</button><button class="btn d" data-close>إغلاق الوردية</button></div></div>`
      : `<div class="card"><h3>${X.clock} لا توجد وردية مفتوحة على هذا الجهاز</h3><p class="muted small">تُفتح الوردية تلقائياً مع أول بيعة برصيد 0، أو افتحها الآن وأدخل الكاش الموجود في الدرج.</p>
        <form class="f" data-open><div class="f2">${fl('الكاش في الدرج عند الفتح', '<input name="opening_cash" type="number" step="0.001" min="0" inputmode="decimal" value="0">')}${fl('ملاحظة', '<input name="note" maxlength="300">')}</div><button class="btn g">فتح الوردية</button></form></div>`}
      <div class="row" style="margin:12px 0"><label class="fl" style="flex:1"><span>اسم هذا الجهاز (لكل كاشير ودرجه)</span><input data-reg value="${esc(S.register || '')}" placeholder="main"></label>
        ${S.can.see_cost ? '<button class="btn o" data-day style="align-self:flex-end">إغلاق اليوم (Z)</button>' : ''}</div>
      <div class="sec-t">الورديات السابقة</div>
      ${hist.shifts.length ? `<div class="list">${hist.shifts.map(x => `<button class="li" data-sh="${x.id}"><span class="tx"><b>${esc(x.number)} ${x.status === 'open' ? '<span class="badge g">مفتوحة</span>' : ''}</b><small><span>${esc(x.cashier || x.admin || '')}</span><span>${esc(x.register)}</span><span>${dt(x.opened_at)}</span></small></span>
        <span class="end">${x.difference != null ? `<b class="${Math.abs(x.difference) > 0.0005 ? 'neg' : 'pos-plus'}">${x.difference > 0 ? '+' : ''}${money(x.difference)}</b><small>فرق الدرج</small>` : '<small>—</small>'}</span></button>`).join('')}</div>` : emptyState('لا توجد ورديات.', X.clock)}`;
    $('[data-reg]', v).onchange = e => { S.register = e.target.value.trim() || null; try { S.register ? localStorage.setItem('pos-register', S.register) : localStorage.removeItem('pos-register'); } catch (er) {} toast('تم الحفظ', 'ok'); go('shifts'); };
    $('[data-open]', v)?.addEventListener('submit', e => { e.preventDefault(); busy($('button', e.target), async () => { try { await Api.post('shifts/open', formData(e.target)); toast('تم فتح الوردية', 'ok'); go('shifts'); } catch (er) { fieldErrors(e.target, er); } }); });
    $$('[data-dr]', v).forEach(b => b.onclick = () => {
      const s = sheet({ title: b.textContent, body: `<form class="f">${fl('المبلغ', '<input name="amount" type="number" step="0.001" min="0" inputmode="decimal" required>')}${fl('السبب', '<input name="note" required maxlength="300" placeholder="مثال: فكة، مشتريات صغيرة">')}</form>`, foot: '<button class="btn" data-ok>تسجيل</button>' });
      $('[data-ok]', s.el).onclick = e => busy(e.target, async () => { try { await Api.post('shifts/drawer', { ...formData($('form', s.el)), type: b.dataset.dr }); toast('تم', 'ok'); s.close(); go('shifts'); } catch (er) { fieldErrors($('form', s.el), er); } });
    });
    $('[data-close]', v)?.addEventListener('click', async () => {
      const accs = S.can.see_cost && P.refs ? (await P.refs()).accounts.filter(a => a.kind !== 'cash') : [];
      const s = sheet({ title: 'إغلاق الوردية ' + sh.number, body: `<form class="f"><p class="muted">عُدّ الكاش في الدرج واكتب المبلغ. ${S.can.see_cost ? 'المتوقع: <b>' + money(sh.expected) + '</b>' : ''}</p>
        ${fl('الكاش الموجود فعلاً', '<input name="counted_cash" type="number" step="0.001" min="0" inputmode="decimal" required>')}<div data-diff></div>
        ${accs.length ? `<div class="f2">${fl('إيداع في حساب (اختياري)', `<select name="deposit_account_id"><option value="">بدون</option>${accs.map(a => `<option value="${a.id}">${esc(a.name)}</option>`).join('')}</select>`)}${fl('مبلغ الإيداع', '<input name="deposit_amount" type="number" step="0.001" min="0">')}</div>` : ''}
        ${fl('ملاحظة', '<input name="note" maxlength="500">')}</form>`, foot: '<button class="btn d" data-ok>إغلاق الوردية</button>' });
      const f = $('form', s.el);
      if (S.can.see_cost) f.counted_cash.oninput = () => { const d = (+f.counted_cash.value || 0) - sh.expected; $('[data-diff]', f).innerHTML = `<p class="${Math.abs(d) > 0.0005 ? 'neg' : 'pos-plus'}">الفرق: ${d > 0 ? '+' : ''}${money(d)}</p>`; };
      $('[data-ok]', s.el).onclick = e => busy(e.target, async () => {
        try { const r = await Api.post(`shifts/${sh.id}/close`, formData(f)); s.close(); toast(r.message + (r.difference !== undefined && Math.abs(r.difference) > 0.0005 ? ` — فرق ${money(r.difference)}` : ''), 'ok'); go('shifts'); } catch (er) { fieldErrors(f, er); }
      });
    });
    $('[data-day]', v)?.addEventListener('click', async () => {
      if (!await confirmBox('إغلاق اليوم: تُغلق كل الورديات المفتوحة (بالمتوقع) ويُرسل التقرير اليومي على واتساب إن كان مفعّلاً.', 'إغلاق اليوم')) return;
      try { const r = await Api.post('shifts/close-day', {}); toast(r.message, 'ok'); go('zreport'); } catch (e) { fail(e); }
    });
    $$('[data-sh]', v).forEach(b => b.onclick = async () => {
      const d = await Api.get('shifts/' + b.dataset.sh);
      const x = d.shift, sm = d.summary;
      sheet({ title: 'الوردية ' + x.number, wide: true, body: `<div class="kv"><div><span>الكاشير</span><b>${esc(x.cashier || x.admin || '')}</b></div><div><span>من</span><b>${dt(x.opened_at)}</b></div><div><span>إلى</span><b>${x.closed_at ? dt(x.closed_at) : 'مفتوحة'}</b></div></div>
        <div class="tot" style="margin-top:10px">${line('رصيد الفتح', x.opening_cash)}${line('المتوقع', x.expected_cash ?? x.expected)}${x.counted_cash != null ? line('المعدود', x.counted_cash) + line('الفرق', x.difference, 'big') : ''}</div>
        <div class="tot" style="margin-top:10px">${line('المبيعات', sm.sales.total)}${sm.methods.map(m => line(methodName(m.method), m.amount)).join('')}${line('الخصومات', sm.sales.discount)}${line('المرتجع', sm.sales.refunded)}</div>
` });
    });
  }

  // ===== الكاشيرية بالرمز (129، 130، 131) =====
  async function Cashiers(v, _, __, alive) {
    setTitle('الكاشيرية');
    const d = await Api.get('cashiers');
    if (!alive()) return;
    topBtn(`${I.plus}<span>كاشير</span>`, () => cashierForm(null, d));
    v.innerHTML = `<div class="card"><p class="small">${d.pin.required ? '✅ رمز PIN <b>إلزامي</b>: كل من يفتح نقطة البيع يدخل رمزه.' : 'رمز PIN اختياري الآن — فعّله من الإعدادات ليصبح إلزامياً.'} الخروج التلقائي بعد ${int(d.pin.idle_minutes)} دقيقة.</p>
      <p class="small muted">«كاشير» يرى البيع والفواتير والعملاء والوردية فقط ولا يرى التكلفة. «مشرف» يقدر يلغي الفواتير ويتجاوز البيع بأقل من التكلفة. «مدير» كل شيء (للمالك فقط).</p></div>
      ${d.cashiers.length ? `<div class="list">${d.cashiers.map(c => `<button class="li" data-c="${c.id}"><span class="th">${esc(c.name.charAt(0))}</span><span class="tx"><b>${esc(c.name)} ${c.is_active ? '' : '<span class="badge">موقوف</span>'}</b>
        <small><span>${esc(c.role_label)}</span>${c.admin ? `<span>مربوط بـ ${esc(c.admin)}</span>` : ''}${c.last_login_at ? `<span>آخر دخول ${dt(c.last_login_at)}</span>` : ''}</small></span></button>`).join('')}</div>` : emptyState('لا يوجد كاشيرية. أضف كاشيراً برمز من 4–6 أرقام.', X.shield)}
      <div class="row" style="margin-top:12px"><button class="btn o" data-go="activity">${X.log} سجل النشاط</button></div>`;
    $$('[data-c]', v).forEach(b => b.onclick = () => cashierForm(d.cashiers.find(c => c.id == b.dataset.c), d));
  }
  function cashierForm(c, d) {
    const s = sheet({ title: c ? 'تعديل ' + c.name : 'كاشير جديد', body: `<form class="f">${fl('الاسم', `<input name="name" required maxlength="100" value="${esc(c?.name || '')}">`)}
      ${fl(c ? 'رمز جديد (اتركه فارغاً للإبقاء)' : 'الرمز PIN', `<input name="pin" inputmode="numeric" pattern="\\d{4,6}" maxlength="6" autocomplete="off" ${c ? '' : 'required'}>`, 'من 4 إلى 6 أرقام، لا يتكرر بين الكاشيرية')}
      ${fl('الصلاحية', `<select name="role">${Object.entries(d.roles).map(([k, l]) => `<option value="${k}" ${k === (c?.role || 'cashier') ? 'selected' : ''}>${l}</option>`).join('')}</select>`)}
      ${fl('مربوط بحساب لوحة التحكم (اختياري)', `<select name="admin_id"><option value="">—</option>${d.admins.map(a => `<option value="${a.id}" ${a.id == c?.admin_id ? 'selected' : ''}>${esc(a.name)}</option>`).join('')}</select>`)}
      ${tgl('is_active', 'مفعّل', '', c ? c.is_active : true)}</form>`, foot: '<button class="btn" data-ok>حفظ</button>' });
    $('[data-ok]', s.el).onclick = e => busy(e.target, async () => {
      try { const r = await Api.post('cashiers', { ...formData($('form', s.el)), id: c?.id }); toast(r.message, 'ok'); s.close(); go('cashiers'); } catch (er) { fieldErrors($('form', s.el), er); }
    });
  }
  const DK = { total: 'المبلغ', amount: 'المبلغ', reason: 'السبب', name: 'الاسم', difference: 'الفرق', expected: 'المتوقع', counted: 'المعدود', phone: 'الجوال', body: '', opening_cash: 'رصيد الفتح' };
  const detailText = d => Object.entries(d || {}).filter(([k, val]) => k in DK && val !== null && typeof val !== 'object').map(([k, val]) => `<span>${DK[k] ? DK[k] + ': ' : ''}${esc(typeof val === 'number' ? money(val) : val)}</span>`).join('');
  async function Activity(v, _, __, alive) {
    setTitle('سجل نشاط نقطة البيع');
    let page = 1, alerts = false;
    v.innerHTML = `<div class="chips"><button class="chip on" data-a="">الكل</button><button class="chip" data-a="1">التنبيهات فقط</button></div><div data-list>${skeleton(8)}</div>`;
    const list = $('[data-list]', v);
    async function load(more) {
      if (!more) page = 1;
      const d = await Api.get('activity?' + qs({ page, alerts: alerts ? 1 : '' }));
      if (!alive()) return;
      const html = d.activity.map(a => `<div class="li"><span class="tx"><b>${a.alert ? '⚠️ ' : ''}${esc(a.label || a.action)}</b><small><span>${esc(a.who || '')}</span><span>${dt(a.at)}</span>${a.ref_type === 'sale' && a.ref_id ? `<a href="#sale/${a.ref_id}">فاتورة</a>` : ''}${detailText(a.details)}</small></span></div>`).join('');
      if (!more) list.innerHTML = d.activity.length ? `<div class="list">${html}</div>` : emptyState('لا يوجد نشاط.', X.log);
      else $('.list', list).insertAdjacentHTML('beforeend', html);
      pager(list, d, () => { page++; return load(true); });
    }
    $$('[data-a]', v).forEach(c => c.onclick = () => { $$('[data-a]', v).forEach(x => x.classList.toggle('on', x === c)); alerts = !!c.dataset.a; load().catch(fail); });
    await load();
  }

  P.view('sales', Sales); P.view('sale', Sale, { detail: true, top: 'sales' });
  P.view('customers', Customers); P.view('customer', Customer, { detail: true, top: 'customers' });
  P.view('shifts', Shifts); P.view('cashiers', Cashiers, { top: 'settings' }); P.view('activity', Activity, { detail: true, top: 'settings' });
  P.nav([
    { id: 'sales', label: 'الفواتير', ic: X.inv, cashier: true },
    { id: 'customers', label: 'العملاء والآجل', ic: X.users, cashier: true },
    { id: 'shifts', label: 'الوردية والدرج', ic: X.clock, cashier: true },
  ], 'sell');
})();
