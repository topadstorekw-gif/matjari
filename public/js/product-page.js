// صفحة المنتج: product.html?id=...
(function () {
  const $ = id => document.getElementById(id);
  const kwd = n => `${Number(n).toFixed(3)} د.ك`;
  const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

  const raw = Catalog.byId[new URLSearchParams(location.search).get('id')];
  if (!raw) {
    document.querySelectorAll('#pd, .pd-more, .prow').forEach(el => { el.hidden = true; });
    $('pdNotFound').hidden = false;
    return;
  }
  const p = Catalog.byId[raw.canonical];
  const d = Catalog.details(p);
  const brand = p.brand ? Catalog.BRANDS[p.brand] : null;
  const off = p.old ? Math.round((1 - p.price / p.old) * 100) : 0;
  document.title = `${p.name} | متجري`;

  // المسار
  const sec = Catalog.sectionTitle(p.section);
  $('pdCrumbs').innerHTML = `<a href="index.html">الرئيسية</a><span aria-hidden="true">‹</span>
    <a href="search.html?q=${encodeURIComponent(sec)}">${sec}</a><span aria-hidden="true">‹</span>
    <span class="crumb-cur">${esc(p.name)}</span>`;

  // المعلومات
  $('pdBrand').hidden = !brand;
  if (brand) { $('pdBrand').href = `search.html?q=${encodeURIComponent(brand.name)}`; $('pdBrand').textContent = brand.ar; }
  $('pdTitle').textContent = p.name;
  $('pdPrice').textContent = kwd(p.price);
  if (off) {
    $('pdOld').hidden = false; $('pdOld').textContent = kwd(p.old);
    $('pdOff').hidden = false; $('pdOff').innerHTML = `خصم <bdi dir="ltr">${off}%</bdi>`;
  }
  if (p.badge) { $('pdBadge').hidden = false; $('pdBadge').textContent = p.badge; }
  $('pdHighlights').innerHTML = d.highlights.map(h => `<li>${esc(h)}</li>`).join('');
  $('pdDesc').textContent = d.desc;
  $('pdSpecs').innerHTML = Object.entries(d.specs).filter(([k]) => !k.includes('SKU')).map(([k, v]) => `<div><dt>${esc(k)}</dt><dd>${esc(v)}</dd></div>`).join('');

  // التوفر
  const stockText = p.stock === 0 ? 'غير متوفر حالياً' : p.stock <= 5 ? (p.stock === 1 ? 'آخر قطعة متبقية' : `متبقي ${p.stock} قطع فقط`) : 'متوفر';
  $('pdStock').textContent = stockText;
  $('pdStock').className = `pd-stock ${p.stock === 0 ? 'out' : p.stock <= 5 ? 'low' : 'in'}`;

  // النسخ الأخرى (ألوان وسعات الهاتف)
  const vers = Catalog.versions(p);
  if (vers.length > 1 && p.section === 'phones') {
    $('pdVersionsBox').hidden = false;
    $('pdVersions').innerHTML = vers.map(v => {
      const label = v.name.replace(/^(\S+\s+\S+\s+\S+)\s*/, '').replace(/^،\s*/, '').split('،').slice(0, 2).join('،') || v.name;
      return `<a href="product.html?id=${v.id}" class="pd-ver${v.id === p.id ? ' on' : ''}"${v.id === p.id ? ' aria-current="true"' : ''}>${esc(label)}</a>`;
    }).join('');
  }

  // الكمية والإضافة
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

  const btn = $('pdAdd');
  if (p.stock === 0) {
    [btn, $('pdPlus'), $('pdMinus')].forEach(b => { b.disabled = true; });
    btn.textContent = 'غير متوفر';
  }
  btn.addEventListener('click', () => {
    if (btn.classList.contains('loading')) return;
    btn.classList.add('loading');
    btn.disabled = true;
    btn.innerHTML = '<span class="pc-spin" aria-hidden="true"></span>جارٍ الإضافة…';
    setTimeout(() => {
      for (let i = 0; i < qty; i++) Cart.add({ id: p.id, name: p.name, img: p.img, price: p.price, old: p.old });
      btn.classList.remove('loading');
      btn.disabled = false;
      btn.textContent = 'أضف إلى السلة';
      $('pdMsg').innerHTML = `✓ أُضيف إلى السلة · <a href="#" data-open-cart>عرض السلة</a>`;
      const cartIcon = document.querySelector('.cart');
      cartIcon?.classList.remove('bump'); void cartIcon?.offsetWidth; cartIcon?.classList.add('bump');
    }, 900);
  });

  // الصور + التكبير عند مرور الماوس
  const imgs = d.gallery;
  $('pdThumbs').innerHTML = imgs.map((src, i) =>
    `<button type="button" role="tab" class="pd-thumb${i ? '' : ' on'}" aria-selected="${!i}" aria-label="الصورة ${i + 1}" data-i="${i}"><img src="${src}" alt=""></button>`).join('');
  function show(i) {
    $('pdImg').src = imgs[i];
    $('pdImg').alt = p.name;
    document.querySelectorAll('.pd-thumb').forEach((t, j) => { t.classList.toggle('on', j === i); t.setAttribute('aria-selected', j === i); });
  }
  $('pdThumbs').addEventListener('click', e => { const t = e.target.closest('.pd-thumb'); if (t) show(Number(t.dataset.i)); });
  show(0);

  const main = $('pdMain'), img = $('pdImg');
  main.addEventListener('mousemove', e => {
    if (!matchMedia('(hover: hover)').matches) return;
    const r = main.getBoundingClientRect();
    img.style.transformOrigin = `${((e.clientX - r.left) / r.width) * 100}% ${((e.clientY - r.top) / r.height) * 100}%`;
    main.classList.add('zooming');
  });
  main.addEventListener('mouseleave', () => main.classList.remove('zooming'));

  // منتجات مشابهة: نفس القسم أولاً
  const pool = Catalog.all.filter(x => x.id === x.canonical && x.id !== p.id);
  const related = [...pool.filter(x => x.section === p.section), ...pool.filter(x => x.section !== p.section)].slice(0, 6);
  $('pdRelated').innerHTML = related.map(x => Catalog.card(x.raw, x.section, Number(x.id.split('-').pop()))).join('');
})();
