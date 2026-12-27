// نقطة البيع — الفواتير، العملاء والآجل، الكاشيرية وسجل النشاط
(function () {
  'use strict';
  const P = window.POS;
  const { $, $$, esc, money, int, dt, dOnly, today, icon, I, Api, qs, S, toast, fail, sheet, confirmBox, fieldErrors, busy, tgl, fl, formData, phoneField, phoneValue, CC, splitPhone, emptyState, skeleton, go, setTitle, topBtn, debounce } = P;
  const X = {
    inv: icon('<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>'),
    users: I.users,
    clock: icon('<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'),
    shield: icon('<path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6z"/>'),
    log: icon('<path d="M4 5h16M4 10h16M4 15h10M4 20h7"/>'),
    wa: icon('<path d="M3 21l1.6-4.6A8.5 8.5 0 1 1 8 19.6z"/>'),
    trash: icon('<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>'),
  };
  const ST = { completed: ['مكتملة', 'g'], void: ['ملغاة', 'r'], held: ['معلّقة', 'b'] };
  const badge = s => `<span class="badge ${ST[s]?.[1] || ''}">${ST[s]?.[0] || esc(s)}</span>`;
  const methodName = m => P.methodName ? P.methodName(m) : m;
  function pager(box, d, more) {
    $('.more', box)?.remove();
    if (d.page < d.pages) { box.insertAdjacentHTML('beforeend', '<button class="btn o more">تحميل المزيد</button>'); $('.more', box).onclick = e => busy(e.target, more); }
  }

  // ===== الفواتير =====
  const parseAt = s => new Date(/T|Z/.test(s) ? s : String(s).replace(' ', 'T') + 'Z');
  const kwDay = s => parseAt(s).toLocaleDateString('en-CA', { timeZone: 'Asia/Kuwait' });
  const kwTime = s => parseAt(s).toLocaleTimeString('ar-KW-u-nu-latn', { timeZone: 'Asia/Kuwait', hour: 'numeric', minute: '2-digit' });
  const shiftDay = (d, n) => { const x = new Date(d + 'T12:00:00Z'); x.setUTCDate(x.getUTCDate() + n); return x.toISOString().slice(0, 10); };
  const dayTitle = d => {
    const t = today();
    const name = new Date(d + 'T12:00:00').toLocaleDateString('ar-KW-u-nu-latn', { weekday: 'long', day: 'numeric', month: 'long' });
    return d === t ? 'اليوم · ' + name : d === shiftDay(t, -1) ? 'أمس · ' + name : name;
  };
  const initials = n => { const w = String(n || '').replace(/^\+/, '').trim().split(/\s+/); return /^\d/.test(w[0] || '') ? '#' : (w[0]?.[0] || '') + (w[1]?.[0] || ''); };
  const PAY_IC = { cash: '💵', knet: '💳', card: '💳', bank: '🏦', link: '🔗', credit: '📒', cod: '🚚', balance: '💰' };
  const invState = s => s.status === 'void' ? ['void', 'ملغاة'] : s.due > 0 ? ['due', 'مستحقة ' + money(s.due)] : s.refunded > 0 ? ['ret', 'مرتجع ' + money(s.refunded)] : ['paid', 'مدفوعة'];
  const PERIODS = [['today', 'اليوم'], ['yesterday', 'أمس'], ['week', '7 أيام'], ['month', 'هذا الشهر'], ['all', 'الكل']];
  const periodRange = k => {
    const t = today();
    return { today: { from: t, to: t }, yesterday: { from: shiftDay(t, -1), to: shiftDay(t, -1) }, week: { from: shiftDay(t, -6), to: t },
      month: { from: t.slice(0, 8) + '01', to: t }, all: { from: '', to: '' } }[k];
  };

  async function Sales(v, id, __, alive) {
    setTitle('فواتير المحل');
    let period = 'all', status = ['paid', 'due', 'cod', 'void'].includes(id) ? id : '', q = '', page = 1, lastDay = null, dayBox = null, summary = null;
    // التحديد: فواتير مختارة، أو «تحديد الكل» = كل فواتير الفلتر (من ملخص الخادم)
    const sel = new Map(), rows = new Map();
    let allSel = false, listTotal = 0;
    const owner = S.boot?.admin?.role === 'owner';
    const filters = () => { const r = periodRange(period); return { q, status: status === 'void' ? 'void' : '', pay: ['paid', 'due', 'cod'].includes(status) ? status : '', from: r.from, to: r.to }; };
    v.innerHTML = `<div class="inv-sum" data-sum>${skeleton(1)}</div>
      <div class="inv-tools">
        <label class="inv-search">${I.search || ''}<input type="search" placeholder="ابحث برقم الفاتورة، اسم/جوال العميل، IMEI أو السيريال" data-q></label>
        <div class="seg sm inv-st-seg" data-st>${[['', 'الكل'], ['paid', 'مدفوعة'], ['due', 'مستحقة'], ['cod', 'عند الاستلام'], ['void', 'ملغاة']].map(([k, l]) => `<button type="button" data-s="${k}" class="${k === status ? 'on' : ''}">${l}</button>`).join('')}</div>
      </div>
      <div class="inv-bar2"><div class="chips" data-pr>${PERIODS.map(([k, l]) => `<button class="chip ${k === period ? 'on' : ''}" data-p="${k}">${l}</button>`).join('')}</div>
        <label class="inv-all"><input type="checkbox" data-all> تحديد الكل</label></div>
      <div data-list>${skeleton(6)}</div>
      <div class="inv-selbar" data-selbar hidden></div>`;
    const list = $('[data-list]', v);
    const card = x => {
      const [cls, lbl] = invState(x);
      const who = x.customer || 'عميل نقدي';
      const meths = (x.methods.length ? x.methods : x.due > 0 ? ['credit'] : []).map(m => `<span class="inv-pay ${m === 'cod' ? 'inv-cod' : ''}">${PAY_IC[m] || ''} ${esc(methodName(m))}</span>`).join('');
      return `<div class="inv-row"><label class="inv-ck" title="تحديد"><input type="checkbox" data-ck="${x.id}" ${allSel || sel.has(x.id) ? 'checked' : ''}></label><button class="inv-card ${cls}" data-go="sale/${x.id}">
        <span class="inv-av ${x.customer ? '' : 'anon'}">${x.customer ? esc(initials(x.customer)) : X.inv}</span>
        <span class="inv-main">
          <span class="inv-top"><b class="inv-who">${esc(who)}</b><span class="inv-no" dir="ltr">${esc(x.number || '—')}</span></span>
          <span class="inv-items">${x.items.length ? x.items.map(esc).join('، ') + (x.lines > x.items.length ? ` <em>+${int(x.lines - x.items.length)}</em>` : '') : '—'}</span>
          ${window.PosSnHits ? PosSnHits(x.hits) : ''}
          <span class="inv-meta"><span>🕒 ${kwTime(x.at)}</span><span>${int(x.count)} قطعة</span>${x.who ? `<span>👤 ${esc(x.who)}</span>` : ''}${meths}</span>
        </span>
        <span class="inv-end"><b>${money(x.total)}</b><small>د.ك</small><span class="inv-st ${cls}">${lbl}</span>${'profit' in x && x.status === 'completed' ? `<span class="inv-pf ${x.profit < 0 ? 'neg' : ''}">ربح ${money(x.profit)}</span>` : ''}</span>
      </button></div>`;
    };
    function sumBox(m) {
      if (!m) return;
      $('[data-sum]', v).innerHTML = `
        <div class="kpi inv-k1"><span>المبيعات</span><b>${money(m.total)}</b><small>د.ك · بعد المرتجع</small></div>
        <div class="kpi"><span>عدد الفواتير</span><b>${int(m.count)}</b><small>${m.voids ? int(m.voids) + ' ملغاة' : 'بدون ملغاة'}</small></div>
        <div class="kpi"><span>متوسط الفاتورة</span><b>${money(m.average)}</b><small>د.ك</small></div>
        ${'profit' in m ? `<div class="kpi ${m.profit < 0 ? 'bad' : 'good'}"><span>الأرباح</span><b>${money(m.profit)}</b><small>د.ك · المبيعات − التكلفة${m.delivery_cost ? ' − أجرة المندوب' : ''}</small></div>` : ''}
        <div class="kpi ${m.due > 0 ? 'bad' : 'good'}"><span>مستحق على العملاء</span><b>${money(m.due)}</b><small>د.ك · غير مدفوع</small></div>`;
      $('[data-sum]', v).classList.toggle('n5', 'profit' in m);
    }
    const net = x => x.status === 'completed' ? (x.net ?? x.total - x.refunded) : 0;   // بدون المنتجات الخارجية
    function selBar() {
      const bar = $('[data-selbar]', v);
      $('[data-all]', v).checked = allSel;
      if (!allSel && !sel.size) { bar.hidden = true; return; }
      let n, tot, pf;
      if (allSel) { n = summary?.count || 0; tot = summary?.total || 0; pf = summary?.profit; }
      else {
        const xs = [...sel.values()].filter(x => x.status === 'completed');
        n = xs.length; tot = xs.reduce((a, x) => a + net(x), 0);
        pf = xs.every(x => 'profit' in x) ? xs.reduce((a, x) => a + x.profit, 0) : undefined;
      }
      bar.hidden = false;
      bar.innerHTML = `<span class="sb-n"><b>${int(n)}</b> ${allSel ? 'فاتورة (كل الفلتر)' : 'فاتورة محددة'}</span>
        <span class="sb-k"><small>المبيعات</small><b>${money(tot)}</b></span>
        ${pf !== undefined ? `<span class="sb-k ${pf < 0 ? 'neg' : 'pos'}"><small>الأرباح</small><b>${money(pf)}</b></span>` : ''}
        ${S.canDel() ? `<button class="btn sm sb-del" data-bdel>${X.trash} حذف ${allSel ? 'الكل' : 'المحدد'}</button>` : ''}
        <button class="btn o sm" data-unsel>إلغاء التحديد</button>`;
      $('[data-unsel]', bar).onclick = () => { allSel = false; sel.clear(); $$('[data-ck]', v).forEach(c => c.checked = false); selBar(); };
      $('[data-bdel]', bar)?.addEventListener('click', async e => {
        const btn = e.currentTarget;
        const cnt = allSel ? listTotal : sel.size;
        if (!await confirmBox(`<b>حذف ${int(cnt)} فاتورة نهائياً؟</b><br>ترجع الكميات للمخزون وتنحذف المبالغ من الحسابات والأرباح.${allSel ? '<br>يشمل كل فواتير الفلتر الحالي (حتى غير الظاهرة والملغاة).' : ''}<br><b class="neg">لا يمكن التراجع.</b>`, `حذف ${int(cnt)} فاتورة`, true)) return;
        await busy(btn, async () => {
          try { const r = await Api.post('sales/bulk-delete', allSel ? { all: true, ...filters() } : { ids: [...sel.keys()] }); toast(r.message, r.failed ? '' : 'ok'); await load(); } catch (er) { fail(er); }
        });
      });
    }
    list.addEventListener('change', e => {
      const c = e.target.closest('[data-ck]');
      if (!c) return;
      const id = +c.dataset.ck;
      if (allSel && !c.checked) {   // من «الكل» إلى تحديد يدوي للمحمّل عدا هذه
        allSel = false;
        rows.forEach((x, k) => k !== id && sel.set(k, x));
      } else if (c.checked) sel.set(id, rows.get(id));
      else sel.delete(id);
      selBar();
    });
    $('[data-all]', v).onchange = e => { allSel = e.target.checked; sel.clear(); $$('[data-ck]', v).forEach(c => c.checked = allSel); selBar(); };
    function append(sales) {
      let box = $('.inv-days', list);
      for (const x of sales) {
        rows.set(x.id, x);
        const d = kwDay(x.at);
        if (d !== lastDay) {
          lastDay = d;
          box.insertAdjacentHTML('beforeend', `<section class="inv-day"><h4><span>${dayTitle(d)}</span><small data-dt></small></h4><div class="inv-list"></div></section>`);
          dayBox = box.lastElementChild;
          dayBox._n = 0; dayBox._t = 0;
        }
        $('.inv-list', dayBox).insertAdjacentHTML('beforeend', card(x));
        if (x.status === 'completed') { dayBox._n += x.counted ?? 1; dayBox._t += net(x); }
        $('[data-dt]', dayBox).textContent = `${int(dayBox._n)} فاتورة · ${money(dayBox._t)} د.ك`;
      }
    }
    async function load(more) {
      if (!more) { page = 1; lastDay = null; }
      const d = await Api.get('sales?' + qs({ ...filters(), page }));
      if (!alive()) return;
      if (!more) {
        summary = d.summary; listTotal = d.total ?? d.summary?.count ?? 0; rows.clear(); sel.clear(); allSel = false; selBar();
        sumBox(d.summary);
        list.innerHTML = d.sales.length ? '<div class="inv-days"></div>' : emptyState(q ? 'لا توجد فواتير مطابقة للبحث.' : 'لا توجد فواتير في هذه الفترة.', X.inv);
      }
      if (d.sales.length) append(d.sales);
      pager(list, d, () => { page++; return load(true); });
    }
    $('[data-q]', v).oninput = debounce(e => { q = e.target.value.trim(); load().catch(fail); }, 300);
    $$('[data-p]', v).forEach(c => c.onclick = () => { period = c.dataset.p; $$('[data-p]', v).forEach(x => x.classList.toggle('on', x === c)); load().catch(fail); });
    $$('[data-s]', v).forEach(c => c.onclick = () => { status = c.dataset.s; $$('[data-s]', v).forEach(x => x.classList.toggle('on', x === c)); load().catch(fail); });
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
    const [cls, lbl] = invState(s);
    const at = s.completed_at || s.created_at;
    const profit = 'profit' in s ? s.profit : s.total - s.refunded - cost;   // يشمل رسوم التوصيل − أجرة المندوب
    v.innerHTML = `
      ${s.void ? `<div class="banner bad">ملغاة: ${esc(s.void.reason)} — ${esc(s.void.by || '')} ${dt(s.void.at)}</div>` : ''}
      <div class="inv-head ${cls}">
        <div class="inv-head-r"><span class="inv-st ${cls}">${lbl}</span><h2 dir="ltr">${esc(s.number || '—')}</h2>
          <p>${dt(at)}${s.cashier ? ' · الكاشير ' + esc(s.cashier) : ''}</p></div>
        <div class="inv-head-t"><span>الإجمالي</span><b>${money(s.total)}</b><small>د.ك</small></div>
      </div>
      <div class="inv-cols">
        <div class="card inv-cust">${s.customer ? `<span class="inv-av">${esc(initials(s.customer.name || s.customer.phone))}</span><span class="tx"><b>${esc(s.customer.name || 'عميل')}</b><small dir="ltr">+${esc(s.customer.phone || '')}</small>${s.customer.address ? `<small>📍 ${esc(s.customer.address)}</small>` : ''}</span>${s.customer.id ? `<button class="btn o sm" data-go="customer/${s.customer.id}">ملف العميل</button>` : ''}`
          : `<span class="inv-av anon">${X.users}</span><span class="tx"><b>عميل نقدي</b><small>بدون بيانات عميل</small></span>`}</div>
        <div class="card inv-money">
          <div><span>المدفوع</span><b>${money(s.paid)}</b></div>
          ${s.due > 0 ? `<div class="neg"><span>مستحق على العميل${s.payments.some(p => p.method === 'cod') ? ' (عند الاستلام)' : ''}</span><b>${money(s.due)}</b></div>` : ''}
          ${s.change > 0 ? `<div><span>الباقي للعميل</span><b>${money(s.change)}</b></div>` : ''}
          ${sees && s.delivery_cost != null ? `<div><span>🛵 أجرة المندوب (عليك)</span><b class="neg">−${money(s.delivery_cost)}</b></div>` : ''}
          ${sees ? `<div class="${profit < 0 ? 'neg' : 'pos'}"><span>الربح${s.delivery_cost != null ? ' بعد التوصيل' : ''}</span><b>${money(profit)}</b></div>` : ''}
        </div>
      </div>
      <div class="card"><h3>الأصناف <small class="muted">${int(s.items.reduce((a, i) => a + i.qty, 0))} قطعة</small></h3>
        <div class="inv-lines">${s.items.map(i => `<div class="inv-line"><span class="th">${i.image ? `<img src="/${esc(i.image)}" alt="">` : I.box}</span>
          <span class="tx"><b>${esc(i.name)}${i.variant ? ` <small>${esc(i.variant)}</small>` : ''}</b>
            <small><span>${int(i.qty)} × ${money(i.unit_price)}</span>${i.unit_price < i.list_price ? `<s>${money(i.list_price)}</s>` : ''}${i.discount > 0 ? `<span class="badge y">خصم ${money(i.discount)}</span>` : ''}${i.returned_qty ? `<span class="badge y">مرتجع ${int(i.returned_qty)}</span>` : ''}${i.note ? `<span>📝 ${esc(i.note)}</span>` : ''}${i.serials?.length ? `<span>🔢 IMEI / سيريال: <b dir="ltr">${i.serials.map(esc).join('، ')}</b></span>` : ''}${i.warranty_until ? `<span class="badge ${i.warranty_until >= today() ? 'g' : ''}">🛡 كفالة${i.warranty_months ? ' ' + int(i.warranty_months) + ' شهر' : ''} · من ${dOnly(i.warranty_start)} إلى ${dOnly(i.warranty_until)}${i.warranty_until >= today() ? '' : ' (منتهية)'}</span>` : ''}${sees && i.unit_cost != null ? `<span class="muted">تكلفة ${money(i.unit_cost)}</span>` : ''}</small></span>
          <b class="inv-lt">${money(i.line_total)}</b></div>`).join('')}</div>
        <div class="tot inv-tot">${s.discount ? `<div><span>المجموع</span><b>${money(s.subtotal)}</b></div><div><span>خصم ${s.discount_reason ? '(' + esc(s.discount_reason) + ')' : ''}</span><b class="neg">−${money(s.discount)}</b></div>` : ''}
          ${s.delivery_fee ? `<div><span>المنتجات</span><b>${money(s.total - s.delivery_fee)}</b></div><div><span>🛵 التوصيل</span><b>${money(s.delivery_fee)}</b></div>` : ''}
          ${s.rounding ? `<div><span>تقريب</span><b>${money(s.rounding)}</b></div>` : ''}${s.refunded ? `<div><span>مرتجع</span><b class="neg">−${money(s.refunded)}</b></div>` : ''}<div class="big"><span>الإجمالي</span><b>${money(s.total)} <small>د.ك</small></b></div></div></div>
      <div class="card"><h3>المدفوعات</h3>${s.payments.length ? `<div class="inv-pays">${s.payments.map(p => `<div class="inv-payrow"><span class="ic">${PAY_IC[p.method] || '💰'}</span><span class="tx"><b>${esc(p.method_label)}${p.kind !== 'payment' ? ` <small class="muted">(${({ debt: 'تحصيل آجل', refund: 'مرتجع' })[p.kind] || p.kind})</small>` : ''}</b><small>${dt(p.at)}${p.ref ? ' · ' + esc(p.ref) : ''}</small></span><b class="${p.amount < 0 ? 'neg' : ''}">${money(p.amount)}</b></div>`).join('')}</div>` : '<p class="muted small">لا توجد مدفوعات.</p>'}
        ${s.note ? `<p class="inv-note">📝 ${esc(s.note)}</p>` : ''}</div>
      <div class="actbar wrap">
        ${s.receipt_url ? `<button class="btn o" data-print>${I.print} طباعة 80mm</button><button class="btn o" data-print4>${I.print} طباعة A4</button><a class="btn o" href="${esc(s.receipt_url)}/pdf" target="_blank">PDF</a><a class="btn o" href="${esc(s.receipt_url)}/pdf?paper=a4" target="_blank">PDF A4</a><button class="btn o" data-wa>${X.wa} واتساب</button>` : ''}
        ${s.status === 'completed' && P.repeatSale ? '<button class="btn o" data-rep>تكرار الفاتورة</button>' : ''}
        ${s.due > 0 ? `<button class="btn g" data-pay>${s.payments.some(p => p.method === 'cod') ? 'تحصيل (استلم العميل ودفع)' : 'تحصيل الآجل'}</button>` : ''}
        ${s.status === 'completed' && P.returnSale && s.items.some(i => i.qty > i.returned_qty) ? '<button class="btn o" data-ret>مرتجع</button>' : ''}
        ${s.status === 'completed' ? '<button class="btn d" data-void>إلغاء الفاتورة</button>' : ''}
        ${S.canDel() ? '<button class="btn d" data-del>حذف نهائي</button>' : ''}
      </div>`;
    $('[data-print]', v)?.addEventListener('click', () => P.printReceipt(s, '80'));
    $('[data-print4]', v)?.addEventListener('click', () => P.printReceipt(s, 'a4'));
    $('[data-wa]', v)?.addEventListener('click', e => P.waSheet ? P.waSheet(s) : P.sendWa(s.id, s.customer?.phone || null, s));
    $('[data-rep]', v)?.addEventListener('click', () => P.repeatSale(s));
    $('[data-ret]', v)?.addEventListener('click', () => P.returnSale(s, () => go('sale/' + s.id)));
    $('[data-pay]', v)?.addEventListener('click', () => payDebt(s, () => go('sale/' + s.id)));
    $('[data-del]', v)?.addEventListener('click', async () => {
      const ok = await confirmBox(`حذف الفاتورة <b dir="ltr">${esc(s.number || '')}</b> نهائياً من جذورها؟<br><br>تُحذف الفاتورة وأصنافها ومدفوعاتها وقيودها وحركات المخزون الخاصة بها، وترجع الكميات للمخزون كأنها لم تُبع.<br><b>لا يمكن التراجع.</b>`, 'حذف نهائي', true);
      if (!ok) return;
      try { const r = await Api.del('sales/' + s.id); toast(r.message, 'ok'); go('sales'); } catch (er) { fail(er); }
    });
    $('[data-void]', v)?.addEventListener('click', () => {
      const sh = sheet({ title: 'إلغاء الفاتورة ' + s.number, body: `<form class="f"><p>تُرجع البضاعة للمخزون، ويُسجَّل المبلغ المدفوع كمرتجع من نفس طريقة الدفع. يحتاج صلاحية مشرف.</p>${fl('السبب (إلزامي)', '<input name="reason" required minlength="3" maxlength="300">')}</form>`, foot: '<button class="btn d" data-ok>إلغاء الفاتورة</button>' });
      $('[data-ok]', sh.el).onclick = e => busy(e.target, async () => {
        try { const r = await Api.post(`sales/${s.id}/void`, formData($('form', sh.el))); toast(r.message, 'ok'); sh.close(); go('sale/' + s.id); } catch (er) { fieldErrors($('form', sh.el), er); }
      });
    });
  }
  // بعد التحصيل: رسالة «تم استلام المبلغ، شكراً لك» للعميل — مع الفاتورة أو رسالة فقط
  function thanksSheet(o) {
    let pdf = true, paper = S.thxPaper || '80';
    const full = !(o.due > 0.0005);
    const sh = sheet({ title: 'تم التحصيل ✓', body: `<div class="done-box"><div class="done-ic">${P.icon('<path d="M5 12l5 5L20 7"/>')}</div>
        <div class="pay-total"><span>تم استلام</span><b>${money(o.amount)}</b><small>د.ك</small></div>
        <p class="${full ? 'pos' : 'neg'}"><b>${full ? (o.number ? 'الفاتورة ' + esc(o.number) + ' صارت مدفوعة بالكامل ✅' : 'الحساب مسدَّد بالكامل ✅') : 'المتبقي: ' + money(o.due) + ' د.ك'}</b></p></div>
      <div class="wa-box" data-wab>
        <div class="wa-h">${X.wa}<b>إرسال رسالة للعميل: «تم الدفع، شكراً لك»</b></div>
        <div class="seg sm" data-pdf><button type="button" data-v="1" class="on">📄 مع الفاتورة${o.many ? ' (الفواتير)' : ''}</button><button type="button" data-v="0">💬 رسالة فقط</button></div>
        <div class="seg sm" data-paper><button type="button" data-pp="80" class="${paper === '80' ? 'on' : ''}">🧾 إيصال 80mm</button><button type="button" data-pp="a4" class="${paper === 'a4' ? 'on' : ''}">📄 ورقة A4</button></div>
        ${phoneField('tphone', o.phone || '')}
        <div class="wa-st" data-wst hidden></div>
        <button type="button" class="btn wa-btn full" data-send>${X.wa} إرسال الرسالة</button></div>`,
      foot: '<button class="btn o full" data-x>تخطي</button>' });
    const box = $('[data-wab]', sh.el), st = $('[data-wst]', box);
    $$('[data-pdf] button', box).forEach(b => b.onclick = () => { pdf = b.dataset.v === '1'; $$('[data-pdf] button', box).forEach(x => x.classList.toggle('on', x === b)); $('[data-paper]', box).hidden = !pdf; });
    $$('[data-pp]', box).forEach(b => b.onclick = () => { paper = S.thxPaper = b.dataset.pp; $$('[data-pp]', box).forEach(x => x.classList.toggle('on', x === b)); });
    $('[data-x]', sh.el).onclick = () => sh.close();
    const status = (h, c) => { st.hidden = false; st.className = 'wa-st ' + (c || ''); st.innerHTML = h; };
    $('[data-send]', box).onclick = e => busy(e.currentTarget, async () => {
      const phone = phoneValue(box, 'tphone');
      if (!phone) { status('اكتب رقم جوال العميل', 'err'); return; }
      status('جاري الإرسال…');
      try {
        const r = await Api.post(o.url, { amount: o.amount, phone, pdf, paper, sale_ids: o.sale_ids });
        if (r.sent) { status('✓ ' + esc(r.message), 'ok'); $('[data-x]', sh.el).textContent = 'تم'; return; }
        status(`${esc(r.message)} <a class="btn sm wa-btn" href="${esc(r.wa_link)}" target="_blank" rel="noopener">فتح واتساب</a>`);
        if (r.wa_link) window.open(r.wa_link, '_blank');
      } catch (er) { status(esc(er.fields?.phone?.[0] || er.message || 'تعذّر الإرسال'), 'err'); }
    });
  }
  function payDebt(s, done) {
    const sh = sheet({ title: 'تحصيل ' + (s.number || ''), body: `<form class="f"><div class="pay-total"><span>المتبقي</span><b>${money(s.due)}</b><small>د.ك</small></div>
      ${fl('المبلغ', `<input name="amount" type="number" step="0.001" min="0" inputmode="decimal" value="${s.due}">`)}
      ${fl('طريقة الدفع', '<select name="method"><option value="cash">كاش</option><option value="knet">كي نت</option><option value="card">بطاقة</option><option value="bank">تحويل بنكي</option><option value="link">رابط دفع</option></select>')}
      ${fl('مرجع (اختياري)', '<input name="ref" maxlength="60">')}</form>`, foot: '<button class="btn g" data-ok>تحصيل</button>' });
    $('[data-ok]', sh.el).onclick = e => busy(e.target, async () => {
      try {
        const fd = formData($('form', sh.el));
        const r = await Api.post(`sales/${s.id}/pay`, fd); sh.close(); done();
        thanksSheet({ url: `sales/${s.id}/thanks`, phone: s.customer?.phone, amount: +fd.amount, due: r.sale?.due ?? 0, number: s.number });
      } catch (er) { fieldErrors($('form', sh.el), er); }
    });
  }

  // ===== العملاء والآجل (36، 37، 38، 209) =====
  async function Customers(v, id, __, alive) {
    setTitle('عملاء المحل والآجل');
    topBtn(`${I.plus}<span>عميل جديد</span>`, () => customerForm(null, c => go('customer/' + c.id)));
    let q = '', due = id === 'due', page = 1, total = 0;
    const owner = S.canDel();   // التحديد هنا للحذف فقط
    const sel = new Map(), rows = new Map();
    let allSel = false;
    v.innerHTML = `<div class="inv-sum cu-sum" data-sum>${skeleton(1)}</div>
      <div class="inv-tools">
        <label class="inv-search">${I.search || ''}<input type="search" placeholder="ابحث بالاسم أو رقم الجوال" data-q></label>
        <div class="seg sm inv-st-seg" data-ds><button type="button" data-d="" class="${due ? '' : 'on'}">كل العملاء</button><button type="button" data-d="1" class="${due ? 'on' : ''}">عليهم مستحقات</button></div>
        ${owner ? '<label class="inv-all"><input type="checkbox" data-all> تحديد الكل</label>' : ''}
      </div>
      <div data-nodue></div>
      <div data-list>${skeleton(6)}</div>
      <div class="inv-selbar" data-selbar hidden></div>`;
    const list = $('[data-list]', v);
    const hue = s => [...String(s)].reduce((a, ch) => a + ch.charCodeAt(0), 0) % 360;
    const card = c => `<div class="inv-row">${owner ? `<label class="inv-ck" title="تحديد"><input type="checkbox" data-ck="${c.id}" ${allSel || sel.has(c.id) ? 'checked' : ''}></label>` : ''}
      <button class="inv-card cu-card ${c.due > 0 ? 'due' : 'paid'}" data-go="customer/${c.id}">
        <span class="inv-av cu-av2" style="--h:${hue(c.name || c.phone)}">${esc(c.name ? initials(c.name) : '#')}</span>
        <span class="inv-main">
          <b class="inv-who">${esc(c.name || 'بدون اسم')}</b>
          <span class="cu-ph" dir="ltr">📞 +${esc(c.phone)}</span>
          ${c.address ? `<span class="inv-items">📍 ${esc(c.address)}</span>` : ''}
          <span class="inv-meta"><span>🧾 ${int(c.count)} فاتورة</span>${c.last ? `<span>🕒 آخر شراء ${dt(c.last)}</span>` : '<span>لم يشترِ بعد</span>'}</span>
        </span>
        <span class="inv-end">${c.due > 0 ? `<b class="neg">${money(c.due)}</b><small>د.ك</small><span class="inv-st due">عليه مستحق</span>` : `<b>${money(c.spent)}</b><small>د.ك مشتريات</small><span class="inv-st">لا مستحقات</span>`}</span>
      </button></div>`;
    function selBar() {
      const bar = $('[data-selbar]', v);
      const all = $('[data-all]', v); if (all) all.checked = allSel;
      if (!allSel && !sel.size) { bar.hidden = true; return; }
      const n = allSel ? total : sel.size;
      const dsum = allSel ? null : [...sel.values()].reduce((a, c) => a + (c.due || 0), 0);
      bar.hidden = false;
      bar.innerHTML = `<span class="sb-n"><b>${int(n)}</b> ${allSel ? 'عميل (كل القائمة)' : 'عميل محدد'}</span>
        ${dsum !== null ? `<span class="sb-k ${dsum > 0 ? 'neg' : ''}"><small>المستحق عليهم</small><b>${money(dsum)}</b></span>` : ''}
        <button class="btn sm sb-del" data-bdel>${X.trash} حذف ${allSel ? 'الكل' : 'المحدد'}</button>
        <button class="btn o sm" data-unsel>إلغاء التحديد</button>`;
      $('[data-unsel]', bar).onclick = () => { allSel = false; sel.clear(); $$('[data-ck]', v).forEach(c => c.checked = false); selBar(); };
      $('[data-bdel]', bar).onclick = async e => {
        const btn = e.currentTarget;
        if (!await confirmBox(`<b>حذف ${int(n)} عميل؟</b><br>تنحذف ملفات العملاء فقط، والفواتير تبقى كما هي باسم العميل ورقمه.${(dsum ?? 1) > 0 ? '<br>المستحقات تبقى على الفواتير (فواتير مستحقة بدون عميل).' : ''}<br><b class="neg">لا يمكن التراجع.</b>`, `حذف ${int(n)} عميل`, true)) return;
        await busy(btn, async () => {
          try { const r = await Api.post('customers/bulk-delete', allSel ? { all: true, q, due: due ? 1 : 0 } : { ids: [...sel.keys()] }); toast(r.message, 'ok'); await load(); } catch (er) { fail(er); }
        });
      };
    }
    list.addEventListener('change', e => {
      const c = e.target.closest('[data-ck]'); if (!c) return;
      const cid = +c.dataset.ck;
      if (allSel && !c.checked) { allSel = false; rows.forEach((x, k) => k !== cid && sel.set(k, x)); }
      else if (c.checked) sel.set(cid, rows.get(cid)); else sel.delete(cid);
      selBar();
    });
    $('[data-all]', v)?.addEventListener('change', e => { allSel = e.target.checked; sel.clear(); $$('[data-ck]', v).forEach(c => c.checked = allSel); selBar(); });
    async function load(more) {
      if (!more) page = 1;
      const d = await Api.get('customers?' + qs({ q, due: due ? 1 : '', page }));
      if (!alive()) return;
      d.customers.forEach(c => rows.set(c.id, c));
      if (!more) {
        total = d.total; rows.clear(); d.customers.forEach(c => rows.set(c.id, c)); sel.clear(); allSel = false; selBar();
        $('[data-sum]', v).innerHTML = `
          <div class="kpi inv-k1"><span>عدد العملاء</span><b>${int(d.all_count ?? d.total)}</b><small>عملاء المحل والآجل</small></div>
          <div class="kpi ${d.due_count ? 'bad' : 'good'}"><span>عليهم مستحقات</span><b>${int(d.due_count ?? 0)}</b><small>عميل</small></div>
          <div class="kpi ${d.due_total > 0 ? 'bad' : 'good'}"><span>مجموع المستحق</span><b>${money(d.due_total)}</b><small>د.ك غير مدفوع</small></div>
          <div class="kpi"><span>${q ? 'نتائج البحث' : 'المعروض'}</span><b>${int(d.total)}</b><small>${due ? 'عليهم مستحقات' : 'عميل'}</small></div>`;
        $('[data-nodue]', v).innerHTML = due && d.no_customer_due > 0 ? `<button class="banner warn cu-nodue" data-go="sales/due">🧾 فواتير مستحقة بدون عميل: <b>${money(d.no_customer_due)}</b> د.ك — عرض الفواتير ←</button>` : '';
        list.innerHTML = d.customers.length ? `<div class="inv-list">${d.customers.map(card).join('')}</div>`
          : emptyState(q ? 'لا يوجد عميل مطابق للبحث.' : due ? 'لا يوجد عملاء عليهم مستحقات 👍' : 'لا يوجد عملاء بعد. يُضاف العميل عند كتابة رقمه في البيع.', X.users);
      } else $('.inv-list', list).insertAdjacentHTML('beforeend', d.customers.map(card).join(''));
      pager(list, d, () => { page++; return load(true); });
    }
    $('[data-q]', v).oninput = debounce(e => { q = e.target.value.trim(); load().catch(fail); }, 300);
    $$('[data-d]', v).forEach(c => c.onclick = () => { $$('[data-d]', v).forEach(x => x.classList.toggle('on', x === c)); due = !!c.dataset.d; load().catch(fail); });
    await load();
  }
  function customerForm(c, done) {
    const s = sheet({ title: c ? 'تعديل العميل' : 'عميل جديد', body: `<form class="f">${fl('رقم الجوال', phoneField('phone', c?.phone || '', 'required'), 'اختر رمز الدولة ثم اكتب الرقم')}
      ${fl('الاسم', `<input name="name" maxlength="150" value="${esc(c?.name || '')}">`)}${fl('عنوان التوصيل', `<textarea name="address" rows="2" maxlength="500" placeholder="المنطقة، القطعة، الشارع، المنزل…">${esc(c?.address || '')}</textarea>`, 'يظهر في فواتير العميل')}${fl('البريد', `<input name="email" type="email" dir="ltr" value="${esc(c?.email || '')}">`)}
      ${fl('ملاحظات', `<textarea name="notes" maxlength="1000">${esc(c?.notes || '')}</textarea>`, 'تظهر للكاشير عند اختيار العميل')}</form>`, foot: '<button class="btn" data-ok>حفظ</button>' });
    $('[data-ok]', s.el).onclick = e => busy(e.target, async () => {
      try { const r = await Api.post('customers', { ...formData($('form', s.el)), phone: phoneValue($('form', s.el), 'phone'), phone_cc: undefined, id: c?.id }); toast(r.message, 'ok'); s.close(); done(r.customer); } catch (er) { fieldErrors($('form', s.el), er); }
    });
  }
  async function Customer(v, id, _, alive) {
    setTitle('العميل');
    v.innerHTML = skeleton(5);
    const { customer: c } = await Api.get('customers/' + id);
    if (!alive()) return;
    setTitle(c.name || 'عميل');
    // الجوال: الرقم المحلي + رمز الدولة بجانبه
    const [pcc, ploc] = splitPhone(c.phone), known = String(c.phone || '').startsWith(pcc) && ploc;
    const phoneHtml = known ? `<span class="cu-tel"><a href="tel:+${esc(c.phone)}" dir="ltr">${esc(ploc)}</a><span class="cu-tcc" dir="ltr">${CC.find(x => x[0] === pcc)?.[1] || ''} +${esc(pcc)}</span></span>`
      : `<a href="tel:+${esc(c.phone)}" dir="ltr">+${esc(c.phone)}</a>`;
    topBtn(`${I.edit}<span>تعديل</span>`, () => customerForm(c, () => go('customer/' + id)));
    v.innerHTML = `<div class="grid">
        <div class="kpi ${c.due > 0 ? 'bad' : ''}"><span>عليه آجل</span><b>${money(c.due)}</b><small>د.ك</small></div>
        <div class="kpi"><span>إجمالي المشتريات</span><b>${money(c.total_spent)}</b><small>د.ك</small></div>
        <div class="kpi"><span>المحل</span><b>${int(c.pos.count)}</b><small>${money(c.pos.total)} د.ك</small></div>
        <div class="kpi"><span>آخر شراء</span><b>${c.pos.last ? dt(c.pos.last) : '—'}</b><small>&nbsp;</small></div></div>
      <div class="card" style="margin-top:12px"><div class="kv"><div><span>الجوال</span><b>${phoneHtml}</b></div>${c.address ? `<div><span>عنوان التوصيل</span><b>${esc(c.address)}</b></div>` : ''}${c.email ? `<div><span>البريد</span><b>${esc(c.email)}</b></div>` : ''}
        
        ${c.notes ? `<div><span>ملاحظات</span><b>${esc(c.notes)}</b></div>` : ''}</div></div>
      <div class="actbar wrap">${c.due > 0 ? '<button class="btn g" data-pay>تحصيل الآجل</button><button class="btn o" data-remind>تذكير واتساب</button>' : ''}<button class="btn o" data-st>كشف الحساب</button><a class="btn o" href="https://wa.me/${esc(c.phone)}" target="_blank">${X.wa} محادثة</a>${S.canDel() ? '<button class="btn d" data-cdel>حذف العميل</button>' : ''}</div>
      <div class="sec-t">فواتير المحل</div>${c.sales.length ? `<div class="list">${c.sales.map(s => `<button class="li" data-go="sale/${s.id}"><span class="tx"><b>${esc(s.number || '—')} ${s.status !== 'completed' ? badge(s.status) : ''}</b><small><span>${dt(s.at)}</span>${s.kind !== 'sale' ? `<span>${esc(s.kind_label)}</span>` : ''}</small></span><span class="end"><b>${money(s.total)}</b>${s.due > 0 ? `<small class="neg">آجل ${money(s.due)}</small>` : ''}</span></button>`).join('')}</div>` : '<p class="muted small">لا توجد.</p>'}
      ${c.products.length ? `<div class="sec-t">ماذا يشتري</div><div class="chips">${c.products.map(p => `<span class="chip">${esc(p.name)} × ${int(p.qty)}</span>`).join('')}</div>` : ''}`;
    $('[data-cdel]', v)?.addEventListener('click', async e => {
      const btn = e.currentTarget;
      if (!await confirmBox(`حذف العميل <b>${esc(c.name || '+' + c.phone)}</b>؟<br>الفواتير تبقى باسمه ورقمه.`, 'حذف العميل', true)) return;
      await busy(btn, async () => { try { const r = await Api.del('customers/' + id); toast(r.message, 'ok'); go('customers'); } catch (er) { fail(er); } });
    });
    $('[data-pay]', v)?.addEventListener('click', () => {
      const s = sheet({ title: 'تحصيل آجل ' + (c.name || ''), body: `<form class="f"><div class="pay-total"><span>المستحق</span><b>${money(c.due)}</b><small>د.ك</small></div>
        ${fl('المبلغ', `<input name="amount" type="number" step="0.001" min="0" value="${c.due}" inputmode="decimal">`, 'يُوزَّع على أقدم الفواتير أولاً')}
        ${fl('طريقة الدفع', '<select name="method"><option value="cash">كاش</option><option value="knet">كي نت</option><option value="card">بطاقة</option><option value="bank">تحويل بنكي</option><option value="link">رابط دفع</option></select>')}</form>`, foot: '<button class="btn g" data-ok>تحصيل</button>' });
      $('[data-ok]', s.el).onclick = e => busy(e.target, async () => {
        try {
          const r = await Api.post(`customers/${id}/pay`, formData($('form', s.el))); s.close(); go('customer/' + id);
          thanksSheet({ url: `customers/${id}/thanks`, phone: c.phone, amount: r.paid, due: r.due_left, sale_ids: r.sale_ids, many: (r.sale_ids || []).length > 1 });
        } catch (er) { fieldErrors($('form', s.el), er); }
      });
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

  // ===== الكاشيرية بالرمز (129، 130، 131) =====
  async function Cashiers(v, _, __, alive) {
    setTitle('الكاشيرية');
    const d = await Api.get('cashiers');
    if (!alive()) return;
    topBtn(`${I.plus}<span>كاشير</span>`, () => cashierForm(null, d));
    v.innerHTML = `<div class="card"><p class="small">${d.pin.required ? '✅ رمز PIN <b>إلزامي</b>: كل من يفتح نقطة البيع يدخل رمزه.' : 'رمز PIN اختياري الآن — فعّله من الإعدادات ليصبح إلزامياً.'} الخروج التلقائي بعد ${int(d.pin.idle_minutes)} دقيقة.</p>
      <p class="small muted">«كاشير» يرى البيع والفواتير والعملاء والوردية فقط ولا يرى التكلفة. «مشرف» يقدر يلغي الفواتير ويتجاوز البيع بأقل من التكلفة، ولا يفتح الإعدادات والكاشيرية. «مدير» كل شيء (للمالك فقط).</p></div>
      ${d.cashiers.length ? `<div class="list">${d.cashiers.map(c => `<button class="li" data-c="${c.id}"><span class="th">${esc(c.name.charAt(0))}</span><span class="tx"><b>${esc(c.name)} ${c.is_active ? '' : '<span class="badge">موقوف</span>'}</b>
        <small><span>${esc(c.role_label)}</span>${c.admin ? `<span>مربوط بـ ${esc(c.admin)}</span>` : ''}${c.last_login_at ? `<span>آخر دخول ${dt(c.last_login_at)}</span>` : ''}</small></span></button>`).join('')}</div>` : emptyState('لا يوجد كاشيرية. أضف كاشيراً برمز من 4–6 أرقام.', X.shield)}
      <div class="row" style="margin-top:12px"><button class="btn o" data-go="activity">${X.log} سجل النشاط</button></div>`;
    $$('[data-c]', v).forEach(b => b.onclick = () => cashierForm(d.cashiers.find(c => c.id == b.dataset.c), d));
  }
  function cashierForm(c, d) {
    const s = sheet({ title: c ? 'تعديل ' + c.name : 'كاشير جديد', body: `<form class="f">${fl('الاسم', `<input name="name" required maxlength="100" value="${esc(c?.name || '')}">`)}
      ${fl(c ? 'رمز جديد (اتركه فارغاً للإبقاء)' : 'الرمز PIN', `<input name="pin" inputmode="numeric" pattern="\\d{4,6}" maxlength="6" autocomplete="off" ${c ? '' : 'required'}>`, 'من 4 إلى 6 أرقام (المشرف والمدير 6 أرقام)، لا يتكرر بين الكاشيرية')}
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
      const html = d.activity.map(a => `<div class="li"><span class="tx"><b>${a.alert ? '⚠️ ' : ''}${esc(a.label || a.action)}</b><small><span>${esc(a.who || '')}</span><span>${dt(a.at)}</span>${a.ref_type === 'sale' && a.ref_id ? `<a href="#pos/sale/${a.ref_id}">فاتورة</a>` : ''}${detailText(a.details)}</small></span></div>`).join('');
      if (!more) list.innerHTML = d.activity.length ? `<div class="list">${html}</div>` : emptyState('لا يوجد نشاط.', X.log);
      else $('.list', list).insertAdjacentHTML('beforeend', html);
      pager(list, d, () => { page++; return load(true); });
    }
    $$('[data-a]', v).forEach(c => c.onclick = () => { $$('[data-a]', v).forEach(x => x.classList.toggle('on', x === c)); alerts = !!c.dataset.a; load().catch(fail); });
    await load();
  }

  P.view('sales', Sales); P.view('sale', Sale, { detail: true, top: 'sales' });
  P.view('customers', Customers); P.view('customer', Customer, { detail: true, top: 'customers' });
  P.view('cashiers', Cashiers, { top: 'settings' }); P.view('activity', Activity, { detail: true, top: 'settings' });
  P.nav([
    { id: 'sales', label: 'الفواتير', ic: X.inv, cashier: true },
    { id: 'customers', label: 'العملاء والآجل', ic: X.users, cashier: true },
  ], 'sell');
})();
