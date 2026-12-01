// صفحة المنتج: product.html?id=...
(function () {
  const $ = id => document.getElementById(id);
  const kwd = n => `${Number(n).toFixed(3)} د.ك`;
  const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

  const raw = Catalog.byId[new URLSearchParams(location.search).get('id')];
  if (!raw) {
    document.querySelectorAll('#pd, .pd-tabs, .prow, #pdSticky').forEach(el => { el.hidden = true; });
    $('pdNotFound').hidden = false;
    return;
  }
  const p = Catalog.byId[raw.canonical];
  const d = Catalog.details(p);
  const brand = p.brand ? Catalog.BRANDS[p.brand] : null;
  const off = p.old ? Math.round((1 - p.price / p.old) * 100) : 0;
  document.title = `${p.name} | متجري`;

  // ===== المسار =====
  $('pdCrumbs').innerHTML = `<a href="index.html">الرئيسية</a><span aria-hidden="true">‹</span>
    <a href="search.html?q=${encodeURIComponent(Catalog.sectionTitle(p.section))}">${Catalog.sectionTitle(p.section)}</a><span aria-hidden="true">‹</span>
    <span class="crumb-cur">${esc(p.name)}</span>`;

  // ===== المعلومات =====
  $('pdBrand').hidden = !brand;
  if (brand) {
    $('pdBrand').href = `search.html?q=${encodeURIComponent(brand.name)}`;
    $('pdBrand').innerHTML = `<img src="${brand.logo}" alt="">تسوق منتجات ${brand.ar}`;
  }
  $('pdTitle').textContent = p.name;
  $('pdSku').textContent = d.sku;
  const [whole, fils] = p.price.toFixed(3).split('.');
  $('pdPrice').innerHTML = `<span class="pc-cur">د.ك</span><span class="pd-whole">${whole}</span><span class="pc-fils">.${fils}</span>`;
  if (off) {
    $('pdOff').hidden = false;
    $('pdOff').textContent = `-${off}%`;
    $('pdWas').hidden = false;
    $('pdWas').innerHTML = `السعر السابق: <s>${kwd(p.old)}</s> · <b>وفّرت ${kwd(p.old - p.price)}</b>`;
  }
  if (p.badge) { $('pdBadge').hidden = false; $('pdBadge').textContent = p.badge; $('pdBadge').classList.toggle('best', p.badge === 'الأكثر مبيعاً'); }
  $('pdHighlights').innerHTML = d.highlights.map(h => `<li>${esc(h)}</li>`).join('');
  $('pdDesc').textContent = d.desc;
  $('pdSpecs').innerHTML = Object.entries(d.specs).map(([k, v]) => `<tr><th>${esc(k)}</th><td>${esc(v)}</td></tr>`).join('');

  // النسخ الأخرى (مثل ألوان وسعات الهاتف)
  const vers = Catalog.versions(p);
  if (vers.length > 1) {
    $('pdVersionsBox').hidden = false;
    $('pdVersions').innerHTML = vers.map(v => {
      // الهواتف: نعرض الفرق فقط (اللون والسعة)، وباقي المنتجات: الاسم كاملاً
      const label = p.section === 'phones' ? (v.name.replace(/^(\S+\s+\S+\s+\S+)\s*/, '').replace(/^،\s*/, '') || v.name) : v.name;
      return `<a href="product.html?id=${v.id}" class="pd-ver${v.id === p.id ? ' on' : ''}"${v.id === p.id ? ' aria-current="true"' : ''}>
        <img src="${v.img}" alt=""><span>${esc(label)}</span><b>${kwd(v.price)}</b></a>`;
    }).join('');
  }

  // ===== التوفر =====
  const stockText = p.stock === 0 ? 'نفد من المخزون' : p.stock <= 5 ? (p.stock === 1 ? 'آخر قطعة متبقية' : `آخر ${p.stock} قطع متبقية`) : `متوفر في المخزون (${p.stock} قطعة)`;
  const stockCls = p.stock === 0 ? 'out' : p.stock <= 5 ? 'low' : 'in';
  $('pdStock').textContent = stockText;
  $('pdStock').className = `pd-stock ${stockCls}`;
  $('pdBuyPrice').innerHTML = `<span class="pd-buy-amount">${kwd(p.price)}</span>${off ? `<s>${kwd(p.old)}</s>` : ''}`;
  $('pdStickyPrice').textContent = kwd(p.price);
  $('pdStickyStock').textContent = stockText;
  $('pdStickyStock').className = stockCls;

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

  if (p.stock === 0) {
    ['pdAdd', 'pdNow', 'pdStickyAdd', 'pdPlus', 'pdMinus'].forEach(id => { $(id).disabled = true; });
    $('pdAdd').textContent = 'غير متوفر حالياً';
    $('pdStickyAdd').textContent = 'غير متوفر';
  }

  function addToCart(btn, then) {
    if (btn.classList.contains('loading')) return;
    const label = btn.textContent;
    btn.classList.add('loading');
    btn.disabled = true;
    btn.innerHTML = '<span class="pc-spin" aria-hidden="true"></span>جارٍ الإضافة…';
    setTimeout(() => {
      for (let i = 0; i < qty; i++) Cart.add({ id: p.id, name: p.name, img: p.img, price: p.price, old: p.old });
      btn.classList.remove('loading');
      btn.disabled = false;
      btn.textContent = label;
      then();
    }, 900);
  }
  const added = () => {
    $('pdMsg').innerHTML = `✓ أُضيف ${qty > 1 ? `${qty} قطع` : 'المنتج'} إلى السلة · <a href="#" data-open-cart>عرض السلة</a>`;
    $('pdMsg').className = 'pd-msg ok';
    const cartIcon = document.querySelector('.cart');
    cartIcon?.classList.remove('bump'); void cartIcon?.offsetWidth; cartIcon?.classList.add('bump');
  };
  $('pdAdd').addEventListener('click', () => addToCart($('pdAdd'), added));
  $('pdStickyAdd').addEventListener('click', () => addToCart($('pdStickyAdd'), added));
  $('pdNow').addEventListener('click', () => addToCart($('pdNow'), () => { location.href = 'checkout.html'; }));

  // مشاركة الرابط
  $('pdShare').addEventListener('click', async () => {
    const label = $('pdShare').querySelector('span');
    try {
      if (navigator.share) await navigator.share({ title: p.name, url: location.href });
      else { await navigator.clipboard.writeText(location.href); label.textContent = '✓ تم نسخ الرابط'; }
    } catch (e) { label.textContent = location.href; }
    setTimeout(() => { label.textContent = 'مشاركة المنتج'; }, 2500);
  });

  // ===== الصور =====
  const imgs = d.gallery;
  let cur = 0;
  $('pdThumbs').innerHTML = imgs.map((src, i) =>
    `<button type="button" role="tab" class="pd-thumb${i ? '' : ' on'}" aria-selected="${!i}" aria-label="الصورة ${i + 1}" data-i="${i}"><img src="${src}" alt=""></button>`).join('');
  function show(i) {
    cur = (i + imgs.length) % imgs.length;
    $('pdImg').src = imgs[cur];
    $('pdImg').alt = p.name;
    document.querySelectorAll('.pd-thumb').forEach((t, j) => { t.classList.toggle('on', j === cur); t.setAttribute('aria-selected', j === cur); });
  }
  $('pdThumbs').addEventListener('click', e => { const t = e.target.closest('.pd-thumb'); if (t) show(Number(t.dataset.i)); });
  $('pdThumbs').addEventListener('mouseover', e => { const t = e.target.closest('.pd-thumb'); if (t && matchMedia('(hover: hover)').matches) show(Number(t.dataset.i)); });
  show(0);

  // تكبير عند مرور الماوس (الديسكتوب)
  const main = $('pdMain'), img = $('pdImg');
  main.addEventListener('mousemove', e => {
    if (!matchMedia('(hover: hover)').matches) return;
    const r = main.getBoundingClientRect();
    img.style.transformOrigin = `${((e.clientX - r.left) / r.width) * 100}% ${((e.clientY - r.top) / r.height) * 100}%`;
    main.classList.add('zooming');
  });
  main.addEventListener('mouseleave', () => main.classList.remove('zooming'));

  // السحب بالإصبع لتغيير الصورة (الجوال)
  let sx = null;
  main.addEventListener('touchstart', e => { sx = e.touches[0].clientX; }, { passive: true });
  main.addEventListener('touchend', e => {
    if (sx === null) return;
    const dx = e.changedTouches[0].clientX - sx;
    if (Math.abs(dx) > 40) show(cur + (dx < 0 ? 1 : -1));
    sx = null;
  });

  // عارض الصور بحجم كامل
  const lb = $('pdLightbox');
  const lbShow = i => { show(i); $('lbImg').src = imgs[cur]; $('lbImg').alt = p.name; $('lbCount').textContent = `${cur + 1} / ${imgs.length}`; };
  const lbOpen = () => { lbShow(cur); lb.hidden = false; document.body.classList.add('lb-open'); $('lbClose').focus(); };
  const lbClose = () => { lb.hidden = true; document.body.classList.remove('lb-open'); main.focus(); };
  main.addEventListener('click', lbOpen);
  main.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); lbOpen(); } });
  $('lbClose').addEventListener('click', lbClose);
  $('lbNext').addEventListener('click', () => lbShow(cur + 1));
  $('lbPrev').addEventListener('click', () => lbShow(cur - 1));
  lb.addEventListener('click', e => { if (e.target === lb) lbClose(); });
  document.addEventListener('keydown', e => {
    if (lb.hidden) return;
    if (e.key === 'Escape') lbClose();
    if (e.key === 'ArrowLeft') lbShow(cur + 1);
    if (e.key === 'ArrowRight') lbShow(cur - 1);
  });

  // ===== التبويبات =====
  document.querySelector('.pd-tab-bar').addEventListener('click', e => {
    const b = e.target.closest('button');
    if (!b) return;
    document.querySelectorAll('.pd-tab-bar button').forEach(x => { x.classList.toggle('on', x === b); x.setAttribute('aria-selected', x === b); });
    document.querySelectorAll('.pd-tab').forEach(t => { t.hidden = t.dataset.panel !== b.dataset.tab; });
  });

  // ===== منتجات مشابهة: نفس القسم أولاً ثم باقي المنتجات =====
  const pool = Catalog.all.filter(x => x.id === x.canonical && x.id !== p.id);
  const related = [...pool.filter(x => x.section === p.section), ...pool.filter(x => x.section !== p.section)].slice(0, 6);
  $('pdRelated').innerHTML = related.map(x => Catalog.card(x.raw, x.section, Number(x.id.split('-').pop()))).join('');
})();
