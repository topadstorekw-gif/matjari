try { if (localStorage.getItem('mj-nolow') === '1') document.documentElement.classList.add('no-low-stock'); window.LOW_MAX = +localStorage.getItem('mj-lowmax') || 5; } catch (e) { /* */ }
// فتح وإغلاق القائمة الجانبية
const body = document.body;
// روابط بدون صفحة (href="#") مثل «الأقسام» و«السلة»: لا تنتقل لأي صفحة.
// مهم في صفحات المنتج والقسم والعلامة (فيها <base href="/">) حتى لا ترجع للرئيسية
// وروابط القسم داخل الصفحة (href="#addresses" في حسابي) تبقى في نفس الصفحة وتغيّر الجزء بعد # فقط
document.addEventListener('click', e => {
  const a = e.target.closest('a[href^="#"]');
  if (!a) return;
  e.preventDefault();
  const h = a.getAttribute('href');
  if (h.length > 1 && location.hash !== h) location.hash = h;
}, true);
document.querySelectorAll('[data-open-drawer]').forEach(btn =>
  btn.addEventListener('click', e => { e.preventDefault(); body.classList.add('drawer-open'); })
);
document.querySelectorAll('[data-close-drawer]').forEach(el =>
  el.addEventListener('click', () => body.classList.remove('drawer-open'))
);
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') body.classList.remove('drawer-open');
});
// النوافذ (الأقسام، السلة، الدخول): الضغطة الثانية من ضغطة إغلاق مزدوجة كانت تروح للي وراها (تفتح السلة أو صفحة منتج)،
// ومن ضغطة فتح مزدوجة تقع على التعتيم قبل ما توصل النافذة فتغلقها.
// نتجاهل أي ضغطة في نفس المكان خلال 0.3 ثانية من الفتح أو الإغلاق. بدون طبقة شفافة: تخرّب ألوان سفاري فوق الهيدر وتحت الشريط السفلي (style.css)
(function () {
  const open = () => body.classList.contains('drawer-open') || !!document.querySelector('.cart-drawer.open, .auth-overlay.open');
  let last = null; // آخر ضغطة وهل كانت نافذة مفتوحة. إذا تغيّر الحال بعدها فهي اللي فتحتها أو أغلقتها (بدون مؤقت: الجوال البطيء يسبقه بالضغطة الثانية)
  const guard = e => {
    if (!e.detail) return; // من لوحة المفاتيح أو من الكود
    const now = open();
    if (last && now !== last.open && e.timeStamp - last.at < 300 && Math.hypot(e.clientX - last.x, e.clientY - last.y) < 40) {
      e.preventDefault();
      e.stopImmediatePropagation();
    } else if (e.type === 'click') last = { open: now, at: e.timeStamp, x: e.clientX, y: e.clientY };
  };
  addEventListener('mousedown', guard, true); // تنشيط خانة الكتابة (والكيبورد معها) يصير هنا قبل click
  addEventListener('click', guard, true);
})();

// ===== نافذة الأقسام من قاعدة البيانات (رئيسية ← فرعية ← ...) =====
(function () {
  const grid = document.querySelector('.drawer .cat-grid');
  const title = document.getElementById('catsTitle');
  if (!grid || !title || typeof Api === 'undefined') return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const rootTitle = title.textContent;
  const head = title.parentElement;
  const back = document.createElement('button');
  back.type = 'button';
  back.className = 'drawer-back';
  back.hidden = true;
  back.setAttribute('aria-label', 'رجوع');
  back.innerHTML = '<svg viewBox="0 0 24 24"><path d="m9 6 6 6-6 6"/></svg>';
  head.insertBefore(back, title);
  const allLink = document.createElement('a');
  allLink.className = 'cat-all';
  allLink.hidden = true;
  grid.before(allLink);

  let roots = [], stack = [];
  const urlOf = c => `/c/${encodeURIComponent(c.slug)}`;   // صفحة القسم
  function card(c) {
    const img = c.image ? `<img src="${esc(c.image_thumb || c.image)}" alt="${esc(c.alt || c.name)}"${c.title ? ` title="${esc(c.title)}"` : ''} loading="lazy">` : `<b class="cat-ph">${esc(c.name.trim().charAt(0))}</b>`;
    const n = c.children.length;
    const inner = `<span class="cat-img">${img}</span><span class="cat-name">${esc(c.name)}${n ? `<small>${n === 1 ? 'قسم واحد' : n === 2 ? 'قسمان' : `${n} أقسام`}</small>` : ''}</span>`;
    return n
      ? `<button type="button" class="cat-card has-sub" data-cat="${c.id}" aria-label="${esc(c.name)}: عرض الأقسام الفرعية">${inner}</button>`
      : `<a href="${urlOf(c)}" class="cat-card">${inner}</a>`;
  }
  function render(dir) {
    const cur = stack[stack.length - 1];
    const list = cur ? cur.children : roots;
    title.textContent = cur ? cur.name : rootTitle;
    back.hidden = !cur;
    allLink.hidden = !cur;
    if (cur) {
      allLink.href = urlOf(cur);
      allLink.innerHTML = `عرض كل «${esc(cur.name)}»<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg>`;
    }
    grid.innerHTML = list.map(card).join('');
    if (dir) {
      grid.classList.remove('slide-in', 'slide-back');
      void grid.offsetWidth;
      grid.classList.add(dir > 0 ? 'slide-in' : 'slide-back');
    }
    grid.closest('.drawer-body').scrollTop = 0;
  }
  grid.addEventListener('click', e => {
    const b = e.target.closest('[data-cat]');
    if (!b) return;
    const list = stack.length ? stack[stack.length - 1].children : roots;
    stack.push(list.find(c => String(c.id) === b.dataset.cat));
    render(1);
    back.focus();
  });
  back.addEventListener('click', () => { stack.pop(); render(-1); });
  // عند فتح النافذة من جديد نبدأ من الأقسام الرئيسية
  document.querySelectorAll('[data-open-drawer]').forEach(btn => btn.addEventListener('click', () => {
    if (stack.length) { stack = []; render(); }
  }));
  Api.get('categories').then(r => {
    roots = r.categories || [];
    window.StoreCategories = roots;
    document.dispatchEvent(new CustomEvent('categories:ready', { detail: roots }));
    if (!roots.length) { grid.innerHTML = '<p class="cat-none">لا توجد أقسام بعد.</p>'; return; }
    // صور الأقسام تُرسم أول ما تنفتح القائمة فقط: لو كانت في الصفحة من البداية، جوجل يأخذ صورة قسم
    // (مثل «الوصلات والادبترات») كصورة لصفحة المنتج في نتائج البحث بدل صورة المنتج نفسه
    if (body.classList.contains('drawer-open')) { render(); return; }
    const mo = new MutationObserver(() => { if (body.classList.contains('drawer-open')) { mo.disconnect(); render(); } });
    mo.observe(body, { attributes: true, attributeFilter: ['class'] });
  }).catch(() => { grid.innerHTML = '<p class="cat-none">تعذّر تحميل الأقسام. حدّث الصفحة.</p>'; });
})();

// أكورديون الفوتر على الجوال
document.querySelectorAll('.footer-col h3').forEach(h =>
  h.addEventListener('click', () => {
    if (window.innerWidth <= 768) h.parentElement.classList.toggle('open');
  })
);

// السنة الحالية
document.getElementById('year') && (document.getElementById('year').textContent = new Date().getFullYear());

