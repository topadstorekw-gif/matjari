// البحث المباشر في الهيدر: نتائج فورية أثناء الكتابة
// يبحث في منتجات المتجر من قاعدة البيانات
(function () {
  const input = document.getElementById('searchInput');
  const box = document.getElementById('searchResults');
  const suggest = document.querySelector('.search-suggest');
  if (!input || !box || typeof Catalog === 'undefined') return;

  const kwd = n => `${Number(n).toFixed(3)} د.ك`;
  const esc = s => s.replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

  // توحيد الحروف العربية حتى تتطابق الكتابات المختلفة: أ إ آ ← ا، ة ← ه، ى ← ي، وحذف التشكيل
  const norm = s => s.toLowerCase()
    .replace(/[ً-ْـ]/g, '')
    .replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي')
    .replace(/\s+/g, ' ').trim();

  function stockHtml(n) {
    if (n === 0) return '<span class="sr-stock out">نفد من المخزون</span>';
    if (document.documentElement.classList.contains('no-low-stock')) return '<span class="sr-stock in">متوفر</span>';
    if (n === 9999) return '<span class="sr-stock in">متوفر</span>';   // منتج خارجي: بدون كمية
    if (n === 1) return '<span class="sr-stock low">آخر قطعة</span>';
    if (n <= (window.LOW_MAX || 5)) return `<span class="sr-stock low">آخر ${n} قطع</span>`;
    return `<span class="sr-stock in">متوفر · ${n} قطعة</span>`;
  }
  // تمييز الكلمات المطابقة في الاسم
  function highlight(name, words) {
    let html = esc(name);
    words.forEach(w => {
      if (w.length < 2) return;
      const re = new RegExp(`(${w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')})`, 'gi');
      html = html.replace(re, '<mark>$1</mark>');
    });
    return html;
  }

  const resultsUrl = q => `/search?q=${encodeURIComponent(q.trim())}`;

  // ===== البحث في قاعدة البيانات (منتجات المتجر فقط) =====
  let token = 0;
  // منتج من الخادم (للعرض وزر «أضف»)
  // الصورة صغيرة (56px في القائمة وفي السلة) ← النسخة الصغيرة thumb إن وجدت
  const fromDb = p => {
    const id = 'db-' + p.id, img = p.thumb || p.images_thumb?.[0] || p.image || Catalog.IMG.placeholder;
    Catalog.byId[id] = { id, canonical: id, name: p.name, img, price: p.price, old: p.old, stock: p.stock, ...(p.options ? { choose: '/p/' + encodeURIComponent(p.slug) } : {}) };
    return { id, name: p.name, img, url: '/p/' + encodeURIComponent(p.slug), stock: p.stock, price: p.price, old: p.old, sectionLabel: p.category || '' };
  };
  async function lookup(q) {
    if (typeof Api === 'undefined') return { items: [], total: 0, error: true };
    try {
      const r = await Api.get('search?q=' + encodeURIComponent(q.trim()) + '&limit=8');
      return { items: r.products.map(fromDb), total: r.total, cats: r.categories || [] };
    } catch (e) { return { items: [], total: 0, error: true, cats: [] }; }
  }

  let active = -1, results = [];
  async function search(q) {
    if (!norm(q)) { close(); return; }
    const my = ++token;
    const { items, total, error, cats } = await lookup(q);
    if (my !== token) return;   // وصل رد أقدم بعد رد أحدث
    results = items;
    active = -1;
    suggest.hidden = true;
    box.hidden = false;
    // أقسام يطابق اسمها البحث: روابط لصفحة القسم
    const catsHtml = (cats || []).length ? `<div class="sr-cats"><span>الأقسام:</span>${cats.map(c => `<a href="/c/${encodeURIComponent(c.slug)}">${esc(c.name)} ›</a>`).join('')}</div>` : '';
    if (!results.length) {
      box.innerHTML = error ? '<p class="sr-empty">تعذّر البحث الآن. تحقق من الاتصال وحاول مرة أخرى.</p>' : `<p class="sr-empty">لا توجد منتجات باسم «${esc(q.trim())}».${catsHtml ? '' : ' جرّب كلمة أخرى.'}</p>` + catsHtml;
      return;
    }
    const rawWords = q.trim().split(/\s+/);
    box.innerHTML = catsHtml + `<p class="sr-count">${results.length} ${results.length === 1 ? 'نتيجة' : 'نتائج'}</p>` + results.map((p, i) => `
      <div class="sr-item" role="option" id="sr-${i}" data-id="${p.id}" aria-selected="false">
        <a href="${p.url}" class="sr-img" tabindex="-1"><img src="${esc(p.img)}" alt="">${Catalog.marks(String(p.id).replace('db-', ''))}</a>
        <span class="sr-info">
          <a href="${p.url}" class="sr-name">${highlight(p.name, rawWords)}</a>
          <span class="sr-meta">${stockHtml(p.stock)}${p.sectionLabel ? `<span class="sr-sec">${esc(p.sectionLabel)}</span>` : ''}</span>
        </span>
        <span class="sr-side">
          <b class="sr-price">${kwd(p.price)}</b>
          ${p.old ? `<s>${kwd(p.old)}</s>` : ''}
          <button type="button" class="sr-add"${p.stock === 0 ? ' disabled' : ''} aria-label="أضف ${esc(p.name)} إلى السلة">${p.stock === 0 ? 'غير متوفر' : 'أضف'}</button>
        </span>
      </div>`).join('') +
      `<a href="${resultsUrl(q)}" class="sr-all">إظهار كل النتائج${total > results.length ? ` (${total})` : ''}<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg></a>`;
  }
  function close() {
    token++;
    box.hidden = true;
    box.innerHTML = '';
    suggest.hidden = !!suggest.dataset.empty;
    results = [];
    active = -1;
  }
  function setActive(i) {
    const items = box.querySelectorAll('.sr-item');
    if (!items.length) return;
    active = (i + items.length) % items.length;
    items.forEach((el, j) => el.setAttribute('aria-selected', j === active));
    items[active].scrollIntoView({ block: 'nearest' });
    input.setAttribute('aria-activedescendant', `sr-${active}`);
  }

  let timer;
  input.setAttribute('autocomplete', 'off');
  input.setAttribute('aria-controls', 'searchResults');
  input.addEventListener('input', () => {
    clearTimeout(timer);
    timer = setTimeout(() => search(input.value), 250);   // طلب واحد بعد توقف الكتابة
  });
  input.addEventListener('keydown', e => {
    if (box.hidden) return;
    if (e.key === 'ArrowDown') { e.preventDefault(); setActive(active + 1); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); setActive(active - 1); }
    else if (e.key === 'Enter' && active >= 0) {
      e.preventDefault();
      box.querySelectorAll('.sr-add')[active]?.click();
    }
  });
  // Enter أو زر البحث: صفحة نتائج البحث
  input.closest('form')?.addEventListener('submit', e => {
    e.preventDefault();
    if (active >= 0 && !box.hidden) return;
    if (norm(input.value)) location.href = resultsUrl(input.value);
  });
  // تحت حقل البحث: أقسام المتجر الرئيسية (من قاعدة البيانات) بدل كلمات ثابتة
  function fillSuggest(roots) {
    if (!suggest) return;
    if (!roots || !roots.length) { suggest.hidden = true; suggest.dataset.empty = '1'; return; }
    suggest.innerHTML = '<span>تصفّح:</span>' + roots.slice(0, 6).map(c => `<a href="/c/${encodeURIComponent(c.slug)}">${esc(c.name)}</a>`).join('');
  }
  if (suggest) suggest.innerHTML = '';
  if (window.StoreCategories) fillSuggest(window.StoreCategories);
  document.addEventListener('categories:ready', e => fillSuggest(e.detail));

  // الإضافة للسلة من النتائج
  box.addEventListener('click', e => {
    if (!e.target.closest('.sr-all, .sr-name, .sr-img')) e.stopPropagation();   // لا تُغلق لوحة البحث
    if (e.target.closest('.sr-all, .sr-name, .sr-img')) return;   // الروابط تعمل عادي
    const btn = e.target.closest('.sr-add');
    if (!btn || btn.disabled || btn.classList.contains('loading')) return;
    if (document.body.classList.contains('purchase-off')) return;
    const p = Catalog.byId[btn.closest('.sr-item').dataset.id];
    if (p.choose) { location.href = p.choose; return; }   // له خيارات: الاختيار من صفحة المنتج
    btn.classList.add('loading');
    btn.innerHTML = '<span class="pc-spin" aria-hidden="true"></span>';
    setTimeout(() => {
      Cart.add({ id: p.id, name: p.name, img: p.img, price: p.price, old: p.old });
      btn.classList.remove('loading');
      btn.classList.add('done');
      btn.textContent = '✓ أُضيف';
      setTimeout(() => { btn.classList.remove('done'); btn.textContent = 'أضف'; }, 1400);
    }, 700);
  });
})();
