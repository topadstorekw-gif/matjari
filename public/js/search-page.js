// صفحة نتائج البحث: search.html?q=...
(function () {
  const $ = id => document.getElementById(id);
  const params = new URLSearchParams(location.search);
  const q = (params.get('q') || '').trim();

  // كتابة كلمة البحث في حقل البحث بالهيدر
  const input = $('searchInput');
  if (input) input.value = q;
  document.title = q ? `${q} | نتائج البحث | متجري` : 'نتائج البحث | متجري';   // «متجري» يُستبدل باسم المتجر في js/main.js

  let all = [], isDb = false, loading = false;
  const state = { sections: new Set(), min: null, max: null, inStock: false, onSale: false, sort: 'relevance' };
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const label = id => id;
  const cardOf = p => Catalog.dbCard(p.db);
  // 24 بطاقة ثم «عرض المزيد» (مثل صفحة القسم): رسم كل النتائج مرة وحدة يعلّق الجوال. العدد والتصفية على كل النتائج
  const PAGE = 24;
  let shown = Math.max(PAGE, Number(history.state?.spShown) || 0), current = [];   // الرجوع للصفحة: نفس العدد اللي كان ظاهراً
  const keep = () => { try { history.replaceState({ ...history.state, spShown: shown }, ''); } catch (e) { /* لا يهم */ } };
  const more = () => {
    $('spMore').hidden = current.length <= shown;
    $('spMore').textContent = `عرض المزيد (${current.length - shown})`;
  };
  const rerender = () => { shown = PAGE; keep(); render(); };

  // ===== الأقسام الموجودة في النتائج مع العدد =====
  function drawSections() {
    const counts = {};
    all.forEach(p => { if (p.section) counts[p.section] = (counts[p.section] || 0) + 1; });
    $('spSections').innerHTML = Object.keys(counts).length
      ? Object.entries(counts).map(([id, n]) => `<label class="spf-check"><input type="checkbox" value="${esc(id)}"> ${esc(label(id))} <span class="spf-n">(${n})</span></label>`).join('')
      : '<p class="spf-none">—</p>';
  }

  function filtered() {
    let list = all.filter(p =>
      (!state.sections.size || state.sections.has(p.section)) &&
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

  function activeFilters() {
    return state.sections.size + (state.min !== null || state.max !== null ? 1 : 0) + state.inStock + state.onSale;
  }

  function render() {
    const list = filtered();
    $('spTitle').innerHTML = q ? `نتائج البحث عن <span class="sp-q">«${q.replace(/[<>&"]/g, '')}»</span>` : 'البحث';
    $('spCount').textContent = q ? `${list.length} ${list.length === 1 ? 'منتج' : 'منتجات'}${list.length !== all.length ? ` من ${all.length}` : ''}` : '';
    const n = activeFilters();
    $('spFilterCount').textContent = n ? `(${n})` : '';
    $('spClear').hidden = !n;

    current = list;
    $('spGrid').innerHTML = list.slice(0, shown).map(cardOf).join('');
    more();
    $('spGrid').hidden = !list.length;
    const empty = !list.length;
    $('spEmpty').hidden = !empty;
    if (empty) {
      if (!q) { $('spEmptyTitle').textContent = 'اكتب كلمة للبحث'; $('spEmptyText').textContent = 'ابحث باسم المنتج أو القسم من حقل البحث في الأعلى.'; }
      else if (all.length) { $('spEmptyTitle').textContent = 'لا توجد منتجات بهذه الفلاتر'; $('spEmptyText').textContent = 'غيّر الفلاتر أو اضغط «مسح الكل».'; }
      else { $('spEmptyTitle').textContent = `لم نجد نتائج لـ «${q}»`; $('spEmptyText').textContent = 'تأكد من كتابة الكلمة بشكل صحيح، أو جرّب كلمة أعم.'; }
    }
    // لا توجد نتائج: اقتراح أقسام المتجر الرئيسية
    const roots = window.StoreCategories || [];
    $('spSuggest').innerHTML = roots.length ? '<span>تصفّح:</span>' + roots.slice(0, 6).map(c => `<a href="/c/${encodeURIComponent(c.slug)}">${esc(c.name)}</a>`).join('') : '';
    $('spSuggest').hidden = !!(q && all.length) || !roots.length;
    document.querySelector('.sp-filters').hidden = !all.length;
    document.querySelector('.sp-tools').hidden = !all.length;
    document.querySelectorAll('#spPriceChips button').forEach(b => {
      b.classList.toggle('on', String(state.min ?? '') === b.dataset.min && String(state.max ?? '') === b.dataset.max);
    });
  }

  // ===== الأحداث =====
  $('spMore').addEventListener('click', () => {   // نضيف الجديد فقط بدون إعادة رسم الموجود
    $('spGrid').insertAdjacentHTML('beforeend', current.slice(shown, shown + PAGE).map(cardOf).join(''));
    shown += PAGE; keep(); more();
  });
  $('spSections').addEventListener('change', e => {
    if (e.target.checked) state.sections.add(e.target.value); else state.sections.delete(e.target.value);
    rerender();
  });
  const num = v => (v === '' || isNaN(Number(v)) ? null : Number(v));
  ['spMin', 'spMax'].forEach(id => $(id).addEventListener('input', () => {
    state.min = num($('spMin').value);
    state.max = num($('spMax').value);
    rerender();
  }));
  $('spPriceChips').addEventListener('click', e => {
    const b = e.target.closest('button');
    if (!b) return;
    const same = b.classList.contains('on');
    $('spMin').value = same ? '' : b.dataset.min;
    $('spMax').value = same ? '' : b.dataset.max;
    state.min = num($('spMin').value);
    state.max = num($('spMax').value);
    rerender();
  });
  $('spInStock').addEventListener('change', e => { state.inStock = e.target.checked; rerender(); });
  $('spOnSale').addEventListener('change', e => { state.onSale = e.target.checked; rerender(); });
  $('spSort').addEventListener('change', e => { state.sort = e.target.value; rerender(); });
  $('spClear').addEventListener('click', () => {
    state.sections.clear(); state.min = state.max = null; state.inStock = state.onSale = false;
    document.querySelectorAll('#spFilters input').forEach(i => { if (i.type === 'checkbox') i.checked = false; else i.value = ''; });
    rerender();
  });

  // الجوال: الفلاتر تُفتح وتُغلق بزر «تصفية»
  const toggle = open => {
    document.querySelector('.sp-filters').classList.toggle('open', open);
    $('spFilterBtn').setAttribute('aria-expanded', open);
  };
  $('spFilterBtn').addEventListener('click', () => toggle(!document.querySelector('.sp-filters').classList.contains('open')));
  $('spApply').addEventListener('click', () => { toggle(false); $('spGrid').scrollIntoView({ behavior: 'smooth', block: 'start' }); });

  // النتائج من قاعدة البيانات (منتجات المتجر فقط)
  async function start() {
    if (q && typeof Api !== 'undefined') {
      $('spCount').textContent = 'جارٍ البحث…';
      $('spGrid').hidden = false;
      $('spGrid').innerHTML = Catalog.skeleton(8);
      loading = true;
      try {
        const r = await Api.get('search?q=' + encodeURIComponent(q) + '&limit=200');
        isDb = true;
        all = r.products.map(p => ({ id: 'db-' + p.id, name: p.name, price: p.price, old: p.old, stock: p.stock, section: p.category || '', db: p }));
        // أقسام يطابق اسمها البحث: روابط لصفحة القسم فوق النتائج
        const cats = r.categories || [];
        $('spCats').hidden = !cats.length;
        $('spCats').innerHTML = cats.length ? '<span>تصفّح القسم:</span>' + cats.map(c => `<a href="/c/${encodeURIComponent(c.slug)}">${esc(c.name)} ›</a>`).join('') : '';
      } catch (e) { all = []; }
      loading = false;
    }
    drawSections();
    render();
    if (q && !isDb) { $('spEmptyTitle').textContent = 'تعذّر البحث الآن'; $('spEmptyText').textContent = 'تحقق من الاتصال ثم حدّث الصفحة.'; }
  }
  start();
  // أثناء البحث لا نرسم «لم نجد نتائج» قبل وصول النتائج (كانت تظهر لحظة ثم تختفي وتقفز الصفحة)
  document.addEventListener('categories:ready', () => { if (!all.length && !loading) render(); });
})();
