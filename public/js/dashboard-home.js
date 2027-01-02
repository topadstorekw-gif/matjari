// لوحة التحكم: واجهة المتجر — ترتيب أقسام الصفحة الرئيسية وإضافة أقسام المنتجات
(function () {
  const $ = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const list = $('hsList'), dlg = $('hsDlg'), form = $('hsForm');
  let sections = [], sources = {}, cats = [], loaded = false, canEdit = true, editing = null;
  let picked = [];   // الأقسام المختارة في البلوك بالترتيب
  const TYPE = {
    hero: ['البنر الرئيسي', 'الصورة الكبيرة أعلى الصفحة'],
    categories: ['بطاقات الأقسام', 'بطاقات تحت البنر، في كل بطاقة عنوان وأقسام بصورها'],
    brands: ['العلامات التجارية', 'غيّر شكلها، وحدد العلامات التي تظهر ورتّبها من زر التعديل'],
    deals: ['بوكس العروض', 'المنتجات المخفّضة تلقائياً بخلفية ملوّنة'],
    week: ['منتج الأسبوع', 'المنتجات والشكل من «التطبيق: تحكم وإحصاءات»']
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
    deals: '<svg viewBox="0 0 24 24"><path d="m19 5-14 14"/><circle cx="7" cy="7" r="2.5"/><circle cx="17" cy="17" r="2.5"/></svg>',
    week: '<svg viewBox="0 0 24 24"><path d="m12 3.5 2.6 5.4 5.9.8-4.3 4.1 1 5.9L12 16.9l-5.2 2.8 1-5.9L3.5 9.7l5.9-.8z"/></svg>',
    bundle: '<svg viewBox="0 0 24 24"><rect x="3" y="3" width="9" height="18" rx="2"/><path d="M6.5 18h2M18 8.5v7M14.5 12h7"/></svg>',
    tabs: '<svg viewBox="0 0 24 24"><path d="M3 9V6a1 1 0 0 1 1-1h5v4M9 9h12v9a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9zM12 5h3M18 5h2"/></svg>',
    carousel: '<svg viewBox="0 0 24 24"><rect x="2" y="7" width="5" height="10" rx="1"/><rect x="9.5" y="7" width="5" height="10" rx="1"/><rect x="17" y="7" width="5" height="10" rx="1"/></svg>',
    grid: '<svg viewBox="0 0 24 24"><rect x="4" y="4" width="7" height="7" rx="1"/><rect x="13" y="4" width="7" height="7" rx="1"/><rect x="4" y="13" width="7" height="7" rx="1"/><rect x="13" y="13" width="7" height="7" rx="1"/></svg>'
  };

  // طرق العرض (نفس HomeSectionController::LAYOUTS)؛ الجديدة لا تستخدم «شكل بطاقات المنتجات»
  const LAYOUT_NAMES = { carousel: 'متحرك', grid: 'ثابت', featured: 'منتج مميز + شبكة', list: 'قائمة مرقّمة', spot: 'عرض كبير متحرك', circles: 'دوائر', bento: 'فسيفساء', band: 'شريط بعرض الشاشة' };
  // أي منتجات تظهر أولاً (نفس SORTS في HomeSectionController)؛ «أحدث المنتجات» و«الأكثر مبيعاً» لها ترتيبها
  const sortNote = s => s.sort && s.sort !== 'new' ? ` · ${[...$('hsSort').options].find(o => o.value === s.sort)?.text || ''}` : '';
  const isView = l => !!LAYOUT_NAMES[l] && l !== 'carousel' && l !== 'grid';
  const syncLayout = () => {
    const v = form.querySelector('[name="layout"]:checked')?.value;
    $('hsStyleBox').hidden = isView(v);
    $('hsWidth').hidden = v === 'band';   // «شريط بعرض الشاشة» كامل دائماً
  };
  function msg(t, type) { const m = $('hsMsg'); m.textContent = t; m.className = 'save-msg ' + (type || ''); }
  async function load() {
    try {
      const r = await Api.get('admin/home-sections');
      sections = r.sections; sources = r.sources; loaded = true;
      render();
    } catch (e) { msg(e.message, 'err'); }
  }

  // «3 كماليات» بالعربي الصحيح
  const count = (n, one, two, few, many) => n === 1 ? one : n === 2 ? two : n >= 3 && n <= 10 ? `${n} ${few}` : `${n} ${many}`;
  const accN = n => count(n, 'كمالية واحدة', 'كماليتان', 'كماليات', 'كمالية');
  function bundleDetail(s) {
    const b = s.bundle, off = b.items.filter(i => !i.active).length, sp = b.items.filter(i => i.active && i.special !== null).length;
    return `${b.main ? `<bdi>${esc(b.main.name)}</bdi>` : 'لم يُختر الجهاز'} · ${b.items.length ? accN(b.items.length) : 'بدون كماليات'} · ${sp ? `${sp} بسعر خاص` : 'بدون سعر خاص'}${off ? ` · ${off === 1 ? 'واحدة' : off} موقوفة` : ''}${s.products && s.products < b.items.length - off ? ` · يظهر الآن ${s.products}` : ''}`;
  }
  // سبب عدم ظهور «كمّل جهازك» (نفس شروط Bundles::publicData)
  function bundleWhy(b) {
    return !b.main ? 'الجهاز محذوف، اختر جهازاً من زر التعديل' : b.main.hidden ? 'الجهاز مخفي في المتجر'
      : b.require_main && noStock(b.main) ? 'الجهاز نفد من المخزون' : 'لا توجد كماليات متوفرة';
  }
  const noStock = p => !p.hidden && p.stock !== null && p.stock <= 0 && !p.preorder;
  function tabsDetail(s) {
    const n = s.category_names.length;
    return `${n ? `<bdi>${esc(s.category_names.join('، '))}</bdi>` : 'بدون أقسام'} · حتى ${count(s.item_limit, 'منتج واحد', 'منتجين', 'منتجات', 'منتجاً')} لكل تبويب · ${LAYOUT_NAMES[s.view] || LAYOUT_NAMES.grid}${!isView(s.view) && s.style && s.style !== 'classic' ? ` · شكل «${esc(styleName(s.style))}»` : ''}${s.bar && s.bar !== 'pills' ? ` · شريط «${esc((TAB_BARS.find(x => x[0] === s.bar) || [])[1] || s.bar)}»` : ''}${sortNote(s)}${s.products && s.products < n ? ` · يظهر الآن ${s.products} من ${n}` : ''}`;
  }

  function render() {
    list.innerHTML = sections.map((s, i) => {
      const prod = s.type === 'products', deals = s.type === 'deals', bundle = s.type === 'bundle', tabs = s.type === 'tabs';
      const extraCards = s.type === 'categories' && s.deletable;
      const [name, sub] = prod || extraCards ? [s.title, null] : deals ? [`بوكس العروض: ${s.title}`, null] : bundle ? [s.title, null] : tabs ? [s.title ? `تبويبات: ${s.title}` : 'تبويبات أقسام', null] : TYPE[s.type];
      const detail = bundle ? bundleDetail(s) : tabs ? tabsDetail(s) : deals
        ? `<span class="dl-dot" style="background:${/^#[0-9a-f]{6}$/i.test(s.bg || '') ? s.bg : '#ec6b2c'}"></span>المنتجات المخفّضة تلقائياً · حتى ${s.item_limit} منتج`
        : prod
        ? `${s.source === 'category' ? (s.category_names.length > 1 ? `من ${s.category_names.length} أقسام: ${esc(s.category_names.join('، '))}` : `من قسم «${esc(s.category_names[0] || '—')}»`) : esc(sources[s.source] || '')} · ${LAYOUT_NAMES[s.layout] || 'متحرك'} · حتى ${s.item_limit} منتج${!isView(s.layout) && s.style && s.style !== 'classic' ? ` · شكل «${esc(styleName(s.style))}»` : ''}${sortNote(s)}`
        : s.type === 'categories'
          ? (Array.isArray(s.cards) ? (s.cards.length ? `${s.cards.length === 1 ? 'بطاقة واحدة' : s.cards.length === 2 ? 'بطاقتان' : s.cards.length + ' بطاقات'}: ${esc(s.cards.map(c => c.title).join('، '))}` : 'لا توجد بطاقات') : 'التصميم الحالي · اضغط ✎ لاختيار البطاقات والأقسام')
          : esc(sub);
      const empty = (prod || deals || bundle || tabs) && s.products === 0;
      return `<li data-id="${s.id}" class="${s.is_active ? '' : 'off'}">
        ${canEdit ? `<button type="button" class="grip" aria-label="اسحب لتغيير مكان ${esc(name)} (أو استخدم الأسهم)" title="اسحب للأعلى أو للأسفل"><svg viewBox="0 0 24 24"><circle cx="9" cy="6" r="1.6"/><circle cx="15" cy="6" r="1.6"/><circle cx="9" cy="12" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="9" cy="18" r="1.6"/><circle cx="15" cy="18" r="1.6"/></svg></button>` : ''}
        <span class="hs-n">${i + 1}</span>
        <span class="hs-ico ${prod ? s.layout : s.type}">${prod ? ICON[s.layout] || ICON[s.layout === 'list' || s.layout === 'featured' || s.layout === 'bento' ? 'grid' : 'carousel'] : ICON[s.type]}</span>
        <div class="cname">
          <b>${esc(name)}</b>
          <small>${detail}${prod || deals ? ` · ${s.products} ${s.products === 1 ? 'منتج ظاهر' : 'منتجات ظاهرة'}` : ''}${s.width === 'full' && s.layout !== 'band' ? ' · عرض كامل' : ''}${s.is_active ? '' : ' · <em>مخفي</em>'}</small>
          ${s.type === 'week' && s.is_active && !s.products ? '<small class="hs-warn">⚠ انتهى وقت العرض أو لا توجد منتجات ظاهرة، لن يظهر للعملاء</small>' : ''}
          ${empty && s.is_active ? `<small class="hs-warn">⚠ ${bundle ? bundleWhy(s.bundle) : 'لا توجد منتجات ظاهرة'}، لن يظهر هذا القسم للعملاء</small>` : ''}
        </div>
        <div class="cact">
          <button type="button" class="tg${s.is_active ? ' on' : ''}" role="switch" aria-checked="${s.is_active}" data-act="active" aria-label="إظهار ${esc(name)}"${canEdit ? '' : ' disabled'}></button>
          ${canEdit ? `
          <button type="button" class="cbtn" data-act="top" aria-label="نقل لأعلى الصفحة" title="لأعلى الصفحة"${i === 0 ? ' disabled' : ''}>${ICON.top}</button>
          <button type="button" class="cbtn" data-act="up" aria-label="رفع" title="رفع"${i === 0 ? ' disabled' : ''}>${ICON.up}</button>
          <button type="button" class="cbtn" data-act="down" aria-label="إنزال" title="إنزال"${i === sections.length - 1 ? ' disabled' : ''}>${ICON.down}</button>
          <button type="button" class="cbtn" data-act="bottom" aria-label="نقل لأسفل الصفحة" title="لأسفل الصفحة"${i === sections.length - 1 ? ' disabled' : ''}>${ICON.bottom}</button>
          ${prod ? `<button type="button" class="cbtn" data-act="edit" aria-label="تعديل ${esc(name)}" title="تعديل">${ICON.edit}</button>
          <button type="button" class="cbtn danger" data-act="del" aria-label="حذف ${esc(name)}" title="حذف">${ICON.del}</button>`
            : deals ? `<button type="button" class="cbtn" data-act="deals" aria-label="تعديل ${esc(name)}" title="تعديل">${ICON.edit}</button>
          <button type="button" class="cbtn danger" data-act="del" aria-label="حذف ${esc(name)}" title="حذف">${ICON.del}</button>`
            : bundle || tabs ? `<button type="button" class="cbtn" data-act="${s.type}" aria-label="تعديل ${esc(name)}" title="تعديل">${ICON.edit}</button>
          <button type="button" class="cbtn danger" data-act="del" aria-label="حذف ${esc(name)}" title="حذف">${ICON.del}</button>`
            : s.type === 'brands' ? `<button type="button" class="cbtn" data-act="brands" aria-label="شكل العلامات التجارية وتحديدها وترتيبها" title="شكل العلامات وتحديدها وترتيبها">${ICON.edit}</button>`
            : s.type === 'categories' ? `<button type="button" class="cbtn" data-act="cards" aria-label="تعديل بطاقات ${esc(name)}" title="تعديل البطاقات">${ICON.edit}</button>${s.deletable ? `<button type="button" class="cbtn danger" data-act="del" aria-label="حذف ${esc(name)}" title="حذف">${ICON.del}</button>` : '<span class="hs-fixed hs-fixed-1" title="البلوك الأساسي: يمكن إخفاؤه فقط"></span>'}`
            : '<span class="hs-fixed" title="قسم أساسي: يمكن إخفاؤه فقط"></span>'}` : ''}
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
    if (act === 'cards') return openCards(s);
    if (act === 'deals') return openDeals(s);
    if (act === 'bundle') return openBundle(s);
    if (act === 'tabs') return openTabs(s);
    if (act === 'brands') { hbSec = s; setW('hb', s); }
    if (act === 'brands') return document.dispatchEvent(new CustomEvent('home:brands'));   // dashboard-brands.js
    b.disabled = true;
    try {
      if (act === 'active') {
        const r = await Api.patch(`admin/home-sections/${s.id}/active`, { is_active: !s.is_active });
        if (s.type === 'week') document.dispatchEvent(new CustomEvent('home:week', { detail: r.section }));   // dashboard-appmanage.js: نفس الزر
        Object.assign(s, r.section); render(); msg('✓ ' + r.message + (s.type === 'bundle' && !s.is_active ? ' توقف السعر الخاص لكمالياته.' : ''), 'ok');
      } else if (act === 'del') {
        if (!confirm(s.type === 'bundle' ? `حذف «${s.title}» من الصفحة الرئيسية؟ يتوقف السعر الخاص لكمالياته، والمنتجات نفسها لن تُحذف.` : s.type === 'tabs' ? `حذف ${s.title ? `تبويبات «${s.title}»` : 'تبويبات الأقسام'} من الصفحة الرئيسية؟ الأقسام والمنتجات نفسها لن تُحذف.` : s.type === 'deals' ? `حذف «بوكس العروض» من الصفحة الرئيسية؟ المنتجات نفسها لن تُحذف.` : s.type === 'categories' ? `حذف بلوك «${s.title}» من الصفحة الرئيسية؟ الأقسام نفسها لن تُحذف.` : `حذف «${s.title}» من الصفحة الرئيسية؟ المنتجات نفسها لن تُحذف.`)) { b.disabled = false; return; }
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

  // عرض القسم (Box / Full) في كل نوافذ الإضافة والتعديل؛ نفس WIDTHS في HomeSectionController
  ['hs', 'tbs', 'dl', 'bdl', 'cc', 'hb'].forEach(k => {
    $(k + 'Width').innerHTML = `<legend>عرض القسم في الجوال والتابلت</legend>
      <label class="lp"><input type="radio" name="${k}_width" value="box" checked><span class="lp-card"><span class="lp-art lp-w lp-w-box"><i></i></span><b dir="ltr">Box</b><small>مسافة يمين ويسار وزوايا دائرية</small></span></label>
      <label class="lp"><input type="radio" name="${k}_width" value="full"><span class="lp-card"><span class="lp-art lp-w lp-w-full"><i></i></span><b dir="ltr">Full width</b><small>عرض الشاشة كامل بدون مسافة</small></span></label>
      <small class="hint">على الكمبيوتر يبقى القسم Box.</small>`;
  });
  const getW = k => $(k + 'Width').querySelector('input:checked')?.value || 'box';
  const setW = (k, s) => { $(k + 'Width').querySelectorAll('input').forEach(x => { x.checked = x.value === (s?.width || 'box'); }); };
  // العلامات التجارية: نافذتها تحفظ مباشرة (dashboard-brands.js)، والعرض مثلها
  let hbSec = null;
  $('hbWidth').addEventListener('change', async () => {
    const s = hbSec, m = $('hbMsg'), inputs = $('hbWidth').querySelectorAll('input'), say = (x, c) => { m.textContent = x; m.className = 'save-msg ' + c; };
    if (!s) return;
    const width = getW('hb');
    inputs.forEach(x => { x.disabled = true; });
    say('جارٍ الحفظ…', '');
    try {
      Object.assign(s, (await Api.post(`admin/home-sections/${s.id}`, { width })).section);
      render(); say('✓ تم الحفظ', 'ok');
    } catch (err) { setW('hb', s); say(err.message, 'err'); }
    finally { inputs.forEach(x => { x.disabled = false; }); }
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
    syncLayout();
    $('hsLimit').value = s?.item_limit || 12;
    $('hsLink').checked = s ? s.show_link : true;
    setStyle(s?.style || 'classic');
    setW('hs', s);
    $('hsSort').value = s?.sort || 'new';
    $('hsSave').textContent = s ? 'حفظ التعديلات' : 'إضافة القسم';
    syncSource();
    dlg.showModal();
    $('hsSource').focus();
  }
  // شكل بطاقات المنتجات (نفس PRODUCT_STYLES في HomeSectionController؛ classic = الشكل الأصلي)
  const PRODUCT_STYLES = [['classic', 'كلاسيكي (الحالي)'], ['clean', 'نظيف'], ['circle', 'صورة دائرية'], ['fab', 'زر دائري +'], ['dark', 'داكن'],
    ['tag', 'السعر على الصورة'], ['band', 'شريط كحلي للسعر'], ['row', 'أفقي'], ['tall', 'صورة طويلة'], ['shelf', 'رف'], ['mini', 'مضغوط'],
    ['polaroid', 'بولارويد'], ['ovbtn', 'زر فوق الصورة'], ['orange', 'برتقالي'], ['navy', 'زوايا دائرية وكحلي'], ['top', 'الاسم فوق الصورة'],
    ['price', 'السعر كبير'], ['overlay', 'النص داخل الصورة'], ['sticker', 'ملصق خصم'], ['pastel', 'ألوان باستيل'], ['line', 'خطوط فاصلة']];
  const psOptions = name => PRODUCT_STYLES.map(([v, t], i) => `<label class="psx"><input type="radio" name="${name}" value="${v}"><img src="images/ps/${v}.webp?v=2" alt="" loading="lazy" width="480" height="468"><span>${i ? i + '. ' : ''}${t}</span></label>`).join('');
  $('hsStyles').innerHTML = psOptions('style');
  $('tbsStyles').innerHTML = psOptions('tbs_style');   // نفس الأشكال في تبويبات الأقسام
  // شكل شريط أسماء الأقسام في التبويبات (نفس TAB_BARS في HomeSectionController؛ pills = الشكل الأصلي)، صور المعاينة images/ctb/<bar>.webp
  const TAB_BARS = [['pills', 'كبسولات (الحالي)'], ['photos', 'صور الأقسام'], ['line', 'خط برتقالي'], ['folder', 'تبويب متصل']];
  $('tbsBars').innerHTML = TAB_BARS.map(([v, t], i) => `<label class="psx"><input type="radio" name="tbs_bar" value="${v}"><img src="images/ctb/${v}.webp?v=1" alt="" loading="lazy" width="480" height="300"><span>${i ? i + '. ' : ''}${t}</span></label>`).join('');
  function styleName(v) { return (PRODUCT_STYLES.find(x => x[0] === v) || [v, v])[1]; }
  window.ProductStyles = PRODUCT_STYLES;   // تستخدمها أيضاً صفوف صفحة المنتج (dashboard-product-page.js)
  const setStyle = v => {
    const r = $('hsStyles').querySelector(`input[value="${v}"]`) || $('hsStyles').querySelector('input');
    r.checked = true;
  };
  function syncSource() { $('hsCatBox').hidden = $('hsSource').value !== 'category'; $('hsSortBox').hidden = ['latest', 'best'].includes($('hsSource').value); }

  // اختيار الأقسام: شجرة بمربعات اختيار + بحث، والمختارة تظهر أعلى القائمة
  function catTree(q, ids, full) {
    q = q.trim().toLowerCase();
    const kids = {};
    cats.forEach(x => { (kids[x.parent_id || 0] = kids[x.parent_id || 0] || []).push(x); });
    const show = new Set();
    if (q) cats.filter(c => c.name_ar.toLowerCase().includes(q)).forEach(c => { for (let p = c; p; p = cats.find(x => x.id === p.parent_id)) show.add(p.id); });
    const out = [];
    const walk = (pid, d) => (kids[pid] || []).forEach(c => {
      if (q && !show.has(c.id)) return;
      const on = ids.includes(c.id);
      out.push(`<label class="pe-cat" style="--d:${d}"><input type="checkbox" value="${c.id}"${on ? ' checked' : ''}${!on && full ? ' disabled' : ''}> <span>${esc(c.name_ar)}</span>${c.is_active ? '' : ' <em>(مخفي)</em>'}</label>`);
      walk(c.id, d + 1);
    });
    walk(0, 0);
    return out.join('') || '<p class="hint">لا توجد أقسام مطابقة.</p>';
  }
  function renderCats() {
    $('hsCats').innerHTML = catTree($('hsCatQ').value, picked);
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
  // بلوك بطاقات أقسام جديد: يُضاف في آخر الصفحة ويفتح محرر البطاقات مباشرة
  $('hsAddCards').addEventListener('click', async () => {
    const title = prompt('اسم البلوك (يظهر لك في لوحة التحكم فقط):', 'بطاقات الأقسام');
    if (title === null) return;
    try {
      const r = await Api.post('admin/home-sections', { type: 'categories', title: title.trim() });
      await load();
      msg('✓ ' + r.message, 'ok');
      list.querySelector(`li[data-id="${r.section.id}"]`)?.classList.add('flash');
      openCards(sections.find(x => x.id === r.section.id) || r.section);
    } catch (err) { msg(err.message, 'err'); }
  });
  dlg.addEventListener('click', e => { if (e.target === dlg) dlg.close(); });
  dlg.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => dlg.close()));
  form.addEventListener('input', e => e.target.closest('.fld')?.classList.remove('invalid'));
  // «منتج مميز + شبكة» مصمم لـ 7 منتجات: اختياره يضبط العدد على 7 إن كان أكثر
  form.addEventListener('change', e => { if (e.target.name === 'layout') { syncLayout(); if (e.target.value === 'featured' && Number($('hsLimit').value) > 7) $('hsLimit').value = 7; } });
  form.addEventListener('submit', async e => {
    e.preventDefault();
    const data = {
      source: $('hsSource').value,
      category_ids: $('hsSource').value === 'category' ? picked : [],
      title: $('hsTitle').value.trim(),
      layout: form.querySelector('[name="layout"]:checked').value,
      item_limit: Number($('hsLimit').value),
      show_link: $('hsLink').checked,
      width: getW('hs'),
      style: $('hsStyles').querySelector('input:checked')?.value || 'classic',
      sort: $('hsSortBox').hidden ? 'new' : $('hsSort').value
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

  // ===== بطاقات الأقسام =====
  const ccDlg = $('ccDlg'), ccList = $('ccList');
  let ccSection = null, ccCards = [];
  const MAX_CARDS = 8, MAX_CATS = 4;
  // شكل البطاقات في المتجر (نفس CARD_STYLES في HomeSectionController)
  const CARD_STYLES = [['classic', 'كلاسيكي'], ['soft', 'ناعم'], ['circles', 'دوائر'], ['dark', 'داكن'], ['pastel', 'ألوان باستيل'], ['feature', 'صورة كبيرة'], ['tiles', 'بطاقات عريضة'],
    ['strip', 'شريط مربعات ناعمة'], ['strip-photo', 'شريط صور كبيرة'], ['strip-color', 'شريط بطاقات ملوّنة'], ['strip-box', 'مربعات صغيرة']];
  $('ccStyles').innerHTML = CARD_STYLES.map(([v, t]) => `<label class="cs"><input type="radio" name="cc_style" value="${v}"><span class="cs-prev cs-${v}" aria-hidden="true"><i></i><span><b></b><b></b><b></b><b></b></span><u></u></span><span class="cs-t">${t}</span></label>`).join('');
  async function openCards(s) {
    ccSection = s;
    try { cats = (await Api.get('admin/categories')).categories; } catch (e) { msg(e.message, 'err'); return; }
    // أول مرة: نقترح بطاقات من الأقسام الرئيسية حتى يرى صاحب المتجر شكلاً جاهزاً يعدّل عليه
    ccCards = Array.isArray(s.cards) ? s.cards.map(c => ({ title: c.title, ids: [...c.category_ids], q: '', subs: { ...(c.subs || {}) } })) : suggest();
    if (!ccCards.length) ccCards = [{ title: '', ids: [], q: '', subs: {} }];
    const st = $('ccStyles').querySelector(`input[value="${s.style || 'classic'}"]`) || $('ccStyles').querySelector('input');
    st.checked = true;
    $('ccHead').value = s.head ?? '';
    $('ccView').querySelector(`input[value="${s.view === 'grid' ? 'grid' : 'scroll'}"]`).checked = true;
    $('ccBox').querySelectorAll('input').forEach(x => { x.checked = x.value === (s.box || 'classic'); });
    ccRows = s.rows ?? 2;
    ccOld = false;
    ccStrip();
    setW('cc', s);
    $('ccDlgTitle').textContent = s.deletable ? `بطاقات «${s.title}»` : 'بطاقات الأقسام';
    $('ccMsg').textContent = '';
    renderCards();
    ccDlg.showModal();
    // يبدأ من الأعلى حتى يظهر «شكل البطاقات»؛ على الجوال بدون فتح الكيبورد تلقائياً
    ccDlg.querySelector('.dlg-body').scrollTop = 0;
    if (matchMedia('(min-width: 700px)').matches) ccList.querySelector('input')?.focus({ preventScroll: true });
  }
  function suggest() {
    const tops = cats.filter(c => !c.parent_id && c.is_active);
    const out = [];
    for (let i = 0; i < Math.min(4, Math.ceil(tops.length / 4)); i++) {
      const group = tops.slice(i * 4, i * 4 + 4);
      if (group.length) out.push({ title: `تسوّق ${group[0].name_ar}`, ids: group.map(c => c.id), q: '', subs: {} });
    }
    return out;
  }
  const catById = id => cats.find(c => c.id === id);
  // شكل «بطاقات عريضة»: لكل قسم جملة صغيرة تحت اسمه
  const ccTiles = () => $('ccStyles').querySelector('input:checked')?.value === 'tiles';
  // «شريط الأقسام»: عنوان واحد فوق الشريط بدل عناوين البطاقات، وحركته، وصندوقه الخارجي (نفس STRIP_BOXES)
  $('ccBox').insertAdjacentHTML('beforeend', [['classic', 'الحالي'], ['plain', 'بدون صندوق'], ['round', 'بطاقة مدوّرة'], ['tint', 'لون هادئ'], ['bar', 'عنوان في شريط'], ['wide', 'Full width']]
    .map(([v, t]) => `<label class="lp"><input type="radio" name="cc_box" value="${v}"${v === 'classic' ? ' checked' : ''}><span class="lp-card"><span class="lp-art lp-bx lp-bx-${v}"><i></i></span><b>${t}</b></span></label>`).join(''));
  let ccOld = false;   // كان «الحالي» قبل اختيار «مربعات صغيرة»
  $('ccBox').addEventListener('change', () => { ccOld = false; ccStrip(); });
  // عدد الصفوف (لشكل «مربعات صغيرة» فقط): 1–4، و«كل الأقسام» للثابت
  let ccRows = 2;
  $('ccRows').addEventListener('change', e => { ccRows = Number(e.target.value); });
  $('ccView').addEventListener('change', () => ccStrip());
  const ccStrip = () => {
    const style = $('ccStyles').querySelector('input:checked')?.value || '', on = style.startsWith('strip'), sq = style === 'strip-box';
    const grid = $('ccView').querySelector('input:checked').value === 'grid';
    $('ccRowsF').hidden = !sq;
    // «مربعات صغيرة» بدون «الحالي»: تصميمها بطاقة مدوّرة، والرجوع لشكل ثاني يرجّع المختار قبلها
    const cl = $('ccBox').querySelector('input[value="classic"]');
    if (sq && cl.checked) { $('ccBox').querySelector('input[value="round"]').checked = true; ccOld = true; }
    else if (!sq && ccOld) { cl.checked = true; ccOld = false; }
    cl.closest('label').hidden = sq;
    const wd = $('ccBox').querySelector('input[value="wide"]');   // «بعرض الشاشة» لهذا الشكل فقط (الباقي لها Box/Full)
    if (!sq && wd.checked) cl.checked = true;
    wd.closest('label').hidden = !sq;
    // معها «Full width» ثم «Box» (= بطاقة مدوّرة) أول خيارين مثل باقي الأقسام. الترتيب يتغير مع الشكل فقط، حتى لا يضيع التركيز
    const rd = $('ccBox').querySelector('input[value="round"]').closest('label');
    rd.querySelector('b').textContent = sq ? 'Box' : 'بطاقة مدوّرة';
    if ((rd.previousElementSibling === wd.closest('label')) !== sq) {
      (sq ? ['wide', 'round', 'plain', 'tint', 'bar', 'classic'] : ['classic', 'plain', 'round', 'tint', 'bar', 'wide'])
        .forEach(v => $('ccBox').append($('ccBox').querySelector(`input[value="${v}"]`).closest('label')));
    }
    if (!grid && !ccRows) ccRows = 2;
    $('ccRows').innerHTML = [[1, 'صف واحد'], [2, 'صفين'], [3, '3 صفوف'], [4, '4 صفوف'], ...(grid ? [[0, 'كل الأقسام']] : [])].map(([v, t]) => `<option value="${v}"${v === ccRows ? ' selected' : ''}>${t}</option>`).join('');
    $('ccRowsH').textContent = grid ? 'الأقسام اللي تزيد عن الصفوف يوصل لها العميل من «عرض الكل».' : 'الأقسام اللي تزيد تظهر بالسحب يمين ويسار.';
    $('ccGridH').textContent = sq ? 'شبكة: 4 في السطر على الجوال، و8 على الآيباد' : 'شبكة: 4 في السطر على الجوال، و6 على الآيباد (الصور الكبيرة 4)';
    $('ccHeadF').hidden = $('ccView').hidden = $('ccBox').hidden = !on;
    $('ccWidth').hidden = on && $('ccBox').querySelector('input:checked').value !== 'classic';   // الأشكال الأربعة عرضها ثابت من تصميمها
  };
  $('ccStyles').addEventListener('change', () => { ccStrip(); if (ccSection) renderCards(); });
  function cardHtml(c, i) {
    const q = c.q.trim().toLowerCase();
    const kids = {};
    cats.forEach(x => { (kids[x.parent_id || 0] = kids[x.parent_id || 0] || []).push(x); });
    const show = new Set();
    if (q) cats.filter(x => x.name_ar.toLowerCase().includes(q)).forEach(x => { for (let p = x; p; p = catById(p.parent_id)) show.add(p.id); });
    const full = c.ids.length >= MAX_CATS;
    const opts = [];
    const walk = (pid, d) => (kids[pid] || []).forEach(x => {
      if (q && !show.has(x.id)) return;
      const on = c.ids.includes(x.id);
      opts.push(`<label class="pe-cat" style="--d:${d}"><input type="checkbox" value="${x.id}"${on ? ' checked' : ''}${!on && full ? ' disabled' : ''}> <span>${esc(x.name_ar)}</span>${x.is_active ? '' : ' <em>(مخفي)</em>'}</label>`);
      walk(x.id, d + 1);
    });
    walk(0, 0);
    return `<li data-i="${i}">
      <div class="cc-head"><span class="cc-h"><button type="button" class="grip" aria-label="اسحب لتغيير ترتيب البطاقة" title="اسحب للأعلى أو للأسفل"><svg viewBox="0 0 24 24"><circle cx="9" cy="6" r="1.6"/><circle cx="15" cy="6" r="1.6"/><circle cx="9" cy="12" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="9" cy="18" r="1.6"/><circle cx="15" cy="18" r="1.6"/></svg></button><b>البطاقة ${i + 1}</b></span>
        <span><button type="button" class="cbtn" data-cc="up" aria-label="تقديم البطاقة"${i === 0 ? ' disabled' : ''}>${ICON.up}</button><button type="button" class="cbtn" data-cc="down" aria-label="تأخير البطاقة"${i === ccCards.length - 1 ? ' disabled' : ''}>${ICON.down}</button><button type="button" class="cbtn danger" data-cc="del" aria-label="حذف البطاقة">${ICON.del}</button></span></div>
      <div class="fld"><label for="ccT${i}">عنوان البطاقة</label><input class="fi" id="ccT${i}" data-cc-title maxlength="60" value="${esc(c.title)}" placeholder="مثال: تسوّق السماعات"><small class="ferr"></small></div>
      <div class="cc-tiles">${c.ids.map(id => { const x = catById(id); return x ? `<span class="cc-tile">${x.image ? `<img src="${esc(x.image)}" alt="">` : '<i></i>'}<small>${esc(x.name_ar)}</small><button type="button" data-cc-unpick="${id}" aria-label="إزالة ${esc(x.name_ar)}">×</button></span>` : ''; }).join('')}${c.ids.length < MAX_CATS ? `<span class="cc-tile cc-empty">${MAX_CATS - c.ids.length === MAX_CATS ? 'اختر حتى 4 أقسام' : `+ ${MAX_CATS - c.ids.length}`}</span>` : ''}</div>
      ${ccTiles() && c.ids.length ? `<div class="cc-subs"><b>الجملة تحت اسم القسم (اختياري)</b>${c.ids.map(id => { const x = catById(id); return x ? `<label class="fld"><span>${esc(x.name_ar)}</span><input class="fi" data-cc-sub="${id}" maxlength="60" value="${esc(c.subs[id] || '')}" placeholder="مثال: صوت نقي لتجربة لعب أقوى"></label>` : ''; }).join('')}</div>` : ''}
      <details class="cc-pick"${c.ids.length ? '' : ' open'}><summary>اختيار الأقسام (${c.ids.length}/${MAX_CATS})</summary>
        <input class="fi pe-cat-q" data-cc-q value="${esc(c.q)}" type="search" placeholder="ابحث عن قسم" aria-label="بحث في الأقسام">
        <div class="pe-cats">${opts.join('') || '<p class="hint">لا توجد أقسام مطابقة.</p>'}</div>
      </details>
      <small class="ferr cc-err"></small>
    </li>`;
  }
  function renderCards(focusSel) {
    const open = [...ccList.querySelectorAll('details')].map(d => d.open);
    ccList.innerHTML = ccCards.map(cardHtml).join('');
    ccList.querySelectorAll('details').forEach((d, i) => { if (open[i] !== undefined) d.open = open[i]; });
    $('ccAdd').hidden = ccCards.length >= MAX_CARDS;
    if (focusSel) ccList.querySelector(focusSel)?.focus();
  }
  $('ccAdd').addEventListener('click', () => {
    ccCards.push({ title: '', ids: [], q: '', subs: {} });
    renderCards(`li[data-i="${ccCards.length - 1}"] [data-cc-title]`);
    ccList.lastElementChild?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  });
  ccList.addEventListener('input', e => {
    const li = e.target.closest('li'); if (!li) return;
    $('ccMsg').textContent = '';
    const c = ccCards[Number(li.dataset.i)];
    if (e.target.matches('[data-cc-title]')) { c.title = e.target.value; e.target.closest('.fld').classList.remove('invalid'); }
    if (e.target.matches('[data-cc-sub]')) c.subs[e.target.dataset.ccSub] = e.target.value;
    if (e.target.matches('[data-cc-q]')) { c.q = e.target.value; renderCards(`li[data-i="${li.dataset.i}"] [data-cc-q]`); }
  });
  ccList.addEventListener('change', e => {
    if (e.target.type !== 'checkbox') return;
    const li = e.target.closest('li'), c = ccCards[Number(li.dataset.i)], id = Number(e.target.value);
    $('ccMsg').textContent = '';
    c.ids = e.target.checked ? [...c.ids.filter(x => x !== id), id].slice(0, MAX_CATS) : c.ids.filter(x => x !== id);
    renderCards();
  });
  ccList.addEventListener('click', e => {
    const li = e.target.closest('li'); if (!li) return;
    const i = Number(li.dataset.i);
    const un = e.target.closest('[data-cc-unpick]');
    if (un) { ccCards[i].ids = ccCards[i].ids.filter(x => x !== Number(un.dataset.ccUnpick)); renderCards(); return; }
    const b = e.target.closest('[data-cc]');
    if (!b || b.disabled) return;
    if (b.dataset.cc === 'del') ccCards.splice(i, 1);
    else { const j = i + (b.dataset.cc === 'up' ? -1 : 1); [ccCards[i], ccCards[j]] = [ccCards[j], ccCards[i]]; }
    renderCards();
  });
  ccDlg.addEventListener('click', e => { if (e.target === ccDlg) ccDlg.close(); });
  ccDlg.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => ccDlg.close()));
  $('ccForm').addEventListener('submit', async e => {
    e.preventDefault();
    let bad = null;
    ccCards.forEach((c, i) => {
      const li = ccList.children[i];
      if (!c.title.trim()) { const f = li.querySelector('.fld'); f.classList.add('invalid'); f.querySelector('.ferr').textContent = 'اكتب عنوان البطاقة.'; bad = bad || li.querySelector('[data-cc-title]'); }
      if (!c.ids.length) { li.querySelector('.cc-err').textContent = 'اختر قسماً واحداً على الأقل.'; li.querySelector('details').open = true; bad = bad || li.querySelector('[data-cc-q]'); }
    });
    if (bad) { bad.focus(); bad.scrollIntoView({ block: 'center', behavior: 'smooth' }); $('ccMsg').textContent = 'أكمل البطاقات المحددة باللون الأحمر.'; $('ccMsg').className = 'save-msg err'; return; }
    const btn = $('ccSave');
    btn.disabled = true;
    $('ccMsg').textContent = 'جارٍ الحفظ…'; $('ccMsg').className = 'save-msg';
    try {
      const r = await Api.post(`admin/home-sections/${ccSection.id}`, { cards: ccCards.map(c => ({ title: c.title.trim(), category_ids: c.ids, subs: Object.fromEntries(c.ids.filter(id => (c.subs[id] || '').trim()).map(id => [id, c.subs[id].trim()])) })), style: $('ccStyles').querySelector('input:checked')?.value || 'classic', head: $('ccHead').value.trim(), view: $('ccView').querySelector('input:checked').value, box: $('ccBox').querySelector('input:checked').value, rows: ccRows, width: getW('cc') });
      ccDlg.close();
      await load();
      msg('✓ تم حفظ بطاقات الأقسام.', 'ok');
      list.querySelector(`li[data-id="${r.section.id}"]`)?.classList.add('flash');
    } catch (err) { $('ccMsg').textContent = err.message; $('ccMsg').className = 'save-msg err'; }
    finally { btn.disabled = false; }
  });

  // ===== الترتيب بالسحب (ماوس ولمس) =====
  Sortable.attach(list, {
    handle: '.grip',
    async onDrop(items) {
      const ids = items.map(li => Number(li.dataset.id));
      list.querySelectorAll('.hs-n').forEach((n, i) => { n.textContent = i + 1; });
      try {
        sections = (await Api.post('admin/home-sections/reorder', { ids })).sections;
        render();
        msg('✓ تم تحديث ترتيب الصفحة الرئيسية.', 'ok');
      } catch (err) { msg(err.message, 'err'); load(); }
    }
  });
  Sortable.attach(ccList, {
    handle: '.grip',
    onDrop(items) {
      ccCards = items.map(li => ccCards[Number(li.dataset.i)]);
      renderCards();
    }
  });

  // ===== بوكس العروض =====
  const dlDlg = $('dlDlg'), DL_BG = '#ec6b2c';
  const DL_COLORS = ['#ec6b2c', '#c7253e', '#e47911', '#febd69', '#232f3e', '#007185', '#067d62', '#6b3fc7', '#0f1111', '#f0f2f2'];
  let dlSection = null;
  const dlFg = hex => {   // نفس حساب المتجر (home.js): نص غامق على اللون الفاتح
    const n = parseInt(hex.slice(1), 16), c = [n >> 16, (n >> 8) & 255, n & 255].map(v => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; });
    return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2] > 0.4 ? '#0f1111' : '#fff';
  };
  function dlPaint() {
    const bg = $('dlBg').value.toLowerCase();
    $('dlHex').textContent = bg;
    $('dlDemo').style.background = bg; $('dlDemo').style.color = dlFg(bg);
    $('dlDemoT').textContent = $('dlTitle').value.trim() || 'أفضل العروض';
    $('dlDemo').querySelector('u').hidden = !$('dlLink').checked;
    $('dlSw').querySelectorAll('button').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.c === bg)));
  }
  $('dlSw').innerHTML = DL_COLORS.map(c => `<button type="button" data-c="${c}" style="background:${c}" aria-label="لون ${c}" title="${c}${c === DL_BG ? ' (تلقائي)' : ''}"></button>`).join('');
  $('dlSw').addEventListener('click', e => { const b = e.target.closest('[data-c]'); if (b) { $('dlBg').value = b.dataset.c; dlPaint(); } });
  $('dlAuto').addEventListener('click', () => { $('dlBg').value = DL_BG; dlPaint(); });
  ['dlBg', 'dlTitle', 'dlLink'].forEach(id => $(id).addEventListener('input', dlPaint));
  $('dlLink').addEventListener('change', dlPaint);
  function openDeals(s) {
    dlSection = s || null;
    $('dlDlgTitle').textContent = s ? 'تعديل بوكس العروض' : 'بوكس العروض الجديد';
    $('dlTitle').value = s?.title || 'أفضل العروض';
    $('dlBg').value = s?.bg || DL_BG;
    $('dlLimit').value = s?.item_limit || 12;
    setW('dl', s);
    $('dlLink').checked = s ? s.show_link : true;
    $('dlSave').textContent = s ? 'حفظ' : 'إضافة البوكس';
    $('dlMsg').textContent = '';
    dlDlg.querySelectorAll('.ferr').forEach(x => { x.textContent = ''; });
    dlPaint();
    dlDlg.showModal();
  }
  $('hsAddDeals').addEventListener('click', () => openDeals(null));
  dlDlg.addEventListener('click', e => { if (e.target === dlDlg) dlDlg.close(); });
  dlDlg.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => dlDlg.close()));
  $('dlForm').addEventListener('submit', async e => {
    e.preventDefault();
    const btn = $('dlSave');
    btn.disabled = true;
    dlDlg.querySelectorAll('.ferr').forEach(x => { x.textContent = ''; });
    $('dlMsg').textContent = 'جارٍ الحفظ…'; $('dlMsg').className = 'save-msg';
    const data = { type: 'deals', title: $('dlTitle').value.trim(), bg: $('dlBg').value.toLowerCase(), item_limit: Number($('dlLimit').value) || 12, width: getW('dl'), show_link: $('dlLink').checked };
    try {
      const r = await Api.post(dlSection ? `admin/home-sections/${dlSection.id}` : 'admin/home-sections', data);
      dlDlg.close();
      await load();
      msg('✓ ' + r.message, 'ok');
      const li = list.querySelector(`li[data-id="${r.section.id}"]`);
      li?.classList.add('flash'); li?.scrollIntoView({ block: 'center', behavior: 'smooth' });
    } catch (err) {
      Object.entries(err.fields || {}).forEach(([k, m]) => { const el = dlDlg.querySelector(`.ferr[data-for="${k}"]`); if (el) el.textContent = m[0]; });
      $('dlMsg').textContent = err.message; $('dlMsg').className = 'save-msg err';
    } finally { btn.disabled = false; }
  });

  // ===== «كمّل جهازك» وتبويبات الأقسام: أدوات مشتركة =====
  const kd = n => Number(n).toFixed(3);
  const imgTag = u => u ? `<img src="${esc(/^https?:/.test(u) ? u : '/' + String(u).replace(/^\//, ''))}" alt="" loading="lazy">` : '<i></i>';
  const moveBtns = (i, n, name) => `<span class="bdl-act">
      <button type="button" class="cbtn" data-mv="up" aria-label="رفع ${esc(name)}" title="رفع"${i ? '' : ' disabled'}>${ICON.up}</button>
      <button type="button" class="cbtn" data-mv="down" aria-label="إنزال ${esc(name)}" title="إنزال"${i < n - 1 ? '' : ' disabled'}>${ICON.down}</button>
      <button type="button" class="cbtn danger" data-mv="del" aria-label="إزالة ${esc(name)}" title="إزالة">${ICON.del}</button></span>`;
  // تنفيذ ↑ ↓ حذف على مصفوفة، ثم إعادة الرسم مع إبقاء التركيز على نفس الزر
  function moveIn(e, box, arr, redraw) {
    const b = e.target.closest('[data-mv]');
    if (!b || b.disabled) return;
    const i = [...box.children].indexOf(b.closest('li')), act = b.dataset.mv;
    let j = i;
    if (act === 'del') arr.splice(i, 1);
    else { j = act === 'up' ? i - 1 : i + 1; [arr[i], arr[j]] = [arr[j], arr[i]]; }
    redraw();
    const li = box.children[Math.min(j, arr.length - 1)];
    (li?.querySelector(`[data-mv="${act}"]:not(:disabled)`) || li?.querySelector('[data-mv]:not(:disabled)'))?.focus();
  }
  function setErr(box, key, text) { const el = box.querySelector(`.ferr[data-for="${key}"]`); if (el) el.textContent = text || ''; return el; }
  const clearErrs = box => box.querySelectorAll('.ferr').forEach(x => { x.textContent = ''; });
  const dlgMsg = (id, t, type) => { $(id).textContent = t || ''; $(id).className = 'save-msg ' + (type || ''); };
  [$('bdlDlg'), $('tbsDlg')].forEach(d => {
    d.addEventListener('click', e => { if (e.target === d) d.close(); });
    d.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => d.close()));
    // Enter في البحث لا يحفظ النافذة
    d.querySelectorAll('input[type="search"]').forEach(i => i.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); }));
  });
  // بعد الحفظ: القسم الجديد يكون آخر الصفحة، ننزل له ونوضّح طريقة نقله
  async function savedRow(r, isNew) {
    await load();
    msg('✓ ' + r.message + (isNew ? ' مكانه الآن آخر الصفحة، انقله بالأسهم ↑ ↓ أو بالسحب.' : ''), 'ok');
    const li = list.querySelector(`li[data-id="${r.section.id}"]`);
    li?.classList.add('flash'); li?.scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
  }

  // ===== نافذة «كمّل جهازك» (نفس قواعد App\Services\Bundles) =====
  const bdlDlg = $('bdlDlg'), bdlItems = $('bdlItems'), BDL_MAX = 12;
  const BDL_MODES = [['none', 'السعر العادي'], ['price', 'سعر خاص'], ['amount', 'خصم مبلغ'], ['percent', 'خصم نسبة %']];
  const BDL_ASK = { price: 'اكتب السعر الخاص', amount: 'اكتب مبلغ الخصم', percent: 'اكتب نسبة الخصم' };
  let bdlSection = null, bdlMain = null, bdlList = [];
  // أرقام لوحة المفاتيح العربية (٩٫٥) تُقبل أيضاً
  const toNum = v => { const t = String(v ?? '').trim().replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/[٫,،]/g, '.'); return t === '' ? 0 : /^\d*\.?\d*$/.test(t) && t !== '.' ? Number(t) : NaN; };
  const r3 = n => Math.round(Number(n.toFixed(6)) * 1000) / 1000;
  // {ok, special} أو {bad} نص الخطأ أو {ask} لم يُكتب رقم بعد
  function bdlCalc(it) {
    if (it.mode === 'none') return { ok: true };
    const raw = it.vals[it.mode] ?? '', v = r3(toNum(raw) || 0), p = it.price;
    if (Number.isNaN(toNum(raw))) return { bad: 'اكتب رقماً صحيحاً.' };
    if (v <= 0) return String(raw).trim() === '' ? { ask: BDL_ASK[it.mode] + '.' } : { bad: 'اكتب رقماً أكبر من صفر.' };
    if (p === null) return { ok: true };   // السعر غير معروف: الخادم يتحقق
    const s = r3(it.mode === 'price' ? v : it.mode === 'amount' ? p - v : p * (1 - v / 100));
    if (s > 0 && s < r3(p)) return { ok: true, special: s };
    return { bad: it.mode === 'price' ? `السعر الخاص لازم يكون أقل من السعر الحالي (${kd(p)} د.ك).`
      : s <= 0 ? `الخصم لازم يكون أقل من ${it.mode === 'percent' ? '100%' : `سعر المنتج (${kd(p)} د.ك)`}.` : 'الخصم صغير جداً، السعر ما يتغيّر.' };
  }
  function bdlBadges(p, isMain) {
    if (p.hidden) return `<em class="bdl-bad">مخفي في المتجر</em><small class="bdl-why">${isMain ? 'لن يظهر القسم كله للعملاء' : 'لن تظهر للعملاء'}</small>`;
    if (!noStock(p)) return p.preorder && p.stock <= 0 ? '<em class="bdl-pre">طلب مسبق</em>' : '';
    return `<em class="bdl-bad">نفد المخزون</em>${isMain ? ($('bdlReq').checked ? '<small class="bdl-why">لن يظهر القسم حتى يتوفر الجهاز</small>' : '') : '<small class="bdl-why">لن تظهر للعملاء حتى تتوفر</small>'}`;
  }
  const bdlInfo = (p, isMain) => `<span class="bdl-info"><b>${esc(p.name)}</b><span>${p.price !== null ? `<span class="bdl-pr"><bdi>${kd(p.price)}</bdi> د.ك</span>` : ''}${bdlBadges(p, isMain)}</span></span>`;
  // keep: تحديث البيانات فقط، والبحث المفتوح والتركيز يبقيان كما هما
  function drawBdlMain(keep) {
    const foc = document.activeElement?.id === 'bdlChange';
    $('bdlMain').innerHTML = bdlMain ? `<div class="bdl-main">${imgTag(bdlMain.image)}${bdlInfo(bdlMain, true)}<button type="button" class="btn o sm" id="bdlChange">تغيير</button></div>` : '';
    if (foc) $('bdlChange')?.focus({ preventScroll: true });
    if (!keep) $('bdlMainFind').hidden = !!bdlMain;
  }
  function drawBdlLine(li, it, strict) {
    const el = li.querySelector('.bdl-line'), c = bdlCalc(it);
    const t = c.bad || (strict && c.ask);
    el.className = 'bdl-line' + (t ? ' bad' : c.special ? ' good' : '');
    el.innerHTML = t || c.ask ? esc(t || c.ask) : c.special ? `<s><bdi>${kd(it.price)}</bdi></s> ← <b><bdi>${kd(c.special)}</bdi> د.ك</b> <span>(وفّر <bdi>${kd(it.price - c.special)}</bdi>)</span>` : 'تظهر بسعرها العادي.';
    const v = li.querySelector('[data-bv]');
    v.setAttribute('aria-invalid', String(!!t));
    return !t;
  }
  function drawBdlItems() {
    bdlItems.innerHTML = bdlList.map((it, i) => `<li class="bdl-it${it.active ? '' : ' off'}">
        <div class="bdl-top"><em class="bdl-n">${i + 1}</em>${imgTag(it.image)}${bdlInfo(it)}</div>${moveBtns(i, bdlList.length, it.name)}
        <div class="bdl-set">
          <span class="bdl-sw"><button type="button" class="tg${it.active ? ' on' : ''}" role="switch" aria-checked="${it.active}" data-on aria-label="إظهار ${esc(it.name)}"></button><span>${it.active ? 'ظاهرة' : 'موقوفة'}</span></span>
          <select class="fi" data-bm aria-label="سعر ${esc(it.name)}">${BDL_MODES.map(([v, t]) => `<option value="${v}"${v === it.mode ? ' selected' : ''}>${t}</option>`).join('')}</select>
          <span class="bdl-val"${it.mode === 'none' ? ' hidden' : ''}><input class="fi ltr" data-bv type="text" inputmode="decimal" autocomplete="off" maxlength="10" value="${esc(it.vals[it.mode] ?? '')}" aria-label="${BDL_ASK[it.mode] || 'القيمة'}"><i>${it.mode === 'percent' ? '%' : 'د.ك'}</i></span>
        </div>
        <p class="bdl-line" role="status"></p>
      </li>`).join('');
    [...bdlItems.children].forEach((li, i) => drawBdlLine(li, bdlList[i]));
    const full = bdlList.length >= BDL_MAX;
    $('bdlCount').textContent = `(${bdlList.length} من ${BDL_MAX})`;
    $('bdlQ').disabled = full;
    $('bdlQ').placeholder = full ? `وصلت الحد (${BDL_MAX} كمالية)` : 'ابحث باسم المنتج أو SKU لإضافته';
    if (full) bdlFind.close();   // يفرغ البحث حتى يظهر «وصلت الحد»
  }
  // حالة المنتج بعد اختياره من البحث: السعر الحالي والمخزون وظاهر أم مخفي
  async function bdlFill(p) {
    try {
      const x = (await Api.get('admin/products/' + p.id)).product;
      Object.assign(p, { price: x.sale_price ?? x.price, stock: x.stock_qty, preorder: x.preorder, hidden: !x.is_visible, image: p.image || x.images[0]?.thumb || null });
    } catch (e) { return; }   // تبقى بيانات البحث، والخادم يتحقق عند الحفظ
    if (p === bdlMain) return drawBdlMain(true);
    const li = bdlItems.children[bdlList.indexOf(p)];
    if (!li) return;
    li.querySelector('.bdl-info').outerHTML = bdlInfo(p);
    drawBdlLine(li, p);
  }
  // بحث المنتجات: q/box حقل البحث وقائمة النتائج، used(p) نص إذا كان المنتج مستخدماً
  function bdlSearch(q, box, used, onPick) {
    let t = 0, seq = 0, rows = [];
    const draw = () => {
      box.innerHTML = rows.length ? rows.map((p, i) => { const u = used(p); return `<button type="button" data-i="${i}"${u ? ' disabled' : ''}>${imgTag(p.image)}<b>${esc(p.name)}</b><span>${u || `<bdi>${kd(p.price)}</bdi> د.ك`}</span></button>`; }).join('') : '<p class="hint">لا توجد نتائج.</p>';
      box.hidden = false;
    };
    const close = () => { clearTimeout(t); seq++; box.hidden = true; q.value = ''; };
    q.addEventListener('input', () => {
      clearTimeout(t); const my = ++seq, term = q.value.trim();
      if (!term) { box.hidden = true; return; }
      t = setTimeout(async () => {
        try { const r = await Api.get('admin/slider/products?q=' + encodeURIComponent(term)); if (my !== seq) return; rows = r.products; draw(); }
        catch (e) { if (my === seq) { box.innerHTML = `<p class="save-msg err">${esc(e.message)}</p>`; box.hidden = false; } }
      }, 250);
    });
    // Esc يغلق النتائج أولاً وليس النافذة
    q.addEventListener('keydown', e => { if (e.key === 'Escape' && !box.hidden) { e.preventDefault(); close(); } });
    box.addEventListener('click', e => {
      const b = e.target.closest('[data-i]');
      if (b && !b.disabled) onPick({ ...rows[+b.dataset.i], stock: null, preorder: false, hidden: false }, { close, draw }, b.dataset.i);
    });
    return { close };
  }
  const bdlMainFind = bdlSearch($('bdlMainQ'), $('bdlMainRes'), p => bdlList.some(x => x.id === p.id) ? 'مضافة ككمالية' : '', (p, ui) => {
    bdlMain = p; ui.close(); setErr(bdlDlg, 'main_id'); dlgMsg('bdlMsg'); drawBdlMain(); bdlFill(p); $('bdlChange').focus();
  });
  const bdlFind = bdlSearch($('bdlQ'), $('bdlRes'), p => bdlMain?.id === p.id ? 'الجهاز الأساسي' : bdlList.some(x => x.id === p.id) ? '✓ مضافة' : '', (p, ui, i) => {
    if (bdlList.length >= BDL_MAX) return;
    bdlList.push(Object.assign(p, { mode: 'none', vals: {}, active: true }));
    setErr(bdlDlg, 'items'); dlgMsg('bdlMsg');
    // النتائج تبقى مفتوحة وفي مكانها لإضافة أكثر من كمالية
    const y = $('bdlQ').getBoundingClientRect().top, top = $('bdlRes').scrollTop;
    drawBdlItems(); if (bdlList.length < BDL_MAX) ui.draw();
    bdlDlg.querySelector('.dlg-body').scrollTop += $('bdlQ').getBoundingClientRect().top - y;
    $('bdlRes').scrollTop = top;
    // إعادة الرسم تفقد التركيز: ننقله للنتيجة التالية (أو لآخر كمالية إذا اكتمل العدد)
    const res = [...$('bdlRes').querySelectorAll('button')], at = bdlList.length < BDL_MAX ? res.findIndex(x => x.dataset.i === i) : -1;
    ([...res.slice(at + 1), ...res.slice(0, at + 1)].find(x => at >= 0 && !x.disabled) || bdlItems.lastElementChild.querySelector('select')).focus({ preventScroll: true });
    bdlFill(p);
  });
  $('bdlMain').addEventListener('click', e => { if (e.target.closest('#bdlChange')) { const f = $('bdlMainFind'); f.hidden = !f.hidden; if (f.hidden) bdlMainFind.close(); else $('bdlMainQ').focus(); } });
  function bdlReqTip() { $('bdlReqOn').classList.toggle('on', $('bdlReq').checked); $('bdlReqOff').classList.toggle('on', !$('bdlReq').checked); drawBdlMain(true); }
  $('bdlReq').addEventListener('change', bdlReqTip);
  bdlItems.addEventListener('click', e => {
    const b = e.target.closest('[data-on]');
    if (!b) return moveIn(e, bdlItems, bdlList, drawBdlItems);
    const li = b.closest('li'), it = bdlList[[...bdlItems.children].indexOf(li)];
    it.active = !it.active;
    b.classList.toggle('on', it.active); b.setAttribute('aria-checked', String(it.active));
    b.nextElementSibling.textContent = it.active ? 'ظاهرة' : 'موقوفة';
    li.classList.toggle('off', !it.active);
  });
  bdlItems.addEventListener('input', e => {
    const li = e.target.closest('li'), it = li && bdlList[[...bdlItems.children].indexOf(li)];
    if (!it) return;
    if (e.target.matches('[data-bm]')) {
      it.mode = e.target.value;
      const box = li.querySelector('.bdl-val'), v = box.querySelector('input');
      box.hidden = it.mode === 'none';
      v.value = it.vals[it.mode] ?? ''; v.setAttribute('aria-label', BDL_ASK[it.mode] || 'القيمة');
      box.querySelector('i').textContent = it.mode === 'percent' ? '%' : 'د.ك';
      if (it.mode !== 'none' && !e.target.matches(':focus-visible')) v.focus();   // بالكيبورد يبقى التركيز على القائمة لإكمال الاختيار بالأسهم
    } else if (e.target.matches('[data-bv]')) it.vals[it.mode] = e.target.value;
    dlgMsg('bdlMsg'); drawBdlLine(li, it);
  });
  function openBundle(s) {
    const b = s?.bundle;
    bdlSection = s || null;
    bdlMain = b?.main ? { ...b.main } : null;
    bdlList = (b?.items || []).map(i => ({ ...i, vals: i.mode === 'none' ? {} : { [i.mode]: String(i.value) } }));
    $('bdlDlgTitle').textContent = s ? `تعديل «${s.title}»` : 'قسم «كمّل جهازك» جديد';
    $('bdlTitle').value = s ? s.title || '' : 'كمّل جهازك';
    $('bdlSub').value = b?.subtitle || '';
    $('bdlReq').checked = !!b?.require_main;
    setW('bdl', s);
    $('bdlSave').textContent = s ? 'حفظ التعديلات' : 'إضافة القسم';
    bdlMainFind.close(); bdlFind.close(); clearErrs(bdlDlg); dlgMsg('bdlMsg');
    drawBdlMain(); bdlReqTip(); drawBdlItems();
    [bdlMain, ...bdlList].forEach(p => { if (p?.hidden) bdlFill(p); });   // المنتج المخفي يصل بدون سعر
    bdlDlg.showModal();
    bdlDlg.querySelector('.dlg-body').scrollTop = 0;
    if (!s && matchMedia('(min-width: 700px)').matches) $('bdlMainQ').focus();
  }
  $('hsAddBundle').addEventListener('click', () => openBundle(null));
  $('bdlForm').addEventListener('submit', async e => {
    e.preventDefault();
    clearErrs(bdlDlg);
    const fail = (t, el) => { dlgMsg('bdlMsg', t, 'err'); el?.scrollIntoView({ block: 'center' }); (el?.matches('input') ? el : el?.querySelector('[data-bv]'))?.focus({ preventScroll: true }); };
    if (!bdlMain) { setErr(bdlDlg, 'main_id', 'اختر الجهاز أولاً.'); return fail('اختر الجهاز أولاً.', $('bdlMainQ')); }
    if (!bdlList.length) { setErr(bdlDlg, 'items', 'أضف كمالية واحدة على الأقل.'); return fail('أضف كمالية واحدة على الأقل.', $('bdlQ')); }
    const bad = [...bdlItems.children].filter((li, i) => !drawBdlLine(li, bdlList[i], true));
    if (bad.length) return fail('صحّح السعر المكتوب بالأحمر.', bad[0]);
    const btn = $('bdlSave');
    btn.disabled = true; dlgMsg('bdlMsg', 'جارٍ الحفظ…');
    const data = { type: 'bundle', title: $('bdlTitle').value.trim(), subtitle: $('bdlSub').value.trim(), main_id: bdlMain.id, require_main: $('bdlReq').checked, width: getW('bdl'),
      items: bdlList.map(i => ({ id: i.id, mode: i.mode, value: i.mode === 'none' ? 0 : toNum(i.vals[i.mode]), active: i.active })) };
    try {
      const r = await Api.post(bdlSection ? `admin/home-sections/${bdlSection.id}` : 'admin/home-sections', data);
      bdlDlg.close();
      await savedRow(r, !bdlSection);
    } catch (err) {
      let first = null;
      Object.entries(err.fields || {}).forEach(([k, m]) => {
        const row = k.match(/^items\.(\d+)\./), li = row && bdlItems.children[+row[1]];
        if (li) { const l = li.querySelector('.bdl-line'); l.className = 'bdl-line bad'; l.textContent = [].concat(m)[0]; first = first || li; }
        else first = first || setErr(bdlDlg, row ? 'items' : k, [].concat(m)[0]);
      });
      fail(err.message, first);
    } finally { btn.disabled = false; }
  });

  // ===== نافذة تبويبات الأقسام =====
  const tbsDlg = $('tbsDlg'), tbsList = $('tbsList'), TBS_MAX = 12;
  let tbsSection = null, tbsIds = [];
  function drawTbs() {
    tbsList.innerHTML = tbsIds.map((id, i) => {
      const c = catById(id), par = catById(c.parent_id);
      return `<li class="bdl-it"><div class="bdl-top"><em class="bdl-n">${i + 1}</em>${imgTag(c.image)}<span class="bdl-info"><b>${esc(c.name_ar)}</b><span>${par ? `<small>${esc(par.name_ar)}</small>` : ''}${c.is_active ? '' : '<em class="bdl-bad">مخفي في المتجر</em><small class="bdl-why">لن يظهر التبويب للعملاء</small>'}</span></span></div>${moveBtns(i, tbsIds.length, c.name_ar)}</li>`;
    }).join('');
    $('tbsCount').textContent = `(${tbsIds.length} من ${TBS_MAX}${tbsIds.length > 1 ? '، الترتيب هنا هو ترتيب التبويبات' : ''})`;
    $('tbsCats').innerHTML = catTree($('tbsCatQ').value, tbsIds, tbsIds.length >= TBS_MAX);
  }
  $('tbsCatQ').addEventListener('input', drawTbs);
  $('tbsCats').addEventListener('change', e => {
    const id = Number(e.target.value), top = $('tbsCats').scrollTop;
    tbsIds = e.target.checked ? [...tbsIds.filter(x => x !== id), id] : tbsIds.filter(x => x !== id);
    setErr(tbsDlg, 'category_ids'); dlgMsg('tbsMsg');
    drawTbs();
    $('tbsCats').scrollTop = top;
    $('tbsCats').querySelector(`input[value="${id}"]`)?.focus({ preventScroll: true });
  });
  tbsList.addEventListener('click', e => moveIn(e, tbsList, tbsIds, drawTbs));
  const tbsView = () => $('tbsViews').querySelector('input:checked')?.value || 'grid';
  const syncTbs = () => { $('tbsStyleBox').hidden = isView(tbsView()); };   // طرق العرض الأخرى لها تصميمها الخاص
  async function openTabs(s) {
    try { cats = (await Api.get('admin/categories')).categories; } catch (e) { msg(e.message, 'err'); return; }
    tbsSection = s || null;
    tbsIds = (s?.category_ids || []).filter(id => catById(id));   // القسم المحذوف يخرج من القائمة
    $('tbsDlgTitle').textContent = s ? 'تعديل تبويبات الأقسام' : 'تبويبات أقسام جديدة';
    $('tbsTitle').value = s?.title || '';
    $('tbsLimit').value = s?.item_limit || 8;
    setW('tbs', s);
    $('tbsSort').value = s?.sort || 'new';
    $('tbsLink').checked = s ? s.show_link : true;
    $('tbsViews').querySelectorAll('input').forEach(r => { r.checked = r.value === (s?.view || 'grid'); });
    $('tbsStyles').querySelectorAll('input').forEach(r => { r.checked = r.value === (s?.style || 'classic'); });
    $('tbsBars').querySelectorAll('input').forEach(r => { r.checked = r.value === (s?.bar || 'pills'); });
    syncTbs();
    $('tbsSave').textContent = s ? 'حفظ التعديلات' : 'إضافة التبويبات';
    $('tbsCatQ').value = '';
    clearErrs(tbsDlg); dlgMsg('tbsMsg');
    drawTbs();
    tbsDlg.showModal();
    tbsDlg.querySelector('.dlg-body').scrollTop = 0; $('tbsCats').scrollTop = 0;
  }
  $('hsAddTabs').addEventListener('click', () => openTabs(null));
  // «منتج مميز + شبكة» مصمم لـ 7 منتجات (نفس نافذة قسم المنتجات)
  $('tbsViews').addEventListener('change', e => { syncTbs(); if (e.target.value === 'featured' && Number($('tbsLimit').value) > 7) $('tbsLimit').value = 7; });
  $('tbsForm').addEventListener('submit', async e => {
    e.preventDefault();
    clearErrs(tbsDlg);
    if (!tbsIds.length) { setErr(tbsDlg, 'category_ids', 'اختر قسماً واحداً على الأقل.'); dlgMsg('tbsMsg', 'اختر قسماً واحداً على الأقل.', 'err'); $('tbsCatQ').focus(); return; }
    const btn = $('tbsSave');
    btn.disabled = true; dlgMsg('tbsMsg', 'جارٍ الحفظ…');
    try {
      const r = await Api.post(tbsSection ? `admin/home-sections/${tbsSection.id}` : 'admin/home-sections', { type: 'tabs', width: getW('tbs'), title: $('tbsTitle').value.trim(), category_ids: tbsIds, item_limit: Number($('tbsLimit').value) || 8, show_link: $('tbsLink').checked, view: tbsView(), style: $('tbsStyles').querySelector('input:checked')?.value || 'classic', bar: $('tbsBars').querySelector('input:checked')?.value || 'pills', sort: $('tbsSort').value });
      tbsDlg.close();
      await savedRow(r, !tbsSection);
    } catch (err) {
      let first = null;
      Object.entries(err.fields || {}).forEach(([k, m]) => { first = first || setErr(tbsDlg, k.split('.')[0], [].concat(m)[0]); });
      dlgMsg('tbsMsg', err.message, 'err'); first?.scrollIntoView({ block: 'center' });
    } finally { btn.disabled = false; }
  });

  function applyRole(admin) {
    canEdit = admin.role !== 'staff';
    $('hsAdd').hidden = !canEdit;
    $('hsAddCards').hidden = !canEdit;
    $('hsAddDeals').hidden = !canEdit;
    $('hsAddBundle').hidden = !canEdit;
    $('hsAddTabs').hidden = !canEdit;
    $('hsReadonly').hidden = canEdit;
    if (loaded) render();
  }
  if (window.AdminMe) applyRole(window.AdminMe);
  document.addEventListener('admin:ready', e => applyRole(e.detail));
  // ===== الوضع الليلي للمتجر (يتبع جهاز العميل) =====
  // مفاتيح المظهر: الوضع الليلي (dkOn) والسعر السابق (opOn) وشريط الشحن (sbOn) وإخفاء الشريط السفلي (nhOn) وزر واتساب (waOn) ومربعات التحميل في الرئيسية (hlOn) — PUT admin/appearance {المفتاح: true|false}
  const toggles = [['dkOn', 'dkMsg', 'dark_mode'], ['opOn', 'opMsg', 'old_price'], ['sbOn', 'sbMsg', 'ship_bar'], ['nhOn', 'nhMsg', 'nbar_hide'], ['waOn', 'waMsg', 'wa_float'], ['hlOn', 'hlMsg', 'home_loading'], ['ccoOn', 'ccoMsg', 'card_colors'], ['bdNewOn', 'bdNewMsg', 'badge_new'], ['bdBestOn', 'bdBestMsg', 'badge_best']].map(([btn, box, key]) => {
    const el = $(btn);
    const set = on => { el.classList.toggle('on', !!on); el.setAttribute('aria-checked', String(!!on)); };
    const say = (t, type) => { $(box).textContent = t || ''; $(box).className = 'save-msg ' + (type || ''); };
    el.addEventListener('click', async () => {
      if (el.disabled) return;
      const on = el.getAttribute('aria-checked') !== 'true';
      el.disabled = true; set(on); say('جارٍ الحفظ…');
      try { say('✓ ' + (await Api.put('admin/appearance', { [key]: on })).message, 'ok'); }
      catch (e) { set(!on); say(e.message, 'err'); }
      finally { el.disabled = !canEdit; }
    });
    return { el, set, say, key };
  });
  // علامتا «جديد» و«الأكثر مبيعاً»: على كم منتج تظهر — PUT admin/appearance {badge_new_count | badge_best_count}
  const counts = [['bdNewN', 'badge_new'], ['bdBestN', 'badge_best']].map(([id, key]) => {
    const el = $(id), t = toggles.find(x => x.key === key);
    let last = el.value;
    const set = n => { n = String(n); if (![...el.options].some(o => o.value === n)) el.add(new Option(n, n)); el.value = last = n; };
    el.addEventListener('change', async () => {
      el.disabled = true; t.say('جارٍ الحفظ…');
      try { t.say('✓ ' + (await Api.put('admin/appearance', { [key + '_count']: Number(el.value) })).message, 'ok'); last = el.value; }
      catch (e) { el.value = last; t.say(e.message, 'err'); }
      finally { el.disabled = !canEdit; }
    });
    return { el, set, key: key + '_count' };
  });
  const DEVS = [['d', 'ديسكتوب', '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="12" rx="1.5"/><path d="M8 20h8M12 16v4"/></svg>'],
    ['t', 'تابلت', '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M11 18h2"/></svg>'],
    ['m', 'هاتف', '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="7" y="2.5" width="10" height="19" rx="2"/><path d="M11 18.5h2"/></svg>']];
  // «يظهر الشكل المختار على»: شرائح ديسكتوب/تابلت/هاتف تحت صور الأشكال + علامة الأجهزة على كل صورة (.dv-tags) + سطر «الحالي»
  function devPick(k, box, btn, say, list, editable = () => canEdit) {
    const dv = document.createElement('div');
    dv.className = 'dv-pick';
    dv.innerHTML = `<b id="${k}DvLbl">يظهر الشكل المختار على:</b><div class="dv-chips" role="group" aria-labelledby="${k}DvLbl">${DEVS.map(([d, t, ic]) =>
      `<label class="dv-chip"><input type="checkbox" value="${d}" checked><span>${ic}${t}</span></label>`).join('')}</div><p class="dv-now"></p>`;
    box.closest('fieldset').after(dv);
    dv.addEventListener('change', () => { if (editable()) { btn.disabled = false; say('اضغط «' + btn.textContent.trim() + '».'); } });
    const names = Object.fromEntries(list.map(([v, t], i) => [v, i ? i + '. ' + t : t]));
    const paint = map => {
      if (!map) return;
      box.querySelectorAll('.psx').forEach(l => {
        const v = l.querySelector('input').value;
        l.querySelector('.dv-tags').innerHTML = DEVS.filter(([d]) => map[d] === v).map(([, t, ic]) => `<i>${ic}${t}</i>`).join('');
        l.classList.toggle('dv-used', DEVS.some(([d]) => map[d] === v));
      });
      dv.querySelector('.dv-now').innerHTML = 'الحالي: ' + DEVS.map(([d, t]) => `${t} <b>«${esc(names[map[d]] || map[d])}»</b>`).join(' · ');
    };
    return { dv, paint };
  }
  window.DevPick = { pick: devPick, devices: dv => [...dv.querySelectorAll('input:checked')].map(x => x.value), on: (...a) => onDevs(...a) };   // يستخدمه dashboard-pages.js (شكل الفوتر)
  const onDevs = devices => devices && devices.length < 3 ? ' (على: ' + DEVS.filter(([d]) => devices.includes(d)).map(([, t]) => t).join(' و') + ')' : '';
  // تصميم صفحة المنتج (Site::PRODUCT_STYLES) — PUT admin/appearance {product_style}، صور المعاينة images/pp/<style>.webp
  const PP_STYLES = [['classic', 'الحالي'], ['clean', 'نظيف بدون صناديق'], ['wide', 'صورة كبيرة'], ['card', 'بطاقة واحدة'], ['dark', 'داكن'], ['center', 'بالوسط'], ['modern', 'عصري']];
  $('ppdStyles').innerHTML = PP_STYLES.map(([v, t], i) => `<label class="psx"><input type="radio" name="ppdstyle" value="${v}"><img src="images/pp/${v}.webp?v=1" alt="" loading="lazy" width="480" height="300"><span>${i ? i + '. ' : ''}${t}</span><span class="dv-tags" aria-hidden="true"></span></label>`).join('');
  const ppdSay = (t, type) => { $('ppdMsg').textContent = t || ''; $('ppdMsg').className = 'save-msg ' + (type || ''); };
  const ppd = devPick('ppd', $('ppdStyles'), $('ppdSave'), ppdSay, PP_STYLES);
  $('ppdStyles').addEventListener('change', () => { if (canEdit) { $('ppdSave').disabled = false; ppdSay('اضغط «حفظ التصميم».'); } });
  $('ppdSave').addEventListener('click', async () => {
    const v = $('ppdStyles').querySelector('input:checked')?.value || 'classic';
    const devices = [...ppd.dv.querySelectorAll('input:checked')].map(x => x.value);
    if (!devices.length) { ppdSay('اختر جهازاً واحداً على الأقل (ديسكتوب أو تابلت أو هاتف).', 'err'); return; }
    $('ppdSave').disabled = true; ppdSay('جارٍ الحفظ…');
    try {
      const r = await Api.put('admin/appearance', { product_style: v, devices });
      ppd.paint(r.appearance.per_device && r.appearance.per_device.product_style);
      ppdSay('✓ ' + r.message + onDevs(devices), 'ok');
    } catch (e) { $('ppdSave').disabled = false; ppdSay(e.message, 'err'); }
  });
  // تبويب «إعدادات أخرى»: الهيدر، نافذة الأقسام، الشريط السفلي، نافذة الدخول، السلة الجانبية، صفحة السلة، إتمام الطلب (Site::*_STYLES) — صور images/<k>/<style>.webp
  const HN = [
    ['hd', 'header_style', [['classic', 'الحالي'], ['light', 'أزرار دائرية والبحث من زر'], ['mirror', 'معكوس: القائمة يسار والسلة يمين'], ['center', 'الشعار في الوسط'], ['search', 'طابقين: الأقسام والبحث تحت'], ['float', 'بطاقة عائمة'], ['orange', 'اسم تحت كل زر']]],
    ['dr', 'drawer_style', [['classic', 'الحالي'], ['list', 'قائمة جانبية'], ['circles', 'دوائر'], ['sheet', 'ورقة من الأسفل'], ['full', 'شاشة كاملة'], ['tiles', 'مربعات ملونة'], ['chips', 'شرائح من الأعلى']]],
    ['nb', 'nbar_style', [['classic', 'الحالي'], ['float', 'كبسولة عائمة'], ['cart', 'زر سلة عريض'], ['bubble', 'فقاعة مرفوعة'], ['icons', 'أيقونات فقط'], ['tiles', 'مربعات منفصلة'], ['center', 'السلة في الوسط']]],
    ['au', 'auth_style', [['classic', 'الحالي'], ['sheet', 'ورقة من الأسفل / لوحة جانبية'], ['split', 'لوحة ترحيب + النموذج'], ['full', 'شاشة كاملة'], ['line', 'حقول بخط سفلي'], ['banner', 'رأس ملوّن'], ['top', 'تنزل من الأعلى']]],
    ['mc', 'minicart_style', [['classic', 'الحالي'], ['right', 'من اليمين'], ['sheet', 'ورقة من الأسفل'], ['modal', 'نافذة بالوسط'], ['full', 'شاشة كاملة'], ['float', 'بطاقة عائمة'], ['tiles', 'مربعات']]],
    ['ct', 'cart_style', [['classic', 'الحالي'], ['cards', 'بطاقات منفصلة'], ['grid', 'مربعات'], ['compact', 'جدول مضغوط'], ['stack', 'عمود واحد + الخطوات'], ['receipt', 'الملخص فاتورة'], ['band', 'الملخص شريط فوق']]],
    ['ck', 'checkout_style', [['classic', 'الحالي'], ['steps', 'خط زمني بالأرقام'], ['single', 'عمود واحد بالوسط'], ['cards', 'بطاقات برأس داكن'], ['split', 'نصفين: النموذج والملخص'], ['grid', 'شبكة عمودين'], ['line', 'بدون صناديق']]]
  ].map(([k, key, list]) => {
    const box = $(k + 'Styles'), btn = $(k + 'Save'), msg = $(k + 'Msg');
    const say = (t, type) => { msg.textContent = t || ''; msg.className = 'save-msg ' + (type || ''); };
    box.innerHTML = list.map(([v, t], i) => `<label class="psx"><input type="radio" name="${k}style" value="${v}"><img src="images/${k}/${v}.webp?v=2" alt="" loading="lazy" width="480" height="${{ hd: 252, nb: 153 }[k] || 300}"><span>${i ? i + '. ' : ''}${t}</span>${k === 'nb' ? '' : '<span class="dv-tags" aria-hidden="true"></span>'}</label>`).join('');
    // «يظهر على»: ديسكتوب / تابلت / هاتف — الشكل المختار يُحفظ للأجهزة المحددة فقط (الشريط السفلي للجوال أصلاً)
    const { dv, paint } = k === 'nb' ? { dv: null, paint: () => {} } : devPick(k, box, btn, say, list);
    box.addEventListener('change', () => { if (canEdit) { btn.disabled = false; say('اضغط «' + btn.textContent + '».'); } });
    btn.addEventListener('click', async () => {
      const v = box.querySelector('input:checked')?.value || 'classic';
      const devices = dv ? [...dv.querySelectorAll('input:checked')].map(x => x.value) : null;
      if (dv && !devices.length) { say('اختر جهازاً واحداً على الأقل (ديسكتوب أو تابلت أو هاتف).', 'err'); return; }
      btn.disabled = true; say('جارٍ الحفظ…');
      try {
        const r = await Api.put('admin/appearance', devices ? { [key]: v, devices } : { [key]: v });
        paint(r.appearance.per_device && r.appearance.per_device[key]);
        say('✓ ' + r.message + onDevs(devices), 'ok');
      } catch (e) { btn.disabled = false; say(e.message, 'err'); }
    });
    return { box, btn, say, key, dv, paint };
  });
  // خط المتجر (Site::FONTS) — PUT admin/appearance {font}، والمعاينة نص مكتوب بالخط نفسه
  const FN = [['default', 'الحالي (خط جهاز العميل)', 'system-ui, -apple-system'], ['cairo', 'Cairo', 'AMCairo'], ['plex', 'IBM Plex Sans Arabic', 'AMPlex'], ['almarai', 'Almarai', 'AMAlmarai']];
  $('fnStyles').innerHTML = FN.map(([v, t, f], i) => `<label class="psx"><input type="radio" name="fnstyle" value="${v}"><span class="fn-s" style="font-family:${f}, sans-serif" aria-hidden="true">أحدث الأجهزة<small>السعر 129.900 د.ك</small></span><span>${i ? i + '. ' : ''}<bdi>${t}</bdi></span></label>`).join('');
  const fnSay = (t, type) => { $('fnMsg').textContent = t || ''; $('fnMsg').className = 'save-msg ' + (type || ''); };
  $('fnStyles').addEventListener('change', () => { if (canEdit) { $('fnSave').disabled = false; fnSay('اضغط «حفظ الخط».'); } });
  $('fnSave').addEventListener('click', async () => {
    $('fnSave').disabled = true; fnSay('جارٍ الحفظ…');
    try { fnSay('✓ ' + (await Api.put('admin/appearance', { font: $('fnStyles').querySelector('input:checked')?.value || 'default' })).message, 'ok'); }
    catch (e) { $('fnSave').disabled = false; fnSay(e.message, 'err'); }
  });
  // تبويب «عرض المتجر»: Box أو Full Width لكل صفحات المتجر عدا الرئيسية، كل جهاز لحاله (Site::PAGE_WIDTHS) — PUT admin/appearance {page_width, devices: [جهاز]}
  const PW = [['m', 'الهاتف', 'كل الهواتف'], ['t', 'التابلت والآيباد', 'بالطول والعرض'], ['d', 'الديسكتوب', 'الكمبيوتر واللابتوب']];
  const pwSay = (t, type) => { $('pwMsg').textContent = t || ''; $('pwMsg').className = 'save-msg ' + (type || ''); };
  $('pwList').innerHTML = PW.map(([d, t, s]) => `<fieldset class="pwd-c" data-dv="${d}"><legend>${DEVS.find(x => x[0] === d)[2]}<span><b>${t}</b><small>${s}</small></span></legend><div class="pwd-o">${
    [['classic', 'Box', 'داخل صندوق'], ['full', 'Full Width', 'بعرض الشاشة']].map(([v, n, h]) => `<label><input type="radio" name="pw-${d}" value="${v}" disabled><span class="pwd-b"><span class="pwd-i pwd-${d} ${v === 'full' ? 'is-full' : ''}" aria-hidden="true"><i></i><i></i><i></i></span><b dir="ltr">${n}</b><small>${h}</small></span></label>`).join('')}</div></fieldset>`).join('');
  let pwNow = {};
  const pwShow = (map, on = canEdit) => {
    pwNow = { ...pwNow, ...map };
    $('pwList').querySelectorAll('input').forEach(x => { x.checked = (pwNow[x.name.slice(3)] || 'classic') === x.value; x.disabled = !on; });
  };
  $('pwList').addEventListener('change', async e => {
    const d = e.target.name.slice(3), v = e.target.value, name = PW.find(x => x[0] === d)[1];
    $('pwList').querySelectorAll('input').forEach(x => { x.disabled = true; });   // حفظ واحد كل مرة: الخادم يحفظ الأجهزة مع بعض
    e.target.closest('.pwd-c').append($('pwMsg'));   // الرسالة تحت الجهاز نفسه (تبان على الهاتف بدون نزول)
    pwSay('جارٍ الحفظ…');
    try {
      const r = await Api.put('admin/appearance', { page_width: v, devices: [d] });
      pwShow(r.appearance.per_device.page_width);
      pwSay(`✓ تم الحفظ: ${name} الآن ${v === 'full' ? 'بعرض الشاشة (Full Width)' : 'داخل صندوق (Box)'}.`, 'ok');
    } catch (err) { pwShow({}); pwSay(err.message, 'err'); }
  });
  // شريط تبويبات واجهة المتجر: «الأقسام والتصميم» و«عرض المتجر» (#storefront/width) و«إعدادات أخرى» (#storefront/other)
  const SF = { width: 'sf-width', other: 'sf-other' };
  function sfTab(k) {
    k = SF[k] ? k : 'main';
    Object.entries(SF).forEach(([t, c]) => $('storefront').classList.toggle(c, t === k));
    $('storefront').querySelectorAll('[data-sft]').forEach(b => { const on = b.dataset.sft === k; b.classList.toggle('on', on); b.setAttribute('aria-selected', on); });
    if (!$('storefront').hidden) history.replaceState(null, '', k === 'main' ? '#storefront' : '#storefront/' + k);
  }
  $('storefront').querySelector('.sf-tabs').addEventListener('click', e => { const b = e.target.closest('[data-sft]'); if (b) sfTab(b.dataset.sft); });
  document.addEventListener('dash:open', e => { if (e.detail.view === 'storefront') sfTab(e.detail.id); });
  // رابط القائمة لبطاقة داخل الصفحة (مثل «البنرات والسلايدر»): يفتح التبويب الأول أولاً ثم ينزل لها
  document.addEventListener('click', e => { if (e.target.closest('[data-v="storefront"][data-go]')) sfTab('main'); });
  sfTab((location.hash.match(/^#storefront\/(width|other)/) || [])[1]);
  document.addEventListener('dash:view', e => { if (e.detail === 'storefront') setTimeout(() => sfTab(Object.keys(SF).find(t => $('storefront').classList.contains(SF[t]))), 0); });

  async function dkLoad() {
    try {
      const a = (await Api.get('admin/appearance')).appearance;
      toggles.forEach(t => { t.set(a[t.key] !== false); t.el.disabled = !canEdit; });
      counts.forEach(c => { if (a[c.key]) c.set(a[c.key]); c.el.disabled = !canEdit; });
      ($('ppdStyles').querySelector(`input[value="${a.product_style || 'classic'}"]`) || $('ppdStyles').querySelector('input')).checked = true;
      $('ppdStyles').querySelectorAll('input').forEach(x => { x.disabled = !canEdit; });
      ppd.paint(a.per_device && a.per_device.product_style); ppd.dv.querySelectorAll('input').forEach(x => { x.disabled = !canEdit; });
      $('ppdSave').disabled = true; ppdSay('');
      pwShow(a.per_device && a.per_device.page_width); pwSay('');
      HN.forEach(h => {
        (h.box.querySelector(`input[value="${a[h.key] || 'classic'}"]`) || h.box.querySelector('input')).checked = true;
        h.box.querySelectorAll('input').forEach(x => { x.disabled = !canEdit; });
        if (h.dv) { h.paint(a.per_device && a.per_device[h.key]); h.dv.querySelectorAll('input').forEach(x => { x.disabled = !canEdit; }); }
        h.btn.disabled = true; h.say('');
      });
      ($('fnStyles').querySelector(`input[value="${a.font || 'default'}"]`) || $('fnStyles').querySelector('input')).checked = true;
      $('fnStyles').querySelectorAll('input').forEach(x => { x.disabled = !canEdit; });
      $('fnSave').disabled = true; fnSay('');
      wfShow(a.wa_size || 100); $('wfSize').disabled = !canEdit;
    } catch (e) { toggles[0].say(e.message, 'err'); pwSay(e.message, 'err'); }
  }

  // حجم زر واتساب العائم (60–160%) — معاينة مباشرة، والحفظ عند ترك الشريط: PUT admin/appearance {wa_size}
  const wfShow = v => { $('wfSize').value = v; $('wfVal').textContent = v + '%'; $('wfDemo').style.setProperty('--wf-s', v / 100); };
  const wfSay = (t, type) => { $('wfMsg').textContent = t || ''; $('wfMsg').className = 'save-msg ' + (type || ''); };
  $('wfSize').addEventListener('input', e => wfShow(+e.target.value));
  $('wfSize').addEventListener('change', async e => {
    if (!canEdit) return;
    wfSay('جارٍ الحفظ…');
    try { wfSay('✓ ' + (await Api.put('admin/appearance', { wa_size: +e.target.value })).message, 'ok'); }
    catch (x) { wfSay(x.message, 'err'); }
  });

  document.addEventListener('dash:view', e => { if (e.detail === 'storefront') { load(); dkLoad(); } });
  if (!$('storefront').hidden) { load(); dkLoad(); }
})();
