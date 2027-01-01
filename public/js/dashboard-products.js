// لوحة التحكم: المنتجات — قائمة بالبحث والفلاتر والتحديد الجماعي، ومحرر كامل للمنتج مع SEO
(function () {
  const $ = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const kwd = n => `${Number(n).toFixed(3)} د.ك`;
  const word = n => n === 1 ? 'منتج واحد' : n === 2 ? 'منتجين' : (n % 100 >= 3 && n % 100 <= 10) ? `${n} منتجات` : `${n} منتجاً`;
  // رابط مقروء يحافظ على العربي (نفس طريقة الخادم)
  const slugify = t => String(t || '').toLowerCase().trim().replace(/[ً-ٟـ]/g, '').replace(/[^\p{L}\p{N}]+/gu, '-').replace(/-+/g, '-').replace(/^-|-$/g, '').slice(0, 90);
  const ICON = {
    edit: '<svg viewBox="0 0 24 24"><path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/></svg>',
    del: '<svg viewBox="0 0 24 24"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/></svg>',
    view: '<svg viewBox="0 0 24 24"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg>',
    copy: '<svg viewBox="0 0 24 24"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h3"/></svg>',
    img: '<svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 17-5-5-9 8"/></svg>',
    left: '<svg viewBox="0 0 24 24"><path d="m15 6-6 6 6 6"/></svg>',
    right: '<svg viewBox="0 0 24 24"><path d="m9 6 6 6-6 6"/></svg>',
    up: '<svg viewBox="0 0 24 24"><path d="m6 15 6-6 6 6"/></svg>',
    down: '<svg viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></svg>',
    x: '<svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></svg>',
    clean: '<svg viewBox="0 0 24 24"><path d="M7 3v11a3 3 0 0 0 3 3h11M3 7h11a3 3 0 0 1 3 3v11"/></svg>'
  };
  let canEdit = true, cats = [], brands = [], devices = null, refsLoaded = false;
  let extReady = false, optReady = false;   // «منتج خارجي» جاهز (بعد تحديث قاعدة البيانات، من استجابة القائمة)
  let posReady = null, listPromise = null, seesCost = false;   // نقطة البيع مفعّلة (من استجابة القائمة)
  let costSum = null, capAll = null;   // ملخص فلتر «فيها تكلفة»

  // ===== تحميل الأقسام والعلامات (للفلاتر والمحرر) =====
  async function loadRefs(force) {
    if (refsLoaded && !force) return;
    // أنواع الأجهزة: null = غير متاحة (قبل تحديث قاعدة البيانات أو تعذّر التحميل) فلا تُرسل مع المنتج
    const [c, b, dv] = await Promise.all([Api.get('admin/categories'), Api.get('admin/brands'), Api.get('admin/fit-devices').then(r => r.devices, () => null)]);
    devices = dv;
    cats = c.categories; brands = b.brands; refsLoaded = true;
    const kids = {};
    cats.forEach(x => { (kids[x.parent_id || 0] = kids[x.parent_id || 0] || []).push(x); });
    const opts = [];
    const walk = (pid, d) => (kids[pid] || []).forEach(x => { opts.push(`<option value="${x.id}">${'   '.repeat(d)}${d ? '↳ ' : ''}${esc(x.name_ar)}</option>`); walk(x.id, d + 1); });
    walk(0, 0);
    const keepC = $('pCat').value, keepB = $('pBrand').value;
    $('pCat').innerHTML = '<option value="">كل الأقسام</option>' + opts.join('');
    $('pBrand').innerHTML = '<option value="">كل العلامات</option>' + brands.map(x => `<option value="${x.id}">${esc(x.name_ar || x.name)}</option>`).join('');
    $('pCat').value = keepC; $('pBrand').value = keepB;
    $('peBrand').innerHTML = '<option value="">بدون علامة</option>' + brands.map(x => `<option value="${x.id}">${esc(x.name_ar || x.name)} (${esc(x.name)})</option>`).join('');
  }

  // =====================================================================
  // القائمة
  // =====================================================================
  let rows = [], page = 1, pages = 1, total = 0, listLoaded = false, listToken = 0, noDesc = 0;
  const checked = new Set();
  function msg(t, type) { const m = $('pMsg'); m.textContent = t; m.className = 'save-msg ' + (type || ''); }

  function loadList(p = page) { return (listPromise = fetchList(p)); }
  async function fetchList(p) {
    const token = ++listToken;
    const qs = new URLSearchParams({ page: p });
    [['q', 'pQ'], ['category', 'pCat'], ['brand', 'pBrand'], ['status', 'pStatus'], ['stock', 'pStock'], ['seo', 'pSeo'], ['filter', 'pPos']].forEach(([k, id]) => { const v = $(id).value.trim(); if (v) qs.set(k, v); });
    $('pRows').setAttribute('aria-busy', 'true');
    try {
      const r = await Api.get('admin/products?' + qs);
      if (token !== listToken) return;
      rows = r.products; page = r.page; pages = r.pages; total = r.total; listLoaded = true; costSum = r.cost_summary || null; capAll = r.capital || null; noDesc = r.no_desc || 0;
      setPos(!!r.pos); seesCost = !!r.sees_cost; extReady = !!r.external; optReady = !!r.option_sets;
      renderList();
      msg('');
    } catch (e) { msg(e.message, 'err'); }
    finally { $('pRows').removeAttribute('aria-busy'); }
  }
  function setPos(on) {
    posReady = on;
    $('pPos').hidden = !on;
    $('pQ').placeholder = on ? 'ابحث بالاسم أو SKU أو الباركود' : 'ابحث بالاسم أو SKU';
  }
  const filtered = () => ['pQ', 'pCat', 'pBrand', 'pStatus', 'pStock', 'pSeo', 'pPos'].some(id => $(id).value.trim());

  function renderList() {
    $('pRows').innerHTML = rows.map(p => {
      const st = p.stock === 0 ? 'out' : p.stock <= p.low_stock && !p.is_external ? 'low' : 'in';
      return `<li data-id="${p.id}" class="${p.is_visible ? '' : 'off'}">
        <div class="crow prow-item${checked.has(p.id) ? ' sel' : ''}">
          ${canEdit ? `<label class="cchk"><input type="checkbox" data-chk="${p.id}"${checked.has(p.id) ? ' checked' : ''} aria-label="تحديد ${esc(p.name)}"></label>` : ''}
          <span class="thumb cthumb">${p.image ? `<img src="${esc(p.image)}" alt="" loading="lazy">` : ICON.img}</span>
          <div class="cname">
            <button type="button" class="pname" data-act="edit">${esc(p.name)}</button>
            <small><span dir="ltr">${esc(p.sku || '')}</span>${p.category ? ` · ${esc(p.category)}` : ''}${p.brand ? ` · ${esc(p.brand)}` : ''}${p.is_featured ? ' · ⭐ مميز' : ''}${p.is_visible ? '' : ' · <em>مخفي</em>'}${p.in_dashboard === false ? '<span class="ptag b">مخفي من اللوحة</span>' : ''}${p.is_external ? '<span class="ptag b">منتج خارجي</span>' : p.is_service ? '<span class="ptag">خدمة</span>' : ''}${p.has_options ? `<span class="ptag">${p.option_count} خيارات${p.option_out && !p.is_external ? ` · نفد ${p.option_out}` : ''}</span>` : ''}${p.no_desc ? '<span class="ptag r" title="لا يوجد وصف بحث ولا وصف مختصر — يظهر ضعيفاً في جوجل">بدون وصف</span>' : ''}</small>
          </div>
          <div class="pnums">
            <div class="pprice"><small class="plbl">السعر</small><b>${kwd(p.price)}</b>${p.compare_at_price ? `<s>${kwd(p.compare_at_price)}</s>` : ''}</div>
            <div class="pqty"><small class="plbl">الكمية</small><span class="pstock ${st}">${p.is_external ? (p.stock ? 'متوفر' : 'غير متوفر') : p.is_service ? 'خدمة' : p.stock === 0 ? 'نفد' : p.stock}${st === 'low' && !p.is_service ? ' · منخفض' : ''}</span></div>
            ${seesCost ? `<div class="pcap${p.is_service || p.is_external ? ' na' : (p.has_options ? p.cost_value : p.cost) > 0 ? '' : ' none'}"><small class="plbl">رأس المال</small>${p.is_service || p.is_external ? '<b>—</b>' : p.has_options && p.cost_value > 0
              ? `<b>${kwd(p.cost_value)}</b><small>${p.stock} قطعة</small>` : p.cost > 0 && !p.has_options
              ? `<b>${kwd(Math.max(0, p.stock) * p.cost)}</b><small>${Math.max(0, p.stock)} قطعة × ${Number(p.cost).toFixed(3)}</small>` : '<b>بدون تكلفة</b>'}</div>` : ''}
          </div>
          <div class="cact">
            <button type="button" class="tg${p.is_visible ? ' on' : ''}" role="switch" aria-checked="${p.is_visible}" data-act="visible" aria-label="إظهار ${esc(p.name)} في المتجر"${canEdit ? '' : ' disabled'}></button>
            <a class="cbtn" href="/p/${encodeURIComponent(p.slug)}" target="_blank" rel="noopener" aria-label="عرض ${esc(p.name)} في المتجر" title="عرض في المتجر">${ICON.view}</a>
            ${canEdit ? `<button type="button" class="cbtn" data-act="quick" aria-label="تحرير سريع: ${esc(p.name)}" title="تحرير سريع (السعر والتكلفة والكمية وSKU)">${ICON.edit}</button>
            <button type="button" class="cbtn" data-act="dup" aria-label="نسخ ${esc(p.name)}" title="نسخ">${ICON.copy}</button>
            <button type="button" class="cbtn danger" data-act="del" aria-label="حذف ${esc(p.name)}" title="حذف">${ICON.del}</button>` : ''}
          </div>
        </div>
      </li>`;
    }).join('');
    // تنبيه: منتجات ظاهرة في المتجر بدون وصف بحث
    const seoOn = $('pSeo').value === 'no_desc';
    $('pSeoWarn').hidden = !noDesc && !seoOn;
    $('pSeoWarn').innerHTML = seoOn
      ? `<span>${noDesc ? `تعرض المنتجات بدون وصف بحث. افتح المنتج واكتب «وصف جوجل» من قسم تحسين الظهور.` : '✓ كل المنتجات الظاهرة لها وصف بحث.'}</span><button type="button" class="btn o" data-seo="">عرض الكل</button>`
      : `<span>⚠️ <b>${word(noDesc)}</b> ظاهر في المتجر بدون وصف بحث (يضعف ظهوره في جوجل).</span><button type="button" class="btn o" data-seo="no_desc">عرضها</button>`;
    $('pEmpty').hidden = rows.length > 0;
    $('pEmpty').innerHTML = filtered() ? '<b>لا توجد منتجات مطابقة</b><p>غيّر البحث أو الفلاتر.</p>' : '<b>لا توجد منتجات بعد</b><p>اضغط «منتج جديد» لإضافة أول منتج.</p>';
    $('pSum').innerHTML = total ? `${word(total)}${pages > 1 ? ` · صفحة ${page} من ${pages}` : ''}${costSum ? ` · ${costSum.units} قطعة · بالتكلفة <b>${kwd(costSum.cost_value)}</b> · بسعر البيع <b>${kwd(costSum.retail_value)}</b>` : ''}` : '';
    // مجموع رأس مال كل المنتجات (كل الصفحات، حسب البحث والفلاتر): الكمية × سعر التكلفة
    $('pCap').hidden = !seesCost || !capAll || !rows.length;
    if (capAll) $('pCap').innerHTML = `<div><span>${filtered() ? 'مجموع رأس مال المنتجات المطابقة' : 'مجموع رأس مال كل المنتجات'}</span><small>كل الصفحات${capAll.hidden_value > 0 ? ` (منها ${kwd(capAll.hidden_value)} أجهزة مستعملة/مخفية من اللوحة)` : ''} · ${capAll.units} قطعة متوفرة${capAll.missing_cost ? ` · ${capAll.missing_cost} منتج بدون تكلفة (غير محسوب)` : ''}</small></div><b>${kwd(capAll.value)}</b>`;
    $('pPager').innerHTML = pages > 1 ? `
      <button type="button" class="btn o" data-page="${page - 1}"${page <= 1 ? ' disabled' : ''}>‹ السابق</button>
      <span>${page} / ${pages}</span>
      <button type="button" class="btn o" data-page="${page + 1}"${page >= pages ? ' disabled' : ''}>التالي ›</button>` : '';
    renderBulk();
  }
  function renderBulk() {
    const n = checked.size, all = $('pAll'), onPage = rows.filter(r => checked.has(r.id)).length;
    all.checked = rows.length > 0 && onPage === rows.length;
    all.indeterminate = onPage > 0 && onPage < rows.length;
    $('pBulk').hidden = !n;
    $('pBulkN').textContent = n ? `تم تحديد ${word(n)}` : '';
    all.closest('.cat-all-chk').hidden = !canEdit || !rows.length;
  }

  let qt;
  $('pQ').addEventListener('input', () => { clearTimeout(qt); qt = setTimeout(() => loadList(1), 300); });
  ['pCat', 'pBrand', 'pStatus', 'pStock', 'pSeo', 'pPos'].forEach(id => $(id).addEventListener('change', () => loadList(1)));
  $('pSeoWarn').addEventListener('click', e => { const b = e.target.closest('[data-seo]'); if (b) { $('pSeo').value = b.dataset.seo; loadList(1); } });
  $('pPager').addEventListener('click', e => { const b = e.target.closest('[data-page]'); if (b && !b.disabled) { loadList(Number(b.dataset.page)); $('plist').scrollIntoView({ block: 'start' }); } });
  $('pAll').addEventListener('change', e => { rows.forEach(r => e.target.checked ? checked.add(r.id) : checked.delete(r.id)); renderList(); });
  $('pBulkClear').addEventListener('click', () => { checked.clear(); renderList(); });
  $('pRows').addEventListener('change', e => {
    const c = e.target.closest('[data-chk]');
    if (!c) return;
    const id = Number(c.dataset.chk);
    c.checked ? checked.add(id) : checked.delete(id);
    c.closest('.crow').classList.toggle('sel', c.checked);
    renderBulk();
  });

  // نافذة تأكيد (نستخدم نافذة حذف الأقسام بنفس الشكل)
  const confirmDlg = document.createElement('dialog');
  confirmDlg.className = 'dlg dlg-sm';
  confirmDlg.innerHTML = `<div class="dlg-head"><h3></h3></div><div class="dlg-body"><p></p></div>
    <div class="dlg-foot"><button type="button" class="btn o" value="no">إلغاء</button><button type="button" class="btn danger" value="yes">نعم، احذف</button></div>`;
  document.body.appendChild(confirmDlg);
  function confirmBox(title, text, yes = 'نعم، احذف') {
    return new Promise(res => {
      confirmDlg.querySelector('h3').textContent = title;
      confirmDlg.querySelector('p').textContent = text;
      confirmDlg.querySelector('[value=yes]').textContent = yes;
      const done = v => { confirmDlg.close(); res(v); };
      confirmDlg.querySelector('[value=yes]').onclick = () => done(true);
      confirmDlg.querySelector('[value=no]').onclick = () => done(false);
      confirmDlg.onclick = e => { if (e.target === confirmDlg) done(false); };
      confirmDlg.oncancel = () => res(false);
      confirmDlg.showModal();
      confirmDlg.querySelector('[value=no]').focus();
    });
  }

  document.querySelectorAll('[data-pbulk]').forEach(b => b.addEventListener('click', async () => {
    const action = b.dataset.pbulk, ids = [...checked];
    if (action === 'delete' && !await confirmBox(`حذف ${word(ids.length)}؟`, 'سيتم حذف المنتجات نهائياً. الطلبات السابقة تحتفظ بأسمائها وأسعارها. صور المنتجات تبقى في مكتبة الوسائط.', `نعم، احذف ${word(ids.length)}`)) return;
    b.disabled = true;
    try {
      const r = await Api.post('admin/products/bulk', { action, ids });
      checked.clear();
      await loadList();
      msg('✓ ' + r.message, 'ok');
    } catch (err) { msg(err.message, 'err'); }
    finally { b.disabled = false; }
  }));

  $('pRows').addEventListener('click', async e => {
    const b = e.target.closest('[data-act]');
    if (!b || b.disabled) return;
    const p = rows.find(x => x.id === Number(b.closest('li').dataset.id));
    const act = b.dataset.act;
    if (act === 'edit') return openEditor(p.id);
    if (!canEdit) return;
    if (act === 'quick') return p.has_options ? openEditor(p.id) : quickEdit(p);   // له خيارات: السعر والكمية لكل خيار من المحرر
    if (act === 'visible') {
      b.disabled = true;
      try { const r = await Api.patch(`admin/products/${p.id}/visible`, { is_visible: !p.is_visible }); p.is_visible = !p.is_visible; renderList(); msg('✓ ' + r.message, 'ok'); }
      catch (err) { msg(err.message, 'err'); b.disabled = false; }
    }
    if (act === 'dup') {
      b.disabled = true;
      try { const r = await Api.post(`admin/products/${p.id}/duplicate`); msg('✓ ' + r.message, 'ok'); openEditor(r.product.id, r.product); }
      catch (err) { msg(err.message, 'err'); b.disabled = false; }
    }
    if (act === 'del') {
      if (!await confirmBox(`حذف «${p.name}»؟`, 'سيتم حذف المنتج نهائياً. الطلبات السابقة تحتفظ باسمه وسعره.')) return;
      try { const r = await Api.del(`admin/products/${p.id}`); checked.delete(p.id); await loadList(); msg('✓ ' + r.message, 'ok'); }
      catch (err) { msg(err.message, 'err'); }
    }
  });
  $('pAdd').addEventListener('click', () => openEditor(null));

  // ===== التحرير السريع (أيقونة القلم): السعر والتكلفة والكمية — نفس السعر للمتجر والمحل =====
  const qDlg = document.createElement('dialog');
  qDlg.className = 'dlg dlg-sm qedit';
  // أثناء المسح: Esc يغلق الكاميرا فقط، وإغلاق النافذة يوقف الكاميرا
  qDlg.addEventListener('cancel', e => { if (document.documentElement.classList.contains('scanning')) e.preventDefault(); });
  qDlg.addEventListener('close', () => { if (qDlg._scanClose) { qDlg._scanClose(); qDlg._scanClose = null; } });
  document.body.appendChild(qDlg);
  function quickEdit(p) {
    const sale = p.compare_at_price != null;
    const price = sale ? p.compare_at_price : p.price, salePrice = sale ? p.price : '';
    qDlg.innerHTML = `<form method="dialog" novalidate>
      <div class="dlg-head"><h3>تحرير سريع</h3><button type="button" class="cbtn dlg-x" data-x aria-label="إغلاق">${ICON.x}</button></div>
      <div class="dlg-body">
        <div class="qe-prod"><span class="thumb cthumb">${p.image ? `<img src="${esc(p.image)}" alt="">` : ICON.img}</span><b>${esc(p.name)}</b></div>
        <div class="qe-grid">
          <div class="fld"><label for="qePrice">سعر البيع (د.ك)</label><input class="fi ltr" id="qePrice" type="number" inputmode="decimal" min="0" step="0.001" value="${price ?? ''}" required><small class="hint">نفس السعر في المتجر والمحل</small></div>
          <div class="fld"><label for="qeSale">سعر الخصم <span class="opt">(اختياري)</span></label><input class="fi ltr" id="qeSale" type="number" inputmode="decimal" min="0" step="0.001" value="${salePrice}" placeholder="بدون خصم"></div>
          ${seesCost && !p.is_external ? `<div class="fld"><label for="qeCost">سعر التكلفة (د.ك)</label><input class="fi ltr" id="qeCost" type="number" inputmode="decimal" min="0" step="0.001" value="${p.cost ?? ''}" placeholder="0.000"></div>` : ''}
          <div class="fld"><label for="qeSku">رمز المنتج SKU</label><div class="qe-sku"><input class="fi ltr" id="qeSku" maxlength="60" autocomplete="off" spellcheck="false" value="${esc(p.sku || '')}" placeholder="مثال: IPH15-128-BLK"><button type="button" class="btn o qe-scan" data-scan aria-label="مسح باركود" title="مسح باركود بالكاميرا"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M3 7V5a2 2 0 0 1 2-2h2M17 3h2a2 2 0 0 1 2 2v2M21 17v2a2 2 0 0 1-2 2h-2M7 21H5a2 2 0 0 1-2-2v-2M7 8v8M10.5 8v8M14 8v8M17 8v8"/></svg><span>مسح</span></button></div><small class="hint">أحرف إنجليزية وأرقام و . _ - فقط</small></div>
          ${p.is_external ? `<div class="sw-row"><div><b id="qeOnLbl">متوفر للبيع</b><p>منتج خارجي: يُباع بأي كمية ولا يدخل المخزون.</p></div><button type="button" class="tg${p.stock ? ' on' : ''}" role="switch" aria-checked="${!!p.stock}" aria-labelledby="qeOnLbl" id="qeOn"></button></div>` : `<div class="fld"><label for="qeQty">الكمية المتوفرة</label><div class="qe-qty"><button type="button" class="btn o" data-q="-1" aria-label="إنقاص">−</button><input class="fi ltr" id="qeQty" type="number" inputmode="numeric" min="0" step="1" value="${p.stock}"><button type="button" class="btn o" data-q="1" aria-label="زيادة">+</button></div></div>`}
        </div>
        ${seesCost && !p.is_external ? '<div class="qe-profit" id="qeProfit"></div>' : ''}
      </div>
      <div class="dlg-foot"><span class="save-msg" id="qeMsg"></span><button type="button" class="btn o" data-full>التحرير الكامل</button><button type="submit" class="btn">حفظ</button></div>
    </form>`;
    const f = qDlg.querySelector('form'), v = id => qDlg.querySelector('#' + id);
    const n = id => { const el = v(id); return !el || el.value.trim() === '' ? null : Number(el.value); };
    const calc = () => {
      if (!seesCost || p.is_external) return;
      const sell = n('qeSale') ?? n('qePrice'), cost = n('qeCost'), box = v('qeProfit');
      if (sell == null || cost == null) { box.innerHTML = '<span>اكتب سعر البيع والتكلفة لمعرفة ربح القطعة</span>'; box.className = 'qe-profit'; return; }
      const pr = sell - cost, m = sell > 0 ? pr / sell * 100 : 0;
      box.className = 'qe-profit ' + (pr < 0 ? 'neg' : m < 10 ? 'low' : 'ok');
      box.innerHTML = `<span>ربح القطعة</span><b>${kwd(pr)}</b><small>${m.toFixed(1)}%</small>${n('qeQty') ? `<span class="qe-sep">قيمة المخزون بالتكلفة <b>${kwd(cost * n('qeQty'))}</b></span>` : ''}`;
    };
    f.addEventListener('input', calc);
    if (p.is_external) v('qeOn').onclick = () => { const b = v('qeOn'), on = !b.classList.contains('on'); b.classList.toggle('on', on); b.setAttribute('aria-checked', on); };
    qDlg.querySelectorAll('[data-q]').forEach(b => b.onclick = () => { v('qeQty').value = Math.max(0, (Number(v('qeQty').value) || 0) + Number(b.dataset.q)); calc(); });
    // مسح باركود SKU بالكاميرا (قارئ نقطة البيع، يُحمَّل عند أول ضغطة)
    qDlg.querySelector('[data-scan]').onclick = async e => {
      const b = e.currentTarget, m = v('qeMsg');
      b.disabled = true;
      try {
        const S = await window.PosLoadScanner();
        let host = qDlg.querySelector('.qe-scanhost');
        if (!host) { host = document.createElement('div'); host.className = 'pz qe-scanhost'; qDlg.appendChild(host); }
        qDlg._scanClose = S.open({ title: 'مسح باركود رمز المنتج', parent: host, onCode: code => {
          v('qeSku').value = code.replace(/\s+/g, '');
          v('qeSku').dispatchEvent(new Event('input', { bubbles: true }));
          return 'تم: ' + code;
        } });
      } catch (err) { m.textContent = err.message || 'تعذّر فتح الكاميرا.'; m.className = 'save-msg err'; }
      finally { b.disabled = false; }
    };
    qDlg.querySelector('[data-x]').onclick = () => qDlg.close();
    qDlg.querySelector('[data-full]').onclick = () => { qDlg.close(); openEditor(p.id); };
    f.onsubmit = async e => {
      e.preventDefault();
      const m = v('qeMsg'), btn = f.querySelector('[type=submit]');
      // stock_seen = الكمية الظاهرة عند فتح النافذة: بدون تغيير لا يلمس الخادم المخزون، ومع تغيير يرفض إن تغيّر المخزون ببيع بعد الفتح
      const body = { price: n('qePrice'), sale_price: n('qeSale'), stock_qty: p.is_external ? Number(v('qeOn').classList.contains('on')) : n('qeQty'), stock_seen: p.stock, sku: v('qeSku').value.trim() };
      if (body.sku && !/^[A-Za-z0-9._-]+$/.test(body.sku)) { m.textContent = 'رمز SKU يقبل أحرفاً إنجليزية وأرقاماً و . _ - فقط.'; m.className = 'save-msg err'; return v('qeSku').focus(); }
      if (seesCost && !p.is_external) body.cost = n('qeCost');
      if (body.price == null) { m.textContent = 'اكتب سعر البيع.'; m.className = 'save-msg err'; return v('qePrice').focus(); }
      if (body.stock_qty == null || body.stock_qty < 0 || !Number.isInteger(body.stock_qty)) { m.textContent = 'اكتب الكمية (رقم صحيح).'; m.className = 'save-msg err'; return v('qeQty').focus(); }
      if (body.sale_price != null && body.sale_price >= body.price) { m.textContent = 'سعر الخصم يجب أن يكون أقل من السعر.'; m.className = 'save-msg err'; return v('qeSale').focus(); }
      btn.disabled = true;
      try {
        const r = await Api.patch(`admin/products/${p.id}/quick`, body);
        const x = r.product, onSale = x.sale_price != null && x.sale_price !== '';
        Object.assign(p, { price: onSale ? Number(x.sale_price) : Number(x.price), compare_at_price: onSale ? Number(x.price) : null, stock: x.stock_qty, cost: x.cost, sku: x.sku ?? p.sku });
        renderList(); qDlg.close(); msg('✓ تم حفظ «' + p.name + '»', 'ok');
      } catch (err) {
        m.textContent = err.message; m.className = 'save-msg err';
        if (err.code === 'stock_changed') {
          try { const q = (await Api.get(`admin/products/${p.id}`)).product.stock_qty; p.stock = q; v('qeQty').value = q; renderList(); calc(); v('qeQty').focus(); } catch (e) { /* */ }
        }
      }
      finally { btn.disabled = false; }
    };
    calc();
    qDlg.showModal();
    setTimeout(() => v('qePrice').select(), 50);
  }

  // =====================================================================
  // المحرر
  // =====================================================================
  const form = $('pedit');
  let editingId = null, state = null, dirty = false, quill = null, slugTouched = false, sourceMode = false, storeName = 'متجري';

  // زر الرجوع في المتصفح/سفاري: فتح المحرر يضيف خطوة في السجل (#products/<id>)، والرجوع يقفله ويعرض القائمة
  let pePushed = false;
  const peHash = () => '#products/' + (editingId || 'new');
  function showList() {
    if (pePushed) { pePushed = false; if (history.state && history.state.pe) history.back(); }
    form.hidden = true;
    $('plist').hidden = false;
    editingId = null; dirty = false;
    loadList();
    window.scrollTo(0, 0);
  }
  async function leaveEditor() {
    if (dirty && !await confirmBox('تجاهل التغييرات؟', 'لديك تغييرات غير محفوظة على هذا المنتج.', 'تجاهل التغييرات')) return false;
    showList();
    return true;
  }
  window.addEventListener('popstate', async e => {
    if (!pePushed || form.hidden || (e.state && e.state.pe)) return;
    pePushed = false;
    if (dirty && !await confirmBox('تجاهل التغييرات؟', 'لديك تغييرات غير محفوظة على هذا المنتج.', 'تجاهل التغييرات')) {
      history.pushState({ pe: 1 }, '', peHash()); pePushed = true; return;
    }
    dirty = false;
    showList();
  });
  $('peBack').addEventListener('click', leaveEditor);
  $('peCancel').addEventListener('click', leaveEditor);
  window.addEventListener('beforeunload', e => { if (dirty && !form.hidden) { e.preventDefault(); e.returnValue = ''; } });
  // الانتقال لصفحة أخرى من القائمة الجانبية أثناء التعديل
  document.addEventListener('click', async e => {
    const nav = e.target.closest('.nav[data-v]');
    if (!nav || form.hidden || !dirty) return;
    if (nav.dataset.v === 'products') { e.stopImmediatePropagation(); leaveEditor(); return; }
    e.stopImmediatePropagation();
    e.preventDefault();
    if (await confirmBox('تجاهل التغييرات؟', 'لديك تغييرات غير محفوظة على هذا المنتج.', 'تجاهل التغييرات')) { dirty = false; form.hidden = true; $('plist').hidden = false; nav.click(); }
  }, true);

  // ===== محرر الوصف (Quill) =====
  function initEditor() {
    if (quill) return;
    const Q = window.Quill;
    EditorTools.register();   // صور بخصائص alt و title والحجم
    // المحاذاة والحجم بكلاسات (تبقى بعد التنظيف في الخادم)، والألوان بخاصية style
    quill = new Q('#peEditor', {
      theme: 'snow',
      placeholder: 'اكتب وصفاً تفصيلياً للمنتج: المميزات، طريقة الاستخدام، محتويات العلبة…',
      modules: {
        toolbar: {
          container: [
            [{ header: [2, 3, 4, false] }], [{ size: ['small', false, 'large', 'huge'] }],
            ['bold', 'italic', 'underline', 'strike'], [{ color: [] }, { background: [] }],
            [{ list: 'ordered' }, { list: 'bullet' }], [{ indent: '-1' }, { indent: '+1' }],
            [{ align: [] }], [{ direction: 'rtl' }],
            ['blockquote', 'code-block'], ['link', 'image', 'video'], ['clean'], ['fullscreen']
          ],
          handlers: {
            image: async () => {
              // عدة صور دفعة واحدة بنفس ترتيب الاختيار، وتحت كل صورة سطر فارغ
              const files = await MediaLibrary.pick({ title: 'إدراج صور في الوصف (يمكنك تحديد أكثر من صورة)', multiple: true });
              if (!files || !files.length) return;
              EditorTools.insertImages(quill, files);
              markDirty();
            },
            fullscreen: () => {}
          }
        },
        history: { delay: 800, maxStack: 200, userOnly: true }
      }
    });
    quill.format('direction', 'rtl');
    quill.format('align', 'right');
    EditorTools.attach(quill, { onChange: markDirty });
    // أسماء عربية للأزرار (تظهر عند مرور الماوس وتقرؤها قارئات الشاشة)
    const tips = { bold: 'عريض', italic: 'مائل', underline: 'تسطير', strike: 'يتوسطه خط', blockquote: 'اقتباس', 'code-block': 'كود', link: 'رابط', image: 'صورة من الوسائط', video: 'فيديو يوتيوب', clean: 'إزالة التنسيق', direction: 'اتجاه النص' };
    document.querySelectorAll('#pedit .ql-toolbar button').forEach(b => {
      const k = [...b.classList].find(c => c.startsWith('ql-'))?.slice(3);
      let t = tips[k];
      if (k === 'list') t = b.value === 'ordered' ? 'قائمة مرقمة' : 'قائمة نقطية';
      if (k === 'indent') t = b.value === '+1' ? 'زيادة المسافة' : 'تقليل المسافة';
      if (t) { b.title = t; b.setAttribute('aria-label', t); }
    });
    [['ql-header', 'نوع النص'], ['ql-size', 'حجم الخط'], ['ql-color', 'لون النص'], ['ql-background', 'لون الخلفية'], ['ql-align', 'المحاذاة']].forEach(([c, t]) => {
      document.querySelectorAll(`#pedit .ql-toolbar .${c} .ql-picker-label`).forEach(l => { l.title = t; l.setAttribute('aria-label', t); });
    });
    quill.on('text-change', (d, o, src) => { if (src === 'user') markDirty(); updateWords(); });
  }
  const getHtml = () => {
    if (sourceMode) return $('peSource').value;
    const h = quill.getSemanticHTML().replace(/&nbsp;/g, ' ');
    return quill.getText().trim() || /<(img|iframe)/i.test(h) ? h : '';
  };
  function setHtml(html) {
    quill.setContents(quill.clipboard.convert({ html: html || '' }), 'silent');
    quill.history.clear();
    updateWords();
  }
  function updateWords() {
    const text = sourceMode ? $('peSource').value.replace(/<[^>]+>/g, ' ') : quill.getText();
    const n = (text.trim().match(/\S+/g) || []).length;
    $('peWords').textContent = `${n} كلمة`;
    updateSeo();
  }
  $('peHtml').addEventListener('click', () => {
    if (!sourceMode) {
      $('peSource').value = getHtml().replace(/(<\/(p|h[2-4]|li|ul|ol|blockquote|pre)>)/g, '$1\n');
      $('peSource').hidden = false;
      document.querySelector('#pedit .ql-toolbar').hidden = true;
      $('peEditor').hidden = true;
      sourceMode = true;
    } else {
      sourceMode = false;
      setHtml($('peSource').value);
      $('peSource').hidden = true;
      document.querySelector('#pedit .ql-toolbar').hidden = false;
      $('peEditor').hidden = false;
    }
    $('peHtml').setAttribute('aria-pressed', sourceMode);
    $('peHtml').classList.toggle('on', sourceMode);
  });
  $('peSource').addEventListener('input', () => { markDirty(); updateWords(); });

  // ===== المميزات والمواصفات =====
  function hlRow(v = '') {
    return `<li><input class="fi" maxlength="160" value="${esc(v)}" placeholder="مثال: بطارية تدوم 30 ساعة" aria-label="ميزة">
      <button type="button" class="cbtn" data-mv="-1" aria-label="أعلى">${ICON.up}</button><button type="button" class="cbtn" data-mv="1" aria-label="أسفل">${ICON.down}</button>
      <button type="button" class="cbtn danger" data-rm aria-label="حذف">${ICON.x}</button></li>`;
  }
  // أيقونة كل مواصفة (js/spec-table.js — نفس App\\Services\\SpecIcons::KEYS): فارغة = تلقائية من اسم الخاصية
  const ST = window.SpecTable;
  const spBtn = (k, icon) => ST ? `<button type="button" class="pe-spic${icon ? '' : ' auto'}" data-spic aria-label="أيقونة المواصفة" title="${icon && ST.ICONS[icon] ? esc(ST.ICONS[icon][0]) : 'أيقونة تلقائية — اضغط للاختيار'}">${ST.svg(icon && ST.ICONS[icon] ? icon : ST.auto(k))}</button>` : '';
  function spIcon(li) {
    const b = li.querySelector('[data-spic]');
    if (b) b.outerHTML = spBtn(li.querySelector('input').value, li.dataset.icon || '');
  }
  let icDlg = null, icLi = null;
  function iconPicker(li) {
    icLi = li;
    if (!icDlg) {
      icDlg = document.createElement('dialog');
      icDlg.className = 'dlg pe-icdlg';
      icDlg.setAttribute('aria-labelledby', 'peIcT');
      icDlg.innerHTML = `<div class="dlg-head"><h3 id="peIcT">اختر أيقونة المواصفة</h3><button type="button" class="ic dlg-x" data-icx aria-label="إغلاق"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></svg></button></div>
        <div class="dlg-body"><div class="pe-icgrid" role="listbox" aria-label="الأيقونات"></div></div>`;
      document.body.appendChild(icDlg);
      icDlg.addEventListener('click', e => {
        if (e.target === icDlg || e.target.closest('[data-icx]')) { icDlg.close(); return; }
        const b = e.target.closest('[data-ic]');
        if (!b || !icLi) return;
        icLi.dataset.icon = b.dataset.ic;
        spIcon(icLi); markDirty(); icDlg.close();
        icLi.querySelector('[data-spic]')?.focus();
      });
    }
    const cur = li.dataset.icon || '', k = li.querySelector('input').value.trim();
    const opt = (key, svg, label) => `<button type="button" class="pe-ic${cur === key ? ' on' : ''}" data-ic="${key}" role="option" aria-selected="${cur === key}">${svg}<span>${esc(label)}</span></button>`;
    icDlg.querySelector('.pe-icgrid').innerHTML = opt('', ST.svg(ST.auto(k)), 'تلقائية') + Object.entries(ST.ICONS).map(([key, [label]]) => opt(key, ST.svg(key), label)).join('');
    icDlg.showModal();
    icDlg.querySelector('.pe-ic.on')?.focus();
  }
  function specRow(k = '', v = '', icon = '') {
    icon = ST && ST.ICONS[icon] ? icon : '';
    return `<li data-icon="${icon}">${spBtn(k, icon)}<input class="fi" maxlength="80" value="${esc(k)}" placeholder="الخاصية، مثل: اللون" aria-label="اسم المواصفة"><input class="fi" maxlength="300" value="${esc(v)}" placeholder="القيمة، مثل: أسود" aria-label="قيمة المواصفة">
      <button type="button" class="cbtn" data-mv="-1" aria-label="أعلى">${ICON.up}</button><button type="button" class="cbtn" data-mv="1" aria-label="أسفل">${ICON.down}</button>
      <button type="button" class="cbtn danger" data-rm aria-label="حذف">${ICON.x}</button></li>`;
  }
  const SPEC_SUGGEST = ['اللون', 'المادة', 'الأبعاد', 'الوزن', 'التوصيل', 'البطارية', 'التوافق', 'الضمان', 'بلد المنشأ', 'محتويات العلبة'];
  function renderChips() {
    const used = new Set([...$('peSpecs').querySelectorAll('li input:first-of-type')].map(i => i.value.trim()));
    $('peSpecChips').innerHTML = SPEC_SUGGEST.filter(s => !used.has(s)).map(s => `<button type="button" class="chip" data-spec="${esc(s)}">+ ${esc(s)}</button>`).join('');
  }
  $('peAddHl').addEventListener('click', () => { $('peHighlights').insertAdjacentHTML('beforeend', hlRow()); $('peHighlights').lastElementChild.querySelector('input').focus(); markDirty(); });
  $('peAddSpec').addEventListener('click', () => { $('peSpecs').insertAdjacentHTML('beforeend', specRow()); $('peSpecs').lastElementChild.querySelector('input').focus(); markDirty(); });
  $('peSpecChips').addEventListener('click', e => {
    const c = e.target.closest('[data-spec]');
    if (!c) return;
    $('peSpecs').insertAdjacentHTML('beforeend', specRow(c.dataset.spec));
    $('peSpecs').lastElementChild.querySelectorAll('input')[1].focus();
    renderChips(); markDirty();
  });
  [$('peHighlights'), $('peSpecs')].forEach(list => list.addEventListener('click', e => {
    const li = e.target.closest('li');
    if (!li) return;
    if (e.target.closest('[data-rm]')) { li.remove(); renderChips(); markDirty(); updateSeo(); }
    const mv = e.target.closest('[data-mv]');
    if (mv) {
      const sib = mv.dataset.mv === '-1' ? li.previousElementSibling : li.nextElementSibling;
      if (sib) { mv.dataset.mv === '-1' ? sib.before(li) : sib.after(li); mv.focus(); markDirty(); }
    }
  }));
  $('peSpecs').addEventListener('input', renderChips);
  // الأيقونة التلقائية تتبع اسم الخاصية، وزر الأيقونة يفتح القائمة
  $('peSpecs').addEventListener('input', e => { const li = e.target.closest('li'); if (li && !li.dataset.icon && e.target === li.querySelector('input')) spIcon(li); });
  $('peSpecs').addEventListener('click', e => { const b = e.target.closest('[data-spic]'); if (b && ST) iconPicker(b.closest('li')); });

  // ===== الصور =====
  const OE = window.OptionsEditor;
  let images = [];
  function renderImages() {
    $('peImgs').innerHTML = images.map((im, i) => `<li>
      <span class="pe-img"><img src="${esc(im.thumb || im.url)}" alt="">${i === 0 ? '<b class="pe-main-badge">الرئيسية</b>' : ''}</span>
      <small class="${im.alt ? '' : 'warn'}">${im.alt ? esc(im.alt) : '⚠ بدون نص بديل'}</small>${im.v && OE?.label(im.v) ? `<small class="pox-tag">${esc(OE.label(im.v))}</small>` : ''}
      <div class="pe-img-act">
        <button type="button" class="cbtn" data-imv="-1" aria-label="تقديم الصورة"${i === 0 ? ' disabled' : ''}>${ICON.right}</button>
        <button type="button" class="cbtn" data-imv="1" aria-label="تأخير الصورة"${i === images.length - 1 ? ' disabled' : ''}>${ICON.left}</button>
        <button type="button" class="cbtn danger" data-irm aria-label="إزالة الصورة من المنتج">${ICON.x}</button>
      </div>${canEdit ? `<button type="button" class="icl-btn" data-icl>${ICON.clean}تبييض وقص</button>` : ''}</li>`).join('');
    $('peImgsEmpty').hidden = images.length > 0;
    $('peClean').hidden = images.length < 2 || !canEdit;
    updateSeo();
  }
  // v = الخيار (اللون) صاحب الصور الجديدة
  async function addImages(v) {
    const list = await MediaLibrary.pick({ title: 'صور المنتج', multiple: true });
    if (!list || !list.length) return;
    if (typeof v === 'string') images.forEach(i => { if (list.some(f => f.id === i.media_id)) i.v = v; });
    const have = new Set(images.map(i => i.media_id).filter(Boolean));
    list.filter(f => !have.has(f.id)).forEach(f => images.push({ media_id: f.id, url: f.url, thumb: f.thumb, alt: f.alt, v: typeof v === 'string' ? v : null, was: f.was }));
    if (images.length > 40) images = images.slice(0, 40);
    $('peImgErr').textContent = '';
    renderImages(); markDirty();
  }
  // «تبييض وقص»: الجديدة تأخذ مكان الأصلية في المنتج (بترتيبها وخيارها)، والأصلية تبقى في الوسائط
  async function cleanImages(list) {
    if ($('peSave').disabled) { $('peMsg').textContent = 'انتظر لين يخلص حفظ المنتج.'; return; }   // الحفظ يعيد بناء قائمة الصور
    const ims = list.map(im => ({ id: im.media_id, url: im.url, name: im.url, alt: im.alt, src: im }));
    const done = await MediaLibrary.clean(ims, 'بعدها اضغط حفظ المنتج: تظهر الجديدة في المتجر وتنحذف القديمة، إلا إذا يستخدمها منتج أو قسم ثاني.');
    let n = 0;
    done.forEach(({ im, file: f }) => {
      const at = images.indexOf(im.src);
      if (at < 0) return;
      images[at] = { ...im.src, media_id: f.id, url: f.url, thumb: f.thumb, alt: f.alt || im.alt, was: [...(im.src.was || []), im.src.media_id].filter(Boolean) };
      n++;
    });
    if (n) { renderImages(); markDirty(); }
  }
  $('peClean').addEventListener('click', () => { if (canEdit && images.length) cleanImages(images); });
  $('peAddImg').addEventListener('click', addImages);
  $('peImgsEmpty').addEventListener('click', addImages);
  $('peImgs').addEventListener('click', e => {
    const li = e.target.closest('li');
    if (!li) return;
    const i = [...$('peImgs').children].indexOf(li);
    if (e.target.closest('[data-icl]')) { cleanImages([images[i]]); return; }
    if (e.target.closest('[data-irm]')) { images.splice(i, 1); renderImages(); markDirty(); }
    const mv = e.target.closest('[data-imv]');
    if (mv && !mv.disabled) {
      const j = i + Number(mv.dataset.imv);
      [images[i], images[j]] = [images[j], images[i]];
      renderImages(); markDirty();
      $('peImgs').children[j]?.querySelector(`[data-imv="${mv.dataset.imv}"]:not(:disabled)`)?.focus();
    }
  });

  // ===== الأقسام =====
  let selectedCats = new Set(), primaryCat = null;
  function renderCats() {
    const q = $('peCatQ').value.trim().toLowerCase();
    const kids = {};
    cats.forEach(x => { (kids[x.parent_id || 0] = kids[x.parent_id || 0] || []).push(x); });
    const match = new Set();
    if (q) cats.filter(c => c.name_ar.toLowerCase().includes(q)).forEach(c => { for (let p = c; p; p = cats.find(x => x.id === p.parent_id)) match.add(p.id); });
    const out = [];
    const walk = (pid, d) => (kids[pid] || []).forEach(c => {
      if (q && !match.has(c.id)) return;
      out.push(`<label class="pe-cat" style="--d:${d}"><input type="checkbox" value="${c.id}"${selectedCats.has(c.id) ? ' checked' : ''}> <span>${esc(c.name_ar)}</span>${c.is_active ? '' : ' <em>(مخفي)</em>'}</label>`);
      walk(c.id, d + 1);
    });
    walk(0, 0);
    $('peCats').innerHTML = out.join('') || '<p class="hint">لا توجد أقسام. أضف الأقسام أولاً من صفحة «الأقسام».</p>';
    renderPrimary();
  }
  function renderPrimary() {
    const list = cats.filter(c => selectedCats.has(c.id));
    if (!selectedCats.has(primaryCat)) primaryCat = list[0]?.id ?? null;
    $('pePrimary').innerHTML = list.length ? list.map(c => `<option value="${c.id}"${c.id === primaryCat ? ' selected' : ''}>${esc(c.name_ar)}</option>`).join('') : '<option value="">اختر قسماً أولاً</option>';
    $('pePrimary').disabled = !list.length;
    updateSeo();
  }
  // «يناسب أي جهاز؟»: يظهر إذا فيه أجهزة مضافة، والمخفي يبقى قابلاً للاختيار
  function renderDevs(p) {
    const on = new Set(p?.device_ids || []);
    $('peDevBox').hidden = !devices?.length || !!(p && !p.device_ids);
    $('peDevs').innerHTML = $('peDevBox').hidden ? '' : devices.map(d => `<label class="pe-dev"><input type="checkbox" value="${d.id}"${on.has(d.id) ? ' checked' : ''}${canEdit ? '' : ' disabled'}>
      <span class="pe-dev-im">${d.image ? `<img src="${esc(d.image_thumb || d.image)}" alt="">` : '<svg viewBox="0 0 24 24"><rect x="6.5" y="2.5" width="11" height="19" rx="2.5"/><path d="M10.5 18.5h3"/></svg>'}</span>
      <span>${esc(d.name)}${d.is_active ? '' : ' <em>(مخفي)</em>'}</span></label>`).join('');
  }
  $('peDevs').addEventListener('change', markDirty);
  $('peCatQ').addEventListener('input', renderCats);
  $('peCats').addEventListener('change', e => {
    const id = Number(e.target.value);
    e.target.checked ? selectedCats.add(id) : selectedCats.delete(id);
    renderPrimary(); markDirty();
  });
  $('pePrimary').addEventListener('change', e => { primaryCat = Number(e.target.value) || null; markDirty(); updateSeo(); });

  // ===== المفاتيح =====
  const tg = (id, on) => { $(id).classList.toggle('on', on); $(id).setAttribute('aria-checked', on); };
  const isOn = id => $(id).getAttribute('aria-checked') === 'true';
  ['peVisible', 'peFeatured'].forEach(id => $(id).addEventListener('click', () => { if (!canEdit) return; tg(id, !isOn(id)); markDirty(); }));

  // ===== السعر =====
  function updateOff() {
    const p = parseFloat($('pePrice').value), s = parseFloat($('peSale').value);
    const el = $('peOff');
    if (p > 0 && s >= 0 && $('peSale').value !== '') {
      if (s >= p) { el.textContent = '⚠ سعر الخصم يجب أن يكون أقل من السعر الأصلي'; el.className = 'hint warn'; }
      else { el.innerHTML = `خصم <bdi dir="ltr">${Math.round((1 - s / p) * 100)}%</bdi> · يوفّر العميل ${kwd(p - s)}`; el.className = 'hint ok'; }
    } else { el.textContent = ''; el.className = 'hint'; }
  }
  ['pePrice', 'peSale'].forEach(id => $(id).addEventListener('input', updateOff));

  // ===== SEO =====
  function counters() {
    form.querySelectorAll('[data-count]').forEach(c => {
      const v = $(c.dataset.count).value.length, max = Number(c.dataset.max);
      c.textContent = `${v}/${max}`;
      c.classList.toggle('over', v > max);
    });
  }
  function updateSeo() {
    if (form.hidden) return;
    counters();
    const name = $('peName').value.trim();
    const slug = $('peSlug').value.trim() || slugify($('peNameEn').value || name);
    const title = ($('peMetaTitle').value.trim() || name || 'اسم المنتج') + ' | ' + storeName;
    const descSrc = $('peMetaDesc').value.trim() || $('peShort').value.trim() || (quill ? quill.getText().trim() : '');
    $('serpSite').textContent = storeName;
    $('serpUrl').textContent = `${location.host} › p › ${slug || '…'}`;
    $('serpTitle').textContent = title.length > 62 ? title.slice(0, 60) + '…' : title;
    $('serpDesc').textContent = descSrc ? (descSrc.length > 160 ? descSrc.slice(0, 157) + '…' : descSrc) : 'أضف وصفاً مختصراً أو وصفاً لمحركات البحث ليظهر هنا.';
    const words = quill ? (quill.getText().trim().match(/\S+/g) || []).length : 0;
    const mt = $('peMetaTitle').value.trim() || name, md = $('peMetaDesc').value.trim() || $('peShort').value.trim();
    const checks = [
      [name.length >= 10 && name.length <= 120, 'اسم المنتج واضح (10 إلى 120 حرفاً)'],
      [mt.length >= 20 && mt.length <= 60, 'عنوان Google بين 20 و60 حرفاً'],
      [md.length >= 70 && md.length <= 160, 'وصف Google بين 70 و160 حرفاً'],
      [words >= 80, `وصف المنتج 80 كلمة على الأقل (الحالي ${words})`],
      [images.length > 0, 'صورة واحدة على الأقل'],
      [images.length > 0 && images.every(i => i.alt), 'كل الصور لها نص بديل'],
      [selectedCats.size > 0, 'المنتج في قسم واحد على الأقل'],
      [!!slug && slug.length <= 60, 'رابط قصير وواضح']
    ];
    const ok = checks.filter(c => c[0]).length;
    $('seoCheck').innerHTML = `<li class="seo-score ${ok >= 7 ? 'good' : ok >= 5 ? 'mid' : 'bad'}"><b>${ok}/${checks.length}</b> جاهزية المنتج لمحركات البحث</li>` +
      checks.map(([pass, t]) => `<li class="${pass ? 'pass' : 'fail'}">${pass ? '✓' : '○'} ${esc(t)}</li>`).join('');
  }
  $('peName').addEventListener('input', () => { if (!slugTouched) $('peSlug').placeholder = slugify($('peNameEn').value || $('peName').value) || 'يُنشأ تلقائياً من الاسم'; });
  $('peNameEn').addEventListener('input', () => { if (!slugTouched) $('peSlug').placeholder = slugify($('peNameEn').value || $('peName').value) || 'يُنشأ تلقائياً من الاسم'; });
  $('peSlug').addEventListener('input', () => { slugTouched = !!$('peSlug').value.trim(); });
  $('peSlug').addEventListener('blur', () => { if ($('peSlug').value.trim()) $('peSlug').value = slugify($('peSlug').value); updateSeo(); });

  function markDirty() { if (!form.hidden) dirty = true; }
  // «المنتج الخارق»: أي تعديل = تغييرات غير محفوظة، والقوالب تأخذ صور المنتج ومواصفاته من المحرر
  window.SuperEditor?.configure({
    onChange: markDirty,
    product: () => ({
      id: editingId,
      images: images.map(i => ({ url: i.url })),
      specs: [...$('peSpecs').children].map(li => { const [k, v] = li.querySelectorAll('input'); return { k: k.value.trim(), v: v.value.trim() }; }).filter(s => s.k && s.v)
    })
  });
  form.addEventListener('input', e => {
    e.target.closest('.fld')?.classList.remove('invalid');
    if (e.target.id !== 'peCatQ') markDirty();
    updateSeo();
  });

  // ===== فتح المحرر =====
  async function openEditor(id, preset) {
    if (!form.hidden && dirty && !await confirmBox('تجاهل التغييرات؟', 'لديك تغييرات غير محفوظة.', 'تجاهل التغييرات')) return;
    $('plist').hidden = true;
    form.hidden = false;
    if (pePushed && history.state && history.state.pe) history.replaceState({ pe: 1 }, '', '#products/' + (id || 'new'));
    else { history.pushState({ pe: 1 }, '', '#products/' + (id || 'new')); pePushed = true; }
    window.scrollTo(0, 0);
    $('peMsg').textContent = 'جارٍ التحميل…';
    $('peMsg').className = 'save-msg';
    form.querySelectorAll('.fld.invalid').forEach(f => f.classList.remove('invalid'));
    try {
      await loadRefs(true);
      initEditor();
      if (posReady === null) await (listPromise || loadList(1)).catch(() => {});
      state = preset || (id ? (await Api.get(`admin/products/${id}`)).product : null);
    } catch (e) { $('peMsg').textContent = e.message; $('peMsg').className = 'save-msg err'; return; }
    editingId = state?.id || null;
    fill(state);
    $('peMsg').textContent = '';
    dirty = false;
    $('peName').focus({ preventScroll: true });
  }
  function fill(p) {
    $('peTitle').textContent = p ? `تعديل «${p.name_ar}»` : 'منتج جديد';
    $('peName').value = p?.name_ar || '';
    $('peNameEn').value = p?.name_en || '';
    $('peShort').value = p?.short_description || '';
    $('peHighlights').innerHTML = (p?.highlights?.length ? p.highlights : ['']).map(hlRow).join('');
    $('peSpecs').innerHTML = (p?.specs || []).map(s => specRow(s.k, s.v, s.icon)).join('');
    renderChips();
    if (sourceMode) $('peHtml').click();
    setHtml(p?.description || '');
    images = (p?.images || []).map(i => ({ ...i }));
    renderImages();
    selectedCats = new Set(p?.category_ids || []);
    primaryCat = p?.category_id ?? null;
    $('peCatQ').value = '';
    renderCats();
    $('peBrand').value = p?.brand_id ?? '';
    renderDevs(p);
    $('pePrice').value = p ? p.price : '';
    $('peSale').value = p?.sale_price ?? '';
    $('peStock').value = p ? p.stock_qty : 0;
    $('peLow').value = p ? p.low_stock_threshold : 5;
    $('peSku').value = p?.sku || '';
    $('peWeight').value = p?.weight_kg ?? '';
    fillPos(p);
    fillExt(p);
    OE?.set(p);   // «خيارات المنتج» (js/dashboard-options.js)
    renderImages();
    $('peSlug').value = p?.slug || '';
    slugTouched = !!p;
    $('peSlug').placeholder = 'يُنشأ تلقائياً من الاسم';
    $('peMetaTitle').value = p?.meta_title || '';
    $('peMetaDesc').value = p?.meta_description || '';
    tg('peVisible', p ? p.is_visible : true);
    tg('peFeatured', p ? p.is_featured : false);
    tg('pePreorder', p ? !!p.preorder : false);
    $('pePreNote').value = p?.preorder_note || '';
    $('pePreNoteWrap').hidden = !isOn('pePreorder');
    window.SuperEditor?.set(p?.super);   // «المنتج الخارق» (js/dashboard-super.js)
    window.SpecDesignEditor?.set(p?.spec_design);   // «تصميم المواصفات» للتصميم العصري (js/dashboard-specdesign.js)
    $('peView').hidden = !p;
    if (p) $('peView').href = `/p/${encodeURIComponent(p.slug)}`;
    $('peDup').hidden = !p || !canEdit;
    $('peSave').textContent = p ? 'حفظ التعديلات' : 'إضافة المنتج';
    updateOff();
    updateSeo();
  }
  $('peDup').addEventListener('click', async () => {
    if (dirty && !await confirmBox('تجاهل التغييرات؟', 'احفظ التغييرات أولاً، أو تجاهلها لنسخ المنتج كما هو محفوظ.', 'تجاهل ونسخ')) return;
    try { const r = await Api.post(`admin/products/${editingId}/duplicate`); dirty = false; openEditor(r.product.id, r.product); $('peMsg').textContent = '✓ ' + r.message; $('peMsg').className = 'save-msg ok'; }
    catch (err) { $('peMsg').textContent = err.message; $('peMsg').className = 'save-msg err'; }
  });

  $('pePreorder').addEventListener('click', () => setTimeout(() => { $('pePreNoteWrap').hidden = !isOn('pePreorder'); }));

  // ===== منتج خارجي: للبيع فقط، بدون كمية وتكلفة =====
  const isExt = () => extReady && isOn('peExternal');
  function fillExt(p) {
    if (p && 'is_external' in p) extReady = true;
    $('peExtRow').hidden = !extReady;
    tg('peExternal', !!p?.is_external);
    tg('peExtOn', p?.is_external ? p.stock_qty > 0 : true);
    if (p?.is_external) $('peStock').value = 0;   // الكمية الحقيقية تُكتب لو رجع منتجاً عادياً
    syncExt();
  }
  function syncExt() {
    const on = isExt();
    $('peExtOnRow').hidden = !on;
    ['peStockWrap', 'peLowWrap', 'pePreRow', 'peSvcRow'].forEach(id => { $(id).hidden = on; });
    const opt = !!OE?.active();   // الكمية لكل خيار من بطاقة «خيارات المنتج»
    if (opt) $('peStockWrap').hidden = true;
    $('pePreNoteWrap').hidden = on || !isOn('pePreorder');
    if ($('pePos').hidden) return;
    $('peCostWrap').hidden = on || (state ? !state.sees_cost : !['owner', 'manager'].includes(window.AdminMe?.role));
    $('peAdj').hidden = on || opt || !!state?.is_external || !!state?.option_set;
    $('peGrid').hidden = !state || !canEdit || (opt && !state.option_set);
    if (state) $('peGrid').textContent = state.option_set ? 'باركود كل خيار' : state.options ? `المقاسات والألوان (${state.options + 1})` : 'إضافة مقاسات وألوان';
    if (state?.option_set || opt) $('pePosInfo').hidden = true;   // بعد حفظه منتجاً عادياً
  }
  $('peExternal').addEventListener('click', async () => {
    if (!canEdit) return;
    const on = !isOn('peExternal');
    // تنبيه: المنتج عنده كمية حقيقية ستخرج من المخزون ورأس المال
    if (on && state && !state.is_external && state.stock_qty > 0 &&
      !await confirmBox('تحويله إلى منتج خارجي؟', `عنده ${state.stock_qty} قطعة في المخزون. بعد الحفظ تخرج من المخزون ورأس المال. مبيعاته القديمة تبقى في التقارير كما هي.`, 'تحويل')) return;
    tg('peExternal', on); syncExt(); OE?.external(); markDirty();
  });
  $('peExtOn').addEventListener('click', () => { if (!canEdit) return; tg('peExtOn', !isOn('peExtOn')); if (isOn('peExtOn')) OE?.allOn(); markDirty(); });
  // خيارات المنتج: اللون، الرام، السعة…
  OE?.init({
    canEdit: () => canEdit, confirm: confirmBox, dirty: () => markDirty(), enabled: () => optReady, external: isExt,
    seesCost: () => !$('pePos').hidden && !$('peCostWrap').hidden,
    price: () => $('peSale').value || $('pePrice').value || null, cost: () => $('peCost').value,
    images: () => images, addImages: v => addImages(v), redrawImages: () => renderImages(), onToggle: () => syncExt()
  });
  ['pePrice', 'peSale', 'peCost'].forEach(id => $(id).addEventListener('input', () => OE?.prices()));

  // ===== نقطة البيع: الباركود وسعر المحل والتكلفة وسجل المخزون =====
  let posPreset = null;
  function fillPos(p) {
    const show = posReady === true || (p && 'barcode' in p);
    $('pePos').hidden = !show;
    if (!show) return;
    const pre = !p && posPreset ? posPreset : {};
    $('peBarcode').value = p?.barcode || pre.barcode || '';
    $('peCost').value = p?.cost ?? '';
    $('peCostWrap').hidden = p ? !p.sees_cost : !['owner', 'manager'].includes(window.AdminMe?.role);
    tg('peService', !!p?.is_service);
    tg('peInDash', p ? p.in_dashboard !== false : true);
    tg('peSerial', !!p?.track_serial);
    $('peWarranty').value = p?.warranty_months ?? '';
    // المحجوز للعملاء والقادم في أوامر الشراء والخيارات (مقاسات/ألوان)
    const info = p ? [p.incoming_qty ? `قادم في أوامر الشراء: ${p.incoming_qty}` : '', p.options ? `${p.options + 1} خيارات (مقاسات/ألوان) — الكمية أعلاه للخيار الأساسي` : ''].filter(Boolean) : [];
    $('pePosInfo').textContent = info.join(' · ');
    $('pePosInfo').hidden = !info.length;
    $('peGrid').hidden = !p || !canEdit;
    if (p) { $('peGrid').href = '#pos/grid/' + p.id; $('peGrid').textContent = p.options ? `المقاسات والألوان (${p.options + 1})` : 'إضافة مقاسات وألوان'; }
    $('peStockBox').hidden = !p || !canEdit;
    $('peAdj').open = false; $('peHist').open = false;
    $('peAdjQty').value = ''; $('peAdjNote').value = ''; $('peAdjMsg').textContent = '';
    $('peHistBody').innerHTML = '';
  }
  function posPayload(num) {
    if ($('pePos').hidden) return {};
    const d = { barcode: $('peBarcode').value.trim(), is_service: isOn('peService'), in_dashboard: isOn('peInDash'),
      track_serial: isOn('peSerial'), warranty_months: num($('peWarranty').value) };
    if (!$('peCostWrap').hidden) d.cost = num($('peCost').value);
    return d;
  }
  ['peService', 'peInDash', 'peSerial'].forEach(id => $(id).addEventListener('click', () => { if (!canEdit) return; tg(id, !isOn(id)); markDirty(); }));
  $('peBarGen').addEventListener('click', async () => {
    try { const r = await Api.get('admin/systempos/barcode/new'); $('peBarcode').value = r.barcode; markDirty(); }
    catch (err) { $('peMsg').textContent = err.message; $('peMsg').className = 'save-msg err'; }
  });
  $('peAdjGo').addEventListener('click', async () => {
    const m = $('peAdjMsg');
    const qty = $('peAdjQty').value, note = $('peAdjNote').value.trim();
    if (qty === '' || !note) { m.textContent = 'اكتب الكمية والسبب.'; m.className = 'save-msg err'; return; }
    $('peAdjGo').disabled = true;
    try {
      const r = await Api.post(`admin/systempos/products/${editingId}/stock`, { mode: $('peAdjMode').value, qty: Number(qty), note });
      const q = r.product.stock ?? r.product.stock_qty;
      if (state) state.stock_qty = q;
      $('peStock').value = q;
      $('peAdjQty').value = ''; $('peAdjNote').value = '';
      m.textContent = `✓ ${r.message} الكمية الآن ${q}`; m.className = 'save-msg ok';
      if ($('peHist').open) loadHist();
    } catch (err) { m.textContent = err.message; m.className = 'save-msg err'; }
    finally { $('peAdjGo').disabled = false; }
  });
  const dt = s => s ? new Date(String(s).replace(' ', 'T') + (/[zZ+]/.test(s) ? '' : 'Z')).toLocaleString('ar-KW', { dateStyle: 'medium', timeStyle: 'short' }) : '';
  async function loadHist() {
    const box = $('peHistBody');
    box.innerHTML = '<p class="empty">جارٍ التحميل…</p>';
    try {
      const r = await Api.get(`admin/systempos/products/${editingId}/history`);
      const mv = r.movements.map(x => `<li><div>${esc(x.type_label)}${x.ref ? ` <span dir="ltr">${esc(x.ref)}</span>` : ''}<small>${dt(x.at)}${x.admin ? ' · ' + esc(x.admin) : ''}${x.note && x.note !== x.ref ? ' · ' + esc(x.note) : ''}</small></div><div><b class="${x.change > 0 ? 'pl' : 'mi'}" dir="ltr">${x.change > 0 ? '+' : ''}${x.change}</b><small>الرصيد ${x.after}</small></div></li>`).join('');
      const pr = r.prices.map(x => `<li><div>${esc(x.field_label)}<small>${dt(x.at)} · ${esc(x.source)}${x.admin ? ' · ' + esc(x.admin) : ''}</small></div><div dir="ltr">${x.old != null ? Number(x.old).toFixed(3) : '—'} → <b>${x.new != null ? Number(x.new).toFixed(3) : '—'}</b></div></li>`).join('');
      box.innerHTML = `<h4>حركة المخزون</h4>${mv ? `<ul>${mv}</ul>` : '<p class="empty">لا توجد حركات.</p>'}<h4>تغيّر الأسعار</h4>${pr ? `<ul>${pr}</ul>` : '<p class="empty">لا يوجد تغيير.</p>'}`;
    } catch (err) { box.innerHTML = `<p class="empty">${esc(err.message)}</p>`; }
  }
  $('peHist').addEventListener('toggle', () => { if ($('peHist').open && editingId) loadHist(); });

  // ===== الحفظ =====
  function payload() {
    const num = v => v === '' ? null : Number(v);
    return {
      name_ar: $('peName').value.trim(),
      name_en: $('peNameEn').value.trim(),
      short_description: $('peShort').value.trim(),
      description: getHtml(),
      highlights: [...$('peHighlights').querySelectorAll('input')].map(i => i.value.trim()).filter(Boolean),
      specs: [...$('peSpecs').children].map(li => { const [k, v] = li.querySelectorAll('input'); return { k: k.value.trim(), v: v.value.trim(), ...(ST ? { icon: li.dataset.icon || '' } : {}) }; }).filter(s => s.k && s.v),   // بدون spec-table.js لا يُرسل icon فتبقى المحفوظة
      images: images.map(i => ({ media_id: i.media_id || null, url: i.url, alt: i.alt || null, ...(OE?.get() !== undefined ? { v: i.v || null } : {}) })),
      category_ids: [...selectedCats],
      category_id: primaryCat,
      brand_id: $('peBrand').value ? Number($('peBrand').value) : null,
      ...($('peDevBox').hidden ? {} : { device_ids: [...$('peDevs').querySelectorAll('input:checked')].map(i => Number(i.value)) }),
      price: num($('pePrice').value),
      sale_price: num($('peSale').value),
      stock_qty: OE?.active() ? OE.total() : num($('peStock').value),
      ...(editingId && state ? { stock_seen: state.stock_qty } : {}),   // الكمية عند فتح المحرر (انظر stockWrite في ProductController)
      low_stock_threshold: num($('peLow').value),
      sku: $('peSku').value.trim(),
      weight_kg: num($('peWeight').value),
      slug: $('peSlug').value.trim(),
      meta_title: $('peMetaTitle').value.trim(),
      meta_description: $('peMetaDesc').value.trim(),
      is_visible: isOn('peVisible'),
      is_featured: isOn('peFeatured'),
      preorder: isOn('pePreorder'),
      preorder_note: $('pePreNote').value.trim(),
      ...posPayload(num),
      ...(extReady ? { is_external: isExt(), external_on: isOn('peExtOn') } : {}),
      ...(window.SuperEditor ? { super: SuperEditor.get() } : {}),
      ...(OE?.get() !== undefined ? { option_set: OE.get() } : {}),
      ...(window.SpecDesignEditor ? { spec_design: SpecDesignEditor.get() } : {})
    };
  }
  function fieldError(name, text) {
    const map = { category_ids: '[data-for="category_ids"]', images: '#peImgErr' };
    if (name.startsWith('option_set')) return OE?.error(text) || null;
    if (name.startsWith('images')) { $('peImgErr').textContent = text; return $('peImgErr'); }
    if (name.startsWith('category_ids')) { const e = form.querySelector(map.category_ids); e.textContent = text; e.style.display = 'block'; return e; }
    const input = form.querySelector(`[name="${name.split('.')[0]}"]`);
    const f = input?.closest('.fld');
    if (!f) return null;
    f.classList.add('invalid');
    f.querySelector('.ferr').textContent = text;
    return input;
  }
  form.addEventListener('submit', async e => {
    e.preventDefault();
    if (!canEdit) return;
    form.querySelectorAll('.fld.invalid').forEach(f => f.classList.remove('invalid'));
    $('peImgErr').textContent = '';
    form.querySelector('[data-for="category_ids"]').textContent = '';
    const data = payload();
    const local = [];
    if (!data.name_ar) local.push(['name_ar', 'اكتب اسم المنتج.']);
    if (data.price === null) local.push(['price', 'اكتب سعر المنتج.']);
    if (data.stock_qty === null && !data.is_external) local.push(['stock_qty', 'اكتب الكمية المتوفرة.']);
    if (data.sale_price !== null && data.price !== null && data.sale_price >= data.price) local.push(['sale_price', 'سعر الخصم يجب أن يكون أقل من السعر الأصلي.']);
    if (OE?.check()) local.push(['option_set', OE.check()]);
    if (local.length) {
      const first = local.map(([k, t]) => fieldError(k, t)).find(Boolean);
      first?.focus?.();
      first?.scrollIntoView?.({ block: 'center', behavior: 'smooth' });
      $('peMsg').textContent = local[0][1]; $('peMsg').className = 'save-msg err';
      return;
    }
    const btn = $('peSave'), old = images.flatMap(i => i.was || []);   // القديمة بعد «تبييض وقص»: تُحذف بعد نجاح الحفظ فقط
    btn.disabled = true;
    $('peMsg').textContent = 'جارٍ الحفظ…'; $('peMsg').className = 'save-msg';
    try {
      const r = await Api.post(editingId ? `admin/products/${editingId}` : 'admin/products', data);
      state = r.product;
      editingId = r.product.id;
      dirty = false;
      if (pePushed && history.state && history.state.pe) history.replaceState({ pe: 1 }, '', peHash());
      fill(r.product);
      if (old.length) MediaLibrary.dropOld(old);
      $('peMsg').textContent = '✓ ' + r.message; $('peMsg').className = 'save-msg ok';
    } catch (err) {
      if (err.code === 'stock_changed' && editingId) {
        try { const q = (await Api.get(`admin/products/${editingId}`)).product.stock_qty; if (state) state.stock_qty = q; $('peStock').value = q; } catch (e) { /* */ }
      }
      if (err.code === 'option_stock_changed') OE?.stockChanged(err.key, err.stock);
      const els = Object.entries(err.fields || {}).map(([k, m]) => fieldError(k, m[0])).filter(Boolean);
      els[0]?.focus?.();
      els[0]?.scrollIntoView?.({ block: 'center', behavior: 'smooth' });
      $('peMsg').textContent = err.message; $('peMsg').className = 'save-msg err';
    } finally { btn.disabled = false; }
  });
  // Ctrl/⌘ + S للحفظ
  document.addEventListener('keydown', e => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's' && !form.hidden) { e.preventDefault(); if (!document.querySelector('dialog.icl[open]')) form.requestSubmit(); }
  });

  // ===== الصلاحيات والتحميل =====
  function applyRole(admin) {
    canEdit = admin.role !== 'staff';
    $('pAdd').hidden = !canEdit;
    $('pReadonly').hidden = canEdit;
    $('peSave').hidden = !canEdit;
    if (listLoaded) renderList();
  }
  if (window.AdminMe) applyRole(window.AdminMe);
  document.addEventListener('admin:ready', e => applyRole(e.detail));
  Api.get('settings/public').then(s => { storeName = s.store_name || storeName; }).catch(() => {});
  async function enter() {
    // فلتر قادم من نقطة البيع (منخفض/نافد/بدون تكلفة…)
    let f = null;
    try { f = sessionStorage.getItem('p-filter'); sessionStorage.removeItem('p-filter'); } catch (e) {}
    if (f !== null) {
      ['pQ', 'pCat', 'pBrand', 'pStatus', 'pStock', 'pSeo', 'pPos'].forEach(id => { $(id).value = ''; });
      if (f === 'low' || f === 'out') $('pStock').value = f; else if (f === 'no_desc') $('pSeo').value = f; else if (f) $('pPos').value = f;
    }
    if (!form.hidden) { showList(); return; }
    const lp = loadList(1);
    try { await loadRefs(); } catch (e) { /* الفلاتر تبقى فارغة */ }
    return lp;
  }
  document.addEventListener('dash:view', e => { if (e.detail === 'products') enter(); });
  // رابط مباشر: #products/new أو #products/<id> (من نقطة البيع: منتج جديد بباركود ممسوح)
  document.addEventListener('dash:open', e => {
    if (e.detail.view !== 'products') return;
    const id = e.detail.id === 'new' ? null : parseInt(e.detail.id, 10);
    if (id === null || id > 0) {
      try { posPreset = JSON.parse(sessionStorage.getItem('pe-preset') || 'null'); sessionStorage.removeItem('pe-preset'); } catch (err) { posPreset = null; }
      history.replaceState(null, '', '#products');
      openEditor(id).finally(() => { posPreset = null; });
    }
  });
  if (!$('products').hidden) enter();
})();
