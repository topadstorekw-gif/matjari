// صفحة إتمام الطلب
// الطلب لا يُحفظ في الخادم بعد: يُربط في خطوة الطلبات، والأسعار يتحقق منها الخادم عند الحفظ
(function () {
  const $ = id => document.getElementById(id);
  const fmt = n => Number(n).toFixed(3);
  const kwd = n => `${fmt(n)} د.ك`;

  const DELIVERY = {
    express: { price: 3, label: 'توصيل سريع', eta: 'خلال 3-4 ساعات' },
    standard: { price: 2, label: 'توصيل عادي', eta: 'خلال 24 ساعة' }
  };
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
  country.addEventListener('change', applyCountry);
  applyCountry();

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
    const delivery = DELIVERY[document.querySelector('input[name=delivery]:checked').value];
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
    $('coDeliveryLbl').textContent = `(${t.delivery.eta})`;
    $('coDelivery').innerHTML = t.fee ? kwd(t.fee) : '<span class="free">مجاني</span>';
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

  render();
})();
