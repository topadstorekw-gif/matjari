// صفحة إتمام الطلب
// الطلب يُحفظ في الخادم بعد تحقق كامل (المخزون، الأسعار، التوصيل، الدفع، الكوبون) ثم تفتح صفحة «تم الطلب بنجاح»
(function () {
  const $ = id => document.getElementById(id);
  const fmt = n => Number(n).toFixed(3);
  const kwd = n => `${fmt(n)} د.ك`;

  // طرق التوصيل: من الخادم حسب الدولة ووزن الطلب، وهذه القيم احتياطية إذا لم يتوفر الخادم
  const DELIVERY = {
    express: { id: 'express', price: 3, label: 'توصيل سريع', eta: 'خلال 3-4 ساعات' },
    standard: { id: 'standard', price: 2, label: 'توصيل عادي', eta: 'خلال 24 ساعة' }
  };
  let options = [DELIVERY.express, DELIVERY.standard], shipOk = true, shipMsg = '', minOrder = 0;
  const isPickup = () => document.querySelector('input[name=delivery]:checked')?.value === 'pickup';
  // الكوبون والعرض التلقائي: يحسبهما الخادم (POST /api/cart/discount) حسب الدولة وبيانات العميل
  let disc = { coupon: null, offer: null, error: null }, discReady = Promise.resolve(), discToken = 0;
  const session = {
    get: k => { try { return sessionStorage.getItem(k) || ''; } catch (e) { return ''; } },
    del: k => { try { sessionStorage.removeItem(k); } catch (e) { /* */ } }
  };
  const coupon = session.get('cart-coupon');

  // ===== السلة الفارغة =====
  if (!Cart.items().length) {
    $('checkoutLayout').hidden = true;
    $('coSticky').hidden = true;
    $('coEmpty').hidden = false;
    return;
  }

  // ===== الدولة والعنوان =====
  const country = $('coCountry');
  country.innerHTML = COUNTRIES.map(c => `<option value="${c.code}">${c.name}</option>`).join('');
  country.value = session.get('cart-country') || 'KW';
  function applyCountry() {
    const code = country.value, kw = code === 'KW';
    const r = REGIONS[code];
    // قائمة المحافظات / المناطق / الإمارات حسب الدولة
    const label = $('govField').querySelector('label');
    label.textContent = r.label;
    $('coGovErr').textContent = `اختر ${r.label}`;
    $('coGov').innerHTML = `<option value="">اختر ${r.label}</option>` + r.list.map(x => `<option>${x}</option>`).join('');
    // الكويت: قطعة. باقي الدول: مدينة داخل المنطقة
    $('cityField').hidden = kw;
    $('blockField').hidden = !kw;
    $('coArea').placeholder = { KW: 'مثال: السالمية', SA: 'مثال: حي العليا', AE: 'مثال: البرشاء', QA: 'مثال: الدفنة', OM: 'مثال: الخوير' }[code];
    $('coCity').placeholder = { SA: 'مثال: الرياض', AE: 'مثال: دبي', QA: 'مثال: الدوحة', OM: 'مثال: مسقط' }[code] || '';
    $('govField').classList.remove('invalid');
    window.DeliveryNotice?.setCountry(code);
  }
  country.addEventListener('change', () => { applyCountry(); quote(); drawPayments(); });

  // ===== طرق الدفع حسب الدولة (من لوحة التحكم → بوابات الدفع) =====
  const PAY_ICONS = { cod: '<svg class="co-opt-ico" viewBox="0 0 24 24"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 10v4M18 10v4"/></svg>' };
  let payMethods = null;   // null = لم تصل الإعدادات بعد (يبقى الخيار الافتراضي)
  let payOk = true;
  function drawPayments() {
    if (!payMethods) return;
    const esc = t => String(t ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const list = payMethods.filter(m => (m.countries || []).includes(country.value));
    const keep = document.querySelector('input[name=payment]:checked')?.value;
    const sel = list.some(m => m.code === keep) ? keep : list[0]?.code;
    $('coPayOpts').innerHTML = list.map(m => `
            <label class="co-option${m.code === sel ? ' selected' : ''}">
              <input type="radio" name="payment" value="${esc(m.code)}"${m.code === sel ? ' checked' : ''}>
              <span class="co-radio"></span>
              <span class="co-opt-txt"><b>${esc(m.title)}</b>${m.description ? `<small>${esc(m.description)}</small>` : ''}</span>
              ${PAY_ICONS[m.code] || ''}
            </label>`).join('');
    payOk = list.length > 0;
    $('coPayOpts').hidden = !payOk;
    $('coPayNone').hidden = payOk;
  }
  applyCountry();

  // ===== طرق التوصيل وسعرها من الخادم =====
  const kwd3 = n => `${Number(n).toFixed(3)} د.ك`;
  function drawOptions() {
    const box = $('coDeliveryOpts');
    const keep = document.querySelector('input[name=delivery]:checked')?.value;
    const sel = options.find(o => o.id === keep) ? keep : (options.find(o => o.id === 'standard') || options[0])?.id;
    box.innerHTML = options.map(o => `<label class="co-option${o.id === sel ? ' selected' : ''}">
      <input type="radio" name="delivery" value="${o.id}"${o.id === sel ? ' checked' : ''}>
      <span class="co-radio"></span>
      <span class="co-opt-txt"><b>${o.label}</b><small>${[o.eta, o.detail].filter(Boolean).join(' · ')}</small></span>
      <span class="co-opt-price">${o.price ? kwd3(o.price) : 'مجاني'}</span>
    </label>`).join('') || `<p class="co-ship-off">${shipMsg}</p>`;
  }
  let qToken = 0;
  // الجوال والبريد (إن كانا مكتملين) لشرط «الطلب الأول» والحد لكل عميل
  function refreshDiscount() {
    if (typeof Api === 'undefined') return discReady;
    const my = ++discToken;
    const phoneWrap = document.querySelector('#coPhone').closest('.phone-field');
    const phone = phoneWrap && phoneWrap.isValid && phoneWrap.isValid() ? phoneWrap.fullNumber() : null;
    const email = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test($('coEmail').value.trim()) ? $('coEmail').value.trim() : null;
    discReady = Api.post('cart/discount', {
      items: Cart.items().filter(i => String(i.id).startsWith('db-')).map(i => ({ id: String(i.id), qty: i.qty })),
      code: coupon || null, country: country.value, phone, email
    }).then(r => { if (my === discToken) { disc = r; render(); } }).catch(() => {});
    return discReady;
  }
  $('coPhone').addEventListener('change', refreshDiscount);
  $('coEmail').addEventListener('change', refreshDiscount);

  async function quote() {
    if (typeof Api === 'undefined') return;
    refreshDiscount();
    const my = ++qToken;
    const items = Cart.items();
    $('coShipNote').hidden = false;
    $('coShipNote').textContent = 'جارٍ حساب التوصيل…';
    try {
      const r = await Api.post('shipping/quote', {
        country: country.value,
        items: items.map(i => ({ id: String(i.id), qty: i.qty })),
        subtotal: items.reduce((a, i) => a + i.price * i.qty, 0)
      });
      if (my !== qToken) return;
      shipOk = r.available;
      shipMsg = r.message || '';
      options = r.options;
      minOrder = Number(r.min_order || 0);
      $('coShipNote').hidden = !r.available || !r.charged_kg;
      $('coShipNote').textContent = r.charged_kg ? `وزن الطلب التقريبي ${Number(r.weight_kg).toFixed(2)} كجم، يُحسب ${r.charged_kg} كجم.` : '';
      if (!r.available) { $('coShipNote').hidden = false; $('coShipNote').textContent = r.message; }
    } catch (e) {
      // بدون خادم: الأسعار الثابتة السابقة
      if (my !== qToken) return;
      shipOk = true; options = [DELIVERY.express, DELIVERY.standard];
      $('coShipNote').hidden = true;
    }
    drawOptions();
    render();
  }
  // الدول المتاح الشحن لها، وإيقاف الطلبات من لوحة التحكم
  let settingsReady = Promise.resolve();
  if (typeof Api !== 'undefined') {
    settingsReady = Api.get('settings/public').then(st => {
      if (st.purchase_enabled === false) {
        $('checkoutLayout').hidden = true;
        $('coSticky').hidden = true;
        return;
      }
      if (Array.isArray(st.payment_methods)) payMethods = st.payment_methods;
      const allowed = st.shipping_countries || [];
      if (allowed.length) {
        country.innerHTML = COUNTRIES.filter(c => allowed.includes(c.code)).map(c => `<option value="${c.code}">${c.name}</option>`).join('');
        // الدولة المختارة في السلة إن كانت متاحة، وإلا الكويت، وإلا أول دولة متاحة
        country.value = allowed.includes(session.get('cart-country')) ? session.get('cart-country') : (allowed.includes('KW') ? 'KW' : allowed[0]);
        applyCountry();
      }
      quote();
      drawPayments();
    }).catch(() => {});
  }

  // ===== اختيار البطاقات (طريقة الشراء، التوصيل، الدفع) =====
  document.querySelectorAll('.co-choices, .co-options').forEach(group => {
    group.addEventListener('change', e => {
      if (!e.target.matches('input[type=radio]')) return;
      group.querySelectorAll('label').forEach(l => l.classList.toggle('selected', l.contains(e.target) && e.target.checked));
      render();
    });
  });

  // ===== الحسابات والملخص =====
  function totals() {
    const items = Cart.items();
    const subtotal = items.reduce((a, i) => a + i.price * i.qty, 0);
    const count = items.reduce((a, i) => a + i.qty, 0);
    const picked = document.querySelector('input[name=delivery]:checked')?.value;
    const delivery = options.find(o => o.id === picked) || options[0] || { id: '', price: 0, label: '—', eta: '' };
    const applied = disc.coupon || disc.offer;
    const discount = applied ? Math.min(Math.round(applied.discount * 1000) / 1000, subtotal) : 0;
    const fee = applied && applied.free_shipping ? 0 : delivery.price;
    return { items, count, subtotal, discount, applied, delivery, fee, total: Math.round((subtotal - discount + fee) * 1000) / 1000 };
  }

  function render() {
    const t = totals();
    $('coItems').innerHTML = t.items.map(i => `<li>
      <span class="co-thumb"><img src="${i.img}" alt=""><b>${i.qty}</b></span>
      <span class="co-iname">${i.name}</span>
      <span class="co-iprice">${kwd(i.price * i.qty)}</span>
    </li>`).join('');
    $('coCount').textContent = `(${t.count})`;
    $('coSubtotal').textContent = kwd(t.subtotal);
    $('coDiscountRow').hidden = !t.discount;
    $('coCoupon').textContent = t.applied ? `(${t.applied.code || t.applied.title})` : '';
    $('coDiscountRow').querySelector('dt').firstChild.textContent = t.applied && t.applied.auto ? 'العرض ' : 'الخصم ';
    $('coCouponErr').hidden = !(coupon && disc.error);
    $('coCouponErr').textContent = coupon && disc.error ? `كود الخصم ${coupon}: ${disc.error}` : '';
    $('coDiscount').textContent = `− ${kwd(t.discount)}`;
    $('coDeliveryLbl').textContent = t.delivery.eta ? `(${t.delivery.eta})` : '';
    $('coDelivery').innerHTML = !shipOk ? '<span class="later">غير متاح</span>' : t.fee ? kwd(t.fee) : '<span class="free">مجاني</span>';
    $('coTotal').textContent = kwd(t.total);
    $('coStickyTotal').textContent = kwd(t.total);
    // الاستلام من المحل: بدون عنوان، ونعرض عنوان المحل وأوقاته
    const pk = t.delivery.pickup ? t.delivery : null;
    {
      document.querySelectorAll('#coAddrBox .co-grid > .field').forEach(f => { if (f.id !== 'coCountryField') f.hidden = !!pk; });
      if (!pk) { $('cityField').hidden = country.value === 'KW'; $('blockField').hidden = country.value !== 'KW'; }
    }
    $('s3').lastChild.textContent = pk ? 'الدولة' : 'عنوان الشحن';
    $('coPickupInfo').hidden = $('coPickupAddr').hidden = !pk;
    if (pk) {
      const esc2 = v => String(v || '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
      $('coPickupInfo').innerHTML = `🏬 <b>${esc2(pk.label)}</b><br>${esc2(pk.detail)}${pk.eta ? `<br>أوقات الاستلام: ${esc2(pk.eta)}` : ''}${pk.note ? `<br>${esc2(pk.note)}` : ''}${pk.map_url ? `<br><a href="${esc2(pk.map_url)}" target="_blank" rel="noopener">الموقع على الخريطة ›</a>` : ''}`;
      $('coPickupAddr').textContent = 'اخترت الاستلام من المحل، لا نحتاج عنوانك.';
    }
    const short = minOrder - t.subtotal;
    $('coMinOrder').hidden = !(minOrder > 0 && short > 0.0005);
    if (!$('coMinOrder').hidden) $('coMinOrder').innerHTML = `الحد الأدنى للطلب <b>${kwd(minOrder)}</b> — أضف منتجات بقيمة <b>${kwd(short)}</b> لإتمام الطلب. <a href="/cart">العودة للسلة</a>`;
  }

  // ===== التحقق من البيانات =====
  const required = [
    ['coName', v => v.length >= 3],
    ['coArea', v => v.length >= 2],
    ['coStreet', v => v.length >= 1],
    ['coHouse', v => v.length >= 1]
  ];
  function setInvalid(el, bad) { el.closest('.field').classList.toggle('invalid', bad); return !bad; }

  function validate() {
    let first = null;
    const mark = (el, ok) => { setInvalid(el, !ok); if (!ok && !first) first = el; };

    const pickup = isPickup();
    required.forEach(([id, test]) => { if (!pickup || id === 'coName') mark($(id), test($(id).value.trim())); });
    const phoneWrap = document.querySelector('#coPhone').closest('.phone-field');
    const pOk = phoneWrap.isValid ? phoneWrap.isValid() : $('coPhone').value.trim().length >= 8;
    if (!pOk && phoneWrap.country) {
      const c = phoneWrap.country();
      phoneWrap.closest('.field').querySelector('.err').textContent = $('coPhone').value
        ? `رقم الجوال في ${c.name} يتكون من ${c.len} أرقام ويبدأ بـ ${c.starts}` : 'أدخل رقم الجوال';
    }
    mark($('coPhone'), pOk);
    const email = $('coEmail').value.trim();
    $('coEmail').closest('.field').querySelector('.err').textContent = email ? 'البريد الإلكتروني غير صحيح' : 'اكتب بريدك الإلكتروني لنرسل لك تأكيد الطلب';
    mark($('coEmail'), /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email));
    if (!pickup) {
      mark($('coGov'), !!$('coGov').value);
      if (country.value === 'KW') mark($('coBlock'), $('coBlock').value.trim().length >= 1);
      else mark($('coCity'), $('coCity').value.trim().length >= 2);
    }
    if (minOrder > 0 && totals().subtotal + 0.0005 < minOrder && !first) { $('coMinOrder').scrollIntoView({ behavior: 'smooth', block: 'center' }); return false; }

    if (first) {
      first.scrollIntoView({ behavior: 'smooth', block: 'center' });
      setTimeout(() => first.focus({ preventScroll: true }), 300);
    }
    return !first;
  }

  // إزالة الخطأ عند التعديل
  $('checkoutForm').addEventListener('input', e => {
    e.target.closest('.field')?.classList.remove('invalid');
    $('coFormErr').textContent = '';
  });

  // ===== تأكيد الطلب =====
  $('checkoutForm').addEventListener('submit', e => {
    if (document.body.classList.contains('purchase-off')) { e.preventDefault(); e.stopImmediatePropagation(); $('coFormErr').textContent = 'الطلبات متوقفة مؤقتاً.'; return; }
    if (!shipOk) { e.preventDefault(); e.stopImmediatePropagation(); $('coFormErr').textContent = shipMsg || 'الشحن إلى هذه الدولة غير متاح حالياً. اختر دولة أخرى.'; $('coCountry').focus(); return; }
    if (!payOk) { e.preventDefault(); e.stopImmediatePropagation(); $('coFormErr').textContent = 'لا توجد طريقة دفع متاحة لهذه الدولة. اختر دولة أخرى.'; $('coPayNone').scrollIntoView({ block: 'center', behavior: 'smooth' }); return; }
    e.preventDefault();
    if (!validate()) {
      $('coFormErr').textContent = 'راجع الحقول المعلّمة باللون الأحمر.';
      return;
    }
    placeOrder();
  });

  // ===== تأكيد الطلب في الخادم: تحميل خفيف ← نجاح (صفحة الطلب) أو فشل (مع السبب) =====
  const orderToken = (crypto.randomUUID ? crypto.randomUUID() : Date.now().toString(36) + Math.random().toString(36).slice(2) + Math.random().toString(36).slice(2)).replace(/[^A-Za-z0-9-]/g, '');
  const escH = t => String(t ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  let overlay = null, busy = false;
  function showOverlay(html) {
    if (!overlay) {
      overlay = document.createElement('div');
      overlay.className = 'co-load';
      overlay.setAttribute('role', 'dialog');
      overlay.setAttribute('aria-modal', 'true');
      document.body.appendChild(overlay);
      requestAnimationFrame(() => overlay.classList.add('show'));
    }
    overlay.innerHTML = html;
    document.body.style.overflow = 'hidden';
  }
  function hideOverlay() {
    if (!overlay) return;
    overlay.remove(); overlay = null;
    document.body.style.overflow = '';
  }
  const LOAD_STEPS = ['التحقق من توفر المنتجات في المخزون', 'مراجعة الأسعار والتوصيل', 'تأكيد طلبك'];
  function loadingHtml(step) {
    return `<div class="co-load-box" aria-live="polite">
      <span class="co-load-spin" aria-hidden="true"></span>
      <h2>جارٍ تأكيد طلبك…</h2>
      <p>لحظات من فضلك، لا تغلق الصفحة.</p>
      <ol class="co-load-steps">${LOAD_STEPS.map((t, i) => `<li class="${i < step ? 'done' : i === step ? 'on' : ''}">${t}</li>`).join('')}</ol>
    </div>`;
  }
  function failHtml(title, msg, issues, actions) {
    const names = Object.fromEntries(Cart.items().map(i => [i.id, i.name]));
    return `<div class="co-load-box fail" role="alertdialog" aria-labelledby="coFailT">
      <span class="co-fail-ico" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M15 9l-6 6M9 9l6 6"/></svg></span>
      <h2 id="coFailT">${escH(title)}</h2>
      <p>${escH(msg)}</p>
      ${issues && issues.length ? `<ul class="co-fail-list">${issues.map(x => `<li><b>${escH(names[x.id] || x.name || 'منتج')}</b><span>${escH(x.message)}</span></li>`).join('')}</ul>` : ''}
      <div class="co-fail-actions">${actions}</div>
    </div>`;
  }

  async function placeOrder() {
    if (busy) return;
    busy = true;
    // آخر تحقق من الخصم ببيانات العميل: إن تغيّر الإجمالي نعرضه قبل الطلب
    const before = totals().total;
    await refreshDiscount();
    const t = totals();
    if (Math.abs(t.total - before) > 0.0005) {
      busy = false;
      $('coFormErr').textContent = (coupon && disc.error ? `كود الخصم ${coupon}: ${disc.error} ` : 'تغيّر الخصم حسب بياناتك. ') + `الإجمالي الآن ${kwd(t.total)}. راجع الملخص ثم اضغط «تأكيد الطلب».`;
      document.querySelector('.cart-summary')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
      return;
    }
    const kw = country.value === 'KW';
    const phoneWrap = document.querySelector('#coPhone').closest('.phone-field');
    const payload = {
      token: orderToken,
      items: t.items.map(i => ({ id: i.id, qty: i.qty, price: i.price })),
      country: country.value,
      delivery: t.delivery.id,
      payment: document.querySelector('input[name=payment]:checked')?.value || 'cod',
      coupon: coupon || null,
      expected_total: Math.round(t.total * 1000) / 1000,
      name: $('coName').value.trim(),
      phone: phoneWrap.fullNumber ? phoneWrap.fullNumber() : $('coPhone').value.trim(),
      email: $('coEmail').value.trim() || null,
      governorate: $('coGov').value,
      city: kw ? null : $('coCity').value.trim(),
      area: $('coArea').value.trim(),
      block: kw ? $('coBlock').value.trim() : null,
      street: $('coStreet').value.trim(),
      avenue: $('coAvenue').value.trim() || null,
      house: $('coHouse').value.trim(),
      notes: $('coNotes').value.trim() || null
    };

    // تحميل خفيف بخطوات واضحة (لا تظهر صفحة الطلب فجأة)
    let step = 0;
    showOverlay(loadingHtml(0));
    const ticker = setInterval(() => { if (step < LOAD_STEPS.length - 1) showOverlay(loadingHtml(++step)); }, 650);
    const minWait = new Promise(r => setTimeout(r, 1900));
    let res = null, err = null;
    try { res = await Api.post('orders', payload); } catch (e) { err = e; }
    await minWait;
    clearInterval(ticker);

    if (res) {
      showOverlay(loadingHtml(LOAD_STEPS.length));
      overlay.querySelector('h2').textContent = 'تم الطلب بنجاح ✓';
      overlay.querySelector('p').textContent = 'جارٍ فتح تفاصيل طلبك…';
      // تفريغ السلة بعد نجاح الطلب
      t.items.forEach(i => Cart.remove(i.id, true));
      session.del('cart-coupon');
      setTimeout(() => location.replace(res.view_url), 650);
      return;
    }
    busy = false;
    orderFailed(err || {});
  }

  function orderFailed(err) {
    const retry = '<button type="button" class="btn-yellow" data-fail="retry">حاول مرة أخرى</button>';
    const back = '<button type="button" class="od-btn" data-fail="close">العودة لمراجعة الطلب</button>';
    const toCart = '<a href="/cart" class="od-btn">الذهاب إلى السلة</a>';
    let html;
    if (err.code === 'cart_issues' || err.code === 'stock') {
      html = failHtml('فشل الطلب', err.message + ' لم يتم إنشاء الطلب ولم يُخصم أي مبلغ.', err.issues,
        (err.issues && err.issues.length ? '<button type="button" class="btn-yellow" data-fail="fix">تحديث السلة تلقائياً</button>' : retry) + toCart);
    } else if (err.code === 'coupon') {
      html = failHtml('فشل الطلب', err.message, null, '<button type="button" class="btn-yellow" data-fail="nocoupon">إزالة الكود والمتابعة</button>' + back);
    } else if (err.code === 'total_changed' || err.code === 'delivery' || err.code === 'shipping' || err.code === 'payment') {
      html = failHtml('فشل الطلب', err.message, null, '<button type="button" class="btn-yellow" data-fail="refresh">تحديث الملخص</button>' + back);
    } else if (err.code === 'purchase_off') {
      html = failHtml('الطلبات متوقفة', err.message, null, '<a href="/" class="btn-yellow">الصفحة الرئيسية</a>');
    } else if (err.status === 422 && err.fields) {
      html = failHtml('فشل الطلب', 'بعض البيانات غير صحيحة: ' + Object.values(err.fields).map(v => [].concat(v)[0]).join(' · '), null, back);
    } else if (err.code === 'too_many_orders') {
      html = failHtml('فشل الطلب', err.message, null, (window.Customer ? '<a href="/account#orders" class="btn-yellow">طلباتي</a>' : '<a href="/account" class="btn-yellow">تسجيل الدخول</a>') + back);
    } else if (err.status === 429) {
      html = failHtml('فشل الطلب', 'محاولات كثيرة خلال وقت قصير. انتظر دقيقة ثم حاول مرة أخرى.', null, back);
    } else {
      html = failHtml('فشل الطلب', err.status ? (err.message || 'حدث خطأ غير متوقع.') + ' لم يتم إنشاء الطلب.' : 'تعذّر الاتصال بالمتجر. تحقق من الإنترنت ثم حاول مرة أخرى. لم يتم إنشاء الطلب.', null, retry + back);
    }
    showOverlay(html);
    overlay.querySelector('.co-fail-actions button, .co-fail-actions a')?.focus();
    overlay.onclick = e => {
      const b = e.target.closest('[data-fail]');
      if (!b) return;
      const act = b.dataset.fail;
      if (act === 'retry') { placeOrder(); return; }
      if (act === 'fix') {
        (err.issues || []).forEach(x => {
          if (x.type === 'out_of_stock' || x.type === 'unavailable') Cart.remove(x.id, true);
          else if (x.type === 'low_stock') Cart.setQty(x.id, x.available, true);
          if (x.type === 'price_changed') Cart.setPrice(x.id, x.price, x.old);
        });
        if (!Cart.items().length) { location.reload(); return; }
      }
      if (act === 'nocoupon') { session.del('cart-coupon'); location.reload(); return; }
      hideOverlay();
      if (act === 'fix' || act === 'refresh') {
        render(); quote();
        $('coFormErr').textContent = act === 'fix' ? 'حدّثنا السلة. راجع الملخص ثم اضغط «تأكيد الطلب».' : 'راجع الملخص ثم اضغط «تأكيد الطلب».';
        document.querySelector('.cart-summary')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    };
  }

  // ===== العميل المسجّل: تعبئة بياناته وعنوانه الافتراضي =====
  // عند فتح الصفحة وهو داخل حسابه، أو بعد تسجيل الدخول من نافذة الدخول في نفس الصفحة (بدون تحديث)
  let filledFor = null;
  async function prefill(c) {
    if (!c || filledFor === c.id) return;
    filledFor = c.id;
    const step1 = document.querySelector('[aria-labelledby="s1"]');
    if (step1) step1.innerHTML = `<h2 id="s1"><span class="co-num">1</span>حسابك</h2><p class="co-who">تطلب باسم <b>${String(c.name).replace(/[<>&]/g, '')}</b> · <a href="/account" class="link-btn">حسابي</a></p>`;
    const set = (id, v) => { const el = $(id); if (el && !el.value && v) { el.value = v; el.closest('.field')?.classList.remove('invalid'); } };
    set('coName', c.name); set('coEmail', c.email);
    const wrap = $('coPhone').closest('.phone-field');
    if (!$('coPhone').value && c.phone) { wrap.setCountry?.(c.phone_country); $('coPhone').value = c.phone; $('coPhone').closest('.field')?.classList.remove('invalid'); }
    try {
      await settingsReady;   // قائمة الدول المتاحة أولاً
      const { addresses } = await Api.get('account/addresses');
      const a = addresses.find(x => x.is_default) || addresses[0];
      if (!a || ![...country.options].some(o => o.value === a.country_code)) return;
      // لا نغيّر عنواناً بدأ العميل بكتابته
      if ($('coArea').value.trim() || $('coStreet').value.trim() || $('coHouse').value.trim()) return;
      country.value = a.country_code; applyCountry(); quote(); drawPayments();
      if (![...$('coGov').options].some(o => o.value === a.city)) $('coGov').insertAdjacentHTML('beforeend', `<option>${String(a.city).replace(/[<>&]/g, '')}</option>`);
      $('coGov').value = a.city;
      set('coArea', a.area); set('coBlock', a.block); set('coCity', a.city_name || ''); set('coStreet', a.street); set('coAvenue', a.avenue); set('coHouse', a.building);
      set('coFloor', a.floor); set('coApt', a.apartment); set('coDirections', a.notes);
      $('coFormErr').textContent = '';
    } catch (e) { /* بدون عنوان محفوظ */ }
  }
  if (typeof Api !== 'undefined') {
    Api.get('account/me').then(r => prefill(r.customer)).catch(() => {});
    document.addEventListener('customer:login', e => {
      prefill(e.detail);
      // إشعار بسيط أن البيانات عُبّئت
      const who = document.querySelector('.co-who');
      if (who) { who.classList.add('co-who-flash'); setTimeout(() => who.classList.remove('co-who-flash'), 1600); }
    });
  }

  render();
})();
