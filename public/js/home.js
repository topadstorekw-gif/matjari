// الصفحة الرئيسية: صفوف المنتجات بأسلوب أمازون
// بيانات تجريبية للتصميم، تُستبدل ببيانات لوحة التحكم عند ربط المنتجات بالخادم
(function () {
  const { IMG, SECTIONS, card, fmt } = Catalog;

  const root = document.getElementById('productRows');
  if (!root) return;
  root.innerHTML = SECTIONS.map(s => `
    <section class="prow" aria-labelledby="t-${s.id}">
      <div class="prow-head">
        <h2 id="t-${s.id}">${s.title}</h2>
        <a href="#" class="prow-all">عرض الكل<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg></a>
      </div>
      ${s.layout === 'grid'
        ? `<div class="prow-grid">${s.products.map((p, i) => card(p, s.id, i)).join('')}</div>`
        : `<div class="prow-scroll">
        <button type="button" class="prow-arrow prev" aria-label="السابق"><svg viewBox="0 0 24 24"><path d="m9 6 6 6-6 6"/></svg></button>
        <div class="prow-track">${s.products.map((p, i) => card(p, s.id, i)).join('')}</div>
        <button type="button" class="prow-arrow next" aria-label="التالي"><svg viewBox="0 0 24 24"><path d="m15 6-6 6 6 6"/></svg></button>
      </div>`}
    </section>`).join('');

  // أسهم التمرير (الديسكتوب)
  root.querySelectorAll('.prow-scroll').forEach(box => {
    const track = box.querySelector('.prow-track');
    const step = () => track.clientWidth * 0.8;
    // في الصفحات العربية: "التالي" يحرّك المحتوى لليسار (قيمة سالبة)
    box.querySelector('.next').addEventListener('click', () => track.scrollBy({ left: -step(), behavior: 'smooth' }));
    box.querySelector('.prev').addEventListener('click', () => track.scrollBy({ left: step(), behavior: 'smooth' }));
    const update = () => {
      const max = track.scrollWidth - track.clientWidth;
      const pos = Math.abs(track.scrollLeft);
      box.querySelector('.prev').hidden = pos < 5;
      box.querySelector('.next').hidden = pos > max - 5;
    };
    track.addEventListener('scroll', update, { passive: true });
    window.addEventListener('resize', update);
    update();
  });

  // السلة نفسها في js/cart.js (مشتركة بين كل الصفحات)
  // ===== نافذة «تمت الإضافة إلى السلة» =====
  const byId = {};
  SECTIONS.forEach(sec => sec.products.forEach((p, i) => { byId[`${sec.id}-${i}`] = p; }));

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
  function showPop(p) {
    const [name, img, price] = p;
    pop.querySelector('.cp-img img').src = IMG[img];
    pop.querySelector('.cp-name').textContent = name;
    pop.querySelector('.cp-price').textContent = `${fmt(price)} د.ك`;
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

  root.addEventListener('click', e => {
    const btn = e.target.closest('.pc-add');
    if (!btn || btn.classList.contains('loading')) return;
    const id = btn.closest('.pc').dataset.id;
    // حركة خفيفة لمدة ثانية قبل الإضافة
    btn.classList.add('loading');
    btn.disabled = true;
    btn.innerHTML = '<span class="pc-spin" aria-hidden="true"></span>جارٍ الإضافة…';
    setTimeout(() => addToCart(btn, id), 1000);
  });

  function addToCart(btn, id) {
    btn.classList.remove('loading');
    btn.disabled = false;
    const [name, img, price, old] = byId[id];
    Cart.add({ id, name, img: IMG[img], price, old });
    btn.textContent = '✓ أُضيف';
    btn.classList.add('done');
    setTimeout(() => { btn.textContent = 'أضف إلى السلة'; btn.classList.remove('done'); }, 1400);
    showPop(byId[id]);
    const cartIcon = document.querySelector('.cart');
    cartIcon?.classList.remove('bump');
    void cartIcon?.offsetWidth;
    cartIcon?.classList.add('bump');
  }

})();