// ===== اسم المتجر وشعاره في الهيدر + الفوتر كامل من لوحة التحكم (الصفحات والفوتر) =====
(function () {
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const $ = id => document.getElementById(id);
  const ICONS = {
    instagram: '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r=".8"/>',
    snapchat: '<path d="M12 3c3 0 5 2.2 5 5.2v2.3l1.8.6c.5.2.5.8 0 1-1 .5-1.9.7-2.3 1.1.4 1.4 1.6 2.6 3.2 3.1.4.1.4.6 0 .8-.8.4-1.8.4-2.4.6-.3.5-.2 1.3-.8 1.4-.8.1-1.6-.4-2.7-.1-1 .3-1.6 1.2-2.8 1.2s-1.8-.9-2.8-1.2c-1.1-.3-1.9.2-2.7.1-.6-.1-.5-.9-.8-1.4-.6-.2-1.6-.2-2.4-.6-.4-.2-.4-.7 0-.8 1.6-.5 2.8-1.7 3.2-3.1-.4-.4-1.3-.6-2.3-1.1-.5-.2-.5-.8 0-1l1.8-.6V8.2C7 5.2 9 3 12 3Z"/>',
    tiktok: '<path d="M14 3v11a3.5 3.5 0 1 1-3.5-3.5M14 3c.5 2.5 2.5 4 5 4"/>',
    x: '<path d="M4 4l16 16M20 4 4 20"/>',
    youtube: '<rect x="2.5" y="5.5" width="19" height="13" rx="4"/><path d="m10 9 5 3-5 3z"/>',
    facebook: '<path d="M15 3h-2.5A3.5 3.5 0 0 0 9 6.5V9H6.5v3.5H9V21h3.5v-8.5H15l.5-3.5h-3V7a1 1 0 0 1 1-1H15z"/>',
    whatsapp: '<path d="M4 20l1.3-4A8 8 0 1 1 8 18.7z"/><path d="M9 9.5c.3 1.8 1.7 3.6 3.6 4.4l1.2-1 1.7.8c-.2.9-.9 1.6-1.9 1.6-2.9-.4-5.3-2.8-5.7-5.7 0-1 .7-1.7 1.6-1.9l.8 1.7z"/>'
  };
  const PAY = {
    cod: '<span class="pb pb-cod" title="الدفع عند الاستلام"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 10v4M18 10v4"/></svg>الدفع عند الاستلام</span>',
    knet: '<span class="pb pb-knet" title="KNET"><b>K</b>NET</span>',
    card: '<span class="pb pb-visa" title="VISA">VISA</span>'
  };

  function header(st) {
    document.querySelectorAll('header .logo').forEach(a => {
      const t = a.querySelector('.logo-text');
      if (t) t.textContent = st.name;
      let img = a.querySelector('.logo-img');
      if (st.logo) {
        if (!img) { img = document.createElement('img'); img.className = 'logo-img'; img.alt = ''; a.insertBefore(img, t); }
        img.src = st.logo; a.classList.add('has-logo');
      } else if (img) { img.remove(); a.classList.remove('has-logo'); }
      a.setAttribute('aria-label', `${st.name} — الصفحة الرئيسية`);
    });
    if (document.title.includes('متجري')) document.title = document.title.replace('متجري', st.name);
    try { localStorage.setItem('mj-store', JSON.stringify({ name: st.name, logo: st.logo })); } catch (e) { /* */ }
  }

  // «حمّل تطبيق المتجر» (footer.apps من /api/site): أزرار App Store / Google Play — الزر بدون رابط لا يظهر
  const FT_APP = {
    ios: ['حمّله من', 'App Store', '<svg viewBox="0 0 24 24" class="ft-app-ap" aria-hidden="true"><path d="M16.37 1.43c0 1.14-.49 2.27-1.18 3.08-.74.9-1.99 1.57-2.99 1.57-.12 0-.23-.02-.3-.03-.01-.06-.04-.22-.04-.39 0-1.15.57-2.27 1.21-2.98.8-.94 2.14-1.64 3.25-1.68.03.13.05.28.05.43zm4.56 15.71c-.03.07-.46 1.58-1.52 3.12-.94 1.34-1.94 2.71-3.43 2.71-1.52 0-1.9-.88-3.63-.88-1.7 0-2.3.91-3.67.91-1.38 0-2.33-1.26-3.43-2.8C3.96 18.38 2.93 15.57 2.93 12.92c0-4.28 2.8-6.55 5.55-6.55 1.45 0 2.68.95 3.6.95.87 0 2.22-1.01 3.9-1.01.61 0 2.89.06 4.37 2.19-.13.09-2.38 1.37-2.38 4.19 0 3.26 2.85 4.42 2.96 4.45z"/></svg>'],
    android: ['متوفر على', 'Google Play', '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="#00d7fe" d="M3.6 2.4 13 12l-9.4 9.6c-.4-.2-.6-.7-.6-1.2V3.6c0-.5.2-1 .6-1.2z"/><path fill="#32a071" d="M3.6 2.4c.4-.2.9-.2 1.4.1L16.4 9 13 12z"/><path fill="#ea4335" d="M13 12l3.4 3L5 21.5c-.5.3-1 .3-1.4.1z"/><path fill="#fbbc04" d="M16.4 9l3.7 2.1c.7.4.7 1.4 0 1.8L16.4 15 13 12z"/></svg>'],
  };
  function ftApps(a) {
    if (!a || !(a.ios || a.android)) return '';
    const btn = k => a[k] ? `<a class="ft-app ft-app-${k}" href="${esc(a[k])}" target="_blank" rel="noopener" dir="ltr" aria-label="${esc(FT_APP[k][0] + ' ' + FT_APP[k][1])}">${FT_APP[k][2]}<span><small>${FT_APP[k][0]}</small><strong>${FT_APP[k][1]}</strong></span></a>` : '';
    return `<div class="ft-apps"><b class="ft-apps-t">${esc(a.title || 'حمّل تطبيق المتجر')}</b><div class="ft-apps-b">${btn('ios')}${btn('android')}</div></div>`;
  }

  function footer(d) {
    const f = d.footer, st = d.store;
    if (!$('siteFooter')) return;
    $('ftCols').innerHTML = f.columns.map(c => `
      <div class="footer-col">
        <h3>${c.icon ? `<span class="ft-h"><svg class="ft-ico" viewBox="0 0 24 24" aria-hidden="true">${c.icon}</svg>${esc(c.title)}</span>` : esc(c.title)} <span class="chev">▾</span></h3>
        <ul>${c.links.map(l => `<li><a href="${esc(l.url)}">${l.icon ? `<svg class="ft-ico" viewBox="0 0 24 24" aria-hidden="true">${l.icon}</svg><span>${esc(l.label)}</span>` : esc(l.label)}</a></li>`).join('')}</ul>
      </div>`).join('');
    $('ftCols').hidden = !f.columns.length;
    $('ftCols').style.setProperty('--cols', Math.max(1, f.columns.length));
    $('ftMid').innerHTML = `<a href="/" class="logo${st.logo ? ' has-logo' : ''}">${st.logo ? `<img class="logo-img" src="${esc(st.logo)}" alt="">` : ''}<span class="logo-text">${esc(st.name)}</span>${st.logo ? '' : '<span class="logo-dot"></span>'}</a>` +
      (f.about ? `<p class="ft-about">${esc(f.about)}</p>` : '') +
      ((st.phone || st.email) ? `<p class="ft-contact">${st.phone ? `<a href="tel:+${esc(st.phone.replace(/\D/g, '').replace(/^0+/, ''))}" dir="ltr">${esc(st.phone)}</a>` : ''}${st.phone && st.email ? ' · ' : ''}${st.email ? `<a href="mailto:${esc(st.email)}">${esc(st.email)}</a>` : ''}</p>` : '') + ftApps(f.apps);
    $('ftSocial').innerHTML = f.social.map(s => `<a href="${esc(s.url)}" target="_blank" rel="noopener" aria-label="${esc(s.label)}" title="${esc(s.label)}"><svg viewBox="0 0 24 24">${ICONS[s.type] || ''}</svg></a>`).join('');
    $('ftSocial').hidden = !f.social.length;
    $('ftLegal').innerHTML = f.legal.map(l => `<li><a href="${esc(l.url)}">${esc(l.label)}</a></li>`).join('');
    $('ftLegal').hidden = !f.legal.length;
    $('ftCopy').innerHTML = f.copyright ? esc(f.copyright) : `© ${new Date().getFullYear()} ${esc(st.name)}. جميع الحقوق محفوظة.`;
    $('ftPay').innerHTML = f.payments.map(p => PAY[p] || '').join('');
    $('ftPay').hidden = !f.payments.length;
    // الفوتر على الجوال: أكورديون، وفي شكل التبويبات (fs-black) عمود واحد مفتوح دائماً
    const cols = [...$('ftCols').querySelectorAll('.footer-col')];
    const tabs = $('siteFooter').classList.contains('fs-black');
    if (tabs && cols[0]) cols[0].classList.add('open');
    cols.forEach(c => c.querySelector('h3').addEventListener('click', () => {
      if (innerWidth > 768) return;
      if (tabs) cols.forEach(x => x.classList.toggle('open', x === c));
      else c.classList.toggle('open');
    }));
  }

  if (typeof Api === 'undefined') return;
  Api.get('site').then(d => { header(d.store); footer(d); window.StoreSite = d; document.dispatchEvent(new CustomEvent('site:ready', { detail: d })); }).catch(() => { document.documentElement.classList.add('site-fail'); });   // site-fail: يظهر الفوتر بدون محتواه (style.css)
})();

// البحث المنسدل
const searchToggle = document.getElementById('searchToggle');
const searchPanel = document.getElementById('searchPanel');
const searchInput = document.getElementById('searchInput');
function setSearch(open) {
  searchPanel.classList.toggle('open', open);
  searchToggle.setAttribute('aria-expanded', open);
  if (open) setTimeout(() => searchInput.focus(), 50);
}
searchToggle.addEventListener('click', e => {
  e.stopPropagation();
  setSearch(!searchPanel.classList.contains('open'));
});
// على الديسكتوب المربع ظاهر دائماً: نخفي النتائج فقط عند الضغط خارجه أو Escape، ونرجعها عند العودة للمربع
const desktopSearch = () => matchMedia('(min-width: 1025px)').matches;
const searchBox = document.getElementById('searchResults');
function hideResults() { if (desktopSearch() && searchBox) searchBox.hidden = true; }
document.addEventListener('click', e => {
  if (!searchPanel.contains(e.target)) { setSearch(false); hideResults(); }
});
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') { setSearch(false); hideResults(); if (desktopSearch()) searchInput.blur(); }
});
searchInput.addEventListener('focus', () => {
  if (desktopSearch() && searchBox && searchInput.value.trim() && searchBox.innerHTML.trim()) searchBox.hidden = false;
});

