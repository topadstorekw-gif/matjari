// فتح وإغلاق القائمة الجانبية
const body = document.body;
document.querySelectorAll('[data-open-drawer]').forEach(btn =>
  btn.addEventListener('click', () => body.classList.add('drawer-open'))
);
document.querySelectorAll('[data-close-drawer]').forEach(el =>
  el.addEventListener('click', () => body.classList.remove('drawer-open'))
);
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') body.classList.remove('drawer-open');
});

// ===== نافذة الأقسام من قاعدة البيانات (رئيسية ← فرعية ← ...) =====
// إذا لم يتوفر الخادم تبقى الأقسام المكتوبة في الصفحة كما هي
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
    const img = c.image ? `<img src="${esc(c.image)}" alt="${esc(c.alt || c.name)}"${c.title ? ` title="${esc(c.title)}"` : ''} loading="lazy">` : `<b class="cat-ph">${esc(c.name.trim().charAt(0))}</b>`;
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
    if (!r.categories || !r.categories.length) return;
    roots = r.categories;
    render();
  }).catch(() => {});
})();

// أكورديون الفوتر على الجوال
document.querySelectorAll('.footer-col h3').forEach(h =>
  h.addEventListener('click', () => {
    if (window.innerWidth <= 768) h.parentElement.classList.toggle('open');
  })
);

// السنة الحالية
document.getElementById('year').textContent = new Date().getFullYear();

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
document.addEventListener('click', e => {
  if (!searchPanel.contains(e.target)) setSearch(false);
});
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') setSearch(false);
});

// أعلام الدول التي نخدمها
document.querySelectorAll('.ship-flags').forEach(el => {
  el.innerHTML = COUNTRIES.map(c => `<span class="cc-flag" title="${c.name}">${flagSVG(c.code)}</span>`).join('');
});

// ===== حقل الجوال مع قائمة رمز الدولة =====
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
    input.maxLength = c.len + 1; // +1 للسماح بكتابة صفر في البداية ثم حذفه
    input.value = input.value.slice(0, c.len);
    wrap.dataset.country = c.code;
    list.querySelectorAll('li').forEach(li => li.setAttribute('aria-selected', li.dataset.code === c.code));
  }
  function toggle(open) {
    wrap.classList.toggle('cc-open', open);
    btn.setAttribute('aria-expanded', open);
    if (open) (list.querySelector('[aria-selected="true"]') || list.firstElementChild).focus();
  }

  btn.addEventListener('click', e => { e.stopPropagation(); toggle(!wrap.classList.contains('cc-open')); });
  list.addEventListener('click', e => {
    const li = e.target.closest('li');
    if (!li) return;
    setCountry(COUNTRIES.find(c => c.code === li.dataset.code));
    toggle(false);
    wrap.closest('.field')?.classList.remove('invalid');
    input.focus();
  });
  list.addEventListener('keydown', e => {
    const items = [...list.children];
    const i = items.indexOf(document.activeElement);
    if (e.key === 'ArrowDown') { e.preventDefault(); items[(i + 1) % items.length].focus(); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); items[(i - 1 + items.length) % items.length].focus(); }
    else if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); document.activeElement.click(); }
    else if (e.key === 'Escape') { e.stopPropagation(); toggle(false); btn.focus(); }
  });
  document.addEventListener('click', e => { if (!cc.contains(e.target)) toggle(false); });

  // أرقام فقط، وحذف الصفر في البداية (مثل 05xxxxxxxx)
  input.addEventListener('input', () => {
    input.value = input.value.replace(/\D/g, '').replace(/^0+/, '').slice(0, current.len);
  });

  wrap.isValid = () => current.pattern.test(input.value);
  wrap.country = () => current;
  wrap.fullNumber = () => '+' + current.dial + input.value;
  setCountry(current);
}
document.querySelectorAll('.phone-field').forEach(initPhoneField);

