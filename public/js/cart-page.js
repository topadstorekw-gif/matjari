// صفحة سلة المشتريات
// الشحن والكوبونات هنا للعرض فقط، والتحقق الحقيقي يكون في الخادم عند إتمام الطلب
(function () {
  const $ = id => document.getElementById(id);
  const fmt = n => Number(n).toFixed(3);
  const kwd = n => `${fmt(n)} د.ك`;


  // الكوبونات والعروض من لوحة التحكم: الخصم يحسبه الخادم (POST /api/cart/discount)
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  let disc = { coupon: null, error: null, offer: null, codes_enabled: !document.getElementById('couponForm')?.hidden }, discKey = null, discTimer = null;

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
    const applied = count ? (disc.coupon || disc.offer) : null;
    const discount = applied ? Math.min(Math.round(applied.discount * 1000) / 1000, subtotal) : 0;
    // التوصيل يُختار ويُحسب في صفحة الدفع
    return { items, count, subtotal, discount, applied, freeShip: !!(applied && applied.free_shipping), total: subtotal - discount };
  }

  // ===== عرض المنتجات =====
  function itemRow(i) {
    const off = i.old ? Math.round((1 - i.price / i.old) * 100) : 0;
    const name = i.name.replace(/"/g, '');
    return `<li class="citem" data-id="${i.id}">
      <a href="${String(i.id).startsWith('db-') ? '/item/' + String(i.id).split('-')[1] : '#'}" class="ci-img"><img src="${i.img}" alt=""></a>
      <div class="ci-info">
        <a href="${String(i.id).startsWith('db-') ? '/item/' + String(i.id).split('-')[1] : '#'}" class="ci-name">${i.name}</a>
        ${i.preorder ? '<span class="ci-stock pre">حجز مسبق — يُشحن عند توفره</span>' : '<span class="ci-stock">متوفر في المخزون</span>'}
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
      <a href="${String(i.id).startsWith('db-') ? '/item/' + String(i.id).split('-')[1] : '#'}" class="ci-img"><img src="${i.img}" alt=""></a>
      <div class="ci-info">
        <a href="${String(i.id).startsWith('db-') ? '/item/' + String(i.id).split('-')[1] : '#'}" class="ci-name">${i.name}</a>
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
    $('sumDiscountRow').querySelector('dt').firstChild.textContent = t.applied && t.applied.auto ? 'العرض ' : 'الخصم ';
    $('sumCoupon').textContent = t.applied ? `(${t.applied.code || t.applied.title})` : '';
    $('sumDiscount').textContent = `− ${kwd(t.discount)}`;
    $('sumShipping').innerHTML = empty ? '—' : t.freeShip ? '<span class="free">مجاني</span>' : '<span class="later">يُحدد عند الدفع</span>';
    $('sumTotal').textContent = kwd(t.total);
    const vat = document.querySelector('.sum-vat'); if (vat) vat.hidden = !!t.freeShip;
    $('stickyTotal').textContent = kwd(t.total);
    $('cartSticky').hidden = empty;
    $('checkoutBtn').classList.toggle('disabled', empty);

    // رسالة الكوبون والعرض التلقائي
    $('couponForm').hidden = disc.codes_enabled === false;
    const msg = $('couponMsg');
    if (coupon && disc.error) {
      msg.innerHTML = `${esc(disc.error)} <button type="button" class="link-btn" id="removeCoupon">إزالة الكود</button>`;
      msg.className = 'coupon-msg err';
    } else if (coupon && disc.coupon) {
      msg.innerHTML = `✓ تم تطبيق <b dir="ltr">${esc(disc.coupon.code)}</b>: ${esc(disc.coupon.title)}${disc.coupon.title !== disc.coupon.label ? ` (${esc(disc.coupon.label)})` : ''} <button type="button" class="link-btn" id="removeCoupon">إزالة</button>`;
      msg.className = 'coupon-msg ok';
    } else { msg.textContent = ''; msg.className = 'coupon-msg'; }
    const offer = !empty && disc.offer;
    $('offerMsg').hidden = !offer;
    if (offer) $('offerMsg').innerHTML = `🎁 <b>${esc(offer.title)}</b> — ${esc(offer.label)} طُبّق تلقائياً`;

    minOrder(t, empty);
    refreshDiscount(t.items);

    renderRecommend(t.items);
  }

  // ===== الحد الأدنى للطلب لدولة الشحن (الإعدادات ← الشحن) =====
  function minOrder(t, empty) {
    const mins = (window.StoreSettings && window.StoreSettings.min_order) || {};
    let c = 'KW'; try { c = sessionStorage.getItem('cart-country') || 'KW'; } catch (e) { /* */ }
    const min = Number(mins[c] || 0), short = min - t.subtotal;
    const show = !empty && min > 0 && short > 0.0005;
    $('minOrderMsg').hidden = !show;
    if (show) $('minOrderMsg').innerHTML = `الحد الأدنى للطلب <b>${kwd(min)}</b> — أضف منتجات بقيمة <b>${kwd(short)}</b> لإتمام الطلب.`;
    $('checkoutBtn').classList.toggle('disabled', empty || show);
  }
  document.addEventListener('store:status', () => render());

  // ===== قد يعجبك أيضاً: الأكثر مبيعاً من قاعدة البيانات (بدون منتجات السلة) =====
  let recKey = null;
  function renderRecommend(items) {
    const ids = [...new Set(items.map(i => String(i.id)).filter(id => id.startsWith('db-')).map(id => id.split('-')[1]))].sort();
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

  // الخصم من الخادم: يُعاد حسابه عند تغيّر السلة أو الكود
  const payload = (items, code) => ({ items: items.filter(i => String(i.id).startsWith('db-')).map(i => ({ id: String(i.id), qty: i.qty })), code: code || null });
  function refreshDiscount(items) {
    const key = JSON.stringify(payload(items, coupon));
    if (key === discKey || typeof Api === 'undefined') return;
    discKey = key;
    clearTimeout(discTimer);
    discTimer = setTimeout(async () => {
      if (!items.length) { disc = { ...disc, coupon: null, error: null, offer: null }; render(); return; }
      try {
        const r = await Api.post('cart/discount', JSON.parse(key));
        if (key !== discKey) return;
        disc = r;
        render();
      } catch (e) { /* الخصم يُحسب نهائياً عند الطلب */ }
    }, 200);
  }

  // الكوبون
  $('couponForm').addEventListener('submit', async e => {
    e.preventDefault();
    const code = $('couponInput').value.trim().toUpperCase();
    const msg = $('couponMsg'), btn = $('couponForm').querySelector('button');
    if (!code) { msg.textContent = 'اكتب كود الخصم.'; msg.className = 'coupon-msg err'; return; }
    if (!Cart.items().length) { msg.textContent = 'أضف منتجات إلى السلة أولاً.'; msg.className = 'coupon-msg err'; return; }
    btn.disabled = true;
    try {
      const r = await Api.post('cart/discount', payload(Cart.items(), code));
      if (r.coupon) {
        coupon = code; store.set('cart-coupon', coupon);
        $('couponInput').value = '';
        disc = r; discKey = JSON.stringify(payload(Cart.items(), coupon));
      }
      render();
      if (!r.coupon) { msg.textContent = r.error || 'هذا الكود غير صحيح أو منتهي.'; msg.className = 'coupon-msg err'; }
    } catch (err) { msg.textContent = err.message; msg.className = 'coupon-msg err'; }
    btn.disabled = false;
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
