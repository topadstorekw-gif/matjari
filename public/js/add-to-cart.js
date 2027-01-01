// زر «أضف إلى السلة» في أي بطاقة منتج + نافذة «تمت الإضافة إلى السلة بنجاح»
// مشترك بين كل الصفحات (يحتاج js/cart.js و js/products.js)
(function () {
  const pop = document.createElement('div');
  pop.className = 'cart-pop';
  pop.setAttribute('role', 'status');
  pop.setAttribute('aria-live', 'polite');
  pop.innerHTML = `
    <div class="cp-head">
      <span class="cp-ok"><svg viewBox="0 0 24 24"><path d="m5 12 5 5 9-10"/></svg></span>
      <b>تمت الإضافة إلى السلة بنجاح</b>
      <button type="button" class="cp-x" aria-label="إغلاق"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
    </div>
    <div class="cp-item">
      <span class="cp-img"><img alt=""></span>
      <div class="cp-info"><p class="cp-name"></p><span class="cp-price"></span></div>
    </div>
    <div class="cp-actions">
      <button type="button" class="cp-btn cp-continue">متابعة التسوق</button>
      <a href="#" class="cp-btn cp-cart">التوجه للسلة <span class="cp-count"></span></a>
    </div>
    <span class="cp-bar"></span>`;
  document.body.appendChild(pop);

  const DURATION = 5000;
  let hideTimer, remaining = DURATION, startedAt = 0;
  function hidePop() {
    clearTimeout(hideTimer);
    pop.classList.remove('on');
    pop.classList.add('out');   // يخرج بالسحب لليسار
  }
  function startTimer(ms) {
    clearTimeout(hideTimer);
    startedAt = Date.now();
    remaining = ms;
    hideTimer = setTimeout(hidePop, ms);
  }
  function showPop(p, qty = 1) {
    const { name, img, price } = p;
    pop.querySelector('.cp-img img').src = img;
    pop.querySelector('.cp-name').textContent = name;
    pop.querySelector('.cp-price').innerHTML = qty > 1
      ? `<bdi>${(price * qty).toFixed(3)} د.ك</bdi><small class="cp-qty">الكمية: <bdi dir="ltr">${qty}</bdi></small>`
      : `${Number(price).toFixed(3)} د.ك`;
    pop.querySelector('.cp-count').textContent = `(${Cart.count()})`;
    // إعادة تشغيل الحركة وشريط العد التنازلي
    pop.classList.remove('on', 'out', 'paused');
    void pop.offsetWidth;
    pop.classList.add('on');
    startTimer(DURATION);
  }
  // إيقاف العد عند وضع الماوس أو اللمس، واستكماله بعد ذلك
  pop.addEventListener('mouseenter', () => {
    if (!pop.classList.contains('on')) return;
    clearTimeout(hideTimer);
    remaining -= Date.now() - startedAt;
    pop.classList.add('paused');
  });
  pop.addEventListener('mouseleave', () => {
    if (!pop.classList.contains('on')) return;
    pop.classList.remove('paused');
    startTimer(Math.max(remaining, 800));
  });
  pop.querySelector('.cp-x').addEventListener('click', hidePop);
  pop.querySelector('.cp-continue').addEventListener('click', hidePop);
  pop.querySelector('.cp-cart').addEventListener('click', e => {
    e.preventDefault();
    hidePop();
    Cart.open();
  });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && pop.classList.contains('on')) hidePop(); });
  // متاحة لصفحة المنتج وغيرها
  window.CartPop = { show: showPop, hide: hidePop };


  // كل أزرار «أضف إلى السلة» في الصفحة (حتى التي تُضاف لاحقاً)
  document.addEventListener('click', e => {
    const btn = e.target.closest('.pc-add');
    if (!btn || btn.disabled || btn.classList.contains('loading')) return;
    if (document.body.classList.contains('purchase-off')) return;
    const p = Catalog.byId[btn.closest('.pc')?.dataset.id];
    if (!p) return;
    if (p.choose) { location.href = btn.closest('.pc').querySelector('a.pc-img')?.href || p.choose; return; }   // اللون المختار على هذه البطاقة
    // حركة خفيفة لمدة ثانية قبل الإضافة
    btn.classList.add('loading');
    btn.disabled = true;
    btn.innerHTML = '<span class="pc-spin" aria-hidden="true"></span>جارٍ الإضافة…';
    setTimeout(() => {
      btn.classList.remove('loading');
      btn.disabled = false;
      Cart.add({ id: p.id, name: p.name, img: p.img, price: p.price, old: p.old, ...(p.preorder ? { preorder: true } : {}) });
      btn.textContent = '✓ أُضيف';
      btn.classList.add('done');
      setTimeout(() => { btn.textContent = p.preorder ? 'احجز الآن' : 'أضف إلى السلة'; btn.classList.remove('done'); }, 1400);
      showPop(p);
      const cartIcon = document.querySelector('.cart');
      cartIcon?.classList.remove('bump');
      void cartIcon?.offsetWidth;
      cartIcon?.classList.add('bump');
    }, 1000);
  });
})();
