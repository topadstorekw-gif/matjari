// نقطة البيع داخل لوحة التحكم — المرحلة 7: التوصيل والصيانة
// 140 لوحة التوصيل بالمنطقة، 157 التوصيل بموعد، 138 صفحة المندوب، 139 تسوية كاش المندوب، 141 «في الطريق»، 142 إثبات التسليم، 99 الصيانة + واتساب
// الواجهات: systempos/deliveries, couriers/{id}(+/settle), sales/{id}/out|proof|deliver, repairs(+/{id}, /status, /pay)
(function () {
  'use strict';
  const P = window.POS;
  const { $, $$, esc, money, int, dt, dOnly, today, icon, I, Api, qs, S, toast, fail, sheet, busy, fl, formData, fieldErrors, emptyState, skeleton, go, setTitle, topBtn, debounce } = P;
  const X = {
    map: icon('<path d="M9 4 3 6v14l6-2 6 2 6-2V4l-6 2z"/><path d="M9 4v14M15 6v14"/>'),
    tool: icon('<path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.4-.6-.6-2.4z"/>'),
    cash: icon('<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/>'),
  };
  const waOpen = r => { if (r?.wa_link) window.open(r.wa_link, '_blank'); };
  const ST = { waiting: ['بانتظار التجهيز', 'y'], ready: ['جاهز', 'g'], out: ['في الطريق', 'b'] };
  const tel = p => p ? `<a dir="ltr" href="tel:+${esc(p)}">+${esc(p)}</a>` : '';
  const maps = o => o.address ? `<a href="https://maps.google.com/?q=${encodeURIComponent((o.address || '') + ' ' + (o.area || '') + ' Kuwait')}" target="_blank" rel="noopener">الخريطة</a>` : '';

  // سطر طلب توصيل (مشترك بين لوحة التوصيل وصفحة المندوب)
  const row = (o, showCourier = true) => `<div class="li">
    <span class="tx"><b><span dir="ltr">${esc(o.number || '')}</span> · ${esc(o.customer || 'عميل')}</b>
      <small><span class="badge ${ST[o.status][1]}">${ST[o.status][0]}</span>${o.late ? '<span class="badge r">متأخر</span>' : o.today ? '<span class="badge y">اليوم</span>' : ''}
        ${o.date ? `<span>${dOnly(o.date)}</span>` : ''}${o.slot ? `<span>${esc(o.slot)}</span>` : ''}${showCourier && o.courier ? `<span>🚚 ${esc(o.courier)}</span>` : ''}${tel(o.phone)}</small>
      <small>${esc(o.address || '')}${o.area ? ' — <b>' + esc(o.area) + '</b>' : ''} ${maps(o)}</small><small class="muted">${esc((o.items || []).join('، '))}</small></span>
    <span class="end"><b>${money(o.total)}</b><small>${o.left > 0 ? `<span class="neg">يحصّل ${money(o.left)}</span>` : 'مدفوع'}</small>
      <span class="row" style="justify-content:flex-end;margin-top:6px;flex-wrap:nowrap">
        ${o.status !== 'out' ? `<button class="btn o sm" data-out="${o.id}">خرج</button>` : ''}<button class="btn g sm" data-dlv="${o.id}">تسليم</button><button class="btn o sm" data-go="sale/${o.id}">عرض</button></span></span></div>`;
  function bindRows(root, orders, reload) {
    orders.forEach(o => { o.kind = 'delivery'; });
    $$('[data-out]', root).forEach(b => b.onclick = () => P.sendOut(orders.find(o => o.id == b.dataset.out), reload));
    $$('[data-dlv]', root).forEach(b => b.onclick = () => P.deliverForm(orders.find(o => o.id == b.dataset.dlv), reload));
  }
  const grouped = orders => {
    const g = {};
    orders.forEach(o => (g[o.area || 'بدون منطقة'] ||= []).push(o));
    return Object.entries(g).map(([a, list]) => `<div class="sec-t">${X.map.replace('<svg', '<svg style="width:16px;height:16px"')} ${esc(a)} <small class="muted">${int(list.length)}</small></div><div class="list">${list.map(o => row(o)).join('')}</div>`).join('');
  };

  // ===== لوحة التوصيل (140، 157) =====
  async function Deliveries(v, _, __, alive) {
    setTitle('التوصيل');
    topBtn(`${I.plus}<span>طلب توصيل</span>`, () => go('sell'));
    let when = S.dlvWhen || 'today', courier = '';
    v.innerHTML = `<div class="chips">${[['today', 'اليوم وما قبله'], ['all', 'كل المواعيد']].map(([k, l]) => `<button class="chip ${k === when ? 'on' : ''}" data-w="${k}">${l}</button>`).join('')}</div>
      <div class="chips" data-cs></div><div data-list>${skeleton(5)}</div>`;
    const list = $('[data-list]', v);
    async function load() {
      const d = await Api.get('deliveries?' + qs({ date: when === 'today' ? today() : '', courier_id: courier }));
      if (!alive()) return;
      $('[data-cs]', v).innerHTML = [['', 'كل المناديب'], ['0', 'بدون مندوب'], ...d.couriers.map(c => [String(c.id), c.name])]
        .map(([k, l]) => `<button class="chip ${k === courier ? 'on' : ''}" data-c="${k}">${esc(l)}</button>`).join('');
      $$('[data-c]', v).forEach(c => c.onclick = () => { courier = c.dataset.c; load().catch(fail); });
      const left = d.orders.reduce((a, o) => a + o.left, 0);
      list.innerHTML = d.orders.length ? `<div class="grid" style="margin-bottom:10px"><div class="kpi"><span>طلبات</span><b>${int(d.orders.length)}</b><small>${int(d.areas.length)} منطقة</small></div>
          <div class="kpi"><span>في الطريق</span><b>${int(d.orders.filter(o => o.status === 'out').length)}</b><small>مع المناديب</small></div>
          <div class="kpi ${d.orders.some(o => o.late) ? 'bad' : ''}"><span>متأخر</span><b>${int(d.orders.filter(o => o.late).length)}</b><small>عن موعده</small></div>
          <div class="kpi"><span>للتحصيل</span><b>${money(left)}</b><small>د.ك عند الباب</small></div></div>${grouped(d.orders)}`
        : emptyState('لا توجد طلبات توصيل مفتوحة هنا.', X.map);
      bindRows(list, d.orders, () => load().catch(fail));
    }
    $$('[data-w]', v).forEach(c => c.onclick = () => { when = S.dlvWhen = c.dataset.w; $$('[data-w]', v).forEach(x => x.classList.toggle('on', x === c)); load().catch(fail); });
    await load();
  }

  // ===== صفحة المندوب + تسوية الكاش (138، 139) =====
  async function Courier(v, id, __, alive) {
    v.innerHTML = skeleton(4);
    const d = await Api.get('couriers/' + id);
    if (!alive()) return;
    const c = d.courier;
    setTitle(c.name);
    const canSettle = S.can.see_cost;
    const reload = () => go('courier/' + id);
    const left = d.orders.reduce((a, o) => a + o.left, 0);
    v.innerHTML = `<div class="grid">
        <div class="kpi"><span>طلبات معه</span><b>${int(d.orders.length)}</b><small>${int(d.orders.filter(o => o.status === 'out').length)} في الطريق</small></div>
        <div class="kpi"><span>سيحصّل</span><b>${money(left)}</b><small>د.ك من العملاء</small></div>
        <div class="kpi ${d.cash.total > 0 ? 'warn' : 'good'}"><span>كاش معه الآن</span><b>${money(d.cash.total)}</b><small>${int(d.cash.count)} طلب لم يُسلَّم</small></div>
        <div class="kpi"><span>رسوم التوصيل</span><b>${money(c.fee)}</b><small>${c.phone ? '+' + esc(c.phone) : ''}</small></div></div>
      <div class="row" style="margin:12px 0">${c.phone ? `<a class="btn o sm" href="tel:+${esc(c.phone)}">اتصال</a><a class="btn o sm" target="_blank" href="https://wa.me/${esc(c.phone)}">واتساب</a>` : ''}
        ${canSettle && d.cash.total > 0 ? `<button class="btn g sm" data-settle>${X.cash} تسوية الكاش (${money(d.cash.total)})</button>` : ''}</div>
      ${d.orders.length ? grouped(d.orders) : emptyState('لا توجد طلبات مفتوحة مع هذا المندوب.', X.map)}
      ${d.cash.rows.length ? `<div class="sec-t" style="margin-top:14px">كاش لم يُسلَّم</div><div class="list">${d.cash.rows.map(r => `<button class="li" data-go="sale/${r.sale_id}"><span class="tx"><b dir="ltr" style="text-align:start">${esc(r.number)}</b><small><span>${esc(r.customer || '')}</span><span>${dt(r.at)}</span></small></span><span class="end"><b>${money(r.amount)}</b></span></button>`).join('')}</div>` : ''}
      ${d.settlements.length ? `<div class="sec-t" style="margin-top:14px">التسويات السابقة</div><div class="list">${d.settlements.map(t => `<div class="li"><span class="tx"><b>${money(t.amount)} د.ك</b><small><span>${dt(t.at)}</span><span>${int(t.count)} طلب</span>${t.by ? `<span>${esc(t.by)}</span>` : ''}${t.note ? `<span>${esc(t.note)}</span>` : ''}</small></span>
        <span class="end">${t.diff ? `<b class="${t.diff < 0 ? 'neg' : 'pos-plus'}">${t.diff > 0 ? '+' : ''}${money(t.diff)}</b><small>فرق</small>` : '<small>مطابق ✓</small>'}</span></div>`).join('')}</div>` : ''}`;
    bindRows(v, d.orders, reload);
    $('[data-settle]', v)?.addEventListener('click', () => {
      const sh = sheet({ title: 'تسوية كاش ' + c.name, body: `<form class="f"><div class="pay-total"><span>المفروض أن يسلّم</span><b>${money(d.cash.total)}</b><small>د.ك</small></div>
        ${fl('المبلغ المستلم فعلاً', `<input name="amount" type="number" step="0.001" min="0" inputmode="decimal" value="${d.cash.total}">`)}${fl('ملاحظة', '<input name="note" maxlength="300">')}
        <p class="hint">المبلغ يدخل حساب الكاش، وأي عجز يُسجَّل ويصل تنبيهه للمالك.</p></form>`, foot: '<button class="btn g" data-ok>تأكيد الاستلام</button>' });
      $('[data-ok]', sh.el).onclick = e => busy(e.target, async () => {
        try { const r = await Api.post(`couriers/${id}/settle`, formData($('form', sh.el))); toast(r.message, r.diff < 0 ? 'err' : 'ok'); sh.close(); reload(); } catch (er) { fieldErrors($('form', sh.el), er); }
      });
    });
  }

  // ===== الصيانة (99) =====
  const RB = { received: 'y', checking: 'y', waiting_parts: 'r', repairing: 'b', ready: 'g', delivered: '', cancelled: '' };
  const PAY = '<option value="cash">كاش</option><option value="knet">كي نت</option><option value="card">بطاقة</option><option value="bank">تحويل بنكي</option><option value="link">رابط دفع</option>';
  function repairForm(r, done) {
    const sh = sheet({ title: r ? 'تعديل ' + r.number : 'استلام جهاز للصيانة', body: `<form class="f">
      <div class="f2">${fl('جوال العميل', `<input name="phone" type="tel" dir="ltr" inputmode="tel" required value="${esc(r?.phone || '')}">`)}${fl('اسم العميل', `<input name="name" maxlength="150" value="${esc(r?.customer || '')}">`)}</div>
      <div class="f2">${fl('الجهاز', `<input name="device" required maxlength="150" placeholder="مثال: iPhone 13 أسود" value="${esc(r?.device || '')}">`)}${fl('السيريال / IMEI', `<input name="serial" dir="ltr" maxlength="80" value="${esc(r?.serial || '')}">`)}</div>
      ${fl('المشكلة', `<textarea name="problem" required maxlength="1000" rows="3">${esc(r?.problem || '')}</textarea>`)}
      <div class="f2">${fl('الملحقات المستلمة', `<input name="accessories" maxlength="300" placeholder="شاحن، كفر…" value="${esc(r?.accessories || '')}">`)}${fl('رمز فتح الجهاز', `<input name="passcode" maxlength="60" value="${esc(r?.passcode || '')}">`)}</div>
      <div class="f2">${fl(r ? 'السعر النهائي' : 'السعر التقديري', `<input name="${r ? 'price' : 'estimate'}" type="number" step="0.001" min="0" inputmode="decimal" value="${r ? r.price : ''}">`)}${fl('موعد التسليم', `<input name="due_date" type="date" value="${esc(r?.due_date || '')}">`)}</div>
      <div class="f2">${fl('الفني', `<input name="technician" maxlength="120" value="${esc(r?.technician || '')}">`)}${r && r.parts_cost != null ? fl('تكلفة قطع الغيار', `<input name="parts_cost" type="number" step="0.001" min="0" inputmode="decimal" value="${r.parts_cost}">`) : ''}</div>
      ${fl('ملاحظات داخلية', `<input name="note" maxlength="1000" value="${esc(r?.note || '')}">`)}
      ${r ? '' : `<div class="f2">${fl('عربون (اختياري)', '<input name="dep" type="number" step="0.001" min="0" inputmode="decimal">')}${fl('طريقة الدفع', `<select name="dm">${PAY}</select>`)}</div>${P.tgl('notify', 'رسالة واتساب للعميل', 'تأكيد استلام الجهاز', true)}`}</form>`,
    foot: `<button class="btn g" data-ok>${r ? 'حفظ' : 'استلام الجهاز'}</button>` });
    $('[data-ok]', sh.el).onclick = e => busy(e.target, async () => {
      const f = $('form', sh.el);
      const d = formData(f);
      const body = { customer: { phone: d.phone, name: d.name }, device: d.device, serial: d.serial, problem: d.problem, accessories: d.accessories, passcode: d.passcode,
        due_date: d.due_date || null, technician: d.technician, note: d.note };
      try {
        let res;
        if (r) { if (d.price !== '') body.price = +d.price; if (d.parts_cost != null && d.parts_cost !== '') body.parts_cost = +d.parts_cost; res = await Api.put('repairs/' + r.id, body); }
        else { if (d.estimate !== '') body.estimate = +d.estimate; if (+d.dep > 0) body.deposit = { method: d.dm, amount: +d.dep }; body.notify = f.notify.checked; res = await Api.post('repairs', body); }
        toast(res.message, 'ok'); sh.close(); waOpen(res); done(res.repair);
      } catch (er) { fieldErrors(f, er); }
    });
  }

  async function Repairs(v, _, __, alive) {
    setTitle('الصيانة');
    topBtn(`${I.plus}<span>استلام جهاز</span>`, () => repairForm(null, r => go('repair/' + r.id)));
    let st = 'open', q = '';
    v.innerHTML = `<div class="toolbar"><label class="search">${I.search}<input type="search" placeholder="الرقم، العميل، الجوال، الجهاز، السيريال" data-q></label></div><div class="chips" data-st></div><div data-list>${skeleton(5)}</div>`;
    const list = $('[data-list]', v);
    async function load() {
      const d = await Api.get('repairs?' + qs({ status: st, q }));
      if (!alive()) return;
      const open = Object.entries(d.counts).filter(([k]) => !['delivered', 'cancelled'].includes(k)).reduce((a, [, n]) => a + n, 0);
      $('[data-st]', v).innerHTML = [['open', `المفتوحة (${open})`], ...Object.entries(d.statuses).map(([k, l]) => [k, `${l.replace(' ✅', '')} (${d.counts[k]})`]), ['all', 'الكل']]
        .map(([k, l]) => `<button class="chip ${k === st ? 'on' : ''}" data-s="${k}">${esc(l)}</button>`).join('');
      $$('[data-s]', v).forEach(c => c.onclick = () => { st = c.dataset.s; load().catch(fail); });
      list.innerHTML = d.repairs.length ? `<div class="list">${d.repairs.map(r => `<button class="li" data-go="repair/${r.id}"><span class="th">${X.tool}</span>
        <span class="tx"><b><span dir="ltr">${esc(r.number)}</span> · ${esc(r.device)}</b><small><span class="badge ${RB[r.status]}">${esc(r.status_label)}</span>${r.late ? '<span class="badge r">متأخر</span>' : ''}
          <span>${esc(r.customer || '')}</span>${r.due_date ? `<span>الموعد ${dOnly(r.due_date)}</span>` : ''}${r.technician ? `<span>🔧 ${esc(r.technician)}</span>` : ''}</small><small class="muted">${esc(r.problem)}</small></span>
        <span class="end"><b>${money(r.price)}</b><small>${r.left > 0 ? `<span class="neg">باقي ${money(r.left)}</span>` : r.price ? 'مدفوع' : '—'}</small></span></button>`).join('')}</div>`
        : emptyState('لا توجد أجهزة هنا. اضغط «استلام جهاز» لتسجيل جهاز للصيانة.', X.tool);
    }
    $('[data-q]', v).oninput = debounce(e => { q = e.target.value.trim(); load().catch(fail); }, 300);
    await load();
  }

  async function Repair(v, id, __, alive) {
    v.innerHTML = skeleton(4);
    const { repair: r, statuses } = await Api.get('repairs/' + id);
    if (!alive()) return;
    setTitle(r.number);
    const closed = ['delivered', 'cancelled'].includes(r.status);
    const reload = () => go('repair/' + id);
    v.innerHTML = `<div class="card"><h3>${X.tool} ${esc(r.device)} <span class="badge ${RB[r.status]}">${esc(r.status_label)}</span></h3>
        <div class="kv"><div><span>العميل</span><b>${esc(r.customer || '—')}</b></div><div><span>الجوال</span><b>${tel(r.phone) || '—'}</b></div>
          ${r.serial ? `<div><span>السيريال</span><b dir="ltr">${esc(r.serial)}</b></div>` : ''}${r.accessories ? `<div><span>الملحقات</span><b>${esc(r.accessories)}</b></div>` : ''}
          ${r.passcode ? `<div><span>رمز الفتح</span><b dir="ltr">${esc(r.passcode)}</b></div>` : ''}${r.technician ? `<div><span>الفني</span><b>${esc(r.technician)}</b></div>` : ''}
          ${r.due_date ? `<div><span>موعد التسليم</span><b class="${r.late ? 'neg' : ''}">${dOnly(r.due_date)}</b></div>` : ''}<div><span>تاريخ الاستلام</span><b>${dt(r.at)}</b></div></div>
        <p style="margin-top:10px"><b>المشكلة:</b> ${esc(r.problem)}</p>${r.note ? `<p class="muted small">${esc(r.note)}</p>` : ''}</div>
      <div class="card" style="margin-top:12px"><div class="kv"><div><span>${r.estimate != null && !r.price ? 'التقديري' : 'السعر'}</span><b>${money(r.price || r.estimate || 0)}</b></div>
        <div><span>المدفوع</span><b>${money(r.paid)}</b></div><div><span>المتبقي</span><b class="${r.left > 0 ? 'neg' : ''}">${money(r.left)}</b></div>
        ${r.parts_cost != null ? `<div><span>قطع الغيار</span><b>${money(r.parts_cost)}</b></div><div><span>الربح</span><b>${money(r.price - r.parts_cost)}</b></div>` : ''}</div>
        <div class="row" style="margin-top:12px">${closed ? '' : `<button class="btn g sm" data-stt>تغيير الحالة</button>`}<button class="btn o sm" data-pay>+ دفعة</button>
          <button class="btn o sm" data-ed>تعديل</button>${r.phone ? `<a class="btn o sm" target="_blank" href="https://wa.me/${esc(r.phone)}?text=${encodeURIComponent(r.wa_text)}">واتساب</a>` : ''}<button class="btn o sm" data-print>طباعة الإيصال</button></div></div>
      <div class="sec-t" style="margin-top:14px">السجل</div><div class="list">${r.logs.map(l => `<div class="li"><span class="tx"><b>${l.label ? esc(l.label) : l.amount != null ? `دفعة ${money(l.amount)} (${esc(P.methodName ? P.methodName(l.method) : l.method)})` : ''}</b>
        <small><span>${dt(l.at)}</span>${l.by ? `<span>${esc(l.by)}</span>` : ''}${l.note && l.label ? `<span>${esc(l.note)}</span>` : ''}${l.notified ? '<span>✓ واتساب</span>' : ''}</small></span></div>`).join('')}</div>`;
    $('[data-ed]', v).onclick = () => repairForm(r, reload);
    $('[data-pay]', v).onclick = () => {
      const sh = sheet({ title: 'دفعة — ' + r.number, body: `<form class="f"><div class="f2">${fl('المبلغ', `<input name="amount" type="number" step="0.001" min="0" inputmode="decimal" value="${r.left || ''}">`)}${fl('طريقة الدفع', `<select name="method">${PAY}</select>`)}</div></form>`, foot: '<button class="btn g" data-ok>تسجيل</button>' });
      $('[data-ok]', sh.el).onclick = e => busy(e.target, async () => { try { const x = await Api.post(`repairs/${id}/pay`, formData($('form', sh.el))); toast(x.message, 'ok'); sh.close(); reload(); } catch (er) { fieldErrors($('form', sh.el), er); } });
    };
    $('[data-stt]', v)?.addEventListener('click', () => {
      const sh = sheet({ title: 'حالة ' + r.number, body: `<form class="f">${fl('الحالة الجديدة', `<select name="status">${Object.entries(statuses).filter(([k]) => k !== r.status).map(([k, l]) => `<option value="${k}" ${k === (r.status === 'ready' ? 'delivered' : 'ready') ? 'selected' : ''}>${esc(l)}</option>`).join('')}</select>`)}
        <div data-pr>${fl('السعر النهائي', `<input name="price" type="number" step="0.001" min="0" inputmode="decimal" value="${r.price || r.estimate || ''}">`)}</div>
        <div class="f2" data-pp>${fl('المبلغ المحصّل الآن', `<input name="amount" type="number" step="0.001" min="0" inputmode="decimal" value="${r.left || ''}">`)}${fl('طريقة الدفع', `<select name="method">${PAY}</select>`)}</div>
        ${fl('ملاحظة للعميل (اختياري)', '<input name="note" maxlength="500">')}${P.tgl('notify', 'رسالة واتساب للعميل بالحالة', '', true)}</form>`, foot: '<button class="btn g" data-ok>تحديث</button>' });
      const f = $('form', sh.el);
      const sync = () => { const s = f.status.value; $('[data-pr]', f).hidden = !['ready', 'delivered'].includes(s); $('[data-pp]', f).hidden = s !== 'delivered'; };
      f.status.onchange = sync; sync();
      $('[data-ok]', sh.el).onclick = e => busy(e.target, async () => {
        const d = formData(f);
        const body = { status: d.status, note: d.note, notify: f.notify.checked };
        if (!$('[data-pr]', f).hidden && d.price !== '') body.price = +d.price;
        if (!$('[data-pp]', f).hidden && +d.amount > 0) body.payment = { method: d.method, amount: +d.amount };
        try { const x = await Api.post(`repairs/${id}/status`, body); toast(x.message, 'ok'); sh.close(); waOpen(x); reload(); } catch (er) { fieldErrors(f, er); }
      });
    });
    $('[data-print]', v).onclick = () => {
      const w = window.open('', '_blank', 'width=420,height=640');
      if (!w) return toast('اسمح بالنوافذ المنبثقة للطباعة', 'err');
      w.document.write(`<!doctype html><html dir="rtl"><head><meta charset="utf-8"><title>${esc(r.number)}</title><style>body{font-family:system-ui,Tahoma;margin:16px;font-size:14px}h2{margin:0 0 6px}td{padding:4px 0;vertical-align:top}td:first-child{color:#666;width:38%}.n{font-size:22px;font-weight:800;direction:ltr;text-align:center;border:2px dashed #000;padding:8px;margin:10px 0}</style></head><body>
        <h2>${esc(S.boot.store?.name || '')}</h2><div>إيصال استلام جهاز للصيانة</div><div class="n">${esc(r.number)}</div><table>
        <tr><td>العميل</td><td>${esc(r.customer || '')} ${r.phone ? '+' + esc(r.phone) : ''}</td></tr><tr><td>الجهاز</td><td>${esc(r.device)}</td></tr>${r.serial ? `<tr><td>السيريال</td><td dir="ltr">${esc(r.serial)}</td></tr>` : ''}
        <tr><td>المشكلة</td><td>${esc(r.problem)}</td></tr>${r.accessories ? `<tr><td>الملحقات</td><td>${esc(r.accessories)}</td></tr>` : ''}<tr><td>التاريخ</td><td>${dt(r.at)}</td></tr>
        ${r.due_date ? `<tr><td>موعد التسليم</td><td>${dOnly(r.due_date)}</td></tr>` : ''}<tr><td>${r.price ? 'السعر' : 'التقديري'}</td><td>${money(r.price || r.estimate || 0)} د.ك</td></tr><tr><td>المدفوع</td><td>${money(r.paid)} د.ك</td></tr></table>
        <p style="margin-top:18px">توقيع العميل: ____________</p><script>print()<\/script></body></html>`);
      w.document.close();
    };
  }

  P.view('deliveries', Deliveries); P.view('courier', Courier, { detail: true, top: 'couriers' });
  P.view('repairs', Repairs); P.view('repair', Repair, { detail: true, top: 'repairs' });
  P.nav([{ id: 'deliveries', label: 'التوصيل', ic: X.map, cashier: true }], 'pickups');
  P.nav([{ id: 'repairs', label: 'الصيانة', ic: X.tool, cashier: true }], 'deliveries');
})();