// أعلام الدول التي نخدمها
document.querySelectorAll('.ship-flags').forEach(el => {
  el.innerHTML = COUNTRIES.map(c => `<span class="cc-flag" title="${c.name}">${flagSVG(c.code)}</span>`).join('');
});

// ===== حقل الجوال مع قائمة رمز الدولة =====
// نافذة الدخول على الجوال: سفاري يسحب الصفحة ليوسّط أي خانة تتركّز، إلا مع preventScroll. نركّزها به، و showField يُظهرها
const pinched = () => !!window.visualViewport && document.documentElement.clientWidth / visualViewport.width >= 1.05;
const onTouch = () => !pinched() && matchMedia('(pointer: coarse)').matches;
const IOS = /iP(hone|ad|od)/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
const focusField = f => {
  if (!f) return;
  const box = f.type !== 'checkbox' && onTouch() && f.closest('.auth-overlay');
  f.focus({ preventScroll: !!box });
  if (box && box.classList.contains('kb')) authShow(f, 70, true); // فوراً: ينتقل مع التبويب بنفس اللحظة، ويظهر الخطأ حتى لو كانت هي النشطة أصلاً
};
let authKb = () => {}, authShow = () => {}; // يعبّيها جزء الكيبورد تحت: حساب المسافة، وإظهار عنصر داخل النافذة

function initPhoneField(wrap) {
  const input = wrap.querySelector('input');
  let current = COUNTRIES.find(c => c.code === wrap.dataset.default) || COUNTRIES[0];

  const cc = document.createElement('div');
  cc.className = 'cc';
  cc.innerHTML = `
    <button type="button" class="cc-btn" aria-haspopup="listbox" aria-expanded="false" aria-label="رمز الدولة">
      <span class="cc-flag"></span><span class="cc-dial"></span>
      <svg class="cc-chev" viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></svg>
    </button>
    <ul class="cc-list" role="listbox" aria-label="اختر الدولة">
      ${COUNTRIES.map(c => `<li role="option" tabindex="-1" data-code="${c.code}">
        <span class="cc-flag">${flagSVG(c.code)}</span><span class="cc-name">${c.name}</span><span class="cc-num">+${c.dial}</span>
      </li>`).join('')}
    </ul>`;
  wrap.prepend(cc);
  const btn = cc.querySelector('.cc-btn');
  const list = cc.querySelector('.cc-list');

  function setCountry(c) {
    current = c;
    btn.querySelector('.cc-flag').innerHTML = flagSVG(c.code);
    btn.querySelector('.cc-dial').textContent = '+' + c.dial;
    btn.setAttribute('aria-label', `رمز الدولة: ${c.name} +${c.dial}`);
    input.placeholder = c.ph;
    // بدون حد صغير: المتصفح كان يقص الرقم الملصوق/المقترح قبل تنظيفه
    input.maxLength = 20;
    input.value = input.value.slice(0, c.len);
    wrap.dataset.country = c.code;
    list.querySelectorAll('li').forEach(li => li.setAttribute('aria-selected', li.dataset.code === c.code));
  }
  function toggle(open) {
    wrap.classList.toggle('cc-open', open);
    btn.setAttribute('aria-expanded', open);
    if (open) (list.querySelector('[aria-selected="true"]') || list.querySelector('li:not([hidden])')).focus();
  }

  btn.addEventListener('click', e => { e.stopPropagation(); toggle(!wrap.classList.contains('cc-open')); });
  list.addEventListener('click', e => {
    const li = e.target.closest('li');
    if (!li) return;
    setCountry(COUNTRIES.find(c => c.code === li.dataset.code));
    toggle(false);
    wrap.closest('.field')?.classList.remove('invalid');
    focusField(input);
  });
  list.addEventListener('keydown', e => {
    const items = [...list.children].filter(li => !li.hidden);
    const i = items.indexOf(document.activeElement);
    if (e.key === 'ArrowDown') { e.preventDefault(); items[(i + 1) % items.length].focus(); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); items[(i - 1 + items.length) % items.length].focus(); }
    else if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); document.activeElement.click(); }
    else if (e.key === 'Escape') { e.stopPropagation(); toggle(false); btn.focus(); }
  });
  document.addEventListener('click', e => { if (!cc.contains(e.target)) toggle(false); });

  // أرقام فقط، وحذف الصفر/رمز الدولة في البداية (مثل 05xxxxxxxx أو +965xxxxxxxx).
  // لا نقص الرقم بصمت: كان «5» مكتوب + رقم مقترح من لوحة المفاتيح = 9 أرقام فيُقص آخر رقم ويُحفظ رقم شخص آخر.
  let prev = input.value;
  input.addEventListener('input', () => {
    const len = current.len, dial = String(current.dial);
    let d = input.value.replace(/\D/g, '').replace(/^00/, '');
    if (d.length > len && d.startsWith(dial)) d = d.slice(dial.length);
    d = d.replace(/^0+/, '');
    if (d.length > len) {
      // لصق أو اقتراح (أكثر من رقم دفعة واحدة): الرقم الكامل في آخره؛ كتابة رقم زائد واحد: تُتجاهل
      d = d.length - prev.length > 1 ? d.slice(-len) : prev;
    }
    input.value = prev = d;
  });

  wrap.isValid = () => current.pattern.test(input.value);
  wrap.country = () => current;
  wrap.fullNumber = () => '+' + current.dial + input.value;
  wrap.setCountry = code => { const c = COUNTRIES.find(x => x.code === code); if (c) setCountry(c); };
  // إظهار دول محددة فقط (مثل دول الشحن المفعّلة في لوحة التحكم)
  wrap.limitTo = codes => {
    if (!Array.isArray(codes) || !codes.length) return;
    list.querySelectorAll('li').forEach(li => { li.hidden = !codes.includes(li.dataset.code); });
    if (!codes.includes(current.code)) setCountry(COUNTRIES.find(c => codes.includes(c.code)) || current);
    cc.classList.toggle('cc-single', codes.filter(c => COUNTRIES.some(x => x.code === c)).length === 1);
  };
  setCountry(current);
}
document.querySelectorAll('.phone-field').forEach(initPhoneField);

// ===== التبويبات (دخول / حساب جديد) =====
let focusLater = 0;
const TAB_TEXT = {
  login:    ['تسجيل الدخول', ''],
  register: ['فتح حساب', '']
};
function switchTab(box, tab, focus = true, wait = 0) { // wait: النافذة توها تنفتح، التركيز (والكيبورد معه) بعد ما توصل مكانها
  box.querySelectorAll('.auth-tab').forEach(t => {
    const on = t.dataset.tab === tab;
    t.classList.toggle('active', on);
    t.setAttribute('aria-selected', on);
  });
  box.querySelectorAll('.auth-form').forEach(f => f.classList.toggle('active', f.dataset.form === tab));
  box.querySelector('.auth-title').textContent = TAB_TEXT[tab][0];
  box.querySelector('.auth-sub').textContent = TAB_TEXT[tab][1];
  if (focus) {
    const first = box.querySelector(`.auth-form[data-form="${tab}"] .field:not([hidden]) input`), modal = box.closest('.auth-modal');
    if (modal) modal.scrollTop = 0;
    // الكيبورد مفتوح: ننتقل فوراً، التأخير ينزّله ويطلّعه. ولو النافذة توها تنفتح ما تقبل التركيز، نعيده بعد لحظة
    if (!wait && first?.closest('.auth-overlay.kb')) focusField(first);
    clearTimeout(focusLater);
    if (document.activeElement !== first) focusLater = setTimeout(() => { if (!wait || body.classList.contains('auth-open')) focusField(first); }, wait || 60);
  }
}
document.querySelectorAll('.auth-box').forEach(box => {
  box.querySelectorAll('.auth-tab').forEach(t => t.addEventListener('click', () => switchTab(box, t.dataset.tab)));
  box.querySelectorAll('[data-switch]').forEach(a =>
    a.addEventListener('click', e => { e.preventDefault(); switchTab(box, a.dataset.switch); })
  );
});

// الدخول بالبريد (الأساسي) أو برقم الجوال
document.querySelectorAll('.method-link').forEach(link => {
  link.addEventListener('click', () => {
    const form = link.closest('form');
    const to = link.dataset.methodTo;
    form.querySelectorAll('[data-method-field]').forEach(f => {
      f.hidden = f.dataset.methodField !== to;
      f.classList.remove('invalid');
    });
    form.querySelectorAll('.method-link').forEach(l => { l.hidden = l.dataset.methodTo === to; });
    focusField(form.querySelector(`[data-method-field="${to}"] input`));
  });
});

// ===== النافذة المنبثقة (في الصفحة الرئيسية) =====
const authOverlay = document.getElementById('authOverlay');
const pageBox = document.querySelector('.account-page .auth-box');
let lastFocus = null;

