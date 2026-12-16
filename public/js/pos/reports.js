// نقطة البيع — «تقارير الشركة» (مختصرة بطلب المالك): تاريخ من/إلى + الأرباح، الربح حسب المنتج، الربح حسب الفاتورة، المستحقات، رأس المال
// الواجهات: systempos/reports/{profit,breakdown,invoices,capital,product-sales} + customers?due=1 — للمالك والمدير
(function () {
  'use strict';
  // الربح بعد التوصيل = ربح المنتجات + (رسوم التوصيل − أجرة المندوب) — نفس الرقم في كل الصفحات
  const opOf = x => x.gross_profit + (x.delivery?.net || 0);
  const P = window.POS;
  const { $, $$, esc, money, int, dt, dOnly, today, Api, qs, S, fail, busy, emptyState, skeleton, go, setTitle, I, debounce, sheet } = P;
  const pct = P.pct;
  const ic = P.icon('<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>');
  const thumb = r => r.image ? `<img src="/${esc(r.image)}" alt="" loading="lazy">` : `<span>${esc((r.name || '؟').trim().charAt(0))}</span>`;
  const neg = x => x < 0 ? 'neg' : 'pos-plus';

  // ===== التاريخ من / إلى (الافتراضي: من أول الشهر لليوم) =====
  function dateBar(onChange) {
    if (!S.range || !S.range[0]) S.range = [today().slice(0, 8) + '01', today()];
    const el = document.createElement('div');
    el.className = 'rq-dates';
    el.innerHTML = `<label><span>من</span><input type="date" name="from" value="${S.range[0]}"></label><label><span>إلى</span><input type="date" name="to" value="${S.range[1]}"></label>`;
    $$('input', el).forEach(i => i.onchange = () => {
      const f = $('[name=from]', el).value, t = $('[name=to]', el).value;
      if (!f || !t) return;
      S.range = f <= t ? [f, t] : [t, f];
      S.rangeKey = 'custom';
      onChange(S.range);
    });
    return el;
  }
  const rp = () => ({ from: S.range[0], to: S.range[1] });

  // ===== الأرباح: الربح − المصاريف = الصافي =====
  async function Profit(body, alive) {
    const p = await Api.get('reports/profit?' + qs(rp()));
    if (!alive()) return;
    const op = opOf(p), dl = p.delivery || { count: 0, net: 0, charged: 0, cost: 0 };
    const spent = p.expenses + p.fees;
    const line = (l, val, cls = '') => `<div class="${cls}"><span>${l}</span><b dir="ltr">${money(val)}</b></div>`;
    body.innerHTML = `
      <div class="rq-eq">
        <div class="rq-box gain"><span>الربح</span><b>${money(op)}</b><small>من ${int(p.orders)} فاتورة وطلب</small></div>
        <div class="rq-op">−</div>
        <div class="rq-box exp"><span>المصاريف</span><b>${money(spent)}</b><small>إيجار، رواتب، …</small></div>
        <div class="rq-op">=</div>
        <div class="rq-box ${p.net_profit < 0 ? 'loss' : 'net'}"><span>${p.net_profit < 0 ? 'خسارة' : 'الصافي لك'}</span><b>${money(Math.abs(p.net_profit))}</b><small>د.ك</small></div>
      </div>
      ${p.missing_cost ? `<div class="banner warn" style="margin:10px 0 0">${int(p.missing_cost)} صنف مباع بدون تكلفة — الربح غير دقيق. أضف التكلفة من صفحة المنتجات.</div>` : ''}
      <div class="grid g2" style="margin-top:12px">
        <div class="card"><h3>كيف طلع الربح؟</h3><div class="tot">
          ${line('المبيعات', p.revenue)}
          ${line('تكلفة البضاعة', -p.cogs)}
          ${dl.count ? line('أجرة المندوب والشحن', -dl.cost) : ''}
          ${line('الربح', op, 'big ' + neg(op))}
        </div></div>
        <div class="card"><h3>المصاريف</h3>${spent > 0.0005 ? `<div class="tot">
          ${p.expenses_by_category.map(c => line(esc(c.name), c.amount)).join('')}
          ${p.fees > 0.0005 ? line('عمولات كي نت والبطاقات', p.fees) : ''}
          ${line('المجموع', spent, 'big')}</div>` : '<p class="muted small">لا توجد مصاريف في هذه الفترة.</p>'}
          <button class="btn o sm" style="margin-top:10px" data-go="expenses">إضافة / إدارة المصاريف</button></div>
      </div>`;
  }

  // ===== الربح حسب المنتج =====
  async function Products(body, alive) {
    const d = await Api.get('reports/breakdown?' + qs({ ...rp(), by: 'product' }));
    if (!alive()) return;
    const rows = d.rows.slice().sort((x, y) => (y.profit ?? 0) - (x.profit ?? 0));
    const sum = rows.reduce((a, r) => a + (r.profit || 0), 0);
    body.innerHTML = rows.length ? `<div class="rq-sum"><span>${int(rows.length)} منتج</span><b class="${neg(sum)}">ربح ${money(sum)}</b></div>
      <div class="list">${rows.map(r => `<${r.id ? `button class="li" data-go="product-sales/${r.id}"` : 'div class="li"'}>
        <span class="th rq-th">${thumb(r)}</span>
        <span class="tx"><b>${esc(r.name)}</b><small><span>${int(r.qty)} قطعة</span><span>مبيعات ${money(r.revenue)}</span>${r.no_cost ? '<span class="badge y">بدون تكلفة</span>' : ''}</small></span>
        <span class="end"><b class="${neg(r.profit)}">${money(r.profit)}</b><small>ربح${r.margin != null ? ' · ' + pct(r.margin) : ''}</small></span></${r.id ? 'button' : 'div'}>`).join('')}</div>`
      : emptyState('لا توجد مبيعات في هذه الفترة.');
  }

  // ===== الربح حسب الفاتورة =====
  async function Invoices(body, alive, page = 1) {
    const d = await Api.get('reports/invoices?' + qs({ ...rp(), source: 'all', page }));
    if (!alive()) return;
    const html = d.invoices.map(x => `<button class="li" ${x.src === 'pos' ? `data-go="sale/${x.id}"` : `data-order="${x.id}"`}>
      <span class="tx"><b dir="ltr" style="text-align:start">${esc(x.number || '#' + x.id)}</b><small><span>${x.src === 'pos' ? '🏪 المحل' : '🛒 المتجر'}</span>${x.customer ? `<span>${esc(x.customer)}</span>` : ''}<span>${dt(x.at)}</span></small></span>
      <span class="end"><b class="${neg(x.profit)}">${money(x.profit)}</b><small>ربح · من ${money(x.revenue)}</small></span></button>`).join('');
    if (page === 1) body.innerHTML = d.invoices.length ? `<div class="rq-sum"><span>${int(d.total)} فاتورة وطلب</span></div><div class="list">${html}</div>` : emptyState('لا توجد فواتير في هذه الفترة.');
    else $('.list', body).insertAdjacentHTML('beforeend', html);
    $('.more', body)?.remove();
    if (d.page < d.pages) { body.insertAdjacentHTML('beforeend', '<button class="btn o more">تحميل المزيد</button>'); $('.more', body).onclick = e => busy(e.target, () => Invoices(body, alive, page + 1)); }
    $$('[data-order]', body).forEach(b => b.onclick = () => window.open('/dashboard#orders/' + b.dataset.order, '_blank'));
  }

  // ===== المستحقات على العملاء (الآن) =====
  async function Dues(body, alive) {
    const d = await Api.get('customers?' + qs({ due: 1 }));
    if (!alive()) return;
    const total = d.due_total + (d.no_customer_due || 0);
    body.innerHTML = `<div class="rq-eq one"><div class="rq-box exp"><span>المستحق على العملاء</span><b>${money(total)}</b><small>فلوس لك لم تُدفع بعد</small></div></div>
      ${d.customers.length || d.no_customer_due > 0.0005 ? `<div class="list" style="margin-top:12px">${d.customers.map(c => `<button class="li" data-go="customer/${c.id}">
        <span class="tx"><b>${esc(c.name || c.phone)}</b><small><span dir="ltr">${esc(c.phone)}</span></small></span>
        <span class="end"><b class="neg">${money(c.due)}</b><small>د.ك</small></span></button>`).join('')}
        ${d.no_customer_due > 0.0005 ? `<button class="li" data-go="sales/due"><span class="tx"><b>فواتير بدون اسم عميل</b><small><span>عرض الفواتير المستحقة</span></small></span><span class="end"><b class="neg">${money(d.no_customer_due)}</b><small>د.ك</small></span></button>` : ''}</div>
        ${d.pages > 1 ? '<button class="btn o sm" style="margin-top:10px" data-go="customers/due">عرض الكل</button>' : ''}`
      : emptyState('لا توجد مستحقات — كل العملاء دافعين 👍')}`;
  }

  // ===== رأس المال (الآن): البضاعة الموجودة بسعر التكلفة =====
  async function Capital(body, alive) {
    const [c, d] = await Promise.all([Api.get('reports/capital'), Api.get('reports/capital-products')]);
    if (!alive()) return;
    const inv = c.inventory;
    let kind = 'all', q = '';
    body.innerHTML = `<div class="rq-eq one"><div class="rq-box cap"><span>رأس المال</span><b>${money(c.equity.capital ?? inv.cost_value)}</b><small>البضاعة الموجودة بسعر التكلفة · ${int(inv.units)} قطعة (${int(inv.items)} صنف)</small></div></div>
      ${d.missing_cost ? `<div class="banner warn" style="margin:10px 0 0">${int(d.missing_cost)} منتج بدون سعر تكلفة — رأس المال أقل من الحقيقة. أضف التكلفة من صفحة المنتجات.</div>` : ''}
      <div class="sec-t" style="margin-top:16px">رأس المال حسب المنتج<button class="btn o sm cpx-st" data-stk>${I.print} جرد المخزون</button></div>
      <div class="cpx-tools"><label class="search">${I.search}<input type="search" placeholder="ابحث باسم المنتج" data-cq></label>
        <div class="chips cpx-chips"><button class="chip on" data-k="all">الكل</button><button class="chip" data-k="new">المنتجات</button><button class="chip" data-k="used">الأجهزة المستعملة</button></div></div>
      <div class="cpx-head" aria-hidden="true"><span>المنتج</span><span>الكمية</span><span>سعر الشراء</span><span>رأس المال</span></div>
      <div class="cpx-list" data-cl></div><div class="cpx-total" data-ct></div>`;
    const list = $('[data-cl]', body), tot = $('[data-ct]', body);
    function render() {
      const t = q.toLowerCase();
      const rows = d.items.filter(x => (kind === 'all' || (kind === 'used') === x.used) && (!t || (x.name + ' ' + (x.variant || '')).toLowerCase().includes(t)));
      list.innerHTML = rows.length ? rows.map(x => `<div class="cpx-row${x.cost == null ? ' nc' : ''}">
          <span class="cpx-p"><span class="rp-th">${x.image ? `<img src="${esc(x.image)}" alt="" loading="lazy">` : esc((x.name || '؟').trim().charAt(0))}</span>
            <span class="cpx-n"><b>${esc(x.name)}</b>${x.variant || x.used ? `<small>${x.variant ? esc(x.variant) : ''}${x.used ? `<em class="cpx-u">مستعمل${x.ram ? ' · ' + esc(x.ram) : ''}</em>` : ''}</small>` : ''}</span></span>
          <span class="cpx-c" data-l="الكمية">${int(x.qty)}</span>
          <span class="cpx-c" data-l="سعر الشراء">${x.cost == null ? '<i>بدون تكلفة</i>' : money(x.cost)}</span>
          <span class="cpx-c cpx-cap" data-l="رأس المال"><b>${money(x.capital)}</b></span></div>`).join('')
        : emptyState(t ? 'لا يوجد منتج مطابق.' : 'لا توجد بضاعة متوفرة.');
      const sum = rows.reduce((a, x) => a + x.capital, 0), units = rows.reduce((a, x) => a + x.qty, 0);
      tot.innerHTML = `<div><span>${kind === 'used' ? 'مجموع رأس مال الأجهزة المستعملة' : kind === 'new' ? 'مجموع رأس مال المنتجات (بدون المستعمل)' : 'مجموع رأس مال المنتجات (مع الأجهزة المستعملة)'}</span>
        <small>${int(rows.length)} صنف · ${int(units)} قطعة${kind === 'all' && d.used_total ? ` · منها مستعمل ${money(d.used_total)}` : ''}${q ? ' · حسب البحث' : ''}</small></div><b>${money(sum)}</b>`;
    }
    $$('[data-k]', body).forEach(b => b.onclick = () => { kind = b.dataset.k; $$('[data-k]', body).forEach(x => x.classList.toggle('on', x === b)); render(); });
    $('[data-cq]', body).addEventListener('input', debounce(e => { q = e.target.value.trim(); render(); }, 150));
    $('[data-stk]', body).onclick = () => stocktake(kind, q);
    render();
  }

  // ===== جرد المخزون: ملف PDF على ورق A4 (طولي أو عرضي) أسود فقط وجاهز للطباعة — بنفس الفلتر والبحث الظاهرين =====
  function stocktake(kind, q) {
    const s = sheet({ title: 'جرد المخزون', body: `<p class="muted small" style="margin:0 0 12px">ملف PDF فيه: اسم المنتج، SKU، الكمية، سعر الشراء، سعر البيع، ورأس المال — ورأس المال الكامل في آخر صفحة.</p>
      <div class="st-pick"><button class="st-o" data-o="portrait"><i class="st-pg"></i><b>A4 طولي</b></button><button class="st-o" data-o="landscape"><i class="st-pg l"></i><b>A4 عرضي</b></button></div>` });
    const opts = $$('[data-o]', s.body);
    opts.forEach(b => b.onclick = async () => {
      // نافذة فارغة الحين (قبل انتظار الخادم) حتى لا يمنعها المتصفح، ثم نحط فيها الملف
      const w = window.open('', '_blank');
      const label = b.querySelector('b'), old = label.textContent;
      opts.forEach(x => { x.disabled = true; });
      label.textContent = 'جارٍ تجهيز الملف…';
      try {
        const headers = { Accept: 'application/pdf' };
        if (S.pinToken) headers['X-POS-User'] = S.pinToken;
        const res = await fetch('/api/admin/systempos/reports/stocktake.pdf?' + qs({ orientation: b.dataset.o, kind, q }), { headers, credentials: 'same-origin' });
        if (!res.ok) throw new Error((await res.json().catch(() => ({}))).error?.message || 'تعذّر تجهيز ملف الجرد.');
        const url = URL.createObjectURL(await res.blob());
        if (w) w.location.href = url; else location.href = url;
        setTimeout(() => URL.revokeObjectURL(url), 60000);
        s.close();
      } catch (e) {
        if (w) w.close();
        fail(e);
        opts.forEach(x => { x.disabled = false; });
        label.textContent = old;
      }
    });
  }

  // ===== مبيعات منتج واحد (المحل + الأونلاين) =====
  async function ProductSales(v, id, _, alive) {
    setTitle('مبيعات المنتج');
    v.innerHTML = '';
    v.appendChild(dateBar(() => load().catch(fail)));
    v.insertAdjacentHTML('beforeend', `<div data-body>${skeleton(5)}</div>`);
    const body = $('[data-body]', v);
    async function load() {
      body.innerHTML = skeleton(5);
      const d = await Api.get('reports/product-sales?' + qs({ product_id: id, from: S.range[0], to: S.range[1] }));
      if (!alive()) return;
      const t = d.totals, pr = d.product;
      setTitle(pr.name);
      body.innerHTML = `
        <div class="card ps-head"><span class="rp-th lg">${thumb(pr)}</span><div class="ps-h"><b>${esc(pr.name)}</b><small>${dOnly(d.from)} ← ${dOnly(d.to)}</small>
          ${pr.exists ? `<button class="btn o sm" data-prod>صفحة المنتج</button>` : ''}</div></div>
        <div class="grid g4 ps-k">
          <div class="kpi"><span>القطع المباعة</span><b>${int(t.qty)}</b><small>المحل ${int(t.pos)} · أونلاين ${int(t.online)}</small></div>
          <div class="kpi"><span>المبيعات</span><b>${money(t.revenue)}</b><small>${int(t.count)} فاتورة وطلب · مع حصته من رسوم التوصيل</small></div>
          <div class="kpi"><span>التكلفة</span><b>${money(t.cost)}</b><small>د.ك · مع حصته من أجرة التوصيل</small></div>
          <div class="kpi ${t.profit < 0 ? 'bad' : 'good'}"><span>الربح</span><b>${money(t.profit)}</b><small>هامش ${pct(t.margin)}</small></div>
        </div>
        <div class="sec-t" style="margin-top:14px">كل المبيعات</div>
        ${d.sales.length ? `<div class="list">${d.sales.map(x => `<button class="li" ${x.src === 'pos' ? `data-go="sale/${x.id}"` : `data-order="${x.id}"`}>
          <span class="tx"><b dir="ltr" style="text-align:start">${esc(x.number || '#' + x.id)}</b><small><span class="badge ${x.src === 'pos' ? 'b' : 'g'}">${x.src === 'pos' ? 'المحل' : 'أونلاين'}</span>
          <span>${dt(x.at)}</span>${x.customer ? `<span>${esc(x.customer)}</span>` : ''}${x.variant ? `<span>${esc(x.variant)}</span>` : ''}<span>× ${int(x.qty)}</span>${x.returned ? `<span class="badge y">مرتجع ${int(x.returned)}</span>` : ''}</small></span>
          <span class="end"><b>${money(x.revenue)}</b><small class="${x.profit < 0 ? 'neg' : 'pos-plus'}">ربح ${money(x.profit)}${x.margin != null ? ' · ' + pct(x.margin) : ''}</small></span></button>`).join('')}</div>`
          : emptyState('لا توجد مبيعات لهذا المنتج في هذه الفترة. جرّب فترة أطول من الأعلى.')}`;
      $('[data-prod]', body)?.addEventListener('click', () => P.openProduct(pr.id));
      $$('[data-order]', body).forEach(b => b.onclick = () => window.open('/dashboard#orders/' + b.dataset.order, '_blank'));
    }
    await load();
  }

  // ===== حركة المخزون (نفس جدول صفحة حركة المخزون) =====
  async function Moves(body, alive) {
    body.innerHTML = '';
    await P.moveTable(body, alive, () => S.range);
  }

  // ===== صفحة «تقارير الشركة» =====
  const TABS = [
    ['capital', 'رأس المال', Capital, false],
    ['profit', 'الأرباح', Profit, true],
    ['products', 'حسب المنتج', Products, true],
    ['invoices', 'حسب الفاتورة', Invoices, true],
    ['due', 'المستحقات', Dues, false],
    ['moves', 'حركة المخزون', Moves, true],
  ];
  async function Reports(v, id, _, alive) {
    setTitle('تقارير الشركة');
    const tab = TABS.find(t => t[0] === id) || TABS.find(t => t[0] === S.repTab) || TABS[0];
    S.repTab = tab[0];
    v.innerHTML = `<div class="chips rep-tabs">${TABS.map(([k, l]) => `<button class="chip ${k === tab[0] ? 'on' : ''}" data-rt="${k}">${l}</button>`).join('')}</div><div data-rd></div><div data-rb>${skeleton(4)}</div>`;
    $$('[data-rt]', v).forEach(c => c.onclick = () => go('reports/' + c.dataset.rt));
    const body = $('[data-rb]', v);
    const load = () => { body.innerHTML = skeleton(4); return tab[2](body, alive).catch(fail); };
    if (tab[3]) $('[data-rd]', v).appendChild(dateBar(load));
    await load();
  }

  P.view('reports', Reports);
  P.view('product-sales', ProductSales, { detail: true, top: 'reports' });
  P.nav([{ id: 'reports', label: 'تقارير الشركة', ic, can: 'see_cost' }], 'settings');   // آخر عنصر في القائمة
})();
