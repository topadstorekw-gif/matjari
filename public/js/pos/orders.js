// نقطة البيع داخل لوحة التحكم — المرحلة 4: الاستلام والتوصيل (137، 199، 200، 201)، عروض الأسعار (86)، المناديب (138)،
// تغيير الأسعار بالجملة مع التراجع (66، 67)، ملصقات الرف بـ QR (97)، وإجراءات الطلب المفتوح في صفحة الفاتورة (59، 101)
// الواجهات: systempos/pickups, quotes, couriers, sales/{id}/deposit|ready|deliver, pickups/online/{id}/ready|picked, prices/*, labels/shelf
(function () {
  'use strict';
  const P = window.POS;
  const { $, $$, esc, money, int, dt, dOnly, icon, I, Api, qs, S, toast, fail, sheet, confirmBox, fieldErrors, busy, fl, formData, emptyState, skeleton, go, setTitle, topBtn, pickProduct } = P;
  const X = {
    box: icon('<path d="m12 3 8 4.5v9L12 21l-8-4.5v-9z"/><path d="m4 7.5 8 4.5 8-4.5M12 12v9"/>'),
    truck: icon('<path d="M2 7h12v9H2zM14 10h4l3 3v3h-7z"/><circle cx="6.5" cy="17.5" r="1.8"/><circle cx="17.5" cy="17.5" r="1.8"/>'),
    doc: icon('<path d="M6 3h9l4 4v14H6z"/><path d="M14 3v5h5M9 13h7M9 17h5"/>'),
    pct: icon('<path d="M19 5 5 19"/><circle cx="7" cy="7" r="2.5"/><circle cx="17" cy="17" r="2.5"/>'),
    qr: icon('<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zM20 14v.01M14 20h.01M17 17h4v4h-4"/>'),
    user: icon('<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>'),
  };
  const payMethods = '<option value="cash">كاش</option><option value="knet">كي نت</option><option value="card">بطاقة</option><option value="bank">تحويل بنكي</option><option value="link">رابط دفع</option>';
  const stBadge = st => `<span class="badge ${st === 'ready' ? 'g' : st === 'delivered' ? 'b' : 'y'}">${{ waiting: 'بانتظار التجهيز', ready: 'جاهز', delivered: 'تم التسليم' }[st] || esc(st || '')}</span>`;
  const waOpen = r => { if (r.wa_link) window.open(r.wa_link, '_blank'); };

  // ===== إجراءات الطلب المفتوح =====
  function depositForm(s, done) {
    const left = s.left ?? (s.total - s.paid);
    const sh = sheet({ title: 'دفعة / عربون — ' + s.number, body: `<form class="f"><div class="pay-total"><span>المتبقي</span><b>${money(left)}</b><small>د.ك</small></div>
      <div class="f2">${fl('المبلغ', `<input name="amount" type="number" step="0.001" min="0" inputmode="decimal" value="${left}">`)}${fl('طريقة الدفع', `<select name="method">${payMethods}</select>`)}</div></form>`,
    foot: '<button class="btn g" data-ok>تسجيل الدفعة</button>' });
    $('[data-ok]', sh.el).onclick = e => busy(e.target, async () => {
      const d = formData($('form', sh.el));
      try { const r = await Api.post(`sales/${s.id}/deposit`, { payments: [{ method: d.method, amount: +d.amount }] }); toast(r.message, 'ok'); sh.close(); done(); } catch (er) { fieldErrors($('form', sh.el), er); }
    });
  }
  // التسليم: تحصيل الباقي + إثبات التسليم (142: اسم المستلم، صورة، توقيع) + كاش مع المندوب حتى التسوية (139)
  function deliverForm(s, done) {
    const left = s.left ?? (s.total - s.paid);
    const dlv = s.kind === 'delivery';
    const hasCourier = dlv && (s.courier_id || s.courier);
    const sh = sheet({ title: 'تسليم ' + s.number, body: `<form class="f">${left > 0 ? `<div class="pay-total"><span>المتبقي على العميل</span><b>${money(left)}</b><small>د.ك</small></div>
      <div class="f2">${fl('المبلغ المحصّل الآن', `<input name="amount" type="number" step="0.001" min="0" inputmode="decimal" value="${left}">`)}${fl('طريقة الدفع', `<select name="method">${payMethods}</select>`)}</div>
      ${hasCourier ? P.tgl('courier_cash', 'الكاش مع المندوب', 'لا يدخل الدرج حتى يسلّمه المندوب من صفحته («تسوية»).', true) : ''}
      <p class="hint">إذا حصّلت أقل من المتبقي يُسجَّل الباقي آجلاً على العميل.</p>` : '<p>المبلغ مدفوع بالكامل. تأكيد تسليم الطلب للعميل؟</p>'}
      ${dlv ? `<details class="pz-det" ${s.proof ? '' : 'open'}><summary>إثبات التسليم (اختياري)</summary>
        ${fl('اسم المستلم', `<input name="pname" maxlength="120" value="${esc(s.proof?.name || s.customer?.name || (typeof s.customer === 'string' ? s.customer : '') || '')}">`)}
        ${fl('صورة التسليم', '<input name="photo" type="file" accept="image/*" capture="environment">')}
        <div class="fl"><span>توقيع المستلم</span><canvas class="sig" width="600" height="200"></canvas><button type="button" class="btn o sm" data-clr>مسح التوقيع</button></div></details>` : ''}</form>`,
    foot: '<button class="btn g" data-ok>تم التسليم</button>' });
    const cv = $('canvas.sig', sh.el);
    let signed = false;
    if (cv) {
      const cx = cv.getContext('2d'); cx.lineWidth = 3; cx.lineCap = 'round'; cx.strokeStyle = '#111'; cx.fillStyle = '#fff'; cx.fillRect(0, 0, cv.width, cv.height);
      let down = false;
      const pt = e => { const r = cv.getBoundingClientRect(); return [(e.clientX - r.left) * cv.width / r.width, (e.clientY - r.top) * cv.height / r.height]; };
      cv.onpointerdown = e => { down = true; cv.setPointerCapture(e.pointerId); cx.beginPath(); cx.moveTo(...pt(e)); };
      cv.onpointermove = e => { if (!down) return; cx.lineTo(...pt(e)); cx.stroke(); signed = true; };
      cv.onpointerup = cv.onpointercancel = () => { down = false; };
      $('[data-clr]', sh.el).onclick = () => { cx.fillStyle = '#fff'; cx.fillRect(0, 0, cv.width, cv.height); signed = false; };
    }
    $('[data-ok]', sh.el).onclick = e => busy(e.target, async () => {
      const f = $('form', sh.el);
      const d = formData(f);
      const payments = left > 0 && +d.amount > 0 ? [{ method: d.method, amount: +d.amount }] : [];
      try {
        if (dlv && (d.pname || f.photo?.files[0] || signed)) {
          const fd = new FormData();
          if (d.pname) fd.append('name', d.pname);
          if (f.photo?.files[0]) fd.append('photo', f.photo.files[0]);
          if (signed) fd.append('signature', await new Promise(r => cv.toBlob(r, 'image/png')), 'signature.png');
          await Api.post(`sales/${s.id}/proof`, fd);
        }
        const r = await Api.post(`sales/${s.id}/deliver`, { payments, courier_cash: !!(hasCourier && f.courier_cash?.checked && d.method === 'cash') });
        toast(r.message, 'ok'); sh.close(); done(r.sale);
      } catch (er) { fieldErrors(f, er); }
    });
  }
  P.deliverForm = deliverForm;
  async function markReady(id, online, done) {
    try { const r = await Api.post(online ? `pickups/online/${id}/ready` : `sales/${id}/ready`, { notify: true }); toast(r.message, 'ok'); waOpen(r); done(); } catch (e) { fail(e); }
  }
  // خرج مع المندوب (141): اختيار المندوب إن لم يُحدد + واتساب «في الطريق» للعميل + تفاصيل الطلب للمندوب
  async function sendOut(s, done) {
    const cs = (await Api.get('couriers')).couriers.filter(c => c.is_active);
    if (!cs.length) return toast('أضف مندوباً أولاً من «المناديب».', 'err');
    const cur = s.courier_id || s.courier?.id || '';
    const sh = sheet({ title: 'خرج للتوصيل — ' + s.number, body: `<form class="f">${fl('المندوب', `<select name="courier_id">${cs.map(c => `<option value="${c.id}" ${c.id == cur ? 'selected' : ''}>${esc(c.name)}</option>`).join('')}</select>`)}
      ${P.tgl('notify', 'رسالة «المندوب في الطريق» للعميل', 'واتساب', true)}${P.tgl('tocourier', 'إرسال تفاصيل الطلب للمندوب', 'يفتح واتساب المندوب', false)}</form>`, foot: '<button class="btn g" data-ok>خرج مع المندوب</button>' });
    $('[data-ok]', sh.el).onclick = e => busy(e.target, async () => {
      const f = $('form', sh.el);
      try {
        const r = await Api.post(`sales/${s.id}/out`, { courier_id: +f.courier_id.value, notify: f.notify.checked });
        toast(r.message, 'ok'); sh.close(); waOpen(r);
        if (f.tocourier.checked && r.courier_link) window.open(r.courier_link, '_blank');
        done();
      } catch (er) { fieldErrors(f, er); }
    });
  }
  P.sendOut = sendOut;
  // تحويل عرض السعر لفاتورة: يُفتح في شاشة البيع بنفس الأصناف
  function convertQuote(s) {
    if (!P.repeatSale) return toast('افتح شاشة البيع أولاً', 'err');
    P.repeatSale({ ...s, items: s.items.map(i => ({ ...i, returned_qty: 0 })) });
  }

  // صفحة الفاتورة: بطاقة الطلب المفتوح + أزراره
  P.hooks.sale.push((v, s) => {
    if (!s.pickup_status && s.kind === 'sale') return;
    const open = s.status === 'open';
    const d = s.delivery || {};
    const card = document.createElement('div');
    card.className = 'card';
    card.innerHTML = `<h3>${s.kind === 'delivery' ? X.truck : s.kind === 'quote' ? X.doc : X.box} ${esc(s.kind_label || '')} ${s.kind !== 'quote' && s.pickup_status ? stBadge(s.pickup_status) : ''}</h3>
      <div class="kv">${s.kind !== 'quote' ? `<div><span>المدفوع</span><b>${money(s.paid)}</b></div><div><span>المتبقي</span><b class="${s.left > 0 ? 'neg' : ''}">${money(s.left || 0)}</b></div>` : ''}
        ${s.due_date ? `<div><span>${s.kind === 'quote' ? 'صالح حتى' : 'الموعد'}</span><b>${dOnly(s.due_date)}</b></div>` : ''}
        ${s.kind === 'delivery' ? `<div><span>رسوم التوصيل</span><b>${money(s.delivery_fee)}</b></div><div><span>المندوب</span><b>${esc(s.courier?.name || '—')}</b></div>` : ''}
        ${s.converted_to ? `<div><span>تحوّل إلى</span><b><a href="#pos/sale/${s.converted_to.id}">${esc(s.converted_to.number)}</a></b></div>` : ''}
        ${s.converted_from ? `<div><span>من عرض السعر</span><b><a href="#pos/sale/${s.converted_from.id}">${esc(s.converted_from.number)}</a></b></div>` : ''}</div>
      ${s.kind === 'delivery' && d.address ? `<p style="margin-top:10px">${esc(d.address)}${d.area ? ' — ' + esc(d.area) : ''}${d.slot ? ` <span class="badge">${esc(d.slot)}</span>` : ''}${d.phone ? ` <a dir="ltr" href="tel:+${esc(d.phone)}">+${esc(d.phone)}</a>` : ''}</p>` : ''}
      ${s.out_at ? `<p class="muted small">🚚 خرج مع المندوب ${dt(s.out_at)}</p>` : ''}
      ${s.proof ? `<div class="proof"><b>إثبات التسليم</b>${s.proof.name ? `<span>المستلم: ${esc(s.proof.name)}</span>` : ''}
        <div class="row">${s.proof.photo ? `<a href="${esc(s.proof.photo)}" target="_blank"><img src="${esc(s.proof.photo)}" alt="صورة التسليم"></a>` : ''}${s.proof.signature ? `<img class="sg" src="${esc(s.proof.signature)}" alt="التوقيع">` : ''}</div></div>` : ''}
      ${open ? `<div class="row" style="margin-top:12px">
        ${s.kind === 'quote' ? '<button class="btn g sm" data-conv>تحويل لفاتورة</button>' : `
        ${s.left > 0 ? '<button class="btn o sm" data-dep>+ دفعة / عربون</button>' : ''}
        ${s.pickup_status === 'waiting' || (s.kind === 'delivery' && !s.out_at) ? `<button class="btn o sm" data-ready>${s.kind === 'delivery' ? 'خرج للتوصيل' : 'جاهز للاستلام'} + واتساب</button>` : ''}
        <button class="btn g sm" data-del>تم التسليم</button>`}</div>` : ''}`;
    const bar = $('.actbar', v);
    bar ? bar.before(card) : v.appendChild(card);
    const again = () => go('sale/' + s.id);
    $('[data-dep]', card)?.addEventListener('click', () => depositForm(s, again));
    $('[data-ready]', card)?.addEventListener('click', e => s.kind === 'delivery' ? sendOut(s, again) : busy(e.currentTarget, () => markReady(s.id, false, again)));
    $('[data-del]', card)?.addEventListener('click', () => deliverForm(s, again));
    $('[data-conv]', card)?.addEventListener('click', () => convertQuote(s));
  });

  // ===== الاستلام والتوصيل: طلبات المحل المفتوحة + طلبات الموقع «استلام من المحل» =====
  async function Pickups(v, _, __, alive) {
    setTitle('الاستلام والتوصيل');
    topBtn(`${I.plus}<span>طلب جديد</span>`, () => go('sell'));
    let st = 'all', kind = '';
    const KINDS = [['', 'الكل'], ['later', 'استلام لاحقاً'], ['reserve', 'حجوزات'], ['delivery', 'توصيل'], ['special', 'طلبات خاصة'], ['online', 'أونلاين']];
    v.innerHTML = `<div class="grid" data-k>${'<div class="kpi skel" style="height:78px"></div>'.repeat(4)}</div>
      <div class="chips" style="margin-top:12px">${[['all', 'الكل'], ['waiting', 'بانتظار التجهيز'], ['ready', 'جاهز']].map(([k, l]) => `<button class="chip ${k === st ? 'on' : ''}" data-st="${k}">${l}</button>`).join('')}</div>
      <div class="chips">${KINDS.map(([k, l]) => `<button class="chip ${k === kind ? 'on' : ''}" data-kd="${k}">${l}</button>`).join('')}</div><div data-list>${skeleton(5)}</div>`;
    const list = $('[data-list]', v);
    async function load() {
      const d = await Api.get('pickups?' + qs({ status: st, kind }));
      if (!alive()) return;
      const c = d.counts;
      $('[data-k]', v).innerHTML = `<div class="kpi ${c.waiting ? 'warn' : ''}"><span>بانتظار التجهيز</span><b>${int(c.waiting)}</b><small>طلب</small></div>
        <div class="kpi good"><span>جاهز للاستلام</span><b>${int(c.ready)}</b><small>طلب</small></div>
        <div class="kpi ${c.late ? 'bad' : ''}"><span>متأخر عن موعده</span><b>${int(c.late)}</b><small>طلب</small></div>
        <div class="kpi"><span>عرابين محصّلة</span><b>${money(c.deposits)}</b><small>د.ك (التزام حتى التسليم)</small></div>`;
      list.innerHTML = d.orders.length ? `<div class="list">${d.orders.map(o => `<div class="li">
          <span class="tx"><b>${esc(o.number || '')} · ${esc(o.customer || 'عميل')}</b><small><span class="badge ${o.src === 'online' ? 'b' : ''}">${esc(o.kind_label)}</span>${stBadge(o.pickup_status)}${o.late ? '<span class="badge r">متأخر</span>' : ''}
            ${o.due_date ? `<span>الموعد ${dOnly(o.due_date)}</span>` : ''}${o.courier ? `<span>${X.truck.replace('<svg', '<svg style="width:14px;height:14px"')} ${esc(o.courier)}</span>` : ''}${o.phone ? `<span dir="ltr">+${esc(o.phone)}</span>` : ''}</small>
            <small>${esc((o.items || []).join('، '))}</small>${o.delivery?.address ? `<small>${esc(o.delivery.address)}${o.delivery.area ? ' — ' + esc(o.delivery.area) : ''}</small>` : ''}</span>
          <span class="end"><b>${money(o.total)}</b><small>${o.left > 0 ? `<span class="neg">باقي ${money(o.left)}</span>` : 'مدفوع'}</small>
            <span class="row" style="justify-content:flex-end;margin-top:6px;flex-wrap:nowrap">
              ${o.pickup_status === 'waiting' ? `<button class="btn o sm" data-ready="${o.src}:${o.id}">${o.kind === 'delivery' ? 'خرج' : 'جاهز'}</button>` : ''}
              <button class="btn g sm" data-done="${o.src}:${o.id}">تسليم</button>
              ${o.src === 'pos' ? `<button class="btn o sm" data-go="sale/${o.id}">عرض</button>` : `<a class="btn o sm" href="#orders/${o.id}">عرض</a>`}</span></span></div>`).join('')}</div>`
        : emptyState('لا توجد طلبات مفتوحة هنا.', X.box);
      $$('[data-ready]', list).forEach(b => b.onclick = () => {
        const [src, id] = b.dataset.ready.split(':');
        const o = d.orders.find(x => x.src === src && String(x.id) === id);
        if (o.kind === 'delivery') return sendOut({ ...o, id: +id }, load);
        busy(b, () => markReady(id, src === 'online', load));
      });
      $$('[data-done]', list).forEach(b => b.onclick = async () => {
        const [src, id] = b.dataset.done.split(':');
        const o = d.orders.find(x => x.src === src && String(x.id) === id);
        if (src === 'online') {
          if (!await confirmBox(`تسليم الطلب ${esc(o.number)} للعميل؟ ${o.left > 0 ? `<br>يُحصَّل ${money(o.left)} د.ك (الدفع عند الاستلام).` : ''}`, 'تم التسليم')) return;
          busy(b, async () => { try { const r = await Api.post(`pickups/online/${id}/picked`, {}); toast(r.message, 'ok'); load(); } catch (e) { fail(e); } });
        } else deliverForm({ ...o, id: +id }, () => load());
      });
    }
    $$('[data-st]', v).forEach(c => c.onclick = () => { st = c.dataset.st; $$('[data-st]', v).forEach(x => x.classList.toggle('on', x === c)); load().catch(fail); });
    $$('[data-kd]', v).forEach(c => c.onclick = () => { kind = c.dataset.kd; $$('[data-kd]', v).forEach(x => x.classList.toggle('on', x === c)); load().catch(fail); });
    await load();
  }

  // ===== عروض الأسعار =====
  async function Quotes(v, _, __, alive) {
    setTitle('عروض الأسعار');
    topBtn(`${I.plus}<span>عرض سعر</span>`, () => go('sell'));
    v.innerHTML = `<div class="toolbar"><label class="search">${I.search}<input type="search" placeholder="رقم العرض أو اسم العميل" data-q></label></div><div data-list>${skeleton(5)}</div>`;
    const list = $('[data-list]', v);
    let q = '';
    async function load() {
      const d = await Api.get('quotes?' + qs({ q }));
      if (!alive()) return;
      list.innerHTML = d.quotes.length ? `<div class="list">${d.quotes.map(x => `<button class="li" data-go="sale/${x.id}"><span class="tx"><b>${esc(x.number)} · ${esc(x.customer || 'بدون عميل')}</b>
        <small>${x.converted ? `<span class="badge g">تحوّل إلى ${esc(x.converted.number)}</span>` : x.void ? '<span class="badge r">ملغى</span>' : x.expired ? '<span class="badge r">منتهي</span>' : '<span class="badge y">مفتوح</span>'}
        ${x.valid_until ? `<span>صالح حتى ${dOnly(x.valid_until)}</span>` : ''}<span>${dt(x.at)}</span></small></span><span class="end"><b>${money(x.total)}</b><small>د.ك</small></span></button>`).join('')}</div>`
        : emptyState('لا توجد عروض أسعار. أنشئ عرضاً من شاشة البيع ← الدفع ← «عرض سعر».', X.doc);
    }
    $('[data-q]', v).oninput = P.debounce(e => { q = e.target.value.trim(); load().catch(fail); }, 300);
    await load();
  }

  // ===== المناديب =====
  function courierForm(c, done) {
    const sh = sheet({ title: c ? 'تعديل المندوب' : 'مندوب جديد', body: `<form class="f">${fl('الاسم', `<input name="name" required maxlength="120" value="${esc(c?.name || '')}">`)}
      <div class="f2">${fl('الجوال', `<input name="phone" type="tel" dir="ltr" inputmode="tel" value="${esc(c?.phone || '')}">`)}${fl('رسوم التوصيل الافتراضية', `<input name="fee" type="number" step="0.001" min="0" inputmode="decimal" value="${c?.fee ?? ''}">`)}</div>
      ${P.tgl('is_active', 'فعّال', 'المندوب الموقوف لا يظهر في شاشة البيع.', c ? c.is_active : true)}</form>`, foot: '<button class="btn" data-ok>حفظ</button>' });
    $('[data-ok]', sh.el).onclick = e => busy(e.target, async () => {
      try { const r = await Api.post('couriers', { ...formData($('form', sh.el)), id: c?.id }); toast(r.message, 'ok'); sh.close(); done(); } catch (er) { fieldErrors($('form', sh.el), er); }
    });
  }
  async function Couriers(v, _, __, alive) {
    setTitle('المناديب');
    const canEdit = S.can.edit_products;
    if (canEdit) topBtn(`${I.plus}<span>مندوب</span>`, () => courierForm(null, () => go('couriers')));
    v.innerHTML = skeleton(4);
    const d = await Api.get('couriers');
    if (!alive()) return;
    v.innerHTML = d.couriers.length ? `<div class="list">${d.couriers.map(c => `<div class="li"><span class="th">${X.user}</span><span class="tx"><b>${esc(c.name)} ${c.is_active ? '' : '<span class="badge">موقوف</span>'}</b>
      <small>${c.phone ? `<a dir="ltr" href="tel:+${esc(c.phone)}">+${esc(c.phone)}</a>` : ''}<span>رسوم ${money(c.fee)}</span></small></span>
      <span class="end"><b>${int(c.open)} طلب</b><small>${c.to_collect > 0 ? "للتحصيل " + money(c.to_collect) : "—"}${c.cash > 0 ? ` · <span class="neg">معه كاش ${money(c.cash)}</span>` : ""}</small><button class="btn o sm" data-go="courier/${c.id}" style="margin-top:6px">صفحة المندوب</button>${canEdit ? `<button class="btn o sm" data-ed="${c.id}" style="margin-top:6px">تعديل</button>` : ''}</span></div>`).join('')}</div>
      <p class="hint" style="margin-top:10px">الطلبات المفتوحة مع كل مندوب تظهر في «الاستلام والتوصيل».</p>`
      : emptyState('لا يوجد مناديب بعد. أضف المندوب ليظهر في شاشة البيع عند اختيار «توصيل».', X.truck);
    $$('[data-ed]', v).forEach(b => b.onclick = () => courierForm(d.couriers.find(c => c.id == b.dataset.ed), () => go('couriers')));
  }

  // ===== تغيير الأسعار بالجملة + سعر المحل + التراجع =====
  async function Prices(v, _, __, alive) {
    setTitle('تغيير الأسعار بالجملة');
    const cats = (S.boot.categories || []).map(c => `<option value="${c.id}">${esc(c.name)}</option>`).join('');
    const brands = (S.boot.brands || []).map(b => `<option value="${b.id}">${esc(b.name)}</option>`).join('');
    v.innerHTML = `<div class="card f"><form class="f" data-f>
        <div class="seg" data-fld><button type="button" data-v="price" class="on">سعر البيع (المتجر والمحل)</button><button type="button" data-v="pos_price">سعر المحل فقط</button></div>
        <p class="hint" data-fh>يتغير السعر في الموقع والتطبيق والمحل معاً.</p>
        <div class="f2">${fl('الطريقة', `<select name="mode"><option value="pct">زيادة/نقص بنسبة %</option><option value="amount">زيادة/نقص بمبلغ</option><option value="set">سعر ثابت</option><option value="margin">هامش ربح % على التكلفة</option><option value="clear" data-pos>إلغاء سعر المحل (يرجع لسعر الموقع)</option></select>`)}
          ${fl('القيمة', '<input name="value" type="number" step="0.001" inputmode="decimal" placeholder="مثال: 10 أو -5">')}</div>
        ${fl('التقريب', '<select name="round"><option value="none">بدون</option><option value="0.050">لأقرب 0.050</option><option value="0.100">لأقرب 0.100</option><option value="0.250">لأقرب 0.250</option><option value="0.500">لأقرب 0.500</option><option value="1">لأقرب دينار</option><option value="0.990">ينتهي بـ .990</option></select>')}
        <h3 style="margin:6px 0 0">على أي منتجات؟</h3>
        <div class="f2">${fl('القسم', `<select name="category_id"><option value="">كل الأقسام</option>${cats}</select>`)}${fl('العلامة التجارية', `<select name="brand_id"><option value="">كل العلامات</option>${brands}</select>`)}</div>
        <div class="f2">${fl('بحث بالاسم', '<input name="q" maxlength="100">')}${fl('العروض', '<select name="on_sale"><option value="any">الكل</option><option value="yes">عليها خصم فقط</option><option value="no">بدون خصم فقط</option></select>')}</div>
        ${P.tgl('all', 'كل المنتجات', 'فعّله فقط إذا أردت تطبيق التغيير على كل المتجر.', false)}
        ${fl('اسم التغيير (للسجل)', '<input name="title" maxlength="200" placeholder="مثال: زيادة الموردين يناير">')}
      </form>
      <div class="row"><button class="btn o" data-prev>معاينة</button><button class="btn" data-apply disabled>تطبيق</button></div></div>
      <div data-res></div>
      <div class="sec-t">السجل والتراجع</div><div data-batches>${skeleton(3)}</div>`;
    const f = $('[data-f]', v);
    let field = 'price';
    const body = () => { const d = formData(f); return { field, mode: d.mode, value: d.value === '' ? null : +d.value, round: d.round, title: d.title || undefined,
      scope: { category_id: d.category_id || undefined, brand_id: d.brand_id || undefined, q: d.q || undefined, on_sale: d.on_sale, all: d.all || undefined } }; };
    $$('[data-fld] button', v).forEach(b => b.onclick = () => { field = b.dataset.v; $$('[data-fld] button', v).forEach(x => x.classList.toggle('on', x === b));
      $('[data-fh]', v).textContent = field === 'price' ? 'يتغير السعر في الموقع والتطبيق والمحل معاً.' : 'سعر خاص يُستخدم في المحل فقط، ويبقى سعر الموقع كما هو.'; $('[data-apply]', v).disabled = true; });
    f.oninput = () => { $('[data-apply]', v).disabled = true; };
    const res = $('[data-res]', v);
    $('[data-prev]', v).onclick = e => busy(e.target, async () => {
      try {
        const r = await Api.post('prices/preview', body());
        res.innerHTML = `<div class="card"><h3>${int(r.count)} سعر سيتغير ${r.below_cost ? `<span class="badge r">${int(r.below_cost)} أقل من التكلفة</span>` : ''}</h3>
          ${r.changes.length ? `<div class="tbl-wrap"><table class="tbl"><tr><th>المنتج</th><th class="n">الحالي</th><th class="n">الجديد</th></tr>${r.changes.slice(0, 200).map(c => `<tr><td>${esc(c.name)}</td><td class="n">${c.old == null ? '—' : money(c.old)}</td><td class="n ${c.below_cost ? 'neg' : ''}">${c.new == null ? '—' : money(c.new)}</td></tr>`).join('')}</table></div>` : '<p class="muted">لا يوجد ما يتغير.</p>'}</div>`;
        $('[data-apply]', v).disabled = !r.count;
      } catch (er) { fieldErrors(f, er); }
    });
    $('[data-apply]', v).onclick = e => busy(e.target, async () => {
      if (!await confirmBox('تطبيق تغيير الأسعار؟ يمكنك التراجع لاحقاً من السجل.', 'تطبيق')) return;
      try { const r = await Api.post('prices/apply', body()); toast(r.message, 'ok'); res.innerHTML = ''; $('[data-apply]', v).disabled = true; batches(); } catch (er) { fail(er); }
    });
    async function batches() {
      const d = await Api.get('prices/batches');
      if (!alive()) return;
      const box = $('[data-batches]', v);
      box.innerHTML = d.batches.length ? `<div class="list">${d.batches.map(b => `<div class="li"><span class="tx"><b>${esc(b.title)}</b><small><span>${int(b.count)} سعر</span><span>${dt(b.created_at)}</span>${b.admin ? `<span>${esc(b.admin)}</span>` : ''}${b.undone_at ? '<span class="badge">تم التراجع</span>' : ''}</small></span>
        <span class="end">${b.undone_at ? '' : `<button class="btn o sm" data-undo="${b.id}">تراجع</button>`}</span></div>`).join('')}</div>` : emptyState('لا توجد تغييرات سابقة.', X.pct);
      $$('[data-undo]', box).forEach(b => b.onclick = async () => {
        if (!await confirmBox('إرجاع الأسعار القديمة لهذا التغيير؟', 'تراجع', true)) return;
        busy(b, async () => { try { const r = await Api.post(`prices/batches/${b.dataset.undo}/undo`, {}); toast(r.message, 'ok'); batches(); } catch (er) { fail(er); } });
      });
    }
    batches().catch(fail);
  }

  // ===== ملصقات الرف بـ QR =====
  async function Shelf(v) {
    setTitle('ملصقات الرف');
    const items = [];
    v.innerHTML = `<div class="card f"><div class="row"><button class="btn o sm" data-add>${I.plus} أضف منتجاً</button><button class="btn o sm" data-scan>${I.scan} مسح</button></div><div data-items></div></div>
      <p class="hint" style="margin:10px 4px">الملصق فيه السعر واسم المنتج و QR يفتح صفحة المنتج في المتجر (للمنتجات الظاهرة في المتجر).</p>
      <div class="actbar"><button class="btn" data-print>${I.print} طباعة A4</button></div>`;
    const render = () => {
      $('[data-items]', v).innerHTML = items.length ? `<div class="list">${items.map((i, n) => `<div class="li"><span class="tx"><b>${esc(i.name)}</b><small>${money(i.price)} د.ك</small></span><button class="ib" data-rm="${n}">${I.x}</button></div>`).join('')}</div>` : emptyState('أضف المنتجات التي تريد ملصقات رف لها.', X.qr);
      $$('[data-rm]', v).forEach(b => b.onclick = () => { items.splice(+b.dataset.rm, 1); render(); });
    };
    const add = p => { if (!p.variant_id) return toast('هذا المنتج بدون نسخة قابلة للبيع', 'err'); if (!items.some(i => i.variant_id === p.variant_id)) items.push({ variant_id: p.variant_id, name: p.name || p.name_ar, price: p.price }); render(); return p.name; };
    S.onScan = { fn: async c => { const p = await P.lookup(c); if (!p) throw new Error('المنتج غير موجود'); return add(p); }, continuous: true };
    $('[data-add]', v).onclick = () => pickProduct({ title: 'أضف منتجاً', allowNew: false, onPick: add });
    $('[data-scan]', v).onclick = () => P.scan({ title: 'مسح لملصقات الرف', continuous: true, onCode: S.onScan.fn });
    $('[data-print]', v).onclick = e => busy(e.target, async () => {
      if (!items.length) return toast('أضف منتجاً أولاً', 'err');
      const r = await Api.post('labels/shelf', { items: items.map(i => ({ variant_id: i.variant_id })) });
      let area = $('#printArea');
      if (!area) { area = document.createElement('div'); area.id = 'printArea'; document.body.appendChild(area); }
      area.className = 'pz a4';
      area.innerHTML = r.labels.map(l => `<div class="shelf-l"><b>${esc(l.name)}${l.variant ? ' — ' + esc(l.variant) : ''}</b><div class="sp-p">${money(l.price)} <small>د.ك</small>${l.compare_at && l.compare_at > l.price ? ` <s>${money(l.compare_at)}</s>` : ''}</div>${l.qr ? `<div class="sp-qr">${l.qr}</div>` : ''}<small>${esc(r.store)}</small></div>`).join('');
      let pg = $('#pageStyle');
      if (!pg) { pg = document.createElement('style'); pg.id = 'pageStyle'; document.head.appendChild(pg); }
      pg.textContent = '@media print { @page { size: A4; margin: 8mm; } }';
      setTimeout(() => window.print(), 100);
    }).catch(fail);
    render();
  }

  P.view('pickups', Pickups); P.view('quotes', Quotes); P.view('couriers', Couriers); P.view('prices', Prices); P.view('shelf', Shelf);
  P.nav([
    { id: 'pickups', label: 'الاستلام والتوصيل', ic: X.box, cashier: true },
    { id: 'quotes', label: 'عروض الأسعار', ic: X.doc, cashier: true },
    { id: 'couriers', label: 'المناديب', ic: X.truck, cashier: true },
    { id: 'prices', label: 'تغيير الأسعار', ic: X.pct, can: 'edit_products' },
    { id: 'shelf', label: 'ملصقات الرف', ic: X.qr, can: 'edit_products' },
  ], 'sales');
})();
