// نقطة البيع داخل لوحة التحكم — المرحلة 7: التوصيل
// 140 لوحة التوصيل بالمنطقة، 157 التوصيل بموعد، 138 صفحة المندوب، 139 تسوية كاش المندوب، 141 «في الطريق»، 142 إثبات التسليم
// الواجهات: systempos/deliveries, couriers/{id}(+/settle), sales/{id}/out|proof|deliver
(function () {
  'use strict';
  const P = window.POS;
  const { $, $$, esc, money, int, dt, dOnly, today, icon, I, Api, qs, S, toast, fail, sheet, busy, fl, formData, fieldErrors, emptyState, skeleton, go, setTitle, topBtn } = P;
  const X = {
    map: icon('<path d="M9 4 3 6v14l6-2 6 2 6-2V4l-6 2z"/><path d="M9 4v14M15 6v14"/>'),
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

  P.view('deliveries', Deliveries); P.view('courier', Courier, { detail: true, top: 'couriers' });
  P.nav([{ id: 'deliveries', label: 'التوصيل', ic: X.map, cashier: true }], 'pickups');
})();
