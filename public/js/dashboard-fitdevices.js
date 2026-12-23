// لوحة التحكم: أنواع الأجهزة («شنو جهازك؟» أعلى صفحة القسم) — اسم وصورة من مكتبة الوسائط، إظهار وإخفاء، ترتيب، حذف
(function () {
  const $ = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const word = n => !n ? 'بدون منتجات' : n === 1 ? 'منتج واحد' : n === 2 ? 'منتجان' : (n % 100 >= 3 && n % 100 <= 10) ? `${n} منتجات` : `${n} منتجاً`;
  const list = $('fdList'), dlg = $('fdDlg'), delDlg = $('fdDel'), form = $('fdForm');
  let devices = [], loaded = false, loading = false, canEdit = true, editing = null, pickedMedia = null, removeImage = false, deleting = null;
  const ICON = {
    up: '<svg viewBox="0 0 24 24"><path d="m6 15 6-6 6 6"/></svg>',
    down: '<svg viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></svg>',
    edit: '<svg viewBox="0 0 24 24"><path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/></svg>',
    del: '<svg viewBox="0 0 24 24"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/></svg>',
    phone: '<svg viewBox="0 0 24 24"><rect x="6.5" y="2.5" width="11" height="19" rx="2.5"/><path d="M10.5 18.5h3"/></svg>'
  };
  function msg(t, type) { const m = $('fdMsg'); m.textContent = t; m.className = 'save-msg ' + (type || ''); }

  // يُحمّل كل مرة تُفتح الصفحة: عدد المنتجات يتغير من صفحة المنتج
  async function load() {
    if (loading) return;
    loading = true;
    if (!loaded) msg('جارٍ تحميل الأجهزة…');
    try {
      devices = (await Api.get('admin/fit-devices')).devices;
      loaded = true;
      msg('');
      render();
    } catch (e) { msg(e.message, 'err'); }
    finally { loading = false; }
  }

  function render() {
    list.innerHTML = devices.map((d, i) => `<li data-id="${d.id}" class="${d.is_active ? '' : 'off'}">
      <div class="crow" style="--d:0">
        <span class="thumb cthumb brthumb" style="--c:transparent">${d.image ? `<img src="${esc(d.image_thumb || d.image)}" alt="" loading="lazy">` : ICON.phone}</span>
        <div class="cname">
          <b>${esc(d.name)}${d.name_en ? ` <span class="br-en" dir="ltr">${esc(d.name_en)}</span>` : ''}</b>
          <small>${word(d.products)}${d.is_active ? '' : ' · <em>مخفي</em>'}</small>
        </div>
        <div class="cact">
          <button type="button" class="tg${d.is_active ? ' on' : ''}" role="switch" aria-checked="${d.is_active}" data-act="active" aria-label="إظهار ${esc(d.name)} للعملاء"${canEdit ? '' : ' disabled'}></button>
          ${canEdit ? `
          <button type="button" class="cbtn" data-act="up" aria-label="رفع ${esc(d.name)}"${i === 0 ? ' disabled' : ''}>${ICON.up}</button>
          <button type="button" class="cbtn" data-act="down" aria-label="تنزيل ${esc(d.name)}"${i === devices.length - 1 ? ' disabled' : ''}>${ICON.down}</button>
          <button type="button" class="cbtn" data-act="edit" aria-label="تعديل ${esc(d.name)}">${ICON.edit}</button>
          <button type="button" class="cbtn danger" data-act="del" aria-label="حذف ${esc(d.name)}">${ICON.del}</button>` : ''}
        </div>
      </div>
    </li>`).join('');
    $('fdEmpty').hidden = devices.length > 0;
  }

  list.addEventListener('click', async e => {
    const b = e.target.closest('[data-act]');
    if (!b || b.disabled || !canEdit) return;
    const d = devices.find(x => x.id === Number(b.closest('li').dataset.id)), act = b.dataset.act;
    if (act === 'edit') return openForm(d);
    if (act === 'del') {
      deleting = d;
      $('fdDelTitle').textContent = `حذف «${d.name}»؟`;
      $('fdDelText').textContent = (d.products ? `المنتجات المربوطة به (${word(d.products)}) تبقى في المتجر، وينحذف منها هذا الجهاز فقط. ` : '') + 'لا يمكن التراجع. الصورة تبقى في مكتبة الوسائط.';
      delDlg.showModal();
      delDlg.querySelector('[data-close]').focus();
      return;
    }
    b.disabled = true;
    try {
      if (act === 'active') {
        const r = await Api.patch(`admin/fit-devices/${d.id}/active`, { is_active: !d.is_active });
        Object.assign(d, r.device);
        render();
        msg('✓ ' + r.message, 'ok');
      } else {
        devices = (await Api.post(`admin/fit-devices/${d.id}/move`, { dir: act })).devices;
        render();
      }
      list.querySelector(`li[data-id="${d.id}"] [data-act="${act}"]:not(:disabled)`)?.focus();
    } catch (err) { msg(err.message, 'err'); b.disabled = false; }
  });
  $('fdDelOk').addEventListener('click', async () => {
    const btn = $('fdDelOk');
    btn.disabled = true;
    try {
      const r = await Api.del(`admin/fit-devices/${deleting.id}`);
      delDlg.close();
      await load();
      msg('✓ ' + r.message, 'ok');
    } catch (err) { delDlg.close(); msg(err.message, 'err'); }
    finally { btn.disabled = false; }
  });

  // ===== نموذج الإضافة والتعديل =====
  function setPreview(src) {
    $('fdImgPrev').hidden = !src;
    $('fdImgHint').hidden = !!src;
    $('fdImgRemove').hidden = !src;
    if (src) $('fdImgPrev').src = src; else $('fdImgPrev').removeAttribute('src');
  }
  const setActive = on => { $('fdActive').classList.toggle('on', on); $('fdActive').setAttribute('aria-checked', String(on)); };
  function openForm(d) {
    editing = d || null; pickedMedia = null; removeImage = false;
    form.querySelectorAll('.fld.invalid').forEach(f => f.classList.remove('invalid'));
    $('fdImgErr').textContent = ''; $('fdFormMsg').textContent = '';
    $('fdDlgTitle').textContent = d ? `تعديل «${d.name}»` : 'جهاز جديد';
    $('fdName').value = d?.name || '';
    $('fdNameEn').value = d?.name_en || '';
    setActive(d ? d.is_active : true);
    setPreview(d?.image || null);
    $('fdSave').textContent = d ? 'حفظ التعديلات' : 'إضافة الجهاز';
    dlg.showModal();
    $('fdName').focus();
  }
  async function choose() {
    const name = $('fdName').value.trim(), f = await MediaLibrary.pick({ title: `صورة الجهاز${name ? ` «${name}»` : ''}` });
    if (!f) return;
    pickedMedia = f; removeImage = false;
    setPreview(f.thumb);
  }
  $('fdAdd').addEventListener('click', () => openForm(null));
  $('fdPick').addEventListener('click', choose);
  $('fdDrop').addEventListener('click', choose);
  $('fdImgRemove').addEventListener('click', () => { pickedMedia = null; removeImage = !!editing?.image; setPreview(null); });
  $('fdActive').addEventListener('click', () => setActive($('fdActive').getAttribute('aria-checked') !== 'true'));
  [dlg, delDlg].forEach(d => {
    d.addEventListener('click', e => { if (e.target === d) d.close(); });
    d.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => d.close()));
  });
  form.addEventListener('input', e => e.target.closest('.fld')?.classList.remove('invalid'));
  const fail = (name, m) => { const f = form.querySelector(`[name="${name}"]`)?.closest('.fld'); if (f) { f.classList.add('invalid'); f.querySelector('.ferr').textContent = m; } };
  form.addEventListener('submit', async e => {
    e.preventDefault();
    if (!$('fdName').value.trim()) { fail('name', 'اكتب اسم الجهاز.'); $('fdName').focus(); return; }
    const data = { name: $('fdName').value.trim(), name_en: $('fdNameEn').value.trim(), is_active: $('fdActive').getAttribute('aria-checked') === 'true' };
    if (pickedMedia) data.media_id = pickedMedia.id;
    if (removeImage) data.remove_image = true;
    const btn = $('fdSave');
    btn.disabled = true;
    $('fdFormMsg').textContent = 'جارٍ الحفظ…'; $('fdFormMsg').className = 'save-msg';
    try {
      const r = await Api.post(editing ? `admin/fit-devices/${editing.id}` : 'admin/fit-devices', data);
      dlg.close();
      await load();
      msg('✓ ' + r.message, 'ok');
      const li = list.querySelector(`li[data-id="${r.device.id}"]`);
      li?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      li?.classList.add('flash');
    } catch (err) {
      Object.entries(err.fields || {}).forEach(([k, m]) => { if (k === 'media_id') $('fdImgErr').textContent = m[0]; else fail(k, m[0]); });
      $('fdFormMsg').textContent = err.message; $('fdFormMsg').className = 'save-msg err';
    } finally { btn.disabled = false; }
  });

  function applyRole(admin) {
    canEdit = admin.role !== 'staff';
    $('fdAdd').hidden = !canEdit;
    $('fdReadonly').hidden = canEdit;
    if (loaded) render();
  }
  if (window.AdminMe) applyRole(window.AdminMe);
  document.addEventListener('admin:ready', e => applyRole(e.detail));
  document.addEventListener('dash:view', e => { if (e.detail === 'fitdevices') load(); });
  if (!$('fitdevices').hidden) load();
})();
