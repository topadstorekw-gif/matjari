// صفحة المنتج: product.html?id=...
(function () {
  const $ = id => document.getElementById(id);
  const kwd = n => `${Number(n).toFixed(3)} د.ك`;
  const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

  const raw = Catalog.byId[new URLSearchParams(location.search).get('id')];
  if (!raw) {
    document.querySelectorAll('#pd, .pd-card, #pdRows').forEach(el => { el.hidden = true; });
    $('pdNotFound').hidden = false;
    return;
  }
  const p = Catalog.byId[raw.canonical];
  const d = Catalog.details(p);
  const brand = p.brand ? Catalog.BRANDS[p.brand] : null;
  const off = p.old ? Math.round((1 - p.price / p.old) * 100) : 0;
  const sec = Catalog.sectionTitle(p.section);
  document.title = `${p.name} | متجري`;

  // ===== المسار =====
  $('pdCrumbs').innerHTML = `<a href="index.html">الرئيسية</a><span aria-hidden="true">‹</span>
    <a href="search.html?q=${encodeURIComponent(sec)}">${sec}</a><span aria-hidden="true">‹</span>
    <b class="crumb-cur">${esc(p.name)}</b>`;

  // ===== المعلومات =====
  if (p.badge) {
    $('pdBadge').hidden = false;
    $('pdBadge').textContent = p.badge;
    $('pdBadge').classList.toggle('best', p.badge === 'الأكثر مبيعاً');
  }
  $('pdTitle').textContent = p.name;
  $('pdBrand').hidden = !brand;
  if (brand) {
    $('pdBrand').href = `search.html?q=${encodeURIComponent(brand.name)}`;
    $('pdBrand').innerHTML = `<img src="${brand.logo}" alt="">${brand.name}`;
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
  $('pdHighlights').innerHTML = d.highlights.map(h => `<li>${esc(h)}</li>`).join('');
  $('pdDesc').textContent = d.desc;
  $('pdSpecs').innerHTML = Object.entries(d.specs).filter(([k]) => !k.includes('SKU'))
    .map(([k, v]) => `<tr><td>${esc(k)}</td><td>${esc(v)}</td></tr>`).join('');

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
    if (addBtn.classList.contains('loading')) return;
    addBtn.classList.add('loading');
    addBtn.innerHTML = '<span class="pc-spin" aria-hidden="true"></span>جارٍ الإضافة…';
    setTimeout(() => {
      addAll();
      addBtn.classList.remove('loading');
      addBtn.classList.add('done');
      addBtn.textContent = '✓ تمت الإضافة';
      $('pdMsg').innerHTML = `<a href="#" data-open-cart>عرض السلة</a>`;
      const cartIcon = document.querySelector('.cart');
      cartIcon?.classList.remove('bump'); void cartIcon?.offsetWidth; cartIcon?.classList.add('bump');
      setTimeout(() => { addBtn.innerHTML = addLabel; addBtn.classList.remove('done'); }, 1200);
    }, 700);
  });
  nowBtn.addEventListener('click', () => { addAll(); location.href = 'checkout.html'; });

  // ===== الصور: أسهم، عدّاد، حركة انتقال، وتكبير عند مرور الماوس =====
  const imgs = d.gallery;
  const img = $('pdImg');
  let cur = 0;
  $('pdThumbs').innerHTML = imgs.map((src, i) =>
    `<button type="button" role="tab" class="pd-thumb${i ? '' : ' on'}" aria-selected="${!i}" aria-label="الصورة ${i + 1}" data-i="${i}"><img src="${src}" alt=""></button>`).join('');
  function show(i, dir) {
    cur = (i + imgs.length) % imgs.length;
    img.src = imgs[cur];
    img.alt = p.name;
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
    if (Math.abs(dx) > 40) show(cur + (dx < 0 ? 1 : -1), dx < 0 ? 1 : -1);
    sx = null;
  });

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
