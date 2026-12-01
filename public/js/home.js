// الصفحة الرئيسية: صفوف المنتجات بأسلوب أمازون
// بيانات تجريبية للتصميم، تُستبدل ببيانات لوحة التحكم عند ربط المنتجات بالخادم
(function () {
  const IMG = {
    headset: 'images/headset.webp', ear: 'images/earphones.webp', hub: 'images/hub.webp',
    fan: 'images/fan.webp', phoneBlue: 'images/cat-1.webp', phoneBlack: 'images/cat-2.webp'
  };

  // [الاسم، الصورة، السعر، السعر قبل الخصم، التقييم، عدد التقييمات، شارة]
  const SECTIONS = [
    { id: 'headsets', title: 'سماعات جيمنج', products: [
      ['سماعة HyperX Cloud II جيمنج بمايك قابل للفصل، صوت محيطي 7.1', 'headset', 24.900, 32.000, 4.7, 1284, 'الأكثر مبيعاً'],
      ['سماعة أذن HyperX Cloud Earbuds II مع علبة حمل وسدادات إضافية', 'ear', 12.500, 15.000, 4.5, 642, null],
      ['سماعة جيمنج سلكية خفيفة بوسائد مريحة لجلسات اللعب الطويلة', 'headset', 18.750, null, 4.3, 318, null],
      ['سماعة أذن للألعاب بتأخير منخفض ومايك مدمج، أحمر', 'ear', 8.900, 11.500, 4.4, 207, 'عرض محدود'],
      ['سماعة HyperX Cloud II أحمر وأسود، متوافقة مع الجوال والكمبيوتر', 'headset', 26.000, null, 4.8, 956, null],
      ['سماعة أذن سلكية مع مايك وتحكم بالصوت، تشمل 3 مقاسات سدادات', 'ear', 6.250, null, 4.1, 89, null],
      ['سماعة جيمنج احترافية مع إلغاء ضوضاء للمايك', 'headset', 29.500, 35.000, 4.6, 431, 'جديد'],
      ['سماعة أذن ببجي بصوت ثلاثي الأبعاد لتحديد اتجاه الخطوات', 'ear', 9.750, null, 4.2, 156, null]
    ] },
    { id: 'adapters', title: 'أدابترات', products: [
      ['أدابتر جيمنج شفاف RGB متعدد المنافذ HDMI و USB 3.0 و Type-C', 'hub', 19.900, 24.000, 4.6, 512, 'الأكثر مبيعاً'],
      ['موزّع USB-C بإضاءة RGB وشحن PD 100W، 10Gbps', 'hub', 22.500, null, 4.5, 274, null],
      ['قاعدة جوال للألعاب مع منافذ HDMI و USB وتبريد', 'hub', 27.000, 31.500, 4.4, 133, 'عرض محدود'],
      ['أدابتر Type-C إلى HDMI 4K لعرض الجوال على الشاشة', 'hub', 7.500, null, 4.3, 389, null],
      ['محطة توصيل شفافة 8 في 1 لأجهزة الألعاب والجوال', 'hub', 24.750, null, 4.7, 98, 'جديد'],
      ['أدابتر شحن وصوت في نفس الوقت للجوال أثناء اللعب', 'hub', 5.900, 7.000, 4.0, 211, null]
    ] },
    { id: 'chargers', title: 'شواحن', products: [
      ['شاحن جيمنج سريع 65W مع منفذين Type-C و USB', 'hub', 9.900, 12.500, 4.6, 742, 'الأكثر مبيعاً'],
      ['شاحن سريع 120W للجوالات المدعومة مع كابل', 'hub', 14.500, null, 4.5, 365, null],
      ['قاعدة شحن جيمنج بإضاءة RGB وتبريد مدمج', 'fan', 16.750, 19.900, 4.4, 128, 'عرض محدود'],
      ['شاحن سيارة سريع 45W بمنفذين', 'hub', 6.500, null, 4.2, 196, null],
      ['شاحن مغناطيسي لاسلكي مع مروحة تبريد', 'fan', 13.250, null, 4.3, 87, 'جديد'],
      ['شاحن جداري صغير 30W Type-C', 'hub', 4.750, 5.500, 4.1, 403, null]
    ] },
    { id: 'fans', title: 'مراوح تبريد', products: [
      ['مروحة تبريد RedMagic مغناطيسية بإضاءة RGB للجوال', 'fan', 17.900, 21.000, 4.8, 1093, 'الأكثر مبيعاً'],
      ['مروحة تبريد ببجي بمشبك قابل للتعديل وتبريد سريع', 'fan', 11.500, null, 4.5, 538, null],
      ['مروحة تبريد كربون فايبر بشاشة حرارة', 'fan', 19.750, 23.000, 4.6, 247, 'عرض محدود'],
      ['مروحة تبريد صامتة للجوال مع شحن مرور', 'fan', 9.900, null, 4.2, 176, null],
      ['مروحة تبريد مغناطيسية نحيفة لأجهزة MagSafe', 'fan', 13.000, null, 4.4, 92, 'جديد'],
      ['مروحة تبريد احترافية بتبريد أشباه الموصلات', 'fan', 22.500, 26.000, 4.7, 311, null]
    ] },
    { id: 'phones', title: 'هواتف الألعاب', products: [
      ['RedMagic 10 Pro أزرق، 512GB، شاشة 120Hz وتبريد نشط', 'phoneBlue', 289.000, 319.000, 4.8, 864, 'الأكثر مبيعاً'],
      ['RedMagic 10 Pro أسود، 512GB، معالج Snapdragon', 'phoneBlack', 279.000, 309.000, 4.7, 702, null],
      ['RedMagic 10 Pro أزرق، 256GB', 'phoneBlue', 249.000, null, 4.6, 315, 'عرض محدود'],
      ['RedMagic 10 Pro أسود، 1TB، إصدار المحترفين', 'phoneBlack', 339.000, 365.000, 4.9, 128, 'جديد'],
      ['RedMagic 10 Pro أزرق مع مروحة تبريد هدية', 'phoneBlue', 299.000, null, 4.8, 96, null]
    ] }
  ];

  // ===== أقسام بعرض شبكة (بدون تمرير): 12 منتجاً لتمتلئ الصفوف على كل المقاسات =====
  const bySection = id => SECTIONS.find(x => x.id === id).products;
  const pick = (list, badge) => list.map(([id, i]) => {
    const p = [...bySection(id)[i]];
    if (badge !== undefined) p[6] = badge;
    return p;
  });
  SECTIONS.push(
    { id: 'deals', title: 'عروض اليوم', layout: 'grid', products: pick([
      ['headsets', 0], ['fans', 0], ['adapters', 0], ['chargers', 0], ['headsets', 1], ['fans', 2],
      ['adapters', 2], ['chargers', 2], ['headsets', 3], ['fans', 5], ['phones', 0], ['headsets', 6]
    ], 'عرض محدود') },
    { id: 'new', title: 'وصل حديثاً', layout: 'grid', products: pick([
      ['phones', 3], ['headsets', 6], ['fans', 4], ['adapters', 4], ['chargers', 4], ['headsets', 4],
      ['adapters', 1], ['fans', 1], ['chargers', 1], ['headsets', 2], ['fans', 3], ['adapters', 3]
    ], 'جديد') },
    { id: 'best', title: 'الأكثر مبيعاً', layout: 'grid', products: pick([
      ['phones', 0], ['headsets', 0], ['fans', 0], ['adapters', 0], ['chargers', 0], ['phones', 1],
      ['headsets', 4], ['fans', 2], ['adapters', 1], ['chargers', 1], ['headsets', 7], ['fans', 1]
    ], 'الأكثر مبيعاً') }
  );

  const fmt = n => n.toFixed(3);
  // السعر بأسلوب أمازون: الرقم الكبير والفلوس أصغر
  const priceHtml = n => {
    const [whole, fils] = fmt(n).split('.');
    return `<span class="pc-price"><span class="pc-cur">د.ك</span><span class="pc-whole">${whole}</span><span class="pc-fils">.${fils}</span></span>`;
  };

  function card(p, sectionId, i) {
    const [name, img, price, old, , , badge] = p;   // التقييم غير معروض حالياً
    const off = old ? Math.round((1 - price / old) * 100) : 0;
    return `<article class="pc" data-id="${sectionId}-${i}">
      <a href="#" class="pc-img">
        ${badge ? `<span class="pc-badge${badge === 'الأكثر مبيعاً' ? ' best' : ''}">${badge}</span>` : ''}
        <img src="${IMG[img]}" alt="${name}" loading="lazy">
      </a>
      <div class="pc-body">
        <a href="#" class="pc-name">${name}</a>
        <div class="pc-prices">
          ${off ? `<span class="pc-off">-${off}%</span>` : ''}
          ${priceHtml(price)}
        </div>
        ${old ? `<div class="pc-old">السعر السابق: <s>${fmt(old)} د.ك</s></div>` : ''}
        <button type="button" class="pc-add">أضف إلى السلة</button>
      </div>
    </article>`;
  }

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

  // ===== السلة (مؤقتاً في المتصفح حتى نبني السلة في الخادم) =====
  const KEY = 'matjari-cart';
  const readCart = () => { try { return JSON.parse(localStorage.getItem(KEY)) || {}; } catch (e) { return {}; } };
  const saveCart = c => { try { localStorage.setItem(KEY, JSON.stringify(c)); } catch (e) { /* التخزين غير متاح */ } };
  function showCount() {
    const n = Object.values(readCart()).reduce((a, b) => a + b, 0);
    const c = document.getElementById('cartCount');
    if (c) c.textContent = n;
    document.querySelectorAll('.nbar-count').forEach(b => { b.textContent = n > 0 ? n : ''; });
  }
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
    const n = Object.values(readCart()).reduce((a, b) => a + b, 0);
    pop.querySelector('.cp-count').textContent = `(${n})`;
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
    e.preventDefault();   // صفحة السلة تُبنى في خطوة السلة والطلبات
    hidePop();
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
    const cart = readCart();
    cart[id] = (cart[id] || 0) + 1;
    saveCart(cart);
    showCount();
    btn.textContent = '✓ أُضيف';
    btn.classList.add('done');
    setTimeout(() => { btn.textContent = 'أضف إلى السلة'; btn.classList.remove('done'); }, 1400);
    showPop(byId[id]);
    const cartIcon = document.querySelector('.cart');
    cartIcon?.classList.remove('bump');
    void cartIcon?.offsetWidth;
    cartIcon?.classList.add('bump');
  }

  showCount();
})();
