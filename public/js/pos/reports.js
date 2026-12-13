// نقطة البيع — «تقارير الشركة»: كل التقارير في مكان واحد
// نظرة عامة (رأس المال، المخزون، المبيعات، الأرباح)، اليوم، الأرباح، المنتجات، الفواتير، رأس المال والميزانية، الرقابة
// الواجهات: systempos/reports/{today,profit,breakdown,invoices,capital,control} — للمالك والمدير
(function () {
  'use strict';
  // الربح الإجمالي بعد التوصيل = ربح المنتجات + (رسوم التوصيل − أجرة المندوب) — نفس الرقم في كل الصفحات
  const opOf = x => x.gross_profit + (x.delivery?.net || 0);
  const P = window.POS;
  const { $, $$, esc, money, int, dt, dOnly, I, Api, qs, S, toast, fail, sheet, busy, fl, emptyState, skeleton, go, setTitle } = P;
  const X = P.X, pct = P.pct, dot = P.dot, trend = P.trend, bars = P.bars, rangeBar = P.rangeBar, exportBtns = P.exportBtns, bindExport = P.bindExport, methodName = P.methodName;
  const ic = P.icon('<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>');

  // ===== نظرة عامة: رأس المال والأرباح والمصاريف بلغة بسيطة =====
  const fils = (part, whole) => whole > 0 ? Math.round(part / whole * 1000) : 0;
  async function Overview(v, alive) {
    v.innerHTML = '';
    v.appendChild(rangeBar(() => load().catch(fail)));
    v.insertAdjacentHTML('beforeend', `<div data-body>${skeleton(5)}</div>`);
    const body = $('[data-body]', v);
    async function load() {
      body.innerHTML = skeleton(5);
      const rp = { from: S.range[0], to: S.range[1] };
      const [c, p, top] = await Promise.all([Api.get('reports/capital'), Api.get('reports/profit?' + qs(rp)), Api.get('reports/breakdown?' + qs({ ...rp, by: 'product' }))]);
      if (!alive()) return;
      const inv = c.inventory, a = c.assets, l = c.liabilities;
      const net = c.equity.net_worth;
      const capital = c.equity.capital ?? inv.cost_value;   // رأس المال = البضاعة بالتكلفة بدون الربح
      // تركيبة ما تملكه (للشريط الملوّن)
      const parts = [['cash', 'الفلوس', a.cash], ['stock', 'البضاعة (بالتكلفة)', a.inventory], ['recv', 'ديون لك على العملاء', a.receivables]];
      const ptot = parts.reduce((x, y) => x + Math.max(0, y[2]), 0) || 1;
      const other = p.fees;
      const dl = p.delivery || { count: 0, charged: 0, cost: 0, net: 0 }, op = p.gross_profit + (dl.net || 0);   // التوصيل: الرسوم − أجرة المندوب
      const rev = Math.max(p.revenue, 0.001);
      const w = x => Math.min(100, Math.max(0, Math.abs(x) / rev * 100)).toFixed(1);
      const step = (sign, label, val, cls, hint) => `<div class="rp-step ${cls}"><span class="rp-sign">${sign}</span><span class="rp-lbl">${label}${hint ? `<small>${hint}</small>` : ''}</span>
        <span class="rp-bar"><i style="width:${w(val)}%"></i></span><b>${money(val)}</b></div>`;
      const cats = p.expenses_by_category || [];
      const cmax = Math.max(...cats.map(x => x.amount), 0.001);
      body.innerHTML = `
        <div class="rp-kpis">
          <button class="rp-k cap" data-t="capital"><span>رأس المال الآن</span><b>${money(capital)}</b><small>د.ك · البضاعة بسعر التكلفة (بدون الربح)</small></button>
          <button class="rp-k ${p.net_profit < 0 ? 'loss' : 'gain'}" data-t="profit"><span>صافي الربح</span><b>${money(p.net_profit)}</b><small>للفترة المختارة</small></button>
          <button class="rp-k" data-t="invoices"><span>المبيعات</span><b>${money(p.revenue)}</b><small>${int(p.orders)} فاتورة وطلب</small></button>
          <div class="rp-kcol">
            <button class="rp-k exp sm" data-t="profit"><span>المصاريف</span><b>${money(p.expenses)}</b><small>للفترة المختارة</small></button>
            <button class="rp-k due sm" data-due><span>المستحق غير مدفوع</span><b>${money(a.receivables)}</b><small>على العملاء ← عرض</small></button>
          </div>
        </div>
        ${inv.missing_cost ? `<div class="banner warn" style="margin:12px 0 0">⚠️ ${int(inv.missing_cost)} منتج بدون سعر تكلفة — أضف التكلفة من صفحة المنتجات (أيقونة القلم) حتى تكون الأرباح ورأس المال دقيقة.</div>` : ''}

        <div class="card rp-card">
          <h3>💼 رأس مالك الآن <small class="muted">قيمة البضاعة الموجودة بسعر التكلفة — بدون الربح</small></h3>
          <div class="rp-cap">
            <div class="rp-res"><span>رأس المال</span><b>${money(capital)}</b><small>د.ك · ${int(inv.units)} قطعة (${int(inv.items)} صنف)</small></div>
            <div class="rp-side have">
              <div><span>البضاعة بسعر التكلفة</span><b>${money(inv.cost_value)}</b></div>
              <div><span>لو بعتها كلها بسعر البيع</span><b>${money(inv.retail_value)}</b></div>
              <div><span>الربح المتوقع <small class="muted">(غير محسوب في رأس المال)</small></span><b class="pos">${money(inv.expected_profit)}</b></div>
            </div>
          </div>
        </div>

        <div class="card rp-card">
          <h3>🏪 صافي قيمة المحل <small class="muted">الفلوس + البضاعة + الديون − اللي عليك (يشمل الأرباح المحصّلة)</small></h3>
          <div class="rp-eq">
            <div class="rp-side have"><h4>عندك</h4>
              ${parts.map(([k, n, val]) => `<div><span><i class="dot ${k}"></i>${n}</span><b class="${val < 0 ? 'neg' : ''}">${money(val)}</b></div>`).join('')}
              ${a.cash < 0 ? '<p class="rp-hint">الفلوس بالسالب: المصروف والمدفوع للموردين أكثر من المسجّل في الحسابات.</p>' : ''}
              <div class="sum"><span>المجموع</span><b>${money(a.total)}</b></div></div>
            <div class="rp-op">−</div>
            <div class="rp-side owe"><h4>عليك</h4>
              <div><span>ديون للموردين</span><b>${money(l.suppliers)}</b></div>
              <div><span>مصاريف لم تُدفع بعد</span><b>${money(l.expenses_due)}</b></div>
              <div class="sum"><span>المجموع</span><b>${money(l.total)}</b></div></div>
            <div class="rp-op">=</div>
            <div class="rp-res ${net < 0 ? 'neg' : ''}"><span>صافي قيمة المحل</span><b>${money(net)}</b><small>د.ك</small></div>
          </div>
          <div class="rp-stack">${parts.map(([k, n, val]) => val > 0 ? `<i class="${k}" style="width:${(val / ptot * 100).toFixed(1)}%" title="${n}: ${money(val)}"></i>` : '').join('')}</div>
        </div>

        <div class="card rp-card">
          <h3>📈 كيف طلع الربح؟ <small class="muted">للفترة المختارة</small></h3>
          <div class="rp-wf">
            ${step('', 'المبيعات', p.revenue, 'rev', `المحل ${money(p.pos.revenue)} · أونلاين ${money(p.online.revenue)}${dl.charged ? ` · توصيل ${money(dl.charged)}` : ''}`)}
            ${step('−', 'تكلفة البضاعة المباعة', p.cogs, 'minus', 'كم دفعت أنت على البضاعة اللي انباعت')}
            ${dl.count ? step('−', 'أجرة المندوب والشحن', dl.cost, 'minus', `${int(dl.count)} طلب · صافي التوصيل ${dl.net < 0 ? '−' : ''}${money(Math.abs(dl.net))}`) : ''}
            ${step('=', 'الربح الإجمالي', op, 'mid', dl.count ? `بعد التوصيل · هامش ${pct(p.revenue > 0 ? op / p.revenue * 100 : null)}` : `هامش ${pct(p.margin)}`)}
            ${step('−', 'المصاريف', p.expenses, 'minus', 'إيجار، رواتب، كهرباء…')}
            ${other > 0.0005 ? step('−', 'عمولات الدفع', other, 'minus', 'كي نت والبطاقات') : ''}
            ${step('=', 'صافي الربح', p.net_profit, p.net_profit < 0 ? 'loss' : 'net', `هامش ${pct(p.net_margin)}`)}
          </div>
          <p class="rp-note">${p.revenue > 0 ? (p.net_profit >= 0 ? `💡 من كل <b>1 دينار</b> مبيعات يبقى لك <b class="pos">${int(fils(p.net_profit, p.revenue))} فلس</b> صافي.` : `💡 المصاريف أكبر من الربح في هذه الفترة — خسارة <b class="neg">${money(-p.net_profit)}</b> د.ك.`) : 'لا توجد مبيعات في هذه الفترة.'}</p>
        </div>

        <div class="grid g3 rp-row">
          <div class="card"><h3>🧾 المصاريف حسب النوع</h3>${cats.length ? `<div class="rp-cats">${cats.map(x => `<div><span>${esc(x.name)}</span><span class="rp-bar"><i style="width:${(x.amount / cmax * 100).toFixed(1)}%"></i></span><b>${money(x.amount)}</b></div>`).join('')}</div>` : '<p class="muted small">لا توجد مصاريف في هذه الفترة.</p>'}
            <button class="btn o sm" style="margin-top:10px" data-go="expenses">إدارة المصاريف</button></div>
          <div class="card"><h3>${I.chart} المبيعات اليومية</h3>${p.days && p.days.length > 1 ? bars(p.days.map(d => d.revenue ?? d.profit), p.days.map(d => d.date.slice(8))) : '<p class="muted small">اختر فترة أطول من يوم لعرض الرسم.</p>'}</div>
          ${topCard(top.rows)}
        </div>`;
      $$('[data-t]', body).forEach(b => b.onclick = () => go('reports/' + b.dataset.t));
      $('[data-due]', body).onclick = () => go('customers/due');
      $$('[data-ps]', body).forEach(b => b.onclick = () => go('product-sales/' + b.dataset.ps));
    }
    await load();
  }

  // ===== «الأكثر ربحاً»: بطاقة بالصور والترتيب، الضغط يفتح كل مبيعات المنتج =====
  const thumb = r => r.image ? `<img src="/${esc(r.image)}" alt="" loading="lazy">` : `<span>${esc((r.name || '؟').trim().charAt(0))}</span>`;
  function topCard(rows) {
    const list = rows.filter(r => r.id).slice().sort((x, y) => (y.profit ?? 0) - (x.profit ?? 0)).slice(0, 6);
    const max = Math.max(...list.map(r => Math.max(0, r.profit || 0)), 0.001);
    return `<div class="card rp-top"><h3>🏆 الأكثر ربحاً <small class="muted">اضغط المنتج لعرض مبيعاته</small></h3>${list.length ? `<div class="rp-tl">${list.map((r, i) => `
      <button class="rp-ti" data-ps="${r.id}"><span class="rp-rank r${i + 1}">${i + 1}</span><span class="rp-th">${thumb(r)}</span>
        <span class="rp-tx"><b>${esc(r.name)}</b><small>${int(r.qty)} قطعة · مبيعات ${money(r.revenue)}${r.margin != null ? ` · هامش ${pct(r.margin)}` : ''}</small>
          <span class="rp-tb"><i style="width:${(Math.max(0, r.profit || 0) / max * 100).toFixed(1)}%"></i></span></span>
        <span class="rp-tp ${(r.profit ?? 0) < 0 ? 'neg' : ''}"><b>${money(r.profit)}</b><small>ربح</small></span></button>`).join('')}</div>
      <button class="btn o sm" style="margin-top:10px" data-t="products">كل المنتجات</button>` : '<p class="muted small">لا توجد مبيعات في هذه الفترة.</p>'}</div>`;
  }

  // ===== مبيعات منتج واحد (المحل + الأونلاين) =====
  async function ProductSales(v, id, _, alive) {
    setTitle('مبيعات المنتج');
    v.innerHTML = '';
    v.appendChild(rangeBar(() => load().catch(fail)));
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

  // ===== شاشة «اليوم» للمالك (181، 143) =====
  async function Today(v, alive) {
    v.innerHTML = `<div class="grid">${'<div class="kpi skel" style="height:86px"></div>'.repeat(4)}</div>`;
    const load = async () => {
      const d = await Api.get('reports/today');
      if (!alive()) return false;
      const t = d.today, y = d.yesterday;
      const hours = d.hours.map((x, h) => [x, h]).filter(([, h]) => h >= 8 || d.hours[h] > 0);
      v.innerHTML = `
        <div class="grid">
          <div class="kpi"><span>مبيعات اليوم</span><b>${money(t.revenue)}</b>${trend(t.revenue, y.revenue) || '<small>د.ك</small>'}</div>
          <div class="kpi good"><span>الربح الإجمالي</span><b>${money(opOf(t))}</b><small>${t.delivery?.count ? `بعد التوصيل ${money(t.delivery.net)} · ` : ''}هامش ${pct(t.revenue > 0 ? opOf(t) / t.revenue * 100 : null)}</small></div>
          <div class="kpi ${t.net_profit < 0 ? 'bad' : 'good'}"><span>صافي الربح</span><b>${money(t.net_profit)}</b>${trend(t.net_profit, y.net_profit) || '<small>بعد المصاريف</small>'}</div>
          <div class="kpi"><span>الفواتير والطلبات</span><b>${int(t.orders)}</b><small>المحل ${int(t.pos.count)} · أونلاين ${int(t.online.count)}</small></div>
        </div>
        ${t.missing_cost ? `<div class="banner warn" style="margin:10px 0 0">${int(t.missing_cost)} صنف مباع بدون تكلفة — الربح غير دقيق.</div>` : ''}
        <div class="card" style="margin-top:12px"><h3>${I.chart} المبيعات حسب الساعة</h3>${bars(hours.map(h => h[0]), hours.map(h => String(h[1])))}</div>
        <div class="grid g3" style="margin-top:12px">
          <div class="card"><h3>${I.cash} طرق الدفع (المحل)</h3>${d.methods.length ? `<div class="tot">${d.methods.map(m => `<div><span>${methodName(m.method)}</span><b>${money(m.amount)}</b></div>`).join('')}</div>` : '<p class="muted small">لا توجد مبيعات بعد.</p>'}
</div>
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
`;
      $$('[data-order]', v).forEach(b => b.onclick = () => window.open('/dashboard#orders/' + b.dataset.order, '_blank'));
      return true;
    };
    await load();
    const timer = setInterval(() => { if (!alive() || document.hidden) { if (!alive()) clearInterval(timer); return; } load().catch(() => {}); }, 60000);
  }

  // ===== الأرباح من تاريخ لتاريخ (111، 113، 114، 115) =====
  // tabs: التبويبات الداخلية لهذا القسم (الأرباح = الملخص، المنتجات = منتج/قسم/علامة/مصدر، الفواتير)
  async function Profits(v, alive, tabs) {
    let tab = tabs.some(t => t[0] === S.profitTab) ? S.profitTab : tabs[0][0];
    v.innerHTML = '';
    v.appendChild(rangeBar(() => load().catch(fail)));
    v.insertAdjacentHTML('beforeend', `${tabs.length > 1 ? `<div class="chips tabs2">${tabs.map(([k, l]) => `<button class="chip ${k === tab ? 'on' : ''}" data-t="${k}">${l}</button>`).join('')}</div>` : ''}<div data-body>${skeleton(4)}</div>`);
    const body = $('[data-body]', v);
    $$('[data-t]', v).forEach(c => c.onclick = () => { $$('[data-t]', v).forEach(x => x.classList.toggle('on', x === c)); tab = S.profitTab = c.dataset.t; load().catch(fail); });
    const rp = () => ({ from: S.range[0], to: S.range[1] });
    async function load(page = 1) {
      body.innerHTML = skeleton(4);
      if (tab === 'sum') {
        const p = await Api.get('reports/profit?' + qs(rp()));
        if (!alive()) return;
        const line = (l, val, cls = '', sub = '') => `<div class="${cls}"><span>${l}${sub ? ` <small class="muted">${sub}</small>` : ''}</span><b dir="ltr">${money(val)}</b></div>`;
        const dl = p.delivery || { count: 0, charged: 0, cost: 0, net: 0 };
        body.innerHTML = `
          <div class="grid">
            <div class="kpi"><span>المبيعات</span><b>${money(p.revenue)}</b><small>${int(p.orders)} فاتورة/طلب · متوسط ${money(p.average)}</small></div>
            <div class="kpi good"><span>الربح الإجمالي</span><b>${money(opOf(p))}</b><small>${p.delivery?.count ? `بعد التوصيل ${money(p.delivery.net)} · ` : ''}هامش ${pct(p.revenue > 0 ? opOf(p) / p.revenue * 100 : null)}</small></div>
            <div class="kpi"><span>المصاريف</span><b>${money(p.expenses)}</b><small>+ عمولات الدفع ${money(p.fees)}</small></div>
            <div class="kpi ${p.net_profit < 0 ? 'bad' : 'good'}"><span>صافي الربح</span><b>${money(p.net_profit)}</b><small>هامش ${pct(p.net_margin)}</small></div>
          </div>
          ${p.missing_cost ? `<div class="banner warn" style="margin:10px 0 0">${int(p.missing_cost)} صنف مباع بدون تكلفة — أكمل التكلفة من المنتجات ليصبح الربح دقيقاً.</div>` : ''}
          ${p.days && p.days.length > 1 ? `<div class="card" style="margin-top:12px"><h3>${I.chart} الربح اليومي</h3>${bars(p.days.map(d => d.profit), p.days.map(d => d.date.slice(8)))}</div>` : ''}
          <div class="card" style="margin-top:12px"><h3>${X.receipt} قائمة الدخل ${exportBtns()}</h3><div class="tot">
            ${line('مبيعات المحل', p.pos.revenue, '', int(p.pos.count) + ' فاتورة')}
            ${line('مبيعات الموقع والتطبيق', p.online.revenue, '', int(p.online.count) + ' طلب')}
            ${dl.count ? line('رسوم التوصيل من العملاء', dl.charged, '', int(dl.count) + ' طلب') : ''}
            ${line('إجمالي المبيعات', p.revenue, 'big')}
            ${line('تكلفة البضاعة المباعة', -p.cogs)}
            ${line(dl.count ? 'ربح المنتجات (قبل التوصيل)' : 'الربح الإجمالي', p.gross_profit, dl.count ? '' : 'big')}
            ${dl.count ? line('🛵 أجرة المندوب وشركات الشحن', -dl.cost, '', 'لا تظهر للعملاء') + line('صافي التوصيل', dl.net, dl.net < 0 ? 'neg' : '') + line('الربح الإجمالي', opOf(p), 'big') : ''}
            ${line('عمولات كي نت والبطاقات', -p.fees)}
            ${p.expenses_by_category.map(c => line('مصروف: ' + esc(c.name), -c.amount)).join('')}
            ${line('صافي الربح', p.net_profit, 'big ' + (p.net_profit < 0 ? 'neg' : 'pos-plus'))}
          </div></div>
          <div class="grid g3" style="margin-top:12px">
            ${dl.count ? `<div class="card"><h3>🛵 التوصيل</h3><div class="tot">${line('رسوم من العملاء', dl.charged)}${line('أجرة المندوب/الشحن', -dl.cost)}${line('الصافي', dl.net, 'big ' + (dl.net < 0 ? 'neg' : 'pos-plus'))}</div><p class="muted small">${int(dl.count)} طلب · الطلبات القديمة بدون أجرة لا تدخل هنا</p></div>` : ''}
            <div class="card"><h3>المحل</h3><div class="tot">${line('المبيعات', p.pos.revenue)}${line('التكلفة', p.pos.cost)}${line('الربح', p.pos.profit)}${line('الخصومات', p.pos.discount)}</div></div>
            <div class="card"><h3>أونلاين</h3><div class="tot">${line('المبيعات', p.online.revenue)}${line('التكلفة', p.online.cost)}${line('الربح', p.online.profit)}${line('الخصومات', p.online.discount)}</div></div>
            <div class="card"><h3>المصاريف حسب التصنيف</h3>${p.expenses_by_category.length ? `<div class="tot">${p.expenses_by_category.map(c => line(esc(c.name), c.amount)).join('')}</div>` : '<p class="muted small">لا توجد مصاريف.</p>'}</div>
          </div>`;
        bindExport(body, 'reports/profit', rp);
      } else if (tab === 'invoices') {
        const src = S.invSrc || 'all';
        const d = await Api.get('reports/invoices?' + qs({ ...rp(), source: src, page }));
        if (!alive()) return;
        const html = d.invoices.map(x => `<button class="li" ${x.src === 'pos' ? `data-go="sale/${x.id}"` : `data-order="${x.id}"`}>
          <span class="tx"><b>${dot(x.color)} ${esc(x.number || '#' + x.id)}</b><small><span>${x.src === 'pos' ? 'المحل' : 'أونلاين'}</span>${x.customer ? `<span>${esc(x.customer)}</span>` : ''}<span>${dt(x.at)}</span>
          <span>تكلفة ${money(x.cost)}</span></small></span>
          <span class="end"><b>${money(x.revenue)}</b><small class="${x.profit < 0 ? 'neg' : 'pos-plus'}">ربح ${money(x.profit)} · ${pct(x.margin)}</small></span></button>`).join('');
        if (page === 1) {
          body.innerHTML = `<div class="row" style="margin-bottom:8px"><div class="chips" style="flex:1;padding:0">${[['all', 'الكل'], ['pos', 'المحل'], ['online', 'أونلاين']].map(([k, l]) => `<button class="chip ${k === src ? 'on' : ''}" data-src="${k}">${l}</button>`).join('')}</div>${exportBtns()}</div>
            <div class="muted small" style="margin:0 4px 8px">${int(d.total)} فاتورة/طلب</div>
            ${d.invoices.length ? `<div class="list">${html}</div>` : emptyState('لا توجد فواتير في هذه الفترة.')}`;
          $$('[data-src]', body).forEach(c => c.onclick = () => { S.invSrc = c.dataset.src; load().catch(fail); });
          bindExport(body, 'reports/invoices', () => ({ ...rp(), source: src }));
        } else $('.list', body).insertAdjacentHTML('beforeend', html);
        $('.more', body)?.remove();
        if (d.page < d.pages) { body.insertAdjacentHTML('beforeend', '<button class="btn o more">تحميل المزيد</button>'); $('.more', body).onclick = e => busy(e.target, () => load(page + 1)); }
        $$('[data-order]', body).forEach(b => b.onclick = () => window.open('/dashboard#orders/' + b.dataset.order, '_blank'));
      } else {
        const d = await Api.get('reports/breakdown?' + qs({ ...rp(), by: tab }));
        if (!alive()) return;
        const mc = d.margin_colors;
        body.innerHTML = `<div class="row" style="margin-bottom:8px"><span class="muted small" style="flex:1">${dot('red')} أقل من ${mc.low}% ${dot('yellow')} أقل من ${mc.mid}% ${dot('green')} ${mc.mid}% فأكثر</span>${exportBtns()}</div>
          ${d.rows.length ? `<div class="list">${d.rows.map(r => `<${tab === 'product' && r.id ? `button class="li" data-go="product-sales/${r.id}"` : 'div class="li"'}>
            <span class="tx"><b>${dot(r.color)} ${esc(r.name)}</b><small><span>${int(r.qty)} قطعة</span><span>تكلفة ${money(r.cost)}</span><span>${r.share}% من المبيعات</span>${r.no_cost ? '<span class="badge y">بدون تكلفة</span>' : ''}</small>
            <span class="meter"><i style="width:${Math.min(100, Math.max(0, r.margin || 0))}%" class="${r.color}"></i></span></span>
            <span class="end"><b>${money(r.revenue)}</b><small class="${r.profit < 0 ? 'neg' : 'pos-plus'}">ربح ${money(r.profit)} · ${pct(r.margin)}</small></span></${tab === 'product' && r.id ? 'button' : 'div'}>`).join('')}</div>` : emptyState('لا توجد مبيعات في هذه الفترة.')}`;
        bindExport(body, 'reports/breakdown', () => ({ ...rp(), by: tab }));
      }
    }
    await load();
  }
  // ===== رأس المال والميزانية (112، 177) =====
  async function Finance(v, alive) {
    v.innerHTML = skeleton(4);
    const d = await Api.get('reports/capital');
    if (!alive()) return;
    const line = (l, val, cls = '') => `<div class="${cls}"><span>${l}</span><b dir="ltr">${money(val)}</b></div>`;
    v.innerHTML = `<div class="grid">
        <div class="kpi good"><span>رأس المال (البضاعة بالتكلفة)</span><b>${money(d.equity.capital ?? d.inventory.cost_value)}</b><small>${int(d.inventory.units)} قطعة · بدون الربح</small></div>
        <div class="kpi"><span>الفلوس في الحسابات</span><b>${money(d.assets.cash)}</b><small>د.ك</small></div>
        <div class="kpi"><span>صافي قيمة المحل</span><b>${money(d.equity.net_worth)}</b><small>الأصول − الالتزامات</small></div>
        <div class="kpi ${d.liabilities.total > 0 ? 'warn' : ''}"><span>الالتزامات</span><b>${money(d.liabilities.total)}</b><small>موردين + مصاريف مستحقة</small></div>
      </div>
      ${d.inventory.missing_cost ? `<div class="banner warn" style="margin:10px 0 0">${int(d.inventory.missing_cost)} منتج بدون تكلفة — قيمة المخزون أقل من الحقيقة.</div>` : ''}
      <div class="grid g3" style="margin-top:12px">
        <div class="card"><h3>الأصول</h3><div class="tot">${d.assets.accounts.map(a => line(esc(a.name), a.balance)).join('')}${line('المخزون (بالتكلفة)', d.assets.inventory)}${line('ديون على العملاء (آجل)', d.assets.receivables)}${line('إجمالي الأصول', d.assets.total, 'big')}</div></div>
        <div class="card"><h3>الالتزامات</h3><div class="tot">${line('ديون الموردين', d.liabilities.suppliers)}${line('مصاريف مستحقة', d.liabilities.expenses_due)}${line('إجمالي الالتزامات', d.liabilities.total, 'big')}</div></div>
        <div class="card"><h3>صافي قيمة المحل</h3><div class="tot">${line('إجمالي الأصول', d.assets.total)}${line('إجمالي الالتزامات', -d.liabilities.total)}${line('صافي قيمة المحل', d.equity.net_worth, 'big pos-plus')}</div></div>
      </div>
      <div class="row" style="margin-top:12px">${exportBtns()}<button class="btn o sm" data-go="reports/profit">${I.chart} قائمة الدخل (الأرباح)</button></div>
      <p class="muted small" style="margin-top:10px">رأس المال = البضاعة الموجودة بسعر التكلفة (متوسط التكلفة) بدون الربح. صافي قيمة المحل = الفلوس + المخزون + ديون العملاء − (ديون الموردين + المصاريف المستحقة).</p>`;
    bindExport(v, 'reports/capital', () => ({}));
  }

  const CTABS = [['cashiers', 'الكاشيرية'], ['voids', 'الملغاة والمعدّلة'], ['discounts', 'أقل من السعر'], ['below', 'أقل من التكلفة']];
  const cpct = v => (Math.round((v || 0) * 10) / 10) + '%';

  async function Control(v, alive) {
    let tab = S.ctlTab || 'cashiers';
    v.innerHTML = '';
    v.appendChild(P.rangeBar(() => load().catch(fail)));
    v.insertAdjacentHTML('beforeend', `<div class="chips tabs2">${CTABS.map(([k, l]) => `<button class="chip ${k === tab ? 'on' : ''}" data-t="${k}">${l}</button>`).join('')}</div><div data-body>${skeleton(4)}</div>`);
    const body = $('[data-body]', v);
    let data = null;
    $$('[data-t]', v).forEach(c => c.onclick = () => { $$('[data-t]', v).forEach(x => x.classList.toggle('on', x === c)); tab = S.ctlTab = c.dataset.t; render(); });
    const rp = () => ({ from: S.range[0], to: S.range[1] });

    async function load() {
      body.innerHTML = skeleton(4);
      data = await Api.get('reports/control?' + qs(rp()));
      if (alive()) render();
    }

    function render() {
      if (!data) return;
      const t = data.totals;
      const kpis = `<div class="grid">
        <button class="kpi" data-k="cashiers"><span>الكاشيرية</span><b>${int(data.cashiers.length)}</b><small>${money(data.cashiers.reduce((a, c) => a + c.total, 0))} د.ك</small></button>
        <button class="kpi ${t.voids ? 'bad' : ''}" data-k="voids"><span>فواتير ملغاة</span><b>${int(t.voids)}</b><small>${money(t.voids_total)} د.ك · مرتجع ${money(t.refunded)}</small></button>
        <button class="kpi" data-k="discounts"><span>بيع بأقل من السعر</span><b>${int(t.discounts)}</b><small>خصومات ${money(t.off)} د.ك</small></button>
        <button class="kpi ${t.below ? 'bad' : ''}" data-k="below"><span>أقل من التكلفة</span><b>${int(t.below)}</b><small>خسارة ${money(t.below_loss)} د.ك</small></button></div>`;
      let html = '';
      if (tab === 'cashiers') {
        html = data.cashiers.length ? `<div class="tbl-wrap"><table class="tbl"><thead><tr><th>الكاشير</th><th>الفواتير</th><th>المبيعات</th><th>المتوسط</th><th>الخصومات</th><th>المرتجع</th><th>الملغاة</th>${S.can.see_cost ? '<th>الربح</th>' : ''}</tr></thead><tbody>
          ${data.cashiers.map(c => `<tr><th>${esc(c.name)}</th><td>${int(c.count)}</td><td dir="ltr">${money(c.total)}</td><td dir="ltr">${money(c.average)}</td>
            <td dir="ltr">${money(c.off_total)}${c.discounted ? ` <small class="muted">(${int(c.discounted)})</small>` : ''}</td><td dir="ltr">${money(c.refunded)}</td>
            <td class="${c.voids ? 'neg' : ''}">${int(c.voids)}${c.voids ? ` <small dir="ltr">${money(c.voids_total)}</small>` : ''}</td>${S.can.see_cost ? `<td dir="ltr" class="${c.profit < 0 ? 'neg' : 'pos-plus'}">${money(c.profit)}</td>` : ''}</tr>`).join('')}
          </tbody></table></div>` : emptyState('لا توجد مبيعات في هذه الفترة.');
      } else if (tab === 'voids') {
        html = `<div class="sec-t">الفواتير الملغاة</div>` + (data.voids.length ? `<div class="list">${data.voids.map(x => `<button class="li" data-go="sale/${x.id}"><span class="tx"><b dir="ltr" style="text-align:start">${esc(x.number || '#' + x.id)}</b>
            <small><span>${esc(x.cashier)}</span>${x.voided_by ? `<span>ألغاها ${esc(x.voided_by)}</span>` : ''}<span>${dt(x.voided_at)}</span>${x.void_reason ? `<span>السبب: ${esc(x.void_reason)}</span>` : ''}</small></span>
            <span class="end"><b class="neg">${money(x.total)}</b></span></button>`).join('')}</div>` : emptyState('لا توجد فواتير ملغاة.'))
          + `<div class="sec-t" style="margin-top:14px">مرتجعات</div>` + (data.refunds.length ? `<div class="list">${data.refunds.map(x => `<button class="li" data-go="sale/${x.id}"><span class="tx"><b dir="ltr" style="text-align:start">${esc(x.number)}</b><small><span>${esc(x.cashier)}</span><span>${dt(x.completed_at)}</span></small></span>
            <span class="end"><b>${money(x.refunded)}</b><small>من ${money(x.total)}</small></span></button>`).join('')}</div>` : emptyState('لا توجد مرتجعات.'))
          + `<div class="sec-t" style="margin-top:14px">تعديلات أخرى</div>` + (data.activity.length ? `<div class="list">${data.activity.map(a => `<div class="li"><span class="tx"><b>${esc(a.label)}</b><small><span>${esc(a.cashier)}</span><span>${dt(a.at)}</span>${a.details.number ? `<span dir="ltr">${esc(a.details.number)}</span>` : ''}${a.details.total != null ? `<span>${money(a.details.total)}</span>` : ''}</small></span></div>`).join('')}</div>` : emptyState('لا توجد تعديلات.'));
      } else {
        const rows = tab === 'below' ? data.below : data.discounts;
        html = rows.length ? `<div class="list">${rows.map(x => `<button class="li" data-go="sale/${x.id}"><span class="tx"><b dir="ltr" style="text-align:start">${esc(x.number)}</b>
            <small><span>${esc(x.cashier)}</span><span>${dt(x.at)}</span>${x.reason ? `<span>السبب: ${esc(x.reason)}</span>` : ''}${tab === 'below' ? `<span>${x.items.map(i => esc(i.name) + ` (${money(i.price)} &lt; ${money(i.cost)})`).join('، ')}</span>` : ''}</small></span>
            <span class="end">${tab === 'below' ? `<b class="neg">−${money(x.loss)}</b><small>خسارة</small>` : `<b>${money(x.off)}</b><small>${cpct(x.pct)} من ${money(x.list_total)}</small>`}</span></button>`).join('')}</div>`
          : emptyState(tab === 'below' ? 'لا يوجد بيع بأقل من التكلفة 👍' : 'لا توجد خصومات في هذه الفترة.');
      }
      body.innerHTML = kpis + `<div class="row" style="margin:12px 0 8px;justify-content:flex-end">${P.exportBtns()}</div>` + html;
      $$('[data-k]', body).forEach(b => b.onclick = () => $(`[data-t="${b.dataset.k}"]`, v).click());
      P.bindExport(body, 'reports/control', () => ({ ...rp(), tab }));
    }

    load().catch(fail);
  }

  // ===== صفحة «تقارير الشركة» بتبويبات =====
  const TABS = [
    ['overview', 'نظرة عامة', (v, a) => Overview(v, a)],
    ['today', 'اليوم', (v, a) => Today(v, a)],
    ['profit', 'الأرباح', (v, a) => Profits(v, a, [['sum', 'الملخص']])],
    ['products', 'المنتجات', (v, a) => Profits(v, a, [['product', 'المنتجات'], ['category', 'الأقسام'], ['brand', 'العلامات'], ['source', 'المصدر']])],
    ['invoices', 'الفواتير', (v, a) => Profits(v, a, [['invoices', 'الفواتير']])],
    ['capital', 'رأس المال والميزانية', (v, a) => Finance(v, a)],
    ['control', 'الرقابة', (v, a) => Control(v, a)],
  ];
  async function Reports(v, id, _, alive) {
    setTitle('تقارير الشركة');
    const tab = TABS.find(t => t[0] === id) || TABS.find(t => t[0] === S.repTab) || TABS[0];
    S.repTab = tab[0];
    v.innerHTML = `<div class="chips rep-tabs">${TABS.map(([k, l]) => `<button class="chip ${k === tab[0] ? 'on' : ''}" data-rt="${k}">${l}</button>`).join('')}</div><div data-rb></div>`;
    $$('[data-rt]', v).forEach(c => c.onclick = () => go('reports/' + c.dataset.rt));
    await tab[2]($('[data-rb]', v), alive);
  }

  P.view('reports', Reports);
  P.view('product-sales', ProductSales, { detail: true, top: 'reports' });
  P.nav([{ id: 'reports', label: 'تقارير الشركة', ic, can: 'see_cost' }], 'settings');   // آخر عنصر في القائمة
})();
