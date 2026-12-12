// نقطة البيع داخل لوحة التحكم — المرحلة 6: تقارير الرقابة
// 120 مبيعات كل كاشير، 121 الفواتير الملغاة والمعدّلة، 122 البيع بأقل من السعر/التكلفة. (166 قفل الشهر و106 ميزانية المصاريف في الإعدادات والميزانية)
// الواجهة: systempos/reports/control?from=&to=[&format=csv|pdf&tab=]
(function () {
  'use strict';
  const P = window.POS;
  const { $, $$, esc, money, int, dt, icon, Api, qs, S, fail, emptyState, skeleton, setTitle } = P;
  const ic = icon('<path d="M12 3 4 6v6c0 4.5 3.4 8.3 8 9 4.6-.7 8-4.5 8-9V6z"/><path d="m9 12 2 2 4-4"/>');
  const TABS = [['cashiers', 'الكاشيرية'], ['voids', 'الملغاة والمعدّلة'], ['discounts', 'أقل من السعر'], ['below', 'أقل من التكلفة']];
  const pct = v => (Math.round((v || 0) * 10) / 10) + '%';

  async function Control(v, _, __, alive) {
    setTitle('الرقابة');
    let tab = S.ctlTab || 'cashiers';
    v.innerHTML = '';
    v.appendChild(P.rangeBar(() => load().catch(fail)));
    v.insertAdjacentHTML('beforeend', `<div class="chips tabs2">${TABS.map(([k, l]) => `<button class="chip ${k === tab ? 'on' : ''}" data-t="${k}">${l}</button>`).join('')}</div><div data-body>${skeleton(4)}</div>`);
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
            <span class="end">${tab === 'below' ? `<b class="neg">−${money(x.loss)}</b><small>خسارة</small>` : `<b>${money(x.off)}</b><small>${pct(x.pct)} من ${money(x.list_total)}</small>`}</span></button>`).join('')}</div>`
          : emptyState(tab === 'below' ? 'لا يوجد بيع بأقل من التكلفة 👍' : 'لا توجد خصومات في هذه الفترة.');
      }
      body.innerHTML = kpis + `<div class="row" style="margin:12px 0 8px;justify-content:flex-end">${P.exportBtns()}</div>` + html;
      $$('[data-k]', body).forEach(b => b.onclick = () => $(`[data-t="${b.dataset.k}"]`, v).click());
      P.bindExport(body, 'reports/control', () => ({ ...rp(), tab }));
    }

    load().catch(fail);
  }

  P.view('control', Control);
  P.nav([{ id: 'control', label: 'الرقابة والكاشيرية', ic, can: 'see_cost' }], 'zreport');
})();
