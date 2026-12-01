// صفحة سلة المشتريات
// الشحن والكوبونات هنا للعرض فقط، والتحقق الحقيقي يكون في الخادم عند إتمام الطلب
(function () {
  const $ = id => document.getElementById(id);
  const fmt = n => Number(n).toFixed(3);
  const kwd = n => `${fmt(n)} د.ك`;

  // نفس أسعار الشحن المبدئية في قاعدة البيانات
  const SHIPPING = {
    KW: { price: 1.5, freeOver: 10, eta: 'التوصيل خلال 1-2 يوم عمل' },
    SA: { price: 4, freeOver: 30, eta: 'التوصيل خلال 3-5 أيام عمل' },
    AE: { price: 4, freeOver: 30, eta: 'التوصيل خلال 3-5 أيام عمل' },
    QA: { price: 4, freeOver: 30, eta: 'التوصيل خلال 3-5 أيام عمل' },
    OM: { price: 4, freeOver: 30, eta: 'التوصيل خلال 3-6 أيام عمل' }
  };

  // كوبونات تجريبية للتصميم (تُدار لاحقاً من لوحة التحكم)
  const COUPONS = {
    SALE10: { type: 'percent', value: 10, max: 20, label: 'خصم 10%' },
    WELCOME5: { type: 'fixed', value: 5, min: 20, label: 'خصم 5 د.ك' },
    FREESHIP: { type: 'free_shipping', label: 'شحن مجاني' }
  };

  const store = {
    get: (k, d) => { try { return sessionStorage.getItem(k) || d; } catch (e) { return d; } },
    set: (k, v) => { try { v ? sessionStorage.setItem(k, v) : sessionStorage.removeItem(k); } catch (e) { /* */ } }
  };
  let country = store.get('cart-country', 'KW');
  let coupon = store.get('cart-coupon', '');

  // قائمة الدول
  $('shipCountry').innerHTML = COUNTRIES.map(c => `<option value="${c.code}"${c.code === country ? ' selected' : ''}>${c.name}</option>`).join('');
  $('shipCountry').addEventListener('change', e => { country = e.target.value; store.set('cart-country', country); render(); });

  // ===== الحسابات =====
  function totals() {
    const items = Cart.items();
    const subtotal = items.reduce((a, i) => a + i.price * i.qty, 0);
    const count = items.reduce((a, i) => a + i.qty, 0);
    const ship = SHIPPING[country] || SHIPPING.KW;
    let discount = 0, freeShipCoupon = false, couponError = '';
    const c = COUPONS[coupon];
    if (c && count) {
      if (c.type === 'percent') discount = Math.min(subtotal * c.value / 100, c.max || Infinity);
      if (c.type === 'fixed') {
        if (subtotal >= c.min) discount = Math.min(c.value, subtotal);
        else couponError = `هذا الكود يتطلب طلباً بقيمة ${kwd(c.min)} أو أكثر.`;
      }
      if (c.type === 'free_shipping') freeShipCoupon = true;
    }
    discount = Math.round(discount * 1000) / 1000;
    const freeShip = freeShipCoupon || subtotal >= ship.freeOver;
    const shipping = count ? (freeShip ? 0 : ship.price) : 0;
    return { items, count, subtotal, discount, shipping, total: subtotal - discount + shipping, ship, freeShip, couponError };
  }

  // ===== عرض المنتجات =====
  function itemRow(i) {
    const off = i.old ? Math.round((1 - i.price / i.old) * 100) : 0;
    const name = i.name.replace(/"/g, '');
    return `<li class="citem" data-id="${i.id}">
      <a href="#" class="ci-img"><img src="${i.img}" alt=""></a>
      <div class="ci-info">
        <a href="#" class="ci-name">${i.name}</a>
        <span class="ci-stock">متوفر في المخزون</span>
        <div class="ci-price">
          <b>${kwd(i.price)}</b>
          ${i.old ? `<s>${kwd(i.old)}</s><span class="ci-save">وفّر <bdi dir="ltr">${off}%</bdi></span>` : ''}
        </div>
        <div class="ci-actions">
          <button type="button" class="link-btn" data-act="del" aria-label="حذف ${name}">حذف</button>
          <span aria-hidden="true">|</span>
          <button type="button" class="link-btn" data-act="save">حفظ لوقت لاحق</button>
        </div>
      </div>
      <div class="ci-qty">
        <div class="cd-qty" role="group" aria-label="كمية ${name}">
          <button type="button" data-act="plus" aria-label="زيادة الكمية"${i.qty >= Cart.MAX_QTY ? ' disabled' : ''}>+</button>
          <span class="q-val" aria-live="polite">${i.qty}</span>
          <button type="button" data-act="minus" aria-label="تقليل الكمية"${i.qty <= 1 ? ' disabled' : ''}>−</button>
        </div>
      </div>
      <b class="ci-line">${kwd(i.price * i.qty)}</b>
    </li>`;
  }
  function savedRow(i) {
    return `<li class="citem" data-id="${i.id}">
      <a href="#" class="ci-img"><img src="${i.img}" alt=""></a>
      <div class="ci-info">
        <a href="#" class="ci-name">${i.name}</a>
        <div class="ci-price"><b>${kwd(i.price)}</b></div>
        <div class="ci-actions">
          <button type="button" class="btn-outline" data-act="move">نقل إلى السلة</button>
          <button type="button" class="link-btn" data-act="unsave">حذف</button>
        </div>
      </div>
    </li>`;
  }

  function render() {
    const t = totals();
    const empty = !t.items.length;

    $('cartItems').innerHTML = t.items.map(itemRow).join('');
    $('cartEmpty').hidden = !empty;
    document.querySelector('.cart-cols').hidden = empty;
    $('clearCart').hidden = empty;
    $('cartSubline').innerHTML = empty ? '' : `المجموع (${t.count} ${t.count === 1 ? 'منتج' : 'منتجات'}): <b>${kwd(t.subtotal)}</b>`;

    // شريط الشحن المجاني
    const left = t.ship.freeOver - t.subtotal;
    $('shipProgress').hidden = empty;
    $('shipProgress').classList.toggle('done', t.freeShip);
    $('shipProgressText').innerHTML = t.freeShip
      ? '✓ طلبك مؤهل لـ<b>شحن مجاني</b>'
      : `أضف منتجات بقيمة <b>${kwd(left)}</b> للحصول على <b>شحن مجاني</b>`;
    $('shipProgressBar').style.width = `${Math.min(100, (t.subtotal / t.ship.freeOver) * 100)}%`;

    // محفوظ لوقت لاحق
    const saved = Cart.saved();
    $('savedBox').hidden = !saved.length;
    $('savedCount').textContent = saved.length ? `(${saved.length})` : '';
    $('savedItems').innerHTML = saved.map(savedRow).join('');

    // الملخص
    $('sumCount').textContent = `(${t.count})`;
    $('sumSubtotal').textContent = kwd(t.subtotal);
    $('sumDiscountRow').hidden = !t.discount;
    $('sumCoupon').textContent = coupon ? `(${coupon})` : '';
    $('sumDiscount').textContent = `− ${kwd(t.discount)}`;
    $('sumShipping').innerHTML = empty ? '—' : t.shipping ? kwd(t.shipping) : '<span class="free">مجاني</span>';
    $('sumTotal').textContent = kwd(t.total);
    $('shipEta').textContent = t.ship.eta;
    $('stickyTotal').textContent = kwd(t.total);
    $('cartSticky').hidden = empty;
    $('checkoutBtn').disabled = empty;

    // رسالة الكوبون
    const msg = $('couponMsg');
    if (t.couponError) { msg.textContent = t.couponError; msg.className = 'coupon-msg err'; }
    else if (coupon && COUPONS[coupon]) {
      msg.innerHTML = `✓ تم تطبيق ${COUPONS[coupon].label} <button type="button" class="link-btn" id="removeCoupon">إزالة</button>`;
      msg.className = 'coupon-msg ok';
    }

    renderRecommend(t.items);
  }

  // ===== قد يعجبك أيضاً: 6 منتجات ليست في السلة =====
  function renderRecommend(items) {
    const inCart = new Set(items.map(i => i.id));
    const picks = Catalog.all.filter(p => !inCart.has(p.id) && p.section !== 'phones')
      .filter((p, idx, arr) => arr.findIndex(x => x.name === p.name) === idx)
      .slice(0, 6);
    $('recommendGrid').innerHTML = picks.map(p => Catalog.card(p.raw, p.section, Number(p.id.split('-').pop()))).join('');
  }

  // ===== الأحداث =====
  $('cartItems').addEventListener('click', e => {
    const btn = e.target.closest('[data-act]');
    if (!btn) return;
    const row = btn.closest('.citem'), id = row.dataset.id;
    const item = Cart.items().find(i => i.id === id);
    if (!item) return;
    const act = btn.dataset.act;
    if (act === 'plus') Cart.setQty(id, item.qty + 1);
    if (act === 'minus') Cart.setQty(id, item.qty - 1);
    if (act === 'del' || act === 'save') {
      row.classList.add('removing');
      setTimeout(() => (act === 'del' ? Cart.remove(id) : Cart.saveForLater(id)), 220);
    }
  });
  $('savedItems').addEventListener('click', e => {
    const btn = e.target.closest('[data-act]');
    if (!btn) return;
    const id = btn.closest('.citem').dataset.id;
    if (btn.dataset.act === 'move') Cart.moveToCart(id);
    if (btn.dataset.act === 'unsave') Cart.removeSaved(id);
  });
  $('clearCart').addEventListener('click', () => {
    if ($('clearCart').dataset.confirm) {
      Cart.items().forEach(i => Cart.remove(i.id));
      delete $('clearCart').dataset.confirm;
      $('clearCart').textContent = 'حذف كل المنتجات';
      return;
    }
    // تأكيد بضغطة ثانية بدل نافذة المتصفح
    $('clearCart').dataset.confirm = '1';
    $('clearCart').textContent = 'اضغط مرة أخرى للتأكيد';
    setTimeout(() => { delete $('clearCart').dataset.confirm; $('clearCart').textContent = 'حذف كل المنتجات'; }, 3000);
  });

  // الكوبون
  $('couponForm').addEventListener('submit', e => {
    e.preventDefault();
    const code = $('couponInput').value.trim().toUpperCase();
    const msg = $('couponMsg');
    if (!code) { msg.textContent = 'اكتب كود الخصم.'; msg.className = 'coupon-msg err'; return; }
    if (!COUPONS[code]) { msg.textContent = 'هذا الكود غير صحيح أو منتهي.'; msg.className = 'coupon-msg err'; return; }
    coupon = code;
    store.set('cart-coupon', coupon);
    $('couponInput').value = '';
    render();
  });
  $('couponMsg').addEventListener('click', e => {
    if (e.target.id !== 'removeCoupon') return;
    coupon = '';
    store.set('cart-coupon', '');
    $('couponMsg').textContent = '';
    $('couponMsg').className = 'coupon-msg';
    render();
  });

  // الدفع: صفحة الدفع تُبنى في خطوة الطلبات
  const checkout = () => {
    $('checkoutMsg').textContent = 'إتمام الطلب سيتوفر قريباً.';
    setTimeout(() => { $('checkoutMsg').textContent = ''; }, 3000);
  };
  $('checkoutBtn').addEventListener('click', checkout);
  $('stickyCheckout').addEventListener('click', () => { checkout(); $('checkoutBtn').scrollIntoView({ behavior: 'smooth', block: 'center' }); });

  // إضافة من «قد يعجبك أيضاً» مع نفس حركة التحميل
  $('recommendGrid').addEventListener('click', e => {
    const btn = e.target.closest('.pc-add');
    if (!btn || btn.classList.contains('loading')) return;
    const p = Catalog.byId[btn.closest('.pc').dataset.id];
    btn.classList.add('loading');
    btn.disabled = true;
    btn.innerHTML = '<span class="pc-spin" aria-hidden="true"></span>جارٍ الإضافة…';
    setTimeout(() => {
      Cart.add({ id: p.id, name: p.name, img: p.img, price: p.price, old: p.old });
      window.scrollTo({ top: 0, behavior: 'smooth' });
    }, 1000);
  });

  document.addEventListener('cart:change', render);
  render();
})();
