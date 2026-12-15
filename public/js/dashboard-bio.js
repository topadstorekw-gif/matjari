// لوحة التحكم ← الإعدادات ← صفحة Bio (/links): الشعار والاسم والمزايا وزر التسوق والصور وأزرار التواصل والتطبيق
// معاينة مباشرة: iframe على /links?preview=1 تستقبل البيانات غير المحفوظة (POST admin/bio/preview) عبر postMessage
(function () {
  const $ = id => document.getElementById(id);
  const form = $('bioForm');
  if (!form) return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const src = p => p ? (/^https?:\/\//.test(p) ? p : '/' + String(p).replace(/^\/+/, '')) : '';

  const SVG = {
    whatsapp: '<path d="M12 2.6a9.3 9.3 0 0 0-8 14.1L2.7 21.3l4.7-1.2A9.3 9.3 0 1 0 12 2.6z"/><path d="M9 8.5c0 3.5 3 6.5 6.5 6.5l1-1.5-2-1-1 .8a5 5 0 0 1-2.3-2.3l.8-1-1-2z"/>',
    phone: '<path d="M5 3.5h3.2l1.6 4.3-2.1 1.4a11 11 0 0 0 5.1 5.1l1.4-2.1 4.3 1.6V17a2 2 0 0 1-2.2 2A15.5 15.5 0 0 1 3 5.7 2 2 0 0 1 5 3.5z"/>',
    location: '<path d="M12 21.5s-7-6.2-7-12a7 7 0 0 1 14 0c0 5.8-7 12-7 12z"/><circle cx="12" cy="9.5" r="2.6"/>',
    instagram: '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.3" cy="6.7" r=".6"/>',
    snapchat: '<path d="M12 3c-3 0-5 2.2-5 5.2v2.3l-1.8-.4c-.6 0-.8.7-.3 1l1.9 1c-.6 1.6-1.8 2.8-3.3 3.3l1.6 1.3.4 1.3 1.9-.2c.8 0 1.7 1.2 3.6 1.2s2.8-1.2 3.6-1.2l1.9.2.4-1.3 1.6-1.3c-1.5-.5-2.7-1.7-3.3-3.3l1.9-1c.5-.3.3-1-.3-1l-1.8.4V8.2C17 5.2 15 3 12 3z"/>',
    tiktok: '<path d="M14 3v11.5a3.5 3.5 0 1 1-3.5-3.5"/><path d="M14 3c.4 2.6 2.3 4.4 5 4.6"/>',
    x: '<path d="M5 5l14 14M19 5 5 19"/>',
    youtube: '<rect x="2.5" y="5.5" width="19" height="13" rx="4"/><path d="M10 9.2v5.6l4.8-2.8z"/>',
    facebook: '<path d="M14.5 21v-8h2.7l.4-3.2h-3.1V7.9c0-.9.3-1.6 1.6-1.6h1.7V3.4c-.3 0-1.3-.1-2.5-.1-2.5 0-4.1 1.5-4.1 4.2v2.3H8.4V13h2.8v8"/>',
    email: '<rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="m3.5 7 8.5 6 8.5-6"/>',
    link: '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
    grip: '<circle cx="9" cy="6" r="1.3"/><circle cx="15" cy="6" r="1.3"/><circle cx="9" cy="12" r="1.3"/><circle cx="15" cy="12" r="1.3"/><circle cx="9" cy="18" r="1.3"/><circle cx="15" cy="18" r="1.3"/>',
    up: '<path d="m6 15 6-6 6 6"/>', down: '<path d="m6 9 6 6 6-6"/>', del: '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>',
    plus: '<path d="M12 5v14M5 12h14"/>', x2: '<path d="M6 6l12 12M18 6 6 18"/>'
  };
  const icon = k => `<svg viewBox="0 0 24 24" aria-hidden="true">${SVG[k] || SVG.link}</svg>`;
  const PERKS = { truck: 'توصيل', cash: 'الدفع', shield: 'أصلي / ضمان', star: 'نجمة', gift: 'هدية', clock: 'سرعة / وقت', headset: 'دعم العملاء', tag: 'عروض وخصومات' };
  // العنوان الافتراضي للزر الجديد
  const LABELS = {
    whatsapp: ['تواصل عبر واتساب', 'Chat on WhatsApp'], phone: ['اتصل بنا', 'Call us'], location: ['موقع المحل', 'Store location'],
    instagram: ['تابعنا على إنستغرام', 'Follow us on Instagram'], snapchat: ['تابعنا على سناب شات', 'Follow us on Snapchat'],
    tiktok: ['تابعنا على تيك توك', 'Follow us on TikTok'], x: ['تابعنا على إكس', 'Follow us on X'], youtube: ['قناتنا على يوتيوب', 'Our YouTube channel'],
    facebook: ['صفحتنا على فيسبوك', 'Our Facebook page'], email: ['راسلنا بالبريد', 'Email us'], link: ['رابط', 'Link']
  };
  const VALUE = {
    number: ['الرقم مع رمز الدولة', '+96551234567'], social: ['اسم الحساب أو الرابط', 'topadstore'],
    email: ['البريد الإلكتروني', 'info@example.com'], url: ['الرابط', 'https://']
  };

  // أشكال الصفحة (BioPage::STYLES) — صور المعاينة images/bs/<style>.webp
  const BIO_STYLES = [['classic', 'كلاسيكي (الحالي)'], ['light', 'فاتح ناعم'], ['gradient', 'متدرّج ملوّن'], ['dark', 'داكن ذهبي'], ['minimal', 'بسيط'],
    ['glass', 'زجاجي'], ['colors', 'أزرار ملوّنة'], ['wave', 'برتقالي بموجة'], ['tiles', 'مربعات'], ['neon', 'نيون'], ['retro', 'ريترو']];
  $('bioStyles').innerHTML = BIO_STYLES.map(([v, t], i) => `<label class="psx"><input type="radio" name="biostyle" value="${v}"><img src="images/bs/${v}.webp?v=1" alt="" loading="lazy" width="300" height="600"><span>${i ? i + '. ' : ''}${esc(t)}</span></label>`).join('');

  let canEdit = true, loaded = false, dirty = false, meta = {}, b = {};
  let perks = [], shots = [], links = [];
  const lim = k => (meta.limits || {})[k] || 4;

  function msg(t, type) { $('bioMsg').textContent = t; $('bioMsg').className = 'save-msg ' + (type || ''); }
  const tg = (el, on) => { if (on !== undefined) { el.classList.toggle('on', !!on); el.setAttribute('aria-checked', !!on); } return el.classList.contains('on'); };

  /* ===== القوائم ===== */
  function drawPerks() {
    $('bioPerks').innerHTML = perks.map((p, i) => `
      <li class="bio-perk" data-i="${i}">
        <span class="bio-perk-ico">${perkIcon(p.icon)}</span>
        <select class="fi" data-k="icon" aria-label="الأيقونة">${Object.entries(PERKS).map(([k, t]) => `<option value="${k}"${k === p.icon ? ' selected' : ''}>${t}</option>`).join('')}</select>
        <div class="fld"><input class="fi" data-k="text" maxlength="30" value="${esc(p.text)}" placeholder="مثل: توصيل سريع" aria-label="النص"><small class="ferr" data-err="perks.${i}.text"></small></div>
        <input class="fi ltr" data-k="text_en" maxlength="30" value="${esc(p.text_en)}" placeholder="English" aria-label="النص بالإنجليزي">
        <button type="button" class="bio-ib danger" data-act="del" aria-label="حذف الميزة">${icon('del')}</button>
      </li>`).join('');
    $('bioPerksEmpty').hidden = perks.length > 0;
    $('bioPerkAdd').hidden = perks.length >= lim('perks') || !canEdit;
  }
  // أيقونات المزايا كما في الصفحة (مبسطة)
  function perkIcon(k) {
    const P = {
      truck: '<path d="M2.5 6.5h11v9h-11zM13.5 9.5h4l3 3v3h-7"/><circle cx="6.5" cy="17.5" r="1.8"/><circle cx="16.5" cy="17.5" r="1.8"/>',
      cash: '<rect x="2.5" y="6" width="19" height="12" rx="2.5"/><circle cx="12" cy="12" r="2.6"/>',
      shield: '<path d="M12 2.8 4.5 5.6v5.6c0 4.7 3.2 8.6 7.5 10 4.3-1.4 7.5-5.3 7.5-10V5.6z"/><path d="m8.8 12 2.2 2.2 4.3-4.4"/>',
      star: '<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/>',
      gift: '<rect x="3.5" y="8" width="17" height="4" rx="1"/><path d="M5 12v8.5h14V12M12 8v12.5"/>',
      clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
      headset: '<path d="M4 14v-2a8 8 0 0 1 16 0v2"/><rect x="3" y="13" width="4" height="7" rx="1.5"/><rect x="17" y="13" width="4" height="7" rx="1.5"/>',
      tag: '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.4"/>'
    };
    return `<svg viewBox="0 0 24 24" aria-hidden="true">${P[k] || P.star}</svg>`;
  }

  function drawShots() {
    $('bioShots').innerHTML = shots.map((p, i) => `
      <span class="bio-shot"><img src="${esc(src(p))}" alt="">
        <button type="button" class="bio-shot-x" data-shot="${i}" aria-label="إزالة الصورة">${icon('x2')}</button></span>`).join('') +
      (shots.length < lim('showcase') && canEdit ? `<button type="button" class="bio-shot add" id="bioShotAdd">${icon('plus')}<span>إضافة صورة</span></button>` : '');
  }

  function drawLinks() {
    const types = meta.types || {};
    $('bioLinks').innerHTML = links.map((l, i) => {
      const t = types[l.type] || { label: l.type, kind: 'url' };
      const [vl, vph] = VALUE[t.kind] || VALUE.url;
      const fb = (meta.fallbacks || {})[l.type];
      const autoSub = ['number', 'social', 'email'].includes(t.kind);
      return `
      <li class="bio-link${l.enabled ? '' : ' off'}" data-i="${i}">
        <div class="bio-link-head">
          <button type="button" class="bio-drag" aria-label="اسحب لتغيير الترتيب" title="اسحب لأعلى أو لأسفل لتغيير الترتيب">${icon('grip')}</button>
          <span class="bio-ico t-${esc(l.type)}">${icon(l.type)}</span>
          <b>${esc(t.label)}</b>
          <span class="bio-link-tools">
            <button type="button" class="bio-ib" data-act="up" aria-label="تحريك لأعلى"${i === 0 ? ' disabled' : ''}>${icon('up')}</button>
            <button type="button" class="bio-ib" data-act="down" aria-label="تحريك لأسفل"${i === links.length - 1 ? ' disabled' : ''}>${icon('down')}</button>
            <button type="button" class="bio-ib danger" data-act="del" aria-label="حذف الزر">${icon('del')}</button>
            <button type="button" class="tg${l.enabled ? ' on' : ''}" data-act="toggle" role="switch" aria-checked="${!!l.enabled}" aria-label="إظهار الزر"></button>
          </span>
        </div>
        <div class="form-grid">
          <div class="fld full"><label>${l.type === 'location' ? 'رابط الموقع في خرائط Google' : vl}</label>
            <input class="fi ltr" data-k="value" maxlength="300" value="${esc(l.value)}" placeholder="${esc(fb ? 'فارغ = ' + fb : vph)}">
            ${fb ? '<small class="hint">اتركه فارغاً لاستخدام القيمة من إعدادات المتجر.</small>' : `<small class="hint warn bio-novalue"${l.value ? ' hidden' : ''}>لن يظهر هذا الزر في الصفحة حتى تكتب ${l.type === 'location' ? 'الرابط' : 'القيمة'}.</small>`}
            <small class="ferr" data-err="links.${i}.value"></small></div>
          <div class="fld"><label>عنوان الزر</label><input class="fi" data-k="label" maxlength="50" value="${esc(l.label)}"><small class="ferr" data-err="links.${i}.label"></small></div>
          <div class="fld"><label>النص الصغير <span class="opt">(اختياري)</span></label><input class="fi" data-k="sub" maxlength="60" value="${esc(l.sub)}" placeholder="${autoSub ? 'فارغ = يظهر الرقم أو الحساب' : ''}"></div>
        </div>
        <details class="bio-en"><summary>English <span class="opt">(اختياري)</span></summary>
          <div class="form-grid">
            <div class="fld"><label>Button title</label><input class="fi ltr" data-k="label_en" maxlength="50" value="${esc(l.label_en)}"></div>
            <div class="fld"><label>Small text</label><input class="fi ltr" data-k="sub_en" maxlength="60" value="${esc(l.sub_en)}"></div>
          </div>
        </details>
      </li>`;
    }).join('') || '<li class="note">لا توجد أزرار. أضف زراً من الأسفل.</li>';
    $('bioLinkAdd').disabled = links.length >= lim('links') || !canEdit;
    applyReadonly();
  }

  function drawLogos() {
    const logo = b.logo || (meta.store || {}).logo || 'images/store-logo.png';
    $('bioLogoPrev').innerHTML = `<img src="${esc(src(logo))}" alt="">`;
    $('bioLogoReset').hidden = !b.logo || !canEdit;
    $('bioAppIconPrev').innerHTML = `<img src="${esc(src(b.apps_icon || logo))}" alt="">`;
    $('bioAppIconReset').hidden = !b.apps_icon || !canEdit;
  }

  function refresh() {
    const on = tg($('bioOn'));
    $('bioState').innerHTML = on
      ? '<span class="pill p-ok">تعمل</span> ضع الرابط في بايو إنستغرام'
      : '<span class="pill p-x">متوقفة</span> من يفتح الرابط ينتقل للصفحة الرئيسية';
    [['bioShopOn', 'bioShopBody'], ['bioContactOn', 'bioContactBody'], ['bioAppsOn', 'bioAppsBody']].forEach(([t, body]) => $(body).classList.toggle('off', !tg($(t))));
  }

  /* ===== التعبئة والجمع ===== */
  const FIELDS = {
    bioName: 'name', bioNameEn: 'name_en', bioTagline: 'tagline', bioTaglineEn: 'tagline_en',
    bioShopLabel: 'shop_label', bioShopLabelEn: 'shop_label_en', bioShopHint: 'shop_hint', bioShopHintEn: 'shop_hint_en', bioShopUrl: 'shop_url',
    bioContactTitle: 'contact_title', bioContactTitleEn: 'contact_title_en',
    bioAppsTitle: 'apps_title', bioAppsTitleEn: 'apps_title_en', bioAppsText: 'apps_text', bioAppsTextEn: 'apps_text_en',
    bioIos: 'ios_url', bioAndroid: 'android_url', bioFoot: 'footer_text', bioFootEn: 'footer_text_en'
  };
  const TOGGLES = { bioOn: 'enabled', bioShopOn: 'shop_enabled', bioContactOn: 'contact_enabled', bioAppsOn: 'apps_enabled' };
  const CHECKS = { bioLang: 'lang_switch', bioVerified: 'verified' };

  function fill(r) {
    meta = r; b = { ...r.bio };
    Object.entries(FIELDS).forEach(([id, k]) => { $(id).value = b[k] ?? ''; });
    Object.entries(TOGGLES).forEach(([id, k]) => tg($(id), b[k]));
    Object.entries(CHECKS).forEach(([id, k]) => { $(id).checked = !!b[k]; });
    $('bioName').placeholder = (r.store || {}).name || '';
    $('bioNameEn').placeholder = (r.store || {}).name_en || '';
    $('bioUrl').value = r.url || location.origin + '/links';
    $('bioOpen').href = '/links';
    ($('bioStyles').querySelector(`input[value="${b.style || 'classic'}"]`) || $('bioStyles').querySelector('input')).checked = true;
    perks = (b.perks || []).map(p => ({ ...p }));
    shots = [...(b.showcase || [])];
    links = (b.links || []).map(l => ({ ...l }));
    $('bioLinkType').innerHTML = Object.entries(r.types || {}).map(([k, t]) => `<option value="${k}">${esc(t.label)}</option>`).join('');
    drawPerks(); drawShots(); drawLinks(); drawLogos(); refresh();
    dirty = false;
  }

  function collect() {
    const d = { ...b };
    Object.entries(FIELDS).forEach(([id, k]) => { d[k] = $(id).value.trim(); });
    Object.entries(TOGGLES).forEach(([id, k]) => { d[k] = tg($(id)); });
    Object.entries(CHECKS).forEach(([id, k]) => { d[k] = $(id).checked; });
    d.perks = perks.map(p => ({ icon: p.icon, text: (p.text || '').trim(), text_en: (p.text_en || '').trim() }));
    d.style = $('bioStyles').querySelector('input:checked')?.value || 'classic';
    d.showcase = [...shots];
    d.links = links.map(l => ({ type: l.type, enabled: !!l.enabled, value: (l.value || '').trim(), label: (l.label || '').trim(), label_en: (l.label_en || '').trim(), sub: (l.sub || '').trim(), sub_en: (l.sub_en || '').trim() }));
    return d;
  }

  /* ===== المعاينة المباشرة ===== */
  let pTimer = null, pSeq = 0, pLang = 'ar', frameReady = false;
  const frame = $('bioFrame');
  function schedulePreview() { clearTimeout(pTimer); pTimer = setTimeout(sendPreview, 350); }
  async function sendPreview() {
    if (!frameReady) return;
    const seq = ++pSeq;
    try {
      const r = await Api.post('admin/bio/preview', collect());
      if (seq === pSeq) frame.contentWindow.postMessage({ type: 'bio-preview', config: r.config, lang: pLang }, location.origin);
    } catch (e) { /* المعاينة فقط */ }
  }
  frame.addEventListener('load', () => { frameReady = true; sendPreview(); });
  document.querySelectorAll('[data-plang]').forEach(btn => btn.addEventListener('click', () => {
    pLang = btn.dataset.plang;
    document.querySelectorAll('[data-plang]').forEach(x => x.classList.toggle('on', x === btn));
    sendPreview();
  }));

  function changed() { dirty = true; msg('لديك تغييرات غير محفوظة.'); refresh(); schedulePreview(); }

  /* ===== الأحداث ===== */
  Object.keys(TOGGLES).forEach(id => $(id).addEventListener('click', () => { if (!canEdit) return; tg($(id), !tg($(id))); changed(); }));
  form.addEventListener('input', e => {
    const row = e.target.closest('[data-i]'), k = e.target.dataset.k;
    if (row && k) {
      const list = row.closest('#bioPerks') ? perks : links;
      list[+row.dataset.i][k] = e.target.value;
      if (k === 'icon') row.querySelector('.bio-perk-ico').innerHTML = perkIcon(e.target.value);
      if (k === 'value') { const w = row.querySelector('.bio-novalue'); if (w) w.hidden = !!e.target.value.trim(); }
    }
    clearErr(e.target);
    changed();
  });
  form.addEventListener('change', e => { if (e.target.type === 'checkbox' || e.target.tagName === 'SELECT') changed(); });

  form.addEventListener('click', async e => {
    if (!canEdit) return;
    // حذف صورة
    const x = e.target.closest('[data-shot]');
    if (x) { shots.splice(+x.dataset.shot, 1); drawShots(); changed(); return; }
    if (e.target.closest('#bioShotAdd')) {
      const files = await MediaLibrary.pick({ title: 'صور المنتجات في صفحة Bio', multiple: true });
      const add = [].concat(files || []).map(f => f && f.url).filter(Boolean);
      if (add.length) { shots = shots.concat(add).slice(0, lim('showcase')); drawShots(); changed(); }
      return;
    }
    const act = e.target.closest('[data-act]');
    const row = act && act.closest('[data-i]');
    if (!row) return;
    const i = +row.dataset.i;
    if (row.closest('#bioPerks')) {
      if (act.dataset.act === 'del') { perks.splice(i, 1); drawPerks(); changed(); }
      return;
    }
    const a = act.dataset.act;
    if (a === 'toggle') links[i].enabled = !links[i].enabled;
    else if (a === 'del') links.splice(i, 1);
    else if (a === 'up' && i > 0) [links[i - 1], links[i]] = [links[i], links[i - 1]];
    else if (a === 'down' && i < links.length - 1) [links[i + 1], links[i]] = [links[i], links[i + 1]];
    drawLinks(); changed();
  });

  // ترتيب أزرار التواصل بالسحب (ماوس أو لمس): أثناء السحب تُطوى البطاقات لتظهر كلها كسطور قصيرة
  (function () {
    const ul = $('bioLinks');
    let li = null, pid = null, start = '';
    const order = () => [...ul.children].map(el => el.dataset.i).join(',');
    ul.addEventListener('pointerdown', e => {
      const h = e.target.closest('.bio-drag');
      if (!h || !canEdit || e.button > 0) return;
      e.preventDefault();
      li = h.closest('.bio-link'); pid = e.pointerId; start = order();
      ul.classList.add('sorting'); li.classList.add('dragging');
      const r = li.getBoundingClientRect();
      window.scrollBy(0, r.top + r.height / 2 - e.clientY);   // يبقى السطر تحت المؤشر بعد طي البطاقات
      try { h.setPointerCapture(pid); } catch (_) {}
    });
    ul.addEventListener('pointermove', e => {
      if (!li || e.pointerId !== pid) return;
      const y = e.clientY;
      if (y < 70) window.scrollBy(0, -12); else if (y > innerHeight - 70) window.scrollBy(0, 12);
      const next = [...ul.children].find(el => el !== li && el.getBoundingClientRect().top + el.offsetHeight / 2 > y);
      if (next) { if (next !== li.nextElementSibling) ul.insertBefore(li, next); }
      else if (ul.lastElementChild !== li) ul.appendChild(li);
    });
    const end = e => {
      if (!li || e.pointerId !== pid) return;
      const now = order();
      ul.classList.remove('sorting'); li.classList.remove('dragging');
      const moved = li; li = null;
      if (now !== start) {
        links = now.split(',').map(i => links[+i]);
        drawLinks(); changed();
        const el = ul.children[now.split(',').indexOf(moved.dataset.i)];
        if (el) { el.classList.add('moved'); el.scrollIntoView({ block: 'nearest' }); setTimeout(() => el.classList.remove('moved'), 900); }
      }
    };
    ul.addEventListener('pointerup', end);
    ul.addEventListener('pointercancel', end);
  })();

  $('bioPerkAdd').addEventListener('click', () => {
    if (!canEdit || perks.length >= lim('perks')) return;
    perks.push({ icon: 'star', text: '', text_en: '' });
    drawPerks(); changed();
    $('bioPerks').lastElementChild?.querySelector('[data-k="text"]')?.focus();
  });
  $('bioLinkAdd').addEventListener('click', () => {
    if (!canEdit || links.length >= lim('links')) return;
    const type = $('bioLinkType').value;
    const [ar, en] = LABELS[type] || LABELS.link;
    links.push({ type, enabled: true, value: '', label: ar, label_en: en, sub: '', sub_en: '' });
    drawLinks(); changed();
    $('bioLinks').lastElementChild?.querySelector('[data-k="value"]')?.focus();
  });

  $('bioLogoPick').addEventListener('click', async () => { const f = await MediaLibrary.pick({ title: 'شعار صفحة Bio' }); if (f) { b.logo = f.url; drawLogos(); changed(); } });
  $('bioLogoReset').addEventListener('click', () => { b.logo = ''; drawLogos(); changed(); });
  $('bioAppIconPick').addEventListener('click', async () => { const f = await MediaLibrary.pick({ title: 'أيقونة التطبيق' }); if (f) { b.apps_icon = f.url; drawLogos(); changed(); } });
  $('bioAppIconReset').addEventListener('click', () => { b.apps_icon = ''; drawLogos(); changed(); });

  $('bioCopy').addEventListener('click', async () => {
    try { await navigator.clipboard.writeText($('bioUrl').value); $('bioCopy').textContent = '✓ تم النسخ'; }
    catch (e) { $('bioUrl').select(); $('bioCopy').textContent = 'انسخه من الحقل'; }
    setTimeout(() => { $('bioCopy').textContent = 'نسخ الرابط'; }, 2000);
  });

  /* ===== الأخطاء والحفظ ===== */
  function clearErr(input) { const f = input.closest('.fld'); if (f) { f.classList.remove('invalid'); const er = f.querySelector('.ferr'); if (er) er.textContent = ''; } }
  function clearErrs() { form.querySelectorAll('.ferr').forEach(e => { e.textContent = ''; e.removeAttribute('data-for'); }); form.querySelectorAll('.fld.invalid').forEach(f => f.classList.remove('invalid')); }
  function showErrs(fields) {
    let first = null;
    Object.entries(fields || {}).forEach(([k, v]) => {
      const el = form.querySelector(`[data-err="${CSS.escape(k)}"]`);
      if (!el) return;
      el.textContent = [].concat(v)[0];
      const f = el.closest('.fld');
      if (f) f.classList.add('invalid'); else el.setAttribute('data-for', '1');
      const det = el.closest('details'); if (det) det.open = true;
      first = first || el;
    });
    if (first) first.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }

  form.addEventListener('submit', async e => {
    e.preventDefault();
    if (!canEdit) return;
    clearErrs();
    const btn = $('bioSave'); btn.disabled = true; msg('جارٍ الحفظ…');
    try {
      const r = await Api.put('admin/bio', collect());
      fill(r); msg('✓ ' + r.message, 'ok'); schedulePreview();
    } catch (err) {
      showErrs(err.fields);
      msg(err.fields ? 'راجع الحقول المعلّمة.' : (err.message || 'تعذّر الحفظ.'), 'err');
    } finally { btn.disabled = !canEdit; }
  });

  async function load() {
    if (loaded && dirty) return;
    msg('جارٍ التحميل…');
    try {
      fill(await Api.get('admin/bio')); loaded = true; msg('');
      if (!frame.src) frame.src = '/links?preview=1';
      else schedulePreview();
    } catch (e) { msg(e.message || 'تعذّر تحميل الإعدادات.', 'err'); }
  }

  function applyReadonly() {
    $('bioReadonly').hidden = canEdit;
    form.querySelectorAll('input:not(#bioUrl), textarea, select, button:not(#bioCopy)').forEach(el => { if (!canEdit) el.disabled = true; });
  }
  function applyRole(admin) { canEdit = admin.role !== 'staff'; if (loaded) { drawPerks(); drawShots(); drawLinks(); drawLogos(); } applyReadonly(); }
  if (window.AdminMe) applyRole(window.AdminMe);
  document.addEventListener('admin:ready', e => applyRole(e.detail));
  document.addEventListener('dash:view', e => { if (e.detail === 'bio') load(); });
  // فتح مباشر من الرابط (dashboard#bio): حدث dash:view سبق تحميل هذا الملف
  if (location.hash.slice(1).split('/')[0] === 'bio') load();
  window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
})();
