/*
 * صفحة Bio (/links): تبني الصفحة من window.LINKS_CONFIG
 * (يضعها الخادم من لوحة التحكم ← الإعدادات ← صفحة Bio — App\Services\BioPage::config).
 * في المعاينة داخل لوحة التحكم (?preview=1) تستقبل البيانات غير المحفوظة عبر postMessage.
 */
(function () {
  'use strict';
  var C = window.LINKS_CONFIG;
  if (!C) return;

  /* ===== الأيقونات (SVG) ===== */
  var ICONS = {
    whatsapp:
      '<svg viewBox="0 0 24 24"><path d="M12 2.6a9.3 9.3 0 0 0-8 14.1L2.7 21.3l4.7-1.2A9.3 9.3 0 1 0 12 2.6z"/>' +
      '<path class="fill" d="M8.6 7.3c.2-.4.4-.4.7-.4h.5c.2 0 .4 0 .6.4l.8 1.9c.1.2 0 .5-.1.7l-.6.7c-.1.2-.1.4 0 .6a7 7 0 0 0 3.1 2.8c.2.1.4.1.6-.1l.7-.8c.2-.2.4-.2.6-.1l1.9.9c.3.1.4.3.4.5 0 .5-.1 1.1-.5 1.5-.5.5-1.4.9-2.2.8-3.6-.6-6.3-3.3-6.9-6.8-.1-.9.2-1.7.4-2.6z" stroke="none"/></svg>',
    location: '<svg viewBox="0 0 24 24"><path d="M12 21.5s-7-6.2-7-12a7 7 0 0 1 14 0c0 5.8-7 12-7 12z"/><circle cx="12" cy="9.5" r="2.6"/></svg>',
    phone: '<svg viewBox="0 0 24 24"><path d="M5 3.5h3.2l1.6 4.3-2.1 1.4a11 11 0 0 0 5.1 5.1l1.4-2.1 4.3 1.6V17a2 2 0 0 1-2.2 2A15.5 15.5 0 0 1 3 5.7 2 2 0 0 1 5 3.5z"/></svg>',
    instagram: '<svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle class="fill" cx="17.3" cy="6.7" r="1.1" stroke="none"/></svg>',
    snapchat: '<svg viewBox="0 0 24 24"><path d="M12 3c-3 0-5 2.2-5 5.2v2.3l-1.8-.4c-.6 0-.8.7-.3 1l1.9 1c-.6 1.6-1.8 2.8-3.3 3.3-.4.1-.4.6 0 .8l1.6.5.4 1.3 1.9-.2c.8 0 1.7 1.2 3.6 1.2s2.8-1.2 3.6-1.2l1.9.2.4-1.3 1.6-.5c.4-.2.4-.7 0-.8-1.5-.5-2.7-1.7-3.3-3.3l1.9-1c.5-.3.3-1-.3-1l-1.8.4V8.2C17 5.2 15 3 12 3z"/></svg>',
    tiktok: '<svg viewBox="0 0 24 24"><path d="M14 3v11.5a3.5 3.5 0 1 1-3.5-3.5"/><path d="M14 3c.4 2.6 2.3 4.4 5 4.6"/></svg>',
    x: '<svg viewBox="0 0 24 24"><path d="M4 4l16 16M20 4 4 20" stroke-width="2.2"/></svg>',
    youtube: '<svg viewBox="0 0 24 24"><rect x="2.5" y="5.5" width="19" height="13" rx="4"/><path class="fill" d="M10 9.2v5.6l4.8-2.8z" stroke="none"/></svg>',
    facebook: '<svg viewBox="0 0 24 24"><path d="M14.5 21v-8h2.7l.4-3.2h-3.1V7.9c0-.9.3-1.6 1.6-1.6h1.7V3.4c-.3 0-1.3-.1-2.5-.1-2.5 0-4.1 1.5-4.1 4.2v2.3H8.4V13h2.8v8"/></svg>',
    email: '<svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="m3.5 7 8.5 6 8.5-6"/></svg>',
    link: '<svg viewBox="0 0 24 24"><path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/></svg>',
    googleplay:
      '<svg viewBox="0 0 24 24" class="gp"><path fill="#00d7fe" d="M3.6 2.4 13 12l-9.4 9.6c-.4-.2-.6-.7-.6-1.2V3.6c0-.5.2-1 .6-1.2z"/>' +
      '<path fill="#32a071" d="M3.6 2.4c.4-.2.9-.2 1.4.1L16.4 9 13 12z"/>' +
      '<path fill="#ea4335" d="M13 12l3.4 3L5 21.5c-.5.3-1 .3-1.4.1z"/>' +
      '<path fill="#fbbc04" d="M16.4 9l3.7 2.1c.7.4.7 1.4 0 1.8L16.4 15 13 12z"/></svg>',
    apple:
      '<svg viewBox="0 0 24 24" class="ap"><path d="M16.37 1.43c0 1.14-.49 2.27-1.18 3.08-.74.9-1.99 1.57-2.99 1.57-.12 0-.23-.02-.3-.03-.01-.06-.04-.22-.04-.39 0-1.15.57-2.27 1.21-2.98.8-.94 2.14-1.64 3.25-1.68.03.13.05.28.05.43zm4.56 15.71c-.03.07-.46 1.58-1.52 3.12-.94 1.34-1.94 2.71-3.43 2.71-1.52 0-1.9-.88-3.63-.88-1.7 0-2.3.91-3.67.91-1.38 0-2.33-1.26-3.43-2.8C3.96 18.38 2.93 15.57 2.93 12.92c0-4.28 2.8-6.55 5.55-6.55 1.45 0 2.68.95 3.6.95.87 0 2.22-1.01 3.9-1.01.61 0 2.89.06 4.37 2.19-.13.09-2.38 1.37-2.38 4.19 0 3.26 2.85 4.42 2.96 4.45z"/></svg>',
    chevron: '<svg viewBox="0 0 24 24"><path d="M15 6l-6 6 6 6"/></svg>',
    truck: '<svg viewBox="0 0 24 24"><path d="M2.5 6.5h11v9h-11zM13.5 9.5h4l3 3v3h-7"/><circle cx="6.5" cy="17.5" r="1.8"/><circle cx="16.5" cy="17.5" r="1.8"/></svg>',
    cash: '<svg viewBox="0 0 24 24"><rect x="2.5" y="6" width="19" height="12" rx="2.5"/><circle cx="12" cy="12" r="2.6"/><path d="M6 9.5v5M18 9.5v5"/></svg>',
    shield: '<svg viewBox="0 0 24 24"><path d="M12 2.8 4.5 5.6v5.6c0 4.7 3.2 8.6 7.5 10 4.3-1.4 7.5-5.3 7.5-10V5.6z"/><path d="m8.8 12 2.2 2.2 4.3-4.4"/></svg>',
    star: '<svg viewBox="0 0 24 24"><path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/></svg>',
    gift: '<svg viewBox="0 0 24 24"><rect x="3.5" y="8" width="17" height="4" rx="1"/><path d="M5 12v8.5h14V12M12 8v12.5M12 8C10.5 4.5 6.5 4.5 7.5 7c.4 1 2.6 1 4.5 1zm0 0c1.5-3.5 5.5-3.5 4.5-1-.4 1-2.6 1-4.5 1z"/></svg>',
    clock: '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
    headset: '<svg viewBox="0 0 24 24"><path d="M4 14v-2a8 8 0 0 1 16 0v2"/><rect x="3" y="13" width="4" height="7" rx="1.5"/><rect x="17" y="13" width="4" height="7" rx="1.5"/></svg>',
    tag: '<svg viewBox="0 0 24 24"><path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.4"/></svg>',
  };

  /* ===== أدوات ===== */
  var params = new URLSearchParams(location.search);
  var preview = params.get('preview') === '1';
  var lang = params.get('lang') === 'en' || params.get('lang') === 'ar' ? params.get('lang') : (C.defaultLang || 'ar');

  function t(v) { return v && typeof v === 'object' ? (v[lang] || v.ar || '') : (v || ''); }
  function $(id) { return document.getElementById(id); }
  function el(tag, cls, html) {
    var n = document.createElement(tag);
    if (cls) n.className = cls;
    if (html != null) n.innerHTML = html;
    return n;
  }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
  }
  // روابط آمنة فقط: داخلية (/...) أو https/http أو واتساب/اتصال/بريد
  function safe(url) { return /^(\/(?!\/)|https?:\/\/|tel:|mailto:)/i.test(String(url || '')) ? url : '#'; }
  function isExternal(url) { return /^https?:\/\//i.test(url) && url.indexOf(location.host) === -1; }
  function setLink(a, url) {
    url = safe(url);
    a.href = url;
    if (isExternal(url)) { a.target = '_blank'; a.rel = 'noopener'; } else { a.removeAttribute('target'); a.removeAttribute('rel'); }
  }

  /* ===== المكوّنات ===== */

  // زر رابط: أيقونة ملونة + عنوان + وصف + سهم
  function LinkButton(item) {
    var li = el('li');
    var a = el('a', 'bl-link bl-link--' + esc(item.type));
    setLink(a, item.url);
    var sub = t(item.sub);
    a.innerHTML =
      '<span class="bl-link-ico">' + (ICONS[item.type] || ICONS.link) + '</span>' +
      '<span class="bl-link-txt"><strong>' + esc(t(item.label)) + '</strong>' +
      (sub ? '<small' + (item.ltrSub ? ' dir="ltr"' : '') + '>' + esc(sub) + '</small>' : '') + '</span>' +
      '<span class="bl-link-go">' + ICONS.chevron + '</span>';
    li.appendChild(a);
    return li;
  }

  // زر متجر التطبيقات (Google Play / App Store)
  function StoreBadge(cfg, icon, mod) {
    var a = el('a', 'bl-store bl-store--' + mod);
    setLink(a, cfg.url);
    a.setAttribute('dir', 'ltr');
    a.setAttribute('lang', 'en');
    a.innerHTML = ICONS[icon] + '<span><small lang="' + lang + '">' + esc(t(cfg.small)) + '</small><strong>' + esc(cfg.label) + '</strong></span>';
    a.setAttribute('aria-label', t(cfg.small) + ' ' + cfg.label);
    return a;
  }

  // ميزة صغيرة تحت الوصف
  function Perk(p) {
    return el('li', 'bl-perk', (ICONS[p.icon] || ICONS.star) + '<span>' + esc(t(p)) + '</span>');
  }

  /* ===== البناء ===== */
  function render() {
    var s = C.store, ui = C.ui;
    var html = document.documentElement;
    // شكل الصفحة (الخادم يضعه من البداية؛ هنا للمعاينة المباشرة في لوحة التحكم)
    var body = document.body;
    body.className = body.className.replace(/(^|\s)bs-\S+/g, '').trim();
    if (C.style && C.style !== 'classic') body.classList.add('bs-' + C.style);
    html.lang = lang;
    html.dir = lang === 'ar' ? 'rtl' : 'ltr';
    document.title = t(s.name) + ' | ' + (lang === 'ar' ? 'روابطنا' : 'Links');

    $('blLogo').src = s.logo;
    $('blLogo').alt = t(s.name);
    $('blName').textContent = t(s.name);
    var v = $('blVerified');
    v.hidden = !s.verified;
    v.title = t(ui.verified);
    v.setAttribute('aria-label', t(ui.verified));
    $('blTagline').textContent = t(s.tagline);
    $('blTagline').hidden = !t(s.tagline);

    var perks = $('blPerks');
    perks.innerHTML = '';
    (s.perks || []).forEach(function (p) { perks.appendChild(Perk(p)); });
    perks.hidden = !perks.children.length;

    // تسوق الآن + صور المنتجات
    $('blShopCard').hidden = !C.shop;
    if (C.shop) {
      var show = $('blShowcase');
      show.innerHTML = '';
      (s.showcase || []).slice(0, 4).forEach(function (src, i) {
        var f = el('span', 'bl-tile');
        f.style.setProperty('--i', i);
        f.innerHTML = '<img src="' + esc(src) + '" alt="" loading="lazy" width="120" height="120">';
        show.appendChild(f);
      });
      show.hidden = !show.children.length;
      show.style.gridTemplateColumns = 'repeat(' + Math.max(show.children.length, 1) + ', minmax(0, 1fr))';
      setLink($('blShop'), C.shop.url);
      $('blShopLabel').textContent = t(C.shop.label);
      $('blShopHint').textContent = t(C.shop.hint);
      $('blShopHint').hidden = !t(C.shop.hint);
    }

    // أزرار التواصل
    $('blContactCard').hidden = !C.contact;
    if (C.contact) {
      $('blContactTitle').textContent = t(C.contact.title);
      $('blContactTitle').hidden = !t(C.contact.title);
      var list = $('blContact');
      list.innerHTML = '';
      C.contact.items.forEach(function (item) { list.appendChild(LinkButton(item)); });
    }

    // تطبيق المتجر
    $('blAppsCard').hidden = !C.apps;
    if (C.apps) {
      $('blAppsTitle').textContent = t(C.apps.title);
      $('blAppsText').textContent = t(C.apps.text);
      $('blAppsText').hidden = !t(C.apps.text);
      $('blAppIcon').src = C.apps.icon || s.logo;
      var stores = $('blStores');
      stores.innerHTML = '';
      if (C.apps.ios) stores.appendChild(StoreBadge(C.apps.ios, 'apple', 'ios'));
      if (C.apps.android) stores.appendChild(StoreBadge(C.apps.android, 'googleplay', 'android'));
      stores.classList.toggle('one', stores.children.length === 1);
    }

    var visit = $('blVisit');
    setLink(visit, '/');
    visit.innerHTML = esc(t(ui.visitStore)) + ICONS.chevron;
    $('blYear').textContent = new Date().getFullYear();
    $('blFootName').textContent = t(s.name);
    $('blRights').textContent = t(ui.rights);

    var sw = $('blLang');
    sw.hidden = !C.showLangSwitch;
    sw.textContent = t(ui.switchTo);
    sw.setAttribute('aria-label', lang === 'ar' ? 'English' : 'العربية');
  }

  $('blLang').addEventListener('click', function () {
    lang = lang === 'ar' ? 'en' : 'ar';
    var u = new URL(location.href);
    u.searchParams.set('lang', lang);
    history.replaceState(null, '', u);
    render();
  });

  // معاينة لوحة التحكم: بيانات غير محفوظة من نفس الموقع فقط
  if (preview) {
    window.addEventListener('message', function (e) {
      if (e.origin !== location.origin || !e.data || e.data.type !== 'bio-preview' || !e.data.config) return;
      C = e.data.config;
      if (e.data.lang === 'ar' || e.data.lang === 'en') lang = e.data.lang;
      render();
    });
    // روابط المعاينة لا تغادر الصفحة داخل اللوحة
    document.addEventListener('click', function (e) { if (e.target.closest('a')) e.preventDefault(); });
  }

  render();
  // تشغيل حركة الظهور بعد أول رسم
  requestAnimationFrame(function () { document.body.classList.add('bl-ready'); });
})();
