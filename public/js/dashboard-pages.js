// لوحة التحكم ← الصفحات والفوتر: صفحات المتجر (محرر نصوص)، إعدادات الفوتر، والبنر الرئيسي في واجهة المتجر
(function () {
  const $ = id => document.getElementById(id);
  if (!$('pgRows')) return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const GRIP = '<svg viewBox="0 0 24 24"><circle cx="9" cy="6" r="1.6"/><circle cx="15" cy="6" r="1.6"/><circle cx="9" cy="12" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="9" cy="18" r="1.6"/><circle cx="15" cy="18" r="1.6"/></svg>';
  const setT = (b, on) => { b.classList.toggle('on', on); b.setAttribute('aria-checked', on); };
  const isOn = b => b.getAttribute('aria-checked') === 'true';
  function msg(el, t, type) { el.textContent = t || ''; el.className = 'save-msg ' + (type || ''); }
  let pages = [], columns = {}, canEdit = true, editing = null, quill = null, dirty = false;

  // ===== القائمة =====
  function draw() {
    const colName = c => columns[c] || '';
    $('pgRows').innerHTML = pages.map(p => `
      <li data-id="${p.id}" class="${p.is_active ? '' : 'off'}">
        ${canEdit ? `<button type="button" class="grip" aria-label="اسحب لتغيير الترتيب" title="اسحب للأعلى أو للأسفل">${GRIP}</button>` : ''}
        <span class="pg-name"><button type="button" class="pname" data-edit="${p.id}">${esc(p.title)}</button><small dir="ltr">${esc(decodeURIComponent(p.url))}</small></span>
        <select class="fi pg-colsel" data-col="${p.id}" aria-label="مكانها في الفوتر"${canEdit ? '' : ' disabled'}>${Object.entries(columns).map(([k, t]) => `<option value="${k}"${+k === p.footer_column ? ' selected' : ''}>${esc(t)}</option>`).join('')}</select>
        <button type="button" class="tg${p.is_active ? ' on' : ''}" role="switch" aria-checked="${p.is_active}" data-on="${p.id}" aria-label="إظهار ${esc(p.title)}"${canEdit ? '' : ' disabled'}></button>
        <a class="cbtn" href="${esc(p.url)}" target="_blank" rel="noopener" title="عرض" aria-label="عرض ${esc(p.title)}">↗</a>
        ${canEdit ? `<button type="button" class="cbtn" data-edit="${p.id}" title="تعديل" aria-label="تعديل ${esc(p.title)}">✎</button>` : ''}
        ${canEdit && !p.system_key ? `<button type="button" class="cbtn danger" data-del="${p.id}" title="حذف" aria-label="حذف ${esc(p.title)}">✕</button>` : ''}
      </li>`).join('') || '<li class="mut">لا توجد صفحات.</li>';
    void colName;
  }
  // أشكال الفوتر (Site::FOOTER_STYLES) — صور المعاينة images/fs/<style>.webp
  // الاسم + طريقة العرض على الجوال
  const FOOTER_STYLES = [['classic', 'كلاسيكي (الحالي) — قائمة تنفتح'], ['light', 'فاتح — شبكة عمودين'], ['black', 'أسود وذهبي — تبويبات'], ['split', 'الشعار جانبي — قوائم بإطار'], ['card', 'بطاقة — أزرار صغيرة'],
    ['gradient', 'متدرّج — بطاقات بالسحب'], ['wave', 'موجة — مربعات'], ['orange', 'قائمة بأسهم — بلون تختاره'], ['minimal', 'مختصر — سطور'], ['boxed', 'صناديق — مربعين بالصف'], ['center', 'شعار بالوسط — أزرار']];
  $('ftStyles').innerHTML = FOOTER_STYLES.map(([v, t], i) => `<label class="psx"><input type="radio" name="ftstyle" value="${v}"><img src="images/fs/${v}.webp?v=2" alt="" loading="lazy" width="480" height="300"><span>${i ? i + '. ' : ''}${t}</span><span class="dv-tags" aria-hidden="true"></span></label>`).join('');
  // «يظهر الشكل المختار على»: ديسكتوب / تابلت / هاتف (window.DevPick من dashboard-home.js)
  const ftDev = window.DevPick ? window.DevPick.pick('ft', $('ftStyles'), $('ftSave'), t => msg($('ftMsg'), t), FOOTER_STYLES, () => canEdit) : null;
  let ftMap = null;
  // لون خلفية الشكل 7 (orange) + أيقونات الأعمدة والروابط (footer.color / footer.icons)
  const FT_COLORS = [['#f2f3f5', 'رمادي'], ['#ffffff', 'أبيض'], ['#ff9900', 'برتقالي'], ['#232f3e', 'كحلي'], ['#0f1111', 'أسود'], ['#067d62', 'أخضر'], ['#0b5cad', 'أزرق']];
  let ftIcons = {}, ftIconSet = [], ftColumns = [], ftPickKey = null;
  $('ftSw').innerHTML = FT_COLORS.map(([c, t]) => `<button type="button" data-c="${c}" style="background:${c}" title="${t}" aria-label="${t}" aria-pressed="false"></button>`).join('');
  function ftSetColor(c) {
    $('ftColor').value = c; $('ftHex').textContent = c;
    $('ftSw').querySelectorAll('[data-c]').forEach(b => b.setAttribute('aria-pressed', b.dataset.c === c));
  }
  // لون الشكل 7: يظهر إذا الشكل المختار أو شكل أي جهاز هو «قائمة بأسهم»
  const ftColorShow = () => { $('ftColorBox').hidden = $('ftStyles').querySelector('input:checked')?.value !== 'orange' && !(ftMap && Object.values(ftMap).includes('orange')); };
  $('ftStyles').addEventListener('change', ftColorShow);
  $('ftSw').addEventListener('click', e => { const b = e.target.closest('[data-c]'); if (b && canEdit) ftSetColor(b.dataset.c); });
  $('ftColor').addEventListener('input', () => ftSetColor($('ftColor').value.toLowerCase()));
  const icoSvg = name => { const i = ftIconSet.find(x => x.name === name); return i ? `<svg viewBox="0 0 24 24" aria-hidden="true">${i.svg}</svg>` : '<span class="fti-none">—</span>'; };
  function ftDrawIcons() {
    const row = (key, label, head) => `<div class="fti-row${head ? ' head' : ''}"><button type="button" class="fti-btn" data-ico="${esc(key)}" aria-label="أيقونة «${esc(label)}»"${canEdit ? '' : ' disabled'}>${icoSvg(ftIcons[key])}</button><span>${esc(label)}</span>${head ? '<small>عنوان العمود</small>' : ''}</div>`;
    $('ftIcoList').innerHTML = ftColumns.length ? ftColumns.map(c => `<div class="fti-col">${row(c.key, c.title, true)}${c.links.map(l => row(l.url, l.label)).join('')}</div>`).join('')
      : '<p class="s">لا توجد روابط في الفوتر الآن.</p>';
  }
  $('ftIcoList').addEventListener('click', e => {
    const b = e.target.closest('[data-ico]'); if (!b || !canEdit) return;
    ftPickKey = b.dataset.ico;
    $('ftIcoFor').textContent = 'لـ «' + b.nextElementSibling.textContent + '»';
    $('ftIcoGrid').innerHTML = `<button type="button" class="fti-opt${ftIcons[ftPickKey] ? '' : ' on'}" data-pick=""><span class="fti-none">—</span><small>بدون أيقونة</small></button>` +
      ftIconSet.map(i => `<button type="button" class="fti-opt${ftIcons[ftPickKey] === i.name ? ' on' : ''}" data-pick="${i.name}"><svg viewBox="0 0 24 24" aria-hidden="true">${i.svg}</svg><small>${esc(i.label)}</small></button>`).join('');
    $('ftIcoDlg').showModal();
  });
  $('ftIcoGrid').addEventListener('click', e => {
    const b = e.target.closest('[data-pick]'); if (!b) return;
    if (b.dataset.pick) ftIcons[ftPickKey] = b.dataset.pick; else delete ftIcons[ftPickKey];
    $('ftIcoDlg').close(); ftDrawIcons();
    msg($('ftMsg'), 'اضغط «حفظ الفوتر» لتظهر الأيقونة في المتجر.');
  });
  $('ftIcoDlg').querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => $('ftIcoDlg').close()));
  function fillFooter(f, cols, devs) {
    if (devs) { ftMap = devs; if (ftDev) ftDev.paint(devs); }
    ftIcons = { ...(f.icons && !Array.isArray(f.icons) ? f.icons : {}) };
    if (cols) ftColumns = cols;
    ftSetColor((f.color || '#f2f3f5').toLowerCase());
    ($('ftStyles').querySelector(`input[value="${f.style || 'classic'}"]`) || $('ftStyles').querySelector('input')).checked = true;
    ftColorShow(); ftDrawIcons();
    $('ftC1').value = f.col1_title || ''; $('ftC2').value = f.col2_title || ''; $('ftCQ').value = f.quick_title || '';
    $('ftCopyIn').value = f.copyright || ''; $('ftAbout').value = f.about || '';
    document.querySelectorAll('#ftForm [data-ft]').forEach(b => setT(b, !!f[b.dataset.ft]));
    document.querySelectorAll('#ftForm [data-social]').forEach(i => { i.value = f[i.dataset.social] || ''; });
    document.querySelectorAll('#ftForm [data-app]').forEach(i => { i.value = f[i.dataset.app] || ''; });
  }
  async function load() {
    try {
      const r = await Api.get('admin/pages');
      pages = r.pages; columns = r.columns;
      $('pgCol').innerHTML = Object.entries(columns).map(([k, t]) => `<option value="${k}">${esc(t)}</option>`).join('');
      ftIconSet = r.footer_icons || []; draw(); fillFooter(r.footer, r.footer_columns || [], r.footer_devices); msg($('pgMsg'), '');
      applyRole();
    } catch (e) { msg($('pgMsg'), e.message, 'err'); }
  }
  $('pgRows').addEventListener('change', async e => {
    const sel = e.target.closest('[data-col]'); if (!sel) return;
    try { const r = await Api.patch('admin/pages/' + sel.dataset.col, { footer_column: +sel.value }); upd(r.page); msg($('pgMsg'), '✓ تم تحديث مكان الصفحة في الفوتر.', 'ok'); }
    catch (err) { msg($('pgMsg'), err.message, 'err'); }
  });
  $('pgRows').addEventListener('click', async e => {
    const ed = e.target.closest('[data-edit]'); if (ed) { openEditor(pages.find(p => p.id === +ed.dataset.edit)); return; }
    const on = e.target.closest('[data-on]');
    if (on && canEdit) {
      try { const r = await Api.patch('admin/pages/' + on.dataset.on, { is_active: !isOn(on) }); upd(r.page); msg($('pgMsg'), r.page.is_active ? '✓ الصفحة ظاهرة.' : '✓ تم إخفاء الصفحة.', 'ok'); }
      catch (err) { msg($('pgMsg'), err.message, 'err'); }
      return;
    }
    const del = e.target.closest('[data-del]');
    if (del && confirm('حذف هذه الصفحة نهائياً؟')) {
      try { await Api.del('admin/pages/' + del.dataset.del); pages = pages.filter(p => p.id !== +del.dataset.del); draw(); msg($('pgMsg'), '✓ تم حذف الصفحة.', 'ok'); }
      catch (err) { msg($('pgMsg'), err.message, 'err'); }
    }
  });
  const upd = p => { pages = pages.map(x => x.id === p.id ? p : x); draw(); };
  Sortable.attach($('pgRows'), {
    handle: '.grip',
    async onDrop(items) {
      try { const r = await Api.post('admin/pages/reorder', { ids: items.map(li => +li.dataset.id) }); pages = r.pages; draw(); msg($('pgMsg'), '✓ تم تحديث الترتيب.', 'ok'); }
      catch (err) { msg($('pgMsg'), err.message, 'err'); load(); }
    }
  });

  // ===== الفوتر =====
  document.querySelectorAll('#ftForm [data-ft]').forEach(b => b.addEventListener('click', () => { if (canEdit) setT(b, !isOn(b)); }));
  $('ftForm').addEventListener('submit', async e => {
    e.preventDefault();
    if (!canEdit) return;
    $('ftForm').querySelectorAll('.ferr').forEach(x => { x.textContent = ''; });
    const body = {
      style: $('ftStyles').querySelector('input:checked')?.value || 'classic',
      ...(ftDev ? { devices: window.DevPick.devices(ftDev.dv) } : {}),
      color: $('ftColor').value.toLowerCase(), icons: ftIcons,
      col1_title: $('ftC1').value, col2_title: $('ftC2').value, quick_title: $('ftCQ').value, copyright: $('ftCopyIn').value, about: $('ftAbout').value,
      ...Object.fromEntries([...document.querySelectorAll('#ftForm [data-ft]')].map(b => [b.dataset.ft, isOn(b)])),
      ...Object.fromEntries([...document.querySelectorAll('#ftForm [data-social]')].map(i => [i.dataset.social, i.value.trim()])),
      ...Object.fromEntries([...document.querySelectorAll('#ftForm [data-app]')].map(i => [i.dataset.app, i.value.trim()]))
    };
    if (body.devices && !body.devices.length) { msg($('ftMsg'), 'اختر جهازاً واحداً على الأقل (ديسكتوب أو تابلت أو هاتف).', 'err'); return; }
    const b = $('ftSave'); b.disabled = true;
    try { const r = await Api.put('admin/footer', body); fillFooter(r.footer, r.footer_columns, r.footer_devices); msg($('ftMsg'), '✓ ' + r.message + (body.devices ? window.DevPick.on(body.devices) : ''), 'ok'); }
    catch (err) {
      Object.entries(err.fields || {}).forEach(([k, v]) => { const el = $('ftForm').querySelector(`[data-err="${k}"]`); if (el) el.textContent = [].concat(v)[0]; });
      msg($('ftMsg'), err.fields ? 'راجع الحقول المعلّمة.' : err.message, 'err');
    } finally { b.disabled = false; }
  });

  // ===== محرر الصفحة =====
  function initEditor() {
    if (quill) return;
    EditorTools.register();
    quill = new window.Quill('#pgEditor', {
      theme: 'snow',
      placeholder: 'اكتب محتوى الصفحة…',
      modules: {
        toolbar: {
          container: [
            [{ header: [2, 3, false] }], ['bold', 'italic', 'underline'], [{ color: [] }],
            [{ list: 'ordered' }, { list: 'bullet' }], [{ align: [] }], ['blockquote', 'link', 'image'], ['clean'], ['fullscreen']
          ],
          handlers: {
            image: async () => {
              const files = await MediaLibrary.pick({ title: 'إدراج صور في الصفحة (يمكنك تحديد أكثر من صورة)', multiple: true });
              if (!files || !files.length) return;
              EditorTools.insertImages(quill, files);
              dirty = true;
            },
            fullscreen: () => {}
          }
        },
        history: { delay: 800, maxStack: 200, userOnly: true }
      }
    });
    quill.on('text-change', (d, o, src) => { if (src === 'user') dirty = true; });
    EditorTools.attach(quill, { onChange: () => { dirty = true; } });
  }
  function openEditor(p) {
    initEditor();
    editing = p || null;
    $('pgEditTitle').textContent = p ? `تعديل: ${p.title}` : 'صفحة جديدة';
    $('pgTitle').value = p ? p.title : '';
    quill.setContents([]);
    if (p && p.content) quill.clipboard.dangerouslyPasteHTML(0, p.content, 'silent');
    quill.format('direction', 'rtl', 'silent'); quill.format('align', 'right', 'silent');
    $('pgSlug').value = p ? p.slug : ''; $('pgSlug').disabled = !!(p && p.system_key) || !canEdit;
    $('pgSlugHint').textContent = p && p.system_key ? 'رابط صفحة أساسية ثابت (مستخدم داخل صفحات أخرى).' : 'يُنشأ من العنوان إذا تركته فارغاً.';
    $('pgMetaT').value = p ? p.meta_title || '' : ''; $('pgMetaD').value = p ? p.meta_description || '' : '';
    $('pgCol').value = p ? p.footer_column : 0;
    setT($('pgActive'), p ? p.is_active : true);
    $('pgView').hidden = !p; if (p) $('pgView').href = p.url;
    $('pgEdit').querySelectorAll('.ferr').forEach(x => { x.textContent = ''; });
    msg($('pgEMsg'), '');
    dirty = false;
    $('pgList').hidden = true; $('pgEdit').hidden = false; window.scrollTo(0, 0);
  }
  const closeEditor = () => {
    if (dirty && !confirm('لديك تغييرات غير محفوظة. الخروج بدون حفظ؟')) return;
    dirty = false; $('pgEdit').hidden = true; $('pgList').hidden = false;
  };
  $('pgBack').addEventListener('click', closeEditor);
  $('pgCancel').addEventListener('click', closeEditor);
  $('pgAdd').addEventListener('click', () => openEditor(null));
  $('pgActive').addEventListener('click', () => { if (canEdit) { setT($('pgActive'), !isOn($('pgActive'))); dirty = true; } });
  $('pgEdit').addEventListener('input', () => { dirty = true; });
  $('pgEdit').addEventListener('submit', async e => {
    e.preventDefault();
    if (!canEdit) return;
    $('pgEdit').querySelectorAll('.ferr').forEach(x => { x.textContent = ''; });
    const html = quill.getText().trim() || /<img/i.test(quill.root.innerHTML) ? quill.getSemanticHTML().replace(/&nbsp;/g, ' ') : '';
    const body = { title: $('pgTitle').value.trim(), slug: $('pgSlug').value.trim() || null, content: html,
      meta_title: $('pgMetaT').value.trim() || null, meta_description: $('pgMetaD').value.trim() || null,
      footer_column: +$('pgCol').value, is_active: isOn($('pgActive')) };
    const b = $('pgSave'); b.disabled = true; msg($('pgEMsg'), 'جارٍ الحفظ…');
    try {
      const r = await Api.post(editing ? 'admin/pages/' + editing.id : 'admin/pages', body);
      editing = r.page; dirty = false;
      const i = pages.findIndex(p => p.id === r.page.id);
      if (i >= 0) pages[i] = r.page; else pages.push(r.page);
      draw();
      $('pgEditTitle').textContent = `تعديل: ${r.page.title}`; $('pgSlug').value = r.page.slug; $('pgView').hidden = false; $('pgView').href = r.page.url;
      msg($('pgEMsg'), '✓ ' + r.message, 'ok');
    } catch (err) {
      Object.entries(err.fields || {}).forEach(([k, v]) => { const el = $('pgEdit').querySelector(`[data-err="${k}"]`); if (el) el.textContent = [].concat(v)[0]; });
      msg($('pgEMsg'), err.fields ? 'راجع الحقول المعلّمة.' : err.message, 'err');
    } finally { b.disabled = false; }
  });

  // ===== البنر الرئيسي (واجهة المتجر) =====
  let heroImg = '';
  function heroPreview() {
    const p = $('heroPrev');
    p.querySelector('b').innerHTML = esc($('heroTitle2').value).replace(/\n/g, '<br>') || 'عنوان البنر';
    p.querySelector('p').textContent = $('heroText').value;
    p.querySelector('span').textContent = $('heroBtn').value;
    p.querySelector('span').hidden = !$('heroBtn').value;
    p.style.backgroundImage = heroImg ? `linear-gradient(90deg, rgba(15,17,17,.15), rgba(15,17,17,.72)), url("${heroImg}")` : '';
    p.classList.toggle('off', !isOn($('heroOn')));
    $('heroNoImg').hidden = !heroImg;
  }
  async function loadHero() {
    try {
      const { hero: h } = await Api.get('admin/hero');
      setT($('heroOn'), h.enabled !== false);
      $('heroTitle2').value = h.title || ''; $('heroText').value = h.text || ''; $('heroBtn').value = h.button_text || ''; $('heroLink').value = h.button_link || '';
      heroImg = h.image || ''; heroPreview();
    } catch (e) { msg($('heroMsg'), e.message, 'err'); }
  }
  $('heroForm').addEventListener('input', heroPreview);
  $('heroOn').addEventListener('click', () => { if (canEdit) { setT($('heroOn'), !isOn($('heroOn'))); heroPreview(); } });
  $('heroPick').addEventListener('click', async () => { const f = await MediaLibrary.pick({ title: 'صورة خلفية البنر' }); if (f) { heroImg = f.url; heroPreview(); } });
  $('heroNoImg').addEventListener('click', () => { heroImg = ''; heroPreview(); });
  $('heroForm').addEventListener('submit', async e => {
    e.preventDefault();
    if (!canEdit) return;
    $('heroForm').querySelectorAll('.ferr').forEach(x => { x.textContent = ''; });
    const b = $('heroSave'); b.disabled = true;
    try {
      const r = await Api.put('admin/hero', { enabled: isOn($('heroOn')), title: $('heroTitle2').value, text: $('heroText').value,
        button_text: $('heroBtn').value, button_link: $('heroLink').value.trim() || null, image: heroImg || null });
      msg($('heroMsg'), '✓ ' + r.message, 'ok');
    } catch (err) {
      Object.entries(err.fields || {}).forEach(([k, v]) => { const el = $('heroForm').querySelector(`[data-err="${k}"]`); if (el) el.textContent = [].concat(v)[0]; });
      msg($('heroMsg'), err.fields ? 'راجع الحقول المعلّمة.' : err.message, 'err');
    } finally { b.disabled = false; }
  });

  function applyRole() {
    $('pgReadonly').hidden = canEdit;
    $('pgAdd').hidden = !canEdit;
    document.querySelectorAll('#ftForm input, #ftForm textarea, #ftSave, #heroForm input, #heroForm textarea, #heroSave, #heroPick').forEach(el => { el.disabled = !canEdit; });
  }
  function setRole(admin) { canEdit = admin.role !== 'staff'; if (pages.length) draw(); applyRole(); }
  if (window.AdminMe) setRole(window.AdminMe);
  document.addEventListener('admin:ready', e => setRole(e.detail));
  document.addEventListener('dash:view', e => { if (e.detail === 'pages') load(); if (e.detail === 'storefront') loadHero(); });
  if (location.hash === '#pages') load();
  if (/^#storefront(\/|$)/.test(location.hash)) loadHero();   // ومعه ‎#storefront/width و ‎/other
})();
