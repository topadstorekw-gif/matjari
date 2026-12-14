// نقطة البيع — الأجهزة المستعملة (#pos/used): إضافة جهاز (الاسم، الرام، سعر الشراء والبيع، الكمية، السيريال).
// كل جهاز منتج عادي في المخزون (رأس المال والأرباح)، مخفي من المتجر، ويُباع من شاشة البيع (بحث بالاسم أو مسح السيريال).
// الواجهات: GET/POST systempos/used، POST/DELETE systempos/used/{id}
(function () {
  'use strict';
  const P = window.POS;
  const { $, $$, esc, money, int, icon, I, Api, qs, S, toast, fail, sheet, confirmBox, busy, fl, emptyState, skeleton, setTitle, debounce, fieldErrors } = P;
  const icPic = icon('<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 17-5-5-9 8"/>');
  const icCam = icon('<path d="M4 8h3l2-3h6l2 3h3a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1z"/><circle cx="12" cy="13" r="3.5"/>');
  const ic = icon('<rect x="7" y="2.5" width="10" height="19" rx="2.5"/><path d="M11 18.5h2"/>');
  const RAMS = ['2GB', '3GB', '4GB', '6GB', '8GB', '12GB', '16GB'];

  async function Used(v, _, __, alive) {
    setTitle('الأجهزة المستعملة');
    const edit = S.can.edit_products, cost = S.can.see_cost;
    let status = 'in', list = [];
    v.innerHTML = `<div class="toolbar"><label class="search">${I.search}<input type="search" placeholder="اسم الجهاز أو السيريال"></label>
        ${edit ? `<button class="btn" data-add>${I.plus} جهاز</button>` : ''}</div>
      <div class="chips" data-st><button class="chip on" data-s="in">المتوفر</button><button class="chip" data-s="sold">المباع</button><button class="chip" data-s="all">الكل</button></div>
      <div data-sum></div><div data-list>${skeleton(4)}</div>`;
    const box = $('[data-list]', v), q = $('input', v);
    async function load() {
      const d = await Api.get('used?' + qs({ q: q.value.trim(), status }));
      if (!alive()) return;
      list = d.devices;
      const s = d.summary;
      $('[data-sum]', v).innerHTML = `<div class="grid g3 ud-kpis"><div class="kpi"><span>الأجهزة المتوفرة</span><b>${int(s.count)}</b></div>
        ${s.capital != null ? `<div class="kpi"><span>رأس المال</span><b>${money(s.capital)}</b></div>` : ''}<div class="kpi"><span>قيمتها بسعر البيع</span><b>${money(s.sell)}</b></div></div>`;
      box.innerHTML = list.length ? `<div class="ud-grid">${list.map(card).join('')}</div>`
        : emptyState(q.value.trim() ? 'لا يوجد جهاز مطابق.' : status === 'sold' ? 'لا توجد أجهزة مباعة.' : 'لا توجد أجهزة مستعملة بعد. اضغط «+ جهاز».', ic);
    }
    const card = d => {
      const sn = d.available.length ? d.available : d.serials;
      const profit = d.cost != null ? d.price - d.cost : null;
      return `<button class="ud ${d.stock <= 0 ? 'out' : ''}" data-id="${d.id}">
        <span class="ud-img">${d.image ? `<img src="${esc(d.image)}" alt="" loading="lazy">` : ic}</span><span class="ud-b">
        <span class="ud-h"><b>${esc(d.name)}</b>${d.ram ? `<span class="ud-ram">${esc(d.ram)}</span>` : ''}</span>
        ${d.match?.length ? `<span class="ud-m">${d.match.map(m => { const s = d.sold_in?.[m]; return `<small class="sn-hit${s ? ' sold' : ''}">🔢 <b dir="ltr">${esc(m)}</b> ${s ? `مباع ← <span class="lnk" data-sale="${s.id}">${esc(s.number)}</span>` : d.sold.includes(m) ? 'مباع' : 'متوفر'}</small>`; }).join('')}</span>`
          : sn.length ? `<small class="ud-sn" dir="ltr">${esc(sn[0])}${sn.length > 1 ? ` <i>+${sn.length - 1}</i>` : ''}</small>` : '<small class="ud-sn muted">بدون سيريال</small>'}
        ${d.warranty_months ? `<small class="muted">🛡 ضمان ${int(d.warranty_months)} شهر</small>` : ''}
        <span class="ud-f"><b>${money(d.price)}</b><span class="badge ${d.stock > 0 ? 'g' : 'r'}">${d.stock > 0 ? 'الكمية ' + int(d.stock) : 'مباع'}</span></span>
        ${cost && d.cost != null ? `<small class="ud-c">الشراء ${money(d.cost)} · الربح <span class="${profit < 0 ? 'neg' : 'pos'}">${money(profit)}</span></small>` : ''}</span></button>`;
    };
    box.addEventListener('click', e => {
      const a = e.target.closest("[data-sale]"); if (a) { location.hash = "#pos/sale/" + a.dataset.sale; return; }
      const b = e.target.closest('[data-id]'); if (b && edit) form(list.find(x => x.id == b.dataset.id));
    });
    $('[data-st]', v).addEventListener('click', e => {
      const b = e.target.closest('[data-s]'); if (!b) return;
      status = b.dataset.s; $$('[data-s]', v).forEach(x => x.classList.toggle('on', x === b)); load().catch(fail);
    });
    q.addEventListener('input', debounce(() => load().catch(fail), 250));
    $('[data-add]', v)?.addEventListener('click', () => form(null));
    S.onScan = { fn: async c => { q.value = c; await load(); return c; } };

    // ===== نموذج الإضافة/التعديل =====
    function form(d) {
      const ram = d?.ram || '';
      const custom = ram && !RAMS.includes(ram);
      const s = sheet({ title: d ? 'تعديل الجهاز' : 'جهاز مستعمل جديد', body: `<form class="ud-form" novalidate>
          <div class="ud-pic"><label class="img-pick" data-pic>${d?.image ? `<img src="${esc(d.image)}" alt="">` : `${ic}<span>صورة الجهاز</span>`}<input type="file" accept="image/*" hidden></label>
            <div class="ud-picbtns"><button type="button" class="btn o sm" data-lib>${icPic} اختر من مكتبة الصور</button>
              <button type="button" class="btn o sm" data-cam>${icCam} صوّر / ارفع من الجهاز</button>
              <button type="button" class="lnk" data-rmimg${d?.image ? '' : ' hidden'}>حذف الصورة</button></div></div>
          ${fl('اسم الجهاز', `<input name="name" value="${esc(d?.name || '')}" placeholder="مثال: iPhone 13 Pro 256GB" autocomplete="off">`)}
          <div class="fl"><span>الرام</span><div class="chips ud-rams">${RAMS.map(r => `<button type="button" class="chip ${r === ram ? 'on' : ''}" data-r="${r}">${r}</button>`).join('')}
            <input name="ram" class="ud-rin" value="${esc(custom ? ram : '')}" placeholder="غير" dir="ltr" maxlength="20"></div></div>
          <div class="f2">${fl('سعر الشراء', `<input name="cost" type="number" step="0.001" min="0" inputmode="decimal" value="${d?.cost ?? ''}">`)}
            ${fl('سعر البيع', `<input name="price" type="number" step="0.001" min="0" inputmode="decimal" value="${d?.price ?? ''}">`)}</div>
          <p class="hint ud-pr" data-pr></p>
          ${fl('الكمية', `<input name="qty" type="number" min="${d ? 0 : 1}" step="1" inputmode="numeric" value="${d ? d.stock : 1}">`)}
          <label class="tgl"><span class="tx"><b>🛡 الضمان</b><small>شغّله تطلع مدة الضمان وبدايتها ونهايتها في الفاتورة. IMEI يطلع في الفاتورة دائماً.</small></span><input type="checkbox" name="warranty" ${d?.warranty_months ? 'checked' : ''}><i></i></label>
          <div data-wr${d?.warranty_months ? '' : ' hidden'}>${fl('مدة الضمان (بالأشهر)', `<input name="warranty_months" type="number" min="1" max="120" step="1" inputmode="numeric" value="${d?.warranty_months ?? ''}" placeholder="مثال: 3">`)}</div>
          ${fl('السيريال / IMEI', `<textarea name="serials" rows="3" dir="ltr" placeholder="رقم في كل سطر">${esc((d?.serials || []).join('\n'))}</textarea>`, `<button type="button" class="lnk" data-scan>${I.scan || ''} مسح بالكاميرا</button>`)}
          ${d && d.sold.length ? `<p class="hint">مباع: ${d.sold.map(x => d.sold_in?.[x] ? `<span dir="ltr">${esc(x)}</span> ← ${esc(d.sold_in[x].number)}` : `<span dir="ltr">${esc(x)}</span>`).join('، ')}</p>` : ''}
        </form>`,
        foot: `${d ? '<button class="btn d o" data-del>حذف</button>' : ''}<button class="btn g" data-save>${d ? 'حفظ' : 'إضافة الجهاز'}</button>` });
      const f = $('form', s.el);
      let r = ram, mediaId = null, rmImg = false, up = null;
      const pic = $('[data-pic]', f), rmBtn = $('[data-rmimg]', f), fileIn = $('input[type=file]', pic);
      // الصورة داخل المربع (input الملف يبقى نفسه حتى لا تضيع الأحداث)
      const showPic = (url, dim) => { pic.querySelectorAll(':scope > :not(input)').forEach(x => x.remove()); pic.insertAdjacentHTML('afterbegin', url ? `<img src="${esc(url)}" alt=""${dim ? ' style="opacity:.5"' : ''}>` : `${ic}<span>صورة الجهاز</span>`); rmBtn.hidden = !url; };
      fileIn.onchange = e => {
        const file = e.target.files[0]; if (!file) return;
        showPic(URL.createObjectURL(file), true); e.target.value = '';
        const fd = new FormData(); fd.append('file', file);
        up = Api.post('/api/admin/media', fd).then(res => { mediaId = res.file.id; rmImg = false; const im = $('img', pic); if (im) im.style.opacity = 1; })
          .catch(er => { fail(er); showPic(d?.image && !rmImg && !mediaId ? d.image : null); })
          .finally(() => { up = null; });
      };
      $('[data-cam]', f).onclick = () => fileIn.click();
      // مكتبة الصور: تصفح المجلدات واختيار صورة موجودة أو رفع صورة جديدة (نفس نافذة صور المنتجات)
      $('[data-lib]', f).onclick = async () => {
        if (typeof MediaLibrary === 'undefined') return toast('مكتبة الصور غير متاحة', 'err');
        const file = await MediaLibrary.pick({ title: 'صورة الجهاز' });
        if (!file) return;
        mediaId = file.id; rmImg = false; showPic(file.thumb || file.url);
      };
      rmBtn.onclick = () => { rmImg = true; mediaId = null; showPic(null); };
      $$('[data-r]', f).forEach(b => b.onclick = () => { r = b.classList.contains('on') ? '' : b.dataset.r; $$('[data-r]', f).forEach(x => x.classList.toggle('on', x.dataset.r === r)); f.ram.value = ''; });
      f.ram.oninput = () => { r = f.ram.value.trim(); $$('[data-r]', f).forEach(x => x.classList.remove('on')); };
      const pr = () => { const c = parseFloat(f.cost.value), p = parseFloat(f.price.value); $('[data-pr]', f).innerHTML = isFinite(c) && isFinite(p) && cost ? `الربح: <b class="${p - c < 0 ? 'neg' : 'pos'}">${money(p - c)}</b>` : ''; };
      f.cost.oninput = f.price.oninput = pr; pr();
      f.warranty.onchange = () => { $('[data-wr]', f).hidden = !f.warranty.checked; if (f.warranty.checked) f.warranty_months.focus(); };
      const lines = () => f.serials.value.split(/[\n,،]+/).map(x => x.trim()).filter(Boolean);
      // عدد السيريالات أكبر من الكمية ← الكمية تزيد تلقائياً
      f.serials.oninput = () => { const n = new Set(lines()).size; if (n > (+f.qty.value || 0)) f.qty.value = n; };
      $('[data-scan]', f).onclick = () => P.scan({ title: 'مسح السيريال', onCode: c => { const l = lines(); if (!l.includes(c)) { f.serials.value = [...l, c].join('\n'); f.serials.oninput(); } return c; } });
      f.onsubmit = e => { e.preventDefault(); $('[data-save]', s.el).click(); };
      $('[data-save]', s.el).onclick = e => busy(e.currentTarget, async () => {
        if (up) await up;   // انتظار رفع الصورة
        const body = { name: f.name.value.trim(), ram: r || '', cost: f.cost.value, price: f.price.value, qty: f.qty.value, serials: f.serials.value, warranty: f.warranty.checked, warranty_months: f.warranty.checked ? f.warranty_months.value : 0 };
        if (mediaId) body.media_id = mediaId; else if (rmImg) body.remove_image = true;
        try {
          const res = d ? await Api.post('used/' + d.id, body) : await Api.post('used', body);
          toast(res.message, 'ok'); s.close(); await load();
        } catch (er) { fieldErrors(f, er); }
      });
      $('[data-del]', s.el)?.addEventListener('click', async () => {
        if (!await confirmBox(`حذف <b>${esc(d.name)}</b>؟ الفواتير السابقة تبقى كما هي.`, 'حذف', true)) return;
        try { const res = await Api.del('used/' + d.id); toast(res.message, 'ok'); s.close(); await load(); } catch (er) { fail(er); }
      });
    }
    await load();
  }

  P.view('used', Used);
  P.nav([{ id: 'used', label: 'الأجهزة المستعملة', ic, cashier: true }], 'expenses');
})();
