// تصميم صفحة المنتج «عصري» (Site::PRODUCT_STYLES modern — الكلاس pp-modern على main من الخادم).
// نفس عناصر الصفحة الأصلية (product-page.js و product-reviews.js تبقى كما هي) — هذا الملف يرتّبها ويضيف:
// شريط المصغّرات بأسهم، «شاهد الفيديو»، شارة التوفر، شريط المزايا، أيقونات التبويبات، تبويب التقييمات،
// تصميم المواصفات (products.spec_design أو جدول المواصفات بجانب صورة المنتج)، ملخص التقييمات، وزر السلة الثابت أسفل الجوال.
(function () {
  const root = document.querySelector('main.pp-modern');
  const x = window.__PRODUCT__;
  if (!root || !x || !document.getElementById('pd')) return;
  const $ = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const src = u => (u && !/^(https?:)?\/\//i.test(u) && u[0] !== '/' ? '/' + u : u);
  const el = (tag, cls, html) => { const e = document.createElement(tag); if (cls) e.className = cls; if (html != null) e.innerHTML = html; return e; };

  // ===== الأيقونات =====
  const P = {
    cart: '<path d="M7 18c-1.1 0-1.99.9-1.99 2S5.9 22 7 22s2-.9 2-2-.9-2-2-2zM1 2v2h2l3.6 7.59-1.35 2.45c-.16.28-.25.61-.25.96 0 1.1.9 2 2 2h12v-2H7.42c-.14 0-.25-.11-.25-.25l.03-.12.9-1.63h7.45c.75 0 1.41-.41 1.75-1.03l3.58-6.49A1.003 1.003 0 0 0 20 4H5.21l-.94-2H1zm16 16c-1.1 0-1.99.9-1.99 2s.89 2 1.99 2 2-.9 2-2-.9-2-2-2z"/>',
    zap: '<path d="M4 14a1 1 0 0 1-.78-1.63l9.9-10.2a.5.5 0 0 1 .86.46l-1.92 6.02A1 1 0 0 0 13 10h7a1 1 0 0 1 .78 1.63l-9.9 10.2a.5.5 0 0 1-.86-.46l1.92-6.02A1 1 0 0 0 11 14z"/>',
    star: '<path d="M12 1.8l3.1 6.4 7 1-5.1 4.9 1.2 7L12 17.8l-6.2 3.3 1.2-7L1.9 9.2l7-1z"/>',
    head: '<path d="M3 11h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-5Zm0 0a9 9 0 1 1 18 0m0 0v5a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3Z"/><path d="M21 16v2a4 4 0 0 1-4 4h-5"/>',
    truck: '<path d="M-6.5 8.5h6M-5 12h4.5M-6.5 15.5h6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" fill="none"/><path d="M20 8h-3V4H3c-1.1 0-2 .9-2 2v11h2c0 1.66 1.34 3 3 3s3-1.34 3-3h6c0 1.66 1.34 3 3 3s3-1.34 3-3h2v-5l-3-4zM6 18.5c-.83 0-1.5-.67-1.5-1.5s.67-1.5 1.5-1.5 1.5.67 1.5 1.5-.67 1.5-1.5 1.5zm13.5-9l1.96 2.5H17V9.5h2.5zm-1.5 9c-.83 0-1.5-.67-1.5-1.5s.67-1.5 1.5-1.5 1.5.67 1.5 1.5-.67 1.5-1.5 1.5z"/>',
    shield: '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
    file: '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M10 9H8M16 13H8M16 17H8"/>',
    gear: '<path d="M19.14 12.94c.04-.3.06-.61.06-.94 0-.32-.02-.64-.07-.94l2.03-1.58a.49.49 0 0 0 .12-.61l-1.92-3.32a.488.488 0 0 0-.59-.22l-2.39.96c-.5-.38-1.03-.7-1.62-.94l-.36-2.54a.484.484 0 0 0-.48-.41h-3.84c-.24 0-.43.17-.47.41l-.36 2.54c-.59.24-1.13.57-1.62.94l-2.39-.96c-.22-.08-.47 0-.59.22L2.74 8.87c-.12.21-.08.47.12.61l2.03 1.58c-.05.3-.09.63-.09.94s.02.64.07.94l-2.03 1.58a.49.49 0 0 0-.12.61l1.92 3.32c.12.22.37.29.59.22l2.39-.96c.5.38 1.03.7 1.62.94l.36 2.54c.05.24.24.41.48.41h3.84c.24 0 .44-.17.47-.41l.36-2.54c.59-.24 1.13-.56 1.62-.94l2.39.96c.22.08.47 0 .59-.22l1.92-3.32c.12-.22.07-.47-.12-.61l-2.01-1.58zM12 15.6c-1.98 0-3.6-1.62-3.6-3.6s1.62-3.6 3.6-3.6 3.6 1.62 3.6 3.6-1.62 3.6-3.6 3.6z"/>',
    tag: '<path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z"/><circle cx="7.5" cy="7.5" r=".6"/>',
    cpu: '<rect x="4" y="4" width="16" height="16" rx="2"/><rect x="9" y="9" width="6" height="6" rx="1"/><path d="M15 2v2M15 20v2M2 15h2M2 9h2M20 15h2M20 9h2M9 2v2M9 20v2"/>',
    usb: '<rect x="2" y="8" width="20" height="8" rx="4"/><path d="M7 12h10"/>',
    plug: '<path d="M12 22v-5M9 8V2M15 8V2M18 8v5a4 4 0 0 1-4 4h-4a4 4 0 0 1-4-4V8Z"/>',
    devs: '<path d="M11 20H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v3"/><rect x="13" y="9" width="9" height="13" rx="2"/><path d="M17.5 18.5h.01"/>',
    battery: '<rect x="2" y="7" width="17" height="10" rx="2"/><path d="M22 11v2M6 10v4M10 10v4"/>',
    screen: '<rect x="6" y="2" width="12" height="20" rx="2.5"/><path d="M11 18.5h2"/>',
    camera: '<path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3z"/><circle cx="12" cy="13" r="3.2"/>',
    sound: '<path d="M11 5 6 9H2v6h4l5 4z"/><path d="M15.5 8.5a5 5 0 0 1 0 7M19 5a10 10 0 0 1 0 14"/>',
    wifi: '<path d="M2 8.8a15 15 0 0 1 20 0M5 12.5a10 10 0 0 1 14 0M8.5 16a5 5 0 0 1 7 0"/><path d="M12 19.5h.01"/>',
    bt: '<path d="m7 7 10 10-5 5V2l5 5L7 17"/>',
    clock: '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
    heart: '<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>',
    box: '<path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="m3 8 9 5 9-5M12 13v8"/>',
    weight: '<path d="M6.5 8h11l3 12h-17z"/><circle cx="12" cy="5" r="2"/>',
    size: '<path d="M21 3 3 21M21 3h-6M21 3v6M3 21h6M3 21v-6"/>',
    color: '<circle cx="13.5" cy="6.5" r="1"/><circle cx="17.5" cy="10.5" r="1"/><circle cx="8.5" cy="7.5" r="1"/><circle cx="6.5" cy="12.5" r="1"/><path d="M12 2a10 10 0 0 0 0 20c.93 0 1.5-.75 1.5-1.66 0-.43-.17-.82-.44-1.11-.28-.3-.45-.7-.45-1.13 0-.92.75-1.66 1.67-1.66h1.99A5.73 5.73 0 0 0 22 10.7C22 5.9 17.52 2 12 2z"/>',
    check: '<circle cx="12" cy="12" r="10"/><path d="m8 12 3 3 5-6"/>',
    brand: '<rect x="3" y="4" width="18" height="16" rx="3"/><rect x="6.5" y="7.5" width="11" height="3.6" rx="1"/><rect x="6.5" y="12.9" width="11" height="3.6" rx="1"/>',
    feather: '<path d="M12.67 19a2 2 0 0 0 1.416-.588l6.154-6.172a6 6 0 0 0-8.49-8.49L5.586 9.914A2 2 0 0 0 5 11.328V18a1 1 0 0 0 1 1z"/><path d="M16 8 2 22M17.5 15H9"/>',
    chevR: '<path d="M9 18l6-6-6-6"/>', chevL: '<path d="M15 18l-6-6 6-6"/>', back: '<path d="M19 12H5M12 19l-7-7 7-7"/>',
    play: '<path d="M5 3.5v17l15-8.5z"/>', minus: '<path d="M5 12h14"/>', plus: '<path d="M12 5v14M5 12h14"/>'
  };
  const svg = (k, cls, vb) => `<svg class="ppm-i${cls ? ' ' + cls : ''}" viewBox="${vb || (k === 'truck' ? '-7 0 31 24' : '0 0 24 24')}" aria-hidden="true">${P[k] || P.check}</svg>`;
  // أيقونات «تصميم المواصفات» (نفس SpecDesign::ICONS): ملوّنة بالأصفر مع خط داكن — الألوان بكلاسات (y/k تعبئة، ys/ks خط) في style.css
  const DI = {
    bolt: '<path class="y" d="M4 14a1 1 0 0 1-.78-1.63l9.9-10.2a.5.5 0 0 1 .86.46l-1.92 6.02A1 1 0 0 0 13 10h7a1 1 0 0 1 .78 1.63l-9.9 10.2a.5.5 0 0 1-.86-.46l1.92-6.02A1 1 0 0 0 11 14z"/>',
    chip: '<path class="ys" stroke-width="1.6" stroke-linecap="round" d="M8 2v3M12 2v3M16 2v3M8 19v3M12 19v3M16 19v3M2 8h3M2 12h3M2 16h3M19 8h3M19 12h3M19 16h3"/><rect class="y" x="5" y="5" width="14" height="14" rx="2.5"/><rect class="ks" x="9" y="9" width="6" height="6" rx="1" stroke-width="1.5"/>',
    usb: '<rect class="k" x="1.5" y="7" width="21" height="10" rx="5"/><rect class="y" x="5" y="10.3" width="14" height="3.4" rx="1.7"/>',
    shield: '<path class="ks" stroke-width="1.7" stroke-linejoin="round" d="M12 2.2c2.6 1.9 5.4 2.7 8 2.8v6.3c0 4.7-3.4 7.6-8 9-4.6-1.4-8-4.3-8-9V5c2.6-.1 5.4-.9 8-2.8z"/><path class="ys" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" d="m8.6 11.6 2.4 2.4 4.4-4.7"/>',
    battery: '<rect class="ks" x="2" y="7" width="17" height="10" rx="2.2" stroke-width="1.7"/><rect class="y" x="4.3" y="9.3" width="9" height="5.4" rx="1"/><path class="ks" stroke-width="1.8" stroke-linecap="round" d="M21.5 10.5v3"/>',
    truck: '<path class="k" d="M20 8h-3V4H3c-1.1 0-2 .9-2 2v11h2c0 1.66 1.34 3 3 3s3-1.34 3-3h6c0 1.66 1.34 3 3 3s3-1.34 3-3h2v-5l-3-4zM6 18.5c-.83 0-1.5-.67-1.5-1.5s.67-1.5 1.5-1.5 1.5.67 1.5 1.5-.67 1.5-1.5 1.5zm13.5-9l1.96 2.5H17V9.5h2.5zm-1.5 9c-.83 0-1.5-.67-1.5-1.5s.67-1.5 1.5-1.5 1.5.67 1.5 1.5-.67 1.5-1.5 1.5z"/><rect class="y" x="4" y="7" width="9" height="2.4" rx="1.2"/>',
    star: '<path class="y ks" stroke-width="1.2" stroke-linejoin="round" d="M12 1.8l3.1 6.4 7 1-5.1 4.9 1.2 7L12 17.8l-6.2 3.3 1.2-7L1.9 9.2l7-1z"/>',
    check: '<circle class="y" cx="12" cy="12" r="10"/><path class="ks" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" d="m7.5 12.3 3 3 6-6.4"/>',
    wifi: '<path class="ks" stroke-width="2" stroke-linecap="round" d="M2 8.8a15 15 0 0 1 20 0M5 12.5a10 10 0 0 1 14 0"/><path class="ys" stroke-width="2" stroke-linecap="round" d="M8.5 16a5 5 0 0 1 7 0"/><circle class="k" cx="12" cy="19.6" r="1.4"/>',
    bluetooth: '<circle class="y" cx="12" cy="12" r="10.5"/><path class="ks" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" d="m8 8.5 8 7-4 3.5v-14l4 3.5-8 7"/>',
    screen: '<rect class="k" x="5.5" y="1.8" width="13" height="20.4" rx="2.6"/><rect class="y" x="7.3" y="3.8" width="9.4" height="14.4" rx="1"/>',
    sound: '<path class="y ks" stroke-width="1.5" stroke-linejoin="round" d="M11 5 6 9H2v6h4l5 4z"/><path class="ks" stroke-width="1.8" stroke-linecap="round" d="M15.5 8.5a5 5 0 0 1 0 7M19 5a10 10 0 0 1 0 14"/>',
    camera: '<path class="k" d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3z"/><circle class="y" cx="12" cy="13" r="3.6"/>',
    clock: '<circle class="y" cx="12" cy="12" r="10"/><path class="ks" stroke-width="2" stroke-linecap="round" d="M12 6.5V12l3.6 2"/>',
    heart: '<path class="y ks" stroke-width="1.4" stroke-linejoin="round" d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>',
    box: '<path class="y ks" stroke-width="1.5" stroke-linejoin="round" d="M21 8 12 3 3 8v8l9 5 9-5z"/><path class="ks" stroke-width="1.5" stroke-linejoin="round" d="m3 8 9 5 9-5M12 13v8"/>'
  };
  const dIcon = (k, cls) => `<svg class="ppm-di${cls ? ' ' + cls : ''}" viewBox="0 0 24 24" aria-hidden="true">${DI[k] || DI.check}</svg>`;

  const info = document.querySelector('.pd-info');
  const addBtn = $('pdAdd'), nowBtn = $('pdNow');

  // ===== المعرض: نسبة الصورة الأولى، «شاهد الفيديو»، شريط المصغّرات بسهمين =====
  const mainBox = $('pdMain'), img = $('pdImg');
  // نسبة المربع من الصورة الأولى (1 إلى 2.2)، وكل صورة بنفس النسبة تقريباً تملأ المربع (cover) والباقي تظهر كاملة (contain)
  let boxAr = 0;
  const ratio = () => {
    if (!img.naturalWidth) return;
    const r = img.naturalWidth / img.naturalHeight;
    if (!boxAr) { boxAr = Math.max(1, Math.min(2.2, r)); root.style.setProperty('--ppm-ar', String(boxAr)); }
    mainBox.classList.toggle('ppm-wide', r >= 1.25 && Math.abs(r - boxAr) / boxAr < 0.12);
  };
  img.addEventListener('load', ratio);
  if (img.complete) ratio();

  const vid = (x.super && Array.isArray(x.super.blocks) ? x.super.blocks : []).some(b => b && b.type === 'video');
  if (vid) {
    const v = el('button', 'ppm-vid', `${svg('play')}شاهد الفيديو`);
    v.type = 'button';
    v.addEventListener('click', e => {
      e.stopPropagation();
      const t = document.querySelector('#pdSuper .sp-k-video');
      if (t) t.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
    mainBox.parentNode.appendChild(v);
  }

  const thumbs = $('pdThumbs');
  const th = el('div', 'ppm-th');
  thumbs.parentNode.insertBefore(th, thumbs);
  const arw = (k, label, target) => {
    const b = el('button', 'ppm-arw', svg(k));
    b.type = 'button'; b.setAttribute('aria-label', label);
    b.addEventListener('click', () => $(target).click());
    return b;
  };
  // بالعربي: «السابقة» يمين و«التالية» يسار
  th.append(arw('chevR', 'الصورة السابقة', 'pdPrev'), thumbs, arw('chevL', 'الصورة التالية', 'pdNext'));
  if ((x.images || []).length < 2) th.classList.add('ppm-one');

  // ===== المعلومات: الاسم والوصف القصير + شارة التوفر، السعر + الكمية، الزران، شريط المزايا =====
  const hd = el('div', 'ppm-hd'), ht = el('div', 'ppm-ht');
  ht.append($('pdTitle'), $('pdShort'));
  hd.append(ht, $('pdStock'));
  const buy = el('div', 'ppm-buy');
  buy.append(document.querySelector('.pd-price-row'), document.querySelector('.pd-qty'));
  const btns = el('div', 'ppm-btns');
  btns.append(nowBtn, addBtn);
  const feat = el('div', 'ppm-feat', `<div>${svg('head')}<span>دعم فني<br>ومساعدة</span></div><i></i>`
    + `<div>${svg('truck', 'ppm-truck')}<span>توصيل سريع<br>لكل الكويت</span></div><i></i>`
    + `<div>${svg('shield')}<span>دفع آمن<br>ومضمون</span></div>`);
  const more = el('div', 'ppm-more');
  ['pdBrand', 'pdWarranty'].forEach(id => $(id) && more.appendChild($(id)));
  const sku = info.querySelector('.pd-sku'); if (sku) more.appendChild(sku);
  more.appendChild($('pdHighlights'));
  info.prepend(hd);
  const ver = $('pdVersionsBox');
  hd.after(...[ver, buy, btns].filter(Boolean));
  const after = $('pdMsg') || btns;
  after.after(feat, more);
  info.querySelectorAll(':scope > .pd-label').forEach(l => { l.hidden = true; });
  $('pdMinus').innerHTML = svg('minus'); $('pdPlus').innerHTML = svg('plus');

  // شارة التوفر (product-page.js يكتب «● النص» ويعيده عند store:status)
  const stock = $('pdStock');
  const pill = () => {
    const t = stock.textContent.trim();
    if (t[0] !== '●') return;
    const c = stock.classList.contains('out') ? 'out' : stock.classList.contains('low') ? (x.stock === 0 ? 'pre' : 'low') : 'in';
    const label = c === 'in' ? 'متوفر' : c === 'out' ? 'غير متوفر' : c === 'pre' ? 'حجز مسبق' : t.slice(1).trim();
    const ic = c === 'in' ? '<circle cx="12" cy="12" r="11" fill="currentColor"/><path d="M7 12.4l3.2 3.1L17 8.8" fill="none" style="stroke:var(--ppm-pill)" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"/>'
      : c === 'out' ? '<circle cx="12" cy="12" r="11" fill="currentColor"/><path d="m8 8 8 8M16 8l-8 8" fill="none" style="stroke:var(--ppm-pill)" stroke-width="2.6" stroke-linecap="round"/>'
        : '<circle cx="12" cy="12" r="11" fill="currentColor"/><path d="M12 6.5V12l3.5 2" fill="none" style="stroke:var(--ppm-pill)" stroke-width="2.4" stroke-linecap="round"/>';
    stock.title = t.slice(1).trim();
    stock.dataset.k = c;
    stock.innerHTML = `<svg viewBox="0 0 24 24" aria-hidden="true">${ic}</svg><span>${esc(label)}</span>`;
  };
  pill();
  new MutationObserver(pill).observe(stock, { childList: true, characterData: true, subtree: true });

  // السعر: الرقم كبير مع خط أصفر و«د.ك» أصغر
  const price = $('pdPrice');
  const priceFix = () => {
    if (price.querySelector('b')) return;
    const m = price.textContent.trim().match(/^([\d.,٫٬]+)\s*(.*)$/);
    if (m) price.innerHTML = `<b>${esc(m[1])}</b><small>${esc(m[2])}</small>`;
  };
  priceFix();
  new MutationObserver(priceFix).observe(price, { childList: true, characterData: true, subtree: true });

  // ===== التبويبات: أيقونات + «تقييمات العملاء (4.8 ★)» =====
  const tabs = document.querySelector('.pd-tabs');
  tabs.closest('.pd-card').classList.add('ppm-card');
  const tDesc = tabs.querySelector('[data-tab="desc"]'), tSpecs = tabs.querySelector('[data-tab="specs"]');
  tDesc.insertAdjacentHTML('afterbegin', svg('file'));
  tSpecs.insertAdjacentHTML('afterbegin', svg('gear', 'ppm-fill'));
  const num = n => Number(n || 0).toFixed(1);   // أرقام إنجليزية مثل التصميم (4.8)
  let tRev = null;
  const rvLabel = s => `${svg('star', 'ppm-fill ppm-st')}تقييمات العملاء${s && s.count ? ` <em>(${num(s.average)} ${svg('star', 'ppm-fill ppm-st2')})</em>` : ''}`;
  if (x.rating && $('reviews')) {
    tRev = el('button', '', rvLabel(x.rating));
    tRev.type = 'button'; tRev.setAttribute('role', 'tab'); tRev.setAttribute('aria-selected', 'false'); tRev.dataset.tab = 'reviews';
    tabs.appendChild(tRev);
    // لا يغيّر اللوحة: يفتح قسم التقييمات وينزل له (قبل مستمع product-page.js)
    tabs.addEventListener('click', e => {
      if (!e.target.closest('[data-tab="reviews"]')) return;
      e.stopImmediatePropagation();
      openReviews(true);
      $('reviews').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }, true);
  }
  tabs.classList.add('ppm-n' + tabs.children.length);

  // ===== المواصفات =====
  const sd = x.spec_design || null;
  const specs = (x.specs || []).filter(s => s && (s.k || s.v));
  const RULES = [
    [/علام|ماركة|براند|brand/i, 'brand'], [/قدر|واط|قوة|power|watt/i, 'zap'], [/تقني|شريح|معالج|chip|cpu|processor/i, 'cpu'],
    [/منفذ|مخرج|port|usb/i, 'usb'], [/توافق|متوافق|compat/i, 'devs'], [/جهد|إدخال|ادخال|فولت|input|volt/i, 'plug'],
    [/بطاري|battery|mah/i, 'battery'], [/شاش|عرض|screen|display/i, 'screen'], [/ضمان|حماي|warranty/i, 'shield'],
    [/كاميرا|camera/i, 'camera'], [/صوت|سماع|audio|sound/i, 'sound'], [/واي|wifi|wi-fi|شبك/i, 'wifi'], [/بلوتوث|bluetooth/i, 'bt'],
    [/وزن|weight/i, 'feather'], [/مقاس|حجم|أبعاد|ابعاد|طول|size|dimension/i, 'size'], [/لون|color|colour/i, 'color'],
    [/مدة|وقت|ساعة|time/i, 'clock'], [/محتوي|العلبة|box/i, 'box']
  ];
  const rowIcon = k => (RULES.find(r => r[0].test(k)) || [0, 'check'])[1];
  // جدول المواصفات: الأيقونة والاسم يمين والقيمة يسار، وصف العلامة التجارية بشعارها (يُضاف أولاً إذا للمنتج علامة وما في صف لها)
  const BRAND = /علام|ماركة|براند|brand/i;
  const blogo = x.brand && x.brand.logo ? `<img class="ppm-stlogo" src="${esc(src(x.brand.logo))}" alt="${esc(x.brand.name)}" loading="lazy">` : '';
  if (x.brand && x.brand.name && specs.length && !specs.some(s => BRAND.test(s.k || ''))) specs.unshift({ k: 'العلامة التجارية', v: x.brand.name });
  const rowsHtml = () => specs.map(s => {
    const isB = blogo && BRAND.test(s.k || '');
    return `<div${isB ? ' class="ppm-stb"' : ''}><dt>${svg(rowIcon(s.k || ''))}<span>${esc(s.k)}</span></dt><dd>${isB ? blogo : `<span dir="auto">${esc(s.v)}</span>`}</dd></div>`;
  }).join('');
  const stHtml = aside => `<section class="ppm-stw"><h3>المواصفات الفنية</h3><div class="ppm-stg${aside && specs.length ? '' : ' ppm-stg1'}">${specs.length ? `<dl class="ppm-st">${rowsHtml()}</dl>` : ''}${aside || ''}</div></section>`;
  const firstImg = (x.images && x.images[0] && x.images[0].url) || '';
  const panel = document.querySelector('.pd-panel[data-panel="specs"]');
  let sp = null;
  if (sd) {
    const logo = x.brand && x.brand.logo ? `<img class="ppm-logo" src="${esc(src(x.brand.logo))}" alt="${esc(x.brand.name)}">` : (x.brand ? `<span class="ppm-bname">${esc(x.brand.name)}</span>` : '');
    const hero = sd.title || sd.subtitle || (sd.chips || []).length || sd.image;
    const heroImg = src(sd.image || firstImg);
    const side = sd.side || {};
    const hasSide = side.image || side.title || side.text;
    sp = el('div', 'ppm-sd', `
      ${hero ? `<div class="ppm-hero">
        ${heroImg ? `<span class="ppm-hp"><img src="${esc(heroImg)}" alt="" loading="lazy"></span>` : ''}
        <div class="ppm-hx" dir="ltr">${logo}${sd.title ? `<strong dir="auto">${esc(sd.title)}</strong>` : ''}${sd.subtitle ? `<small dir="auto">${esc(sd.subtitle)}</small>` : ''}
          ${(sd.chips || []).length ? `<div class="ppm-mini">${sd.chips.map(c => `<span>${dIcon(c.icon)}${c.title ? `<b dir="auto">${esc(c.title)}</b>` : ''}${c.text ? `<em dir="rtl">${esc(c.text)}</em>` : ''}</span>`).join('')}</div>` : ''}
        </div></div>` : ''}
      ${(sd.cards || []).length ? `<div class="ppm-fc ppm-fc${sd.cards.length}">${sd.cards.map(c => `<div>${dIcon(c.icon, 'ppm-fci')}<span>${c.title ? `<b>${esc(c.title)}</b>` : ''}${c.text ? `<p>${esc(c.text)}</p>` : ''}</span></div>`).join('')}</div>` : ''}
      ${specs.length || hasSide ? stHtml(hasSide ? `<div class="ppm-side">${side.image ? `<img src="${esc(src(side.image))}" alt="" loading="lazy">` : ''}${side.title ? `<b>${esc(side.title)}</b>` : ''}${side.text ? `<p>${esc(side.text)}</p>` : ''}</div>` : '') : ''}`);
  } else if (specs.length) {
    sp = el('div', 'ppm-spec', stHtml(firstImg ? `<div class="ppm-pic"><img src="${esc(src(firstImg))}" alt="" loading="lazy"></div>` : ''));
  }
  if (sp) {
    panel.querySelector('.pd-specs')?.setAttribute('hidden', '');
    panel.appendChild(sp);
    tSpecs.hidden = false;
    tSpecs.click();   // التصميم يفتح على المواصفات (نفس مستمع التبويبات الأصلي)
  }

  // ===== ملخص التقييمات =====
  const rv = $('reviews');
  function openReviews(on) {
    if (!rv) return;
    rv.classList.toggle('ppm-open', on);
    const a = rv.querySelector('.ppm-all');
    if (a) a.innerHTML = `${svg('back')}${on ? 'إخفاء التقييمات' : 'عرض جميع التقييمات'}`;
  }
  if (rv && x.rating) {
    const side = rv.querySelector('.rv-side');
    const h = $('rvTitle');
    h.insertAdjacentHTML('afterbegin', svg('star', 'ppm-fill'));
    const all = el('button', 'ppm-all');
    all.type = 'button';
    all.addEventListener('click', () => openReviews(!rv.classList.contains('ppm-open')));
    const who = el('div', 'ppm-who'); who.hidden = true;
    const line = el('i', 'ppm-line');
    side.append(line, all, who);
    side.appendChild($('rvMe'));
    openReviews(false);
    const word = n => `تقييم (${Number(n)})`;
    const summary = s => {
      if (!s) return;
      $('rvAvg').textContent = s.count ? num(s.average) : '';
      $('rvTotal').textContent = s.count ? word(s.count) : 'لا توجد تقييمات بعد';
      if (tRev) tRev.innerHTML = rvLabel(s);
    };
    summary(x.rating);
    document.addEventListener('reviews:summary', e => summary(e.detail));
    document.addEventListener('reviews:list', e => {
      const r = (e.detail || [])[0];
      who.hidden = !r;
      if (r) who.innerHTML = `<span class="ppm-ava" aria-hidden="true">${esc((r.author || '؟').trim().charAt(0))}</span><div><b>${esc(r.author)}</b><span class="rv-stars"><span class="rv-stars-in" style="--p:${Math.max(0, Math.min(5, r.rating)) / 5 * 100}%" aria-hidden="true"></span></span></div>`;
    });
    // فتح النموذج («اكتب تقييماً» أو من رابط #write-review) يفتح القسم كاملاً
    const form = $('rvForm');
    new MutationObserver(() => { if (!form.hidden) openReviews(true); }).observe(form, { attributes: true, attributeFilter: ['hidden'] });
    if (location.hash === '#write-review') openReviews(true);
  }

  // ===== زر «أضف للسلة» الثابت أسفل الجوال والتابلت (يضغط الزر الأصلي) =====
  const bar = el('div', 'ppm-bar');
  const bb = el('button', 'ppm-bar-b');
  bb.type = 'button';
  bar.appendChild(bb);
  document.body.appendChild(bar);
  const mirror = () => {
    const t = addBtn.textContent.trim() || 'أضف للسلة';
    bb.innerHTML = `${svg('cart', 'ppm-fill')}<span>${esc(t)}</span>`;
    bb.disabled = addBtn.disabled;
    bb.classList.toggle('done', addBtn.classList.contains('done'));
    bb.classList.toggle('loading', addBtn.classList.contains('loading'));
  };
  mirror();
  new MutationObserver(mirror).observe(addBtn, { childList: true, characterData: true, subtree: true, attributes: true, attributeFilter: ['disabled', 'class'] });
  bb.addEventListener('click', () => addBtn.click());
  // فوق الشريط السفلي (.nbar) إن كان ظاهراً، ومساحة أسفل الصفحة بقدر الزر
  const nbar = document.querySelector('.nbar');
  const place = () => {
    let y = 0, lift = 0;
    if (nbar && !nbar.hidden) {
      const cs = getComputedStyle(nbar);
      if (cs.display !== 'none' && cs.position === 'fixed') {
        y = nbar.getBoundingClientRect().height + (parseFloat(cs.bottom) || 0);
        // nb-center / nb-bubble: فوق الشريط مساحة شفافة للزر المرفوع (--nb-lift) — الزر الثابت ينزل لها ويملؤها بخلفيته
        const nl = parseFloat(cs.getPropertyValue('--nb-lift')) || 0;
        y -= nl;
        if (nl) {
          // الخلفية تنزل فقط بقدر ما يطلع فوق الخط فعلاً (زر السلة المرفوع + حلقته)، لا كل المساحة الشفافة — حتى لا تبقى فجوة فوق الزر
          const line = nbar.getBoundingClientRect().top + nl;
          let top = line;
          nbar.querySelectorAll('a, a > *').forEach(e => { const r = e.getBoundingClientRect(); if (r.height) top = Math.min(top, r.top); });
          lift = Math.min(nl, Math.max(0, line - top) + 8);
        }
      }
    }
    bar.style.setProperty('--ppm-by', y + 'px');
    bar.style.setProperty('--ppm-lift', lift + 'px');
    bar.classList.toggle('ppm-nb', y > 0);
    const on = getComputedStyle(bar).display !== 'none';
    document.body.classList.toggle('ppm-bar-on', on);
    document.body.style.setProperty('--ppm-bh', on ? bar.offsetHeight + 'px' : '0px');
  };
  place();
  addEventListener('resize', place, { passive: true });
  addEventListener('load', place);
  document.addEventListener('store:status', () => requestAnimationFrame(place));   // «الطلبات متوقفة» يخفي الزر (body.purchase-off)
  if (window.ResizeObserver) { const ro = new ResizeObserver(place); ro.observe(bar); if (nbar) ro.observe(nbar); }
})();
