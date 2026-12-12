// نقطة البيع داخل لوحة التحكم — المرحلة 5: اقتراح الطلب (7)، الشحنات القادمة (9)، الأرقام التسلسلية والضمان (20، 21)،
// تاريخ الانتهاء (22)، شبكة المقاسات والألوان (30)
// الواجهات: systempos/reorder, incoming, serials, expiry, products/{id}/grid(+/cells)
(function () {
  'use strict';
  const P = window.POS;
  const { $, $$, esc, money, int, dOnly, today, icon, I, Api, qs, S, toast, fail, sheet, busy, fl, emptyState, skeleton, go, setTitle, debounce } = P;
  const X = {
    bulb: icon('<path d="M9 18h6M10 21h4M12 3a6 6 0 0 0-3.5 10.9c.6.5 1 1.2 1 2.1h5c0-.9.4-1.6 1-2.1A6 6 0 0 0 12 3z"/>'),
    ship: icon('<path d="M3 17h18l-2 4H5zM5 17V9h14v8M9 9V5h6v4"/>'),
    sn: icon('<path d="M4 6h16M4 12h16M4 18h10"/><path d="M18 16l2 2-2 2"/>'),
    clock: icon('<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'),
    grid: icon('<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>'),
  };

  // ===== اقتراح الطلب حسب سرعة البيع =====
  async function Reorder(v, _, __, alive) {
    setTitle('اقتراح الطلب');
    let days = 30, cover = 30, rows = [];
    const pick = new Map();
    v.innerHTML = `<div class="card"><p class="small muted">حسب مبيعات المحل والمتجر: كم قطعة تحتاج لتغطي الأيام القادمة، بعد خصم المتوفر والقادم في أوامر الشراء.</p>
        <div class="f2" style="margin-top:8px">${fl('حسب مبيعات آخر', '<select data-days><option value="14">14 يوم</option><option value="30" selected>30 يوم</option><option value="60">60 يوم</option><option value="90">90 يوم</option></select>')}
        ${fl('تكفي لمدة', '<select data-cover><option value="14">14 يوم</option><option value="30" selected>30 يوم</option><option value="45">45 يوم</option><option value="60">60 يوم</option></select>')}</div></div>
      <div data-list style="margin-top:12px">${skeleton(5)}</div>
      <div class="actbar" data-bar hidden><span data-sum class="small"></span><button class="btn g" data-po>📦 إنشاء أمر شراء</button></div>`;
    const list = $('[data-list]', v);
    function render() {
      list.innerHTML = rows.length ? `<div class="list">${rows.map(r => `<div class="li"><label style="display:flex;align-items:center;gap:10px;flex:1;min-width:0">
          <input type="checkbox" data-c="${r.variant_id}" ${pick.has(r.variant_id) ? 'checked' : ''} style="width:20px;height:20px;flex:none">
          <span class="tx"><b>${esc(r.name)}</b><small><span>المتوفر ${int(r.stock)}</span>${r.incoming ? `<span class="badge b">قادم ${int(r.incoming)}</span>` : ''}${r.reserved ? `<span>محجوز ${int(r.reserved)}</span>` : ''}
            <span>يُباع ${r.per_day} يومياً</span>${r.days_left !== null ? `<span class="badge ${r.days_left <= 7 ? 'r' : 'y'}">يكفي ${int(r.days_left)} يوم</span>` : ''}${r.supplier ? `<span>${esc(r.supplier)}</span>` : ''}</small></span></label>
          <span class="end"><input type="number" min="1" inputmode="numeric" data-q="${r.variant_id}" value="${pick.get(r.variant_id) ?? r.suggest}" style="width:72px;height:38px;border:1px solid var(--line);border-radius:10px;text-align:center;background:var(--card)"><small>اطلب</small></span></div>`).join('')}</div>`
        : emptyState('لا يوجد ما يحتاج طلباً الآن 👍', X.bulb);
      $$('[data-c]', list).forEach(c => c.onchange = () => { const id = +c.dataset.c; if (c.checked) pick.set(id, +$(`[data-q="${id}"]`, list).value || 1); else pick.delete(id); bar(); });
      $$('[data-q]', list).forEach(i => i.oninput = () => { const id = +i.dataset.q; if (pick.has(id)) pick.set(id, +i.value || 1); });
      bar();
    }
    const bar = () => { $('[data-bar]', v).hidden = !pick.size; $('[data-sum]', v).textContent = `${int(pick.size)} منتج محدد`; };
    async function load() {
      list.innerHTML = skeleton(5);
      const d = await Api.get('reorder?' + qs({ days, cover }));
      if (!alive()) return;
      rows = d.items; render();
    }
    $('[data-days]', v).onchange = e => { days = +e.target.value; load().catch(fail); };
    $('[data-cover]', v).onchange = e => { cover = +e.target.value; load().catch(fail); };
    $('[data-po]', v).onclick = e => busy(e.target, async () => {
      const sel = rows.filter(r => pick.has(r.variant_id));
      const sups = [...new Set(sel.map(r => r.supplier_id).filter(Boolean))];
      try {
        const r = await Api.post('purchases', { supplier_id: sups.length === 1 ? sups[0] : null, notes: 'من اقتراح الطلب',
          items: sel.map(x => ({ product_id: x.product_id, variant_id: x.variant_id, qty: pick.get(x.variant_id), unit_cost: x.last_cost ?? 0 })) });
        toast(sups.length > 1 ? 'تم إنشاء المسودة — المنتجات من أكثر من مورد، اختر المورد' : r.message, 'ok');
        go('purchase/' + r.purchase.id);
      } catch (er) { fail(er); }
    });
    await load();
  }

  // ===== الشحنات القادمة =====
  async function Incoming(v, _, __, alive) {
    setTitle('الشحنات القادمة');
    v.innerHTML = skeleton(4);
    const d = await Api.get('incoming');
    if (!alive()) return;
    v.innerHTML = `<div class="card"><p class="small muted">أوامر الشراء المرسلة للموردين ولم تُستلم بعد. عند وصولها افتحها واضغط «وصلت البضاعة».</p></div>
      <div style="margin-top:12px">${d.incoming.length ? `<div class="list">${d.incoming.map(p => `<button class="li" data-go="purchase/${p.id}"><span class="tx"><b><span dir="ltr">${esc(p.number)}</span> · ${esc(p.supplier || 'بدون مورد')}</b>
        <small>${p.expected_at ? `<span class="badge ${p.late ? 'r' : 'b'}">${p.late ? 'متأخرة · ' : ''}تصل ${dOnly(p.expected_at)}</span>` : '<span class="badge">بدون موعد</span>'}<span>${int(p.units)} قطعة</span>
        <span>${p.items.slice(0, 3).map(i => esc(i.name) + ' × ' + int(i.qty)).join('، ')}${p.items.length > 3 ? '…' : ''}</span></small></span>
        <span class="end"><b>${money(p.total)}</b><small>د.ك</small></span></button>`).join('')}</div>` : emptyState('لا توجد شحنات قادمة. من فاتورة شراء مسودة اضغط «أمر شراء للمورد».', X.ship)}</div>`;
  }

  // ===== الأرقام التسلسلية والضمان =====
  async function Serials(v, q0, __, alive) {
    setTitle('الأرقام التسلسلية والضمان');
    v.innerHTML = `<div class="toolbar"><label class="search">${I.search}<input type="search" dir="ltr" placeholder="Serial / IMEI" autofocus></label></div>
      <p class="hint" style="margin:6px 2px">ابحث برقم الجهاز لمعرفة متى بيع ولمن، وهل ما زال في الضمان.</p><div data-list>${skeleton(4)}</div>`;
    const list = $('[data-list]', v);
    async function load(q) {
      const d = await Api.get('serials?' + qs({ q }));
      if (!alive()) return;
      list.innerHTML = d.serials.length ? `<div class="list">${d.serials.map(x => `<div class="li"><span class="tx"><b dir="ltr" style="text-align:start">${esc(x.serial)}</b><small><span>${esc(x.name)}</span>
          <span class="badge ${x.status === 'sold' ? 'b' : x.status === 'in_stock' ? 'g' : 'y'}">${esc(x.status_label)}</span>
          ${x.sale_id ? `<a href="#pos/sale/${x.sale_id}" dir="ltr">${esc(x.sale_number)}</a>` : ''}${x.customer ? `<span>${esc(x.customer)}</span>` : ''}${x.sold_at ? `<span>${dOnly(String(x.sold_at).slice(0, 10))}</span>` : ''}
          ${x.warranty_until ? `<span class="badge ${x.in_warranty ? 'g' : 'r'}">${x.in_warranty ? 'في الضمان حتى' : 'انتهى الضمان'} ${dOnly(x.warranty_until)}</span>` : ''}
          ${x.purchase_id ? `<a href="#pos/purchase/${x.purchase_id}" dir="ltr">${esc(x.purchase_number)}</a>` : ''}</small></span></div>`).join('')}</div>`
        : emptyState(q ? 'لا يوجد رقم مطابق.' : 'لا توجد أرقام تسلسلية بعد. فعّل «يتطلب رقماً تسلسلياً» في المنتج، وأدخل الأرقام عند استلام فاتورة الشراء.', X.sn);
    }
    $('input', v).addEventListener('input', debounce(e => load(e.target.value.trim()).catch(fail), 300));
    S.onScan = { fn: async c => { $('input', v).value = c; await load(c); return c; } };
    q0 = q0 ? decodeURIComponent(q0) : '';
    $('input', v).value = q0;
    await load(q0);
  }

  // ===== تاريخ الانتهاء =====
  async function Expiry(v, _, __, alive) {
    setTitle('تاريخ الانتهاء');
    let days = 60;
    v.innerHTML = `<div class="chips">${[30, 60, 90, 180].map(n => `<button class="chip ${n === days ? 'on' : ''}" data-d="${n}">خلال ${n} يوم</button>`).join('')}</div><div data-list>${skeleton(4)}</div>`;
    const list = $('[data-list]', v);
    async function load() {
      const d = await Api.get('expiry?' + qs({ days }));
      if (!alive()) return;
      list.innerHTML = d.items.length ? `<div class="list">${d.items.map(x => `<div class="li"><span class="tx"><b>${esc(x.name)}</b><small>
          <span class="badge ${x.expired ? 'r' : x.days <= 30 ? 'y' : ''}">${x.expired ? 'منتهي' : 'باقي ' + int(x.days) + ' يوم'} · ${dOnly(x.expiry_date)}</span>
          <a href="#pos/purchase/${x.purchase_id}" dir="ltr">${esc(x.purchase)}</a></small></span><span class="end"><b>${int(x.qty)}</b><small>قطعة تقريباً</small></span></div>`).join('')}</div>`
        : emptyState('لا توجد بضاعة تنتهي خلال هذه المدة. أدخل تاريخ الانتهاء عند استلام فاتورة الشراء.', X.clock);
    }
    $$('.chip', v).forEach(c => c.onclick = () => { $$('.chip', v).forEach(x => x.classList.toggle('on', x === c)); days = +c.dataset.d; load().catch(fail); });
    await load();
  }

  // ===== شبكة المقاسات والألوان =====
  async function Grid(v, id, _, alive) {
    v.innerHTML = skeleton(4);
    let g = (await Api.get(`products/${id}/grid`)).grid;
    if (!alive()) return;
    setTitle('المقاسات والألوان');
    const edit = S.can.edit_products;
    function render() {
      const sizes = g.sizes.length ? g.sizes : [null], colors = g.colors.length ? g.colors : [null];
      const cell = (sz, co) => g.variants.find(x => x.size === sz && x.color === co);
      v.innerHTML = `<div class="card"><div class="row"><b style="font-size:16px">${esc(g.product.name)}</b><span class="sp"></span><span class="badge">المجموع ${int(g.total)} قطعة</span></div>
          <p class="hint" style="margin-top:6px">كل مربع خيار له كميته وباركوده، ويُباع ويُجرد ويُشترى في المحل. المتجر الإلكتروني يعرض الخيار الأساسي ★ فقط.</p></div>
        ${edit ? `<div class="card"><h3>إضافة مقاسات أو ألوان</h3><div class="f2">${fl('المقاسات', `<input data-sizes placeholder="S, M, L, XL" value="">`, 'افصل بفاصلة')}${fl('الألوان', `<input data-colors placeholder="أحمر، أسود" value="">`)}</div>
          <button class="btn o" data-make style="margin-top:8px">${I.plus} إنشاء الخيارات</button></div>` : ''}
        ${g.variants.length > 1 || g.sizes.length || g.colors.length ? `<div class="card"><h3>الكميات</h3><div class="tbl-wrap"><table class="tbl grid-t"><thead><tr><th></th>${colors.map(c => `<th>${esc(c ?? '—')}</th>`).join('')}</tr></thead><tbody>
          ${sizes.map(sz => `<tr><th>${esc(sz ?? '—')}</th>${colors.map(co => { const x = cell(sz, co); return `<td>${x ? `<input type="number" min="0" inputmode="numeric" data-st="${x.id}" value="${x.stock}" ${edit ? '' : 'disabled'} aria-label="الكمية ${esc(x.name || '')}">${x.is_main ? '<small>★</small>' : ''}${x.reserved ? `<small>محجوز ${int(x.reserved)}</small>` : ''}` : '<span class="muted">—</span>'}</td>`; }).join('')}</tr>`).join('')}
          </tbody></table></div>
          <details class="pz-det" style="margin-top:10px"><summary>الباركود والسعر لكل خيار</summary><div class="list flat">${g.variants.map(x => `<div class="li"><span class="tx"><b>${esc(x.name || 'الأساسي')}${x.is_main ? ' ★' : ''}</b><small dir="ltr">${esc(x.sku)}</small></span>
            <span class="end" style="flex-direction:row;gap:6px"><input data-bc="${x.id}" dir="ltr" value="${esc(x.barcode || '')}" placeholder="باركود" ${edit ? '' : 'disabled'} style="width:130px;height:36px;border:1px solid var(--line);border-radius:8px;padding:0 8px;background:var(--card)">
            <input data-pr="${x.id}" type="number" step="0.001" min="0" inputmode="decimal" value="${x.price}" ${edit ? '' : 'disabled'} style="width:86px;height:36px;border:1px solid var(--line);border-radius:8px;padding:0 8px;background:var(--card)"></span></div>`).join('')}</div></details>
          ${edit ? '<div class="actbar"><button class="btn g" data-save>حفظ الكميات</button></div>' : ''}</div>` : ''}`;
      $('[data-make]', v)?.addEventListener('click', e => busy(e.target, async () => {
        const split = s => s.split(/[,،]+/).map(x => x.trim()).filter(Boolean);
        const sizes = [...g.sizes, ...split($('[data-sizes]', v).value)], colors = [...g.colors, ...split($('[data-colors]', v).value)];
        try { const r = await Api.post(`products/${id}/grid`, { sizes, colors }); g = r.grid; toast(r.message, 'ok'); render(); } catch (er) { fail(er); }
      }));
      $('[data-save]', v)?.addEventListener('click', e => busy(e.target, async () => {
        const cells = g.variants.map(x => ({ id: x.id, stock: +($(`[data-st="${x.id}"]`, v)?.value ?? x.stock), barcode: $(`[data-bc="${x.id}"]`, v)?.value.trim() || null, price: +($(`[data-pr="${x.id}"]`, v)?.value ?? x.price) }))
          .filter(c => { const x = g.variants.find(y => y.id === c.id); return c.stock !== x.stock || (c.barcode || null) !== (x.barcode || null) || c.price !== x.price; });
        if (!cells.length) return toast('لا يوجد تغيير');
        try { const r = await Api.post(`products/${id}/grid/cells`, { cells }); g = r.grid; toast(r.message, 'ok'); render(); } catch (er) { fail(er); }
      }));
    }
    render();
  }

  P.view('reorder', Reorder); P.view('incoming', Incoming); P.view('serials', Serials); P.view('expiry', Expiry);
  P.view('grid', Grid, { detail: true, top: 'home' });
  P.nav([
    { id: 'incoming', label: 'الشحنات القادمة', ic: X.ship, can: 'purchases' },
    { id: 'reorder', label: 'اقتراح الطلب', ic: X.bulb, can: 'purchases' },
  ], 'purchases');
  P.nav([
    { id: 'serials', label: 'الأرقام التسلسلية والضمان', ic: X.sn, cashier: true },
    { id: 'expiry', label: 'تاريخ الانتهاء', ic: X.clock },
  ], 'counts');
})();
