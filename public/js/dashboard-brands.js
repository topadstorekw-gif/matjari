// لوحة التحكم: العلامات التجارية — إضافة وتعديل وشعار من مكتبة الوسائط، إظهار وإخفاء، ترتيب، وتحديد جماعي
(function () {
  const $ = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const word = n => n === 1 ? 'علامة واحدة' : n === 2 ? 'علامتين' : (n % 100 >= 3 && n % 100 <= 10) ? `${n} علامات` : `${n} علامة`;
  const list = $('brList'), dlg = $('brDlg'), delDlg = $('brDel'), form = $('brForm');
  let brands = [], loaded = false, loading = false, canEdit = true;
  let editing = null, pickedMedia = null, removeImage = false, deleting = null;
  const checked = new Set();
  const ICON = {
    up: '<svg viewBox="0 0 24 24"><path d="m6 15 6-6 6 6"/></svg>',
    down: '<svg viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></svg>',
    edit: '<svg viewBox="0 0 24 24"><path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/></svg>',
    del: '<svg viewBox="0 0 24 24"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/></svg>',
    img: '<svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 17-5-5-9 8"/></svg>'
  };

  function msg(t, type) { const m = $('brMsg'); m.textContent = t; m.className = 'save-msg ' + (type || ''); }
  async function load(force) {
    if ((loaded && !force) || loading) return;
    loading = true;
    if (!loaded) msg('جارٍ تحميل العلامات…');
    try {
      brands = (await Api.get('admin/brands')).brands;
      loaded = true;
      msg('');
      render();
    } catch (e) { msg(e.message, 'err'); }
    finally { loading = false; }
  }

  function render() {
    const q = $('brQ').value.trim().toLowerCase();
    const shown = q ? brands.filter(b => (b.name + ' ' + b.name_ar).toLowerCase().includes(q)) : brands;
    list.innerHTML = shown.map(b => {
      const i = brands.indexOf(b);
      return `<li data-id="${b.id}" class="${b.is_active ? '' : 'off'}">
        <div class="crow${checked.has(b.id) ? ' sel' : ''}" style="--d:0">
          ${canEdit ? `<label class="cchk"><input type="checkbox" data-chk="${b.id}"${checked.has(b.id) ? ' checked' : ''} aria-label="تحديد ${esc(b.name_ar)}"></label>` : ''}
          <span class="thumb cthumb brthumb" style="--c:${esc(b.color || 'transparent')}">${b.logo ? `<img src="${esc(b.logo)}" alt="" loading="lazy">` : ICON.img}</span>
          <div class="cname">
            <b>${esc(b.name_ar || b.name)} <span class="br-en" dir="ltr">${esc(b.name)}</span></b>
            <small>${b.description ? esc(b.description) + ' · ' : ''}${b.products} ${b.products === 1 ? 'منتج' : 'منتجات'}${b.is_active ? '' : ' · <em>مخفية</em>'}</small>
          </div>
          <div class="cact">
            <button type="button" class="tg${b.is_active ? ' on' : ''}" role="switch" aria-checked="${b.is_active}" data-act="active" aria-label="إظهار ${esc(b.name_ar)} في المتجر"${canEdit ? '' : ' disabled'}></button>
            ${canEdit ? `
            <button type="button" class="cbtn" data-act="up" aria-label="تحريك للأعلى"${i === 0 || q ? ' disabled' : ''}>${ICON.up}</button>
            <button type="button" class="cbtn" data-act="down" aria-label="تحريك للأسفل"${i === brands.length - 1 || q ? ' disabled' : ''}>${ICON.down}</button>
            <button type="button" class="cbtn" data-act="edit" aria-label="تعديل ${esc(b.name_ar)}">${ICON.edit}</button>
            <button type="button" class="cbtn danger" data-act="del" aria-label="حذف ${esc(b.name_ar)}">${ICON.del}</button>` : ''}
          </div>
        </div>
      </li>`;
    }).join('') || (q ? `<li class="cat-none">لا توجد علامة باسم «${esc(q)}»</li>` : '');
    const hidden = brands.filter(b => !b.is_active).length;
    $('brSum').textContent = brands.length ? `${word(brands.length)}${hidden ? ` · ${hidden} مخفية` : ''}` : '';
    $('brEmpty').hidden = brands.length > 0;
    renderBulk();
  }

  // ===== التحديد الجماعي =====
  function renderBulk() {
    [...checked].forEach(id => { if (!brands.find(b => b.id === id)) checked.delete(id); });
    const n = checked.size, all = $('brAll');
    all.checked = n > 0 && n === brands.length;
    all.indeterminate = n > 0 && n < brands.length;
    $('brAllLbl').textContent = n && n === brands.length ? 'إلغاء تحديد الكل' : 'تحديد الكل';
    $('brBulk').hidden = !n;
    $('brBulkN').textContent = n ? `تم تحديد ${word(n)}` : '';
    all.closest('.cat-all-chk').hidden = !canEdit || !brands.length;
  }
  $('brAll').addEventListener('change', e => { if (e.target.checked) brands.forEach(b => checked.add(b.id)); else checked.clear(); render(); });
  $('brBulkClear').addEventListener('click', () => { checked.clear(); render(); });
  list.addEventListener('change', e => {
    const c = e.target.closest('[data-chk]');
    if (!c) return;
    const id = Number(c.dataset.chk);
    c.checked ? checked.add(id) : checked.delete(id);
    c.closest('.crow').classList.toggle('sel', c.checked);
    renderBulk();
  });
  let bulkIds = null;
  async function runBulk(action, ids, btn) {
    if (btn) btn.disabled = true;
    try {
      const r = await Api.post('admin/brands/bulk', { action, ids });
      checked.clear();
      await load(true);
      msg('✓ ' + r.message, 'ok');
    } catch (err) { msg(err.message, 'err'); }
    finally { if (btn) btn.disabled = false; }
  }
  document.querySelectorAll('[data-brbulk]').forEach(b => b.addEventListener('click', () => {
    const action = b.dataset.brbulk, ids = [...checked];
    if (action !== 'delete') return runBulk(action, ids, b);
    bulkIds = ids;
    deleting = null;
    const products = ids.reduce((a, id) => a + (brands.find(x => x.id === id)?.products || 0), 0);
    $('brDelTitle').textContent = `حذف ${word(ids.length)}؟`;
    $('brDelText').textContent = (ids.length <= 8 ? ids.map(id => `«${brands.find(x => x.id === id).name_ar}»`).join('، ') + '. ' : '')
      + (products ? `${products} ${products === 1 ? 'منتج سيبقى' : 'منتجات ستبقى'} في المتجر بدون علامة. ` : '') + 'لا يمكن التراجع.';
    $('brDelOk').textContent = `نعم، احذف ${word(ids.length)}`;
    delDlg.showModal();
    delDlg.querySelector('[data-close]').focus();
  }));

  // ===== أزرار كل صف =====
  list.addEventListener('click', async e => {
    const b = e.target.closest('[data-act]');
    if (!b || b.disabled || !canEdit) return;
    const br = brands.find(x => x.id === Number(b.closest('li').dataset.id));
    const act = b.dataset.act;
    if (act === 'edit') openForm(br);
    if (act === 'del') {
      deleting = br; bulkIds = null;
      $('brDelTitle').textContent = `حذف «${br.name_ar || br.name}»؟`;
      $('brDelText').textContent = (br.products ? `${br.products} ${br.products === 1 ? 'منتج سيبقى' : 'منتجات ستبقى'} في المتجر بدون علامة. ` : '') + 'لا يمكن التراجع. الشعار يبقى في مكتبة الوسائط.';
      $('brDelOk').textContent = 'نعم، احذف';
      delDlg.showModal();
      delDlg.querySelector('[data-close]').focus();
    }
    if (act === 'active') {
      b.disabled = true;
      try {
        const r = await Api.patch(`admin/brands/${br.id}/active`, { is_active: !br.is_active });
        Object.assign(br, r.brand);
        render();
        msg('✓ ' + r.message, 'ok');
      } catch (err) { msg(err.message, 'err'); b.disabled = false; }
    }
    if (act === 'up' || act === 'down') {
      b.disabled = true;
      try {
        brands = (await Api.post(`admin/brands/${br.id}/move`, { dir: act })).brands;
        render();
        list.querySelector(`li[data-id="${br.id}"] [data-act="${act}"]:not(:disabled)`)?.focus();
      } catch (err) { msg(err.message, 'err'); }
    }
  });
  $('brDelOk').addEventListener('click', async () => {
    const btn = $('brDelOk');
    if (bulkIds) { const ids = bulkIds; bulkIds = null; delDlg.close(); return runBulk('delete', ids, btn); }
    btn.disabled = true;
    try {
      const r = await Api.del(`admin/brands/${deleting.id}`);
      delDlg.close();
      await load(true);
      msg('✓ ' + r.message, 'ok');
    } catch (err) { msg(err.message, 'err'); delDlg.close(); }
    finally { btn.disabled = false; }
  });
  $('brQ').addEventListener('input', render);

  // ===== نموذج الإضافة والتعديل =====
  function setPreview(src, alt) {
    $('brImgPrev').hidden = !src;
    $('brImgHint').hidden = !!src;
    $('brImgRemove').hidden = !src;
    if (src) $('brImgPrev').src = src; else $('brImgPrev').removeAttribute('src');
    $('brImgAlt').textContent = src && alt !== undefined ? (alt ? `النص البديل: ${alt}` : '⚠ هذا الشعار بدون نص بديل. أضفه من مكتبة الوسائط.') : 'يفضّل شعار مربع بخلفية بيضاء أو شفافة';
    $('brImgAlt').classList.toggle('warn', !!src && alt === null);
  }
  function setColor(v) {
    const ok = /^#[0-9a-f]{6}$/i.test(v || '');
    $('brColor').value = ok ? v : '#232f3e';
    $('brColorHex').value = ok ? v : '';
  }
  $('brColor').addEventListener('input', e => { $('brColorHex').value = e.target.value; });
  $('brColorHex').addEventListener('input', e => { if (/^#[0-9a-f]{6}$/i.test(e.target.value)) $('brColor').value = e.target.value; });

  // معاينة نتيجة جوجل للعلامة
  const brSeo = SeoBox.attach({
    box: $('brSeo'), title: $('brMetaT'), desc: $('brMetaD'), watch: [$('brNameAr'), $('brName'), $('brDesc'), $('brSlug')],
    url: () => `${location.host} › b › ${$('brSlug').value.trim() || ($('brName').value.trim().toLowerCase().replace(/\s+/g, '-') || 'رابط-العلامة')}`,
    fallbackTitle: () => 'منتجات ' + ($('brNameAr').value.trim() || $('brName').value.trim() || 'العلامة'), suffix: () => ' | ' + SeoBox.storeName(),
    fallbackDesc: () => $('brDesc').value.trim() || `منتجات ${$('brNameAr').value.trim() || $('brName').value.trim() || 'العلامة'} الأصلية من ${SeoBox.storeName()}. توصيل سريع والدفع عند الاستلام.`
  });

  function openForm(b) {
    editing = b || null;
    pickedMedia = null; removeImage = false;
    form.querySelectorAll('.fld.invalid').forEach(f => f.classList.remove('invalid'));
    $('brImgErr').textContent = '';
    $('brDlgTitle').textContent = b ? `تعديل «${b.name_ar || b.name}»` : 'علامة تجارية جديدة';
    $('brNameAr').value = b?.name_ar || '';
    $('brName').value = b?.name || '';
    $('brDesc').value = b?.description || '';
    $('brSlug').value = b?.slug || '';
    $('brMetaT').value = b?.meta_title || '';
    $('brMetaD').value = b?.meta_description || '';
    $('brSeo').open = !!(b?.meta_title || b?.meta_description);
    brSeo.update();
    setColor(b?.color);
    const on = b ? b.is_active : true;
    $('brActive').classList.toggle('on', on);
    $('brActive').setAttribute('aria-checked', on);
    setPreview(b?.logo || null, b?.media_id ? (b.logo_alt ?? null) : undefined);
    $('brFormMsg').textContent = '';
    $('brSave').textContent = b ? 'حفظ التعديلات' : 'إضافة العلامة';
    dlg.showModal();
    $('brNameAr').focus();
  }
  $('brAdd').addEventListener('click', () => openForm(null));
  $('brActive').addEventListener('click', e => {
    const on = e.currentTarget.getAttribute('aria-checked') !== 'true';
    e.currentTarget.classList.toggle('on', on);
    e.currentTarget.setAttribute('aria-checked', on);
  });
  async function chooseLogo() {
    const name = $('brNameAr').value.trim() || $('brName').value.trim();
    const f = await MediaLibrary.pick({ title: `شعار العلامة${name ? ` «${name}»` : ''}` });
    if (!f) return;
    pickedMedia = f; removeImage = false;
    setPreview(f.thumb, f.alt || null);
  }
  $('brPick').addEventListener('click', chooseLogo);
  $('brDrop').addEventListener('click', chooseLogo);
  $('brImgRemove').addEventListener('click', () => { pickedMedia = null; removeImage = !!editing?.logo; setPreview(null); });
  [dlg, delDlg].forEach(d => {
    d.addEventListener('click', e => { if (e.target === d) d.close(); });
    d.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => d.close()));
  });
  form.addEventListener('input', e => e.target.closest('.fld')?.classList.remove('invalid'));

  form.addEventListener('submit', async e => {
    e.preventDefault();
    form.querySelectorAll('.fld.invalid').forEach(f => f.classList.remove('invalid'));
    const need = [['brNameAr', 'اكتب اسم العلامة بالعربي.'], ['brName', 'اكتب اسم العلامة بالإنجليزي.']].filter(([id]) => !$(id).value.trim());
    if (need.length) {
      need.forEach(([id, m]) => { const f = $(id).closest('.fld'); f.classList.add('invalid'); f.querySelector('.ferr').textContent = m; });
      $(need[0][0]).focus();
      return;
    }
    const hex = $('brColorHex').value.trim();
    const payload = {
      name_ar: $('brNameAr').value.trim(),
      name: $('brName').value.trim(),
      description: $('brDesc').value.trim(),
      slug: $('brSlug').value.trim(),
      meta_title: $('brMetaT').value.trim(),
      meta_description: $('brMetaD').value.trim(),
      color: /^#[0-9a-f]{6}$/i.test(hex) ? hex : '',
      is_active: $('brActive').getAttribute('aria-checked') === 'true'
    };
    if (pickedMedia) payload.media_id = pickedMedia.id;
    if (removeImage) payload.remove_image = true;
    const btn = $('brSave');
    btn.disabled = true;
    $('brFormMsg').textContent = 'جارٍ الحفظ…';
    $('brFormMsg').className = 'save-msg';
    try {
      const r = await Api.post(editing ? `admin/brands/${editing.id}` : 'admin/brands', payload);
      await load(true);
      dlg.close();
      msg('✓ ' + r.message, 'ok');
      const li = list.querySelector(`li[data-id="${r.brand.id}"]`);
      li?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      li?.classList.add('flash');
    } catch (err) {
      Object.entries(err.fields || {}).forEach(([k, m]) => {
        if (k === 'media_id') { $('brImgErr').textContent = m[0]; return; }
        const f = (k === 'color' ? $('brColorHex') : form.querySelector(`[name="${k}"]`))?.closest('.fld');
        if (f) { f.classList.add('invalid'); f.querySelector('.ferr').textContent = m[0]; }
      });
      $('brFormMsg').textContent = err.message;
      $('brFormMsg').className = 'save-msg err';
    } finally { btn.disabled = false; }
  });

  // ===== واجهة المتجر ← العلامات التجارية: تحديد ما يظهر في الرئيسية وترتيبه (يُحفظ مباشرة) =====
  const hbDlg = $('hbDlg'), hbList = $('hbList');
  let hb = [], hbSaving = false, hbDirty = false;   // hb: المحددة أولاً بترتيبها ثم الباقي
  const hbMsg = (t, type) => { const m = $('hbMsg'); m.textContent = t; m.className = 'save-msg ' + (type || ''); };
  const hbSet = () => { hb = [...brands.filter(b => b.home), ...brands.filter(b => !b.home)]; };
  function hbDraw() {
    const n = hb.filter(b => b.home).length;
    $('hbSum').textContent = n ? `${word(n)} من ${hb.length} تظهر في الرئيسية` : 'ما حددت أي علامة: قسم العلامات لا يظهر في الرئيسية';
    hbList.innerHTML = hb.map((b, i) => `<li data-id="${b.id}" class="hb-row${b.home ? ' on' : ''}">
      <label class="hb-pick"><input type="checkbox" data-hb="pick"${b.home ? ' checked' : ''}>
        <span class="hb-n">${b.home ? i + 1 : ''}</span>
        <span class="thumb brthumb hb-logo" style="--c:${esc(b.color || 'transparent')}">${b.logo ? `<img src="${esc(b.logo)}" alt="" loading="lazy">` : ICON.img}</span>
        <span class="hb-name"><b>${esc(b.name_ar || b.name)}</b><small>${esc(b.name)} · ${b.products} ${b.products === 1 ? 'منتج' : 'منتجات'}${b.is_active ? '' : ' · <em>مخفية، لا تظهر حتى تشغّلها من صفحة العلامات</em>'}</small></span>
      </label>
      ${b.home ? `<button type="button" class="cbtn" data-hb="up" aria-label="رفع ${esc(b.name_ar)}" title="رفع"${i === 0 ? ' disabled' : ''}>${ICON.up}</button>
      <button type="button" class="cbtn" data-hb="down" aria-label="تنزيل ${esc(b.name_ar)}" title="تنزيل"${i === n - 1 ? ' disabled' : ''}>${ICON.down}</button>` : ''}
    </li>`).join('') || '<li class="cat-none">لا توجد علامات بعد. أضفها من صفحة العلامات التجارية.</li>';
  }
  async function hbSave() {
    hbDirty = true;
    if (hbSaving) return;   // الحفظ الجاري يعيد الإرسال بآخر حالة
    hbSaving = true;
    hbMsg('جارٍ الحفظ…');
    try {
      while (hbDirty) {
        hbDirty = false;
        brands = (await Api.put('admin/brands/home', { ids: hb.filter(b => b.home).map(b => b.id) })).brands;
      }
      loaded = true;
      render();
      hbMsg('✓ تم الحفظ', 'ok');
    } catch (err) {
      hbDirty = false;
      await load(true);
      hbSet(); hbDraw();
      hbMsg(err.message, 'err');
    } finally { hbSaving = false; }
  }
  // شكل القسم: نفسه في رئيسية المتجر ورئيسية التطبيق، ويُحفظ أول ما يُضغط
  const HB_STYLES = [['classic', 'الشكل الأصلي'], ['posters', '1. بطاقات بالسحب'], ['mosaic', '2. فسيفساء'], ['wide', '3. بطاقات عريضة']];
  let hbStyle = 'classic', hbStyleSaving = false, hbStyleReady = false, hbStyleSeq = 0;   // Ready: وصل الشكل المحفوظ، Seq: عدد مرات الحفظ
  $('hbStyles').innerHTML = HB_STYLES.map(([v, t]) => `<label class="psx"><input type="radio" name="hbstyle" value="${v}"><img src="images/br/${v}.webp?v=1" alt="" loading="lazy" width="480" height="300"><span>${t}</span></label>`).join('');
  const hbStyleDraw = () => $('hbStyles').querySelectorAll('input').forEach(x => { x.checked = x.value === hbStyle; x.disabled = !canEdit || !hbStyleReady; });
  hbStyleDraw();   // مقفلة حتى يصل الشكل المحفوظ
  $('hbStyles').addEventListener('change', async () => {
    if (hbStyleSaving) return;   // الحفظ الجاري يعيد الإرسال بآخر اختيار
    hbStyleSaving = true;
    hbStyleSeq++;
    hbMsg('جارٍ الحفظ…');
    const picked = () => $('hbStyles').querySelector('input:checked')?.value || hbStyle;
    try {
      while (picked() !== hbStyle) hbStyle = (await Api.put('admin/brands/home-style', { style: picked() })).home_style;
      hbMsg('✓ تغيّر الشكل في المتجر والتطبيق', 'ok');
    } catch (err) { hbStyleDraw(); hbMsg(err.message, 'err'); }
    finally { hbStyleSaving = false; hbStyleSeq++; }
  });
  document.addEventListener('home:brands', async () => {
    hbList.innerHTML = '';
    $('hbSum').textContent = '';
    hbMsg('جارٍ تحميل العلامات…');
    if (!hbDlg.open) hbDlg.showModal();
    try {
      if (!hbSaving) {
        const seq = hbStyleSeq, r = await Api.get('admin/brands');
        brands = r.brands; loaded = true; render(); hbSet();
        if (!hbStyleSaving && seq === hbStyleSeq) hbStyle = r.home_style || 'classic';   // تغيّر أثناء التحميل: الأحدث يبقى
        hbStyleReady = true;
      }
      if (!hbStyleSaving) hbStyleDraw();
      hbMsg('');
      hbDraw();
    } catch (err) { hbMsg(err.message, 'err'); }
  });
  hbDlg.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => hbDlg.close()));
  hbList.addEventListener('change', e => {
    if (e.target.dataset.hb !== 'pick') return;
    const id = Number(e.target.closest('li').dataset.id), b = hb.find(x => x.id === id);
    hb = hb.filter(x => x !== b);
    hb.splice(hb.filter(x => x.home).length, 0, b);   // آخر المحددة، أو أول غير المحددة
    b.home = e.target.checked;
    hbDraw();
    hbList.querySelector(`li[data-id="${id}"] input`)?.focus();
    hbSave();
  });
  hbList.addEventListener('click', e => {
    const btn = e.target.closest('button[data-hb]');
    if (!btn || btn.disabled) return;
    const id = Number(btn.closest('li').dataset.id), i = hb.findIndex(x => x.id === id), j = btn.dataset.hb === 'up' ? i - 1 : i + 1;
    if (!hb[j]?.home) return;
    [hb[i], hb[j]] = [hb[j], hb[i]];
    hbDraw();
    const li = hbList.querySelector(`li[data-id="${id}"]`);
    (li.querySelector(`[data-hb="${btn.dataset.hb}"]:not(:disabled)`) || li.querySelector('button:not(:disabled)'))?.focus();
    hbSave();
  });

  // ===== الصلاحيات والتحميل =====
  function applyRole(admin) {
    canEdit = admin.role !== 'staff';
    $('brAdd').hidden = !canEdit;
    $('brReadonly').hidden = canEdit;
    if (loaded) render();
  }
  if (window.AdminMe) applyRole(window.AdminMe);
  document.addEventListener('admin:ready', e => applyRole(e.detail));
  document.addEventListener('dash:view', e => { if (e.detail === 'brands') load(); });
  if (!$('brands').hidden) load();
})();