function openAuth(tab = 'login') {
  body.classList.remove('drawer-open');
  setSearch(false);
  if (authOverlay) {
    lastFocus = document.activeElement;
    authOverlay.classList.add('open');
    authOverlay.setAttribute('aria-hidden', 'false');
    body.classList.add('auth-open');
    authKb(true);
    switchTab(authOverlay.querySelector('.auth-box'), tab, true, matchMedia('(prefers-reduced-motion: reduce) and (pointer: coarse)').matches ? 60 : 270); // الحركة 250 في style.css
  } else if (pageBox) {
    switchTab(pageBox, tab);
    history.replaceState(null, '', '#' + tab);
    pageBox.scrollIntoView({ behavior: 'smooth', block: 'start' });
  } else {
    location.href = '/account#' + tab;
  }
}
function closeAuth() {
  if (!authOverlay) return;
  authOverlay.classList.remove('open');
  authOverlay.setAttribute('aria-hidden', 'true');
  body.classList.remove('auth-open');
  document.querySelectorAll('.phone-field.cc-open').forEach(w => w.classList.remove('cc-open'));
  if (authOverlay.contains(document.activeElement)) document.activeElement.blur(); // ينزل الكيبورد معها
  authKb();
  if (lastFocus) lastFocus.focus();
}
document.querySelectorAll('[data-open-auth]').forEach(el =>
  // بعد تسجيل الدخول يصبح الرابط عادياً إلى صفحة الحساب
  el.addEventListener('click', e => { if (!el.hasAttribute('data-open-auth')) return; e.preventDefault(); openAuth(el.dataset.openAuth); })
);
document.querySelectorAll('[data-close-auth]').forEach(el => el.addEventListener('click', closeAuth));
if (authOverlay) {
  authOverlay.addEventListener('click', e => {
    if (e.target !== authOverlay) return;
    // الأبيض تحت الورقة شكله منها، فما يغلقها
    if (authOverlay.matches('.au-sheet, .au-full') && e.clientY >= authOverlay.querySelector('.auth-modal').getBoundingClientRect().bottom) return;
    closeAuth();
  });
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && authOverlay.classList.contains('open')) closeAuth();
  });
}

// الكيبورد في الجوال (سفاري خصوصاً) يغطي الصفحة ولا يصغّرها. النافذة ثابتة من فوق (style.css) ولا تلحقه أبداً:
// نزيد مسافة آخر المحتوى بقدر ما يغطي منها، ونمرّر المحتوى فقط إذا كانت الخانة وراه. ما نحرّك النافذة نفسها مع الكيبورد
if (authOverlay && window.visualViewport) {
  const vv = window.visualViewport;
  const modal = authOverlay.querySelector('.auth-modal');
  const isOpen = () => authOverlay.classList.contains('open'), hasKb = () => authOverlay.classList.contains('kb');
  const isField = f => !!f && f.matches?.('input:not([type=checkbox])') && modal.contains(f);
  const calm = () => !modal.animate || matchMedia('(prefers-reduced-motion: reduce)').matches;
  let low = Infinity; // أقل ارتفاع ظاهر وصلنا له: نرجع للخانة فقط لما يصغر أكثر، حتى لا نسحب المحتوى من إصبع العميل
  let pad = 0, wide = 0, topAt = 0, bye = 0;
  let drop = []; // حركة نزول المحتوى بعد الكيبورد
  // المسافة: إذا النافذة تنتهي فوق الكيبورد (تابلت) ما نطوّلها. وإذا جزء منها وراه تأخذ كامل طولها، والمغطى منه يصير مسافة يتمرر فيها المحتوى
  const fit = grow => {
    const max = parseFloat(getComputedStyle(modal).maxHeight), seen = vv.offsetTop + vv.height - modal.offsetTop;
    const full = max || modal.offsetHeight, own = max ? Math.min(max, modal.scrollHeight + modal.offsetHeight - modal.clientHeight - pad) : full;
    const need = own > seen + 1 ? Math.max(0, Math.round(full - seen)) : 0;
    if (grow ? need > pad : need !== pad) authOverlay.style.setProperty('--kb', (pad = need) + 'px');
  };
  // يمرّر محتوى النافذة لين يظهر العنصر فوق الكيبورد. below 70: شريط «تعبئة جهة الاتصال»، وأقل إذا المكان ضيق (الجوال بالعرض)
  authShow = (el, below = 12, now = false) => {
    if (hasKb()) fit(true);
    // النافذة وسط انزلاق الفتح، أو محتواها وسط النزول بعد الكيبورد: نحسب المكان النهائي
    const kid = [...modal.children].find(c => c.contains(el)), slide = kid ? new DOMMatrix(getComputedStyle(kid).transform).m42 : 0;
    const move = modal.getBoundingClientRect().top - modal.offsetTop + slide;
    const r = el.getBoundingClientRect(), top = r.top - move, bottom = r.bottom - move;
    const from = Math.max(modal.offsetTop, vv.offsetTop), end = Math.min(modal.offsetTop + modal.offsetHeight, vv.offsetTop + vv.height);
    const gap = Math.max(0, Math.min(below, (end - from - r.height) / 2)), up = Math.min(40, gap);
    const by = bottom + gap > end ? bottom + gap - end : top - up < from ? top - up - from : 0;
    if (Math.abs(by) >= 1) modal.scrollTo({ top: modal.scrollTop + by, behavior: now || calm() ? 'instant' : 'smooth' });
  };
  // أندرويد فوراً: كروم يسحب الصفحة بعد لحظة إذا الخانة ما زالت وراء الكيبورد
  const showField = () => { low = vv.height; if (isField(document.activeElement)) authShow(document.activeElement, 70, !IOS); };
  // لو سفاري سحب الصفحة رغم كل شي: ترجع النافذة لأعلى الجزء الظاهر
  const setTop = (to, glide) => {
    const by = topAt - to;
    if (!by) return;
    topAt = to;
    authOverlay.style.setProperty('--kb-top', to + 'px');
    if (glide && Math.abs(by) > 2 && !calm()) modal.animate([{ transform: `translateY(${by}px)` }, { transform: 'none' }], { duration: 180, easing: 'ease-out' });
  };
  const clear = () => { authOverlay.classList.remove('kb'); low = Infinity; pad = 0; setTop(0); };
  authKb = opening => {
    clearTimeout(bye);
    if (!isOpen()) { bye = setTimeout(clear, 320); return; } // تنغلق: نرجّع كل شي بعد ما تختفي، فلا يقفز محتواها قدام العميل
    if (opening === true) clear();
    if (!onTouch() || vv.height < 60) return;
    if (authOverlay.clientHeight - vv.height >= 120) { // 120: أكبر من شريط المتصفح
      drop.forEach(a => a.cancel());
      drop = [];
      if (wide !== authOverlay.clientWidth) { wide = authOverlay.clientWidth; low = Infinity; } // لف الجوال
      if (opening === true) setTop(Math.max(0, Math.round(vv.offsetTop))); // انفتحت والكيبورد طالع من خانة في الصفحة
      if (!hasKb()) { pad = 0; authOverlay.style.setProperty('--kb', '0px'); authOverlay.classList.add('kb'); }
      fit(low !== Infinity); // شريط الاقتراحات يطلع ويختفي: نبقى على الأكبر
      if (vv.height < low - 20) showField();
      return;
    }
    if (!hasKb()) return;
    // نزل الكيبورد: نشيل المسافة، ولو كان المحتوى مرفوعاً ينزل بهدوء والنافذة مكانها
    const at = modal.scrollTop;
    clear();
    const by = at - modal.scrollTop;
    if (by < 2 || calm()) return;
    const kf = [{ transform: `translateY(${-by}px)` }, { transform: 'none' }], opt = { duration: 220, easing: 'ease-out' };
    drop = [...modal.children].map(el => el.animate(kf, opt));
    drop.push(modal.animate(kf, { ...opt, pseudoElement: '::before' }));
  };
  vv.addEventListener('resize', authKb);
  let settle = 0;
  vv.addEventListener('scroll', () => { // بعد ما يستقر سفاري، لا مع كل حركة
    clearTimeout(settle);
    settle = setTimeout(() => {
      const to = Math.max(0, Math.round(vv.offsetTop));
      if (to === topAt || !isOpen() || !onTouch() || !hasKb()) return;
      setTop(to, true);
      showField();
    }, 80);
  });
  // تغيّر طول المحتوى والكيبورد مفتوح (تبويب، لوحة، رسالة خطأ)
  if (window.ResizeObserver) new ResizeObserver(() => { if (isOpen() && hasKb() && onTouch()) fit(); }).observe(authOverlay.querySelector('.auth-box'));
  modal.addEventListener('focusin', () => requestAnimationFrame(() => {
    if (!onTouch()) return;
    if (hasKb()) showField();
    else if (isField(document.activeElement)) authShow(document.activeElement, 0); // بدون كيبورد: فقط إذا كانت خارج النافذة
  }));
  modal.addEventListener('mousedown', e => {
    if (!onTouch()) return;
    if (isField(e.target)) {
      e.target.focus({ preventScroll: true });
      // سفاري يعيد تركيزها بعدنا بدون preventScroll فيسحب الصفحة، فنوقف إعادته.
      // ثمنه: أول ضغطة على خانة فيها نص والكيبورد نازل تحط المؤشر آخر النص، والضغطة الثانية تحركه
      if (IOS) e.preventDefault();
    } else if (isField(document.activeElement) && e.target.closest('button, a, label, input') && !e.target.closest('.cc-btn, .cc-list')) {
      e.preventDefault(); // زر أو تبويب: ما ينزّل الكيبورد ثم يطلّعه. وضغط مكان فاضي ينزّله مثل العادة
    }
  });
  // أسهم الكيبورد (التالي / السابق)
  modal.addEventListener('focusout', e => { if (onTouch() && isField(e.relatedTarget)) e.relatedTarget.focus({ preventScroll: true }); });
  // ضغط عنوان الخانة يركّزها بسحب الصفحة أيضاً
  modal.addEventListener('click', e => {
    const f = onTouch() && e.target.closest('label[for]')?.control;
    if (isField(f)) { e.preventDefault(); focusField(f); }
  });
  // راح لتطبيق ثاني (واتساب مثلاً) ورجع: سفاري يعيد تركيز الخانة بنفسه ويسحب الصفحة، فننزّل الكيبورد قبل ما يطلع
  if (IOS) document.addEventListener('visibilitychange', () => { if (document.hidden && isField(document.activeElement)) document.activeElement.blur(); });
  // السحب خارج النافذة، أو وهي كلها ظاهرة، كان يحرّك الصفحة وراها وهي معها
  let sx = 0, sy = 0;
  authOverlay.addEventListener('touchstart', e => { sx = e.touches[0].clientX; sy = e.touches[0].clientY; }, { passive: true });
  authOverlay.addEventListener('touchmove', e => {
    if (e.touches.length > 1 || !e.cancelable || pinched()) return;
    if (isField(e.target) && Math.abs(e.touches[0].clientX - sx) > Math.abs(e.touches[0].clientY - sy)) return; // سحب بالعرض داخل الخانة: نص طويل أو تحديد
    if (!modal.contains(e.target) || modal.scrollHeight <= modal.clientHeight) e.preventDefault();
  }, { passive: false });
}

