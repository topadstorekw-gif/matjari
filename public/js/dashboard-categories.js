// لوحة التحكم: إدارة الأقسام (رئيسية وفرعية) مع الصور — مربوطة بقاعدة البيانات
(function () {
  const $ = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const tree = $('catTree'), dlg = $('catDlg'), delDlg = $('catDel'), form = $('catForm');

  let cats = [], byId = {}, kids = {}, maxDepth = 5, loaded = false, loading = false;
  let canEdit = true;
  const open = new Set();   // الأقسام المفتوحة في الشجرة
  let editing = null, pickedMedia = null, removeImage = false;
  const checked = new Set();   // الأقسام المحددة للإجراءات الجماعية

  // ===== البيانات =====
  function index(list) {
    cats = list;
    byId = Object.fromEntries(list.map(c => [c.id, c]));
    kids = {};
    list.forEach(c => { (kids[c.parent_id || 0] = kids[c.parent_id || 0] || []).push(c); });
  }
  const childrenOf = id => kids[id || 0] || [];
  const depthOf = c => { let d = 1; for (let p = byId[c.parent_id]; p; p = byId[p.parent_id]) d++; return d; };
  const heightOf = id => 1 + Math.max(0, ...childrenOf(id).map(c => heightOf(c.id)));
  const descendants = id => childrenOf(id).flatMap(c => [c.id, ...descendants(c.id)]);
  const pathOf = c => { const a = []; for (let p = c; p; p = byId[p.parent_id]) a.unshift(p.name_ar); return a.join(' ‹ '); };

  async function load(force) {
    if ((loaded && !force) || loading) return;
    loading = true;
    if (!loaded) msg('جارٍ تحميل الأقسام…');
    try {
      const r = await Api.get('admin/categories');
      maxDepth = r.max_depth || 5;
      index(r.categories);
      loaded = true;
      msg('');
      render();
    } catch (e) { msg(e.message, 'err'); }
    finally { loading = false; }
  }
  function msg(text, type) { const m = $('catMsg'); m.textContent = text; m.className = 'save-msg ' + (type || ''); }

  // ===== الشجرة =====
  const ICON = {
    chev: '<svg viewBox="0 0 24 24"><path d="m15 6-6 6 6 6"/></svg>',
    up: '<svg viewBox="0 0 24 24"><path d="m6 15 6-6 6 6"/></svg>',
    down: '<svg viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></svg>',
    plus: '<svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>',
    edit: '<svg viewBox="0 0 24 24"><path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/></svg>',
    del: '<svg viewBox="0 0 24 24"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/></svg>',
    img: '<svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 17-5-5-9 8"/></svg>'
  };

  function row(c, depth, q) {
    const sub = childrenOf(c.id);
    const isOpen = q || open.has(c.id);
    const sibs = childrenOf(c.parent_id), i = sibs.indexOf(c);
    const canSub = depth < maxDepth;
    const name = q ? esc(c.name_ar).replace(new RegExp(`(${q.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')})`, 'gi'), '<mark>$1</mark>') : esc(c.name_ar);
    return `<li role="treeitem" aria-level="${depth}"${sub.length ? ` aria-expanded="${!!isOpen}"` : ''} data-id="${c.id}" class="${c.is_active ? '' : 'off'}">
      <div class="crow${checked.has(c.id) ? ' sel' : ''}" style="--d:${depth - 1}">
        ${canEdit ? `<label class="cchk"><input type="checkbox" data-chk="${c.id}"${checked.has(c.id) ? ' checked' : ''} aria-label="تحديد ${esc(c.name_ar)}"></label>` : ''}
        ${sub.length ? `<button type="button" class="cbtn cexp${isOpen ? ' open' : ''}" data-act="toggle" aria-label="${isOpen ? 'إغلاق' : 'فتح'} ${esc(c.name_ar)}">${ICON.chev}</button>` : '<span class="cexp-sp"></span>'}
        <span class="thumb cthumb">${c.image ? `<img src="${esc(c.image)}" alt="" loading="lazy">` : ICON.img}</span>
        <div class="cname">
          <b>${name}</b>
          <small>${c.name_en ? `<span dir="ltr">${esc(c.name_en)}</span> · ` : ''}${sub.length ? `${sub.length} ${sub.length === 1 ? 'قسم فرعي' : 'أقسام فرعية'} · ` : ''}${c.products} ${c.products === 1 ? 'منتج' : 'منتجات'}${c.is_active ? '' : ' · <em>مخفي</em>'}</small>
        </div>
        <div class="cact">
          <button type="button" class="tg${c.is_active ? ' on' : ''}" role="switch" aria-checked="${c.is_active}" data-act="active" aria-label="إظهار ${esc(c.name_ar)} في المتجر"${canEdit ? '' : ' disabled'}></button>
          ${canEdit ? `
          <button type="button" class="cbtn" data-act="up" aria-label="تحريك للأعلى"${i === 0 ? ' disabled' : ''}>${ICON.up}</button>
          <button type="button" class="cbtn" data-act="down" aria-label="تحريك للأسفل"${i === sibs.length - 1 ? ' disabled' : ''}>${ICON.down}</button>
          <button type="button" class="cbtn" data-act="sub" aria-label="إضافة قسم فرعي داخل ${esc(c.name_ar)}" title="${canSub ? 'قسم فرعي' : `الحد الأقصى ${maxDepth} مستويات`}"${canSub ? '' : ' disabled'}>${ICON.plus}</button>
          <button type="button" class="cbtn" data-act="edit" aria-label="تعديل ${esc(c.name_ar)}">${ICON.edit}</button>
          <button type="button" class="cbtn danger" data-act="del" aria-label="حذف ${esc(c.name_ar)}">${ICON.del}</button>` : ''}
        </div>
      </div>
      ${sub.length && isOpen ? `<ul role="group">${sub.map(s => row(s, depth + 1, q)).join('')}</ul>` : ''}
    </li>`;
  }

  function render() {
    const q = $('catQ').value.trim();
    let roots = childrenOf(0);
    if (q) {
      // عند البحث: نعرض القسم المطابق مع الأقسام التي فوقه
      const keep = new Set();
      cats.filter(c => (c.name_ar + ' ' + (c.name_en || '')).toLowerCase().includes(q.toLowerCase()))
        .forEach(c => { for (let p = c; p; p = byId[p.parent_id]) keep.add(p.id); });
      const prune = list => list.filter(c => keep.has(c.id));
      const savedKids = kids;
      kids = Object.fromEntries(Object.entries(savedKids).map(([k, v]) => [k, prune(v)]));
      roots = childrenOf(0);
      tree.innerHTML = roots.map(c => row(c, 1, q)).join('');
      kids = savedKids;
    } else {
      tree.innerHTML = roots.map(c => row(c, 1, '')).join('');
    }
    const top = childrenOf(0).length, sub = cats.length - top, hidden = cats.filter(c => !c.is_active).length;
    $('catSum').textContent = cats.length ? `${top} قسم رئيسي · ${sub} قسم فرعي${hidden ? ` · ${hidden} مخفي` : ''}` : '';
    $('catEmpty').hidden = cats.length > 0;
    if (q && !roots.length) tree.innerHTML = `<li class="cat-none">لا توجد أقسام باسم «${esc(q)}»</li>`;
    const anyClosed = cats.some(c => childrenOf(c.id).length && !open.has(c.id));
    $('catExpand').textContent = anyClosed ? 'فتح الكل' : 'إغلاق الكل';
    $('catExpand').hidden = !cats.some(c => childrenOf(c.id).length) || !!q;
    renderBulk();
  }

  // ===== التحديد الجماعي =====
  const countCats = n => n === 1 ? 'قسم واحد' : n === 2 ? 'قسمان' : (n % 100 >= 3 && n % 100 <= 10) ? `${n} أقسام` : `${n} قسماً`;
  function renderBulk() {
    [...checked].forEach(id => { if (!byId[id]) checked.delete(id); });
    const n = checked.size, all = $('catAll');
    all.checked = n > 0 && n === cats.length;
    all.indeterminate = n > 0 && n < cats.length;
    const picked = n === 2 ? 'قسمين' : countCats(n);
    $('catAllLbl').textContent = n === cats.length && n ? 'إلغاء تحديد الكل' : 'تحديد الكل';
    $('catBulk').hidden = !n;
    $('catBulkN').textContent = n ? `تم تحديد ${picked}` : '';
    all.closest('.cat-all-chk').hidden = !canEdit || !cats.length;
  }
  $('catAll').addEventListener('change', e => {
    if (e.target.checked) cats.forEach(c => checked.add(c.id)); else checked.clear();
    render();
  });
  $('catBulkClear').addEventListener('click', () => { checked.clear(); render(); });
  tree.addEventListener('change', e => {
    const c = e.target.closest('[data-chk]');
    if (!c) return;
    const id = Number(c.dataset.chk);
    c.checked ? checked.add(id) : checked.delete(id);
    c.closest('.crow').classList.toggle('sel', c.checked);
    renderBulk();
  });
  let bulkAction = null;
  document.querySelectorAll('[data-bulk]').forEach(b => b.addEventListener('click', async () => {
    const action = b.dataset.bulk, ids = [...checked], n = ids.length;
    if (action === 'delete') {
      bulkAction = ids;
      const set = new Set(ids);
      const movedKids = cats.filter(c => !set.has(c.id) && set.has(c.parent_id)).length;
      const products = ids.reduce((a, id) => a + byId[id].products, 0);
      $('catDelTitle').textContent = `حذف ${countCats(n)}؟`;
      $('catDelText').textContent = 'لا يمكن التراجع عن الحذف.';
      const notes = [];
      if (n <= 8) notes.push(ids.map(id => `«${byId[id].name_ar}»`).join('، '));
      if (movedKids) notes.push(`${countCats(movedKids)} فرعية غير محددة ${movedKids === 1 ? 'سينتقل' : 'ستنتقل'} للقسم الأعلى ولن ${movedKids === 1 ? 'يُحذف' : 'تُحذف'}.`);
      if (products) notes.push(`${products} ${products === 1 ? 'منتج سيبقى' : 'منتجات ستبقى'} في المتجر بدون قسم.`);
      $('catDelList').innerHTML = notes.map(x => `<li>${esc(x)}</li>`).join('');
      $('catDelOk').textContent = `نعم، احذف ${countCats(n)}`;
      delDlg.showModal();
      delDlg.querySelector('[data-close]').focus();
      return;
    }
    await runBulk(action, ids, b);
  }));
  async function runBulk(action, ids, btn) {
    if (btn) btn.disabled = true;
    try {
      const r = await Api.post('admin/categories/bulk', { action, ids });
      checked.clear();
      await load(true);
      msg('✓ ' + r.message, 'ok');
    } catch (err) { msg(err.message, 'err'); }
    finally { if (btn) btn.disabled = false; }
  }

  $('catQ').addEventListener('input', render);
  $('catExpand').addEventListener('click', () => {
    const withKids = cats.filter(c => childrenOf(c.id).length);
    if (withKids.some(c => !open.has(c.id))) withKids.forEach(c => open.add(c.id)); else open.clear();
    render();
  });

  tree.addEventListener('click', async e => {
    const b = e.target.closest('[data-act]');
    if (!b || b.disabled) return;
    const c = byId[b.closest('li').dataset.id];
    const act = b.dataset.act;
    if (act === 'toggle') { open.has(c.id) ? open.delete(c.id) : open.add(c.id); render(); return; }
    if (!canEdit) return;
    if (act === 'edit') openForm(c);
    if (act === 'sub') openForm(null, c.id);
    if (act === 'del') askDelete(c);
    if (act === 'active') {
      b.disabled = true;
      try {
        const r = await Api.patch(`admin/categories/${c.id}/active`, { is_active: !c.is_active });
        Object.assign(c, r.category);
        render();
        msg('✓ ' + r.message, 'ok');
      } catch (err) { msg(err.message, 'err'); b.disabled = false; }
    }
    if (act === 'up' || act === 'down') {
      b.disabled = true;
      try {
        const r = await Api.post(`admin/categories/${c.id}/move`, { dir: act });
        index(r.categories);
        render();
        tree.querySelector(`li[data-id="${c.id}"] [data-act="${act}"]:not(:disabled)`)?.focus();
      } catch (err) { msg(err.message, 'err'); }
    }
  });

  // ===== نموذج الإضافة والتعديل =====
  function parentOptions(self, selected) {
    const blocked = self ? new Set([self.id, ...descendants(self.id)]) : new Set();
    const h = self ? heightOf(self.id) : 1;
    const opts = ['<option value="">— قسم رئيسي —</option>'];
    const walk = (list, depth) => list.forEach(c => {
      if (blocked.has(c.id)) return;
      const tooDeep = depth + h > maxDepth;
      opts.push(`<option value="${c.id}"${c.id === selected ? ' selected' : ''}${tooDeep ? ' disabled' : ''}>${'   '.repeat(depth - 1)}${depth > 1 ? '↳ ' : ''}${esc(c.name_ar)}${tooDeep ? ' (ممتلئ)' : ''}</option>`);
      walk(childrenOf(c.id), depth + 1);
    });
    walk(childrenOf(0), 1);
    return opts.join('');
  }

  function setPreview(src, alt) {
    $('catImgPrev').hidden = !src;
    $('catImgHint').hidden = !!src;
    $('catImgRemove').hidden = !src;
    if (src) $('catImgPrev').src = src; else $('catImgPrev').removeAttribute('src');
    $('catImgAlt').textContent = src ? (alt ? `النص البديل: ${alt}` : '⚠ هذه الصورة بدون نص بديل. أضفه من مكتبة الوسائط.') : 'ارفع الصور ونظّمها في مجلدات من مكتبة الوسائط';
    $('catImgAlt').classList.toggle('warn', !!src && !alt);
  }

  // معاينة نتيجة جوجل للقسم
  const catSeo = SeoBox.attach({
    box: $('catSeo'), title: $('catMetaT'), desc: $('catMetaD'), watch: [$('catNameAr'), $('catSlug')],
    url: () => `${location.host} › c › ${$('catSlug').value.trim() || 'رابط-القسم'}`,
    fallbackTitle: () => $('catNameAr').value.trim() || 'اسم القسم', suffix: () => ' | ' + SeoBox.storeName(),
    fallbackDesc: () => $('catAbout').value.trim().replace(/\s+/g, ' ') || `تسوّق ${$('catNameAr').value.trim() || 'القسم'} من ${SeoBox.storeName()}. توصيل سريع والدفع عند الاستلام.`
  });

  function openForm(c, parentId) {
    editing = c;
    pickedMedia = null; removeImage = false;
    form.querySelectorAll('.fld.invalid').forEach(f => f.classList.remove('invalid'));
    $('catImgErr').textContent = '';
    $('catDlgTitle').textContent = c ? `تعديل «${c.name_ar}»` : parentId ? `قسم فرعي داخل «${byId[parentId].name_ar}»` : 'قسم رئيسي جديد';
    $('catNameAr').value = c?.name_ar || '';
    $('catNameEn').value = c?.name_en || '';
    $('catSlug').value = c?.slug || '';
    $('catAbout').value = c?.description || '';
    $('catMetaT').value = c?.meta_title || '';
    $('catMetaD').value = c?.meta_description || '';
    $('catSeo').open = !!(c?.description || c?.meta_title || c?.meta_description);
    catSeo.update();
    $('catParent').innerHTML = parentOptions(c, c ? c.parent_id : parentId || null);
    const hl = c?.home_layout || 'none';
    form.querySelectorAll('[name="home_layout"]').forEach(r => { r.checked = r.value === hl; });
    const on = c ? c.is_active : true;
    $('catActive').classList.toggle('on', on);
    $('catActive').setAttribute('aria-checked', on);
    setPreview(c?.image || null, c?.image ? (c.image_alt ?? null) : null);
    $('catFormMsg').textContent = '';
    $('catSave').textContent = c ? 'حفظ التعديلات' : 'إضافة القسم';
    dlg.showModal();
    $('catNameAr').focus();
  }

  $('catAdd').addEventListener('click', () => openForm(null));
  $('catActive').addEventListener('click', e => {
    const on = e.currentTarget.getAttribute('aria-checked') !== 'true';
    e.currentTarget.classList.toggle('on', on);
    e.currentTarget.setAttribute('aria-checked', on);
  });
  document.querySelectorAll('.dlg [data-close]').forEach(b => b.addEventListener('click', () => b.closest('dialog').close()));
  // الضغط خارج النافذة يغلقها
  [dlg, delDlg].forEach(d => d.addEventListener('click', e => { if (e.target === d) d.close(); }));

  async function chooseImage() {
    const f = await MediaLibrary.pick({ title: `صورة القسم${$('catNameAr').value.trim() ? ` «${$('catNameAr').value.trim()}»` : ''}` });
    if (!f) return;
    pickedMedia = f;
    removeImage = false;
    $('catImgBox').classList.remove('invalid');
    $('catImgErr').textContent = '';
    setPreview(f.thumb, f.alt);
  }
  $('catPick').addEventListener('click', chooseImage);
  $('catDrop').addEventListener('click', chooseImage);
  $('catImgRemove').addEventListener('click', () => {
    pickedMedia = null;
    removeImage = !!editing?.image;
    setPreview(null);
  });
  form.addEventListener('input', e => e.target.closest('.fld')?.classList.remove('invalid'));

  form.addEventListener('submit', async e => {
    e.preventDefault();
    form.querySelectorAll('.fld.invalid').forEach(f => f.classList.remove('invalid'));
    const name = $('catNameAr').value.trim();
    if (!name) {
      const f = $('catNameAr').closest('.fld');
      f.classList.add('invalid'); f.querySelector('.ferr').textContent = 'اكتب اسم القسم بالعربي.';
      $('catNameAr').focus();
      return;
    }
    const fd = new FormData();
    fd.append('name_ar', name);
    fd.append('name_en', $('catNameEn').value.trim());
    fd.append('slug', $('catSlug').value.trim());
    fd.append('description', $('catAbout').value.trim());
    fd.append('meta_title', $('catMetaT').value.trim());
    fd.append('meta_description', $('catMetaD').value.trim());
    fd.append('parent_id', $('catParent').value);
    fd.append('is_active', $('catActive').getAttribute('aria-checked') === 'true' ? '1' : '0');
    fd.append('home_layout', form.querySelector('[name="home_layout"]:checked')?.value || 'none');
    if (pickedMedia) fd.append('media_id', pickedMedia.id);
    if (removeImage) fd.append('remove_image', '1');

    const btn = $('catSave');
    btn.disabled = true;
    $('catFormMsg').textContent = 'جارٍ الحفظ…';
    $('catFormMsg').className = 'save-msg';
    try {
      const r = await Api.upload(editing ? `admin/categories/${editing.id}` : 'admin/categories', fd);
      if (r.category.parent_id) open.add(r.category.parent_id);   // افتح القسم الأب ليظهر الجديد
      await load(true);
      dlg.close();
      msg('✓ ' + r.message, 'ok');
      const li = tree.querySelector(`li[data-id="${r.category.id}"]`);
      li?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      li?.classList.add('flash');
    } catch (err) {
      Object.entries(err.fields || {}).forEach(([k, m]) => {
        if (k === 'image' || k === 'media_id') { $('catImgErr').textContent = m[0]; $('catImgBox').classList.add('invalid'); return; }
        const f = form.querySelector(`[name="${k}"]`)?.closest('.fld');
        if (f) { f.classList.add('invalid'); f.querySelector('.ferr').textContent = m[0]; }
      });
      $('catFormMsg').textContent = err.message;
      $('catFormMsg').className = 'save-msg err';
    } finally { btn.disabled = false; }
  });

  // ===== الحذف =====
  let deleting = null;
  function askDelete(c) {
    deleting = c;
    bulkAction = null;
    $('catDelOk').textContent = 'نعم، احذف';
    const sub = childrenOf(c.id), parent = byId[c.parent_id];
    $('catDelTitle').textContent = `حذف «${c.name_ar}»؟`;
    $('catDelText').textContent = 'لا يمكن التراجع عن الحذف.';
    const notes = [];
    if (sub.length) notes.push(`${sub.length === 1 ? 'القسم الفرعي' : `الأقسام الفرعية (${sub.length})`} ${sub.length === 1 ? 'سينتقل' : 'ستنتقل'} إلى ${parent ? `«${parent.name_ar}»` : 'الأقسام الرئيسية'} ولن ${sub.length === 1 ? 'يُحذف' : 'تُحذف'}.`);
    if (c.products) notes.push(`${c.products} ${c.products === 1 ? 'منتج سيبقى' : 'منتجات ستبقى'} في المتجر بدون قسم.`);
    if (c.image) notes.push('صورة القسم ستُحذف من السيرفر.');
    $('catDelList').innerHTML = notes.map(n => `<li>${esc(n)}</li>`).join('');
    delDlg.showModal();
    delDlg.querySelector('[data-close]').focus();
  }
  $('catDelOk').addEventListener('click', async () => {
    const btn = $('catDelOk');
    if (bulkAction) {
      const ids = bulkAction;
      bulkAction = null;
      delDlg.close();
      await runBulk('delete', ids, btn);
      return;
    }
    btn.disabled = true;
    try {
      const r = await Api.del(`admin/categories/${deleting.id}`);
      if (deleting.parent_id) open.add(deleting.parent_id);
      delDlg.close();
      await load(true);
      msg('✓ ' + r.message, 'ok');
    } catch (err) { msg(err.message, 'err'); delDlg.close(); }
    finally { btn.disabled = false; }
  });

  // ===== الصلاحيات والتحميل =====
  function applyRole(admin) {
    canEdit = admin.role !== 'staff';
    $('catAdd').hidden = !canEdit;
    $('catReadonly').hidden = canEdit;
    if (loaded) render();
  }
  if (window.AdminMe) applyRole(window.AdminMe);
  document.addEventListener('admin:ready', e => applyRole(e.detail));
  document.addEventListener('dash:view', e => { if (e.detail === 'categories') load(); });
  if (!$('categories').hidden) load();
})();
