// صفحة القسم: /c/الرابط — القسم وأقسامه الفرعية ومنتجاته مع التصفية والترتيب
(function () {
  const $ = id => document.getElementById(id);
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const PAGE = 24;
  const word = n => n === 0 ? 'لا توجد منتجات' : n === 1 ? 'منتج واحد' : n === 2 ? 'منتجان' : (n % 100 >= 3 && n % 100 <= 10) ? `${n} منتجات` : `${n} منتجاً`;
  const state = { subs: new Set(), brands: new Set(), min: null, max: null, inStock: false, onSale: false, sort: 'new', device: 0, q: '' };
  // بدون فرق أ/ا، ة/ه، ى/ي (نفس StoreSearchController::norm)
  const norm = s => s.toLowerCase().replace(/[\u064B-\u0652\u0640]/g, '').replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').replace(/\s+/g, ' ').trim();
  let data = null, shown = PAGE;
  // نفس الصفحة تعرض العلامة التجارية: /b/الرابط (منتجات الشركة مع التصفية حسب القسم)
  const isBrand = () => (data && data.kind === 'brand') || (window.__CATEGORY__ && window.__CATEGORY__.kind === 'brand') || new URLSearchParams(location.search).has('b');

  function notFound() {
    const brand = isBrand();
    $('cgTitle').textContent = brand ? 'العلامة التجارية غير موجودة' : 'القسم غير موجود';
    $('cgCount').textContent = '';
    document.querySelector('.sp-layout').hidden = true;
    $('cgGrid').innerHTML = '';   // بطاقات التحميل من القالب (الفوتر يظهر بعدها)
    document.querySelector('.sp-tools').hidden = true;
    $('cgCrumbs').innerHTML = '<a href="/">الرئيسية</a><span aria-hidden="true">‹</span><span>غير موجود</span>';
    const box = $('cgEmpty');
    document.querySelector('.cpg-wrap').appendChild(box);
    box.hidden = false;
    $('cgEmptyTitle').textContent = brand ? 'هذه العلامة التجارية غير موجودة أو مخفية' : 'هذا القسم غير موجود أو مخفي';
    $('cgEmptyText').textContent = brand ? 'ربما تغيّر رابطها. تصفّح كل العلامات التجارية.' : 'ربما تغيّر رابطه. تصفّح الأقسام من نافذة الأقسام.';
    if (brand) document.querySelector('.sp-suggest').innerHTML = '<a href="/">الصفحة الرئيسية</a><a href="/brands">كل العلامات التجارية</a>';
  }

  // الخادم يرسم نفس المحتوى أول مرة (StoreCategoryController::prerender) ← لا نعيد إنشاء الصور إذا لم يتغيّر شيء
  const put = (el, html) => { html = html.replace(/>\s+</g, '><').trim(); if (el.innerHTML !== html) el.innerHTML = html; };

  // «شنو جهازك؟»: صورة الجهاز واسمه — نفس FitDevices::tiles() في الخادم
  const deviceTiles = list => {
    const tile = (id, on, im, name) => `<button type="button" class="cg-dv" data-dev="${id}" aria-pressed="${on}"><span class="cg-dv-im">${im}</span><span class="cg-dv-n">${esc(name)}</span></button>`;
    return tile(0, true, '<svg viewBox="0 0 24 24"><rect x="4" y="4" width="6.5" height="6.5" rx="1.5"></rect><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.5"></rect><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.5"></rect><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.5"></rect></svg>', 'الكل')
      + list.map(d => tile(d.id, false, d.image ? `<img src="${esc(d.image_thumb || d.image)}" alt="">` : '<svg viewBox="0 0 24 24"><rect x="6.5" y="2.5" width="11" height="19" rx="2.5"></rect><path d="M10.5 18.5h3"></path></svg>', d.name)).join('');
  };

  // أقسام العلامة: صورة القسم واسمه وعدد منتجاته — نفس StoreBrandController::tiles() في الخادم
  const brandCats = (list, total) => {
    const tile = (id, im, name, n) => `<button type="button" class="cg-bc" data-sub="${id}" aria-pressed="${!id}"><span class="cg-bc-im">${im}</span><span class="cg-bc-t"><b>${esc(name)}</b><small>${word(n)}</small></span></button>`;
    return tile(0, '<svg viewBox="0 0 24 24"><rect x="4" y="4" width="6.5" height="6.5" rx="1.5"></rect><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.5"></rect><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.5"></rect><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.5"></rect></svg>', 'الكل', total)
      + list.map(s => tile(s.id, s.image ? `<img src="${esc(s.image_thumb || s.image)}" alt="">` : `<i>${esc([...s.name.trim()][0] || '')}</i>`, s.name, s.count)).join('');
  };

  function head() {
    const c = data.category;
    $('cgCrumbs').innerHTML = '<a href="/">الرئيسية</a>' +
      data.trail.map(t => `<span aria-hidden="true">‹</span><a href="${t.url ? esc(t.url) : '/c/' + encodeURIComponent(t.slug)}">${esc(t.name)}</a>`).join('') +
      `<span aria-hidden="true">‹</span><span aria-current="page">${esc(c.name)}</span>`;
    const brand = isBrand(), deals = data.kind === 'deals', flat = brand || deals || data.kind === 'all';
    $('cgTitle').textContent = brand && c.name_en && c.name_en !== c.name ? `${c.name} ${c.name_en}` : c.name;
    $('cgDesc').hidden = !(flat && c.description);
    $('cgDesc').textContent = (flat && c.description) || '';
    document.querySelector('.cg-head').classList.toggle('cg-brand', brand);
    document.querySelector('.cg-head').classList.toggle('cg-deals', deals);
    // الصورة تُعرض صغيرة ← النسخة الصغيرة image_thumb إن وجدت
    if (c.image) { $('cgImg').hidden = false; put($('cgImg'), `<img src="${esc(c.image_thumb || c.image)}" alt="${esc(c.alt)}">`); }
    if (deals) { $('cgImg').hidden = false; put($('cgImg'), '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8Z"/><circle cx="7.5" cy="7.5" r="1.5"/><path d="m9 15 6-6M9.5 9.5h.01M14.5 14.5h.01"/></svg>'); }
    const devices = data.devices || [];
    $('cgDev').hidden = !devices.length;
    put($('cgDevList'), devices.length ? deviceTiles(devices) : '');
    const bs = brand && data.children.length > 0;
    $('cgBs').hidden = !bs;
    put($('cgBs'), bs ? brandCats(data.children, data.products.length) : '');
    // الأقسام الفرعية بصورها
    $('cgSubs').hidden = flat || !data.children.length;
    put($('cgSubs'), data.children.map(s => `
      <a href="/c/${encodeURIComponent(s.slug)}" class="cg-sub">
        <span class="cg-sub-img">${s.image ? `<img src="${esc(s.image_thumb || s.image)}" alt="${esc(s.alt)}" loading="lazy">` : `<b>${esc([...s.name.trim()][0] || '')}</b>`}</span>
        <span class="cg-sub-name">${esc(s.name)}</span>
        <small>${word(s.count)}</small>
      </a>`).join(''));
    // فلاتر: الأقسام الفرعية والعلامات الموجودة في المنتجات
    $('cgSubLegend').textContent = flat || data.kind === 'collection' ? 'القسم' : 'القسم الفرعي';
    $('cgSubGroup').hidden = !data.children.some(s => s.count);
    $('cgSubFilter').innerHTML = data.children.filter(s => s.count).map(s => `<label class="spf-check"><input type="checkbox" value="${s.id}"> ${esc(s.name)} <span class="spf-n">(${s.count})</span></label>`).join('');
    const brands = {};
    data.products.forEach(p => { if (p.brand_id) brands[p.brand_id] = brands[p.brand_id] || { name: p.brand, n: 0 }; if (p.brand_id) brands[p.brand_id].n++; });
    $('cgBrandGroup').hidden = brand || !Object.keys(brands).length;
    if (deals && !data.products.length) {
      $('cgEmptyTitle').textContent = 'لا توجد عروض حالياً';
      $('cgEmptyText').textContent = 'العروض الجديدة تظهر هنا تلقائياً أول ما يتوفر خصم على أي منتج. تابعنا!';
      document.querySelector('.sp-suggest').innerHTML = '<a href="/">الصفحة الرئيسية</a><button type="button" class="link-btn" data-open-drawer>كل الأقسام</button>';
    }
    if (brand && !data.products.length) {
      $('cgEmptyTitle').textContent = `لا توجد منتجات ${c.name} حالياً`;
      $('cgEmptyText').textContent = 'تصفّح علامات تجارية أخرى، أو عُد لاحقاً.';
      document.querySelector('.sp-suggest').innerHTML = '<a href="/">الصفحة الرئيسية</a><a href="/brands">كل العلامات التجارية</a>';
    }
    $('cgBrands').innerHTML = Object.entries(brands).map(([id, b]) => `<label class="spf-check"><input type="checkbox" value="${id}"> ${esc(b.name)} <span class="spf-n">(${b.n})</span></label>`).join('');
  }

  function filtered() {
    const words = state.q ? state.q.split(' ') : [];
    let list = data.products.filter(p =>
      words.every(w => (p._t ??= norm(`${p.name} ${p.name_en || ''} ${p.brand || ''} ${p.brand_en || ''}`)).includes(w)) &&
      (!state.device || (p.devices || []).includes(state.device)) &&
      (!state.subs.size || p.subs.some(s => state.subs.has(s))) &&
      (!state.brands.size || state.brands.has(p.brand_id)) &&
      (state.min === null || p.price >= state.min) &&
      (state.max === null || p.price <= state.max) &&
      (!state.inStock || p.stock > 0) &&
      (!state.onSale || p.old));
    const off = p => (p.old ? 1 - p.price / p.old : 0);
    if (state.sort === 'price-asc') list = [...list].sort((a, b) => a.price - b.price);
    if (state.sort === 'price-desc') list = [...list].sort((a, b) => b.price - a.price);
    if (state.sort === 'discount') list = [...list].sort((a, b) => off(b) - off(a));
    return list;
  }
  const activeFilters = () => state.subs.size + state.brands.size + (state.min !== null || state.max !== null ? 1 : 0) + state.inStock + state.onSale;

  function render() {
    const list = filtered(), total = data.products.length;
    $('cgCount').textContent = list.length === total ? word(total) : `${word(list.length)} من ${total}`;
    const n = activeFilters();
    $('spFilterCount').textContent = n ? `(${n})` : '';
    $('spClear').hidden = !n;
    // شريط أقسام العلامة يتبع خانات «القسم» و«مسح الكل»
    $('cgBs').querySelectorAll('.cg-bc').forEach(b => { const id = Number(b.dataset.sub); b.setAttribute('aria-pressed', String(id ? state.subs.has(id) : !state.subs.size)); });
    $('cgGrid').innerHTML = list.slice(0, shown).map(Catalog.dbCard).join('');
    $('cgGrid').hidden = !list.length;
    $('cgMore').hidden = list.length <= shown;
    $('cgMore').textContent = `عرض المزيد (${list.length - shown})`;
    $('cgEmpty').hidden = list.length > 0;
    if (!list.length && total) { $('cgEmptyTitle').textContent = 'لا توجد منتجات بهذه الفلاتر'; $('cgEmptyText').textContent = data.kind === 'all' ? 'جرّب كلمة ثانية أو اضغط «مسح الفلاتر».' : 'غيّر الفلاتر أو اضغط «مسح الكل».'; }
    document.querySelector('.sp-filters').hidden = !total;
    document.querySelector('.sp-tools').hidden = !total;
    document.querySelectorAll('#spPriceChips button').forEach(b => {
      b.classList.toggle('on', String(state.min ?? '') === b.dataset.min && String(state.max ?? '') === b.dataset.max);
    });
  }
  const rerender = () => { shown = PAGE; render(); };

  // ===== الأحداث =====
  // المختار ينتقل لوسط الشريط (الشريط فقط، بدون تحريك الصفحة)
  const center = row => {
    const on = row.querySelector('[aria-pressed="true"]'), r = row.getBoundingClientRect(), o = on.getBoundingClientRect();
    row.scrollBy({ left: o.left + o.width / 2 - r.left - r.width / 2, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
  };
  $('cgBs').addEventListener('click', e => {
    const b = e.target.closest('.cg-bc');
    if (!b) return;
    const id = Number(b.dataset.sub), same = state.subs.size === 1 && state.subs.has(id);   // الضغط على المختار يرجع «الكل»
    state.subs = new Set(id && !same ? [id] : []);
    $('cgSubFilter').querySelectorAll('input').forEach(i => { i.checked = state.subs.has(Number(i.value)); });
    rerender();
    center($('cgBs'));
  });
  $('cgDevList').addEventListener('click', e => {
    const b = e.target.closest('.cg-dv');
    if (!b) return;
    const id = Number(b.dataset.dev);
    state.device = state.device === id ? 0 : id;   // الضغط على المختار يرجع «الكل»
    $('cgDevList').querySelectorAll('.cg-dv').forEach(x => x.setAttribute('aria-pressed', String(Number(x.dataset.dev) === state.device)));
    center($('cgDevList'));
    rerender();
  });
  $('cgSubFilter').addEventListener('change', e => { const v = Number(e.target.value); e.target.checked ? state.subs.add(v) : state.subs.delete(v); rerender(); });
  $('cgBrands').addEventListener('change', e => { const v = Number(e.target.value); e.target.checked ? state.brands.add(v) : state.brands.delete(v); rerender(); });
  const num = v => (v === '' || isNaN(Number(v)) ? null : Number(v));
  ['spMin', 'spMax'].forEach(id => $(id).addEventListener('input', () => { state.min = num($('spMin').value); state.max = num($('spMax').value); rerender(); }));
  $('spPriceChips').addEventListener('click', e => {
    const b = e.target.closest('button');
    if (!b) return;
    const same = b.classList.contains('on');
    $('spMin').value = same ? '' : b.dataset.min;
    $('spMax').value = same ? '' : b.dataset.max;
    state.min = num($('spMin').value); state.max = num($('spMax').value);
    rerender();
  });
  $('spInStock').addEventListener('change', e => { state.inStock = e.target.checked; rerender(); });
  $('spOnSale').addEventListener('change', e => { state.onSale = e.target.checked; rerender(); });
  $('spSort').addEventListener('change', e => { state.sort = e.target.value; rerender(); });
  $('spClear').addEventListener('click', () => {
    state.subs.clear(); state.brands.clear(); state.min = state.max = null; state.inStock = state.onSale = false;
    document.querySelectorAll('#spFilters input').forEach(i => { if (i.type === 'checkbox') i.checked = false; else i.value = ''; });
    rerender();
  });
  $('cgMore').addEventListener('click', () => { shown += PAGE; render(); });
  const toggle = open => { document.querySelector('.sp-filters').classList.toggle('open', open); $('spFilterBtn').setAttribute('aria-expanded', open); };
  $('spFilterBtn').addEventListener('click', () => toggle(!document.querySelector('.sp-filters').classList.contains('open')));
  $('spApply').addEventListener('click', () => { toggle(false); $('cgGrid').scrollIntoView({ behavior: 'smooth', block: 'start' }); });

  // ===== البيانات: يرسلها الخادم مع الصفحة، أو تُطلب بالرابط category.html?c=الرابط =====
  async function start() {
    if ('__CATEGORY__' in window) data = window.__CATEGORY__ && window.__CATEGORY__.missing ? null : window.__CATEGORY__;
    else {
      const qs = new URLSearchParams(location.search), b = qs.get('b'), slug = qs.get('c'), deals = qs.has('deals');
      if ((b || slug || deals) && typeof Api !== 'undefined') { try { data = await Api.get(deals ? 'deals' : b ? 'brands/' + encodeURIComponent(b) : 'categories/' + encodeURIComponent(slug)); } catch (e) { data = null; } }
    }
    if (!data) return notFound();
    if (!('__CATEGORY__' in window)) document.title = isBrand() ? `منتجات ${data.category.name} | ${(window.StoreSite && StoreSite.store.name) || 'متجري'}` : `${data.category.name} | ${(window.StoreSite && StoreSite.store.name) || 'متجري'}`;
    // العروض: الترتيب الافتراضي «الخصم الأكبر»
    if (data.kind === 'deals') {
      state.sort = 'discount'; $('spSort').value = 'discount';
      document.querySelectorAll('.nbar a').forEach(a => { const on = a.dataset.nav === 'deals'; a.classList.toggle('on', on); if (on) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current'); });
    }
    head();
    if (data.kind === 'all' && $('alBar')) allBar();
    render();
  }

  // ===== «كل المنتجات» /products: البحث والقسم والعلامة والسعر والترتيب فوق المنتجات =====
  // المختار يبقى في الرابط، فالرجوع من صفحة المنتج يرجع لنفس النتيجة
  function allBar() {
    const el = { q: $('alQ'), c: $('alCat'), b: $('alBrand'), min: $('alMin'), max: $('alMax'), s: $('alSort') };
    const box = $('alPriceBox'), btn = $('alPrice');
    const read = () => {
      state.q = norm(el.q.value);
      state.subs = new Set(el.c && el.c.value ? [Number(el.c.value)] : []);
      state.brands = new Set(el.b && el.b.value ? [Number(el.b.value)] : []);
      state.min = num(el.min.value); state.max = num(el.max.value);
      state.sort = el.s.value || 'new';
      const { min, max } = state, price = min !== null || max !== null;
      $('alPriceT').textContent = !price ? 'السعر' : (max === null ? `من ${min}` : min === null ? `لين ${max}` : `${min} – ${max}`) + ' د.ك';
      btn.classList.toggle('on', price);
      // الكبسولة: اسم الفلتر، وبعد الاختيار الاسم المختار (بدون «— » والعدد)
      [[el.c, 'القسم'], [el.b, 'العلامة'], [el.s, '']].forEach(([x, name]) => {
        if (!x) return;
        const w = x.closest('.alp-s'), on = !!x.value && x !== el.s;
        w.classList.toggle('on', on);
        w.querySelector('b').textContent = name && !on ? name : x.selectedOptions[0].textContent.replace(/^(— )+/, '').replace(/ \(\d+\)$/, '');
      });
      $('alChips').querySelectorAll('button').forEach(b => b.setAttribute('aria-pressed', String(price && String(min ?? '') === b.dataset.min && String(max ?? '') === b.dataset.max)));
      $('alQx').hidden = !el.q.value;
      $('alClear').hidden = !(state.q || state.subs.size || state.brands.size || price);
    };
    const go = () => {
      read();
      const u = new URLSearchParams();
      Object.entries(el).forEach(([k, x]) => { const v = x ? x.value.trim() : ''; if (v && !(k === 's' && v === 'new')) u.set(k, v); });
      // location.pathname: الصفحة فيها <base href="/">
      history.replaceState(history.state, '', location.pathname + (u.size || String(u) ? '?' + u : ''));
      rerender();
    };
    const from = new URLSearchParams(location.search);
    Object.entries(el).forEach(([k, x]) => { if (x) { x.value = from.get(k) || (k === 's' ? 'new' : ''); if (x.tagName === 'SELECT' && x.selectedIndex < 0) x.selectedIndex = 0; } });
    read();
    let t = 0;
    const later = () => { clearTimeout(t); t = setTimeout(go, 180); };
    [el.q, el.min, el.max].forEach(x => x.addEventListener('input', later));
    el.q.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); clearTimeout(t); go(); el.q.blur(); } });
    [el.c, el.b, el.s].forEach(x => x && x.addEventListener('change', go));
    $('alQx').addEventListener('click', () => { el.q.value = ''; go(); el.q.focus(); });
    const open = on => { box.hidden = !on; btn.setAttribute('aria-expanded', String(on)); };
    btn.addEventListener('click', () => open(box.hidden));
    $('alChips').addEventListener('click', e => {
      const b = e.target.closest('button'); if (!b) return;
      const same = b.getAttribute('aria-pressed') === 'true';
      el.min.value = same ? '' : b.dataset.min; el.max.value = same ? '' : b.dataset.max;
      go();
      if (!same) open(false);
    });
    $('alClear').addEventListener('click', () => { Object.entries(el).forEach(([k, x]) => { if (x && k !== 's') x.value = ''; }); open(false); go(); });
  }
  start();
  // الرجوع بزر المتصفح: يرجّع خانات التصفية كما تركها العميل بدون ما يخبر الصفحة، فنأخذ التصفية منها (وإلا تبقى الخانة مختارة والمنتجات كلها ظاهرة)
  addEventListener('pageshow', e => {
    if (e.persisted || !data || data.kind === 'all') return;
    const ids = id => [...$(id).querySelectorAll('input:checked')].map(i => Number(i.value));
    const key = () => JSON.stringify([[...state.subs], [...state.brands], state.min, state.max, state.inStock, state.onSale, state.sort]);
    const was = key();
    state.subs = new Set(ids('cgSubFilter')); state.brands = new Set(ids('cgBrands'));
    state.min = num($('spMin').value); state.max = num($('spMax').value);
    state.inStock = $('spInStock').checked; state.onSale = $('spOnSale').checked; state.sort = $('spSort').value || state.sort;
    if (key() !== was) rerender();
  });
})();
