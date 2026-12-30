// صفحة الحساب: الدخول وإنشاء الحساب، ثم لوحة العميل (طلباتي، عناويني، معلومات الحساب، كلمة المرور، حذف الحساب)
(function () {
  const $ = id => document.getElementById(id);
  const app = $('acctApp'), card = document.querySelector('.account-card');
  if (!app || typeof Api === 'undefined') return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const kwd = n => `${Number(n).toFixed(3)} د.ك`;
  const dateAr = d => { try { return new Date(String(d).replace(' ', 'T')).toLocaleDateString('ar-KW', { year: 'numeric', month: 'long', day: 'numeric' }); } catch (e) { return d; } };
  const box = card?.querySelector('.auth-box');
  let me = null, addresses = [], editingAddr = null;

  // ===== رسائل الروابط القادمة من البريد =====
  const q = new URLSearchParams(location.search);
  function banner(html, type = 'ok') { const b = $('acBanner'); b.innerHTML = html; b.className = 'acct-banner ' + type; b.hidden = false; }
  window.AccountUI.toast = t => banner(esc(t));
  function cleanUrl() { history.replaceState(null, '', location.pathname + location.hash); }

  // ===== التبديل بين الدخول ولوحة العميل =====
  function showAuth() {
    me = null;
    $('acLoading').hidden = true;
    app.hidden = true;
    if (card) card.hidden = false;
    if (q.get('verify') === 'expired' && box) {
      CustomerAuth.verifyPanel(box, q.get('email') || '', false);
      const h = box.querySelector('.auth-panel h3'); if (h) h.textContent = 'انتهت صلاحية رابط التفعيل';
      cleanUrl();
    } else if (q.get('verify') === 'invalid' && box) {
      const m = box.querySelector('.auth-form[data-form="login"] .form-msg');
      m.textContent = 'رابط التفعيل غير صالح. سجّل دخولك لنرسل لك رابطاً جديداً.'; m.className = 'form-msg show bad';
      cleanUrl();
    } else if (q.get('verified') === '1' && box) {
      // رابط تفعيل البريد لا يسجّل الدخول تلقائياً: رسالة النجاح فوق تسجيل الدخول
      const lf = box.querySelector('.auth-form[data-form="login"]');
      if (lf) { const m = document.createElement('p'); m.className = 'form-msg show ok'; m.textContent = '✓ تم تفعيل حسابك بنجاح.'; lf.prepend(m); }
      cleanUrl();
    } else if (q.get('reset') === '1' && box) {
      CustomerAuth.resetPanel(box);
      cleanUrl();
    } else if (q.get('reset') === 'invalid' && box) {
      CustomerAuth.forgotPanel(box);
      const p = box.querySelector('.auth-panel > p'); if (p) p.innerHTML = '<b class="bad-text">انتهت صلاحية الرابط أو استُخدم من قبل.</b> اطلب رابطاً جديداً.';
      cleanUrl();
    }
  }
  function showApp(c) {
    me = c;
    $('acLoading').hidden = true;
    if (card) card.hidden = true;
    app.hidden = false;
    $('acName').textContent = c.name;
    $('acEmail').textContent = c.email;
    $('acAv').textContent = (c.name || 'م').trim().charAt(0);
    document.title = `حسابي | ${(window.StoreSite && StoreSite.store.name) || 'متجري'}`;
    if (q.get('verified') === '1') { banner('<b>✓ تم تفعيل حسابك بنجاح.</b> أهلاً بك! تستطيع الآن الطلب ومتابعة طلباتك وحفظ عناوينك.'); cleanUrl(); }
    route();
  }
  document.addEventListener('customer:login', e => { showApp(e.detail); window.scrollTo(0, 0); });

  // ===== القائمة الجانبية =====
  const TABS = ['orders', 'addresses', 'profile', 'password', 'delete'];
  function route() {
    if (!me) return;
    let tab = location.hash.slice(1);
    if (!TABS.includes(tab)) tab = 'orders';
    app.querySelectorAll('.acct-nav a').forEach(a => a.classList.toggle('on', a.dataset.tab === tab));
    app.querySelectorAll('.acct-panel').forEach(p => { p.hidden = p.dataset.panel !== tab; });
    ({ orders: loadOrders, addresses: loadAddresses, profile: fillProfile, password: () => {}, delete: () => {} })[tab]();
  }
  window.addEventListener('hashchange', route);
  $('acLogout').addEventListener('click', async () => {
    try { await Api.post('account/logout'); } catch (e) { /* */ }
    try { localStorage.removeItem('mj-customer'); } catch (e) { /* */ }
    location.href = '/';
  });

  const say = (form, text, type = 'bad') => { const m = form.querySelector('.form-msg'); m.innerHTML = text; m.className = 'form-msg show ' + type; };
  const clearForm = form => { form.querySelectorAll('.field.invalid').forEach(f => f.classList.remove('invalid')); const m = form.querySelector('.form-msg'); if (m) m.className = 'form-msg'; };
  function fieldErrs(form, fields, map) {
    let first = null;
    Object.entries(fields || {}).forEach(([k, m]) => {
      const el = form.querySelector(map?.[k] ? '#' + map[k] : `[name="${k}"]`);
      const f = el?.closest('.field');
      if (f) { f.classList.add('invalid'); const e = f.querySelector('.err'); if (e) e.textContent = m[0]; first = first || el; }
    });
    first?.focus();
  }
  async function withBusy(form, label, fn) {
    const b = form.querySelector('[type=submit]'), txt = b.textContent;
    b.disabled = true; b.innerHTML = `<span class="pc-spin" aria-hidden="true"></span>${label}`;
    try { await fn(); } finally { b.disabled = false; b.textContent = txt; }
  }

  // ===== طلباتي =====
  const STEPS = [['new', 'تم الطلب'], ['processing', 'جاري التجهيز'], ['shipped', 'تم الشحن'], ['completed', 'مكتمل']];
  async function loadOrders() {
    $('acOrder').hidden = true;
    $('acOrdersBox').hidden = false;
    try {
      const r = await Api.get('account/orders');
      $('acOrdersEmpty').hidden = r.orders.length > 0;
      $('acOrders').innerHTML = r.orders.map(o => `<li>
        <button type="button" class="ac-order" data-num="${esc(o.number)}">
          <span class="ac-o-imgs">${o.images.map(i => `<img src="${esc(i)}" alt="">`).join('') || '<i></i>'}</span>
          <span class="ac-o-info"><b dir="ltr">#${esc(o.number)}</b><small>${dateAr(o.created_at)} · ${o.count} ${o.count === 1 ? 'منتج' : 'منتجات'}</small></span>
          <span class="ac-pill st-${esc(o.status)}">${esc(o.status_ar)}</span>
          <b class="ac-o-total">${kwd(o.total)}</b>
        </button></li>`).join('');
    } catch (e) { banner(esc(e.message), 'bad'); }
  }
  $('acOrders').addEventListener('click', async e => {
    const b = e.target.closest('[data-num]');
    if (!b) return;
    try {
      const { order: o } = await Api.get('account/orders/' + encodeURIComponent(b.dataset.num));
      const idx = STEPS.findIndex(s => s[0] === o.status);
      const stopped = o.status === 'cancelled' || o.status === 'refunded' || o.status === 'on_hold';
      const at = st => o.history.find(h => h.status === st)?.at;
      const a = o.address || {};
      $('acOrder').innerHTML = `
        <button type="button" class="link-btn ac-back">‹ كل الطلبات</button>
        <div class="ac-o-head"><h2 dir="ltr">#${esc(o.number)}</h2><span class="ac-pill st-${esc(o.status)}">${esc(o.status_ar)}</span><small>${dateAr(o.created_at)}</small>${o.invoice_url ? `<a href="${esc(o.invoice_url)}" class="link-btn ac-inv">عرض الفاتورة</a>` : ''}${o.invoice_pdf_url ? `<a href="${esc(o.invoice_pdf_url)}&download=1" class="link-btn ac-inv" download>PDF</a>` : ''}</div>
        ${stopped ? `<p class="ac-warn"><b>${esc(o.status_ar)}</b></p>` : `<ol class="ac-track">${STEPS.map(([k, t], i) => `<li class="${i <= idx ? 'done' : ''}${i === idx ? ' now' : ''}"><span></span><b>${t}</b>${at(k) ? `<small>${dateAr(at(k))}</small>` : ''}</li>`).join('')}</ol>`}
        ${o.shipment && !stopped ? `<div class="tk-ship">🚚 <span>${o.shipment.is_courier ? 'مع مندوب المتجر' : esc(o.shipment.carrier_name)}${o.shipment.tracking_number ? ` · رقم التتبع <bdi dir="ltr">${esc(o.shipment.tracking_number)}</bdi>` : ''}</span>${o.shipment.tracking_url ? `<a href="${esc(o.shipment.tracking_url)}" target="_blank" rel="noopener">تتبع الشحنة ↗</a>` : ''}</div>` : ''}
        <h3>المنتجات</h3>
        <ul class="ac-items">${o.items.map(i => `<li><span class="ac-i-img">${i.image_url ? `<img src="${esc(i.image_url)}" alt="">` : ''}</span><span class="ac-i-name">${esc(i.name_ar)}${i.variant_ar ? `<small>${esc(i.variant_ar)}</small>` : ''}<small>الكمية: ${i.qty}</small>${i.review ? `<a class="ac-rv${i.review === 'can' ? ' can' : ''}" href="/p/${encodeURIComponent(i.product_slug)}#write-review">${{ can: '★ قيّم المنتج', pending: 'تقييمك قيد المراجعة', approved: '✓ قيّمت المنتج', rejected: 'عدّل تقييمك' }[i.review] || ''}</a>` : ''}</span><b>${kwd(i.line_total)}</b></li>`).join('')}</ul>
        <div class="ac-o-cols">
          <div><h3>عنوان التوصيل</h3><p>${esc([a.recipient, a.city, a.area, a.block && 'قطعة ' + a.block, a.street && 'شارع ' + a.street, a.building && 'منزل ' + a.building].filter(Boolean).join('، '))}</p></div>
          <div><h3>المبلغ</h3><dl class="ac-sum"><div><dt>المجموع</dt><dd>${kwd(o.subtotal)}</dd></div>${o.discount ? `<div><dt>الخصم</dt><dd>− ${kwd(o.discount)}</dd></div>` : ''}<div><dt>التوصيل</dt><dd>${o.shipping_fee ? kwd(o.shipping_fee) : 'مجاني'}</dd></div><div class="t"><dt>الإجمالي</dt><dd>${kwd(o.total)}</dd></div></dl>
          <small>طريقة الدفع: ${o.payment_method === 'cod' ? 'الدفع عند الاستلام' : esc(o.payment_method)}</small></div>
        </div>`;
      $('acOrdersBox').hidden = true;
      $('acOrder').hidden = false;
      $('acOrder').querySelector('.ac-back').addEventListener('click', loadOrders);
      window.scrollTo(0, 0);
    } catch (err) { banner(esc(err.message), 'bad'); }
  });

  // ===== عناويني =====
  const form = $('acAddrForm');
  $('adCountry').innerHTML = COUNTRIES.map(c => `<option value="${c.code}">${c.name}</option>`).join('');
  function regions() {
    const code = $('adCountry').value, r = REGIONS[code] || { label: 'المحافظة', list: [] };
    $('adCityLbl').textContent = r.label;
    const keep = $('adCity').value;
    $('adCity').innerHTML = `<option value="">اختر ${r.label}</option>` + r.list.map(x => `<option>${esc(x)}</option>`).join('');
    if (r.list.includes(keep)) $('adCity').value = keep;
    $('adBlockF').hidden = code !== 'KW';
  }
  $('adCountry').addEventListener('change', regions);
  async function loadAddresses() {
    try { addresses = (await Api.get('account/addresses')).addresses; drawAddresses(); } catch (e) { banner(esc(e.message), 'bad'); }
  }
  function drawAddresses() {
    $('acAddrsEmpty').hidden = addresses.length > 0 || !form.hidden;
    $('acAddrs').hidden = !form.hidden;
    $('acAddrs').innerHTML = addresses.map(a => `<li class="${a.is_default ? 'def' : ''}">
      <div class="ac-a-head"><b>${esc(a.label || 'عنوان')}</b>${a.is_default ? '<span class="ac-pill st-default">الافتراضي</span>' : ''}</div>
      <p><b>${esc(a.recipient)}</b> · <span dir="ltr">${esc(a.phone)}</span></p>
      <p>${esc([COUNTRIES.find(c => c.code === a.country_code)?.name, a.city, a.area, a.block && 'قطعة ' + a.block, 'شارع ' + a.street, 'منزل ' + a.building, a.floor && 'الدور ' + a.floor, a.apartment && 'شقة ' + a.apartment].filter(Boolean).join('، '))}</p>
      ${a.notes ? `<p class="ac-a-notes">${esc(a.notes)}</p>` : ''}
      <div class="ac-a-act">
        <button type="button" class="link-btn" data-a="edit" data-id="${a.id}">تعديل</button>
        ${a.is_default ? '' : `<button type="button" class="link-btn" data-a="default" data-id="${a.id}">اجعله الافتراضي</button>`}
        <button type="button" class="link-btn danger" data-a="del" data-id="${a.id}">حذف</button>
      </div></li>`).join('');
    $('acAddAddr').hidden = !form.hidden || addresses.length >= 10;
  }
  function openAddr(a) {
    editingAddr = a || null;
    clearForm(form);
    form.reset();
    $('acAddrTitle').textContent = a ? 'تعديل العنوان' : 'عنوان جديد';
    $('adCountry').value = a?.country_code || me.phone_country || 'KW';
    regions();
    const set = (id, v) => { $(id).value = v ?? ''; };
    set('adRecipient', a?.recipient ?? me.name); set('adPhone', a?.phone ?? me.phone); set('adArea', a?.area); set('adBlock', a?.block);
    set('adStreet', a?.street); set('adBuilding', a?.building); set('adFloor', a?.floor); set('adApt', a?.apartment); set('adNotes', a?.notes);
    if (a?.city) { if (![...$('adCity').options].some(o => o.value === a.city)) $('adCity').insertAdjacentHTML('beforeend', `<option>${esc(a.city)}</option>`); $('adCity').value = a.city; }
    const lbl = a?.label || 'البيت';
    form.querySelectorAll('[name=label]').forEach(r => { r.checked = r.value === lbl || (r.value === 'أخرى' && !['البيت', 'العمل'].includes(lbl)); });
    $('adDefault').checked = a ? a.is_default : !addresses.length;
    form.hidden = false;
    drawAddresses();
    $('adRecipient').focus();
  }
  $('acAddAddr').addEventListener('click', () => openAddr(null));
  $('adCancel').addEventListener('click', () => { form.hidden = true; drawAddresses(); });
  $('acAddrs').addEventListener('click', async e => {
    const b = e.target.closest('[data-a]');
    if (!b) return;
    const a = addresses.find(x => x.id === Number(b.dataset.id));
    if (b.dataset.a === 'edit') return openAddr(a);
    if (b.dataset.a === 'del' && !confirm('حذف هذا العنوان؟')) return;
    try {
      const r = b.dataset.a === 'del' ? await Api.del('account/addresses/' + a.id) : await Api.post(`account/addresses/${a.id}/default`);
      addresses = r.addresses; drawAddresses(); banner('✓ ' + esc(r.message));
    } catch (err) { banner(esc(err.message), 'bad'); }
  });
  form.addEventListener('input', e => e.target.closest('.field')?.classList.remove('invalid'));
  form.addEventListener('submit', async e => {
    e.preventDefault();
    clearForm(form);
    const v = id => $(id).value.trim();
    const data = {
      label: form.querySelector('[name=label]:checked')?.value || '', recipient: v('adRecipient'), phone: v('adPhone'),
      country_code: $('adCountry').value, city: $('adCity').value, area: v('adArea'), block: v('adBlock'), street: v('adStreet'),
      building: v('adBuilding'), floor: v('adFloor'), apartment: v('adApt'), notes: v('adNotes'), is_default: $('adDefault').checked
    };
    await withBusy(form, 'جارٍ الحفظ…', async () => {
      try {
        const r = editingAddr ? await Api.put('account/addresses/' + editingAddr.id, data) : await Api.post('account/addresses', data);
        addresses = r.addresses;
        form.hidden = true;
        drawAddresses();
        banner('✓ ' + esc(r.message));
      } catch (err) { fieldErrs(form, err.fields); say(form, esc(err.message)); }
    });
  });

  // ===== معلومات الحساب =====
  const pf = $('acProfile');
  function fillProfile() {
    clearForm(pf);
    $('pfName').value = me.name; $('pfEmail').value = me.email;
    const wrap = $('pfPhone').closest('.phone-field');
    wrap.setCountry?.(me.phone_country || 'KW');
    $('pfPhone').value = me.phone || '';
  }
  pf.addEventListener('input', e => e.target.closest('.field')?.classList.remove('invalid'));
  pf.addEventListener('submit', async e => {
    e.preventDefault();
    clearForm(pf);
    const wrap = $('pfPhone').closest('.phone-field');
    if ($('pfName').value.trim().length < 2) { $('pfName').closest('.field').classList.add('invalid'); return; }
    if (wrap.isValid && !wrap.isValid()) { $('pfPhone').closest('.field').classList.add('invalid'); return; }
    await withBusy(pf, 'جارٍ الحفظ…', async () => {
      try {
        const r = await Api.put('account/profile', { full_name: $('pfName').value.trim(), phone: $('pfPhone').value, phone_country: wrap.country().code });
        me = r.customer; $('acName').textContent = me.name; $('acAv').textContent = me.name.trim().charAt(0);
        applyCustomer(me);
        say(pf, '✓ ' + esc(r.message), 'ok');
      } catch (err) { fieldErrs(pf, err.fields, { full_name: 'pfName', phone: 'pfPhone' }); say(pf, esc(err.message)); }
    });
  });

  // ===== كلمة المرور =====
  const cp = $('acPass');
  cp.addEventListener('input', e => e.target.closest('.field')?.classList.remove('invalid'));
  cp.addEventListener('submit', async e => {
    e.preventDefault();
    clearForm(cp);
    const cur = $('cpCurrent').value, n = $('cpNew').value, n2 = $('cpNew2').value;
    const bad = [];
    if (!cur) bad.push('cpCurrent');
    if (n.length < 8 || !/\d/.test(n) || !/[^\d\s]/.test(n)) bad.push('cpNew');
    if (n !== n2) bad.push('cpNew2');
    if (bad.length) { bad.forEach(id => $(id).closest('.field').classList.add('invalid')); $(bad[0]).focus(); return; }
    await withBusy(cp, 'جارٍ الحفظ…', async () => {
      try {
        const r = await Api.put('account/password', { current_password: cur, password: n, password_confirmation: n2 });
        cp.reset();
        say(cp, '✓ ' + esc(r.message), 'ok');
      } catch (err) { fieldErrs(cp, err.fields, { current_password: 'cpCurrent', password: 'cpNew' }); say(cp, esc(err.message)); }
    });
  });

  // ===== حذف الحساب =====
  const dl = $('acDelete');
  dl.addEventListener('input', e => e.target.closest('.field')?.classList.remove('invalid'));
  dl.addEventListener('submit', async e => {
    e.preventDefault();
    clearForm(dl);
    if (!$('dlPass').value) { $('dlPass').closest('.field').classList.add('invalid'); return; }
    if ($('dlConfirm').value.trim() !== 'حذف') { $('dlConfirm').closest('.field').classList.add('invalid'); return; }
    await withBusy(dl, 'جارٍ الحذف…', async () => {
      try {
        const r = await Api.del('account', { password: $('dlPass').value, confirm: 'حذف' });
        try { localStorage.removeItem('mj-customer'); } catch (e) { /* */ }
        accountLetter('');
        app.innerHTML = `<div class="acct-bye"><h1>${esc(r.message)}</h1><a href="/" class="btn-yellow">العودة للمتجر</a></div>`;
      } catch (err) { fieldErrs(dl, err.fields, { password: 'dlPass', confirm: 'dlConfirm' }); say(dl, esc(err.message)); }
    });
  });

  // ===== البداية =====
  Api.get('account/me').then(r => (r.customer ? showApp(r.customer) : showAuth())).catch(showAuth);
})();
