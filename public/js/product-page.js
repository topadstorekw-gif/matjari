// صفحة المنتج: /p/الرابط (من قاعدة البيانات)
(function () {
  const $ = id => document.getElementById(id);
  const kwd = n => `${Number(n).toFixed(3)} د.ك`;
  const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

  // المنتج من قاعدة البيانات: صفحة /p/الرابط يرسلها الخادم مع window.__PRODUCT__
  const x = Object.prototype.hasOwnProperty.call(window, '__PRODUCT__') ? window.__PRODUCT__ : null;
  if (!x) {
    document.querySelectorAll('#pd, .pd-card, #pdRows').forEach(el => { el.hidden = true; });
    $('pdNotFound').hidden = false;
    return;
  }
  // خيارات المنتج (App\Services\ProductOptions): لكل خيار سعره وكميته ورمزه، وصور لونه أولاً ثم الصور العامة
  const O = x.options && x.options.variants && x.options.variants.length ? x.options : null;
  let V = O && (O.variants.find(v => v.id === O.selected) || O.variants[0]);
  const gal = () => {   // نفس ProductOptions::gallery
    if (!V) return x.images;
    const ids = V.key.split('-'), own = x.images.filter(i => i.v && ids.includes(i.v)), any = x.images.filter(i => !i.v);
    return own.length + any.length ? own.concat(any) : x.images;
  };
  const urls = l => l.length ? l.map(i => i.url) : [Catalog.IMG.placeholder];
  const mini = l => l.length ? l.map(i => i.thumb || i.url) : urls(l);
  const altsOf = l => l.length ? l.map(i => i.alt || x.name) : [x.name];
  const first = gal(), gallery = urls(first), tn = mini(first);
  // صورة السلة = المصغّرة (تظهر صغيرة في السلة وإتمام الطلب)، والمعرض والشريط الثابت بالأصلية
  const p = { id: 'db-' + x.id + (V ? '-' + V.id : ''), name: x.name + (V ? ' — ' + V.name : ''), price: x.price, old: x.old, stock: x.stock, img: tn[0], badge: null };
  const d = { desc: x.short_description || '', highlights: x.highlights, gallery, thumbs: tn, sku: x.sku || '—' };
  const brand = x.brand ? { name: x.brand.name, logo: x.brand.logo, slug: x.brand.slug } : null;
  const specs = x.specs.map(s => [s.k, s.v]);
  let alts = altsOf(first);
  const crumbs = x.categories.map(c => `<a href="/c/${encodeURIComponent(c.slug)}">${esc(c.name)}</a><span aria-hidden="true">‹</span>`).join('');
  const offOf = () => p.old ? Math.round((1 - p.price / p.old) * 100) : 0;
  // الخادم يرسم نفس المحتوى (StoreProductController::prerender): نكتب فقط إذا اختلف حتى لا تتحرك الصفحة
  const tpl = document.createElement('template');
  const setHtml = (el, h) => { tpl.innerHTML = h; if (el.innerHTML !== tpl.innerHTML) el.innerHTML = h; };
  const setText = (el, t) => { if (el.textContent !== t) el.textContent = t; };

  // ===== المسار =====
  setHtml($('pdCrumbs'), `<a href="/">الرئيسية</a><span aria-hidden="true">‹</span>${crumbs}<b class="crumb-cur">${esc(x.name)}</b>`);

  // ===== المعلومات =====
  if (p.badge) {
    $('pdBadge').hidden = false;
    $('pdBadge').textContent = p.badge;
    $('pdBadge').classList.toggle('best', p.badge === 'الأكثر مبيعاً');
  }
  setText($('pdTitle'), x.name);
  $('pdBrand').hidden = !brand;
  if (brand) {
    const bh = brand.slug ? `/b/${encodeURIComponent(brand.slug)}` : `/search?q=${encodeURIComponent(brand.name)}`;
    if ($('pdBrand').getAttribute('href') !== bh) $('pdBrand').href = bh;
    setHtml($('pdBrand'), `${brand.logo ? `<img src="${esc(brand.logo)}" alt="" loading="lazy">` : ''}${esc(brand.name)}`);
  }
  // بطاقة العلامة (Services/BrandCard) جاهزة من الخادم بدون صور منتجاتها: جوجل يعرض أحياناً صورة منتج ثاني من الصفحة (انظر holdImgs)،
  // فنضعها بعد أول حركة من العميل، أو مباشرة بعد اكتمال الصفحة إذا وصلها من داخل المتجر
  const bpics = (x.brand && x.brand.pics) || [];
  if (bpics.length) {
    const evs = ['touchstart', 'pointerdown', 'wheel', 'keydown', 'scroll'];
    const move = e => { if (e.movementX !== 0 || e.movementY !== 0) fill(); };   // حركة بمسافة صفر ليست عميلاً
    const fill = () => {
      evs.forEach(t => removeEventListener(t, fill, true));
      removeEventListener('pointermove', move, true);
      document.querySelectorAll('.bdc [data-pic]').forEach(el => {
        const im = new Image();
        im.alt = ''; im.loading = 'lazy'; im.decoding = 'async'; im.src = bpics[el.dataset.pic];
        el.removeAttribute('data-pic');
        el.append(im);
      });
    };
    evs.forEach(t => addEventListener(t, fill, { passive: true, capture: true }));
    addEventListener('pointermove', move, { passive: true, capture: true });
    if (scrollY > 0) fill();
    else if (document.referrer.startsWith(location.origin + '/')) { if (document.readyState === 'complete') fill(); else addEventListener('load', fill, { once: true }); }
  }
  setText($('pdSku'), d.sku);
  // زر نسخ رمز المنتج («تم النسخ ✓» لثانيتين)
  const skuBtn = $('pdSkuCopy');
  if (skuBtn) {
    skuBtn.hidden = d.sku === '—';
    skuBtn.onclick = async () => {
      const t = $('pdSku').textContent.trim();
      try { await navigator.clipboard.writeText(t); }
      catch (e) { const a = document.createElement('textarea'); a.value = t; a.setAttribute('readonly', ''); a.style.cssText = 'position:fixed;opacity:0'; document.body.append(a); a.select(); try { document.execCommand('copy'); } catch (x) {} a.remove(); }
      skuBtn.classList.add('ok'); skuBtn.querySelector('.pd-sku-ok').hidden = false;
      clearTimeout(skuBtn._t); skuBtn._t = setTimeout(() => { skuBtn.classList.remove('ok'); skuBtn.querySelector('.pd-sku-ok').hidden = true; }, 2000);
    };
  }
  function drawPrice() {
    const off = offOf();
    setText($('pdPrice'), kwd(p.price));
    $('pdOld').hidden = $('pdOff').hidden = !off;
    if (off) { setText($('pdOld'), kwd(p.old)); setHtml($('pdOff'), `خصم <bdi dir="ltr">${off}%</bdi>`); }
  }
  drawPrice();
  // مدة الضمان بصيغة واضحة: سنة كاملة، سنتين، 6 أشهر…
  function wrLabel(m) {
    m = +m;
    if (m % 12 === 0) { const y = m / 12; return y === 1 ? 'سنة كاملة' : y === 2 ? 'سنتين' : y <= 10 ? `${y} سنوات` : `${y} سنة`; }
    return m === 1 ? 'شهر واحد' : m === 2 ? 'شهرين' : m <= 10 ? `${m} أشهر` : `${m} شهر`;
  }
  // الحجز المسبق: المنتج النافد يُطلب الآن ويُشحن عند توفره
  let pre = p.stock === 0 && !!x.preorder;
  // «آخر قطعة / متبقي 3 قطع» يمكن إيقافه من لوحة التحكم ← الإعدادات
  // الخادم يرسمه بالإعدادات الحقيقية (data-st): أول مرة لا نعيده بإعدادات آخر زيارة، وبعد store:status نكتب فقط إذا تغيّر
  const stEl = $('pdStock');
  // نفس StoreProductController::stockHtml
  const stockHtml = t => esc(t).replace(/^● /, '<i>● </i>').replace(/( في المخزون| حالياً| فقط)$/, '<u>$1</u>');
  function drawStock(e) {
    if (!e && stEl.dataset.st) return;
    const low = p.stock > 0 && p.stock <= (window.LOW_MAX || 5) && !document.documentElement.classList.contains('no-low-stock');
    const stockText = p.stock === 0 ? (pre ? 'متاح للحجز المسبق' + (x.preorder_note ? ' — ' + x.preorder_note : '') : 'غير متوفر حالياً') : low ? (p.stock === 1 ? 'آخر قطعة متبقية' : `متبقي ${p.stock} قطع فقط`) : 'متوفر في المخزون';
    const cls = `pd-stock ${p.stock === 0 ? (pre ? 'low' : 'out') : low ? 'low' : 'in'}`;
    if (stEl.dataset.st === `● ${stockText}` && stEl.className === cls) return;
    stEl.dataset.st = `● ${stockText}`;
    stEl.dataset.k = p.stock === 0 ? (pre ? 'pre' : 'out') : low ? 'low' : 'in';
    stEl.innerHTML = stockHtml(`● ${stockText}`);
    stEl.className = cls;
  }
  drawStock();
  document.addEventListener('store:status', () => drawStock(true));
  // مدة الضمان (من «مدة الضمان» في تحرير المنتج)
  if (x && x.warranty_months) {
    $('pdWarranty').hidden = false;
    setHtml($('pdWarranty'), `<span class="pd-w-ic"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2.5 4.5 5.3v5.9c0 4.8 3.2 8.9 7.5 10.3 4.3-1.4 7.5-5.5 7.5-10.3V5.3L12 2.5Z"/><path d="m8.6 12 2.4 2.4 4.4-4.6"/></svg></span>
      <span class="pd-w-tx"><b>ضمان ${wrLabel(x.warranty_months)}</b><small>كفالة من المتجر تبدأ من يوم الشراء</small></span><span class="pd-w-ok">مضمون</span>`);
  }
  setText($('pdShort'), d.desc);
  $('pdShort').hidden = !d.desc;
  setHtml($('pdHighlights'), d.highlights.map(h => `<li>${esc(h)}</li>`).join(''));
  // وصف المحرر: HTML نظّفه الخادم قبل الحفظ
  if (x && x.description) { $('pdDesc').innerHTML = x.description; $('pdDesc').classList.add('pd-rich'); } else $('pdDesc').textContent = d.desc || 'لا يوجد وصف لهذا المنتج.';
  // جدول المواصفات (js/spec-table.js — نفس الشكل في كل تصاميم الصفحة، والأيقونة من specs[].icon أو تلقائية)
  $('pdSpecs').innerHTML = window.SpecTable ? SpecTable.html(x.specs, brand) : specs.map(([k, v]) => `<p><b>${esc(k)}:</b> ${esc(v)}</p>`).join('');
  document.querySelector('.pd-tabs [data-tab="specs"]').hidden = !specs.length;

  // ===== الكمية والشراء =====
  const maxOf = () => pre ? 5 : Math.max(1, Math.min(p.stock || 1, 10));
  let maxQty = maxOf(), qty = 1;
  function setQty(n) {
    qty = Math.max(1, Math.min(n, maxQty));
    setText($('pdQty'), String(qty));
    $('pdMinus').disabled = qty <= 1;
    $('pdPlus').disabled = qty >= maxQty;
  }
  $('pdPlus').addEventListener('click', () => setQty(qty + 1));
  $('pdMinus').addEventListener('click', () => setQty(qty - 1));
  setQty(1);

  const addBtn = $('pdAdd'), nowBtn = $('pdNow');
  const ready = [addBtn.innerHTML, nowBtn.innerHTML];   // نص الزرين والمنتج متوفر (بأيقوناتهما)
  function drawBuy() {
    const out = p.stock === 0 && !pre, busy = addBtn.classList.contains('loading') || addBtn.classList.contains('done');
    if (out) [$('pdPlus'), $('pdMinus')].forEach(b => { b.disabled = true; });
    if (O || out) { nowBtn.disabled = out; if (!busy) addBtn.disabled = out; }
    if (pre) {
      if (!busy) setText(addBtn, 'احجز الآن');
      setText(nowBtn, 'احجز واطلب الآن');
    } else if (out) { if (!busy) setText(addBtn, 'غير متوفر'); }
    else if (O && !busy) setHtml(addBtn, ready[0]);
    if (O && !pre) setHtml(nowBtn, ready[1]);
  }
  drawBuy();
  const addAll = () => { const l = { id: p.id, name: p.name, img: p.img, price: p.price, old: p.old, ...(pre ? { preorder: true } : {}) }, n = qty; return () => { for (let i = 0; i < n; i++) Cart.add(l); return [l, n]; }; };
  const addLabel = addBtn.innerHTML;
  addBtn.addEventListener('click', () => {
    if (addBtn.classList.contains('loading') || document.body.classList.contains('purchase-off')) return;
    addBtn.classList.add('loading');
    addBtn.innerHTML = '<span class="pc-spin" aria-hidden="true"></span>جارٍ الإضافة…';
    const add = addAll();   // الخيار وقت الضغط، حتى لو غيّر العميل اللون قبل ما تخلص الإضافة
    setTimeout(() => {
      const [item, n] = add();
      addBtn.classList.remove('loading');
      addBtn.classList.add('done');
      addBtn.textContent = '✓ تمت الإضافة';
      window.CartPop?.show(item, n);
      const cartIcon = document.querySelector('.cart');
      cartIcon?.classList.remove('bump'); void cartIcon?.offsetWidth; cartIcon?.classList.add('bump');
      setTimeout(() => { addBtn.innerHTML = addLabel; addBtn.classList.remove('done'); if (O) drawBuy(); }, 1200);
    }, 700);
  });
  nowBtn.addEventListener('click', () => { if (document.body.classList.contains('purchase-off')) return; addAll()(); location.href = '/checkout'; });

  // ===== الصور: أسهم، عدّاد، حركة انتقال، وتكبير عند مرور الماوس =====
  let imgs = d.gallery;
  const img = $('pdImg');
  let cur = 0;
  const drawThumbs = () => setHtml($('pdThumbs'), imgs.map((src, i) =>
    `<button type="button" role="tab" class="pd-thumb${i ? '' : ' on'}" aria-selected="${!i}" aria-label="الصورة ${i + 1}" data-i="${i}"><img src="${d.thumbs[i] || src}" alt="" loading="lazy"></button>`).join(''));
  drawThumbs();
  // الصورة تُحمّل وتُفك قبل عرضها: لو بدأت الحركة قبلها تدخل الصورة القديمة مرة ثانية ثم تتبدل فجأة
  let pics = [];
  const pic = i => {
    i = (i + imgs.length) % imgs.length;
    if (!pics[i]) {
      const el = new Image();
      el.src = imgs[i];
      const own = pics, o = own[i] = { el };
      o.ready = el.decode().then(() => { o.ok = true; }, () => { own[i] = null; });   // فشل التحميل: نعيد المحاولة المرة الجاية
    }
    return pics[i].ready;
  };
  const aheadOf = () => imgs.length > 1 && !navigator.connection?.saveData;
  let ahead = aheadOf();
  const near = () => { if (ahead) { pic(cur + 1); pic(cur - 1); } };   // العميل يقلّب الصور: المجاورة تجهز قبل دورها
  // ===== الانتقال بين الصور: القديمة تطلع والجديدة تدخل ملاصقة لها (سحب أو سهم أو مصغّرة).
  // الجديدة طبقة ثانية (.pd-gh) وتبقى فوق لين #pdImg يجهّز نفس الصورة ويرسمها، فلا وميض ولا قفزة
  const main = $('pdMain');
  const wrap = i => (i + imgs.length) % imgs.length;
  const px = (el, v) => { el.style.transition = 'none'; el.style.transform = `translateX(${v}px)`; };
  const xOf = el => new DOMMatrix(getComputedStyle(el).transform).m41;
  let turn = 0, ghost = null, gi = -1, move = null, resting = false;
  const tile = i => {   // طبقة الصورة i: الكبيرة إن كانت جاهزة، وإلا المصغّرة فوراً
    if (!ghost) {
      ghost = new Image();
      ghost.className = 'pd-gh'; ghost.alt = ''; ghost.decoding = 'sync'; ghost.draggable = false;
      const g = ghost;
      g.onload = () => main.fit?.(g);
      main.append(g);
    }
    if (gi === i) return;
    gi = i;
    pic(i);
    ghost.src = pics[i]?.ok ? imgs[i] : d.thumbs[i] || imgs[i];
    if (ghost.complete) main.fit?.(ghost);
  };
  const reveal = () => {   // #pdImg مكان الطبقة
    resting = false;
    main.fit?.(img);
    ghost?.remove(); ghost = null; gi = -1;
    img.style.visibility = ''; img.style.transition = 'none'; img.style.transform = '';
    void img.offsetWidth;
    img.style.transition = '';
  };
  const sharp = async () => {   // المصغّرة تتبدل بالكبيرة أول ما توصل، وإذا انقطعت الشبكة تبقى المصغّرة
    const at = cur, my = turn;
    if (img.getAttribute('src') === imgs[at]) return;
    await pic(at);
    if (my === turn && pics[at]) { img.decoding = 'sync'; img.src = imgs[at]; }
  };
  const settle = now => {   // خلصت الحركة، أو قطعها العميل بحركة جديدة (now)
    const { go, a, b } = move, g = ghost;
    move = null;
    if (go) {
      img.style.visibility = 'hidden';
      img.decoding = 'sync';
      img.src = g.getAttribute('src');
      img.alt = alts[cur] || p.name;
      px(g, 0);
      resting = true;
    }
    a.cancel(); b.cancel();
    if (!go) return reveal();
    if (now) reveal();
    else img.decode().catch(() => {}).then(() => requestAnimationFrame(() => { if (resting && ghost === g) reveal(); }));
    sharp();
    near();
  };
  const still = () => { if (move) settle(true); if (resting) reveal(); };
  const run = (dir, from, go) => {
    const w = main.clientWidth, x = v => ({ transform: `translateX(${v}px)` });
    const opt = { duration: matchMedia('(prefers-reduced-motion: reduce)').matches ? 1 : 280, easing: 'cubic-bezier(.25,.7,.3,1)', fill: 'forwards' };
    move = { go, a: img.animate([x(from), x(go ? dir * w : 0)], opt), b: ghost.animate([x(from - dir * w), x(go ? 0 : -dir * w)], opt) };
    move.b.onfinish = () => { if (move) settle(); };
  };
  const slide = (i, dir, from = 0) => {
    still();
    main.classList.remove('zooming');
    tile(wrap(i));
    turn++; cur = gi;
    meta();
    run(dir, from, true);
  };
  // بدون حركة: أول فتح الصفحة، والرجوع من معرض ملء الشاشة
  async function show(i) {
    still();
    cur = wrap(i);
    const my = ++turn, at = cur;
    meta();
    if (img.src !== new URL(imgs[at], document.baseURI).href) {   // نفس الصورة من الخادم = لا نعيد تحميلها
      await pic(at);
      if (my !== turn) return;   // انتقل لصورة ثانية قبل ما تجهز هذي
      img.decoding = 'sync';
      img.src = pics[at] || !d.thumbs[at] ? imgs[at] : d.thumbs[at];
    }
    if (img.alt !== (alts[at] || p.name)) img.alt = alts[at] || p.name;
  }
  function meta() {
    setText($('pdCount'), `${cur + 1} / ${imgs.length}`);
    document.querySelectorAll('.pd-thumb').forEach((t, j) => { t.classList.toggle('on', j === cur); t.setAttribute('aria-selected', j === cur); });
    // المصغّرة المختارة تبان دائماً لو الشريط ينسحب (بدون تحريك الصفحة نفسها)
    const box = $('pdThumbs'), on = box.children[cur];
    if (on && box.scrollWidth > box.clientWidth) {
      const b = box.getBoundingClientRect(), r = on.getBoundingClientRect();
      if (r.left < b.left) box.scrollBy({ left: r.left - b.left - 8, behavior: 'smooth' });
      else if (r.right > b.right) box.scrollBy({ left: r.right - b.right + 8, behavior: 'smooth' });
    }
  }
  // تلاشي طرف الشريط اللي وراه مصغّرات مخفية (يمين أو يسار، حسب مكان السحب)
  const thumbs = $('pdThumbs');
  const edges = () => {
    const kids = thumbs.children;
    if (!kids.length) return;
    const b = thumbs.getBoundingClientRect(), r1 = kids[0].getBoundingClientRect(), r2 = kids[kids.length - 1].getBoundingClientRect();
    thumbs.classList.toggle('fade-l', Math.min(r1.left, r2.left) < b.left + 2);
    thumbs.classList.toggle('fade-r', Math.max(r1.right, r2.right) > b.right - 2);
  };
  thumbs.addEventListener('scroll', edges, { passive: true });
  addEventListener('resize', edges, { passive: true });
  requestAnimationFrame(edges);
  let single = imgs.length < 2;
  const arrows = () => { $('pdPrev').hidden = $('pdNext').hidden = $('pdCount').hidden = single; };
  arrows();
  $('pdThumbs').addEventListener('click', e => {
    const t = e.target.closest('.pd-thumb');
    if (t) { const i = Number(t.dataset.i); if (i !== cur) slide(i, i > cur ? 1 : -1); }
  });
  $('pdNext').addEventListener('click', () => slide(cur + 1, 1));
  $('pdPrev').addEventListener('click', () => slide(cur - 1, -1));
  show(0);
  // الصورة التالية تتحمّل بعد ما تخلص الصفحة، فما تأثر على سرعة فتحها
  if (ahead) {
    const next = () => (window.requestIdleCallback || (f => setTimeout(f, 300)))(() => pic(cur + 1));
    if (document.readyState === 'complete') next(); else addEventListener('load', next, { once: true });
  }

  main.addEventListener('mousemove', e => {
    if (!matchMedia('(hover: hover)').matches || e.target.closest('.pd-arrow')) { main.classList.remove('zooming'); return; }
    const r = main.getBoundingClientRect();
    img.style.transformOrigin = `${((e.clientX - r.left) / r.width) * 100}% ${((e.clientY - r.top) / r.height) * 100}%`;
    main.classList.add('zooming');
  });
  main.addEventListener('mouseleave', () => main.classList.remove('zooming'));
  // السحب بالإصبع على الجوال: الصورة والمجاورة تمشيان مع الإصبع (مثل معرض ملء الشاشة).
  // اتجاه أول حركة يحدد القصد: نزول = الصفحة فقط، حتى لا تتبدل الصورة بالغلط والعميل نازل
  let sx = null, sy = 0, side = false, gap = 0, pos = 0;   // gap = فرق مكان الصورة عن الإصبع، pos = مكانها الآن
  const drag = x => {
    const dir = x > 0 ? 1 : -1;
    tile(wrap(cur + dir));
    px(img, pos = x);
    px(ghost, x - dir * main.clientWidth);
  };
  const drop = dx => {   // dx = مسافة الإصبع، و0 = إلغاء
    sx = null;
    if (!side) return;
    side = false;
    const dir = dx > 0 ? 1 : -1;
    if (Math.abs(dx) > 40) slide(cur + dir, dir, pos);
    else run(pos > 0 ? 1 : -1, pos, false);
  };
  main.addEventListener('touchstart', e => {
    if (single) return;
    if (e.touches.length > 1) { drop(0); return; }
    sx = e.touches[0].clientX; sy = e.touches[0].clientY;
  }, { passive: true });
  main.addEventListener('touchmove', e => {
    if (sx === null) return;
    const dx = e.touches[0].clientX - sx, dy = e.touches[0].clientY - sy;
    if (!side) {
      if (Math.max(Math.abs(dx), Math.abs(dy)) < 8) return;
      if (Math.abs(dx) < Math.abs(dy) * 1.2) { sx = null; return; }
      side = true;
      // تبدأ من مكانها بالضبط: بدون قفزة أول 8px، ولو الحركة السابقة لسه ماشية نكمل من مكانها
      gap = (move ? xOf(move.go ? ghost : img) : 0) - dx;
      still();
      main.classList.remove('zooming');
    }
    drag(dx + gap);
  }, { passive: true });
  main.addEventListener('touchend', e => { if (sx !== null) drop(e.changedTouches[0].clientX - sx); });
  main.addEventListener('touchcancel', () => { if (sx !== null) drop(0); });

  // ===== معرض الصور بملء الشاشة: تكبير وتصغير وسحب وتنقل =====
  const lb = document.createElement('div');
  lb.className = 'lb';
  lb.hidden = true;
  lb.setAttribute('role', 'dialog');
  lb.setAttribute('aria-modal', 'true');
  lb.setAttribute('aria-label', `صور ${x.name}`);
  lb.innerHTML = `
    <div class="lb-top">
      <button type="button" class="lb-btn lb-close" aria-label="إغلاق"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
      <span class="lb-count" aria-live="polite"></span>
      <div class="lb-zoom">
        <button type="button" class="lb-btn" data-z="out" aria-label="تصغير"><svg viewBox="0 0 24 24"><path d="M5 12h14"/></svg></button>
        <button type="button" class="lb-btn" data-z="in" aria-label="تكبير"><svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg></button>
      </div>
    </div>
    <div class="lb-stage"><img alt="" draggable="false"><img alt="" draggable="false" hidden></div>
    <button type="button" class="lb-btn lb-nav lb-prev" aria-label="الصورة السابقة"><svg viewBox="0 0 24 24"><path d="m9 6 6 6-6 6"/></svg></button>
    <button type="button" class="lb-btn lb-nav lb-next" aria-label="الصورة التالية"><svg viewBox="0 0 24 24"><path d="m15 6-6 6 6 6"/></svg></button>
    <div class="lb-thumbs"></div>`;
  const lbThumbs = () => { lb.querySelector('.lb-thumbs').innerHTML = imgs.map((src, i) => `<button type="button" data-i="${i}" aria-label="الصورة ${i + 1}"><img src="${d.thumbs[i] || src}" alt=""></button>`).join(''); };
  lbThumbs();
  document.body.appendChild(lb);
  const stage = lb.querySelector('.lb-stage');
  let [lbImg, lbNext] = stage.querySelectorAll('img');   // الحالية، والمجاورة
  const MAX = 4;
  let li = 0, scale = 1, tx = 0, ty = 0, lastFocus = null;
  const lbArrows = () => lb.querySelectorAll('.lb-nav, .lb-count').forEach(el => { el.hidden = single; });
  lbArrows();

  function clampPan() {
    const bx = Math.max(0, (lbImg.offsetWidth * scale - stage.clientWidth) / 2);
    const by = Math.max(0, (lbImg.offsetHeight * scale - stage.clientHeight) / 2);
    tx = Math.min(bx, Math.max(-bx, tx));
    ty = Math.min(by, Math.max(-by, ty));
  }
  function apply(anim) {
    clampPan();
    lbImg.style.transition = anim ? 'transform .25s ease' : 'none';
    lbImg.style.transform = `translate(${tx}px, ${ty}px) scale(${scale})`;
    stage.classList.toggle('zoomed', scale > 1);
    lb.querySelector('[data-z="out"]').disabled = scale <= 1;
    lb.querySelector('[data-z="in"]').disabled = scale >= MAX;
  }
  // التكبير حول نقطة معينة (مكان الإصبع أو الماوس)
  function zoomTo(s, cx, cy, anim) {
    lbSettle();
    lbNext.hidden = true;
    s = Math.min(MAX, Math.max(1, s));
    const r = stage.getBoundingClientRect();
    const px = (cx ?? r.left + r.width / 2) - (r.left + r.width / 2);
    const py = (cy ?? r.top + r.height / 2) - (r.top + r.height / 2);
    tx = px - (px - tx) * (s / scale);
    ty = py - (py - ty) * (s / scale);
    scale = s;
    if (scale === 1) tx = ty = 0;
    apply(anim);
  }
  // التنقل بين الصور مثل معرض الجوال: المجاورة ملاصقة للحالية وتمشي معها، فلا يصير بينهما فراغ. صورتان تتبادلان الدور
  const calm = matchMedia('(prefers-reduced-motion: reduce)');
  const at = x => `translate(${x}px, 0px) scale(1)`;
  const wide = () => stage.clientWidth + 16;
  let slideToken = 0, sliding = null, shown = 0;   // shown: الظاهرة فعلاً (li تسبقها إذا الجديدة لسه تتحمّل)
  function lbMeta() {
    lbImg.alt = lbNext.alt = alts[li] || `${p.name} - الصورة ${li + 1}`;
    lb.querySelector('.lb-count').textContent = `${li + 1} / ${imgs.length}`;
    lb.querySelectorAll('.lb-thumbs button').forEach((b, j) => { b.classList.toggle('on', j === li); b.setAttribute('aria-current', j === li); });
    lb.querySelector('.lb-thumbs .on')?.scrollIntoView({ block: 'nearest', inline: 'center', behavior: 'smooth' });
  }
  const lbNear = () => { if (ahead) { pic(li + 1); pic(li - 1); } };
  const setSrc = (el, src) => { if (el.getAttribute('src') !== src || (el.complete && !el.naturalWidth)) el.src = src; };
  // يجهّز المجاورة في الطرف اللي تدخل منه. في الواجهة العربية: «التالي» تدخل من اليسار والحالية تخرج يميناً
  function lbSide(i, dir, dx) {
    setSrc(lbNext, imgs[(i + imgs.length) % imgs.length]);
    lbNext.hidden = false;
    lbNext.style.transition = 'none';
    lbNext.style.transform = at(dx - dir * wide());
  }
  function lbSettle() { if (sliding) sliding(); }   // حركة شغالة: تنتهي الآن
  async function lbShow(i, dir) {
    lbSettle();
    li = (i + imgs.length) % imgs.length;
    const token = ++slideToken;
    lbMeta();
    if (!dir || calm.matches) {
      scale = 1; tx = ty = 0;
      lbNext.hidden = true;
      setSrc(lbImg, imgs[li]);
      shown = li;
      apply(false);
      lbNear();
      return;
    }
    const dx = scale === 1 ? new DOMMatrix(getComputedStyle(lbImg).transform).m41 : 0;
    lbSide(li, dir, dx);
    if (!lbNext.complete || !lbNext.naturalWidth) {   // ما وصلت من الشبكة: الحالية تبقى ظاهرة لين تجهز
      lbNext.hidden = true;
      if (scale === 1) apply(true);
      await pic(li);
      await lbNext.decode().catch(() => {});
      if (token !== slideToken || lb.hidden) return;
      lbNext.hidden = false;
    }
    const x = scale === 1 ? new DOMMatrix(getComputedStyle(lbImg).transform).m41 : 0;
    const from = scale === 1 ? at(x) : lbImg.style.transform;
    lbImg.style.transition = 'none';
    const opt = { duration: 280, easing: 'cubic-bezier(.25,.7,.3,1)', fill: 'forwards' };
    const out = lbImg.animate([{ transform: from }, { transform: at(dir * wide()) }], opt);
    const inn = lbNext.animate([{ transform: at(x - dir * wide()) }, { transform: at(0) }], opt);
    const done = sliding = () => {
      if (sliding !== done) return;
      sliding = null;
      shown = li;
      [lbImg, lbNext] = [lbNext, lbImg];
      scale = 1; tx = ty = 0;
      apply(false);
      lbNext.hidden = true;
      out.cancel(); inn.cancel();
      lbNear();
    };
    inn.onfinish = done;
  }
  function lbOpen(i) {
    lastFocus = document.activeElement;
    main.classList.remove('zooming');
    lbImg.decoding = lbNext.decoding = 'sync';   // لا تظهر صورة الفتحة السابقة لحظة
    lb.hidden = false;
    document.documentElement.classList.add('lb-lock');
    lbShow(i);
    requestAnimationFrame(() => lb.classList.add('open'));
    lb.querySelector('.lb-close').focus({ focusVisible: false });
  }
  function lbClose() {
    lbSettle();
    slideToken++;
    lb.classList.remove('open');
    document.documentElement.classList.remove('lb-lock');
    show(li);
    setTimeout(() => { lb.hidden = true; }, 200);
    lastFocus?.focus();
  }

  main.addEventListener('click', e => { if (!e.target.closest('.pd-arrow')) lbOpen(cur); });
  lb.querySelector('.lb-close').addEventListener('click', lbClose);
  lb.querySelector('.lb-next').addEventListener('click', () => lbShow(li + 1, 1));
  lb.querySelector('.lb-prev').addEventListener('click', () => lbShow(li - 1, -1));
  lb.querySelector('[data-z="in"]').addEventListener('click', () => zoomTo(scale * 1.6, null, null, true));
  lb.querySelector('[data-z="out"]').addEventListener('click', () => zoomTo(scale / 1.6, null, null, true));
  lb.querySelector('.lb-thumbs').addEventListener('click', e => {
    const b = e.target.closest('button');
    if (b) { const i = Number(b.dataset.i); if (i !== li) lbShow(i, i > li ? 1 : -1); }
  });
  // الضغط على الخلفية الفارغة يغلق المعرض
  stage.addEventListener('click', e => {
    if (scale > 1 || moved) return;
    const r = lbImg.getBoundingClientRect();
    if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) lbClose();
  });
  lb.addEventListener('keydown', e => {
    if (e.key === 'Escape') lbClose();
    else if (e.key === 'ArrowLeft') lbShow(li + 1, 1);
    else if (e.key === 'ArrowRight') lbShow(li - 1, -1);
    else if (e.key === '+' || e.key === '=') zoomTo(scale * 1.6, null, null, true);
    else if (e.key === '-') zoomTo(scale / 1.6, null, null, true);
    else if (e.key === 'Tab') {   // إبقاء التنقل بلوحة المفاتيح داخل المعرض
      const f = [...lb.querySelectorAll('button:not([disabled]):not([hidden])')];
      const i = f.indexOf(document.activeElement);
      if (e.shiftKey && i <= 0) { e.preventDefault(); f[f.length - 1].focus(); }
      else if (!e.shiftKey && i === f.length - 1) { e.preventDefault(); f[0].focus(); }
    }
  });
  // عجلة الماوس للتكبير والتصغير
  stage.addEventListener('wheel', e => { e.preventDefault(); zoomTo(scale * Math.exp(-e.deltaY * 0.0025), e.clientX, e.clientY, false); }, { passive: false });
  // نقرتان: تكبير أو رجوع للحجم الطبيعي
  stage.addEventListener('dblclick', e => zoomTo(scale > 1 ? 1 : 2.5, e.clientX, e.clientY, true));

  // اللمس والماوس: سحب الصورة المكبرة، تمرير يمين ويسار، وتكبير بإصبعين
  const pts = new Map();
  let start = null, pinch = null, moved = false, lastTap = 0;
  stage.addEventListener('pointerdown', e => {
    if (e.button > 0) return;
    lbSettle();
    stage.setPointerCapture(e.pointerId);
    pts.set(e.pointerId, { x: e.clientX, y: e.clientY });
    moved = false;
    if (pts.size === 1) start = { x: e.clientX, y: e.clientY, tx, ty };
    if (pts.size === 2) {
      const [a, b] = [...pts.values()];
      lbNext.hidden = true;
      pinch = { d: Math.hypot(a.x - b.x, a.y - b.y), s: scale };
    }
  });
  stage.addEventListener('pointermove', e => {
    if (!pts.has(e.pointerId)) return;
    pts.set(e.pointerId, { x: e.clientX, y: e.clientY });
    if (pts.size === 2 && pinch) {
      const [a, b] = [...pts.values()];
      zoomTo(pinch.s * Math.hypot(a.x - b.x, a.y - b.y) / pinch.d, (a.x + b.x) / 2, (a.y + b.y) / 2, false);
      moved = true;
      return;
    }
    if (!start) return;
    const dx = e.clientX - start.x, dy = e.clientY - start.y;
    if (Math.abs(dx) + Math.abs(dy) > 6) moved = true;
    if (scale > 1) { tx = start.tx + dx; ty = start.ty + dy; apply(false); }
    else if (!single) {   // المجاورة تمشي مع الإصبع
      const dir = dx > 0 ? 1 : -1;
      if (li !== shown) { slideToken++; li = shown; lbMeta(); }   // سحب والجديدة لسه تتحمّل: نبدأ من الظاهرة
      lbImg.style.transition = 'none';
      lbImg.style.transform = at(dx);
      if (Math.abs(dx) > 6) lbSide(li + dir, dir, dx);
    }
  });
  function end(e) {
    if (!pts.has(e.pointerId)) return;
    pts.delete(e.pointerId);
    if (pts.size < 2) pinch = null;
    if (pts.size || !start) { if (pts.size === 1) { const [a] = [...pts.values()]; start = { x: a.x, y: a.y, tx, ty }; } return; }
    const dx = e.clientX - start.x;
    start = null;
    if (scale === 1) {
      if (Math.abs(dx) > 60 && !single) lbShow(li + (dx > 0 ? 1 : -1), dx > 0 ? 1 : -1);
      else {
        apply(true);
        if (!lbNext.hidden && !single) { lbNext.style.transition = 'transform .25s ease'; lbNext.style.transform = at(-(dx > 0 ? 1 : -1) * wide()); }
      }
    }
    // نقرتان سريعتان باللمس
    if (!moved && e.pointerType === 'touch') {
      const now = Date.now();
      if (now - lastTap < 300) { zoomTo(scale > 1 ? 1 : 2.5, e.clientX, e.clientY, true); lastTap = 0; }
      else lastTap = now;
    }
  }
  stage.addEventListener('pointerup', end);
  stage.addEventListener('pointercancel', end);
  window.addEventListener('resize', () => { if (!lb.hidden) apply(false); });

  // ===== خيارات المنتج: الضغط على لون أو قيمة يبدّل الصور والسعر والكمية والرمز بدون تحديث الصفحة =====
  if (O) {
    const box = $('pdVersionsBox');
    const at = (g, id) => {   // الخيار بعد تبديل قيمة المجموعة g، وإلا أول خيار فيه هذه القيمة
      const k = V.key.split('-'); k[g] = id;
      return O.variants.find(v => v.key === k.join('-')) || O.variants.find(v => v.key.split('-')[g] === id);
    };
    // قيمة مع باقي الاختيار الحالي: [غير متوفر؟، السعر، النص تحتها]
    const info = (g, id) => {
      const k = V.key.split('-'); k[g] = id;
      const v = O.variants.find(o => o.key === k.join('-')), no = !v || (v.stock === 0 && !x.preorder);
      return [no, Number((v || at(g, id)).price).toFixed(3), no ? 'غير متوفر' : v.stock === 0 ? 'حجز مسبق' : 'متوفر'];
    };
    // إطار البطاقة = لون الخيار، والسعر داخلها إذا يختلف بين قيم المجموعة: نفس ProductOptions::edge و vary
    const edge = c => {
      const n = [1, 3, 5].map(i => parseInt(c.slice(i, i + 2), 16)), l = (.3 * n[0] + .59 * n[1] + .11 * n[2]) / 255;
      const hex = k => '#' + n.map(a => Math.round(k < 0 ? a * (1 + k) : a + (255 - a) * k).toString(16).padStart(2, '0')).join('');
      return `--cl:${l > .8 ? hex(-.38) : c};--cd:${l < .35 ? hex(.5) : c}`;
    };
    const vary = O.groups.map((_, g) => {
      const seen = {};
      return O.variants.some(v => { const k = v.key.split('-').filter((_, i) => i !== g).join('-'); return (seen[k] ??= v.price) !== v.price; });
    });
    // نفس ProductOptions::html — أي تعديل في الاثنين
    const html = () => O.groups.map((g, i) => {
      const key = V.key.split('-'), now = g.vals.find(v => v.id === key[i]), c = g.type === 'c';
      return `<div class="pvo-g" role="radiogroup" aria-label="${esc(g.name)}"><p class="pvo-h">${esc(g.name)}: <b>${esc(now ? now.t : '')}</b></p><div class="pvo-w"><div class="pvo-l${c ? (g.vals.length > 3 ? ' pvo-sc' : ' pvo-c') : ''}">${g.vals.map(v => {
        const [no, price, st] = info(i, v.id), on = v.id === key[i], im = c && x.images.find(m => m.v === v.id);
        return `<button type="button" role="radio" class="pvo-${c ? 'i' : 't'}${no ? ' pvo-x' : ''}"${c ? ` style="${edge(v.c)}"` : ''} data-g="${i}" data-v="${v.id}" aria-checked="${on}" tabindex="${on ? 0 : -1}">${c ? `<i${im ? '' : ` style="background:${v.c}"`}>${im ? `<img src="${esc(im.thumb || im.url)}" alt="">` : ''}</i>` : ''}<span>${esc(v.t)}</span>${vary[i] ? `<em><b>${price}</b> د.ك</em>` : ''}<small>${st}</small></button>`;
      }).join('')}</div></div></div>`;
    }).join('');
    box.hidden = false;
    setHtml(box, html());
    // 4 ألوان أو أكثر: سطر واحد ينسحب، والمختار يجي في وسطه. الأسهم للماوس فقط (style.css)
    const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
    const rows = [...box.querySelectorAll('.pvo-sc')].map(l => {
      const ar = [[1, 'السابق', 'm9 6 6 6-6 6'], [-1, 'التالي', 'm15 6-6 6 6 6']].map(([dir, t, path]) => {
        const b = document.createElement('button');
        b.type = 'button'; b.className = `pvo-ar pvo-ar${dir > 0 ? 'r' : 'l'}`; b.tabIndex = -1; b.setAttribute('aria-label', t);
        b.innerHTML = `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="${path}"/></svg>`;
        b.addEventListener('click', () => l.scrollBy({ left: dir * l.clientWidth * .7, behavior: calm ? 'auto' : 'smooth' }));
        l.after(b);
        return b;
      });
      const ends = () => { const n = Math.abs(l.scrollLeft), m = l.scrollWidth - l.clientWidth; ar[0].hidden = n < 4; ar[1].hidden = n > m - 4; };
      l.addEventListener('scroll', ends, { passive: true });
      new ResizeObserver(ends).observe(l);
      return soft => {
        const s = l.querySelector('[aria-checked="true"]'); if (!s) return;
        const a = l.getBoundingClientRect(), b = s.getBoundingClientRect();
        l.scrollBy({ left: b.left + b.width / 2 - a.left - a.width / 2, behavior: soft && !calm ? 'smooth' : 'auto' });
      };
    });
    rows.forEach(f => f(false));
    const mark = () => {   // بدون إعادة رسم: الصور لا ترمش والتركيز يبقى على الزر
      const key = V.key.split('-');
      box.querySelectorAll('.pvo-g').forEach((el, i) => {
        const g = O.groups[i];
        setText(el.querySelector('.pvo-h b'), (g.vals.find(v => v.id === key[i]) || {}).t || '');
        el.querySelectorAll('[data-v]').forEach(b => {
          const on = b.dataset.v === key[i], [no, price, st] = info(i, b.dataset.v);
          b.setAttribute('aria-checked', on); b.tabIndex = on ? 0 : -1;
          b.classList.toggle('pvo-x', no);
          setText(b.querySelector('small'), st);
          if (vary[i]) setText(b.querySelector('em b'), price);
        });
      });
      rows.forEach(f => f(true));
    };
    // صور الخيار مكان الصور الحالية: المصغّرة فوراً ثم الكبيرة أول ما توصل
    const swap = async () => {
      const l = gal(), next = urls(l);
      if (next.join('|') === imgs.join('|')) return;
      still();
      if (sx !== null) { sx = null; if (side) { side = false; reveal(); } }
      ghost?.remove(); ghost = null; gi = -1;
      main.classList.remove('zooming');
      imgs = next; d.thumbs = mini(l); alts = altsOf(l); pics = []; cur = 0;
      single = imgs.length < 2; ahead = aheadOf();
      drawThumbs(); arrows(); lbThumbs(); lbArrows();
      thumbs.closest('.ppm-th')?.classList.toggle('ppm-one', single);
      thumbs.scrollLeft = 0;
      requestAnimationFrame(edges);
      const my = ++turn;
      meta();
      pic(0);
      const t = d.thumbs[0];
      if (t && t !== imgs[0]) { const im = new Image(); im.src = t; await im.decode().catch(() => {}); if (my !== turn) return; }
      if (!pics[0]?.ok && t) { img.decoding = 'sync'; img.src = t; img.alt = alts[0]; }
      await pic(0);
      if (my !== turn) return;
      img.decoding = 'sync'; img.src = pics[0] || !t ? imgs[0] : t; img.alt = alts[0];
      near();
    };
    const choose = v => {
      if (!v || v === V) return;
      V = v;
      Object.assign(p, { id: `db-${x.id}-${v.id}`, name: `${x.name} — ${v.name}`, price: v.price, old: v.old, stock: v.stock });
      pre = p.stock === 0 && !!x.preorder;
      p.img = mini(gal())[0];
      d.sku = v.sku || '—';
      setText($('pdSku'), d.sku);
      if (skuBtn) skuBtn.hidden = d.sku === '—';
      document.querySelector('.pd-meta')?.classList.toggle('long', d.sku.length > 8);
      drawPrice(); drawStock(true);
      maxQty = maxOf(); setQty(qty);
      drawBuy(); mark(); swap();
      document.dispatchEvent(new CustomEvent('product:option', { detail: { name: p.name, price: kwd(p.price), img: p.img } }));
    };
    box.addEventListener('click', e => { const b = e.target.closest('[data-v]'); if (b) choose(at(+b.dataset.g, b.dataset.v)); });
    box.addEventListener('keydown', e => {   // أسهم لوحة المفاتيح بين القيم
      const b = e.target.closest('[data-v]'), step = { ArrowLeft: 1, ArrowDown: 1, ArrowRight: -1, ArrowUp: -1 }[e.key];
      if (!b || !step) return;
      e.preventDefault();
      const all = [...b.parentNode.children], n = all[(all.indexOf(b) + step + all.length) % all.length];
      n.focus({ preventScroll: !!n.closest('.pvo-sc') }); n.click();
    });
  }

  // ===== التبويبات =====
  document.querySelector('.pd-tabs').addEventListener('click', e => {
    const b = e.target.closest('button');
    if (!b) return;
    const from = document.querySelector('.pd-tabs button.on');
    document.querySelectorAll('.pd-tabs button').forEach(x => { x.classList.toggle('on', x === b); x.setAttribute('aria-selected', x === b); });
    document.querySelectorAll('.pd-panel').forEach(t => { t.hidden = t.dataset.panel !== b.dataset.tab; });
    // الخلفية الصفراء تنزلق من التبويب السابق (زينة فقط: بدونها يتبدل المكان مباشرة)
    if (!from || from === b || !b.animate || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    const f = from.getBoundingClientRect(), t = b.getBoundingClientRect();
    try {
      b.animate([{ transform: `translateX(${f.left + f.width / 2 - t.left - t.width / 2}px) scaleX(${f.width / t.width})` }, { transform: 'none' }],
        { duration: 280, easing: 'cubic-bezier(.3,.8,.3,1)', pseudoElement: '::before' });
    } catch (err) { /* متصفح قديم */ }
  });

  // ===== «أعلمني عند التوفر»: للمنتج النافد فقط، ويُفعّل من الإعدادات ← إعدادات أخرى =====
  // النموذج موجود في HTML فقط للمنتج النافد (الخادم يحذفه للمتوفر والحجز المسبق)
  const nf = $('pdNotify');
  function showNotify(st) {
    if (!nf || !st || st.back_in_stock === false || p.stock !== 0 || pre) return;
    nf.hidden = false;
    if (window.Customer && window.Customer.email && !$('pdNotifyEmail').value) $('pdNotifyEmail').value = window.Customer.email;
  }
  if (window.StoreSettings) showNotify(window.StoreSettings);
  document.addEventListener('store:status', e => showNotify(e.detail));
  document.addEventListener('customer:ready', e => { if (nf && e.detail && e.detail.email && !$('pdNotifyEmail').value) $('pdNotifyEmail').value = e.detail.email; });
  if (nf) nf.addEventListener('submit', async e => {
    e.preventDefault();
    const email = $('pdNotifyEmail').value.trim(), m = $('pdNotifyMsg');
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email)) { m.textContent = 'اكتب بريداً إلكترونياً صحيحاً.'; m.className = 'pd-notify-msg bad'; $('pdNotifyEmail').focus(); return; }
    const btn = $('pdNotifyBtn'); btn.disabled = true; btn.innerHTML = '<span class="pc-spin" aria-hidden="true"></span>';
    try {
      const r = await Api.post(`products/${x.id}/notify`, { email });
      m.textContent = '✓ ' + r.message; m.className = 'pd-notify-msg ok';
      nf.classList.add('done');
    } catch (err) { m.textContent = err.fields?.email ? [].concat(err.fields.email)[0] : err.message; m.className = 'pd-notify-msg bad'; }
    finally { btn.disabled = false; btn.textContent = 'أعلمني'; }
  });

  // ===== المنتج الخارق: بلوكات العرض تحت معلومات المنتج (js/super-product.js) =====
  if (x.super && window.SuperProduct) {
    SuperProduct.render($('pdSuper'), x.super, { sticky: true, product: { name: p.name, price: kwd(p.price), img: gallery[0] } });
  }

  // ===== صفوف أسفل الصفحة من لوحة التحكم (واجهة المتجر ← صفحة المنتج): يشترون أيضاً، الأكثر مبيعاً، من نفس القسم... =====
  const rows = $('pdRows');
  const skelRow = () => `<section class="prow" aria-hidden="true"><div class="prow-head"><span class="skel-box skel-title"></span></div><div class="prow-scroll"><div class="prow-track">${Catalog.skeleton(6)}</div></div></section>`;
  rows.innerHTML = skelRow();
  if (typeof Api === 'undefined') { rows.innerHTML = ''; return; }
  // صور المنتجات الأخرى تنحط بعد أول حركة من العميل (تمرير/لمس/ماوس/كيبورد) أو إذا كان الصف ظاهراً في الشاشة.
  // جوجل لا يحرّك الصفحة ويرسمها بشاشة طويلة جداً، فلا يبقى أمامه إلا صورة المنتج نفسه: كان يعرض في نتيجة البحث صورة منتج
  // من «الأكثر مبيعاً» رغم primaryImageOfPage. الأسماء والروابط والأسعار في الصفحة من البداية، والمكان محجوز فلا تتحرك البطاقات
  const BLANK = 'data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==';
  let held = [], awake = false;
  const showImgs = () => { awake = true; held.forEach(([img, attr, v]) => img.setAttribute(attr, v)); held = []; };
  ['touchstart', 'pointerdown', 'wheel', 'keydown'].forEach(t => addEventListener(t, showImgs, { once: true, passive: true, capture: true }));
  // المتصفح بدون شاشة (مثل اللي يرسم الصفحات لمحركات البحث) يرسل حركة ماوس من نفسه مسافتها صفر: ليست عميلاً
  const onMove = e => { if (e.movementX === 0 && e.movementY === 0) return; removeEventListener('pointermove', onMove, true); showImgs(); };
  addEventListener('pointermove', onMove, { passive: true, capture: true });
  addEventListener('scroll', showImgs, { once: true, passive: true });   // بدون capture: سحب صف داخل الصفحة لا يُحسب
  const holdImgs = () => {
    if (awake || scrollY > 0 || !window.IntersectionObserver) return;
    // src = الصورة الظاهرة، data-src = باقي صور البطاقة عند تفعيل «تقليب الصور»
    rows.querySelectorAll('img[src]:not([src^="data:"]), img[data-src]').forEach(img => {
      const attr = img.hasAttribute('data-src') ? 'data-src' : 'src';
      held.push([img, attr, img.getAttribute(attr)]);
      if (attr === 'src') img.src = BLANK; else img.removeAttribute(attr);
    });
    const io = new IntersectionObserver(list => { if (list.some(e => e.isIntersecting) && innerHeight < 3000) { io.disconnect(); showImgs(); } });
    io.observe(rows);
  };
  Api.get(`products/${x.id}/blocks`).then(r => {
    rows.innerHTML = r.blocks.map(b => Catalog.row('pb-' + b.id, b.title, b.layout, b.products.map(Catalog.dbCard).join(''), null, b.style)).join('');
    r.blocks.forEach((b, i) => rows.children[i].classList.toggle('w-full', b.width === 'full'));   // عرض الصف من لوحة التحكم (.w-full في style.css)
    Catalog.arrows(rows);
    holdImgs();
  }).catch(() => { rows.innerHTML = ''; });
})();