// صفحة الحساب: account.html#register تفتح تبويب إنشاء حساب
if (pageBox) {
  const fromHash = () => switchTab(pageBox, location.hash === '#register' ? 'register' : 'login', false);
  fromHash();
  window.addEventListener('hashchange', fromHash);
}

// إظهار / إخفاء كلمة المرور
const EYE_OFF = '<svg viewBox="0 0 24 24"><path d="M3 3l18 18M10.6 5.1A9.8 9.8 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4.1M6.6 6.6A17 17 0 0 0 2 12s3.6 7 10 7a9.6 9.6 0 0 0 5.4-1.6"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>';
document.querySelectorAll('.toggle-pass').forEach(btn => {
  const eye = btn.innerHTML;
  btn.addEventListener('click', () => {
    const input = btn.previousElementSibling;
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.innerHTML = show ? EYE_OFF : eye;
    btn.classList.toggle('on', show);
    btn.setAttribute('aria-label', show ? 'إخفاء كلمة المرور' : 'إظهار كلمة المرور');
  });
});

// قوة كلمة المرور
document.querySelectorAll('#regPass').forEach(input => {
  const meter = input.closest('.field').querySelector('.strength');
  const label = meter.querySelector('.strength-label');
  input.addEventListener('input', () => {
    const v = input.value;
    let level = 0;
    if (v.length >= 8) level = 1;
    if (v.length >= 8 && /\d/.test(v) && /[a-zA-Z؀-ۿ]/.test(v)) level = 2;
    if (v.length >= 10 && /\d/.test(v) && /[^a-zA-Z0-9؀-ۿ]/.test(v)) level = 3;
    meter.dataset.level = level;
    label.textContent = v ? ['قصيرة جداً', 'ضعيفة', 'متوسطة', 'قوية'][level] : '8 أحرف على الأقل، وفيها حرف ورقم';
  });
});

// ===== التحقق من الحقول =====
function validateField(field) {
  if (field.hidden) return true;
  const input = field.querySelector('input');
  const err = field.querySelector('.err');
  const v = input.value.trim();
  const phone = field.querySelector('.phone-field');
  let ok;
  if (phone) {
    ok = phone.isValid();
    const c = phone.country();
    err.textContent = v
      ? `رقم الجوال في ${c.name} يتكون من ${c.len} أرقام ويبدأ بـ ${c.starts}`
      : 'أدخل رقم الجوال';
  } else if (input.type === 'email') {
    ok = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v);
  } else if (input.dataset.match) {
    ok = v !== '' && v === document.getElementById(input.dataset.match).value.trim();
  } else {
    ok = v !== '' && (!input.minLength || input.minLength < 0 || v.length >= input.minLength);
  }
  field.classList.toggle('invalid', !ok);
  return ok;
}
function validateForm(form) {
  let firstBad = null;
  form.querySelectorAll('.field').forEach(f => {
    if (!validateField(f) && !firstBad) firstBad = f.querySelector('input');
  });
  const terms = form.querySelector('#terms');
  if (terms) {
    form.querySelector('.terms-err').classList.toggle('show', !terms.checked);
    if (!terms.checked && !firstBad) firstBad = terms;
  }
  focusField(firstBad);
  return !firstBad;
}

document.querySelectorAll('.auth-form').forEach(form => {
  form.addEventListener('input', e => {
    const field = e.target.closest('.field');
    if (field) field.classList.remove('invalid');
    if (e.target.id === 'terms') form.querySelector('.terms-err').classList.remove('show');
  });
  form.addEventListener('submit', e => {
    e.preventDefault();
    const msg = form.querySelector('.form-msg');
    msg.classList.remove('show', 'ok', 'bad');
    if (!validateForm(form)) return;
    if (typeof Api === 'undefined') return;
    CustomerAuth.submit(form);
  });
});