// ===== التبويبات (دخول / حساب جديد) =====
const TAB_TEXT = {
  login:    ['مرحباً بعودتك', 'سجّل دخولك لمتابعة طلباتك والتسوّق بسرعة'],
  register: ['أنشئ حسابك الجديد', 'خطوة واحدة وتبدأ التسوّق']
};
function switchTab(box, tab, focus = true) {
  box.querySelectorAll('.auth-tab').forEach(t => {
    const on = t.dataset.tab === tab;
    t.classList.toggle('active', on);
    t.setAttribute('aria-selected', on);
  });
  box.querySelectorAll('.auth-form').forEach(f => f.classList.toggle('active', f.dataset.form === tab));
  box.querySelector('.auth-title').textContent = TAB_TEXT[tab][0];
  box.querySelector('.auth-sub').textContent = TAB_TEXT[tab][1];
  if (focus) {
    const first = box.querySelector(`.auth-form[data-form="${tab}"] .field:not([hidden]) input`);
    setTimeout(() => first && first.focus(), 60);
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
    form.querySelector(`[data-method-field="${to}"] input`).focus();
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
    switchTab(authOverlay.querySelector('.auth-box'), tab);
  } else if (pageBox) {
    switchTab(pageBox, tab);
    history.replaceState(null, '', '#' + tab);
    pageBox.scrollIntoView({ behavior: 'smooth', block: 'start' });
  } else {
    location.href = 'account.html#' + tab;
  }
}
function closeAuth() {
  if (!authOverlay) return;
  authOverlay.classList.remove('open');
  authOverlay.setAttribute('aria-hidden', 'true');
  body.classList.remove('auth-open');
  document.querySelectorAll('.phone-field.cc-open').forEach(w => w.classList.remove('cc-open'));
  if (lastFocus) lastFocus.focus();
}
document.querySelectorAll('[data-open-auth]').forEach(el =>
  el.addEventListener('click', e => { e.preventDefault(); openAuth(el.dataset.openAuth); })
);
document.querySelectorAll('[data-close-auth]').forEach(el => el.addEventListener('click', closeAuth));
if (authOverlay) {
  authOverlay.addEventListener('click', e => { if (e.target === authOverlay) closeAuth(); });
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && authOverlay.classList.contains('open')) closeAuth();
  });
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
    if (v.length >= 6) level = 1;
    if (v.length >= 8 && /\d/.test(v) && /[a-zA-Z؀-ۿ]/.test(v)) level = 2;
    if (v.length >= 10 && /\d/.test(v) && /[^a-zA-Z0-9؀-ۿ]/.test(v)) level = 3;
    meter.dataset.level = level;
    label.textContent = v ? ['قصيرة جداً', 'ضعيفة', 'متوسطة', 'قوية'][level] : '6 أحرف على الأقل';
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
  if (firstBad) firstBad.focus();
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
    msg.classList.remove('show');
    if (!validateForm(form)) return;
    // سيتم ربط هذا بالخادم لاحقاً
    const phone = form.querySelector('.field:not([hidden]) .phone-field');
    const who = phone ? ` (${phone.fullNumber()})` : '';
    msg.textContent = form.dataset.form === 'login'
      ? `البيانات صحيحة${who}. سيعمل تسجيل الدخول فعلياً بعد ربط المتجر بالخادم.`
      : `البيانات صحيحة${who}. سيُنشأ الحساب فعلياً بعد ربط المتجر بالخادم.`;
    msg.classList.add('show');
  });
});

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
  document.querySelectorAll('[data-open-auth]').forEach(el => {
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
      document.body.insertAdjacentHTML('afterbegin', '<div class="admin-note" role="status">المتجر مغلق للزوار الآن · تراه لأنك مسجّل دخول كمدير · <a href="dashboard.html#settings">الإعدادات</a></div>');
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
  document.dispatchEvent(new CustomEvent('store:status', { detail: s }));
}
const purchaseOff = () => document.body.classList.contains('purchase-off');

// في المعاينة بدون خادم يفشل الطلب، فيبقى كل شيء مفعّلاً
if (typeof Api !== 'undefined') Api.get('settings/public').then(s => { applyStoreStatus(s); applyAccountSettings(s); }).catch(() => {});

// ===== «تسوق حسب العلامة التجارية» في الصفحة الرئيسية من قاعدة البيانات =====
(function () {
  const grid = document.querySelector('.brands .brand-grid');
  if (!grid || typeof Api === 'undefined') return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  Api.get('brands').then(r => {
    if (!r.brands || !r.brands.length) return;
    grid.innerHTML = r.brands.slice(0, 8).map(b => `
      <a href="search.html?q=${encodeURIComponent(b.name)}" class="brand-tile">
        <span class="brand-logo">${b.logo ? `<img src="${esc(b.logo)}" alt="${esc(b.alt)}"${b.title ? ` title="${esc(b.title)}"` : ''} loading="lazy">` : `<b class="brand-ph">${esc(b.name)}</b>`}</span>
        <span class="brand-name">${esc(b.name_ar)}<small>${esc(b.name)}</small></span>
      </a>`).join('');
  }).catch(() => {});
})();

