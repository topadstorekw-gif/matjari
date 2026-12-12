// نقطة البيع — المرحلة 2: الفلوس والأرباح (شاشة اليوم، الأرباح، المصاريف، الحسابات، الميزانية، تقرير Z، الإعدادات)
// الواجهات: systempos/reports/*, accounts, ledger, money, expenses, settings — للمالك والمدير
(function () {
  'use strict';
  const P = window.POS;
  const { $, $$, esc, money, kwd, int, today, dt, dOnly, icon, I, Api, qs, S, toast, fail, sheet, confirmBox, fieldErrors, busy, tgl, fl, formData, emptyState, skeleton, go, setTitle, topBtn } = P;
  const X = {
    wallet: icon('<rect x="3" y="6" width="18" height="14" rx="2"/><path d="M16 13h2M3 10h18M7 6V4h10v2"/>'),
    receipt: icon('<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6M9 16h3"/>'),
    sun: icon('<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>'),
    scale: icon('<path d="M12 3v18M5 21h14M6 7h12M6 7l-3 7a3 3 0 0 0 6 0zM18 7l-3 7a3 3 0 0 0 6 0z"/>'),
    z: icon('<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8l-8 8h8"/>'),
    gear: icon('<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>'),
    xls: icon('<rect x="4" y="3" width="16" height="18" rx="2"/><path d="m9 9 6 6M15 9l-6 6"/>'),
    pdf: icon('<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M8 15h8M8 18h5"/>'),
    wa: icon('<path d="M3 21l1.6-4.6A8.5 8.5 0 1 1 8 19.6z"/><path d="M9 9.5c.3 2 2.2 4 4.5 4.6l1.2-1.2 1.8.9-.5 1.6c-3.7.2-7.5-3.6-7.3-7.3l1.6-.5.9 1.8z"/>'),
  };
  P.X = X;
  const BASE = '/api/admin/systempos/';
  const pct = v => v == null ? '—' : (Math.round(v * 10) / 10) + '%';
  const dot = c => `<i class="mdot ${c || 'none'}"></i>`;
  const diffPct = (a, b) => b ? Math.round((a - b) / Math.abs(b) * 100) : null;
  const trend = (a, b) => { const d = diffPct(a, b); return d == null ? '' : `<small class="${d >= 0 ? 'pos-plus' : 'neg'}">${d >= 0 ? '▲' : '▼'} ${Math.abs(d)}% عن أمس</small>`; };
  P.pct = pct; P.dot = dot;

  // ===== الفترة (من تاريخ لتاريخ) =====
  const iso = d => new Date(d.getTime() + 3 * 3600e3).toISOString().slice(0, 10);
  function presetRange(k) {
    const now = new Date(Date.now() + 3 * 3600e3);
    const d = (y, m, day) => new Date(Date.UTC(y, m, day)).toISOString().slice(0, 10);
    const y = now.getUTCFullYear(), m = now.getUTCMonth(), t = today();
    switch (k) {
      case 'today': return [t, t];
      case 'yday': { const x = iso(new Date(Date.now() - 864e5)); return [x, x]; }
      case '7': return [iso(new Date(Date.now() - 6 * 864e5)), t];
      case '30': return [iso(new Date(Date.now() - 29 * 864e5)), t];
      case 'month': return [d(y, m, 1), t];
      case 'lmonth': return [d(y, m - 1, 1), d(y, m, 0)];
      case 'year': return [d(y, 0, 1), t];
      default: return S.range || [d(y, m, 1), t];
    }
  }
  const PRESETS = [['today', 'اليوم'], ['yday', 'أمس'], ['7', '7 أيام'], ['month', 'هذا الشهر'], ['lmonth', 'الشهر الماضي'], ['30', '30 يوم'], ['year', 'هذه السنة'], ['custom', 'مخصص']];
  function rangeBar(onChange, def = 'month') {
    S.rangeKey = S.rangeKey || def;
    S.range = S.range || presetRange(S.rangeKey);
    const el = document.createElement('div');
    el.innerHTML = `<div class="chips">${PRESETS.map(([k, l]) => `<button class="chip ${k === S.rangeKey ? 'on' : ''}" data-k="${k}">${l}</button>`).join('')}</div>
      <div class="row range-in" ${S.rangeKey === 'custom' ? '' : 'hidden'}><label class="fl" style="flex:1"><span>من</span><input type="date" name="from" value="${S.range[0]}"></label>
      <label class="fl" style="flex:1"><span>إلى</span><input type="date" name="to" value="${S.range[1]}"></label></div>`;
    $$('.chip', el).forEach(c => c.onclick = () => {
      $$('.chip', el).forEach(x => x.classList.toggle('on', x === c));
      S.rangeKey = c.dataset.k;
      $('.range-in', el).hidden = S.rangeKey !== 'custom';
      if (S.rangeKey !== 'custom') { S.range = presetRange(S.rangeKey); onChange(S.range); }
    });
    $$('input', el).forEach(i => i.onchange = () => { S.range = [$('[name=from]', el).value, $('[name=to]', el).value]; if (S.range[0] && S.range[1]) onChange(S.range); });
    return el;
  }
  P.rangeBar = rangeBar;
  const exportBtns = (path, params) => `<div class="row exp"><button class="btn o sm" data-exp="csv">${X.xls} Excel</button><button class="btn o sm" data-exp="pdf">${X.pdf} PDF</button></div>`;
  function bindExport(root, path, params) {
    $$('[data-exp]', root).forEach(b => b.onclick = () => window.open(BASE + path + '?' + qs({ ...params(), format: b.dataset.exp }), '_blank'));
  }
  P.exportBtns = exportBtns; P.bindExport = bindExport; P.rangeBar = rangeBar;
  function bars(values, labels, fmt = money) {
    const max = Math.max(...values.map(Math.abs), 0.001);
    return `<div class="bars">${values.map((v, i) => `<div class="bar" title="${esc(labels[i])}: ${fmt(v)}"><i style="height:${Math.max(2, Math.abs(v) / max * 100)}%" class="${v < 0 ? 'neg' : ''}"></i><span>${esc(labels[i])}</span></div>`).join('')}</div>`;
  }
  P.bars = bars;
  const methodName = m => ({ cash: 'كاش', knet: 'كي نت', card: 'بطاقة', credit: 'آجل', bank: 'تحويل', link: 'رابط دفع', balance: 'رصيد' }[m] || m);
  P.methodName = methodName;

  // ===== شاشة «اليوم» للمالك (181، 143) =====
  async function Today(v, _, __, alive) {
    setTitle('اليوم');
    v.innerHTML = `<div class="grid">${'<div class="kpi skel" style="height:86px"></div>'.repeat(4)}</div>`;
    const load = async () => {
      const d = await Api.get('reports/today');
      if (!alive()) return false;
      const t = d.today, y = d.yesterday;
      const hours = d.hours.map((x, h) => [x, h]).filter(([, h]) => h >= 8 || d.hours[h] > 0);
      v.innerHTML = `
        <div class="grid">
          <div class="kpi"><span>مبيعات اليوم</span><b>${money(t.revenue)}</b>${trend(t.revenue, y.revenue) || '<small>د.ك</small>'}</div>
          <div class="kpi good"><span>الربح الإجمالي</span><b>${money(t.gross_profit)}</b><small>هامش ${pct(t.margin)}</small></div>
          <div class="kpi ${t.net_profit < 0 ? 'bad' : 'good'}"><span>صافي الربح</span><b>${money(t.net_profit)}</b>${trend(t.net_profit, y.net_profit) || '<small>بعد المصاريف</small>'}</div>
          <div class="kpi"><span>الفواتير والطلبات</span><b>${int(t.orders)}</b><small>المحل ${int(t.pos.count)} · أونلاين ${int(t.online.count)}</small></div>
        </div>
        ${t.missing_cost ? `<div class="banner warn" style="margin:10px 0 0">${int(t.missing_cost)} صنف مباع بدون تكلفة — الربح غير دقيق.</div>` : ''}
        <div class="card" style="margin-top:12px"><h3>${I.chart} المبيعات حسب الساعة</h3>${bars(hours.map(h => h[0]), hours.map(h => String(h[1])))}</div>
        <div class="grid g3" style="margin-top:12px">
          <div class="card"><h3>${I.cash} طرق الدفع (المحل)</h3>${d.methods.length ? `<div class="tot">${d.methods.map(m => `<div><span>${methodName(m.method)}</span><b>${money(m.amount)}</b></div>`).join('')}</div>` : '<p class="muted small">لا توجد مبيعات بعد.</p>'}
            ${d.open_shift ? `<p class="small muted" style="margin-top:8px">وردية مفتوحة: ${int(d.open_shift)}</p>` : ''}</div>
          <div class="card"><h3>${I.box} الأكثر مبيعاً اليوم</h3>${d.top.length ? `<div class="tot">${d.top.map(p => `<div><span>${esc(p.name)} <small class="muted">× ${int(p.qty)}</small></span><b>${money(p.revenue)}</b></div>`).join('')}</div>` : '<p class="muted small">—</p>'}</div>
          <div class="card"><h3>${X.wallet} للمتابعة</h3><div class="tot">
            <div><span>ديون العملاء (آجل)</span><b>${money(d.receivables)}</b></div>
            <div><span>مخزون منخفض</span><b>${int(d.low_stock)}</b></div>
            ${d.expenses_due.map(e => `<div><span>${esc(e.title)} <small class="muted">${dOnly(e.due_date)}</small></span><b class="neg">${money(e.amount)}</b></div>`).join('')}
          </div></div>
        </div>
        <div class="sec-t">آخر العمليات</div>
        <div class="list">${d.recent.length ? d.recent.map(r => `<button class="li" data-go="${r.src === 'pos' ? 'sale/' + r.id : ''}" ${r.src === 'online' ? `data-order="${r.id}"` : ''}>
          <span class="th">${r.src === 'pos' ? I.pos : I.cart}</span><span class="tx"><b>${esc(r.number || '#' + r.id)}</b><small><span>${r.src === 'pos' ? 'المحل' : 'أونلاين'}</span>${r.customer ? `<span>${esc(r.customer)}</span>` : ''}<span>${dt(r.at)}</span></small></span>
          <span class="end"><b>${money(r.total)}</b><small>د.ك</small></span></button>`).join('') : emptyState('لا توجد عمليات اليوم.')}</div>
        <div class="grid" style="margin-top:12px"><button class="btn o" data-go="profits">${I.chart} الأرباح</button><button class="btn o" data-go="zreport">${X.z} تقرير Z</button>
          <button class="btn o" data-go="expenses">${X.receipt} مصروف</button><button class="btn o" data-go="finance">${X.scale} رأس المال</button></div>`;
      $$('[data-order]', v).forEach(b => b.onclick = () => window.open('/dashboard#orders/' + b.dataset.order, '_blank'));
      return true;
    };
    await load();
    const timer = setInterval(() => { if (!alive() || document.hidden) { if (!alive()) clearInterval(timer); return; } load().catch(() => {}); }, 60000);
  }

  // ===== الأرباح من تاريخ لتاريخ (111، 113، 114، 115) =====
  const TABS = [['sum', 'الملخص'], ['product', 'المنتجات'], ['category', 'الأقسام'], ['brand', 'العلامات'], ['source', 'المصدر'], ['invoices', 'الفواتير']];
  async function Profits(v, _, __, alive) {
    setTitle('الأرباح');
    let tab = S.profitTab || 'sum';
    v.innerHTML = '';
    v.appendChild(rangeBar(() => load().catch(fail)));
    v.insertAdjacentHTML('beforeend', `<div class="chips tabs2">${TABS.map(([k, l]) => `<button class="chip ${k === tab ? 'on' : ''}" data-t="${k}">${l}</button>`).join('')}</div><div data-body>${skeleton(4)}</div>`);
    const body = $('[data-body]', v);
    $$('[data-t]', v).forEach(c => c.onclick = () => { $$('[data-t]', v).forEach(x => x.classList.toggle('on', x === c)); tab = S.profitTab = c.dataset.t; load().catch(fail); });
    const rp = () => ({ from: S.range[0], to: S.range[1] });
    async function load(page = 1) {
      body.innerHTML = skeleton(4);
      if (tab === 'sum') {
        const p = await Api.get('reports/profit?' + qs(rp()));
        if (!alive()) return;
        const line = (l, val, cls = '', sub = '') => `<div class="${cls}"><span>${l}${sub ? ` <small class="muted">${sub}</small>` : ''}</span><b dir="ltr">${money(val)}</b></div>`;
        body.innerHTML = `
          <div class="grid">
            <div class="kpi"><span>المبيعات</span><b>${money(p.revenue)}</b><small>${int(p.orders)} فاتورة/طلب · متوسط ${money(p.average)}</small></div>
            <div class="kpi good"><span>الربح الإجمالي</span><b>${money(p.gross_profit)}</b><small>هامش ${pct(p.margin)}</small></div>
            <div class="kpi"><span>المصاريف</span><b>${money(p.expenses)}</b><small>+ توصيل ${money(p.delivery_cost)} + عمولات ${money(p.fees)}</small></div>
            <div class="kpi ${p.net_profit < 0 ? 'bad' : 'good'}"><span>صافي الربح</span><b>${money(p.net_profit)}</b><small>هامش ${pct(p.net_margin)}</small></div>
          </div>
          ${p.missing_cost ? `<div class="banner warn" style="margin:10px 0 0">${int(p.missing_cost)} صنف مباع بدون تكلفة — أكمل التكلفة من المنتجات ليصبح الربح دقيقاً.</div>` : ''}
          ${p.days && p.days.length > 1 ? `<div class="card" style="margin-top:12px"><h3>${I.chart} الربح اليومي</h3>${bars(p.days.map(d => d.profit), p.days.map(d => d.date.slice(8)))}</div>` : ''}
          <div class="card" style="margin-top:12px"><h3>${X.receipt} قائمة الدخل ${exportBtns()}</h3><div class="tot">
            ${line('مبيعات المحل', p.pos.revenue, '', int(p.pos.count) + ' فاتورة')}
            ${line('مبيعات الموقع والتطبيق', p.online.revenue, '', int(p.online.count) + ' طلب')}
            ${line('إجمالي المبيعات', p.revenue, 'big')}
            ${line('تكلفة البضاعة المباعة', -p.cogs)}
            ${line('الربح الإجمالي', p.gross_profit, 'big')}
            ${line('رسوم الشحن من العملاء', p.shipping_income)}
            ${line('تكلفة التوصيل الفعلية', -p.delivery_cost)}
            ${line('عمولات كي نت والبطاقات', -p.fees)}
            ${p.expenses_by_category.map(c => line('مصروف: ' + esc(c.name), -c.amount)).join('')}
            ${line('صافي الربح', p.net_profit, 'big ' + (p.net_profit < 0 ? 'neg' : 'pos-plus'))}
          </div></div>
          <div class="grid g3" style="margin-top:12px">
            <div class="card"><h3>المحل</h3><div class="tot">${line('المبيعات', p.pos.revenue)}${line('التكلفة', p.pos.cost)}${line('الربح', p.pos.profit)}${line('الخصومات', p.pos.discount)}</div></div>
            <div class="card"><h3>أونلاين</h3><div class="tot">${line('المبيعات', p.online.revenue)}${line('التكلفة', p.online.cost)}${line('الربح', p.online.profit)}${line('الشحن', p.online.shipping)}</div></div>
            <div class="card"><h3>المصاريف حسب التصنيف</h3>${p.expenses_by_category.length ? `<div class="tot">${p.expenses_by_category.map(c => line(esc(c.name), c.amount)).join('')}</div>` : '<p class="muted small">لا توجد مصاريف.</p>'}</div>
          </div>`;
        bindExport(body, 'reports/profit', rp);
      } else if (tab === 'invoices') {
        const src = S.invSrc || 'all';
        const d = await Api.get('reports/invoices?' + qs({ ...rp(), source: src, page }));
        if (!alive()) return;
        const html = d.invoices.map(x => `<button class="li" ${x.src === 'pos' ? `data-go="sale/${x.id}"` : `data-order="${x.id}"`}>
          <span class="tx"><b>${dot(x.color)} ${esc(x.number || '#' + x.id)}</b><small><span>${x.src === 'pos' ? 'المحل' : 'أونلاين'}</span>${x.customer ? `<span>${esc(x.customer)}</span>` : ''}<span>${dt(x.at)}</span>
          <span>تكلفة ${money(x.cost)}</span>${x.delivery ? `<span>توصيل ${money(x.delivery)}</span>` : ''}</small></span>
          <span class="end"><b>${money(x.revenue)}</b><small class="${x.profit < 0 ? 'neg' : 'pos-plus'}">ربح ${money(x.profit)} · ${pct(x.margin)}</small></span></button>`).join('');
        if (page === 1) {
          body.innerHTML = `<div class="row" style="margin-bottom:8px"><div class="chips" style="flex:1;padding:0">${[['all', 'الكل'], ['pos', 'المحل'], ['online', 'أونلاين']].map(([k, l]) => `<button class="chip ${k === src ? 'on' : ''}" data-src="${k}">${l}</button>`).join('')}</div>${exportBtns()}</div>
            <div class="muted small" style="margin:0 4px 8px">${int(d.total)} فاتورة/طلب — اضغط طلب أونلاين لتعديل تكلفة توصيله.</div>
            ${d.invoices.length ? `<div class="list">${html}</div>` : emptyState('لا توجد فواتير في هذه الفترة.')}`;
          $$('[data-src]', body).forEach(c => c.onclick = () => { S.invSrc = c.dataset.src; load().catch(fail); });
          bindExport(body, 'reports/invoices', () => ({ ...rp(), source: src }));
        } else $('.list', body).insertAdjacentHTML('beforeend', html);
        $('.more', body)?.remove();
        if (d.page < d.pages) { body.insertAdjacentHTML('beforeend', '<button class="btn o more">تحميل المزيد</button>'); $('.more', body).onclick = e => busy(e.target, () => load(page + 1)); }
        $$('[data-order]', body).forEach(b => b.onclick = () => deliveryCostForm(b.dataset.order, () => load()));
      } else {
        const d = await Api.get('reports/breakdown?' + qs({ ...rp(), by: tab }));
        if (!alive()) return;
        const mc = d.margin_colors;
        body.innerHTML = `<div class="row" style="margin-bottom:8px"><span class="muted small" style="flex:1">${dot('red')} أقل من ${mc.low}% ${dot('yellow')} أقل من ${mc.mid}% ${dot('green')} ${mc.mid}% فأكثر</span>${exportBtns()}</div>
          ${d.rows.length ? `<div class="list">${d.rows.map(r => `<${tab === 'product' && r.id ? `button class="li" data-go="product/${r.id}"` : 'div class="li"'}>
            <span class="tx"><b>${dot(r.color)} ${esc(r.name)}</b><small><span>${int(r.qty)} قطعة</span><span>تكلفة ${money(r.cost)}</span><span>${r.share}% من المبيعات</span>${r.no_cost ? '<span class="badge y">بدون تكلفة</span>' : ''}</small>
            <span class="meter"><i style="width:${Math.min(100, Math.max(0, r.margin || 0))}%" class="${r.color}"></i></span></span>
            <span class="end"><b>${money(r.revenue)}</b><small class="${r.profit < 0 ? 'neg' : 'pos-plus'}">ربح ${money(r.profit)} · ${pct(r.margin)}</small></span></${tab === 'product' && r.id ? 'button' : 'div'}>`).join('')}</div>` : emptyState('لا توجد مبيعات في هذه الفترة.')}`;
        bindExport(body, 'reports/breakdown', () => ({ ...rp(), by: tab }));
      }
    }
    await load();
  }
  function deliveryCostForm(id, done) {
    const s = sheet({ title: 'تكلفة التوصيل الفعلية', body: `<form class="f">${fl('ما دفعته للمندوب/شركة الشحن (د.ك)', '<input name="delivery_cost" type="number" step="0.001" min="0" inputmode="decimal">', 'اتركه فارغاً لاستخدام التكلفة الافتراضية من الإعدادات.')}
      <a href="/dashboard#orders/${id}" target="_blank" class="small">فتح الطلب في لوحة التحكم</a></form>`, foot: '<button class="btn" data-ok>حفظ</button>' });
    $('[data-ok]', s.el).onclick = e => busy(e.target, async () => {
      const val = $('[name=delivery_cost]', s.el).value;
      try { await Api.post(`orders/${id}/delivery-cost`, { delivery_cost: val === '' ? null : val }); toast('تم الحفظ', 'ok'); s.close(); done && done(); } catch (er) { fail(er); }
    });
  }

  // ===== المصاريف (102، 175، 106) =====
  async function Expenses(v, _, __, alive) {
    setTitle('المصاريف');
    topBtn(`${I.plus}<span>مصروف</span>`, () => expenseForm(null, () => load()));
    let f = S.expFilter || '', page = 1;
    v.innerHTML = `<div data-due></div>
      <div class="chips">${[['', 'الكل'], ['due', 'مستحق'], ['overdue', 'متأخر'], ['paid', 'مدفوع']].map(([k, l]) => `<button class="chip ${k === f ? 'on' : ''}" data-f="${k}">${l}</button>`).join('')}
        <button class="chip" data-cats>التصنيفات والميزانية</button></div>
      <div class="row" style="margin:0 4px 8px"><span class="muted small" data-count style="flex:1"></span>${exportBtns()}</div><div data-list>${skeleton(5)}</div>`;
    bindExport(v, 'reports/expenses-export', () => ({ from: (S.range || presetRange('month'))[0], to: (S.range || presetRange('month'))[1] }));
    const list = $('[data-list]', v);
    async function load(more) {
      if (!more) page = 1;
      const d = await Api.get('expenses?' + qs({ status: f, page }));
      if (!alive()) return;
      const du = d.due;
      $('[data-due]', v).innerHTML = du.total > 0 ? `<div class="grid" style="margin-bottom:10px"><div class="kpi ${du.overdue > 0 ? 'bad' : 'warn'}"><span>مستحق غير مدفوع</span><b>${money(du.total)}</b><small>${du.overdue > 0 ? 'متأخر ' + money(du.overdue) : 'د.ك'}</small></div></div>` : '';
      $('[data-count]', v).textContent = `${int(d.total)} مصروف · المجموع ${money(d.sum)} د.ك`;
      const html = d.expenses.map(e => `<button class="li" data-id="${e.id}"><span class="th">${e.image ? `<img src="/${esc(e.image)}" alt="" loading="lazy">` : X.receipt}</span>
        <span class="tx"><b>${esc(e.title)}</b><small>${e.category ? `<span>${esc(e.category)}</span>` : ''}<span>${dOnly(e.spent_on)}</span>
        ${e.status === 'due' ? `<span class="badge ${e.overdue ? 'r' : 'y'}">${e.overdue ? 'متأخر' : 'مستحق'} ${e.due_date ? dOnly(e.due_date) : ''}</span>` : `<span>${esc(e.account || '')}</span>`}
        ${e.repeat !== 'none' ? `<span class="badge b">${esc(e.repeat_label)}</span>` : ''}</small></span>
        <span class="end"><b>${money(e.amount)}</b><small>د.ك</small></span></button>`).join('');
      if (!more) list.innerHTML = d.expenses.length ? `<div class="list">${html}</div>` : emptyState('لا توجد مصاريف.', X.receipt);
      else $('.list', list).insertAdjacentHTML('beforeend', html);
      $('.more', list)?.remove();
      if (d.page < d.pages) { list.insertAdjacentHTML('beforeend', '<button class="btn o more">تحميل المزيد</button>'); $('.more', list).onclick = e => busy(e.target, () => { page++; return load(true); }); }
      const byId = Object.fromEntries(d.expenses.map(e => [e.id, e]));
      $$('[data-id]', list).forEach(b => b.onclick = () => expenseView(byId[b.dataset.id], () => load()));
    }
    $$('[data-f]', v).forEach(c => c.onclick = () => { $$('[data-f]', v).forEach(x => x.classList.toggle('on', x === c)); f = S.expFilter = c.dataset.f; load().catch(fail); });
    $('[data-cats]', v).onclick = () => categoriesSheet();
    await load();
  }
  let refCache = null;
  async function refs() {
    if (!refCache) {
      const [a, c] = await Promise.all([Api.get('accounts'), Api.get('expense-categories')]);
      refCache = { accounts: a.accounts.filter(x => x.is_active), cats: c.categories.filter(x => x.is_active), repeat: c.repeat };
      setTimeout(() => { refCache = null; }, 60000);
    }
    return refCache;
  }
  P.refs = refs;
  const accOpts = (accs, sel) => accs.map(a => `<option value="${a.id}" ${a.id == sel ? 'selected' : ''}>${esc(a.name)} (${money(a.balance)})</option>`).join('');
  P.accOpts = accOpts;
  async function expenseForm(e, done) {
    const r = await refs();
    const s = sheet({ title: e ? 'تعديل مصروف' : 'مصروف جديد', body: `<form class="f">
      ${fl('الوصف', `<input name="title" required maxlength="200" value="${esc(e?.title || '')}" placeholder="مثال: إيجار شهر يناير">`)}
      <div class="f2">${fl('المبلغ (د.ك)', `<input name="amount" type="number" step="0.001" min="0" inputmode="decimal" required value="${e?.amount ?? ''}">`)}
      ${fl('التاريخ', `<input name="spent_on" type="date" value="${e?.spent_on || today()}">`)}</div>
      ${fl('التصنيف', `<select name="category_id"><option value="">بدون تصنيف</option>${r.cats.map(c => `<option value="${c.id}" ${c.id == e?.category_id ? 'selected' : ''}>${esc(c.name)}</option>`).join('')}</select>`)}
      <div class="chips" style="padding:0"><button type="button" class="chip ${e?.status !== 'due' ? 'on' : ''}" data-st="paid">مدفوع</button><button type="button" class="chip ${e?.status === 'due' ? 'on' : ''}" data-st="due">مستحق (لم يُدفع بعد)</button></div>
      <input type="hidden" name="status" value="${e?.status || 'paid'}">
      <div data-paid>${fl('دُفع من', `<select name="account_id">${accOpts(r.accounts, e?.account_id)}</select>`)}</div>
      <div data-due hidden>${fl('موعد الدفع', `<input name="due_date" type="date" value="${e?.due_date || today()}">`)}</div>
      ${fl('يتكرر', `<select name="repeat">${Object.entries(r.repeat).map(([k, l]) => `<option value="${k}" ${k === (e?.repeat || 'none') ? 'selected' : ''}>${l}</option>`).join('')}</select>`, 'المتكرر: عند دفعه يُضاف المستحق القادم تلقائياً مع تذكير.')}
      <label class="fl"><span>صورة الفاتورة</span><div class="row"><label class="img-pick" data-pick>${e?.image ? `<img src="/${esc(e.image)}">` : 'اضغط<br>للتصوير'}<input type="file" name="image" accept="image/*" capture="environment" hidden></label>
        ${e?.image ? '<label class="row small"><input type="checkbox" name="remove_image"> حذف الصورة</label>' : ''}</div></label>
      ${fl('ملاحظة', `<textarea name="note" maxlength="1000">${esc(e?.note || '')}</textarea>`)}
    </form>`, foot: `${e ? '<button class="btn d" data-del>حذف</button>' : ''}<button class="btn" data-ok>حفظ</button>` });
    const form = $('form', s.el);
    const setSt = st => { form.status.value = st; $$('[data-st]', form).forEach(c => c.classList.toggle('on', c.dataset.st === st)); $('[data-paid]', form).hidden = st === 'due'; $('[data-due]', form).hidden = st !== 'due'; };
    setSt(e?.status || 'paid');
    $$('[data-st]', form).forEach(c => c.onclick = () => setSt(c.dataset.st));
    form.image.onchange = () => { const f = form.image.files[0], pk = $('[data-pick]', form); if (!f) return; [...pk.childNodes].forEach(n => n !== form.image && n.remove()); pk.prepend(Object.assign(document.createElement('img'), { src: URL.createObjectURL(f) })); };
    $('[data-ok]', s.el).onclick = ev => busy(ev.target, async () => {
      const fd = new FormData(form);
      if (!form.image.files[0]) fd.delete('image');
      fd.set('remove_image', form.remove_image?.checked ? '1' : '0');
      try { await Api.post(e ? 'expenses/' + e.id : 'expenses', fd); toast('تم الحفظ', 'ok'); refCache = null; s.close(); done && done(); } catch (er) { fieldErrors(form, er); }
    });
    $('[data-del]', s.el)?.addEventListener('click', async () => {
      if (!await confirmBox('حذف هذا المصروف؟ يرجع مبلغه للحساب.', 'حذف', true)) return;
      try { await Api.del('expenses/' + e.id); toast('تم الحذف', 'ok'); s.close(); done && done(); } catch (er) { fail(er); }
    });
  }
  async function expenseView(e, done) {
    if (e.status !== 'due') return expenseForm(e, done);
    const r = await refs();
    const s = sheet({ title: e.title, body: `<div class="tot"><div><span>المبلغ</span><b>${money(e.amount)} د.ك</b></div><div><span>موعد الدفع</span><b>${dOnly(e.due_date)}</b></div>
      ${e.repeat !== 'none' ? `<div><span>يتكرر</span><b>${esc(e.repeat_label)}</b></div>` : ''}</div>
      <form class="f" style="margin-top:14px">${fl('ادفع من', `<select name="account_id">${accOpts(r.accounts)}</select>`)}<div class="f2">${fl('تاريخ الدفع', `<input type="date" name="paid_on" value="${today()}">`)}
      ${fl('المبلغ المدفوع', `<input name="amount" type="number" step="0.001" value="${e.amount}">`)}</div></form>`,
    foot: '<button class="btn o" data-edit>تعديل</button><button class="btn g" data-pay>دفع الآن</button>' });
    $('[data-edit]', s.el).onclick = () => { s.close(); expenseForm(e, done); };
    $('[data-pay]', s.el).onclick = ev => busy(ev.target, async () => {
      try { const res = await Api.post(`expenses/${e.id}/pay`, formData($('form', s.el))); toast(res.message, 'ok'); refCache = null; s.close(); done && done(); } catch (er) { fieldErrors($('form', s.el), er); }
    });
  }
  async function categoriesSheet() {
    let month = today().slice(0, 7);
    const s = sheet({ title: 'التصنيفات والميزانية الشهرية', wide: true, body: '<div data-b></div>', foot: '<button class="btn o" data-add>تصنيف جديد</button>' });
    async function load() {
      const d = await Api.get('expense-categories?month=' + month);
      $('[data-b]', s.el).innerHTML = `<div class="row" style="margin-bottom:10px"><label class="fl" style="flex:1"><span>الشهر</span><input type="month" value="${d.month}" data-m></label>
        <div class="kpi" style="flex:1"><span>المصروف / الميزانية</span><b>${money(d.spent)} / ${money(d.budget)}</b></div></div>
        <div class="list">${d.categories.map(c => `<button class="li" data-c='${esc(JSON.stringify(c))}'><span class="tx"><b>${esc(c.name)} ${c.is_active ? '' : '<span class="badge">موقوف</span>'}</b>
          <small><span>مصروف ${money(c.spent)}</span>${c.monthly_budget != null ? `<span>ميزانية ${money(c.monthly_budget)}</span>` : '<span>بدون ميزانية</span>'}</small>
          ${c.monthly_budget ? `<span class="meter"><i style="width:${Math.min(100, c.used_pct)}%" class="${c.over ? 'red' : c.used_pct > 80 ? 'yellow' : 'green'}"></i></span>` : ''}</span>
          <span class="end">${c.used_pct != null ? `<b class="${c.over ? 'neg' : ''}">${c.used_pct}%</b>` : ''}</span></button>`).join('')}</div>`;
      $('[data-m]', s.el).onchange = ev => { month = ev.target.value; load().catch(fail); };
      $$('[data-c]', s.el).forEach(b => b.onclick = () => catForm(JSON.parse(b.dataset.c), load));
    }
    $('[data-add]', s.el).onclick = () => catForm(null, load);
    await load();
  }
  function catForm(c, done) {
    const s = sheet({ title: c ? 'تعديل تصنيف' : 'تصنيف جديد', body: `<form class="f">${fl('الاسم', `<input name="name" required value="${esc(c?.name || '')}">`)}
      ${fl('الميزانية الشهرية (د.ك)', `<input name="monthly_budget" type="number" step="0.001" min="0" value="${c?.monthly_budget ?? ''}">`, 'تنبيه عند تجاوزها.')}
      ${tgl('is_active', 'مفعّل', 'يظهر عند إضافة مصروف', c ? c.is_active : true)}</form>`, foot: '<button class="btn" data-ok>حفظ</button>' });
    $('[data-ok]', s.el).onclick = e => busy(e.target, async () => {
      try { await Api.post('expense-categories', { ...formData($('form', s.el)), id: c?.id }); refCache = null; s.close(); done(); } catch (er) { fieldErrors($('form', s.el), er); }
    });
  }

  // ===== الحسابات وحركة الفلوس (104، 105، 176) =====
  async function Accounts(v, _, __, alive) {
    setTitle('الحسابات والفلوس');
    topBtn(`${I.plus}<span>حركة</span>`, () => moneyForm('owner_withdraw', () => load()));
    let tab = 'list';
    v.innerHTML = `<div data-acc>${skeleton(3)}</div>
      <div class="grid" style="margin-top:10px"><button class="btn o" data-m="owner_withdraw">سحب المالك</button><button class="btn o" data-m="owner_deposit">إيداع رأس مال</button>
      <button class="btn o" data-m="transfer">تحويل بين الحسابات</button><button class="btn o" data-m="adjustment">تسوية رصيد</button></div>
      <div class="chips" style="margin-top:14px"><button class="chip on" data-t="list">حركة الفلوس</button><button class="chip" data-t="flow">التدفق النقدي</button></div>
      <div data-tb></div>`;
    $$('[data-m]', v).forEach(b => b.onclick = () => moneyForm(b.dataset.m, () => load()));
    $$('[data-t]', v).forEach(c => c.onclick = () => { $$('[data-t]', v).forEach(x => x.classList.toggle('on', x === c)); tab = c.dataset.t; loadTab().catch(fail); });
    let accId = '';
    async function load() {
      const d = await Api.get('accounts');
      if (!alive()) return;
      $('[data-acc]', v).innerHTML = `<div class="grid">${d.accounts.map(a => `<button class="kpi ${a.balance < 0 ? 'bad' : ''} ${String(a.id) === accId ? 'sel' : ''}" data-a="${a.id}"><span>${esc(a.name)} ${a.is_active ? '' : '(موقوف)'}</span><b>${money(a.balance)}</b><small>${esc(a.kind_label)}</small></button>`).join('')}
        <div class="kpi good"><span>مجموع الفلوس</span><b>${money(d.total)}</b><small>د.ك</small></div></div>
        <div class="row" style="margin-top:8px"><button class="btn o sm" data-new>${I.plus} حساب جديد</button><button class="btn o sm" data-edit ${accId ? '' : 'hidden'}>${I.edit} تعديل الحساب المحدد</button></div>`;
      $$('[data-a]', v).forEach(b => b.onclick = () => { accId = accId === b.dataset.a ? '' : b.dataset.a; load(); loadTab(); });
      $('[data-new]', v).onclick = () => accountForm(null, d.kinds, load);
      $('[data-edit]', v).onclick = () => accountForm(d.accounts.find(a => String(a.id) === accId), d.kinds, load);
      await loadTab();
    }
    async function loadTab(page = 1) {
      const tb = $('[data-tb]', v);
      if (tab === 'flow') {
        tb.innerHTML = '';
        tb.appendChild(rangeBar(() => loadTab().catch(fail)));
        const d = await Api.get('reports/cashflow?' + qs({ from: S.range[0], to: S.range[1], account_id: accId }));
        tb.insertAdjacentHTML('beforeend', `<div class="grid"><div class="kpi good"><span>داخل</span><b>${money(d.in)}</b></div><div class="kpi bad"><span>خارج</span><b>${money(d.out)}</b></div>
          <div class="kpi"><span>الصافي</span><b>${money(d.net)}</b></div></div>
          <div class="card" style="margin-top:10px"><h3>حسب النوع ${exportBtns()}</h3><div class="tbl-wrap"><table class="tbl"><tr><th>النوع</th><th class="n">داخل</th><th class="n">خارج</th></tr>
          ${d.by_type.map(t => `<tr><td>${esc(t.label)}</td><td class="n pos-plus">${t.in ? money(t.in) : ''}</td><td class="n neg">${t.out ? money(t.out) : ''}</td></tr>`).join('')}</table></div></div>
          <div class="card"><h3>الحسابات</h3><div class="tbl-wrap"><table class="tbl"><tr><th>الحساب</th><th class="n">أول الفترة</th><th class="n">داخل</th><th class="n">خارج</th><th class="n">آخر الفترة</th></tr>
          ${d.accounts.map(a => `<tr><td>${esc(a.name)}</td><td class="n">${money(a.opening)}</td><td class="n">${money(a.in)}</td><td class="n">${money(a.out)}</td><td class="n"><b>${money(a.closing)}</b></td></tr>`).join('')}</table></div></div>
          ${d.days.length > 1 ? `<div class="card"><h3>صافي كل يوم</h3>${bars(d.days.map(x => x.in - x.out), d.days.map(x => x.date.slice(8)))}</div>` : ''}`);
        bindExport(tb, 'reports/cashflow', () => ({ from: S.range[0], to: S.range[1], account_id: accId }));
        return;
      }
      const d = await Api.get('ledger?' + qs({ account_id: accId, page }));
      const html = d.entries.map(e => `<div class="li"><span class="tx"><b>${esc(e.type_label)}${e.note ? ' — ' + esc(e.note) : ''}</b><small><span>${esc(e.account)}</span><span>${dOnly(e.date)}</span>${e.admin ? `<span>${esc(e.admin)}</span>` : ''}
        ${['owner_withdraw', 'owner_deposit', 'transfer_in', 'transfer_out', 'cash_in', 'cash_out', 'adjustment'].includes(e.type) && S.boot.admin.role === 'owner' ? `<a href="#" data-del="${e.id}">حذف</a>` : ''}</small></span>
        <span class="end"><b class="${e.amount < 0 ? 'neg' : 'pos-plus'}" dir="ltr">${e.amount > 0 ? '+' : ''}${money(e.amount)}</b></span></div>`).join('');
      if (page === 1) tb.innerHTML = `<div class="row" style="margin:6px 4px 8px"><span class="muted small" style="flex:1">داخل ${money(d.in)} · خارج ${money(d.out)}</span><button class="btn o sm" data-lx>${X.xls} Excel</button></div>
        ${d.entries.length ? `<div class="list">${html}</div>` : emptyState('لا توجد حركات.', X.wallet)}`;
      else $('.list', tb).insertAdjacentHTML('beforeend', html);
      $('[data-lx]', tb) && ($('[data-lx]', tb).onclick = () => window.open(BASE + 'reports/ledger-export?' + qs({ account_id: accId, from: '2020-01-01', to: today() }), '_blank'));
      $('.more', tb)?.remove();
      if (d.page < d.pages) { tb.insertAdjacentHTML('beforeend', '<button class="btn o more">تحميل المزيد</button>'); $('.more', tb).onclick = e => busy(e.target, () => loadTab(page + 1)); }
      $$('[data-del]', tb).forEach(a => a.onclick = async ev => { ev.preventDefault(); if (!await confirmBox('حذف هذه الحركة؟', 'حذف', true)) return; try { await Api.del('ledger/' + a.dataset.del); load(); } catch (er) { fail(er); } });
    }
    await load();
  }
  function accountForm(a, kinds, done) {
    const s = sheet({ title: a ? 'تعديل حساب' : 'حساب جديد', body: `<form class="f">${fl('اسم الحساب', `<input name="name" required value="${esc(a?.name || '')}" placeholder="مثال: بنك بوبيان">`)}
      ${fl('النوع', `<select name="kind">${Object.entries(kinds).map(([k, l]) => `<option value="${k}" ${k === a?.kind ? 'selected' : ''}>${l}</option>`).join('')}</select>`)}
      ${fl('الرصيد الافتتاحي (د.ك)', `<input name="opening_balance" type="number" step="0.001" value="${a?.opening_balance ?? 0}">`, 'المبلغ الموجود في الحساب قبل البدء بالنظام.')}
      ${tgl('is_active', 'مفعّل', 'الحساب الموقوف لا يظهر في الاختيارات', a ? a.is_active : true)}</form>`, foot: '<button class="btn" data-ok>حفظ</button>' });
    $('[data-ok]', s.el).onclick = e => busy(e.target, async () => {
      try { await Api.post(a ? 'accounts/' + a.id : 'accounts', formData($('form', s.el))); refCache = null; s.close(); done(); } catch (er) { fieldErrors($('form', s.el), er); }
    });
  }
  const MOVES = { owner_withdraw: 'سحب المالك', owner_deposit: 'إيداع رأس مال من المالك', transfer: 'تحويل بين الحسابات', adjustment: 'تسوية رصيد', cash_in: 'إدخال للدرج', cash_out: 'سحب من الدرج' };
  async function moneyForm(type, done) {
    const r = await refs();
    const s = sheet({ title: MOVES[type], body: `<form class="f"><div class="chips" style="padding:0">${Object.entries(MOVES).slice(0, 4).map(([k, l]) => `<button type="button" class="chip ${k === type ? 'on' : ''}" data-ty="${k}">${l}</button>`).join('')}</div>
      <input type="hidden" name="type" value="${type}">
      ${fl('المبلغ (د.ك)', '<input name="amount" type="number" step="0.001" min="0" inputmode="decimal" required>')}
      ${fl('<span data-from>الحساب</span>', `<select name="account_id">${accOpts(r.accounts)}</select>`)}
      <div data-to hidden>${fl('إلى حساب', `<select name="to_account_id">${accOpts(r.accounts, r.accounts[2]?.id)}</select>`)}</div>
      <div data-dir hidden>${fl('الاتجاه', '<select name="direction"><option value="in">زيادة الرصيد</option><option value="out">نقص الرصيد</option></select>')}</div>
      <div class="f2">${fl('التاريخ', `<input type="date" name="date" value="${today()}">`)}${fl('ملاحظة', '<input name="note" maxlength="300">')}</div></form>`,
    foot: '<button class="btn" data-ok>تسجيل</button>' });
    const form = $('form', s.el);
    const set = t => { form.type.value = t; $$('[data-ty]', form).forEach(c => c.classList.toggle('on', c.dataset.ty === t)); $('[data-to]', form).hidden = t !== 'transfer'; $('[data-dir]', form).hidden = t !== 'adjustment'; $('.sheet-h b', s.el).textContent = MOVES[t]; $('[data-from]', form).textContent = t === 'transfer' ? 'من حساب' : 'الحساب'; };
    set(type);
    $$('[data-ty]', form).forEach(c => c.onclick = () => set(c.dataset.ty));
    $('[data-ok]', s.el).onclick = e => busy(e.target, async () => {
      try { await Api.post('money', formData(form)); toast('تم التسجيل', 'ok'); refCache = null; s.close(); done && done(); } catch (er) { fieldErrors(form, er); }
    });
  }
  P.moneyForm = moneyForm;

  // ===== رأس المال والميزانية (112، 177) =====
  async function Finance(v, _, __, alive) {
    setTitle('رأس المال والميزانية');
    v.innerHTML = skeleton(4);
    const d = await Api.get('reports/capital');
    if (!alive()) return;
    const line = (l, val, cls = '') => `<div class="${cls}"><span>${l}</span><b dir="ltr">${money(val)}</b></div>`;
    v.innerHTML = `<div class="grid">
        <div class="kpi good"><span>رأس المال الحالي (صافي قيمة المحل)</span><b>${money(d.equity.net_worth)}</b><small>الأصول − الالتزامات</small></div>
        <div class="kpi"><span>الفلوس في الحسابات</span><b>${money(d.assets.cash)}</b><small>د.ك</small></div>
        <div class="kpi"><span>المخزون بالتكلفة</span><b>${money(d.assets.inventory)}</b><small>${int(d.inventory.units)} قطعة</small></div>
        <div class="kpi ${d.liabilities.total > 0 ? 'warn' : ''}"><span>الالتزامات</span><b>${money(d.liabilities.total)}</b><small>موردين + مستحقات + عرابين</small></div>
      </div>
      ${d.inventory.missing_cost ? `<div class="banner warn" style="margin:10px 0 0">${int(d.inventory.missing_cost)} منتج بدون تكلفة — قيمة المخزون أقل من الحقيقة.</div>` : ''}
      <div class="grid g3" style="margin-top:12px">
        <div class="card"><h3>الأصول</h3><div class="tot">${d.assets.accounts.map(a => line(esc(a.name), a.balance)).join('')}${line('المخزون (بالتكلفة)', d.assets.inventory)}${line('ديون على العملاء (آجل)', d.assets.receivables)}${line('إجمالي الأصول', d.assets.total, 'big')}</div></div>
        <div class="card"><h3>الالتزامات</h3><div class="tot">${line('ديون الموردين', d.liabilities.suppliers)}${line('مصاريف مستحقة', d.liabilities.expenses_due)}${line('عرابين وحجوزات العملاء', d.liabilities.deposits)}${line('إجمالي الالتزامات', d.liabilities.total, 'big')}</div></div>
        <div class="card"><h3>حقوق المالك</h3><div class="tot">${line('أرصدة البداية', d.equity.opening)}${line('إيداعات المالك', d.equity.owner_deposits)}${line('سحوبات المالك', -d.equity.owner_withdrawals)}${line('رأس المال المدفوع', d.equity.paid_in, 'big')}${line('الأرباح المحتجزة', d.equity.retained)}${line('صافي قيمة المحل', d.equity.net_worth, 'big pos-plus')}</div></div>
      </div>
      <div class="row" style="margin-top:12px">${exportBtns()}<button class="btn o sm" data-go="profits">${I.chart} قائمة الدخل (الأرباح)</button><button class="btn o sm" data-go="accounts">${X.wallet} الحسابات</button></div>
      <p class="muted small" style="margin-top:10px">المخزون محسوب بمتوسط التكلفة الحالي. «الأرباح المحتجزة» = صافي القيمة − رأس المال المدفوع (الأرباح التي بقيت في المحل).</p>`;
    bindExport(v, 'reports/capital', () => ({}));
  }

  // ===== تقرير نهاية اليوم Z (117) + واتساب (118) =====
  async function ZReport(v, id, _, alive) {
    setTitle('تقرير نهاية اليوم (Z)');
    let date = S.zDate || today();
    v.innerHTML = `<div class="row"><label class="fl" style="flex:1"><span>اليوم</span><input type="date" value="${date}" data-d></label></div><div data-b>${skeleton(4)}</div>`;
    $('[data-d]', v).onchange = e => { date = S.zDate = e.target.value; load().catch(fail); };
    async function load() {
      const d = await Api.get('reports/day?date=' + date);
      if (!alive()) return;
      const p = d.profit;
      const line = (l, val, cls = '') => `<div class="${cls}"><span>${l}</span><b dir="ltr">${typeof val === 'number' ? money(val) : val}</b></div>`;
      $('[data-b]', v).innerHTML = `<div class="grid" style="margin-top:10px">
          <div class="kpi"><span>مبيعات المحل</span><b>${money(d.sales.total)}</b><small>${int(d.sales.count)} فاتورة · ${int(d.sales.items)} قطعة</small></div>
          <div class="kpi"><span>أونلاين</span><b>${money(d.online.total)}</b><small>${int(d.online.count)} طلب</small></div>
          <div class="kpi good"><span>الربح الإجمالي</span><b>${money(p.gross_profit)}</b><small>هامش ${pct(p.margin)}</small></div>
          <div class="kpi ${p.net_profit < 0 ? 'bad' : 'good'}"><span>صافي الربح</span><b>${money(p.net_profit)}</b><small>بعد المصاريف ${money(p.expenses)}</small></div></div>
        <div class="grid g3" style="margin-top:12px">
          <div class="card"><h3>طرق الدفع</h3><div class="tot">${d.methods.length ? d.methods.map(m => line(methodName(m.method) + (m.refunds ? ' <small class="muted">(مرتجع ' + money(m.refunds) + ')</small>' : ''), m.amount)).join('') : '<p class="muted small">لا توجد مدفوعات.</p>'}</div></div>
          <div class="card"><h3>المبيعات</h3><div class="tot">${line('متوسط الفاتورة', d.sales.average)}${line('الخصومات', d.sales.discount)}${line('التقريب', d.sales.rounding)}${line('المرتجع', d.sales.refunded)}${line('آجل غير مدفوع', d.sales.credit)}${line('فواتير ملغاة', `${int(d.voids.count)} (${money(d.voids.total)})`)}</div></div>
          <div class="card"><h3>الدرج</h3><div class="tot">${line('كاش المبيعات', d.cash_sales)}${d.cash_moves.map(m => line(esc(m.label), m.amount)).join('')}</div></div>
        </div>
        ${d.top.length ? `<div class="card" style="margin-top:12px"><h3>الأكثر مبيعاً</h3><div class="tot">${d.top.map(t => line(esc(t.name) + ' × ' + int(t.qty), Number(t.total))).join('')}</div></div>` : ''}
        <div class="row" style="margin-top:12px">${exportBtns()}<button class="btn o sm" data-wa>${X.wa} إرسال على واتساب</button><button class="btn o sm" data-go="shifts">الورديات</button></div>`;
      bindExport(v, 'reports/day', () => ({ date }));
      $('[data-wa]', v).onclick = e => busy(e.target, async () => { try { const r = await Api.post('reports/daily/send', { date }); toast(r.message, 'ok'); } catch (er) { fail(er); } });
    }
    await load();
  }

  // ===== إعدادات نقطة البيع =====
  async function Settings(v, _, __, alive) {
    setTitle('إعدادات نقطة البيع');
    v.innerHTML = skeleton(5);
    const d = await Api.get('settings');
    if (!alive()) return;
    const c = d.settings;
    const n = (name, val, step = '0.001', attrs = '') => `<input name="${name}" type="number" step="${step}" min="0" value="${esc(val ?? '')}" ${attrs}>`;
    const sel = (name, opts, val) => `<select name="${name}">${opts.map(([k, l]) => `<option value="${k}" ${String(k) === String(val) ? 'selected' : ''}>${l}</option>`).join('')}</select>`;
    const r = c.receipt;
    v.innerHTML = `<form class="f set-form">
      <div class="card"><h3>${I.cash} الدفع والعمولات</h3><div class="f2">
        ${fl('عمولة كي نت %', n('fees.knet_pct', c.fees.knet_pct, '0.01'))}${fl('كي نت مبلغ ثابت لكل عملية', n('fees.knet_fixed', c.fees.knet_fixed))}
        ${fl('عمولة البطاقة %', n('fees.card_pct', c.fees.card_pct, '0.01'))}${fl('البطاقة مبلغ ثابت', n('fees.card_fixed', c.fees.card_fixed))}</div>
        <div class="f2" style="margin-top:12px">${fl('تكلفة التوصيل الافتراضية للطلب الأونلاين', n('delivery_cost', c.delivery_cost), 'ما تدفعه للمندوب لكل طلب (يُعدَّل لكل طلب من «الأرباح ← الفواتير»).')}
        ${fl('الطلبات الأونلاين في الأرباح', sel('online_profit', [['all', 'كل الطلبات غير الملغية'], ['completed', 'المكتملة فقط']], c.online_profit))}</div>
        <div class="f2" style="margin-top:12px">${fl('هامش أحمر أقل من %', n('margin.low', c.margin.low, '1'))}${fl('هامش أصفر أقل من %', n('margin.mid', c.margin.mid, '1'))}</div></div>
      <div class="card"><h3>${I.pos} البيع</h3><div class="f2">
        ${fl('التقريب', sel('rounding.step', [['none', 'بدون'], ['0.005', '5 فلس'], ['0.010', '10 فلس'], ['0.050', '50 فلس'], ['0.100', '100 فلس'], ['0.250', 'ربع دينار'], ['0.500', 'نصف دينار'], ['1', 'دينار']], c.rounding.step))}
        ${fl('طريقة التقريب', sel('rounding.mode', [['nearest', 'لأقرب قيمة'], ['down', 'للأسفل دائماً']], c.rounding.mode))}</div>
        ${fl('البيع بأقل من التكلفة', sel('below_cost', [['block', 'ممنوع (المشرف يتجاوز بسبب)'], ['warn', 'مسموح مع تنبيه المالك'], ['allow', 'مسموح']], c.below_cost))}
        <div class="f" style="margin-top:12px">${tgl('sell.credit', 'البيع بالآجل', 'يحتاج رقم جوال العميل', c.sell.credit)}${tgl('sell.show_images', 'صور المنتجات في شاشة البيع', '', c.sell.show_images)}
        ${tgl('sell.big_touch', 'وضع اللمس الكبير', 'أزرار أكبر للآيباد والشاشات اللمسية', c.sell.big_touch)}${tgl('pos_prices', 'سعر المحل مختلف عن الموقع', 'يظهر حقل «سعر المحل» في المنتج', c.pos_prices)}</div>
        ${fl('مدة المرتجع (أيام)', n('returns.days', c.returns.days, '1'))}</div>
      <div class="card"><h3>${X.receipt} الإيصال</h3><div class="f2">
        ${fl('الورق', sel('receipt.paper', [['80', 'حراري 80 ملم'], ['58', 'حراري 58 ملم'], ['a4', 'A4']], r.paper))}${fl('اللغة', sel('receipt.lang', [['ar', 'عربي'], ['en', 'English'], ['both', 'عربي + English']], r.lang))}
        ${fl('رأس الإيصال (عربي)', `<input name="receipt.header_ar" value="${esc(r.header_ar)}">`)}${fl('Header (English)', `<input name="receipt.header_en" value="${esc(r.header_en)}">`)}
        ${fl('العنوان', `<input name="receipt.address_ar" value="${esc(r.address_ar)}">`)}${fl('Address', `<input name="receipt.address_en" value="${esc(r.address_en)}">`)}
        ${fl('الهاتف على الإيصال', `<input name="receipt.phone" value="${esc(r.phone)}" dir="ltr">`)}${fl('الرقم الضريبي/السجل', `<input name="receipt.tax_no" value="${esc(r.tax_no)}">`)}
        ${fl('أسفل الإيصال', `<input name="receipt.footer_ar" value="${esc(r.footer_ar)}">`)}${fl('Footer', `<input name="receipt.footer_en" value="${esc(r.footer_en)}">`)}
        ${fl('سياسة الاستبدال', `<textarea name="receipt.policy_ar">${esc(r.policy_ar)}</textarea>`)}${fl('Return policy', `<textarea name="receipt.policy_en">${esc(r.policy_en)}</textarea>`)}</div>
        <div class="f" style="margin-top:12px">${tgl('receipt.show_logo', 'الشعار', '', r.show_logo)}${tgl('receipt.show_qr', 'رمز QR لرابط الفاتورة', 'العميل يمسحه ليرى فاتورته', r.show_qr)}
        ${tgl('receipt.show_cashier', 'اسم الكاشير', '', r.show_cashier)}${tgl('receipt.show_customer', 'اسم وجوال العميل', '', r.show_customer)}${tgl('receipt.auto_print', 'طباعة تلقائية بعد الدفع', '', r.auto_print)}</div>
        ${fl('نص رسالة واتساب للفاتورة', `<textarea name="receipt.whatsapp_text">${esc(r.whatsapp_text)}</textarea>`, 'المتغيرات: {store} {number} {total} {link} {name}')}</div>
      <div class="card"><h3>${X.wa} التقرير اليومي على واتساب</h3>${tgl('daily_report.enabled', 'إرسال تلقائي كل يوم', d.whatsapp ? 'يحتاج واتساب مربوطاً (Evolution أو UltraMsg)' : 'واتساب غير مربوط: اربطه من لوحة التحكم ← الإشعارات', c.daily_report.enabled)}
        <div class="f2" style="margin-top:12px">${fl('الساعة', `<input name="daily_report.time" type="time" value="${esc(c.daily_report.time)}">`)}${fl('الأرقام (افصل بفاصلة)', `<input name="daily_report.numbers" value="${esc(c.daily_report.numbers.join(', '))}" dir="ltr" placeholder="+96550000000">`, 'فارغ = أرقام التاجر في إعدادات الإشعارات')}</div></div>
      <div class="card"><h3>🔐 الكاشير والأمان</h3>${tgl('pin.required', 'رمز PIN إلزامي', 'كل من يستخدم نقطة البيع يدخل رمزه — الكاشير يرى البيع فقط', c.pin.required)}
        <div class="f2" style="margin-top:12px">${fl('خروج تلقائي بعد (دقائق بدون استخدام)', n('pin.idle_minutes', c.pin.idle_minutes, '1'), '0 = بدون')}<div class="fl"><span>الكاشيرية</span><button type="button" class="btn o" data-go="cashiers">إدارة الكاشيرية</button></div></div></div>
      <div class="card"><h3>⚠️ تنبيه المالك</h3><div class="f2">${fl('خصم أكبر من %', n('alerts.discount_pct', c.alerts.discount_pct, '1'))}${fl('فرق الدرج أكبر من (د.ك)', n('alerts.drawer_diff', c.alerts.drawer_diff))}</div>
        <div class="f" style="margin-top:12px">${tgl('alerts.void', 'إلغاء فاتورة', '', c.alerts.void)}${tgl('alerts.below_cost', 'بيع بأقل من التكلفة', '', c.alerts.below_cost)}
        ${tgl('alerts.sale_push', 'إشعار لكل بيعة على تطبيق الآيفون', '', c.alerts.sale_push)}${tgl('alerts.whatsapp', 'التنبيهات على واتساب أيضاً', 'لأرقام التاجر', c.alerts.whatsapp)}</div></div>
      <div class="card"><h3>💬 رسائل واتساب</h3>
        ${fl('تذكير الآجل', `<textarea name="wa.debt">${esc(c.wa.debt)}</textarea>`, '{name} {amount} {store}')}
        ${fl('جاهز للاستلام', `<textarea name="wa.ready">${esc(c.wa.ready)}</textarea>`, '{name} {number} {store}')}
        ${fl('المندوب في الطريق', `<textarea name="wa.courier">${esc(c.wa.courier)}</textarea>`, '{name} {number} {courier} {amount}')}
        ${fl('حالة الصيانة', `<textarea name="wa.repair">${esc(c.wa.repair)}</textarea>`, '{name} {device} {number} {status} {store}')}
        ${fl('وصل المنتج المطلوب', `<textarea name="wa.arrived">${esc(c.wa.arrived)}</textarea>`, '{name} {product} {store}')}</div>
      ${S.boot.admin.role === 'owner' ? `<div class="card"><h3>🔒 قفل الشهر</h3>${fl('قفل العمليات حتى نهاية شهر', `<input type="month" name="locked_until" value="${c.locked_until ? c.locked_until.slice(0, 7) : ''}">`, 'بعد القفل لا يمكن تعديل أو حذف المصاريف والفواتير والدفعات في الأشهر المقفلة. للمالك فقط.')}</div>` : ''}
      <div class="actbar"><button class="btn" type="submit">حفظ الإعدادات</button></div></form>`;
    const form = $('form', v);
    form.onsubmit = e => {
      e.preventDefault();
      const out = {};
      for (const el of form.elements) {
        if (!el.name) continue;
        let val = el.type === 'checkbox' ? el.checked : el.value.trim();
        if (el.name === 'daily_report.numbers') val = val ? val.split(/[,،\s]+/).filter(Boolean) : [];
        if (el.name === 'locked_until') val = val ? val + '-01' : null;
        const parts = el.name.split('.');
        let o = out;
        while (parts.length > 1) { const k = parts.shift(); o = o[k] = o[k] || {}; }
        o[parts[0]] = val;
      }
      busy($('[type=submit]', form), async () => { try { await Api.put('settings', out); toast('تم الحفظ', 'ok'); } catch (er) { fieldErrors(form, er); } });
    };
  }

  // ===== تسجيل الشاشات =====
  P.view('today', Today); P.view('profits', Profits); P.view('expenses', Expenses); P.view('accounts', Accounts);
  P.view('finance', Finance); P.view('zreport', ZReport); P.view('settings', Settings);
  P.nav([
    { id: 'today', label: 'اليوم', ic: X.sun, can: 'see_cost' },
    { id: 'profits', label: 'الأرباح', ic: I.chart, can: 'see_cost' },
    { id: 'expenses', label: 'المصاريف', ic: X.receipt, can: 'see_cost' },
    { id: 'accounts', label: 'الحسابات والفلوس', ic: X.wallet, can: 'see_cost' },
    { id: 'finance', label: 'رأس المال والميزانية', ic: X.scale, can: 'see_cost' },
    { id: 'zreport', label: 'تقرير نهاية اليوم', ic: X.z, can: 'see_cost' },
  ], 'labels');
  P.nav([{ id: 'settings', label: 'الإعدادات', ic: X.gear, can: 'see_cost' }]);
  // بطاقة الأرباح المختصرة في الرئيسية
  P.hooks.home.push(async (box) => {
    if (!S.can.see_cost) return;
    try {
      const d = await Api.get('reports/today');
      box.insertAdjacentHTML('afterbegin', `<div class="sec-t">اليوم <a href="#today">التفاصيل</a></div><div class="grid">
        <button class="kpi" data-go="today"><span>مبيعات اليوم</span><b>${money(d.today.revenue)}</b>${trend(d.today.revenue, d.yesterday.revenue) || '<small>د.ك</small>'}</button>
        <button class="kpi good" data-go="today"><span>ربح اليوم</span><b>${money(d.today.gross_profit)}</b><small>صافي ${money(d.today.net_profit)}</small></button>
        <button class="kpi" data-go="sales"><span>فواتير المحل</span><b>${int(d.today.pos.count)}</b><small>${money(d.today.pos.revenue)} د.ك</small></button>
        <button class="kpi" data-go="profits"><span>طلبات أونلاين</span><b>${int(d.today.online.count)}</b><small>${money(d.today.online.revenue)} د.ك</small></button></div>`);
    } catch (e) { /* قبل التحديث */ }
  });
})();
