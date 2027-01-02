// لوحة التحكم: واجهة المتجر ← صفوف صفحة المنتج (يشترون أيضاً، الأكثر مبيعاً، من نفس القسم...)
// إضافة صف، ترتيب بالسحب، إخفاء، حذف، وصف «منتجات أختارها بنفسي» مع البحث عن المنتجات
(function () {
  const $ = id => document.getElementById(id);
  if (!$('ppList')) return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const GRIP = '<svg viewBox="0 0 24 24"><circle cx="9" cy="6" r="1.6"/><circle cx="15" cy="6" r="1.6"/><circle cx="9" cy="12" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="9" cy="18" r="1.6"/><circle cx="15" cy="18" r="1.6"/></svg>';
  const HINT = {
    also_bought: 'منتجات طلبها العملاء مع هذا المنتج في نفس الطلب. إذا لا توجد طلبات بعد: من نفس القسم ثم الأكثر مبيعاً.',
    best_sellers: 'حسب الكميات المباعة في الطلبات (آخر 6 أشهر، بدون الملغاة).',
    same_category: 'منتجات من نفس أقسام المنتج.',
    same_brand: 'منتجات من نفس العلامة التجارية.',
    new_arrivals: 'أحدث المنتجات المضافة.',
    on_sale: 'المنتجات التي لها سعر قبل الخصم.',
    manual: 'تختار المنتجات بنفسك وترتيبها.'
  };
  let blocks = [], types = {}, products = {}, canEdit = true, loaded = false, dirty = false;

  // شكل بطاقات المنتجات لكل صف (نفس أشكال أقسام الرئيسية؛ القائمة من dashboard-home.js)
  const styles = () => window.ProductStyles || [['classic', 'كلاسيكي (الحالي)']];
  const styleName = v => (styles().find(x => x[0] === (v || 'classic')) || ['', v])[1];
  let styleFor = -1;
  function openStyles(i) {
    styleFor = i;
    $('ppStyles').innerHTML = styles().map(([v, t], k) => `<label class="psx"><input type="radio" name="ppstyle" value="${v}"${v === (blocks[i].style || 'classic') ? ' checked' : ''}><img src="images/ps/${v}.webp?v=2" alt="" loading="lazy" width="480" height="468"><span>${k ? k + '. ' : ''}${esc(t)}</span></label>`).join('');
    $('ppStyleTitle').textContent = `شكل بطاقات «${blocks[i].title || types[blocks[i].type] || ''}»`;
    $('ppStyleDlg').showModal();
    $('ppStyles').querySelector('input:checked')?.closest('.psx').scrollIntoView({ block: 'center' });
  }
  $('ppStyleDlg').querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => $('ppStyleDlg').close()));
  $('ppStyleForm').addEventListener('submit', e => {
    e.preventDefault();
    const v = $('ppStyles').querySelector('input:checked')?.value || 'classic';
    if (blocks[styleFor] && blocks[styleFor].style !== v) { blocks[styleFor].style = v; render(); changed(); }
    $('ppStyleDlg').close();
  });

  function msg(t, type) { $('ppMsg').textContent = t || ''; $('ppMsg').className = 'save-msg ' + (type || ''); }
  function changed() { dirty = true; msg('لديك تغييرات غير محفوظة.'); }

  function render() {
    $('ppEmpty').hidden = blocks.length > 0;
    $('ppList').innerHTML = blocks.map((b, i) => `
      <li data-i="${i}" class="${b.enabled ? '' : 'off'}">
        <div class="pp-top">
          ${canEdit ? `<button type="button" class="grip" aria-label="اسحب لتغيير ترتيب الصف" title="اسحب للأعلى أو للأسفل">${GRIP}</button>` : ''}
          <span class="pp-n">${i + 1}</span>
          <span class="pp-type">${esc(types[b.type] || b.type)}</span>
          <input class="fi pp-title" data-f="title" value="${esc(b.title)}" maxlength="60" placeholder="${esc(types[b.type] || '')}" aria-label="عنوان الصف"${canEdit ? '' : ' disabled'}>
          <select class="fi pp-layout" data-f="layout" aria-label="طريقة العرض"${canEdit ? '' : ' disabled'}>
            <option value="scroll"${b.layout === 'scroll' ? ' selected' : ''}>متحرك</option>
            <option value="grid"${b.layout === 'grid' ? ' selected' : ''}>ثابت (شبكة)</option>
          </select>
          <label class="pp-limit" title="عرض الصف في الجوال والتابلت"><small>العرض</small><select class="fi pp-width" data-f="width"${canEdit ? '' : ' disabled'}>
            <option value="box">Box</option>
            <option value="full"${b.width === 'full' ? ' selected' : ''}>Full width</option>
          </select></label>
          ${b.type === 'manual' ? '' : `<label class="pp-limit"><small>العدد</small><input class="fi ltr" type="number" min="2" max="24" data-f="limit" value="${b.limit}"${canEdit ? '' : ' disabled'}></label>`}
          <button type="button" class="pp-style" data-act="style" title="تغيير شكل بطاقات المنتجات"${canEdit ? '' : ' disabled'}><img src="images/ps/${esc(b.style || 'classic')}.webp?v=2" alt="" width="48" height="47"><span><small>الشكل</small>${esc(styleName(b.style))}</span></button>
          <button type="button" class="tg${b.enabled ? ' on' : ''}" role="switch" aria-checked="${b.enabled}" data-act="toggle" aria-label="إظهار الصف"${canEdit ? '' : ' disabled'}></button>
          ${canEdit ? '<button type="button" class="cbtn danger" data-act="del" aria-label="حذف الصف" title="حذف">✕</button>' : ''}
        </div>
        <small class="pp-hint">${esc(HINT[b.type] || '')}</small>
        ${b.type === 'manual' ? `
        <div class="pp-manual">
          <div class="pp-chips">${(b.product_ids || []).map(id => { const p = products[id]; return `<span class="pp-chip">${p && p.image ? `<img src="${esc(p.image)}" alt="">` : ''}${esc(p ? p.name : 'منتج #' + id)}${canEdit ? `<button type="button" data-rm="${id}" aria-label="إزالة">✕</button>` : ''}</span>`; }).join('') || '<small class="mut">لم تختر منتجات بعد.</small>'}</div>
          ${canEdit ? `<div class="oe-search"><input class="fi" type="search" data-q placeholder="ابحث عن منتج لإضافته لهذا الصف" autocomplete="off" aria-label="بحث عن منتج"><div class="oe-results" hidden></div></div>` : ''}
        </div>` : ''}
      </li>`).join('');
  }

  async function load() {
    if (loaded && dirty) return;
    try {
      const r = await Api.get('admin/product-page');
      blocks = r.blocks; types = r.types; products = r.products || {};
      $('ppType').innerHTML = Object.entries(types).map(([k, t]) => `<option value="${k}">${esc(t)}</option>`).join('');
      loaded = true; dirty = false; render(); msg('');
    } catch (e) { msg(e.message, 'err'); }
  }

  $('ppAdd').addEventListener('click', () => {
    if (!canEdit) return;
    const type = $('ppType').value;
    blocks.push({ id: '', type, title: types[type], layout: 'scroll', limit: 10, enabled: true, style: 'classic', width: 'box', product_ids: [] });
    render(); changed();
    $('ppList').lastElementChild?.scrollIntoView({ behavior: 'smooth', block: 'center' });
  });
  $('ppList').addEventListener('input', e => {
    const li = e.target.closest('[data-i]'), f = e.target.dataset.f;
    if (!li || !f) return;
    blocks[+li.dataset.i][f] = f === 'limit' ? parseInt(e.target.value, 10) || 10 : e.target.value;
    changed();
  });
  $('ppList').addEventListener('change', e => { if (e.target.dataset.f === 'layout') { blocks[+e.target.closest('[data-i]').dataset.i].layout = e.target.value; changed(); } });
  $('ppList').addEventListener('click', e => {
    const li = e.target.closest('[data-i]'); if (!li || !canEdit) return;
    const b = blocks[+li.dataset.i];
    const act = e.target.closest('[data-act]')?.dataset.act;
    if (act === 'style') { openStyles(+li.dataset.i); return; }
    if (act === 'toggle') { b.enabled = !b.enabled; render(); changed(); }
    if (act === 'del' && confirm(`حذف صف «${b.title || types[b.type]}»؟`)) { blocks.splice(+li.dataset.i, 1); render(); changed(); }
    const rm = e.target.closest('[data-rm]');
    if (rm) { b.product_ids = b.product_ids.filter(x => x !== +rm.dataset.rm); render(); changed(); }
    const pick = e.target.closest('.oe-results [data-pid]');
    if (pick) {
      const id = +pick.dataset.pid;
      products[id] = JSON.parse(pick.dataset.p);
      if (!b.product_ids.includes(id)) b.product_ids.push(id);
      render(); changed();
      $('ppList').querySelector(`[data-i="${li.dataset.i}"] [data-q]`)?.focus();
    }
  });
  // البحث عن منتج داخل صف «منتجات أختارها بنفسي»
  let qt = null;
  $('ppList').addEventListener('input', e => {
    if (!e.target.matches('[data-q]')) return;
    const box = e.target.nextElementSibling, q = e.target.value.trim();
    clearTimeout(qt);
    if (!q) { box.hidden = true; return; }
    qt = setTimeout(async () => {
      try {
        const r = await Api.get('admin/orders/products?q=' + encodeURIComponent(q));
        const list = r.products.filter((p, k, l) => l.findIndex(o => o.product_id === p.product_id) === k);   // منتج له خيارات: سطر واحد
        box.innerHTML = list.length ? list.map(p => `<button type="button" data-pid="${p.product_id}" data-p="${esc(JSON.stringify({ id: p.product_id, name: p.name, image: p.image }))}">
          <span class="or-img">${p.image ? `<img src="${esc(p.image)}" alt="">` : ''}</span><span><b>${esc(p.name)}</b><small dir="ltr">${esc(p.sku)}</small></span><span class="oe-r-meta">${p.visible ? '' : '<small class="or-warn">مخفي</small>'}</span></button>`).join('') : '<p class="note">لا توجد نتائج</p>';
        box.hidden = false;
      } catch (err) { box.hidden = true; }
    }, 250);
  });

  $('ppSave').addEventListener('click', async () => {
    if (!loaded) return;   // قبل وصول الصفوف: الحفظ يمسحها
    if (!canEdit) return;
    const btn = $('ppSave'); btn.disabled = true; msg('جارٍ الحفظ…');
    try {
      const r = await Api.put('admin/product-page', { blocks: blocks.map(b => ({ id: b.id || null, type: b.type, title: b.title, layout: b.layout, limit: Math.max(2, Math.min(24, parseInt(b.limit, 10) || 10)), enabled: !!b.enabled, style: b.style || 'classic', width: b.width || 'box', product_ids: b.product_ids || [] })) });
      blocks = r.blocks; products = r.products || {}; dirty = false; render();
      msg('✓ ' + r.message, 'ok');
    } catch (err) {
      msg(err.fields ? Object.values(err.fields).map(v => [].concat(v)[0])[0] : err.message, 'err');
    } finally { btn.disabled = !canEdit; }
  });

  Sortable.attach($('ppList'), {
    handle: '.grip',
    onDrop(items) { blocks = items.map(li => blocks[+li.dataset.i]); render(); changed(); }
  });

  function applyRole(admin) {
    canEdit = admin.role !== 'staff';
    $('ppAdd').hidden = $('ppType').hidden = $('ppSave').hidden = !canEdit;
    if (loaded) render();
  }
  if (window.AdminMe) applyRole(window.AdminMe);
  document.addEventListener('admin:ready', e => applyRole(e.detail));
  document.addEventListener('dash:view', e => { if (e.detail === 'storefront') load(); });
  if (/^#storefront(\/|$)/.test(location.hash)) load();   // ومعه ‎#storefront/width و ‎/other
})();