// ===== حسابات العملاء: الدخول، إنشاء حساب، التفعيل، استعادة كلمة المرور =====
const CustomerAuth = (function () {
  const escT = t => String(t ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const say = (form, text, type) => { const m = form.querySelector('.form-msg'); m.innerHTML = text; m.className = 'form-msg show ' + (type || 'bad'); if (m.closest('.auth-overlay.kb')) authShow(m, 12, true); };
  const busy = (form, on, label) => {
    const b = form.querySelector('[type=submit]');
    if (on) { b.dataset.label = b.textContent; b.disabled = true; b.innerHTML = `<span class="pc-spin" aria-hidden="true"></span>${label}`; }
    else { b.disabled = false; b.textContent = b.dataset.label || b.textContent; }
  };
  // أخطاء الخادم تحت الحقل نفسه
  const FIELD = { full_name: 'regName', email: 'regEmail', phone: 'regPhone', password: 'regPass', terms: 'terms' };
  function fieldErrors(form, fields) {
    Object.entries(fields || {}).forEach(([k, m]) => {
      const el = form.querySelector('#' + (FIELD[k] || '')) ;
      if (k === 'terms') { const t = form.querySelector('.terms-err'); if (t) { t.textContent = m[0]; t.classList.add('show'); } return; }
      const f = el?.closest('.field');
      if (f) { f.classList.add('invalid'); const e = f.querySelector('.err'); if (e) e.textContent = m[0]; }
    });
  }
  // لوحة داخل صندوق الدخول (تحقق من بريدك / نسيت كلمة المرور / كلمة مرور جديدة)
  function panel(box, html) {
    let p = box.querySelector('.auth-panel');
    if (!p) { p = document.createElement('div'); p.className = 'auth-panel'; box.appendChild(p); }
    box.classList.add('panel-on');
    p.innerHTML = html;
    focusField(p.querySelector('input, button'));
    return p;
  }
  function closePanel(box) { box.classList.remove('panel-on'); box.querySelector('.auth-panel')?.remove(); }

  function verifyPanel(box, email, sent = true) {
    const p = panel(box, `<div class="ap-ico"><svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3.5 6.5 8.5 6 8.5-6"/></svg></div>
      <h3>${sent ? 'تحقق من بريدك الإلكتروني' : 'فعّل حسابك'}</h3>
      <p>${sent ? 'أرسلنا رابط التفعيل إلى' : 'حسابك غير مفعّل بعد. أرسلنا رابط التفعيل سابقاً إلى'}<br><b dir="ltr">${escT(email)}</b></p>
      <p class="ap-hint">افتح الرسالة واضغط «تفعيل حسابي». إذا لم تجدها، تحقق من الرسائل غير المرغوبة (Spam).</p>
      <button type="button" class="btn-primary ap-resend">إعادة إرسال رابط التفعيل</button>
      <p class="form-msg" role="status"></p>
      <button type="button" class="link-btn ap-back">الرجوع لتسجيل الدخول</button>`);
    const btn = p.querySelector('.ap-resend');
    let left = sent ? 60 : 0, timer;
    const tick = () => {
      if (left > 0) { btn.disabled = true; btn.textContent = `إعادة الإرسال بعد ${left} ثانية`; left--; timer = setTimeout(tick, 1000); }
      else { btn.disabled = false; btn.textContent = 'إعادة إرسال رابط التفعيل'; }
    };
    tick();
    btn.addEventListener('click', async () => {
      btn.disabled = true;
      try { const r = await Api.post('account/resend', { email }); say(p, '✓ ' + escT(r.message), 'ok'); left = 60; tick(); }
      catch (err) { say(p, escT(err.message)); btn.disabled = false; }
    });
    p.querySelector('.ap-back').addEventListener('click', () => { clearTimeout(timer); closePanel(box); switchTab(box, 'login'); });
  }

  function forgotPanel(box, via) {
    const wa = !!window.StoreSettings?.reset_whatsapp;
    via = wa && via === 'wa' ? 'wa' : 'email';
    const p = panel(box, `<div class="ap-ico"><svg viewBox="0 0 24 24"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg></div>
      <h3>نسيت كلمة المرور؟</h3>
      ${wa ? `<div class="ap-via" role="tablist" aria-label="طريقة الاستعادة">
        <button type="button" role="tab" data-via="email" aria-selected="${via === 'email'}">البريد الإلكتروني</button>
        <button type="button" role="tab" data-via="wa" aria-selected="${via === 'wa'}">واتساب</button>
      </div>` : ''}
      ${via === 'email' ? `<p>اكتب بريدك الإلكتروني، وسنرسل لك رابطاً لاختيار كلمة مرور جديدة.</p>
      <form class="ap-form" novalidate>
        <div class="field"><label for="fgEmail">البريد الإلكتروني</label><input type="email" id="fgEmail" autocomplete="email" placeholder="name@example.com" required><small class="err">أدخل بريداً إلكترونياً صحيحاً</small></div>
        <button type="submit" class="btn-primary">إرسال الرابط</button>
        <p class="form-msg" role="status"></p>
      </form>` : `<p>اكتب رقم جوالك المسجّل في حسابك، وسنرسل لك رمزاً من 6 أرقام على واتساب.</p>
      <form class="ap-form" novalidate>
        <div class="field"><label for="fgPhone">رقم الجوال</label>
          <div class="phone-field" data-default="${escT(document.querySelector('#loginPhone')?.closest('.phone-field')?.dataset.country || 'KW')}"><input type="tel" id="fgPhone" inputmode="numeric" autocomplete="tel-national"></div>
          <small class="err">أدخل رقم جوال صحيح</small></div>
        <button type="submit" class="btn-primary">إرسال الرمز على واتساب</button>
        <p class="form-msg" role="status"></p>
      </form>`}
      <button type="button" class="link-btn ap-back">الرجوع لتسجيل الدخول</button>`);
    p.querySelectorAll('[data-via]').forEach(b => b.addEventListener('click', () => { if (b.dataset.via !== via) forgotPanel(box, b.dataset.via); }));
    p.querySelector('.ap-back').addEventListener('click', () => { closePanel(box); switchTab(box, 'login'); });
    const f = p.querySelector('form');
    f.addEventListener('input', () => f.querySelector('.field').classList.remove('invalid'));
    if (via === 'wa') {
      const pf = f.querySelector('.phone-field'); initPhoneField(pf);
      f.addEventListener('submit', async e => {
        e.preventDefault();
        if (!pf.isValid()) { f.querySelector('.field').classList.add('invalid'); return; }
        busy(f, true, 'جارٍ الإرسال…');
        const phone = { phone: pf.querySelector('input').value, phone_country: pf.country().code };
        try { const r = await Api.post('account/forgot-phone', phone); codePanel(box, phone, pf.fullNumber(), r.message); }
        catch (err) { say(f, escT(err.message)); busy(f, false); }
      });
      return;
    }
    f.addEventListener('submit', async e => {
      e.preventDefault();
      const email = f.querySelector('input').value.trim();
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email)) { f.querySelector('.field').classList.add('invalid'); return; }
      busy(f, true, 'جارٍ الإرسال…');
      try { const r = await Api.post('account/forgot', { email }); say(f, '✓ ' + escT(r.message), 'ok'); }
      catch (err) { say(f, escT(err.message)); }
      finally { busy(f, false); }
    });
  }

  // رمز واتساب (6 أرقام) ← ثم نموذج كلمة المرور الجديدة
  function codePanel(box, phone, full, note) {
    const p = panel(box, `<div class="ap-ico ap-wa"><svg viewBox="0 0 24 24"><path d="M20.5 11.7a8.5 8.5 0 0 1-12.6 7.4L3.5 20.5l1.4-4.2a8.5 8.5 0 1 1 15.6-4.6Z"/><path d="M9 9.2c.3 1.6 1.9 3.6 3.8 4.4l1.1-1 1.6.7-.3 1.4c-2.6.4-6.5-2.9-6.9-5.6l1.3-.5.7 1.6-1.3-1Z"/></svg></div>
      <h3>أدخل الرمز</h3>
      <p>${escT(note)}<br><b dir="ltr">${escT(full)}</b></p>
      <form class="ap-form" novalidate>
        <div class="field"><label for="fgCode">الرمز (6 أرقام)</label><input type="text" id="fgCode" class="ap-code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" dir="ltr" placeholder="••••••"><small class="err">اكتب الرمز المكوّن من 6 أرقام</small></div>
        <button type="submit" class="btn-primary">تأكيد الرمز</button>
        <p class="form-msg" role="status"></p>
      </form>
      <button type="button" class="link-btn ap-resend">إعادة إرسال الرمز</button>
      <button type="button" class="link-btn ap-change">تغيير الرقم</button>`);
    const f = p.querySelector('form'), inp = f.querySelector('input'), rs = p.querySelector('.ap-resend');
    inp.addEventListener('input', () => {
      inp.value = inp.value.replace(/\D/g, '').slice(0, 6); f.querySelector('.field').classList.remove('invalid');
      if (inp.value.length === 6) f.requestSubmit();
    });
    let left = 60, timer;
    const tick = () => {
      if (left > 0) { rs.disabled = true; rs.textContent = `إعادة إرسال الرمز بعد ${left} ثانية`; left--; timer = setTimeout(tick, 1000); }
      else { rs.disabled = false; rs.textContent = 'إعادة إرسال الرمز'; }
    };
    tick();
    rs.addEventListener('click', async () => {
      rs.disabled = true;
      try { const r = await Api.post('account/forgot-phone', phone); say(f, '✓ ' + escT(r.message), 'ok'); left = 60; tick(); }
      catch (err) { say(f, escT(err.message)); rs.disabled = false; }
    });
    p.querySelector('.ap-change').addEventListener('click', () => { clearTimeout(timer); forgotPanel(box, 'wa'); });
    f.addEventListener('submit', async e => {
      e.preventDefault();
      if (inp.value.length !== 6) { f.querySelector('.field').classList.add('invalid'); return; }
      busy(f, true, 'جارٍ التحقق…');
      try { await Api.post('account/forgot-phone/verify', { ...phone, code: inp.value }); clearTimeout(timer); resetPanel(box); }
      catch (err) {
        say(f, escT(err.fields?.code ? [].concat(err.fields.code)[0] : err.message));
        if (err.status === 410 || err.status === 429) { inp.disabled = true; f.querySelector('[type=submit]').hidden = true; left = 0; clearTimeout(timer); tick(); }
        else { inp.select(); }
        busy(f, false);
      }
    });
  }

  function resetPanel(box) {
    const p = panel(box, `<div class="ap-ico"><svg viewBox="0 0 24 24"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg></div>
      <h3>اختر كلمة مرور جديدة</h3>
      <form class="ap-form" novalidate>
        <div class="field"><label for="rsPass">كلمة المرور الجديدة</label><input type="password" id="rsPass" autocomplete="new-password" minlength="8"><small class="err">8 أحرف على الأقل، وفيها حرف ورقم</small></div>
        <div class="field"><label for="rsPass2">تأكيد كلمة المرور</label><input type="password" id="rsPass2" autocomplete="new-password"><small class="err">كلمتا المرور غير متطابقتين</small></div>
        <button type="submit" class="btn-primary">حفظ كلمة المرور</button>
        <p class="form-msg" role="status"></p>
      </form>`);
    const f = p.querySelector('form');
    f.addEventListener('submit', async e => {
      e.preventDefault();
      const a = f.querySelector('#rsPass'), b = f.querySelector('#rsPass2');
      const okA = a.value.length >= 8 && /\d/.test(a.value) && /[^\d\s]/.test(a.value), okB = a.value === b.value;
      a.closest('.field').classList.toggle('invalid', !okA); b.closest('.field').classList.toggle('invalid', !okB);
      if (!okA || !okB) return;
      busy(f, true, 'جارٍ الحفظ…');
      try {
        const r = await Api.post('account/reset', { password: a.value, password_confirmation: b.value });
        // لا دخول تلقائي: نرجع لتسجيل الدخول مع رسالة النجاح
        closePanel(box);
        switchTab(box, 'login', false);
        const lf = box.querySelector('.auth-form[data-form="login"]');
        const em = lf?.querySelector('#loginEmail');
        if (em && r.email && !em.closest('.field')?.hidden) em.value = r.email;
        if (lf) { say(lf, '✓ ' + escT(r.message), 'ok'); setTimeout(() => focusField(lf.querySelector('#loginPass')), 60); }
      } catch (err) { say(f, escT(err.message)); busy(f, false); }
    });
  }

  async function submit(form) {
    const box = form.closest('.auth-box');
    if (form.dataset.form === 'login') {
      const phoneField = form.querySelector('.field:not([hidden]) .phone-field');
      const payload = { password: form.querySelector('#loginPass').value, remember: !!form.querySelector('#remember')?.checked };
      if (phoneField) { payload.phone = phoneField.querySelector('input').value; payload.phone_country = phoneField.country().code; }
      else payload.email = form.querySelector('#loginEmail').value.trim();
      busy(form, true, 'جارٍ الدخول…');
      try {
        const r = await Api.post('account/login', payload);
        form.reset();
        document.dispatchEvent(new CustomEvent('customer:login', { detail: r.customer }));
      } catch (err) {
        if (err.status === 403 && err.code === 'unverified') verifyPanel(box, err.email, false);
        else say(form, escT(err.message));
      } finally { busy(form, false); }
      return;
    }
    // إنشاء حساب
    const phoneField = form.querySelector('.phone-field');
    const payload = {
      full_name: form.querySelector('#regName').value.trim(),
      email: form.querySelector('#regEmail').value.trim(),
      phone: phoneField.querySelector('input').value,
      phone_country: phoneField.country().code,
      password: form.querySelector('#regPass').value,
      password_confirmation: form.querySelector('#regPass2').value,
      terms: !!form.querySelector('#terms')?.checked
    };
    busy(form, true, 'جارٍ إنشاء الحساب…');
    try {
      const r = await Api.post('account/register', payload);
      form.reset();
      if (r.status === 'verify') verifyPanel(box, r.email, true);
      else document.dispatchEvent(new CustomEvent('customer:login', { detail: r.customer }));
    } catch (err) {
      fieldErrors(form, err.fields);
      say(form, escT(err.message));
    } finally { busy(form, false); }
  }

  // «نسيت كلمة المرور؟»
  document.querySelectorAll('.auth-form[data-form="login"] .label-row .link').forEach(a => a.addEventListener('click', e => {
    e.preventDefault();
    forgotPanel(a.closest('.auth-box'));
  }));
  return { submit, verifyPanel, forgotPanel, resetPanel, closePanel };
})();
// واجهة الحساب (تُعرّف في صفحة الحساب)
window.AccountUI = window.AccountUI || {};

