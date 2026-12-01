// صفحة المنتج: product.html?id=...
(function () {
  const $ = id => document.getElementById(id);
  const kwd = n => `${Number(n).toFixed(3)} د.ك`;
  const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

  // منتج من قاعدة البيانات (صفحة /p/الرابط يرسلها الخادم مع window.__PRODUCT__)، أو منتج تجريبي product.html?id=
  const fromDb = 'window' in self && Object.prototype.hasOwnProperty.call(window, '__PRODUCT__');
  const x = fromDb ? window.__PRODUCT__ : null;
  const raw = fromDb ? null : Catalog.byId[new URLSearchParams(location.search).get('id')];
  if (fromDb ? !x : !raw) {
    document.querySelectorAll('#pd, .pd-card, #pdRows').forEach(el => { el.hidden = true; });
    $('pdNotFound').hidden = false;
    return;
  }
  let p, d, brand, crumbs, specs, alts;
  if (x) {
    const gallery = x.images.length ? x.images.map(i => i.url) : ['images/headset.webp'];
    p = { id: 'db-' + x.id, name: x.name, price: x.price, old: x.old, stock: x.stock, img: gallery[0], badge: null, section: null };
    d = { desc: x.short_description || '', highlights: x.highlights, gallery, sku: x.sku || '—' };
    brand = x.brand ? { name: x.brand.name, logo: x.brand.logo, slug: x.brand.slug } : null;
    specs = x.specs.map(s => [s.k, s.v]);
    alts = x.images.length ? x.images.map(i => i.alt || x.name) : [x.name];
    crumbs = x.categories.map(c => `<a href="/c/${encodeURIComponent(c.slug)}">${esc(c.name)}</a><span aria-hidden="true">‹</span>`).join('');
  } else {
    p = Catalog.byId[raw.canonical];
    d = Catalog.details(p);
    brand = p.brand ? Catalog.BRANDS[p.brand] : null;
    specs = Object.entries(d.specs).filter(([k]) => !k.includes('SKU'));
    alts = d.gallery.map(() => p.name);
    const sec = Catalog.sectionTitle(p.section);
    crumbs = `<a href="search.html?q=${encodeURIComponent(sec)}">${sec}</a><span aria-hidden="true">‹</span>`;
    document.title = `${p.name} | متجري`;
  }
  const off = p.old ? Math.round((1 - p.price / p.old) * 100) : 0;

  // ===== المسار =====
  $('pdCrumbs').innerHTML = `<a href="index.html">الرئيسية</a><span aria-hidden="true">‹</span>${crumbs}<b class="crumb-cur">${esc(p.name)}</b>`;

  // ===== المعلومات =====
  if (p.badge) {
    $('pdBadge').hidden = false;
    $('pdBadge').textContent = p.badge;
    $('pdBadge').classList.toggle('best', p.badge === 'الأكثر مبيعاً');
  }
  $('pdTitle').textContent = p.name;
  $('pdBrand').hidden = !brand;
  if (brand) {
    $('pdBrand').href = brand.slug ? `/b/${encodeURIComponent(brand.slug)}` : `search.html?q=${encodeURIComponent(brand.name)}`;
    $('pdBrand').innerHTML = `${brand.logo ? `<img src="${esc(brand.logo)}" alt="">` : ''}${esc(brand.name)}`;
  }
  $('pdSku').textContent = d.sku;
  $('pdPrice').textContent = kwd(p.price);
  if (off) {
    $('pdOld').hidden = false; $('pdOld').textContent = kwd(p.old);
    $('pdOff').hidden = false; $('pdOff').innerHTML = `خصم <bdi dir="ltr">${off}%</bdi>`;
  }
  const stockText = p.stock === 0 ? 'غير متوفر حالياً' : p.stock <= 5 ? (p.stock === 1 ? 'آخر قطعة متبقية' : `متبقي ${p.stock} قطع فقط`) : 'متوفر في المخزون';
  $('pdStock').textContent = `● ${stockText}`;
  $('pdStock').className = `pd-stock ${p.stock === 0 ? 'out' : p.stock <= 5 ? 'low' : 'in'}`;
  $('pdShort').textContent = d.desc;
  $('pdShort').hidden = !d.desc;
  $('pdHighlights').innerHTML = d.highlights.map(h => `<li>${esc(h)}</li>`).join('');
  // وصف المحرر: HTML نظّفه الخادم قبل الحفظ
  if (x && x.description) { $('pdDesc').innerHTML = x.description; $('pdDesc').classList.add('pd-rich'); } else $('pdDesc').textContent = d.desc || 'لا يوجد وصف لهذا المنتج.';
  $('pdSpecs').innerHTML = specs.map(([k, v]) => `<tr><td>${esc(k)}</td><td>${esc(v)}</td></tr>`).join('');
  document.querySelector('.pd-tabs [data-tab="specs"]').hidden = !specs.length;

  // النسخ الأخرى (ألوان وسعات الهاتف)
  const vers = Catalog.versions(p);
  if (vers.length > 1 && p.section === 'phones') {
    $('pdVersionsBox').hidden = false;
    $('pdVersions').innerHTML = vers.map(v => {
      const label = v.name.replace(/^(\S+\s+\S+\s+\S+)\s*/, '').replace(/^،\s*/, '').split('،').slice(0, 2).join('،') || v.name;
      return `<a href="product.html?id=${v.id}" class="pd-ver${v.id === p.id ? ' on' : ''}"${v.id === p.id ? ' aria-current="true"' : ''}>${esc(label)}</a>`;
    }).join('');
  }

  // ===== الكمية والشراء =====
  const maxQty = Math.max(1, Math.min(p.stock || 1, 10));
  let qty = 1;
  function setQty(n) {
    qty = Math.max(1, Math.min(n, maxQty));
    $('pdQty').textContent = qty;
    $('pdMinus').disabled = qty <= 1;
    $('pdPlus').disabled = qty >= maxQty;
  }
  $('pdPlus').addEventListener('click', () => setQty(qty + 1));
  $('pdMinus').addEventListener('click', () => setQty(qty - 1));
  setQty(1);

  const addBtn = $('pdAdd'), nowBtn = $('pdNow');
  if (p.stock === 0) {
    [addBtn, nowBtn, $('pdPlus'), $('pdMinus')].forEach(b => { b.disabled = true; });
    addBtn.textContent = 'غير متوفر';
  }
  const addAll = () => { for (let i = 0; i < qty; i++) Cart.add({ id: p.id, name: p.name, img: p.img, price: p.price, old: p.old }); };
  const addLabel = addBtn.innerHTML;
  addBtn.addEventListener('click', () => {
    if (addBtn.classList.contains('loading') || document.body.classList.contains('purchase-off')) return;
    addBtn.classList.add('loading');
    addBtn.innerHTML = '<span class="pc-spin" aria-hidden="true"></span>جارٍ الإضافة…';
    setTimeout(() => {
      addAll();
      addBtn.classList.remove('loading');
      addBtn.classList.add('done');
      addBtn.textContent = '✓ تمت الإضافة';
      window.CartPop?.show(p, qty);
      const cartIcon = document.querySelector('.cart');
      cartIcon?.classList.remove('bump'); void cartIcon?.offsetWidth; cartIcon?.classList.add('bump');
      setTimeout(() => { addBtn.innerHTML = addLabel; addBtn.classList.remove('done'); }, 1200);
    }, 700);
  });
  nowBtn.addEventListener('click', () => { if (document.body.classList.contains('purchase-off')) return; addAll(); location.href = 'checkout.html'; });

  // ===== الصور: أسهم، عدّاد، حركة انتقال، وتكبير عند مرور الماوس =====
  const imgs = d.gallery;
  const img = $('pdImg');
  let cur = 0;
  $('pdThumbs').innerHTML = imgs.map((src, i) =>
    `<button type="button" role="tab" class="pd-thumb${i ? '' : ' on'}" aria-selected="${!i}" aria-label="الصورة ${i + 1}" data-i="${i}"><img src="${src}" alt=""></button>`).join('');
  function show(i, dir) {
    cur = (i + imgs.length) % imgs.length;
    img.src = imgs[cur];
    img.alt = alts[cur] || p.name;
    if (dir) {
      img.style.setProperty('--dx', `${dir > 0 ? -26 : 26}px`);
      img.classList.remove('slide'); void img.offsetWidth; img.classList.add('slide');
    }
    $('pdCount').textContent = `${cur + 1} / ${imgs.length}`;
    document.querySelectorAll('.pd-thumb').forEach((t, j) => { t.classList.toggle('on', j === cur); t.setAttribute('aria-selected', j === cur); });
  }
  const single = imgs.length < 2;
  $('pdPrev').hidden = $('pdNext').hidden = $('pdCount').hidden = single;
  $('pdThumbs').addEventListener('click', e => {
    const t = e.target.closest('.pd-thumb');
    if (t) { const i = Number(t.dataset.i); if (i !== cur) show(i, i > cur ? 1 : -1); }
  });
  $('pdNext').addEventListener('click', () => show(cur + 1, 1));
  $('pdPrev').addEventListener('click', () => show(cur - 1, -1));
  show(0);

  const main = $('pdMain');
  main.addEventListener('mousemove', e => {
    if (!matchMedia('(hover: hover)').matches || e.target.closest('.pd-arrow')) { main.classList.remove('zooming'); return; }
    const r = main.getBoundingClientRect();
    img.style.transformOrigin = `${((e.clientX - r.left) / r.width) * 100}% ${((e.clientY - r.top) / r.height) * 100}%`;
    main.classList.add('zooming');
  });
  main.addEventListener('mouseleave', () => main.classList.remove('zooming'));
  // السحب بالإصبع على الجوال
  let sx = null;
  main.addEventListener('touchstart', e => { sx = e.touches[0].clientX; }, { passive: true });
  main.addEventListener('touchend', e => {
    if (sx === null || single) return;
    const dx = e.changedTouches[0].clientX - sx;
    if (Math.abs(dx) > 40) show(cur + (dx > 0 ? 1 : -1), dx > 0 ? 1 : -1);
    sx = null;
  });

  // ===== معرض الصور بملء الشاشة: تكبير وتصغير وسحب وتنقل =====
  const lb = document.createElement('div');
  lb.className = 'lb';
  lb.hidden = true;
  lb.setAttribute('role', 'dialog');
  lb.setAttribute('aria-modal', 'true');
  lb.setAttribute('aria-label', `صور ${p.name}`);
  lb.innerHTML = `
    <div class="lb-top">
      <button type="button" class="lb-btn lb-close" aria-label="إغلاق"><svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
      <span class="lb-count" aria-live="polite"></span>
      <div class="lb-zoom">
        <button type="button" class="lb-btn" data-z="out" aria-label="تصغير"><svg viewBox="0 0 24 24"><path d="M5 12h14"/></svg></button>
        <button type="button" class="lb-btn" data-z="in" aria-label="تكبير"><svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg></button>
      </div>
    </div>
    <div class="lb-stage"><img alt="" draggable="false"></div>
    <button type="button" class="lb-btn lb-nav lb-prev" aria-label="الصورة السابقة"><svg viewBox="0 0 24 24"><path d="m9 6 6 6-6 6"/></svg></button>
    <button type="button" class="lb-btn lb-nav lb-next" aria-label="الصورة التالية"><svg viewBox="0 0 24 24"><path d="m15 6-6 6 6 6"/></svg></button>
    <div class="lb-thumbs">${imgs.map((src, i) => `<button type="button" data-i="${i}" aria-label="الصورة ${i + 1}"><img src="${src}" alt=""></button>`).join('')}</div>`;
  document.body.appendChild(lb);
  const stage = lb.querySelector('.lb-stage'), lbImg = stage.querySelector('img');
  const MAX = 4;
  let li = 0, scale = 1, tx = 0, ty = 0, lastFocus = null;
  lb.querySelectorAll('.lb-nav, .lb-count').forEach(el => { el.hidden = single; });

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
  // التنقل بين الصور: الصورة الحالية تنزلق وتختفي، ثم الجديدة تدخل بهدوء من الجهة الأخرى
  const calm = matchMedia('(prefers-reduced-motion: reduce)');
  const tf = x => `translate(${x}px, 0px) scale(1)`;
  let slideToken = 0;
  function lbMeta() {
    lbImg.alt = alts[li] || `${p.name} - الصورة ${li + 1}`;
    lb.querySelector('.lb-count').textContent = `${li + 1} / ${imgs.length}`;
    lb.querySelectorAll('.lb-thumbs button').forEach((b, j) => { b.classList.toggle('on', j === li); b.setAttribute('aria-current', j === li); });
    lb.querySelector('.lb-thumbs .on')?.scrollIntoView({ block: 'nearest', inline: 'center', behavior: 'smooth' });
  }
  async function lbShow(i, dir) {
    li = (i + imgs.length) % imgs.length;
    const token = ++slideToken;
    lbMeta();
    if (!dir || calm.matches) {
      scale = 1; tx = ty = 0;
      lbImg.src = imgs[li];
      apply(false);
      return;
    }
    // في الواجهة العربية: «التالي» تدخل من اليسار والحالية تخرج يميناً
    const dist = Math.min(120, stage.clientWidth * 0.18);
    const from = lbImg.style.transform || tf(0);
    lbImg.getAnimations().forEach(a => a.cancel());
    lbImg.style.transition = 'none';
    await lbImg.animate([{ transform: from, opacity: 1 }, { transform: tf(dir * dist), opacity: 0 }],
      { duration: 220, easing: 'cubic-bezier(.4,0,1,1)', fill: 'forwards' }).finished.catch(() => {});
    if (token !== slideToken) return;
    lbImg.src = imgs[li];
    try { await lbImg.decode(); } catch (e) { /* تُعرض حتى لو فشل التحميل المسبق */ }
    if (token !== slideToken) return;
    scale = 1; tx = ty = 0;
    apply(false);
    lbImg.getAnimations().forEach(a => a.cancel());
    lbImg.animate([{ transform: tf(-dir * dist), opacity: 0 }, { transform: tf(0), opacity: 1 }],
      { duration: 380, easing: 'cubic-bezier(.22,.8,.3,1)' });
  }
  function lbOpen(i) {
    lastFocus = document.activeElement;
    main.classList.remove('zooming');
    lb.hidden = false;
    document.documentElement.classList.add('lb-lock');
    lbShow(i);
    requestAnimationFrame(() => lb.classList.add('open'));
    lb.querySelector('.lb-close').focus({ focusVisible: false });
  }
  function lbClose() {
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
    stage.setPointerCapture(e.pointerId);
    pts.set(e.pointerId, { x: e.clientX, y: e.clientY });
    moved = false;
    if (pts.size === 1) start = { x: e.clientX, y: e.clientY, tx, ty };
    if (pts.size === 2) {
      const [a, b] = [...pts.values()];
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
    else if (!single) { lbImg.style.transition = 'none'; lbImg.style.transform = `translateX(${dx}px)`; }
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
      else apply(true);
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

  // ===== التبويبات =====
  document.querySelector('.pd-tabs').addEventListener('click', e => {
    const b = e.target.closest('button');
    if (!b) return;
    document.querySelectorAll('.pd-tabs button').forEach(x => { x.classList.toggle('on', x === b); x.setAttribute('aria-selected', x === b); });
    document.querySelectorAll('.pd-panel').forEach(t => { t.hidden = t.dataset.panel !== b.dataset.tab; });
  });

  // ===== صفوف المنتجات: يشترون أيضاً، الأكثر مبيعاً، من نفس القسم =====
  const pool = Catalog.all.filter(x => x.id === x.canonical && x.id !== p.id);
  const same = pool.filter(x => x.section === p.section).slice(0, 10);
  const bySec = {};
  pool.filter(x => x.section !== p.section).forEach(x => { (bySec[x.section] = bySec[x.section] || []).push(x); });
  const also = [];
  for (let i = 0; i < 4; i++) Object.values(bySec).forEach(list => { if (list[i]) also.push(list[i]); });
  const best = [...pool].sort((a, b) => (b.badge === 'الأكثر مبيعاً') - (a.badge === 'الأكثر مبيعاً') || (b.stock > 0) - (a.stock > 0)).slice(0, 10);
  const card = x => Catalog.card(x.raw, x.section, Number(x.id.split('-').pop()));
  const row = (id, title, list) => !list.length ? '' : `
    <section class="prow" aria-labelledby="t-${id}">
      <div class="prow-head"><h2 id="t-${id}">${title}</h2></div>
      <div class="prow-scroll">
        <button type="button" class="prow-arrow prev" aria-label="السابق"><svg viewBox="0 0 24 24"><path d="m9 6 6 6-6 6"/></svg></button>
        <div class="prow-track">${list.map(card).join('')}</div>
        <button type="button" class="prow-arrow next" aria-label="التالي"><svg viewBox="0 0 24 24"><path d="m15 6-6 6 6 6"/></svg></button>
      </div>
    </section>`;
  $('pdRows').innerHTML = row('also', 'يشترون أيضاً', also.slice(0, 10)) + row('best', 'الأكثر مبيعاً', best) + row('same', 'من نفس القسم', same);
  $('pdRows').querySelectorAll('.prow-scroll').forEach(box => {
    const track = box.querySelector('.prow-track');
    const step = () => track.clientWidth * 0.8;
    box.querySelector('.next').addEventListener('click', () => track.scrollBy({ left: -step(), behavior: 'smooth' }));
    box.querySelector('.prev').addEventListener('click', () => track.scrollBy({ left: step(), behavior: 'smooth' }));
  });
})();
