// لوحة التحكم: التنقل بين الصفحات، الوضع الليلي، والإعدادات (الطلبات والرئيسية في ملفاتها)
(function () {
  const $ = id => document.getElementById(id);
  // اسم المتجر وشعاره في القائمة الجانبية وعنوان الصفحة
  if (typeof Api !== 'undefined') Api.get('site').then(d => {
    const st = d.store;
    window.StoreName = st.name;
    $('dStoreName').textContent = st.name;
    if (st.logo) { $('dLogoMark').innerHTML = `<img src="${String(st.logo).replace(/"/g, '')}" alt="">`; $('dLogoMark').classList.add('has-img'); }
    else $('dLogoMark').textContent = (st.name || 'م').trim().charAt(0);
    document.title = document.title.replace('متجري', st.name);
  }).catch(() => {});

  // ===== التنقل بين الصفحات =====
  const TITLES = { home: 'الرئيسية', popup: 'إعلانات popup', orders: 'الطلبات', products: 'المنتجات', categories: 'الأقسام', customers: 'العملاء', deleted: 'الحسابات المحذوفة', custinfo: 'معلومات العميل', reviews: 'التقييمات', questions: 'أسئلة المنتجات', returns: 'الإرجاع والاستبدال', appmanage: 'التطبيق: تحكم وإحصاءات', coupons: 'الكوبونات والعروض', tracking: 'تتبع نشاط العملاء', payments: 'بوابات الدفع', notifications: 'الإشعارات', apppush: 'إشعارات التطبيق', backups: 'النسخ الاحتياطي', pages: 'الصفحات والفوتر', seo: 'SEO ومحركات البحث', storefront: 'واجهة المتجر', brands: 'العلامات التجارية', fitdevices: 'أنواع الأجهزة', media: 'الوسائط', bio: 'صفحة Bio', changelog: 'سجل التحديثات', settings: 'الإعدادات', pos: 'نقطة البيع' };
  function closeSide() { $('side').classList.remove('open'); $('shade').classList.remove('on'); document.documentElement.classList.remove('side-open'); }
  function view(v, el) {
    if (window.PosDevice && v !== 'pos') { location.replace('#pos/sell'); return; }   // جهاز الكاشير: نقطة البيع فقط
    document.querySelectorAll('.view').forEach(s => { s.hidden = s.id !== v; });
    document.querySelectorAll('.nav').forEach(n => n.classList.toggle('on', el && el.classList.contains('nav') ? n === el : (v !== 'soon' && n.dataset.v === v && !n.dataset.go)));
    const title = v === 'soon' ? (el && el.dataset.title) || 'قريباً' : TITLES[v];
    $('ttl').textContent = title;
    if (v === 'soon') $('soonTitle').textContent = title + ' · قريباً';
    if (v === 'settings') loadSettings();
    document.dispatchEvent(new CustomEvent('dash:view', { detail: v }));
    closeSide();
    history.replaceState(null, '', v === 'home' || v === 'soon' ? location.pathname : '#' + v);
    window.scrollTo(0, 0);
  }
  window.DashView = view;   // تستخدمه نقطة البيع (dashboard-pos.js)
  document.addEventListener('click', e => {
    const b = e.target.closest('[data-v]');
    if (b && !b.closest('.pz')) {   // عناصر نقطة البيع لها data-v خاص بها
      view(b.dataset.v, b.classList.contains('nav') ? b : null);
      // اختصار لقسم داخل الصفحة (مثل الشحن داخل الإعدادات، والبنر داخل واجهة المتجر)
      if (b.dataset.go) setTimeout(() => document.getElementById(b.dataset.go)?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 350);
    }
  });
  $('burger').addEventListener('click', () => { $('side').classList.add('open'); $('shade').classList.add('on'); document.documentElement.classList.add('side-open'); $('side').scrollTop = Math.max(0, ($('side').querySelector('.nav.on')?.offsetTop || 0) - 120); });
  $('shade').addEventListener('click', closeSide);
  document.addEventListener('keydown', e => { if (e.key === 'Escape') closeSide(); });

  // البحث العام في الشريط العلوي يفتح صفحة الطلبات
  $('gsearch').addEventListener('keydown', e => {
    if (e.key !== 'Enter') return;
    view('orders');
    document.dispatchEvent(new CustomEvent('orders:search', { detail: $('gsearch').value.trim() }));
  });

  // الوضع الليلي
  const root = document.documentElement;
  try { const t = localStorage.getItem('admin-theme'); if (t) root.dataset.theme = t; } catch (e) {}
  $('themeBtn').addEventListener('click', () => {
    const dark = root.dataset.theme === 'dark' || (!root.dataset.theme && matchMedia('(prefers-color-scheme: dark)').matches);
    root.dataset.theme = dark ? 'light' : 'dark';
    try { localStorage.setItem('admin-theme', root.dataset.theme); } catch (e) {}
  });

  // ===== الإعدادات =====
  const sForm = $('settingsForm');
  const toggles = [...sForm.querySelectorAll('.tg[data-key]')];
  let canEdit = true, settingsLoaded = false;

  const setToggle = (btn, on) => { btn.classList.toggle('on', on); btn.setAttribute('aria-checked', on); };
  const isOn = btn => btn.getAttribute('aria-checked') === 'true';
  function updateWarn() { $('accountsWarn').hidden = toggles.filter(t => ['login_enabled', 'register_enabled'].includes(t.dataset.key)).some(isOn); }
  function settingsMsg(text, type) { const m = $('settingsMsg'); m.textContent = text; m.className = 'save-msg ' + (type || ''); }

  toggles.forEach(btn => btn.addEventListener('click', () => {
    if (!canEdit) return;
    setToggle(btn, !isOn(btn));
    updateWarn();
    settingsMsg('لديك تغييرات غير محفوظة.');
  }));
  sForm.addEventListener('input', e => {
    if (e.target.id === 'mTestTo') return;   // بريد الرسالة التجريبية ليس إعداداً
    e.target.closest('.fld')?.classList.remove('invalid');
    settingsMsg('لديك تغييرات غير محفوظة.');
  });

  // ===== حالة المتجر والشحن =====
  const stToggles = [...sForm.querySelectorAll('.tg[data-st]')];
  const featToggles = [...sForm.querySelectorAll('.tg[data-feat]')];
  featToggles.forEach(btn => btn.addEventListener('click', () => { if (!canEdit) return; setToggle(btn, !isOn(btn)); settingsMsg('لديك تغييرات غير محفوظة.'); }));
  function fillFeatures(f) {
    if (!f) return;
    featToggles.forEach(btn => setToggle(btn, f[btn.dataset.feat] !== false));
    $('lowMax').value = f.low_stock_max || 5;
    const n = f.waiting_alerts || 0;
    $('bisCount').textContent = n ? `بانتظار الإشعار الآن: ${n === 1 ? 'عميل واحد' : n === 2 ? 'عميلان' : n <= 10 ? n + ' عملاء' : n + ' عميلاً'}` : '';
  }
  const shToggles = [...sForm.querySelectorAll('.tg[data-sh]')];
  let countryNames = {};
  const fmt3 = v => v === null || v === undefined || v === '' ? '' : Number(v);
  function updateStatus() {
    const site = isOn(sForm.querySelector('[data-st="site_enabled"]')), buy = isOn(sForm.querySelector('[data-st="purchase_enabled"]'));
    $('stSiteMsgBox').hidden = site;
    $('stBuyMsgBox').hidden = buy;
    $('stWarn').hidden = site;
  }
  // صف دولة: تفعيل + أول كيلو + كل كيلو إضافي + المدة + مجاني فوق
  function countryRow(code, c) {
    return `<div class="sh-country" data-country="${code}">
      <div class="sh-head"><span class="sh-flag">${typeof flagSVG === 'function' ? flagSVG(code) : ''}</span><b id="lblSh${code}">${countryNames[code] || code}</b>
        <button type="button" class="tg${c.enabled ? ' on' : ''}" role="switch" aria-checked="${!!c.enabled}" aria-labelledby="lblSh${code}" data-shcountry="${code}"></button></div>
      <div class="sh-body sh-grid"${c.enabled ? '' : ' hidden'}>
        <div class="fld"><label for="shF${code}">أول كيلو (د.ك)</label><input class="fi ltr" id="shF${code}" type="number" min="0" step="0.001" inputmode="decimal" name="shipping.countries.${code}.first_kg" value="${fmt3(c.first_kg)}"><small class="ferr"></small></div>
        <div class="fld"><label for="shP${code}">كل كيلو إضافي (د.ك)</label><input class="fi ltr" id="shP${code}" type="number" min="0" step="0.001" inputmode="decimal" name="shipping.countries.${code}.per_kg" value="${fmt3(c.per_kg)}"><small class="ferr"></small></div>
        <div class="fld"><label for="shE${code}">مدة التوصيل</label><input class="fi" id="shE${code}" maxlength="60" name="shipping.countries.${code}.eta" value="${(c.eta || '').replace(/"/g, '&quot;')}" placeholder="خلال 3-5 أيام عمل"><small class="ferr"></small></div>
        <div class="fld"><label for="shR${code}">مجاني فوق (د.ك)</label><input class="fi ltr" id="shR${code}" type="number" min="0" step="0.001" inputmode="decimal" name="shipping.countries.${code}.free_over" value="${fmt3(c.free_over)}" placeholder="بدون"><small class="ferr"></small></div>
        <div class="fld"><label for="shM${code}">الحد الأدنى للطلب (د.ك)</label><input class="fi ltr" id="shM${code}" type="number" min="0" step="0.001" inputmode="decimal" name="shipping.countries.${code}.min_order" value="${fmt3(c.min_order)}" placeholder="بدون"><small class="ferr"></small></div>
        <div class="fld sh-cost"><label for="shC${code}">🚚 أجرة شركة الشحن عليك (د.ك)</label><input class="fi ltr" id="shC${code}" type="number" min="0" step="0.001" inputmode="decimal" name="shipping.countries.${code}.carrier_cost" value="${fmt3(c.carrier_cost)}" placeholder="غير محسوبة"><small class="hint">لكل طلب لهذه الدولة — لا تظهر للعميل، تنخصم من الأرباح.</small><small class="ferr"></small></div>
        <p class="sh-example" data-example="${code}"></p>
      </div>
    </div>`;
  }
  // مثال حي: كم يدفع العميل لطلب وزنه 1 و 2.5 و 5 كجم
  function updateExamples() {
    sForm.querySelectorAll('[data-example]').forEach(p => {
      const code = p.dataset.example;
      const f = parseFloat(sForm.querySelector(`[name="shipping.countries.${code}.first_kg"]`).value) || 0;
      const k = parseFloat(sForm.querySelector(`[name="shipping.countries.${code}.per_kg"]`).value) || 0;
      const price = w => (f + Math.max(0, Math.ceil(w) - 1) * k).toFixed(3);
      p.textContent = `مثال: 1 كجم = ${price(1)} د.ك · 2.5 كجم = ${price(2.5)} د.ك · 5 كجم = ${price(5)} د.ك`;
    });
  }
  function fillShipping(sh) {
    setToggle(sForm.querySelector('[data-sh="kw.enabled"]'), !!sh.kw.enabled);
    sForm.querySelector('.sh-kw .sh-body').hidden = !sh.kw.enabled;
    sForm.querySelector('[data-shc="kw.express_enabled"]').checked = !!sh.kw.express_enabled;
    sForm.querySelector('[data-shc="kw.standard_enabled"]').checked = !!sh.kw.standard_enabled;
    $('shKwExP').value = fmt3(sh.kw.express_price); $('shKwExE').value = sh.kw.express_eta || '';
    $('shKwStP').value = fmt3(sh.kw.standard_price); $('shKwStE').value = sh.kw.standard_eta || '';
    $('shKwFree').value = fmt3(sh.kw.free_over);
    $('shKwMin').value = fmt3(sh.kw.min_order);
    $('shKwCourier').value = sh.kw.courier_cost === undefined ? '3.000' : fmt3(sh.kw.courier_cost);
    $('shDefW').value = fmt3(sh.default_weight_kg);
    $('shCountries').innerHTML = Object.keys(countryNames).filter(c => c !== 'KW').map(c => countryRow(c, sh.countries[c] || { enabled: false, first_kg: 4, per_kg: 1, eta: '' })).join('');
    sForm.querySelector('.sh-kw .sh-flag').innerHTML = typeof flagSVG === 'function' ? flagSVG('KW') : '';
    updateExamples();
  }
  function shippingPayload() {
    const num = v => v === '' ? null : Number(v);
    const countries = {};
    sForm.querySelectorAll('[data-country]').forEach(row => {
      const c = row.dataset.country, v = n => row.querySelector(`[name="shipping.countries.${c}.${n}"]`).value;
      countries[c] = { enabled: isOn(row.querySelector('[data-shcountry]')), first_kg: num(v('first_kg')), per_kg: num(v('per_kg')), eta: v('eta').trim(), free_over: num(v('free_over')), min_order: num(v('min_order')), carrier_cost: num(v('carrier_cost')) };
    });
    return {
      default_weight_kg: num($('shDefW').value) ?? 0.5,
      kw: {
        enabled: isOn(sForm.querySelector('[data-sh="kw.enabled"]')),
        express_enabled: sForm.querySelector('[data-shc="kw.express_enabled"]').checked, express_price: num($('shKwExP').value) ?? 0, express_eta: $('shKwExE').value.trim(),
        standard_enabled: sForm.querySelector('[data-shc="kw.standard_enabled"]').checked, standard_price: num($('shKwStP').value) ?? 0, standard_eta: $('shKwStE').value.trim(),
        free_over: num($('shKwFree').value),
        min_order: num($('shKwMin').value),
        courier_cost: num($('shKwCourier').value)
      },
      countries
    };
  }
  stToggles.forEach(btn => btn.addEventListener('click', () => { if (!canEdit) return; setToggle(btn, !isOn(btn)); updateStatus(); settingsMsg('لديك تغييرات غير محفوظة.'); }));
  shToggles.forEach(btn => btn.addEventListener('click', () => {
    if (!canEdit) return;
    setToggle(btn, !isOn(btn));
    sForm.querySelector('.sh-kw .sh-body').hidden = !isOn(btn);
    settingsMsg('لديك تغييرات غير محفوظة.');
  }));
  $('shCountries').addEventListener('click', e => {
    const btn = e.target.closest('[data-shcountry]');
    if (!btn || !canEdit) return;
    setToggle(btn, !isOn(btn));
    btn.closest('.sh-country').querySelector('.sh-body').hidden = !isOn(btn);
    settingsMsg('لديك تغييرات غير محفوظة.');
  });
  $('shCountries').addEventListener('input', updateExamples);

  // ===== أوقات عمل التوصيل =====
  const dhLabel = hm => { const [h, m] = (hm || '0:0').split(':').map(Number); return `${h % 12 || 12}:${String(m).padStart(2, '0')} ${h < 12 ? 'ص' : 'م'}`; };
  const dhMin = hm => { const [h, m] = (hm || '0:0').split(':').map(Number); return h * 60 + m; };
  function dhNowKw() { const p = Object.fromEntries(new Intl.DateTimeFormat('en-GB', { timeZone: 'Asia/Kuwait', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(new Date()).map(x => [x.type, x.value])); return `${p.hour}:${p.minute}`; }
  function dhPreview() {
    const on = isOn($('dhEnabled'));
    $('dhBody').hidden = !on;
    const f = $('dhFrom').value, t = $('dhTo').value, now = dhNowKw();
    const fm = dhMin(f), tm = dhMin(t), n = dhMin(now);
    const inside = fm !== tm && (fm < tm ? n >= fm && n < tm : n >= fm || n < tm);
    $('dhNow').textContent = !on ? 'متوقف — لا يظهر أي تنبيه.' : `الآن ${dhLabel(now)} بتوقيت الكويت: التنبيه ${inside ? 'ظاهر للعملاء' : 'مخفي (داخل أوقات العمل)'}. يظهر من ${dhLabel(f)} إلى ${dhLabel(t)}.`;
    $('dhPrev').textContent = on ? '🕒 ' + $('dhMsg').value.replaceAll('{from}', dhLabel(f)).replaceAll('{to}', dhLabel(t)) : '';
  }
  function fillDh(d, names) {
    if (!d) return;
    setToggle($('dhEnabled'), !!d.enabled);
    $('dhFrom').value = d.from || '23:00'; $('dhTo').value = d.to || '14:00';
    $('dhMsg').value = d.message || '';
    $('dhCart').checked = d.show_cart !== false; $('dhCheckout').checked = d.show_checkout !== false;
    const sel = d.countries || [];
    $('dhCountries').innerHTML = Object.entries(names || countryNames || {}).map(([c, n]) => `<label class="chk-row"><input type="checkbox" value="${c}"${sel.includes(c) ? ' checked' : ''}> ${n}</label>`).join('');
    applyReadonly();
    dhPreview();
  }
  $('dhEnabled').addEventListener('click', () => { if (!canEdit) return; setToggle($('dhEnabled'), !isOn($('dhEnabled'))); dhPreview(); settingsMsg('لديك تغييرات غير محفوظة.'); });
  $('dhCard').addEventListener('input', dhPreview);
  const dhPayload = () => ({
    enabled: isOn($('dhEnabled')), from: $('dhFrom').value, to: $('dhTo').value, message: $('dhMsg').value.trim(),
    countries: [...$('dhCountries').querySelectorAll(':checked')].map(i => i.value),
    show_cart: $('dhCart').checked, show_checkout: $('dhCheckout').checked
  });

  // ===== الاستلام من المحل =====
  function fillPickup(p, names) {
    if (!p) return;
    setToggle($('pkEnabled'), !!p.enabled);
    $('pkBody').hidden = !p.enabled;
    $('pkTitle').value = p.title || ''; $('pkHours').value = p.hours || ''; $('pkAddress').value = p.address || '';
    $('pkMap').value = p.map_url || ''; $('pkNote').value = p.note || '';
    const sel = p.countries || ['KW'];
    $('pkCountries').innerHTML = Object.entries(names || countryNames || {}).map(([c, n]) => `<label class="chk-row"><input type="checkbox" value="${c}"${sel.includes(c) ? ' checked' : ''}> ${n}</label>`).join('');
  }
  $('pkEnabled').addEventListener('click', () => { if (!canEdit) return; setToggle($('pkEnabled'), !isOn($('pkEnabled'))); $('pkBody').hidden = !isOn($('pkEnabled')); settingsMsg('لديك تغييرات غير محفوظة.'); });
  const pkPayload = () => ({
    enabled: isOn($('pkEnabled')), title: $('pkTitle').value.trim(), hours: $('pkHours').value.trim(), address: $('pkAddress').value.trim(),
    map_url: $('pkMap').value.trim(), note: $('pkNote').value.trim(), countries: [...$('pkCountries').querySelectorAll(':checked')].map(i => i.value)
  });

  function fillSettings({ store, customer_accounts: acc, store_status: st, shipping, country_names: names }) {
    $('sNameAr').value = store.name_ar || '';
    $('sNameEn').value = store.name_en || '';
    $('sEmail').value = store.email || '';
    $('sPhone').value = store.phone || '';
    drawLogo(store);
    toggles.forEach(btn => setToggle(btn, !!acc[btn.dataset.key]));
    updateWarn();
    if (st) {
      stToggles.forEach(btn => setToggle(btn, !!st[btn.dataset.st]));
      $('stSiteMsg').value = st.site_message || '';
      $('stBuyMsg').value = st.purchase_message || '';
      updateStatus();
    }
    if (shipping) { countryNames = names || countryNames; fillShipping(shipping); }
    fillDh(arguments[0].delivery_hours, names);
    fillPickup(arguments[0].pickup, names);
    fillFeatures(arguments[0].features);
    if (arguments[0].mail) fillMail(arguments[0].mail);
    applyReadonly();
  }

  // ===== شعار المتجر =====
  function drawLogo(store) {
    $('sLogoPrev').innerHTML = store.logo ? `<img src="${String(store.logo).replace(/"/g, '')}?t=${Date.now()}" alt="شعار المتجر">` : '<b>لا يوجد شعار</b>';
    $('sLogoReset').hidden = !String(store.logo || '').startsWith('uploads/');
  }
  function logoMsg(t, type) { $('sLogoMsg').textContent = t; $('sLogoMsg').className = 'save-msg ' + (type || ''); }
  $('sLogoUp').addEventListener('click', () => { if (canEdit) $('sLogoFile').click(); });
  $('sLogoFile').addEventListener('change', async () => {
    const f = $('sLogoFile').files[0];
    if (!f) return;
    const fd = new FormData(); fd.append('file', f);
    $('sLogoUp').disabled = true; logoMsg('جارٍ الرفع…');
    try { const r = await Api.upload('admin/settings/logo', fd); drawLogo(r.store); logoMsg('✓ ' + r.message, 'ok'); }
    catch (e) { logoMsg(e.fields?.file ? [].concat(e.fields.file)[0] : e.message, 'err'); }
    finally { $('sLogoUp').disabled = !canEdit; $('sLogoFile').value = ''; }
  });
  $('sLogoReset').addEventListener('click', async () => {
    if (!canEdit || !confirm('الرجوع للشعار الافتراضي؟')) return;
    try { const r = await Api.del('admin/settings/logo'); drawLogo(r.store); logoMsg('✓ ' + r.message, 'ok'); } catch (e) { logoMsg(e.message, 'err'); }
  });

  async function loadSettings() {
    if (settingsLoaded) return;
    settingsMsg('جارٍ التحميل…');
    try {
      fillSettings(await Api.get('admin/settings'));
      settingsLoaded = true;
      settingsMsg('');
    } catch (err) { settingsMsg(err.message, 'err'); }
  }

  sForm.addEventListener('submit', async e => {
    e.preventDefault();
    if (!canEdit) return;
    sForm.querySelectorAll('.fld.invalid').forEach(f => f.classList.remove('invalid'));
    const payload = {
      store: { name_ar: $('sNameAr').value.trim(), name_en: $('sNameEn').value.trim(), email: $('sEmail').value.trim(), phone: $('sPhone').value.trim() },
      customer_accounts: Object.fromEntries(toggles.map(b => [b.dataset.key, isOn(b)])),
      store_status: { ...Object.fromEntries(stToggles.map(b => [b.dataset.st, isOn(b)])), site_message: $('stSiteMsg').value.trim(), purchase_message: $('stBuyMsg').value.trim() },
      features: { ...Object.fromEntries(featToggles.map(b => [b.dataset.feat, isOn(b)])), low_stock_max: Math.max(1, Math.min(20, parseInt($('lowMax').value, 10) || 5)) },
      shipping: shippingPayload(),
      delivery_hours: dhPayload(),
      pickup: pkPayload(),
      mail: { host: $('mHost').value.trim(), port: $('mPort').value ? Number($('mPort').value) : null, encryption: $('mEnc').value, username: $('mUser').value.trim(), password: $('mPass').value, from_address: $('mFrom').value.trim(), from_name: $('mFromName').value.trim() }
    };
    $('shErr').hidden = true;
    const btn = $('settingsSave');
    btn.disabled = true;
    settingsMsg('جارٍ الحفظ…');
    try {
      const r = await AskOwnerPass(p => Api.put('admin/settings', { ...payload, ...p }), 'تغيير إعدادات البريد');
      if (!r) { settingsMsg('لم يُحفظ شيء: تغيير إعدادات البريد يحتاج كلمة مرورك.', 'err'); return; }
      fillSettings(r);
      settingsMsg('✓ ' + r.message, 'ok');
    } catch (err) {
      // إظهار الخطأ تحت الحقل نفسه
      Object.entries(err.fields || {}).forEach(([name, msgs]) => {
        if (name === 'shipping' || name === 'shipping.kw.standard_enabled') { $('shErr').hidden = false; $('shErr').textContent = '⚠ ' + msgs[0]; return; }
        const fld = sForm.querySelector(`[name="${name}"]`)?.closest('.fld');
        if (fld) { fld.classList.add('invalid'); fld.querySelector('.ferr').textContent = msgs[0]; }
      });
      sForm.querySelector('.fld.invalid .fi')?.focus();
      settingsMsg(err.message, 'err');
    } finally { btn.disabled = false; }
  });

  // ===== كلمة مرور المالك لتعديل حساس (ربط البريد وواتساب) =====
  // run({}) يرسل الطلب، وإذا طلب الخادم كلمة المرور نسألها ونعيده مع current_password. يرجع null إذا ألغى المالك
  const passDlg = document.createElement('dialog');
  passDlg.className = 'dlg dlg-sm';
  passDlg.innerHTML = `<form method="dialog" novalidate><div class="dlg-head"><h3></h3></div>
    <div class="dlg-body"><p>اكتب كلمة مرور دخولك للوحة التحكم للتأكيد.</p>
      <div class="fld"><label for="ownPass">كلمة المرور</label><input class="fi" id="ownPass" type="password" autocomplete="current-password" dir="ltr"><small class="ferr"></small></div></div>
    <div class="dlg-foot"><button type="button" class="btn o" data-no>إلغاء</button><button type="submit" class="btn">تأكيد</button></div></form>`;
  document.body.appendChild(passDlg);
  function askPass(title, error) {
    return new Promise(res => {
      const inp = passDlg.querySelector('#ownPass'), fld = inp.closest('.fld');
      passDlg.querySelector('h3').textContent = title;
      inp.value = '';
      const err = t => { fld.classList.toggle('invalid', !!t); fld.querySelector('.ferr').textContent = t || ''; };
      err(error);
      const done = v => { inp.value = ''; passDlg.close(); res(v); };
      passDlg.querySelector('form').onsubmit = e => { e.preventDefault(); if (inp.value) done(inp.value); else { err('اكتب كلمة المرور.'); inp.focus(); } };
      passDlg.querySelector('[data-no]').onclick = () => done(null);
      passDlg.oncancel = e => { e.preventDefault(); done(null); };
      passDlg.showModal();
      inp.focus();
    });
  }
  window.AskOwnerPass = async function (run, title) {
    let extra = {}, error = '';
    for (;;) {
      try { return await run(extra); }
      catch (err) {
        if (err.code !== 'password_required' && err.code !== 'password_wrong') throw err;
        error = err.code === 'password_wrong' ? err.message : '';
      }
      const p = await askPass(title, error);
      if (p === null) return null;
      extra = { current_password: p };
    }
  };

  // ===== البريد الإلكتروني =====
  function fillMail(m) {
    $('mHost').value = m.host || ''; $('mPort').value = m.port || ''; $('mEnc').value = m.encryption || 'tls';
    $('mUser').value = m.username || ''; $('mPass').value = ''; $('mFrom').value = m.from_address || ''; $('mFromName').value = m.from_name || '';
    $('mPass').placeholder = m.has_password ? '•••••••• (محفوظة، اتركها فارغة بدون تغيير)' : '';
    $('mailWarn').hidden = !!(m.host && m.from_address);
  }
  $('mEnc').addEventListener('change', () => { if (!$('mPort').value || ['587', '465', '25'].includes($('mPort').value)) $('mPort').value = $('mEnc').value === 'ssl' ? 465 : $('mEnc').value === 'tls' ? 587 : 25; });
  $('mTestBtn').addEventListener('click', async () => {
    const btn = $('mTestBtn'), m = $('mTestMsg');
    btn.disabled = true; m.textContent = 'جارٍ الإرسال…'; m.className = 'save-msg';
    try { const r = await Api.post('admin/settings/test-mail', { to: $('mTestTo').value.trim() }); m.textContent = '✓ ' + r.message; m.className = 'save-msg ok'; }
    catch (err) { m.textContent = err.message; m.className = 'save-msg err'; }
    finally { btn.disabled = false; }
  });

  function applyReadonly() { sForm.querySelectorAll('input, textarea, select, .tg, #mTestBtn').forEach(el => { el.disabled = !canEdit; }); }

  // صفحة الدخول التي دخل منها المدير على هذا الجهاز (قد تكون رابطاً سرياً)، وإلا الصفحة الرئيسية
  function loginUrl() { try { return localStorage.getItem('mj-admin-gate') || '/'; } catch (e) { return '/'; } }
  window.AdminLoginUrl = loginUrl;

  // ===== التحقق من تسجيل دخول المدير =====
  const ROLES = { owner: 'المالك', manager: 'مدير', staff: 'موظف' };
  Api.get('admin/auth/me')
    .then(({ admin, lock, pos_device }) => {
      window.PosDevice = !!pos_device;   // جهاز الكاشير: نقطة البيع فقط
      if (pos_device && !location.hash.startsWith('#pos')) location.replace('#pos/sell');
      window.AdminLockState = lock || null;   // قفل اللوحة عند عدم الاستخدام (dashboard-lock.js)
      if (lock && lock.locked) root.classList.add('dash-locked');   // لا تظهر البيانات قبل رمز PIN
      $('meName').textContent = admin.name;
      $('meSub').textContent = `${admin.role_ar || ROLES[admin.role] || admin.role} · ${admin.username || admin.email}`;
      $('meAv').textContent = admin.name.trim().charAt(0) || 'م';
      $('helloName').textContent = admin.name;
      // الموظف يرى الإعدادات بدون تعديل
      canEdit = admin.role !== 'staff';
      $('settingsReadonly').hidden = canEdit;
      $('settingsSave').hidden = !canEdit;
      applyReadonly();
      root.classList.remove('auth-pending');
      window.AdminMe = admin;
      try { sessionStorage.removeItem('mj-after-login'); } catch (e) { /* */ }
      checkSystem(admin);
      // ننتظر تحميل كل ملفات اللوحة حتى لا يفوت الحدث ملفاً تأخر تحميله (فتختفي أزرار مثل «إشعارات التطبيق»)
      const ready = () => document.dispatchEvent(new CustomEvent('admin:ready', { detail: admin }));
      if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready, { once: true }); else ready();
    })
    .catch(() => {
      // رابط من البريد (مثل #backups/<نسخة>): نرجع له بعد تسجيل الدخول في نفس التبويب
      try { if (location.hash.length > 1) sessionStorage.setItem('mj-after-login', JSON.stringify({ h: location.hash, t: Date.now() })); } catch (e) { /* */ }
      location.replace(loginUrl());
    });

  // ===== تحديث قاعدة البيانات بعد رفع نسخة جديدة =====
  async function checkSystem(admin) {
    try {
      const r = await Api.get('admin/system/status');
      if (!r.pending.length) return;
      $('sysBar').hidden = false;
      if (admin.role !== 'owner') {
        $('sysBtn').hidden = true;
        $('sysText').textContent = 'رفعت نسخة جديدة من المتجر وتحتاج قاعدة البيانات إلى تحديث. اطلب من مالك المتجر الدخول والضغط على «تحديث الآن».';
      }
    } catch (e) { /* */ }
  }
  $('sysBtn').addEventListener('click', async () => {
    const btn = $('sysBtn');
    btn.disabled = true;
    btn.textContent = 'جارٍ التحديث…';
    try {
      const r = await Api.post('admin/system/migrate');
      $('sysBar').classList.add('ok');
      $('sysBar').querySelector('b').textContent = '✓ ' + r.message;
      $('sysText').textContent = 'سيتم تحديث الصفحة الآن…';
      btn.hidden = true;
      setTimeout(() => location.reload(), 1200);
    } catch (e) {
      $('sysText').textContent = e.message;
      btn.disabled = false;
      btn.textContent = 'حاول مرة أخرى';
    }
  });

  $('logoutBtn').addEventListener('click', async () => {
    try {
      await Api.post('admin/auth/logout');
    } catch (e) {
      // حتى لو فشل الطلب نرجع لصفحة الدخول
    } finally {
      location.replace(loginUrl());
    }
  });

  // فتح صفحة مباشرة من الرابط، مثل dashboard.html#categories
  const fromHash = () => {
    const [v, sub] = location.hash.slice(1).split('/');
    if (window.PosDevice && v !== 'pos') { location.replace('#pos/sell'); return; }   // جهاز الكاشير
    if (!TITLES[v] || v === 'pos') return;   // روابط #pos/… يتولاها dashboard-pos.js
    if ($(v).hidden) view(v, document.querySelector(`.nav[data-v="${v}"]`));
    // رابط مباشر لعنصر داخل الصفحة، مثل dashboard.html#orders/15
    if (sub) { history.replaceState(null, '', '#' + v + '/' + sub); document.dispatchEvent(new CustomEvent('dash:open', { detail: { view: v, id: sub } })); }
  };
  window.addEventListener('hashchange', fromHash);
  try {
    const back = JSON.parse(sessionStorage.getItem('mj-after-login') || 'null');
    if (back && !location.hash && Date.now() - back.t < 30 * 60 * 1000) history.replaceState(null, '', back.h);
  } catch (e) { /* */ }
  fromHash();
})();
