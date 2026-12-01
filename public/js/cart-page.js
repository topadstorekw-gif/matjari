// صفحة سلة المشتريات
// الشحن والكوبونات هنا للعرض فقط، والتحقق الحقيقي يكون في الخادم عند إتمام الطلب
(function () {
  const $ = id => document.getElementById(id);
  const fmt = n => Number(n).toFixed(3);
  const kwd = n => `${fmt(n)} د.ك`;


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
  let coupon = store.get('cart-coupon', '');


  // ===== الحسابات =====
  function totals() {
    const items = Cart.items();
    const subtotal = items.reduce((a, i) => a + i.price * i.qty, 0);
    const count = items.reduce((a, i) => a + i.qty, 0);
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
    // التوصيل يُختار ويُحسب في صفحة الدفع
    return { items, count, subtotal, discount, freeShip: freeShipCoupon, total: subtotal - discount, couponError };
  }

  // ===== عرض المنتجات =====
  function itemRow(i) {
    const off = i.old ? Math.round((1 - i.price / i.old) * 100) : 0;
    const name = i.name.replace(/"/g, '');
    return `<li class="citem" data-id="${i.id}">
      <a href="${String(i.id).startsWith('db-') ? '/item/' + String(i.id).slice(3) : '#'}" class="ci-img"><img src="${i.img}" alt=""></a>
      <div class="ci-info">
        <a href="${String(i.id).startsWith('db-') ? '/item/' + String(i.id).slice(3) : '#'}" class="ci-name">${i.name}</a>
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
      <a href="${String(i.id).startsWith('db-') ? '/item/' + String(i.id).slice(3) : '#'}" class="ci-img"><img src="${i.img}" alt=""></a>
      <div class="ci-info">
        <a href="${String(i.id).startsWith('db-') ? '/item/' + String(i.id).slice(3) : '#'}" class="ci-name">${i.name}</a>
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
    $('sumShipping').innerHTML = empty ? '—' : t.freeShip ? '<span class="free">مجاني</span>' : '<span class="later">يُحدد عند الدفع</span>';
    $('sumTotal').textContent = kwd(t.total);
    $('stickyTotal').textContent = kwd(t.total);
    $('cartSticky').hidden = empty;
    $('checkoutBtn').classList.toggle('disabled', empty);

    // رسالة الكوبون
    const msg = $('couponMsg');
    if (t.couponError) { msg.textContent = t.couponError; msg.className = 'coupon-msg err'; }
    else if (coupon && COUPONS[coupon]) {
      msg.innerHTML = `✓ تم تطبيق ${COUPONS[coupon].label} <button type="button" class="link-btn" id="removeCoupon">إزالة</button>`;
      msg.className = 'coupon-msg ok';
    }

    renderRecommend(t.items);
  }

  // ===== قد يعجبك أيضاً: الأكثر مبيعاً من قاعدة البيانات (بدون منتجات السلة) =====
  let recKey = null;
  function renderRecommend(items) {
    const ids = items.map(i => String(i.id)).filter(id => id.startsWith('db-')).map(id => id.slice(3)).sort();
    const key = ids.join(',');
    if (key === recKey) return;
    recKey = key;
    const grid = $('recommendGrid'), box = grid.closest('section') || grid.parentElement;
    if (typeof Api === 'undefined') { box.hidden = true; return; }
    if (!grid.children.length) grid.innerHTML = Catalog.skeleton(6);
    Api.get('recommend?limit=6&exclude=' + key).then(r => {
      if (key !== recKey) return;
      box.hidden = !r.products.length;
      grid.innerHTML = r.products.map(Catalog.dbCard).join('');
    }).catch(() => { box.hidden = true; });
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



  document.addEventListener('cart:change', render);
  render();
})();
