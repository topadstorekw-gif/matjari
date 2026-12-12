// نقطة البيع داخل لوحة التحكم — المرحلة 5: الأرقام التسلسلية والضمان (20، 21)،
// تاريخ الانتهاء (22)، شبكة المقاسات والألوان (30)
// الواجهات: systempos/serials, expiry, products/{id}/grid(+/cells)
(function () {
  'use strict';
  const P = window.POS;
  const { $, $$, esc, money, int, dOnly, today, icon, I, Api, qs, S, toast, fail, sheet, confirmBox, busy, fl, emptyState, skeleton, go, setTitle, debounce } = P;
  const X = {
    sn: icon('<path d="M4 6h16M4 12h16M4 18h10"/><path d="M18 16l2 2-2 2"/>'),
    clock: icon('<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'),
    grid: icon('<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>'),
  };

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
          ${x.purchase_id ? `<a href="#pos/purchase/${x.purchase_id}" dir="ltr">${esc(x.purchase_number)}</a>` : ''}</small></span>${S.boot?.admin?.role === 'owner' ? `<button class="btn d sm" data-delsn="${x.id}" data-sn="${esc(x.serial)}">حذف</button>` : ''}</div>`).join('')}</div>`
        : emptyState(q ? 'لا يوجد رقم مطابق.' : 'لا توجد أرقام تسلسلية بعد. فعّل «يتطلب رقماً تسلسلياً» في المنتج، وأدخل الأرقام عند استلام فاتورة الشراء.', X.sn);
    }
    list.addEventListener('click', async e => {
      const b = e.target.closest('[data-delsn]'); if (!b) return;
      if (!await confirmBox(`حذف الرقم <b dir="ltr">${esc(b.dataset.sn)}</b> وضمانه نهائياً؟`, 'حذف', true)) return;
      try { const r = await Api.del('serials/' + b.dataset.delsn); toast(r.message, 'ok'); await load($('input', v).value.trim()); } catch (er) { fail(er); }
    });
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
          ${sizes.map(sz => `<tr><th>${esc(sz ?? '—')}</th>${colors.map(co => { const x = cell(sz, co); return `<td>${x ? `<input type="number" min="0" inputmode="numeric" data-st="${x.id}" value="${x.stock}" ${edit ? '' : 'disabled'} aria-label="الكمية ${esc(x.name || '')}">${x.is_main ? '<small>★</small>' : ''}` : '<span class="muted">—</span>'}</td>`; }).join('')}</tr>`).join('')}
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

  P.view('serials', Serials); P.view('expiry', Expiry);
  P.view('grid', Grid, { detail: true, top: 'home' });
  P.nav([
    { id: 'serials', label: 'الأرقام التسلسلية والضمان', ic: X.sn, cashier: true },
    { id: 'expiry', label: 'تاريخ الانتهاء', ic: X.clock },
  ], 'purchases');
})();
