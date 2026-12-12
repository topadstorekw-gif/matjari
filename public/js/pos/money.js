// نقطة البيع — المصاريف والإعدادات + أدوات مشتركة للتقارير (الفترة، التصدير، الرسم). «تقارير الشركة» في reports.js
// الواجهات: systempos/accounts (للاختيار فقط), expenses, expense-categories, settings — للمالك والمدير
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
  P.pct = pct; P.dot = dot; P.trend = trend;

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
      <div class="card"><h3>🔐 الكاشير والأمان</h3>${tgl('pin.required', 'رمز PIN إلزامي', 'كل من يستخدم نقطة البيع يدخل رمزه — الكاشير يرى البيع فقط', c.pin.required)}
        <div class="f2" style="margin-top:12px">${fl('خروج تلقائي بعد (دقائق بدون استخدام)', n('pin.idle_minutes', c.pin.idle_minutes, '1'), '0 = بدون')}<div class="fl"><span>الكاشيرية</span><button type="button" class="btn o" data-go="cashiers">إدارة الكاشيرية</button></div></div></div>
      <div class="card"><h3>⚠️ تنبيه المالك</h3><div class="f2">${fl('خصم أكبر من %', n('alerts.discount_pct', c.alerts.discount_pct, '1'))}</div>
        <div class="f" style="margin-top:12px">${tgl('alerts.void', 'إلغاء فاتورة', '', c.alerts.void)}${tgl('alerts.below_cost', 'بيع بأقل من التكلفة', '', c.alerts.below_cost)}
        ${tgl('alerts.sale_push', 'إشعار لكل بيعة على تطبيق الآيفون', '', c.alerts.sale_push)}${tgl('alerts.whatsapp', 'التنبيهات على واتساب أيضاً', 'لأرقام التاجر', c.alerts.whatsapp)}</div></div>
      <div class="card"><h3>💬 رسائل واتساب</h3>
        ${fl('تذكير الآجل', `<textarea name="wa.debt">${esc(c.wa.debt)}</textarea>`, '{name} {amount} {store}')}
</div>
      ${S.boot.admin.role === 'owner' ? `<div class="card"><h3>🔒 قفل الشهر</h3>${fl('قفل العمليات حتى نهاية شهر', `<input type="month" name="locked_until" value="${c.locked_until ? c.locked_until.slice(0, 7) : ''}">`, 'بعد القفل لا يمكن تعديل أو حذف المصاريف والفواتير والدفعات في الأشهر المقفلة. للمالك فقط.')}</div>` : ''}
      <div class="actbar"><button class="btn" type="submit">حفظ الإعدادات</button></div></form>`;
    const form = $('form', v);
    form.onsubmit = e => {
      e.preventDefault();
      const out = {};
      for (const el of form.elements) {
        if (!el.name) continue;
        let val = el.type === 'checkbox' ? el.checked : el.value.trim();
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
  P.view('expenses', Expenses); P.view('settings', Settings);
  P.nav([{ id: 'expenses', label: 'المصاريف', ic: X.receipt, can: 'see_cost' }], 'labels');
  P.nav([{ id: 'settings', label: 'الإعدادات', ic: X.gear, can: 'see_cost' }]);
  // بطاقة الأرباح المختصرة في الرئيسية
  P.hooks.home.push(async (box) => {
    if (!S.can.see_cost) return;
    try {
      const d = await Api.get('reports/today');
      box.insertAdjacentHTML('afterbegin', `<div class="sec-t">اليوم <a href="#pos/reports/today">التفاصيل</a></div><div class="grid">
        <button class="kpi" data-go="reports/today"><span>مبيعات اليوم</span><b>${money(d.today.revenue)}</b>${trend(d.today.revenue, d.yesterday.revenue) || '<small>د.ك</small>'}</button>
        <button class="kpi good" data-go="reports/profit"><span>ربح اليوم</span><b>${money(d.today.gross_profit)}</b><small>صافي ${money(d.today.net_profit)}</small></button>
        <button class="kpi" data-go="sales"><span>فواتير المحل</span><b>${int(d.today.pos.count)}</b><small>${money(d.today.pos.revenue)} د.ك</small></button>
        <button class="kpi" data-go="reports/invoices"><span>طلبات أونلاين</span><b>${int(d.today.online.count)}</b><small>${money(d.today.online.revenue)} د.ك</small></button></div>`);
    } catch (e) { /* قبل التحديث */ }
  });
})();
