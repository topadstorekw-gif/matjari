// لوحة التحكم ← واجهة المتجر ← سلايدر الصفحة الرئيسية: إضافة شرائح وصورها (كمبيوتر/تابلت/جوال) وروابطها، الترتيب، الإيقاف، والحذف
(function () {
  const $ = id => document.getElementById(id);
  if (!$('slForm')) return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const ICON = {
    up: '<svg viewBox="0 0 24 24"><path d="m6 15 6-6 6 6"/></svg>',
    down: '<svg viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></svg>',
    edit: '<svg viewBox="0 0 24 24"><path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/></svg>',
    del: '<svg viewBox="0 0 24 24"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/></svg>'
  };
  let data = null, cfg = null, loaded = false, loading = false, canEdit = true, editing = -1, draft = null, saving = false;
  const products = new Map();   // id → {id, name}

  const setTg = (b, on) => { b.classList.toggle('on', !!on); b.setAttribute('aria-checked', !!on); };
  const isOn = b => b.getAttribute('aria-checked') === 'true';
  const msg = (t, type) => { $('slMsg').textContent = t || ''; $('slMsg').className = 'save-msg ' + (type || ''); };

  async function load(force) {
    if ((loaded && !force) || loading) return;
    loading = true;
    try {
      data = await Api.get('admin/slider');
      cfg = JSON.parse(JSON.stringify(data.slider));
      data.products.forEach(p => products.set(p.id, p));
      loaded = true;
      render();
    } catch (e) { msg(e.message, 'err'); }
    finally { loading = false; }
  }

  function linkText(s) {
    const find = (list, id) => list.find(x => x.id === id);
    if (s.link_type === 'category') { const c = find(data.categories, s.link_id); return c ? '📂 قسم: ' + c.name_ar + (c.is_active ? '' : ' (مخفي)') : '⚠ القسم محذوف'; }
    if (s.link_type === 'brand') { const b = find(data.brands, s.link_id); return b ? '🏷️ علامة: ' + (b.name_ar || b.name) + (b.is_active ? '' : ' (مخفية)') : '⚠ العلامة محذوفة'; }
    if (s.link_type === 'product') { const p = products.get(s.link_id); return p ? '📦 منتج: ' + p.name + (p.is_visible === false ? ' (مخفي)' : '') : '📦 منتج #' + s.link_id; }
    if (s.link_type === 'url') return '🔗 ' + s.link_url;
    return 'بدون رابط';
  }

  function render() {
    setTg($('slOn'), cfg.enabled);
    $('slAuto').checked = !!cfg.autoplay;
    $('slInt').value = String(cfg.interval || 5);
    if (!$('slFx').options.length) $('slFx').innerHTML = Object.entries(data.effects || {}).map(([k, v]) => `<option value="${k}">${esc(v)}</option>`).join('');
    $('slFx').value = cfg.effect || 'slide';
    const sh = cfg.shadow || { enabled: true, strength: 40, color: '#0f1111' };
    setTg($('slShOn'), sh.enabled);
    $('slShK').value = sh.strength; $('slShKv').textContent = sh.strength + '%'; $('slShC').value = sh.color;
    $('slShK').disabled = $('slShC').disabled = !sh.enabled || !canEdit;
    [$('slFx'), $('slShOn')].forEach(x => { x.disabled = !canEdit; });
    demo();
    const list = cfg.slides || [];
    $('slEmpty').hidden = list.length > 0;
    $('slAdd').disabled = !canEdit || list.length >= data.max;
    $('slList').innerHTML = list.map((s, i) => {
      const extra = [s.image.tablet ? 'تابلت' : '', s.image.mobile ? 'جوال' : ''].filter(Boolean);
      return `<li class="sl-row${s.active ? '' : ' off'}" data-i="${i}">
        <span class="sl-n">${i + 1}</span>
        <img class="sl-thumb" src="/${esc(s.image.desktop.url)}" alt="" loading="lazy">
        <div class="sl-info">
          <b>${esc(s.alt || 'شريحة ' + (i + 1))}</b>
          <small>${esc(linkText(s))}</small>
          <small class="sl-devs">🖥️ كمبيوتر${extra.length ? ' + ' + extra.join(' + ') : ' (للكل)'}</small>
        </div>
        ${canEdit ? `<div class="sl-acts">
          <button type="button" class="tg${s.active ? ' on' : ''}" role="switch" aria-checked="${s.active}" aria-label="إظهار الشريحة ${i + 1}" data-act="toggle"></button>
          <button type="button" class="ic" data-act="up" aria-label="لأعلى" title="لأعلى"${i === 0 ? ' disabled' : ''}>${ICON.up}</button>
          <button type="button" class="ic" data-act="down" aria-label="لأسفل" title="لأسفل"${i === list.length - 1 ? ' disabled' : ''}>${ICON.down}</button>
          <button type="button" class="ic" data-act="edit" aria-label="تعديل" title="تعديل">${ICON.edit}</button>
          <button type="button" class="ic" data-act="del" aria-label="حذف" title="حذف">${ICON.del}</button>
        </div>` : ''}
      </li>`;
    }).join('');
  }

  // كل تغيير يُحفظ مباشرة
  async function save(next, okText) {
    if (!canEdit || saving) return false;
    saving = true;
    msg('جارٍ الحفظ…');
    try {
      const r = await Api.put('admin/slider', next);
      cfg = JSON.parse(JSON.stringify(r.slider));
      render();
      msg('✓ ' + (okText || r.message), 'ok');
      return true;
    } catch (err) {
      render();
      msg(err.message, 'err');
      throw err;
    } finally { saving = false; }
  }
  const withSlides = slides => ({ ...cfg, slides });

  $('slOn').addEventListener('click', () => { if (!canEdit || !loaded) return; save({ ...cfg, enabled: !cfg.enabled }).catch(() => {}); });
  $('slAuto').addEventListener('change', () => save({ ...cfg, autoplay: $('slAuto').checked }).catch(() => {}));
  $('slInt').addEventListener('change', () => save({ ...cfg, interval: Number($('slInt').value) }).catch(() => {}));
  // الحركة والظل: معاينة فورية ثم حفظ
  const shadowNow = () => ({ enabled: isOn($('slShOn')), strength: Number($('slShK').value), color: $('slShC').value });
  let shTimer = 0;
  const saveShadow = () => { clearTimeout(shTimer); demo(); shTimer = setTimeout(() => save({ ...cfg, shadow: shadowNow() }, 'تم حفظ الظل.').catch(() => {}), 450); };
  $('slFx').addEventListener('change', () => { demo(); save({ ...cfg, effect: $('slFx').value }, 'تم حفظ الحركة.').catch(() => {}); });
  $('slShOn').addEventListener('click', () => { if (!canEdit || !loaded) return; setTg($('slShOn'), !isOn($('slShOn'))); $('slShK').disabled = $('slShC').disabled = !isOn($('slShOn')); saveShadow(); });
  $('slShK').addEventListener('input', () => { $('slShKv').textContent = $('slShK').value + '%'; saveShadow(); });
  $('slShC').addEventListener('input', saveShadow);
  $('slSw').addEventListener('click', e => { const b = e.target.closest('[data-c]'); if (!b || $('slShC').disabled) return; $('slShC').value = b.dataset.c; saveShadow(); });

  // نفس حساب الظل في الخادم (HomeSlider::shadowCss)
  function shadowCss(sh) {
    if (!sh.enabled) return 'none';
    const k = Math.max(0, Math.min(100, sh.strength)) / 100, h = sh.color.replace('#', '');
    const [r, g, b] = [0, 2, 4].map(i => parseInt(h.slice(i, i + 2), 16));
    const y = Math.round(2 + k * 14), blur = Math.round(6 + k * 30), a = Math.round((0.08 + k * 0.55) * 100) / 100;
    return `0 ${y}px ${blur}px -${Math.round(y / 3)}px rgba(${r},${g},${b},${a})`;
  }
  // المعاينة: 3 شرائح تتحرك بالحركة المختارة كل ثانيتين
  let demoTimer = 0, demoI = 0;
  function demo() {
    const box = $('slDemo'), t = box.querySelector('.sl-demo-t'), ss = [...t.children];
    box.dataset.effect = $('slFx').value || 'slide';
    box.style.boxShadow = shadowCss(shadowNow());
    const paint = () => {
      const r0 = t.getBoundingClientRect(), cx = r0.left + r0.width / 2;
      ss.forEach(s => {
        const r = s.getBoundingClientRect(), p = Math.max(-1, Math.min(1, ((r.left + r.width / 2) - cx) / (r.width || 1)));
        s.style.setProperty('--p', p.toFixed(4)); s.style.setProperty('--a', Math.abs(p).toFixed(4)); s.style.setProperty('--o', p > 0 ? '0%' : '100%');
        s.style.zIndex = String(100 - Math.round(Math.abs(p) * 50));
      });
    };
    if (!t.dataset.on) {
      t.dataset.on = '1';
      t.addEventListener('scroll', () => requestAnimationFrame(paint), { passive: true });
    }
    paint();
    clearInterval(demoTimer);
    demoTimer = setInterval(() => {
      if (!box.offsetParent) return;
      demoI = (demoI + 1) % ss.length;
      const r = ss[demoI].getBoundingClientRect(), r0 = t.getBoundingClientRect();
      t.scrollBy({ left: (r.left + r.width / 2) - (r0.left + r0.width / 2), behavior: 'smooth' });
    }, 2000);
  }

  $('slList').addEventListener('click', e => {
    const b = e.target.closest('[data-act]'); if (!b || !canEdit) return;
    const i = +b.closest('.sl-row').dataset.i;
    const slides = cfg.slides.map(s => ({ ...s }));
    const act = b.dataset.act;
    if (act === 'edit') { openDlg(i); return; }
    if (act === 'toggle') { slides[i].active = !slides[i].active; save(withSlides(slides), slides[i].active ? 'الشريحة ظاهرة.' : 'الشريحة متوقفة.').catch(() => {}); return; }
    if (act === 'up' || act === 'down') {
      const j = act === 'up' ? i - 1 : i + 1;
      [slides[i], slides[j]] = [slides[j], slides[i]];
      save(withSlides(slides), 'تم الترتيب.').then(() => $('slList').querySelector(`[data-i="${j}"] [data-act="${act}"]`)?.focus()).catch(() => {});
      return;
    }
    if (act === 'del' && confirm('حذف الشريحة ' + (i + 1) + '؟ (الصورة تبقى في مكتبة الوسائط)')) {
      slides.splice(i, 1);
      save(withSlides(slides), 'تم حذف الشريحة.').catch(() => {});
    }
  });

  // ===== نافذة الشريحة =====
  const dlg = $('slDlg');
  dlg.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => dlg.close()));
  $('slActive').addEventListener('click', () => setTg($('slActive'), !isOn($('slActive'))));

  function catOptions() {
    const cats = data.categories, out = [];
    const walk = (pid, d) => cats.filter(c => (c.parent_id || null) === pid).forEach(c => { out.push(`<option value="${c.id}">${'— '.repeat(d)}${esc(c.name_ar)}${c.is_active ? '' : ' (مخفي)'}</option>`); walk(c.id, d + 1); });
    walk(null, 0);
    return '<option value="">اختر القسم</option>' + out.join('');
  }

  function drawImgs() {
    $('slImgs').innerHTML = Object.entries(data.sizes).map(([k, sz]) => {
      const im = draft.image[k];
      let warn = '';
      if (im && im.w && im.h) {
        const want = sz.w / sz.h, got = im.w / im.h;
        if (Math.abs(got - want) / want > 0.08) warn = `أبعاد الصورة ${im.w}×${im.h} — سيُقص جزء منها. الأفضل ${sz.w}×${sz.h}.`;
        else if (im.w < sz.w * 0.6) warn = `الصورة صغيرة (${im.w}×${im.h}) وقد تظهر غير واضحة.`;
      }
      return `<div class="sl-img" data-k="${k}">
        <div class="sl-img-head"><b>${k === 'desktop' ? '🖥️' : '📱'} ${sz.label}</b><small dir="ltr">${sz.w} × ${sz.h}</small>${k === 'desktop' ? '<em>مطلوبة</em>' : '<span class="opt">اختيارية</span>'}</div>
        <button type="button" class="sl-drop" style="aspect-ratio:${sz.w}/${sz.h}" data-pick="${k}" aria-label="اختيار صورة ${sz.label}">
          ${im ? `<img src="/${esc(im.url)}" alt="">` : `<span>${k === 'desktop' ? '+ اختيار صورة' : 'تُستخدم صورة ' + (k === 'mobile' && draft.image.tablet ? 'التابلت' : 'الكمبيوتر')}</span>`}
        </button>
        <div class="sl-img-btns"><button type="button" class="btn o" data-pick="${k}">${im ? 'تغيير' : 'اختيار'}</button>${im && k !== 'desktop' ? `<button type="button" class="link" data-rm="${k}">إزالة</button>` : ''}</div>
        ${warn ? `<small class="sl-warn">⚠ ${esc(warn)}</small>` : ''}
        <small class="ferr" data-err="image.${k}"></small>
      </div>`;
    }).join('');
  }
  $('slImgs').addEventListener('click', async e => {
    const rm = e.target.closest('[data-rm]');
    if (rm) { delete draft.image[rm.dataset.rm]; drawImgs(); return; }
    const b = e.target.closest('[data-pick]'); if (!b) return;
    const k = b.dataset.pick, sz = data.sizes[k];
    const f = await MediaLibrary.pick({ title: `صورة ${sz.label} (${sz.w} × ${sz.h})` });
    if (!f) return;
    draft.image[k] = { url: String(f.url).replace(/^\//, ''), w: f.width || 0, h: f.height || 0 };
    if (k === 'desktop' && !$('slAlt').value.trim() && f.alt) $('slAlt').value = f.alt;
    drawImgs();
  });

  function linkFields() {
    const t = $('slLinkType').value;
    dlg.querySelectorAll('[data-lt]').forEach(f => { f.hidden = f.dataset.lt !== t; });
  }
  $('slLinkType').addEventListener('change', linkFields);
  function drawPicked() {
    const p = products.get(draft.product);
    $('slPicked').innerHTML = p ? `✓ ${esc(p.name)} <button type="button" class="link" id="slPClear">تغيير</button>` : '';
    $('slPQ').hidden = !!p;
  }
  $('slPicked').addEventListener('click', e => { if (e.target.id === 'slPClear') { draft.product = null; drawPicked(); $('slPQ').focus(); } });

  // بحث المنتجات
  let pt = null, ptok = 0;
  $('slPQ').addEventListener('input', () => {
    clearTimeout(pt);
    pt = setTimeout(async () => {
      const my = ++ptok;
      try {
        const r = await Api.get('admin/slider/products?q=' + encodeURIComponent($('slPQ').value.trim()));
        if (my !== ptok) return;
        $('slPRes').innerHTML = r.products.map(p => `<li><button type="button" data-pid="${p.id}">${p.image ? `<img src="${esc(p.image)}" alt="" loading="lazy">` : '<i></i>'}<span>${esc(p.name)}<small>${p.sku ? esc(p.sku) : ''}</small></span></button></li>`).join('') || '<li class="hint">لا نتائج</li>';
        $('slPRes')._items = r.products;
        $('slPRes').hidden = false;
      } catch (_) {}
    }, 250);
  });
  $('slPQ').addEventListener('focus', () => { if (!$('slPRes').innerHTML) $('slPQ').dispatchEvent(new Event('input')); else $('slPRes').hidden = false; });
  $('slPQ').addEventListener('keydown', e => { if (e.key === 'Escape' && !$('slPRes').hidden) { e.preventDefault(); e.stopPropagation(); $('slPRes').hidden = true; } });
  $('slPRes').addEventListener('click', e => {
    const b = e.target.closest('[data-pid]'); if (!b) return;
    const p = ($('slPRes')._items || []).find(x => x.id === +b.dataset.pid); if (!p) return;
    products.set(p.id, { id: p.id, name: p.name });
    draft.product = p.id;
    $('slPRes').hidden = true; $('slPQ').value = '';
    drawPicked();
  });
  document.addEventListener('click', e => { if (!e.target.closest('#slDlg .cp-psearch')) $('slPRes').hidden = true; });

  function openDlg(i) {
    editing = i;
    const s = i >= 0 ? cfg.slides[i] : null;
    draft = { image: JSON.parse(JSON.stringify(s ? s.image : {})), product: s && s.link_type === 'product' ? s.link_id : null };
    dlg.querySelectorAll('.ferr').forEach(x => { x.textContent = ''; });
    $('slDlgMsg').textContent = ''; $('slDlgMsg').className = 'save-msg';
    $('slDlgT').textContent = s ? `تعديل الشريحة ${i + 1}` : 'شريحة جديدة';
    $('slAlt').value = s ? s.alt || '' : '';
    $('slLinkType').value = s ? s.link_type : 'category';
    $('slCat').innerHTML = catOptions();
    $('slCat').value = s && s.link_type === 'category' ? String(s.link_id) : '';
    $('slBrand').innerHTML = '<option value="">اختر العلامة</option>' + data.brands.map(b => `<option value="${b.id}">${esc(b.name_ar || b.name)}${b.is_active ? '' : ' (مخفية)'}</option>`).join('');
    $('slBrand').value = s && s.link_type === 'brand' ? String(s.link_id) : '';
    $('slUrl').value = s && s.link_type === 'url' ? s.link_url : '';
    $('slNewTab').checked = !!(s && s.new_tab);
    setTg($('slActive'), s ? s.active : true);
    $('slPQ').value = ''; $('slPRes').hidden = true; $('slPRes').innerHTML = '';
    drawImgs(); linkFields(); drawPicked();
    dlg.showModal();
  }
  $('slAdd').addEventListener('click', () => { if (canEdit && loaded) openDlg(-1); });

  $('slDlgForm').addEventListener('submit', async e => {
    e.preventDefault();
    dlg.querySelectorAll('.ferr').forEach(x => { x.textContent = ''; });
    const t = $('slLinkType').value;
    const err = (k, m) => { const el = dlg.querySelector(`[data-lt="${t}"] [data-err="${k}"]`) || dlg.querySelector(`[data-err="${k}"]`); if (el) el.textContent = m; $('slDlgMsg').textContent = m; $('slDlgMsg').className = 'save-msg err'; };
    if (!draft.image.desktop) return err('image.desktop', 'اختر صورة الكمبيوتر.');
    const linkId = t === 'category' ? +$('slCat').value : t === 'brand' ? +$('slBrand').value : t === 'product' ? draft.product : null;
    if (['category', 'brand', 'product'].includes(t) && !linkId) return err('link_id', { category: 'اختر القسم.', brand: 'اختر العلامة التجارية.', product: 'اختر المنتج.' }[t]);
    if (t === 'url' && !/^(\/|https?:\/\/)/i.test($('slUrl').value.trim())) return err('link_url', 'الرابط يبدأ بـ / (مثل /deals) أو https://');
    const old = editing >= 0 ? cfg.slides[editing] : {};
    const slide = {
      id: old.id || '', active: isOn($('slActive')), alt: $('slAlt').value.trim(), image: draft.image,
      link_type: t, link_id: linkId || null, link_url: t === 'url' ? $('slUrl').value.trim() : '', new_tab: t === 'url' && $('slNewTab').checked
    };
    const slides = cfg.slides.map(s => ({ ...s }));
    if (editing >= 0) slides[editing] = slide; else slides.push(slide);
    $('slDlgSave').disabled = true;
    try {
      await save(withSlides(slides), editing >= 0 ? 'تم حفظ الشريحة.' : 'تمت إضافة الشريحة.');
      dlg.close();
    } catch (er) {
      const pos = editing >= 0 ? editing : slides.length - 1;
      Object.entries(er.fields || {}).forEach(([k, m]) => {
        const mm = /^slides\.(\d+)\.(.+)$/.exec(k);
        if (mm && +mm[1] === pos) err(mm[2].replace(/\.url$/, ''), [].concat(m)[0]);
      });
      $('slDlgMsg').textContent = er.message; $('slDlgMsg').className = 'save-msg err';
    } finally { $('slDlgSave').disabled = false; }
  });

  function applyRole(admin) {
    canEdit = admin.role !== 'staff';
    [$('slOn'), $('slAuto'), $('slInt')].forEach(el => { el.disabled = !canEdit; });
    if (loaded) render();
  }
  if (window.AdminMe) applyRole(window.AdminMe);
  document.addEventListener('admin:ready', e => applyRole(e.detail));
  document.addEventListener('dash:view', e => { if (e.detail === 'storefront') load(); });
  if (/^#storefront(\/|$)/.test(location.hash)) load();   // ومعه ‎#storefront/width و ‎/other
})();
