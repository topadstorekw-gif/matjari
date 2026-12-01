// صفحة إتمام الطلب
// الطلب لا يُحفظ في الخادم بعد: يُربط في خطوة الطلبات، والأسعار يتحقق منها الخادم عند الحفظ
(function () {
  const $ = id => document.getElementById(id);
  const fmt = n => Number(n).toFixed(3);
  const kwd = n => `${fmt(n)} د.ك`;

  // طرق التوصيل: من الخادم حسب الدولة ووزن الطلب، وهذه القيم احتياطية إذا لم يتوفر الخادم
  const DELIVERY = {
    express: { id: 'express', price: 3, label: 'توصيل سريع', eta: 'خلال 3-4 ساعات' },
    standard: { id: 'standard', price: 2, label: 'توصيل عادي', eta: 'خلال 24 ساعة' }
  };
  let options = [DELIVERY.express, DELIVERY.standard], shipOk = true, shipMsg = '';
  // نفس الكوبونات التجريبية في صفحة السلة
  const COUPONS = {
    SALE10: { type: 'percent', value: 10, max: 20 },
    WELCOME5: { type: 'fixed', value: 5, min: 20 },
    FREESHIP: { type: 'free_shipping' }
  };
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
  async function quote() {
    if (typeof Api === 'undefined') return;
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
    let discount = 0, freeShip = false;
    const c = COUPONS[coupon];
    if (c?.type === 'percent') discount = Math.min(subtotal * c.value / 100, c.max);
    if (c?.type === 'fixed' && subtotal >= c.min) discount = Math.min(c.value, subtotal);
    if (c?.type === 'free_shipping') freeShip = true;
    discount = Math.round(discount * 1000) / 1000;
    const fee = freeShip ? 0 : delivery.price;
    return { items, count, subtotal, discount, delivery, fee, total: subtotal - discount + fee };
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
    $('coCoupon').textContent = coupon ? `(${coupon})` : '';
    $('coDiscount').textContent = `− ${kwd(t.discount)}`;
    $('coDeliveryLbl').textContent = t.delivery.eta ? `(${t.delivery.eta})` : '';
    $('coDelivery').innerHTML = !shipOk ? '<span class="later">غير متاح</span>' : t.fee ? kwd(t.fee) : '<span class="free">مجاني</span>';
    $('coTotal').textContent = kwd(t.total);
    $('coStickyTotal').textContent = kwd(t.total);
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

    required.forEach(([id, test]) => mark($(id), test($(id).value.trim())));
    const phoneWrap = document.querySelector('#coPhone').closest('.phone-field');
    const pOk = phoneWrap.isValid ? phoneWrap.isValid() : $('coPhone').value.trim().length >= 8;
    if (!pOk && phoneWrap.country) {
      const c = phoneWrap.country();
      phoneWrap.closest('.field').querySelector('.err').textContent = $('coPhone').value
        ? `رقم الجوال في ${c.name} يتكون من ${c.len} أرقام ويبدأ بـ ${c.starts}` : 'أدخل رقم الجوال';
    }
    mark($('coPhone'), pOk);
    const email = $('coEmail').value.trim();
    mark($('coEmail'), !email || /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email));
    mark($('coGov'), !!$('coGov').value);
    if (country.value === 'KW') mark($('coBlock'), $('coBlock').value.trim().length >= 1);
    else mark($('coCity'), $('coCity').value.trim().length >= 2);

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
    const btns = document.querySelectorAll('[form=checkoutForm]');
    btns.forEach(b => { b.disabled = true; b.innerHTML = '<span class="pc-spin" aria-hidden="true"></span>جارٍ تأكيد الطلب…'; });

    const t = totals();
    const kw = country.value === 'KW';
    const addr = [
      $('coGov').value,
      !kw && $('coCity').value.trim(),
      $('coArea').value.trim(),
      kw && `قطعة ${$('coBlock').value.trim()}`,
      `شارع ${$('coStreet').value.trim()}`,
      $('coAvenue').value.trim() && `جادة ${$('coAvenue').value.trim()}`,
      `منزل ${$('coHouse').value.trim()}`
    ].filter(Boolean).join('، ');
    const phoneWrap = document.querySelector('#coPhone').closest('.phone-field');

    setTimeout(() => {
      $('doneNumber').textContent = `#M-${Math.floor(1000 + Math.random() * 9000)}`;
      $('doneDelivery').textContent = `${t.delivery.label} (${t.delivery.eta})`;
      $('doneAddress').textContent = addr;
      $('doneTotal').textContent = kwd(t.total);
      $('donePhone').textContent = phoneWrap.fullNumber ? phoneWrap.fullNumber() : $('coPhone').value;
      $('checkoutLayout').hidden = true;
      $('coSticky').hidden = true;
      $('orderDone').hidden = false;
      window.scrollTo({ top: 0, behavior: 'smooth' });
      // تفريغ السلة بعد الطلب
      t.items.forEach(i => Cart.remove(i.id));
      session.del('cart-coupon');
    }, 1200);
  });

  // ===== العميل المسجّل: تعبئة بياناته وعنوانه الافتراضي =====
  if (typeof Api !== 'undefined') {
    Api.get('account/me').then(async r => {
      const c = r.customer;
      if (!c) return;
      const step1 = document.querySelector('[aria-labelledby="s1"]');
      if (step1) step1.innerHTML = `<h2 id="s1"><span class="co-num">1</span>حسابك</h2><p class="co-who">تطلب باسم <b>${c.name.replace(/[<>&]/g, '')}</b> · <a href="account.html" class="link-btn">حسابي</a></p>`;
      const set = (id, v) => { if ($(id) && !$(id).value && v) $(id).value = v; };
      set('coName', c.name); set('coEmail', c.email);
      const wrap = $('coPhone').closest('.phone-field');
      if (!$('coPhone').value) { wrap.setCountry?.(c.phone_country); $('coPhone').value = c.phone; }
      try {
        await settingsReady;   // قائمة الدول المتاحة أولاً
        const { addresses } = await Api.get('account/addresses');
        const a = addresses.find(x => x.is_default) || addresses[0];
        if (!a || ![...country.options].some(o => o.value === a.country_code)) return;
        country.value = a.country_code; applyCountry(); quote(); drawPayments();
        if (![...$('coGov').options].some(o => o.value === a.city)) $('coGov').insertAdjacentHTML('beforeend', `<option>${a.city}</option>`);
        $('coGov').value = a.city;
        set('coArea', a.area); set('coBlock', a.block); set('coStreet', a.street); set('coHouse', a.building);
        set('coFloor', a.floor); set('coApt', a.apartment); set('coDirections', a.notes);
      } catch (e) { /* بدون عنوان محفوظ */ }
    }).catch(() => {});
  }

  render();
})();