// ===== حالة الدخول في الهيدر =====
// أول حرف من اسم العميل مكان أيقونة الحساب في الهيدر والشريط السفلي (التصميم: --ac-l و html[data-ac] في style.css)
function accountLetter(name) {
  const h = document.documentElement, l = Array.from((name || '').trim())[0];
  if (l) { h.style.setProperty('--ac-l', JSON.stringify(l.toUpperCase())); h.dataset.ac = '1'; }
  else { h.style.removeProperty('--ac-l'); delete h.dataset.ac; }
}
function applyCustomer(c) {
  window.Customer = c || null;
  accountLetter(c && c.name);
  // تذكّر الاسم لتحميل الصفحة القادمة (يظهر فوراً بدل «سجّل دخولك» للحظة)
  try {
    if (c) localStorage.setItem('mj-customer', JSON.stringify({ first: (c.name || '').trim().split(/\s+/)[0] }));
    else localStorage.removeItem('mj-customer');
  } catch (e) { /* */ }
  // خرج من حسابه (أو انتهت الجلسة): نرجع الهيدر لـ«تسجيل الدخول»
  if (!c) {
    document.querySelectorAll('header .account[data-logged-in]').forEach(a => {
      a.setAttribute('data-open-auth', 'login');
      a.href = '#';
      delete a.dataset.loggedIn;
      const small = a.querySelector('.two-line small'), strong = a.querySelector('.two-line strong'), mob = a.querySelector('.account-mobile small');
      if (small) small.textContent = 'مرحباً، سجّل دخولك';
      if (strong) strong.textContent = 'الحساب والقوائم ▾';
      if (mob) mob.textContent = 'تسجيل الدخول ›';
    });
  }
  setTimeout(() => document.dispatchEvent(new CustomEvent('customer:ready', { detail: window.Customer })), 0);
  document.querySelectorAll('header .account').forEach(a => {
    if (c) {
      const first = (c.name || '').trim().split(/\s+/)[0];
      a.removeAttribute('data-open-auth');
      a.href = '/account';
      a.dataset.loggedIn = '1';
      const small = a.querySelector('.two-line small'), strong = a.querySelector('.two-line strong'), mob = a.querySelector('.account-mobile small');
      if (small) small.textContent = `مرحباً، ${first}`;
      if (strong) strong.textContent = 'حسابي ▾';
      if (mob) mob.textContent = `${first} ›`;
    }
  });
  document.querySelectorAll('.nbar a[data-open-auth], nav a[href="/account"][data-open-auth]').forEach(a => {
    if (c) { a.removeAttribute('data-open-auth'); a.dataset.loggedIn = '1'; }
  });
}
document.addEventListener('customer:login', e => {
  applyCustomer(e.detail);
  // نافذة الدخول المنبثقة: نغلقها ونبقى في نفس الصفحة
  if (typeof closeAuth === 'function' && document.body.classList.contains('auth-open')) closeAuth();
});
if (typeof Api !== 'undefined') Api.get('account/me').then(r => applyCustomer(r.customer)).catch(() => {});

