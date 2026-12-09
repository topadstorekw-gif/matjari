/*
 * صفحة الروابط (Bio Link) — واجهة فقط.
 * تقرأ كل البيانات من js/links-config.js وتبني الأزرار بمكوّنات صغيرة قابلة لإعادة الاستخدام.
 * لا يوجد أي اتصال بالخادم أو خدمات خارجية.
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
    location:
      '<svg viewBox="0 0 24 24"><path d="M12 21.5s-7-6.2-7-12a7 7 0 0 1 14 0c0 5.8-7 12-7 12z"/><circle cx="12" cy="9.5" r="2.6"/></svg>',
    phone:
      '<svg viewBox="0 0 24 24"><path d="M5 3.5h3.2l1.6 4.3-2.1 1.4a11 11 0 0 0 5.1 5.1l1.4-2.1 4.3 1.6V17a2 2 0 0 1-2.2 2A15.5 15.5 0 0 1 3 5.7 2 2 0 0 1 5 3.5z"/></svg>',
    instagram:
      '<svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle class="fill" cx="17.3" cy="6.7" r="1.1" stroke="none"/></svg>',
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
  };

  /* ===== أدوات ===== */
  var params = new URLSearchParams(location.search);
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
    return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
  }
  function isExternal(url) { return /^https?:\/\//i.test(url) && url.indexOf(location.host) === -1; }
  function setLink(a, url) {
    a.href = url || '#';
    if (isExternal(url)) { a.target = '_blank'; a.rel = 'noopener'; }
  }

  /* ===== المكوّنات ===== */

  // زر رابط: أيقونة ملونة + عنوان + وصف + سهم
  function LinkButton(item) {
    var li = el('li');
    var a = el('a', 'bl-link bl-link--' + item.type);
    setLink(a, item.url);
    a.innerHTML =
      '<span class="bl-link-ico">' + (ICONS[item.type] || '') + '</span>' +
      '<span class="bl-link-txt"><strong>' + esc(t(item.label)) + '</strong>' +
      (item.sub ? '<small' + (item.ltrSub ? ' dir="ltr"' : '') + '>' + esc(t(item.sub)) + '</small>' : '') + '</span>' +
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
    return el('li', 'bl-perk', ICONS[p.icon] + '<span>' + esc(t(p)) + '</span>');
  }

  /* ===== البناء ===== */
  function render() {
    var s = C.store, ui = C.ui;
    var html = document.documentElement;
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

    var perks = $('blPerks');
    perks.innerHTML = '';
    (s.perks || []).forEach(function (p) { perks.appendChild(Perk(p)); });

    var show = $('blShowcase');
    show.innerHTML = '';
    (s.showcase || []).slice(0, 4).forEach(function (src, i) {
      var f = el('span', 'bl-tile');
      f.style.setProperty('--i', i);
      f.innerHTML = '<img src="' + esc(src) + '" alt="" loading="lazy" width="120" height="120">';
      show.appendChild(f);
    });

    setLink($('blShop'), C.shop.url);
    $('blShopLabel').textContent = t(C.shop.label);
    $('blShopHint').textContent = t(C.shop.hint);

    $('blContactTitle').textContent = t(ui.contactTitle);
    var list = $('blContact');
    list.innerHTML = '';
    C.contact.forEach(function (item) { list.appendChild(LinkButton(item)); });

    $('blAppsTitle').textContent = t(C.apps.title);
    $('blAppsText').textContent = t(C.apps.text);
    $('blAppIcon').src = s.logo;
    var stores = $('blStores');
    stores.innerHTML = '';
    stores.appendChild(StoreBadge(C.apps.ios, 'apple', 'ios'));
    stores.appendChild(StoreBadge(C.apps.android, 'googleplay', 'android'));

    var visit = $('blVisit');
    setLink(visit, C.shop.url);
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

  render();
  // تشغيل حركة الظهور بعد أول رسم
  requestAnimationFrame(function () { document.body.classList.add('bl-ready'); });
})();
