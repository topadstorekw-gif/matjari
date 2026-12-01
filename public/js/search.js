// البحث المباشر في الهيدر: نتائج فورية أثناء الكتابة
// يبحث في الكتالوج التجريبي، ويُربط ببحث الخادم عند ربط المنتجات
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

  // تبسيط الكلمة: حذف «ال» في البداية وعلامات الجمع (سماعات ← سماع، الشواحن ← شواحن)
  const stem = w => {
    if (w.length > 4 && w.startsWith('ال')) w = w.slice(2);
    if (w.length > 4 && /(ات|ون|ين)$/.test(w)) w = w.slice(0, -2);
    if (w.length > 3 && w.endsWith('ه')) w = w.slice(0, -1);
    return w;
  };

  // منتج واحد لكل اسم (نفس المنتج يظهر في أكثر من قسم)
  const products = Catalog.all.filter((p, i, arr) => arr.findIndex(x => x.name === p.name) === i)
    .map(p => {
      const b = p.brand ? Catalog.BRANDS[p.brand] : null;
      return { ...p, key: norm(`${p.name} ${Catalog.sectionTitle(p.section)} ${b ? `${b.name} ${b.ar}` : ''}`) };
    });

  function stockHtml(n) {
    if (n === 0) return '<span class="sr-stock out">نفد من المخزون</span>';
    if (n === 1) return '<span class="sr-stock low">آخر قطعة</span>';
    if (n <= 5) return `<span class="sr-stock low">آخر ${n} قطع</span>`;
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

  // كل المنتجات المطابقة مرتبة حسب الصلة (تستخدمها صفحة نتائج البحث أيضاً)
  function find(q) {
    const nq = norm(q || '');
    if (!nq) return [];
    const words = nq.split(' ').map(stem);
    const score = p => words.filter(w => p.key.includes(w)).length;
    // أولاً: المنتجات التي فيها كل الكلمات. إذا لا يوجد: التي فيها بعض الكلمات
    let found = products.filter(p => score(p) === words.length);
    if (!found.length && words.length > 1) found = products.filter(p => score(p) > 0);
    return found.sort((a, b) => score(b) - score(a) || (b.stock > 0) - (a.stock > 0) || a.key.indexOf(words[0]) - b.key.indexOf(words[0]));
  }
  window.ProductSearch = { find, highlight: (name, q) => highlight(name, String(q).trim().split(/\s+/)) };
  const resultsUrl = q => `search.html?q=${encodeURIComponent(q.trim())}`;

  // ===== البحث في قاعدة البيانات (الخادم)، والكتالوج التجريبي إذا لم يتوفر الخادم =====
  let apiDown = typeof Api === 'undefined', token = 0;
  // منتج من الخادم بنفس شكل منتجات الكتالوج (للعرض وزر «أضف»)
  const fromDb = p => {
    const id = 'db-' + p.id;
    Catalog.byId[id] = { id, canonical: id, name: p.name, img: p.image || Catalog.IMG.headset, price: p.price, old: p.old, stock: p.stock };
    return { id, name: p.name, img: p.image || Catalog.IMG.headset, url: '/p/' + encodeURIComponent(p.slug), stock: p.stock, price: p.price, old: p.old, sectionLabel: p.category || '' };
  };
  const fromCatalog = p => ({ id: p.id, name: p.name, img: p.img, url: Catalog.productUrl(p.name), stock: p.stock, price: p.price, old: p.old, sectionLabel: Catalog.sectionTitle(p.section) });
  async function lookup(q) {
    if (!apiDown) {
      try {
        const r = await Api.get('search?q=' + encodeURIComponent(q.trim()) + '&limit=8');
        return { items: r.products.map(fromDb), total: r.total };
      } catch (e) { apiDown = true; }
    }
    const all = find(q);
    return { items: all.slice(0, 8).map(fromCatalog), total: all.length };
  }

  let active = -1, results = [];
  async function search(q) {
    if (!norm(q)) { close(); return; }
    const my = ++token;
    const { items, total } = await lookup(q);
    if (my !== token) return;   // وصل رد أقدم بعد رد أحدث
    results = items;
    active = -1;
    suggest.hidden = true;
    box.hidden = false;
    if (!results.length) {
      box.innerHTML = `<p class="sr-empty">لا توجد نتائج لـ «${esc(q.trim())}». جرّب كلمة أخرى مثل «سماعة» أو «مروحة».</p>`;
      return;
    }
    const rawWords = q.trim().split(/\s+/);
    box.innerHTML = `<p class="sr-count">${results.length} ${results.length === 1 ? 'نتيجة' : 'نتائج'}</p>` + results.map((p, i) => `
      <div class="sr-item" role="option" id="sr-${i}" data-id="${p.id}" aria-selected="false">
        <a href="${p.url}" class="sr-img" tabindex="-1"><img src="${esc(p.img)}" alt=""></a>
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
    suggest.hidden = false;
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
    timer = setTimeout(() => search(input.value), 120);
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
  // كلمات «الأكثر بحثاً» تبحث مباشرة
  suggest?.addEventListener('click', e => {
    const a = e.target.closest('a');
    if (!a) return;
    e.preventDefault();
    input.value = a.textContent.trim();
    search(input.value);
    input.focus();
  });

  // الإضافة للسلة من النتائج
  box.addEventListener('click', e => {
    if (!e.target.closest('.sr-all, .sr-name, .sr-img')) e.stopPropagation();   // لا تُغلق لوحة البحث
    if (e.target.closest('.sr-all, .sr-name, .sr-img')) return;   // الروابط تعمل عادي
    const btn = e.target.closest('.sr-add');
    if (!btn || btn.disabled || btn.classList.contains('loading')) return;
    if (document.body.classList.contains('purchase-off')) return;
    const p = Catalog.byId[btn.closest('.sr-item').dataset.id];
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