// ===== إيقاف / تشغيل تسجيل الدخول وفتح الحساب (من إعدادات لوحة التحكم) =====
function applyAccountSettings(s) {
  const login = s.login_enabled !== false;
  const register = s.register_enabled !== false;
  const any = login || register;
  const only = login && !register ? 'login' : !login && register ? 'register' : null;

  // التبويبان يظهران فقط إذا كان الخياران مفعّلين
  document.querySelectorAll('.auth-tabs').forEach(t => { t.hidden = !(login && register); });
  document.querySelectorAll('.auth-form[data-form="login"] .switch').forEach(el => { el.hidden = !register; });
  document.querySelectorAll('.auth-form[data-form="register"] .switch').forEach(el => { el.hidden = !login; });

  // أزرار الدخول في الهيدر: تختفي إذا توقف الخياران، وتفتح الخيار المتاح فقط
  document.querySelectorAll('[data-open-auth]:not([data-logged-in])').forEach(el => {
    // بطاقات صفحة الدفع: كل بطاقة تخص خياراً واحداً، فتختفي إذا توقف خيارها
    if (el.closest('.co-choices')) {
      el.hidden = el.dataset.openAuth === 'login' ? !login : !register;
      return;
    }
    el.hidden = !any;
    if (only) el.dataset.openAuth = only;
  });
  document.querySelectorAll('.auth-box').forEach(box => {
    if (only) switchTab(box, only, false);
    // رسالة عندما يكون الخياران متوقفين
    let note = box.querySelector('.auth-off');
    if (!any && !note) {
      note = document.createElement('div');
      note.className = 'auth-off';
      note.innerHTML = '<b>الحسابات متوقفة مؤقتاً</b><p>تسجيل الدخول وفتح الحسابات غير متاحين حالياً. تستطيع التسوّق وإتمام الطلب بدون حساب.</p>';
      box.appendChild(note);
    }
    if (note) note.hidden = any;
    box.querySelectorAll('.auth-form').forEach(f => { if (!any) f.classList.remove('active'); });
    if (!any) {
      box.querySelector('.auth-title').textContent = 'حسابي';
      box.querySelector('.auth-sub').textContent = '';
    }
  });
}
// ===== حالة المتجر (من لوحة التحكم): إغلاق الموقع للزوار، أو إيقاف الشراء =====
function applyStoreStatus(s) {
  const escT = t => String(t ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  window.StoreStatus = s;
  if (s.site_enabled === false) {
    if (s.is_admin) {
      // المدير يرى المتجر كالمعتاد مع تنبيه
      document.body.insertAdjacentHTML('afterbegin', '<div class="admin-note" role="status">المتجر مغلق للزوار الآن · تراه لأنك مسجّل دخول كمدير · <a href="/dashboard#settings">الإعدادات</a></div>');
    } else {
      document.body.classList.add('site-closed');
      document.body.insertAdjacentHTML('beforeend', `<div class="closed-screen" role="main">
        <div class="closed-box">
          <div class="closed-logo"><span class="logo-text">${escT(s.store_name || 'متجري')}</span><span class="logo-dot"></span></div>
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.6 2.6-2.4-.6-.6-2.4z"/></svg>
          <h1>المتجر مغلق مؤقتاً</h1>
          <p>${escT(s.site_message)}</p>
          ${s.contact_email ? `<a href="mailto:${escT(s.contact_email)}" dir="ltr">${escT(s.contact_email)}</a>` : ''}
        </div>
      </div>`);
      return;
    }
  }
  if (s.purchase_enabled === false) {
    document.body.classList.add('purchase-off');
    const main = document.querySelector('main');
    main?.insertAdjacentHTML('afterbegin', `<div class="buy-off-note" role="status"><b>الطلبات متوقفة مؤقتاً</b><span>${escT(s.purchase_message)}</span></div>`);
  }
  // «آخر قطعة» تحت المنتج: يُخفى إذا أوقفه التاجر (ونتذكره لتحميل الصفحة القادمة بدون وميض)
  document.documentElement.classList.toggle('no-low-stock', s.low_stock === false);
  // «باقي 2 فقط» (197): الحد من الإعدادات
  window.LOW_MAX = s.low_stock_max || 5;
  try { if (s.low_stock === false) localStorage.setItem('mj-nolow', '1'); else localStorage.removeItem('mj-nolow'); localStorage.setItem('mj-lowmax', String(window.LOW_MAX)); } catch (e) { /* */ }
  window.StoreSettings = s;
  document.dispatchEvent(new CustomEvent('store:status', { detail: s }));
}

// في المعاينة بدون خادم يفشل الطلب، فيبقى كل شيء مفعّلاً
if (typeof Api !== 'undefined') Api.get('settings/public').then(s => {
  applyStoreStatus(s); applyAccountSettings(s);
  // حقول الجوال في تتبع الطلب: دول الشحن المفعّلة فقط
  document.querySelectorAll('.phone-field[data-ship-only]').forEach(w => w.limitTo?.(s.shipping_countries));
}).catch(() => {});

// ===== «تسوق حسب العلامة التجارية» في الصفحة الرئيسية من قاعدة البيانات =====
(function () {
  const grid = document.querySelector('.brands .brand-grid');
  if (!grid || typeof Api === 'undefined') return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const section = grid.closest('.rows-wrap');
  Api.get('brands').then(r => {
    // المحددة من لوحة التحكم ← واجهة المتجر ← العلامات التجارية (b.home)، والرد المخزّن القديم بدونها: أول 8
    const all = r.brands || [], shown = all.some(b => 'home' in b) ? all.filter(b => b.home) : all.slice(0, 8);
    if (!shown.length) { section?.remove(); return; }
    const style = (grid.closest('.brands').className.match(/\bbrs-(posters|mosaic|wide)\b/) || [])[1];   // من الخادم (واجهة المتجر ← العلامات التجارية)
    if (style) return drawStyle(style, shown);
    grid.innerHTML = shown.map(b => `
      <a href="${b.slug ? '/b/' + encodeURIComponent(b.slug) : '/search?q=' + encodeURIComponent(b.name)}" class="brand-tile">
        <span class="brand-logo">${b.logo ? `<img src="${esc(b.logo_thumb || b.logo)}" alt="${esc(b.alt)}"${b.title ? ` title="${esc(b.title)}"` : ''} loading="lazy"${b.logo_thumb ? ' decoding="sync"' : ''}>` : `<b class="brand-ph">${esc(b.name)}</b>`}</span>
        <span class="brand-name">${esc(b.name_ar)}<small>${esc(b.name)}</small></span>
      </a>`).join('');
  }).catch(() => section?.remove());

  // ===== الأشكال الثلاثة: بطاقات بالسحب، فسيفساء، بطاقات عريضة (نفس أشكال تطبيق الجوال) =====
  // لون العلامة مهدّأ «r, g, b»: الفاقع يخف، والأسود والرمادي يصيران رمادياً مزرقاً
  function tone(hex) {
    const m = /^#?([0-9a-f]{6})$/i.exec(String(hex || '').trim());
    if (!m) return '138, 148, 166';
    const [r, g, b] = [0, 2, 4].map(i => parseInt(m[1].slice(i, i + 2), 16) / 255);
    const max = Math.max(r, g, b), min = Math.min(r, g, b), d = max - min;
    if (d < .12) return '138, 148, 166';
    const h = (max === r ? ((g - b) / d + 6) % 6 : max === g ? (b - r) / d + 2 : (r - g) / d + 4) * 60;
    const l = Math.min(.53, Math.max(.41, (max + min) / 2)), s = Math.min(.74, d / (1 - Math.abs(max + min - 1)));
    const a = s * Math.min(l, 1 - l), f = n => { const k = (n + h / 30) % 12; return Math.round(255 * (l - a * Math.max(-1, Math.min(k - 3, 9 - k, 1)))); };
    return `${f(0)}, ${f(8)}, ${f(4)}`;
  }
  const GO = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5m6-6-6 6 6 6"/></svg>';
  const name = b => b.name_ar || b.name;
  const count = b => b.count > 0 ? `<small class="brs-n">${b.count} ${b.count === 1 || b.count > 10 ? 'منتج' : 'منتجات'}</small>` : '';
  // extra: ما بعد الاسم والعدد، cls: نوع البطاقة
  const card = (b, cls, extra = '', sub = count(b)) => `<a href="${b.slug ? '/b/' + encodeURIComponent(b.slug) : '/search?q=' + encodeURIComponent(b.name)}" class="brs-c ${cls}" style="--c: ${tone(b.color)}">
    <span class="brs-l">${b.logo ? `<img src="${esc(b.logo_thumb || b.logo)}" alt="${esc(b.alt)}"${b.title ? ` title="${esc(b.title)}"` : ''} loading="lazy"${b.logo_thumb ? ' decoding="sync"' : ''}>` : `<b dir="ltr">${esc(b.name)}</b>`}</span>
    <span class="brs-t"><b dir="auto">${esc(name(b))}</b>${sub}${extra}</span></a>`;

  function drawStyle(style, list) {
    const box = document.createElement('div');
    box.className = 'brs-box';
    grid.replaceWith(box);
    if (style === 'wide') { box.innerHTML = list.map(b => card(b, 'brs-w')).join(''); return; }
    if (style === 'posters') {
      // بدون منتجات: الاسم الإنجليزي مكان العدد إذا كان مختلفاً
      const latin = b => count(b) || (b.name && b.name !== name(b) ? `<small class="brs-n" dir="auto">${esc(b.name)}</small>` : '');
      box.innerHTML = `<div class="prow-scroll"><button type="button" class="prow-arrow prev" aria-label="السابق" hidden><svg viewBox="0 0 24 24"><path d="m9 6 6 6-6 6"/></svg></button>
        <div class="prow-track">${list.map(b => card(b, 'brs-p', `<i class="brs-go">${GO}</i>`, latin(b))).join('')}</div>
        <button type="button" class="prow-arrow next" aria-label="التالي" hidden><svg viewBox="0 0 24 24"><path d="m15 6-6 6 6 6"/></svg></button></div>`;
      if (typeof Catalog !== 'undefined') Catalog.arrows(box);
      return;
    }
    // فسيفساء: الأولى كبيرة وبجانبها بطاقتان (الشاشة العريضة: أربع في عمودين)، والباقي موزّع بالتساوي على الصفوف بدون فراغ
    const mid = matchMedia('(min-width: 700px)'), big = matchMedia('(min-width: 1100px)');
    const draw = () => {
      const top = Math.min(list.length, mid.matches ? 5 : 3), side = list.slice(1, top), rest = list.slice(top), cols = [];
      for (let i = 0; i < side.length; i += 2) cols.push(side.slice(i, i + 2));
      const n = Math.ceil(rest.length / (big.matches ? 8 : mid.matches ? 7 : 3)), rows = [];
      for (let r = 0, i = 0; r < n; r++) { const k = Math.floor(rest.length / n) + (r < rest.length % n ? 1 : 0); rows.push(rest.slice(i, i += k)); }
      const shop = `<i class="brs-shop">تسوّق الآن${GO}</i>`;
      box.innerHTML = `<div class="brs-top${side.length ? '' : ' one'}">${card(list[0], 'brs-f', shop)}${cols.map(c => `<div class="brs-col">${c.map(b => card(b, c.length === 1 ? 'brs-s solo' : 'brs-s')).join('')}</div>`).join('')}</div>`
        + rows.map(r => `<div class="brs-row" style="--k: ${r.length}">${r.map(b => card(b, 'brs-m' + (r.length < (mid.matches ? 5 : 2) ? ' flat' : ''))).join('')}</div>`).join('');
    };
    draw();
    [mid, big].forEach(q => q.addEventListener?.('change', draw));
  }
})();


// تنبيه «خارج أوقات عمل التوصيل» أعلى السلة والدفع: يرسمه الخادم، وهنا يتبع الدولة المختارة ويتغير عند انتهاء/بدء الفترة والصفحة مفتوحة
(function () {
  const el = document.getElementById('dhNotice');
  if (!el) return;
  const list = (el.dataset.countries || '').split(',').filter(Boolean);
  let active = el.dataset.active === '1', country = null;
  const draw = () => {
    let c = country;
    if (!c) { try { c = sessionStorage.getItem('cart-country'); } catch (e) { /* */ } }
    c = c || 'KW';
    el.hidden = !(active && (!list.length || list.includes(c)));
  };
  window.DeliveryNotice = { setCountry(c) { country = c; draw(); } };
  draw();
  const flip = Number(el.dataset.flip) || 0;
  if (flip > 0 && flip < 86400 * 2) setTimeout(() => { active = !active; draw(); }, flip * 1000 + 500);
})();
