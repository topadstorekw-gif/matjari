// لوحة التحكم: واجهة المتجر — ترتيب أقسام الصفحة الرئيسية وإضافة أقسام المنتجات
(function () {
  const $ = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const list = $('hsList'), dlg = $('hsDlg'), form = $('hsForm');
  let sections = [], sources = {}, cats = [], loaded = false, canEdit = true, editing = null;
  let picked = [];   // الأقسام المختارة في البلوك بالترتيب
  const TYPE = {
    hero: ['البنر الرئيسي', 'الصورة الكبيرة أعلى الصفحة'],
    categories: ['بطاقات الأقسام', 'البطاقات الأربع تحت البنر'],
    brands: ['العلامات التجارية', 'شعارات الشركات ورابط «عرض كل الشركات»']
  };
  const ICON = {
    up: '<svg viewBox="0 0 24 24"><path d="m6 15 6-6 6 6"/></svg>',
    down: '<svg viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></svg>',
    top: '<svg viewBox="0 0 24 24"><path d="M6 5h12M6 15l6-6 6 6"/></svg>',
    bottom: '<svg viewBox="0 0 24 24"><path d="M6 19h12M6 9l6 6 6-6"/></svg>',
    edit: '<svg viewBox="0 0 24 24"><path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/></svg>',
    del: '<svg viewBox="0 0 24 24"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/></svg>',
    hero: '<svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="12" rx="2"/><path d="m3 15 5-4 4 3 3-2 6 4"/></svg>',
    categories: '<svg viewBox="0 0 24 24"><rect x="4" y="4" width="7" height="7" rx="1.5"/><rect x="13" y="4" width="7" height="7" rx="1.5"/><rect x="4" y="13" width="7" height="7" rx="1.5"/><rect x="13" y="13" width="7" height="7" rx="1.5"/></svg>',
    brands: '<svg viewBox="0 0 24 24"><path d="M3 12V5h7l11 11-7 7z"/><circle cx="7.5" cy="9.5" r="1.3"/></svg>',
    carousel: '<svg viewBox="0 0 24 24"><rect x="2" y="7" width="5" height="10" rx="1"/><rect x="9.5" y="7" width="5" height="10" rx="1"/><rect x="17" y="7" width="5" height="10" rx="1"/></svg>',
    grid: '<svg viewBox="0 0 24 24"><rect x="4" y="4" width="7" height="7" rx="1"/><rect x="13" y="4" width="7" height="7" rx="1"/><rect x="4" y="13" width="7" height="7" rx="1"/><rect x="13" y="13" width="7" height="7" rx="1"/></svg>'
  };

  function msg(t, type) { const m = $('hsMsg'); m.textContent = t; m.className = 'save-msg ' + (type || ''); }
  async function load() {
    try {
      const r = await Api.get('admin/home-sections');
      sections = r.sections; sources = r.sources; loaded = true;
      render();
    } catch (e) { msg(e.message, 'err'); }
  }

  function render() {
    list.innerHTML = sections.map((s, i) => {
      const prod = s.type === 'products';
      const [name, sub] = prod ? [s.title, null] : TYPE[s.type];
      const detail = prod
        ? `${s.source === 'category' ? (s.category_names.length > 1 ? `من ${s.category_names.length} أقسام: ${esc(s.category_names.join('، '))}` : `من قسم «${esc(s.category_names[0] || '—')}»`) : esc(sources[s.source] || '')} · ${s.layout === 'grid' ? 'ثابت' : 'متحرك'} · حتى ${s.item_limit} منتج`
        : esc(sub);
      const empty = prod && s.products === 0;
      return `<li data-id="${s.id}" class="${s.is_active ? '' : 'off'}">
        <span class="hs-n">${i + 1}</span>
        <span class="hs-ico ${prod ? s.layout : s.type}">${prod ? ICON[s.layout] : ICON[s.type]}</span>
        <div class="cname">
          <b>${esc(name)}</b>
          <small>${detail}${prod ? ` · ${s.products} ${s.products === 1 ? 'منتج ظاهر' : 'منتجات ظاهرة'}` : ''}${s.is_active ? '' : ' · <em>مخفي</em>'}</small>
          ${empty && s.is_active ? '<small class="hs-warn">⚠ لا توجد منتجات ظاهرة، لن يظهر هذا القسم للعملاء</small>' : ''}
        </div>
        <div class="cact">
          <button type="button" class="tg${s.is_active ? ' on' : ''}" role="switch" aria-checked="${s.is_active}" data-act="active" aria-label="إظهار ${esc(name)}"${canEdit ? '' : ' disabled'}></button>
          ${canEdit ? `
          <button type="button" class="cbtn" data-act="top" aria-label="نقل لأعلى الصفحة" title="لأعلى الصفحة"${i === 0 ? ' disabled' : ''}>${ICON.top}</button>
          <button type="button" class="cbtn" data-act="up" aria-label="رفع" title="رفع"${i === 0 ? ' disabled' : ''}>${ICON.up}</button>
          <button type="button" class="cbtn" data-act="down" aria-label="إنزال" title="إنزال"${i === sections.length - 1 ? ' disabled' : ''}>${ICON.down}</button>
          <button type="button" class="cbtn" data-act="bottom" aria-label="نقل لأسفل الصفحة" title="لأسفل الصفحة"${i === sections.length - 1 ? ' disabled' : ''}>${ICON.bottom}</button>
          ${prod ? `<button type="button" class="cbtn" data-act="edit" aria-label="تعديل ${esc(name)}" title="تعديل">${ICON.edit}</button>
          <button type="button" class="cbtn danger" data-act="del" aria-label="حذف ${esc(name)}" title="حذف">${ICON.del}</button>` : '<span class="hs-fixed" title="قسم أساسي: يمكن إخفاؤه فقط"></span>'}` : ''}
        </div>
      </li>`;
    }).join('');
  }

  list.addEventListener('click', async e => {
    const b = e.target.closest('[data-act]');
    if (!b || b.disabled || !canEdit) return;
    const s = sections.find(x => x.id === Number(b.closest('li').dataset.id));
    const act = b.dataset.act;
    if (act === 'edit') return openForm(s);
    b.disabled = true;
    try {
      if (act === 'active') {
        const r = await Api.patch(`admin/home-sections/${s.id}/active`, { is_active: !s.is_active });
        Object.assign(s, r.section); render(); msg('✓ ' + r.message, 'ok');
      } else if (act === 'del') {
        if (!confirm(`حذف «${s.title}» من الصفحة الرئيسية؟ المنتجات نفسها لن تُحذف.`)) { b.disabled = false; return; }
        const r = await Api.del(`admin/home-sections/${s.id}`); await load(); msg('✓ ' + r.message, 'ok');
      } else {
        sections = (await Api.post(`admin/home-sections/${s.id}/move`, { dir: act })).sections;
        render();
        msg('✓ تم تحديث ترتيب الصفحة الرئيسية.', 'ok');
        const li = list.querySelector(`li[data-id="${s.id}"]`);
        li?.classList.add('flash');
        li?.querySelector(`[data-act="${act}"]:not(:disabled)`)?.focus();
      }
    } catch (err) { msg(err.message, 'err'); b.disabled = false; }
  });

  // ===== نافذة قسم المنتجات =====
  async function openForm(s) {
    editing = s || null;
    form.querySelectorAll('.fld.invalid').forEach(f => f.classList.remove('invalid'));
    $('hsFormMsg').textContent = '';
    try {
      cats = (await Api.get('admin/categories')).categories;
    } catch (e) { msg(e.message, 'err'); return; }
    $('hsSource').innerHTML = Object.entries(sources).map(([k, v]) => `<option value="${k}">${esc(v)}</option>`).join('');
    $('hsDlgTitle').textContent = s ? `تعديل «${s.title}»` : 'قسم منتجات جديد';
    $('hsSource').value = s?.source || 'category';
    picked = [...(s?.category_ids || [])];
    $('hsCatQ').value = '';
    renderCats();
    $('hsTitle').value = s?.title || '';
    form.querySelectorAll('[name="layout"]').forEach(r => { r.checked = r.value === (s?.layout || 'carousel'); });
    $('hsLimit').value = s?.item_limit || 12;
    $('hsLink').checked = s ? s.show_link : true;
    $('hsSave').textContent = s ? 'حفظ التعديلات' : 'إضافة القسم';
    syncSource();
    dlg.showModal();
    $('hsSource').focus();
  }
  function syncSource() { $('hsCatBox').hidden = $('hsSource').value !== 'category'; }

  // اختيار الأقسام: شجرة بمربعات اختيار + بحث، والمختارة تظهر أعلى القائمة
  function renderCats() {
    const q = $('hsCatQ').value.trim().toLowerCase();
    const kids = {};
    cats.forEach(x => { (kids[x.parent_id || 0] = kids[x.parent_id || 0] || []).push(x); });
    const show = new Set();
    if (q) cats.filter(c => c.name_ar.toLowerCase().includes(q)).forEach(c => { for (let p = c; p; p = cats.find(x => x.id === p.parent_id)) show.add(p.id); });
    const out = [];
    const walk = (pid, d) => (kids[pid] || []).forEach(c => {
      if (q && !show.has(c.id)) return;
      out.push(`<label class="pe-cat" style="--d:${d}"><input type="checkbox" value="${c.id}"${picked.includes(c.id) ? ' checked' : ''}> <span>${esc(c.name_ar)}</span>${c.is_active ? '' : ' <em>(مخفي)</em>'}</label>`);
      walk(c.id, d + 1);
    });
    walk(0, 0);
    $('hsCats').innerHTML = out.join('') || '<p class="hint">لا توجد أقسام مطابقة.</p>';
    renderChips();
  }
  function renderChips() {
    $('hsChips').innerHTML = picked.map(id => {
      const c = cats.find(x => x.id === id);
      return c ? `<span class="hs-chip">${esc(c.name_ar)}<button type="button" data-unpick="${id}" aria-label="إزالة ${esc(c.name_ar)}">×</button></span>` : '';
    }).join('');
    $('hsChips').hidden = !picked.length;
    $('hsTitle').placeholder = picked.length > 1 ? 'مثال: شواحن وملحقات' : 'مثال: شواحن (يُستخدم اسم القسم إذا تركته فارغاً)';
  }
  $('hsCatQ').addEventListener('input', renderCats);
  $('hsCats').addEventListener('change', e => {
    const id = Number(e.target.value);
    picked = e.target.checked ? [...picked.filter(x => x !== id), id] : picked.filter(x => x !== id);
    form.querySelector('[data-for="category_ids"]').textContent = '';
    $('hsFormMsg').textContent = '';
    renderChips();
  });
  $('hsChips').addEventListener('click', e => {
    const b = e.target.closest('[data-unpick]');
    if (!b) return;
    picked = picked.filter(x => x !== Number(b.dataset.unpick));
    renderCats();
  });
  $('hsSource').addEventListener('change', syncSource);
  $('hsAdd').addEventListener('click', () => openForm(null));
  dlg.addEventListener('click', e => { if (e.target === dlg) dlg.close(); });
  dlg.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => dlg.close()));
  form.addEventListener('input', e => e.target.closest('.fld')?.classList.remove('invalid'));
  form.addEventListener('submit', async e => {
    e.preventDefault();
    const data = {
      source: $('hsSource').value,
      category_ids: $('hsSource').value === 'category' ? picked : [],
      title: $('hsTitle').value.trim(),
      layout: form.querySelector('[name="layout"]:checked').value,
      item_limit: Number($('hsLimit').value),
      show_link: $('hsLink').checked
    };
    const btn = $('hsSave');
    btn.disabled = true;
    $('hsFormMsg').textContent = 'جارٍ الحفظ…'; $('hsFormMsg').className = 'save-msg';
    try {
      const r = await Api.post(editing ? `admin/home-sections/${editing.id}` : 'admin/home-sections', data);
      dlg.close();
      await load();
      msg('✓ ' + r.message, 'ok');
      list.querySelector(`li[data-id="${r.section.id}"]`)?.classList.add('flash');
    } catch (err) {
      Object.entries(err.fields || {}).forEach(([k, m]) => {
        if (k.startsWith('category_ids')) { form.querySelector('[data-for="category_ids"]').textContent = m[0]; return; }
        const f = form.querySelector(`[name="${k}"]`)?.closest('.fld');
        if (f) { f.classList.add('invalid'); f.querySelector('.ferr').textContent = m[0]; }
      });
      $('hsFormMsg').textContent = err.message; $('hsFormMsg').className = 'save-msg err';
    } finally { btn.disabled = false; }
  });

  function applyRole(admin) {
    canEdit = admin.role !== 'staff';
    $('hsAdd').hidden = !canEdit;
    $('hsReadonly').hidden = canEdit;
    if (loaded) render();
  }
  if (window.AdminMe) applyRole(window.AdminMe);
  document.addEventListener('admin:ready', e => applyRole(e.detail));
  document.addEventListener('dash:view', e => { if (e.detail === 'storefront') load(); });
  if (!$('storefront').hidden) load();
})();
