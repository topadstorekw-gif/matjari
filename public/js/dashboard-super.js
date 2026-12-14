// لوحة التحكم ← محرر المنتج ← «المنتج الخارق»: بلوكات عرض فخمة تحت معلومات المنتج
// SuperEditor.set(super) / get() — يستخدمه dashboard-products.js (fill/payload)، والعرض في js/super-product.js
(function () {
  const $ = id => document.getElementById(id);
  const card = $('spEd');
  if (!card) return;
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const uid = () => Math.random().toString(36).slice(2, 10).padEnd(8, '0');
  const clone = o => JSON.parse(JSON.stringify(o));
  const SVG = p => `<svg viewBox="0 0 24 24" aria-hidden="true">${p}</svg>`;
  const I = {
    grip: SVG('<circle cx="9" cy="6" r="1.2"/><circle cx="15" cy="6" r="1.2"/><circle cx="9" cy="12" r="1.2"/><circle cx="15" cy="12" r="1.2"/><circle cx="9" cy="18" r="1.2"/><circle cx="15" cy="18" r="1.2"/>'),
    up: SVG('<path d="m6 15 6-6 6 6"/>'), down: SVG('<path d="m6 9 6 6 6-6"/>'),
    eye: SVG('<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>'),
    eyeOff: SVG('<path d="M3 3l18 18M10.6 5.1A10 10 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4M6.6 6.6C3.7 8.5 2 12 2 12s3.6 7 10 7a9.6 9.6 0 0 0 5.4-1.6M9.9 9.9a3 3 0 0 0 4.2 4.2"/>'),
    copy: SVG('<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h3"/>'),
    del: SVG('<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>'),
    x: SVG('<path d="M6 6l12 12M18 6 6 18"/>'),
    img: SVG('<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 17-5-5-9 8"/>'),
    chev: SVG('<path d="m6 9 6 6 6-6"/>'),
  };

  // أنواع البلوكات (نفس App\Services\SuperProduct::TYPES)
  const TYPES = {
    hero: ['صورة كبيرة', 'صورة بعرض الصفحة مع عنوان كبير ووصف', SVG('<rect x="2" y="4" width="20" height="16" rx="2"/><path d="M6 15h12M8 11h8"/>')],
    duo: ['صورتين جنب بعض', 'صورتان متجاورتان، لكل صورة عنوان ووصف', SVG('<rect x="2" y="5" width="9" height="14" rx="1.5"/><rect x="13" y="5" width="9" height="14" rx="1.5"/>')],
    grid: ['شبكة صور', '2 أو 3 أو 4 صور في الصف', SVG('<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>')],
    split: ['صورة + نص', 'صورة بجانبها عنوان ووصف ونقاط ✓ (يتبادل الجهة تلقائياً)', SVG('<rect x="2" y="5" width="10" height="14" rx="1.5"/><path d="M15 8h7M15 12h7M15 16h5"/>')],
    icons: ['مميزات بأيقونات', 'صف مميزات: أيقونة + عنوان + سطر', SVG('<circle cx="6" cy="8" r="3"/><circle cx="18" cy="8" r="3"/><path d="M3 16h6M15 16h6M4 19h4M16 19h4"/>')],
    specs: ['جدول مواصفات', 'المواصفات بتصميم أنيق (يمكن نسخها من مواصفات المنتج)', SVG('<path d="M3 5h18M3 10h18M3 15h18M3 20h18M10 5v15"/>')],
    video: ['فيديو', 'يوتيوب أو ملف mp4 — لا يُحمّل إلا عند الضغط', SVG('<rect x="2" y="5" width="20" height="14" rx="3"/><path d="m10 9 5 3-5 3z"/>')],
    stats: ['أرقام كبيرة', 'أرقام متحركة تعدّ من الصفر (مثل 7050 mAh)', SVG('<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>')],
    compare: ['قبل وبعد', 'صورتان بخط سحب للمقارنة', SVG('<rect x="2" y="4" width="20" height="16" rx="2"/><path d="M12 2v20"/><path d="m8 12-2 0M16 12h2"/>')],
    slider: ['سلايدر صور', 'صور تتقلب بالسحب والأسهم', SVG('<rect x="5" y="5" width="14" height="12" rx="1.5"/><path d="M2 8v6M22 8v6M9 21h1M12 21h1M15 21h1"/>')],
    hotspots: ['نقاط على الصورة', 'نقاط مرقمة على صورة، كل نقطة لها شرح', SVG('<rect x="2" y="4" width="20" height="16" rx="2"/><circle cx="8" cy="10" r="2"/><circle cx="16" cy="14" r="2"/>')],
    faq: ['أسئلة شائعة', 'أسئلة تنفتح بالضغط، وتظهر في نتائج جوجل', SVG('<circle cx="12" cy="12" r="10"/><path d="M9.1 9a3 3 0 0 1 5.8 1c0 2-3 3-3 3M12 17h.01"/>')],
    box: ['في العلبة', 'محتويات العلبة بالصور', SVG('<path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5z"/><path d="m3 7.5 9 4.5 9-4.5M12 12v9"/>')],
  };
  const THEMES = [['light', 'أبيض'], ['soft', 'رمادي فاتح'], ['dark', 'أسود'], ['brand', 'لون']];
  const ICON_NAMES = { shield: 'حماية', truck: 'توصيل', check: 'صح', battery: 'بطارية', bolt: 'شحن سريع', star: 'نجمة', gift: 'هدية', clock: 'وقت', refresh: 'استبدال',
    headset: 'دعم', cpu: 'معالج', screen: 'شاشة', fan: 'مروحة', wifi: 'واي فاي', bluetooth: 'بلوتوث', camera: 'كاميرا', speaker: 'صوت', game: 'ألعاب',
    drop: 'مقاوم للماء', lock: 'أمان', medal: 'جودة', leaf: 'صديق للبيئة', heart: 'مفضل', box: 'العلبة' };
  const ico = n => window.SuperProduct ? SuperProduct.icon(n) : '';
  const MAX = { duo: 2, grid: 12, icons: 12, stats: 8, slider: 12, faq: 20, box: 16, specs: 60, points: 8, hs: 12 };

  // ===== الحالة =====
  let S = empty(), open = new Set(), en = localStorage.getItem('sp-ed-en') === '1', onChange = () => {}, getProduct = () => ({});
  function empty() { return { enabled: false, animate: true, sticky: true, blocks: [] }; }
  const card0 = () => ({ image: null, title: '', text: '', title_en: '', text_en: '' });
  function newBlock(type) {
    const b = { id: uid(), type, hidden: false, theme: ['hero', 'stats', 'video', 'compare'].includes(type) ? 'dark' : 'light', color: null, title: '', text: '', title_en: '', text_en: '', note: '' };
    if (type === 'hero') Object.assign(b, { image: null, layout: 'over' });
    if (type === 'duo') b.items = [card0(), card0()];
    if (type === 'grid') Object.assign(b, { cols: 3, items: [card0(), card0(), card0()] });
    if (type === 'split') Object.assign(b, { image: null, side: 'auto', points: [''] });
    if (type === 'icons') b.items = ['shield', 'truck', 'refresh', 'headset'].map(icon => ({ icon, title: '', text: '', title_en: '', text_en: '' }));
    if (type === 'specs') b.rows = (getProduct().specs || []).length ? clone(getProduct().specs) : [{ k: '', v: '' }];
    if (type === 'video') b.url = '';
    if (type === 'stats') b.items = [0, 1, 2].map(() => ({ value: '', unit: '', label: '', label_en: '' }));
    if (type === 'compare') Object.assign(b, { before: null, after: null, before_label: '', after_label: '' });
    if (type === 'slider') b.items = [card0(), card0(), card0()];
    if (type === 'hotspots') Object.assign(b, { image: null, points: [] });
    if (type === 'faq') b.items = [0, 1].map(() => ({ q: '', a: '', q_en: '', a_en: '' }));
    if (type === 'box') b.items = [0, 1, 2].map(() => ({ image: null, label: '', label_en: '' }));
    return b;
  }
  const find = id => S.blocks.find(b => b.id === id);
  function setPath(o, path, v) {
    const ks = path.split('.');
    let t = o;
    ks.slice(0, -1).forEach(k => { t = t[k]; });
    t[ks.at(-1)] = v;
  }
  const getPath = (o, path) => path.split('.').reduce((t, k) => (t == null ? t : t[k]), o);

  // ===== حقول =====
  const fld = (label, path, val, { area = false, max = 160, ph = '', ltr = false, span = true } = {}) =>
    `<label class="spe-f${span ? ' span2' : ''}"><span>${label}</span>${area
      ? `<textarea class="fi" rows="3" data-p="${path}" maxlength="${max}" placeholder="${esc(ph)}"${ltr ? ' dir="ltr"' : ''}>${esc(val)}</textarea>`
      : `<input class="fi" data-p="${path}" maxlength="${max}" value="${esc(val)}" placeholder="${esc(ph)}"${ltr ? ' dir="ltr"' : ''}>`}</label>`;
  const enF = (label, path, val, opt = {}) => en ? fld(label + ' <em>EN</em>', path, val, { ...opt, ltr: true }) : '';
  const pic = (path, url, label = 'صورة') => `<div class="spe-pic${url ? ' has' : ''}" data-pic="${path}">
      ${url ? `<img src="${esc(url.startsWith('uploads/') ? '/' + url : url)}" alt="">` : `${I.img}<span>${label}</span>`}
      <button type="button" class="spe-pic-b" data-pick="${path}" aria-label="${url ? 'تغيير' : 'اختيار'} ${esc(label)}"></button>
      ${url ? `<button type="button" class="spe-pic-x" data-unpick="${path}" aria-label="إزالة الصورة">${I.x}</button>` : ''}</div>`;
  const sel = (label, path, val, opts) => `<label class="spe-f"><span>${label}</span><select class="fi" data-p="${path}">${opts.map(([v, t]) => `<option value="${v}"${String(v) === String(val) ? ' selected' : ''}>${t}</option>`).join('')}</select></label>`;
  const itemTools = (arr, i, n) => `<div class="spe-it-t"><button type="button" class="ic" data-imv="${arr}.${i}.-1" ${i ? '' : 'disabled'} aria-label="تقديم">${I.up}</button><button type="button" class="ic" data-imv="${arr}.${i}.1" ${i < n - 1 ? '' : 'disabled'} aria-label="تأخير">${I.down}</button><button type="button" class="ic" data-irm="${arr}.${i}" aria-label="حذف">${I.x}</button></div>`;
  const addBtn = (arr, n, max, t) => n < max ? `<button type="button" class="link spe-add" data-iadd="${arr}">+ ${t}</button>` : `<small class="spe-max">الحد الأقصى ${max}</small>`;

  const cardsF = (b, arr, max, t, noRemove) => `<div class="spe-items cards">${(b[arr] || []).map((it, i, a) => `<div class="spe-it">
      ${pic(`${arr}.${i}.image`, it.image)}
      <div class="spe-it-f">${fld('العنوان', `${arr}.${i}.title`, it.title, { max: 120 })}${fld('الوصف', `${arr}.${i}.text`, it.text, { area: true, max: 600 })}
      ${enF('العنوان', `${arr}.${i}.title_en`, it.title_en, { max: 120 })}${enF('الوصف', `${arr}.${i}.text_en`, it.text_en, { area: true, max: 600 })}</div>
      ${noRemove ? '' : itemTools(arr, i, a.length)}</div>`).join('')}</div>${noRemove ? '' : addBtn(arr, (b[arr] || []).length, max, t)}`;

  const BODY = {
    hero: b => `<div class="spe-row">${pic('image', b.image, 'الصورة الكبيرة')}<div class="spe-col">${sel('مكان النص', 'layout', b.layout, [['over', 'فوق الصورة (داخلها)'], ['below', 'تحت الصورة'], ['above', 'قبل الصورة']])}
      <small class="spe-hint">أفضل مقاس: 1600×800 أو أعرض. الصورة المصممة الجاهزة (فيها كتابة) اترك عنوانها فارغاً.</small></div></div>`,
    duo: b => cardsF(b, 'items', 2, '', true),
    grid: b => `<div class="spe-row">${sel('عدد الصور في الصف', 'cols', b.cols, [[2, '2'], [3, '3'], [4, '4']])}</div>` + cardsF(b, 'items', MAX.grid, 'إضافة صورة'),
    split: b => `<div class="spe-row">${pic('image', b.image)}<div class="spe-col">${sel('جهة الصورة', 'side', b.side, [['auto', 'تلقائي (تتبادل)'], ['right', 'يمين'], ['left', 'يسار']])}</div></div>
      <div class="spe-sub">نقاط ✓</div><div class="spe-items">${(b.points || []).map((p, i, a) => `<div class="spe-it line"><input class="fi" data-p="points.${i}" maxlength="160" value="${esc(p)}" placeholder="مثال: شاشة 144Hz">${itemTools('points', i, a.length)}</div>`).join('')}</div>${addBtn('points', (b.points || []).length, MAX.points, 'إضافة نقطة')}`,
    icons: b => `<div class="spe-items">${(b.items || []).map((it, i, a) => `<div class="spe-it">
      <button type="button" class="spe-icon" data-icon="items.${i}.icon" title="${esc(ICON_NAMES[it.icon] || '')}" aria-label="تغيير الأيقونة">${ico(it.icon)}</button>
      <div class="spe-it-f">${fld('العنوان', `items.${i}.title`, it.title, { max: 120, ph: 'مثال: كفالة سنتين' })}${fld('سطر صغير', `items.${i}.text`, it.text, { max: 600 })}
      ${enF('العنوان', `items.${i}.title_en`, it.title_en, { max: 120 })}${enF('سطر صغير', `items.${i}.text_en`, it.text_en, { max: 600 })}</div>
      ${itemTools('items', i, a.length)}</div>`).join('')}</div>${addBtn('items', (b.items || []).length, MAX.icons, 'إضافة ميزة')}`,
    specs: b => `<div class="spe-items">${(b.rows || []).map((r, i, a) => `<div class="spe-it line two"><input class="fi" data-p="rows.${i}.k" maxlength="80" value="${esc(r.k)}" placeholder="الخاصية"><input class="fi" data-p="rows.${i}.v" maxlength="300" value="${esc(r.v)}" placeholder="القيمة">${itemTools('rows', i, a.length)}</div>`).join('')}</div>
      <div class="spe-addrow">${addBtn('rows', (b.rows || []).length, MAX.specs, 'إضافة صف')}<button type="button" class="link" data-specs-copy>⤓ نسخ من مواصفات المنتج</button></div>`,
    video: b => `${fld('رابط الفيديو', 'url', b.url, { max: 500, ltr: true, ph: 'https://youtu.be/… أو رابط ملف mp4' })}<small class="spe-hint">رابط يوتيوب (عادي أو Shorts) أو رابط ملف mp4 من مكتبة الوسائط.</small>`,
    stats: b => `<div class="spe-items">${(b.items || []).map((it, i, a) => `<div class="spe-it line stat"><input class="fi" data-p="items.${i}.value" maxlength="16" value="${esc(it.value)}" placeholder="الرقم: 7050" dir="ltr"><input class="fi" data-p="items.${i}.unit" maxlength="16" value="${esc(it.unit)}" placeholder="الوحدة: mAh" dir="ltr"><input class="fi" data-p="items.${i}.label" maxlength="80" value="${esc(it.label)}" placeholder="الشرح: البطارية">${en ? `<input class="fi" data-p="items.${i}.label_en" maxlength="80" value="${esc(it.label_en)}" placeholder="EN" dir="ltr">` : ''}${itemTools('items', i, a.length)}</div>`).join('')}</div>${addBtn('items', (b.items || []).length, MAX.stats, 'إضافة رقم')}`,
    compare: b => `<div class="spe-row">${pic('before', b.before, 'قبل')}${pic('after', b.after, 'بعد')}</div><div class="spe-grid2">${fld('اسم الصورة الأولى', 'before_label', b.before_label, { max: 40, ph: 'قبل', span: false })}${fld('اسم الصورة الثانية', 'after_label', b.after_label, { max: 40, ph: 'بعد', span: false })}</div><small class="spe-hint">استخدم صورتين بنفس المقاس.</small>`,
    slider: b => cardsF(b, 'items', MAX.slider, 'إضافة صورة'),
    hotspots: b => `${b.image ? `<div class="spe-hs" data-hs><img src="${esc(b.image.startsWith('uploads/') ? '/' + b.image : b.image)}" alt="" draggable="false">${(b.points || []).map((p, i) => `<span class="spe-hs-d" style="left:${p.x}%;top:${p.y}%" data-hsd="${i}">${i + 1}</span>`).join('')}</div>
      <div class="spe-row spe-hs-bar"><small class="spe-hint">اضغط على الصورة لإضافة نقطة، واسحب النقطة لتحريكها.</small><button type="button" class="link" data-pick="image">تغيير الصورة</button></div>` : pic('image', null, 'اختر الصورة أولاً')}
      <div class="spe-items">${(b.points || []).map((p, i, a) => `<div class="spe-it"><span class="spe-num">${i + 1}</span><div class="spe-it-f">${fld('العنوان', `points.${i}.title`, p.title, { max: 80 })}${fld('الشرح', `points.${i}.text`, p.text, { area: true, max: 300 })}
      ${enF('العنوان', `points.${i}.title_en`, p.title_en, { max: 80 })}${enF('الشرح', `points.${i}.text_en`, p.text_en, { area: true, max: 300 })}</div>${itemTools('points', i, a.length)}</div>`).join('')}</div>`,
    faq: b => `<div class="spe-items">${(b.items || []).map((it, i, a) => `<div class="spe-it"><div class="spe-it-f">${fld('السؤال', `items.${i}.q`, it.q, { max: 200 })}${fld('الجواب', `items.${i}.a`, it.a, { area: true, max: 1500 })}
      ${enF('السؤال', `items.${i}.q_en`, it.q_en, { max: 200 })}${enF('الجواب', `items.${i}.a_en`, it.a_en, { area: true, max: 1500 })}</div>${itemTools('items', i, a.length)}</div>`).join('')}</div>${addBtn('items', (b.items || []).length, MAX.faq, 'إضافة سؤال')}`,
    box: b => `<div class="spe-items boxes">${(b.items || []).map((it, i, a) => `<div class="spe-it">${pic(`items.${i}.image`, it.image)}<div class="spe-it-f">${fld('الاسم', `items.${i}.label`, it.label, { max: 80, ph: 'مثال: شاحن' })}${enF('الاسم', `items.${i}.label_en`, it.label_en, { max: 80 })}</div>${itemTools('items', i, a.length)}</div>`).join('')}</div>${addBtn('items', (b.items || []).length, MAX.box, 'إضافة قطعة')}`,
  };
  const TITLES = { hero: 'العنوان الكبير', faq: 'عنوان القسم', specs: 'عنوان القسم', box: 'عنوان القسم' };

  function thumbOf(b) {
    const u = b.image || b.before || (b.items || []).find(i => i.image)?.image;
    return u ? `<img src="${esc(u.startsWith('uploads/') ? '/' + u : u)}" alt="">` : TYPES[b.type][2];
  }
  function blockHtml(b, i, n) {
    const [name] = TYPES[b.type], isOpen = open.has(b.id);
    const t = b.title || (b.items || []).find(x => x.title || x.q)?.title || '';
    return `<li class="spe-b${isOpen ? ' open' : ''}${b.hidden ? ' off' : ''}" data-bid="${b.id}">
      <div class="spe-bh">
        <span class="spe-grip" aria-label="اسحب للترتيب">${I.grip}</span>
        <button type="button" class="spe-bt" data-toggle aria-expanded="${isOpen}"><span class="spe-th">${thumbOf(b)}</span><span class="spe-bn"><b>${name}</b><small>${esc(t) || 'بدون عنوان'}${b.hidden ? ' · مخفي' : ''}</small></span></button>
        <div class="spe-bx">
          <button type="button" class="ic" data-mv="-1" ${i ? '' : 'disabled'} aria-label="تحريك للأعلى">${I.up}</button>
          <button type="button" class="ic" data-mv="1" ${i < n - 1 ? '' : 'disabled'} aria-label="تحريك للأسفل">${I.down}</button>
          <button type="button" class="ic" data-hide aria-label="${b.hidden ? 'إظهار' : 'إخفاء مؤقتاً'}" title="${b.hidden ? 'إظهار' : 'إخفاء مؤقتاً'}">${b.hidden ? I.eyeOff : I.eye}</button>
          <button type="button" class="ic" data-dup aria-label="تكرار" title="تكرار">${I.copy}</button>
          <button type="button" class="ic danger" data-del aria-label="حذف" title="حذف">${I.del}</button>
          <button type="button" class="ic spe-chev" data-toggle aria-label="${isOpen ? 'طي' : 'فتح'}">${I.chev}</button>
        </div>
      </div>
      ${isOpen ? `<div class="spe-bb">
        <div class="spe-theme"><span>الخلفية</span><div class="seg">${THEMES.map(([v, t]) => `<button type="button" data-theme="${v}" class="${b.theme === v ? 'on' : ''}">${t}</button>`).join('')}</div>
          ${b.theme === 'brand' ? `<input type="color" class="spe-color" data-p="color" value="${esc(b.color || '#ff9900')}" aria-label="لون الخلفية">` : ''}</div>
        <div class="spe-fields">${fld(TITLES[b.type] || 'العنوان', 'title', b.title)}${fld('الوصف', 'text', b.text, { area: true, max: 1500 })}
          ${enF(TITLES[b.type] || 'العنوان', 'title_en', b.title_en)}${enF('الوصف', 'text_en', b.text_en, { area: true, max: 1500 })}</div>
        <div class="spe-type">${BODY[b.type](b)}</div>
        ${fld('ملاحظة صغيرة تحت البلوك <span class="opt">(اختياري)</span>', 'note', b.note, { max: 200, ph: 'مثال: * الصور للتوضيح' })}
      </div>` : ''}
    </li>`;
  }

  // ===== الرسم =====
  const list = $('speList');
  function render() {
    $('speOn').classList.toggle('on', S.enabled); $('speOn').setAttribute('aria-checked', S.enabled);
    $('speAnim').classList.toggle('on', S.animate); $('speAnim').setAttribute('aria-checked', S.animate);
    $('speSticky').classList.toggle('on', S.sticky); $('speSticky').setAttribute('aria-checked', S.sticky);
    $('speEn').classList.toggle('on', en); $('speEn').setAttribute('aria-checked', en);
    card.classList.toggle('sp-off', !S.enabled);
    list.innerHTML = S.blocks.map((b, i, a) => blockHtml(b, i, a.length)).join('');
    $('speEmpty').hidden = S.blocks.length > 0;
    $('speCount').textContent = S.blocks.length ? `${S.blocks.length} ${S.blocks.length === 1 ? 'بلوك' : S.blocks.length === 2 ? 'بلوكين' : 'بلوكات'}` : '';
    $('speWarn').hidden = !(S.blocks.length && !S.enabled);
    if ($('peSuper')) $('peSuper').hidden = S.enabled || !!$('peSave')?.hidden;   // زر أعلى المحرر: يظهر للمنتج العادي فقط
    preview();
  }
  function changed(full = true) { if (full) render(); else preview(); onChange(); }

  // ===== أحداث القائمة =====
  list.addEventListener('input', e => {
    const p = e.target.dataset.p, li = e.target.closest('[data-bid]');
    if (!p || !li) return;
    const b = find(li.dataset.bid);
    let v = e.target.value;
    if (p === 'cols') v = Number(v);
    setPath(b, p, v);
    if (p === 'title') { const s = li.querySelector('.spe-bn small'); if (s) s.textContent = v || 'بدون عنوان'; }
    changed(false);
  });
  list.addEventListener('change', e => { if (e.target.tagName === 'SELECT') changed(false); });
  list.addEventListener('click', async e => {
    const li = e.target.closest('[data-bid]');
    if (!li) return;
    const b = find(li.dataset.bid), i = S.blocks.indexOf(b), t = e.target.closest('button');
    if (!t) return;
    if (t.hasAttribute('data-toggle')) { open.has(b.id) ? open.delete(b.id) : open.add(b.id); render(); return; }
    if (t.dataset.mv) { const j = i + Number(t.dataset.mv); [S.blocks[i], S.blocks[j]] = [S.blocks[j], S.blocks[i]]; changed(); return; }
    if (t.hasAttribute('data-hide')) { b.hidden = !b.hidden; changed(); return; }
    if (t.hasAttribute('data-dup')) { const c = clone(b); c.id = uid(); S.blocks.splice(i + 1, 0, c); open.add(c.id); changed(); return; }
    if (t.hasAttribute('data-del')) {
      if (!confirm(`حذف بلوك «${TYPES[b.type][0]}»؟`)) return;
      S.blocks.splice(i, 1); changed(); return;
    }
    if (t.dataset.theme) { b.theme = t.dataset.theme; if (b.theme === 'brand' && !b.color) b.color = '#ff9900'; changed(); return; }
    if (t.dataset.pick) {
      const f = await MediaLibrary.pick({ title: 'اختر صورة' });
      if (f) { setPath(b, t.dataset.pick, f.url); changed(); }
      return;
    }
    if (t.dataset.unpick) { setPath(b, t.dataset.unpick, null); changed(); return; }
    if (t.dataset.iadd) {
      const arr = t.dataset.iadd;
      const blank = { items: { icons: { icon: 'check', title: '', text: '', title_en: '', text_en: '' }, stats: { value: '', unit: '', label: '', label_en: '' }, faq: { q: '', a: '', q_en: '', a_en: '' }, box: { image: null, label: '', label_en: '' } }[b.type] || card0(), points: '', rows: { k: '', v: '' } }[arr];
      (b[arr] = b[arr] || []).push(clone(blank));
      changed();
      list.querySelector(`[data-bid="${b.id}"] .spe-items > :last-child input, [data-bid="${b.id}"] .spe-items > :last-child textarea`)?.focus();
      return;
    }
    if (t.dataset.irm) { const [arr, k] = t.dataset.irm.split('.'); b[arr].splice(Number(k), 1); changed(); return; }
    if (t.dataset.imv) {
      const [arr, k, d] = t.dataset.imv.split('.'), a = b[arr], x = Number(k), y = x + Number(d);
      [a[x], a[y]] = [a[y], a[x]]; changed(); return;
    }
    if (t.hasAttribute('data-specs-copy')) {
      const sp = getProduct().specs || [];
      if (!sp.length) { alert('لا توجد مواصفات في بطاقة «المواصفات» لهذا المنتج.'); return; }
      b.rows = [...b.rows.filter(r => r.k || r.v), ...clone(sp)].slice(0, MAX.specs); changed(); return;
    }
    if (t.dataset.icon) { iconPop(t, n => { setPath(b, t.dataset.icon, n); changed(); }); }
  });

  // نقاط على الصورة: ضغطة تضيف نقطة، والسحب يحرّكها
  list.addEventListener('pointerdown', e => {
    const box = e.target.closest('[data-hs]');
    if (!box) return;
    const b = find(box.closest('[data-bid]').dataset.bid);
    const pos = ev => { const r = box.getBoundingClientRect(); return { x: Math.round(Math.max(0, Math.min(100, (ev.clientX - r.left) / r.width * 100)) * 10) / 10, y: Math.round(Math.max(0, Math.min(100, (ev.clientY - r.top) / r.height * 100)) * 10) / 10 }; };
    const dot = e.target.closest('[data-hsd]');
    if (!dot) {
      if ((b.points || []).length >= MAX.hs) { alert(`الحد الأقصى ${MAX.hs} نقطة.`); return; }
      (b.points = b.points || []).push({ ...pos(e), title: '', text: '', title_en: '', text_en: '' });
      changed();
      list.querySelector(`[data-bid="${b.id}"] .spe-items > :last-child input`)?.focus();
      return;
    }
    e.preventDefault();
    const k = Number(dot.dataset.hsd);
    dot.setPointerCapture(e.pointerId);
    const mv = ev => { const p = pos(ev); Object.assign(b.points[k], p); dot.style.left = p.x + '%'; dot.style.top = p.y + '%'; };
    const up = () => { dot.removeEventListener('pointermove', mv); dot.removeEventListener('pointerup', up); changed(false); };
    dot.addEventListener('pointermove', mv);
    dot.addEventListener('pointerup', up);
  });

  // السحب للترتيب
  if (window.Sortable) Sortable.attach(list, { handle: '.spe-grip', onDrop: items => { S.blocks = items.map(li => find(li.dataset.bid)); changed(); } });

  // نافذة اختيار الأيقونة
  let pop;
  function iconPop(btn, cb) {
    pop?.remove();
    pop = document.createElement('div');
    pop.className = 'spe-pop';
    pop.innerHTML = Object.keys(ICON_NAMES).map(n => `<button type="button" data-n="${n}" title="${ICON_NAMES[n]}">${ico(n)}<small>${ICON_NAMES[n]}</small></button>`).join('');
    btn.after(pop);
    const close = ev => { if (!pop.contains(ev.target) && ev.target !== btn) { pop.remove(); document.removeEventListener('pointerdown', close, true); } };
    pop.addEventListener('click', ev => { const n = ev.target.closest('[data-n]'); if (n) { pop.remove(); document.removeEventListener('pointerdown', close, true); cb(n.dataset.n); } });
    setTimeout(() => document.addEventListener('pointerdown', close, true));
  }

  // ===== أزرار أعلى البطاقة =====
  const toggle = (id, fn) => $(id).addEventListener('click', () => { fn(); render(); onChange(); });
  toggle('speOn', () => { S.enabled = !S.enabled; });
  toggle('speAnim', () => { S.animate = !S.animate; });
  toggle('speSticky', () => { S.sticky = !S.sticky; });
  $('speEn').addEventListener('click', () => { en = !en; localStorage.setItem('sp-ed-en', en ? '1' : '0'); render(); });

  function addBlocks(blocks, replace) {
    if (replace) S.blocks = [];
    blocks = blocks.slice(0, 40 - S.blocks.length);
    blocks.forEach(b => { b.id = uid(); });
    S.blocks.push(...blocks);
    if (!S.enabled && blocks.length) S.enabled = true;
    if (blocks.length === 1) open.add(blocks[0].id);
    changed();
    if (blocks[0]) setTimeout(() => list.querySelector(`[data-bid="${blocks[0].id}"]`)?.scrollIntoView({ block: 'center', behavior: 'smooth' }), 50);
  }

  // إضافة بلوك
  const dlg = (id, title, body, foot = '') => {
    const d = document.createElement('dialog');
    d.className = 'dlg dlg-md spe-dlg'; d.id = id;
    d.innerHTML = `<div class="dlg-head"><h3>${title}</h3><button type="button" class="ic dlg-x" aria-label="إغلاق">${I.x}</button></div><div class="dlg-body">${body}</div>${foot}`;
    document.body.appendChild(d);
    d.querySelector('.dlg-x').addEventListener('click', () => d.close());
    d.addEventListener('click', e => { if (e.target === d) d.close(); });
    return d;
  };
  const addDlg = dlg('speAddDlg', 'إضافة بلوك', `<div class="spe-types">${Object.entries(TYPES).map(([k, [t, d, svg]]) => `<button type="button" data-type="${k}"><span>${svg}</span><b>${t}</b><small>${d}</small></button>`).join('')}</div>`);
  addDlg.addEventListener('click', e => { const t = e.target.closest('[data-type]'); if (t) { addDlg.close(); addBlocks([newBlock(t.dataset.type)]); } });
  $('speAdd').addEventListener('click', () => addDlg.showModal());
  $('speAdd2').addEventListener('click', () => addDlg.showModal());
  $('speEmpty').addEventListener('click', () => addDlg.showModal());

  // قوالب جاهزة: تبدأ بصور المنتج ومواصفاته، وتكمل الكتابة بنفسك
  const TPL = {
    phone: ['جوال', 'صورة كبيرة، أرقام، مميزات، صورة + نص، مواصفات، في العلبة، أسئلة', () => [
      mk('hero', { theme: 'dark', title: 'اكتب هنا جملة قوية عن الجوال', text: 'سطر يوضح أهم ميزة' }, 0),
      mk('stats', { theme: 'dark', title: 'أرقام تتكلم', items: [['6.8', 'inch', 'الشاشة'], ['5000', 'mAh', 'البطارية'], ['120', 'W', 'الشحن'], ['256', 'GB', 'التخزين']].map(([value, unit, label]) => ({ value, unit, label, label_en: '' })) }),
      mk('icons', { title: 'ليش تختاره؟', items: [['cpu', 'معالج سريع'], ['camera', 'كاميرا احترافية'], ['battery', 'بطارية تدوم'], ['shield', 'كفالة رسمية']].map(([icon, title]) => ({ icon, title, text: '', title_en: '', text_en: '' })) }),
      mk('split', { theme: 'soft', title: 'الشاشة', text: 'اكتب وصف الشاشة', points: ['ميزة أولى', 'ميزة ثانية'] }, 1),
      mk('split', { title: 'الكاميرا', text: 'اكتب وصف الكاميرا', points: ['ميزة أولى', 'ميزة ثانية'] }, 2),
      mk('specs', { title: 'المواصفات الكاملة' }),
      mk('box', { theme: 'soft', title: 'في العلبة', items: ['الجهاز', 'كيبل شحن', 'أداة الشريحة'].map(label => ({ image: null, label, label_en: '' })) }),
      mk('faq', { title: 'الأسئلة الشائعة', items: [['هل الجهاز يدعم العربي؟', ''], ['كم مدة الكفالة؟', '']].map(([q, a]) => ({ q, a, q_en: '', a_en: '' })) }),
    ]],
    accessory: ['إكسسوار', 'صورة كبيرة، مميزات، صورتين، مواصفات، أسئلة', () => [
      mk('hero', { theme: 'soft', layout: 'below', title: 'اكتب اسم الإكسسوار بشكل جذاب', text: 'لمن هذا المنتج وليش يحتاجه' }, 0),
      mk('icons', { title: 'المميزات', items: [['bolt', 'شحن سريع'], ['shield', 'حماية'], ['check', 'متوافق'], ['truck', 'توصيل سريع']].map(([icon, title]) => ({ icon, title, text: '', title_en: '', text_en: '' })) }),
      mk('duo', { title: 'التفاصيل', items: [1, 2].map(i => ({ ...card0(), image: img(i) })) }),
      mk('specs', { theme: 'soft', title: 'المواصفات' }),
      mk('faq', { title: 'الأسئلة الشائعة', items: [['هل يناسب جهازي؟', '']].map(([q, a]) => ({ q, a, q_en: '', a_en: '' })) }),
    ]],
    audio: ['سماعات', 'صورة كبيرة، أرقام، نقاط على الصورة، فيديو، مواصفات', () => [
      mk('hero', { theme: 'dark', title: 'صوت يغمرك', text: 'اكتب أهم ميزة في السماعة' }, 0),
      mk('stats', { theme: 'dark', items: [['40', 'h', 'ساعات تشغيل'], ['50', 'mm', 'حجم السماعة'], ['10', 'min', 'شحن سريع']].map(([value, unit, label]) => ({ value, unit, label, label_en: '' })) }),
      mk('hotspots', { theme: 'soft', title: 'تعرف عليها', image: img(1) || img(0) }),
      mk('icons', { title: 'المميزات', items: [['speaker', 'صوت نقي'], ['bluetooth', 'بلوتوث 5.3'], ['battery', 'بطارية طويلة'], ['headset', 'مايك واضح']].map(([icon, title]) => ({ icon, title, text: '', title_en: '', text_en: '' })) }),
      mk('video', { theme: 'dark', title: 'شوف الفيديو' }),
      mk('specs', { title: 'المواصفات' }),
    ]],
    cooler: ['تبريد / مراوح', 'صورة كبيرة، قبل وبعد، أرقام، صورة + نص، في العلبة', () => [
      mk('hero', { theme: 'dark', title: 'برودة بدون توقف', text: 'اكتب أهم ميزة في التبريد' }, 0),
      mk('compare', { theme: 'dark', title: 'الفرق واضح', before_label: 'بدون تبريد', after_label: 'مع التبريد' }),
      mk('stats', { title: 'الأداء', items: [['-20', '°C', 'تبريد'], ['3', 'W', 'استهلاك'], ['25', 'dB', 'هدوء']].map(([value, unit, label]) => ({ value, unit, label, label_en: '' })) }),
      mk('split', { theme: 'soft', title: 'تركيب سهل', text: 'اشرح طريقة التركيب', points: ['ميزة أولى'] }, 1),
      mk('box', { title: 'في العلبة', items: ['المبرد', 'كيبل'].map(label => ({ image: null, label, label_en: '' })) }),
    ]],
  };
  function img(i) { const im = getProduct().images || []; return im[i]?.url || null; }
  function mk(type, o, imgIdx) { const b = Object.assign(newBlock(type), o); if (imgIdx !== undefined && 'image' in b && !b.image) b.image = img(imgIdx); return b; }
  const tplDlg = dlg('speTplDlg', 'قوالب جاهزة', `<p class="s">القالب يضيف بلوكات جاهزة بصور المنتج ومواصفاته، وبعدها تعدّل الكلام والصور.</p>
    <div class="spe-types tpl">${Object.entries(TPL).map(([k, [t, d]]) => `<button type="button" data-tpl="${k}"><b>${t}</b><small>${d}</small></button>`).join('')}</div>
    <div class="sw-row" id="speTplMode" hidden><div><b>استبدال البلوكات الحالية</b><p>إذا أطفأته تنضاف بلوكات القالب بعد بلوكاتك.</p></div><button type="button" class="tg" role="switch" aria-checked="false" id="speTplRep"></button></div>`);
  tplDlg.querySelector('#speTplRep').addEventListener('click', e => { e.currentTarget.classList.toggle('on'); e.currentTarget.setAttribute('aria-checked', e.currentTarget.classList.contains('on')); });
  tplDlg.addEventListener('click', e => {
    const t = e.target.closest('[data-tpl]');
    if (!t) return;
    tplDlg.close();
    open.clear();
    addBlocks(TPL[t.dataset.tpl][2](), tplDlg.querySelector('#speTplRep').classList.contains('on'));
  });
  $('speTpl').addEventListener('click', () => { tplDlg.querySelector('#speTplMode').hidden = !S.blocks.length; tplDlg.showModal(); });

  // زر «تحويله لمنتج خارق» أعلى محرر المنتج العادي: يشغّله وينزل للبطاقة، ولو ما فيه بلوكات يفتح القوالب الجاهزة
  $('peSuper')?.addEventListener('click', () => {
    S.enabled = true;
    changed();
    card.scrollIntoView({ block: 'start', behavior: 'smooth' });
    if (!S.blocks.length) setTimeout(() => $('speTpl').click(), 350);
  });

  // نسخ البلوكات من منتج آخر
  const cpDlg = dlg('speCopyDlg', 'نسخ من منتج آخر', `<input class="fi" id="speCopyQ" placeholder="ابحث باسم المنتج" type="search"><ul class="spe-src" id="speCopyList"></ul>
    <div class="sw-row" id="speCopyMode" hidden><div><b>استبدال البلوكات الحالية</b><p>إذا أطفأته تنضاف البلوكات المنسوخة بعد بلوكاتك.</p></div><button type="button" class="tg" role="switch" aria-checked="false" id="speCopyRep"></button></div>`);
  cpDlg.querySelector('#speCopyRep').addEventListener('click', e => { e.currentTarget.classList.toggle('on'); e.currentTarget.setAttribute('aria-checked', e.currentTarget.classList.contains('on')); });
  let cpT;
  async function loadSources() {
    const ul = cpDlg.querySelector('#speCopyList');
    ul.innerHTML = '<li class="s">جارٍ التحميل…</li>';
    try {
      const r = await Api.get('admin/products/super-sources?q=' + encodeURIComponent(cpDlg.querySelector('#speCopyQ').value.trim()));
      const cur = getProduct().id;
      const rows = r.products.filter(p => p.id !== cur);
      ul.innerHTML = rows.length ? rows.map(p => `<li><button type="button" data-src="${p.id}"><span class="spe-th">${p.image ? `<img src="${esc(p.image)}" alt="">` : I.img}</span><span><b>${esc(p.name)}</b><small>${p.blocks} ${p.blocks === 1 ? 'بلوك' : p.blocks === 2 ? 'بلوكين' : 'بلوكات'}${p.enabled ? '' : ' · متوقف'}</small></span></button></li>`).join('')
        : '<li class="s">لا توجد منتجات أخرى فيها «المنتج الخارق» بعد.</li>';
    } catch (err) { ul.innerHTML = `<li class="s err">${esc(err.message)}</li>`; }
  }
  cpDlg.querySelector('#speCopyQ').addEventListener('input', () => { clearTimeout(cpT); cpT = setTimeout(loadSources, 300); });
  cpDlg.addEventListener('click', async e => {
    const t = e.target.closest('[data-src]');
    if (!t) return;
    t.disabled = true;
    try {
      const r = await Api.get(`admin/products/${t.dataset.src}`);
      const blocks = clone(r.product.super?.blocks || []);
      cpDlg.close();
      open.clear();
      addBlocks(blocks, cpDlg.querySelector('#speCopyRep').classList.contains('on'));
    } catch (err) { alert(err.message); t.disabled = false; }
  });
  $('speCopy').addEventListener('click', () => { cpDlg.querySelector('#speCopyMode').hidden = !S.blocks.length; cpDlg.showModal(); loadSources(); });

  // رفع صور دفعة واحدة: كل صورة تصير بلوك «صورة كبيرة» بعرض الصفحة
  $('speImgs').addEventListener('click', async () => {
    const files = await MediaLibrary.pick({ title: 'صور العرض (كل صورة تصير بلوك بعرض الصفحة)', multiple: true });
    if (!files || !files.length) return;
    open.clear();
    addBlocks(files.map(f => Object.assign(newBlock('hero'), { image: f.url, layout: 'below', theme: 'light' })));
  });

  // ===== المعاينة الحية (جوال / كمبيوتر) =====
  const pv = dlg('spePvDlg', 'معاينة المنتج الخارق', `<div class="spe-pv-bar"><div class="seg"><button type="button" data-dev="mob" class="on">📱 جوال</button><button type="button" data-dev="desk">🖥 كمبيوتر</button></div><small class="s">المعاينة تتحدث مباشرة مع كل تعديل — بدون حفظ</small></div><div class="spe-pv-stage" id="spePvStage"><iframe id="spePvFrame" title="معاينة" src="about:blank"></iframe></div>`);
  pv.classList.add('spe-pv');
  let dev = 'mob', frameReady = false;
  const frame = pv.querySelector('#spePvFrame');
  frame.addEventListener('load', () => { frameReady = frame.src.includes('super-preview'); post(); });
  function layoutPv() {
    const st = pv.querySelector('#spePvStage');
    const W = st.clientWidth, H = st.clientHeight;
    if (dev === 'mob') { frame.style.width = '390px'; frame.style.height = Math.min(H - 20, 844) + 'px'; frame.style.transform = ''; st.classList.add('mob'); return; }
    st.classList.remove('mob');
    const s = Math.min(1, W / 1280);
    frame.style.width = '1280px'; frame.style.height = (H / s) + 'px'; frame.style.transform = `scale(${s})`;
  }
  pv.addEventListener('click', e => { const d = e.target.closest('[data-dev]'); if (!d) return; dev = d.dataset.dev; pv.querySelectorAll('[data-dev]').forEach(b => b.classList.toggle('on', b === d)); layoutPv(); });
  addEventListener('resize', () => { if (pv.open) layoutPv(); });
  function post() {
    if (!frameReady || !pv.open) return;
    frame.contentWindow.postMessage({ sp: { ...clone(S), blocks: S.blocks.filter(b => !b.hidden) } }, location.origin);
  }
  let pvT;
  function preview() { clearTimeout(pvT); pvT = setTimeout(post, 200); }
  $('spePv').addEventListener('click', () => {
    pv.showModal();
    layoutPv();
    if (!frameReady) frame.src = '/super-preview.html';
    else post();
  });

  window.SuperEditor = {
    set(v, opts = {}) {
      S = v && Array.isArray(v.blocks) ? { ...empty(), ...clone(v) } : empty();
      S.blocks = S.blocks.filter(b => TYPES[b.type]).map(b => ({ ...newBlock(b.type), ...b, id: /^[a-z0-9]{4,16}$/.test(b.id || '') ? b.id : uid() }));
      open = new Set();
      render();
    },
    get: () => clone(S),
    configure(o) { if (o.onChange) onChange = o.onChange; if (o.product) getProduct = o.product; },
  };
  render();
})();
