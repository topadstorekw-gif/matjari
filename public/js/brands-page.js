// صفحة كل العلامات التجارية (من قاعدة البيانات، أو العلامات المكتوبة إذا لم يتوفر الخادم)
(function () {
  const grid = document.getElementById('bpGrid');
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  // عدد المنتجات لكل علامة حسب الاسم (منتج واحد لكل اسم)
  const seen = new Set();
  const counts = {};
  Catalog.all.forEach(p => {
    const b = p.brand && Catalog.BRANDS[p.brand];
    if (!b || seen.has(p.name)) return;
    seen.add(p.name);
    const k = b.name.toLowerCase().replace(/\s+/g, '');
    counts[k] = (counts[k] || 0) + 1;
  });
  const countOf = name => counts[name.toLowerCase().replace(/\s+/g, '')] || 0;
  // صيغة العدد بالعربي: منتج واحد، منتجان، 3 منتجات، 11 منتجاً
  const countText = n => n === 0 ? 'لا توجد منتجات' : n === 1 ? 'منتج واحد' : n === 2 ? 'منتجان' : n <= 10 ? `${n} منتجات` : `${n} منتجاً`;
  const brandsWord = n => n === 1 ? 'علامة تجارية واحدة' : n === 2 ? 'علامتان تجاريتان' : n <= 10 ? `${n} علامات تجارية` : `${n} علامة تجارية`;

  function draw(list) {
    document.getElementById('bpTotal').textContent = brandsWord(list.length);
    grid.innerHTML = list.map(b => `
      <a href="${b.slug ? '/b/' + encodeURIComponent(b.slug) : 'search.html?q=' + encodeURIComponent(b.name)}" class="bp-card" style="--brand:${esc(b.color || '#232f3e')}">
        <span class="bp-band"></span>
        <span class="bp-logo">${b.logo ? `<img src="${esc(b.logo)}" alt="${esc(b.alt || b.name)}"${b.title ? ` title="${esc(b.title)}"` : ''}>` : `<b class="brand-ph">${esc(b.name)}</b>`}</span>
        <span class="bp-names"><b>${esc(b.name_ar)}</b><small>${esc(b.name)}</small></span>
        ${b.description ? `<p class="bp-desc">${esc(b.description)}</p>` : ''}
        <span class="bp-count">${countText(countOf(b.name))}</span>
        <span class="bp-btn">تسوق منتجات ${esc(b.name_ar)}<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg></span>
      </a>`).join('');
  }
  // العلامات المكتوبة في التصميم تظهر فوراً، ثم تُستبدل ببيانات لوحة التحكم
  draw(Object.values(Catalog.BRANDS).map(b => ({ name: b.name, name_ar: b.ar, logo: b.logo, color: b.color, description: b.desc })));
  if (typeof Api !== 'undefined') {
    Api.get('brands').then(r => { if (r.brands && r.brands.length) draw(r.brands); }).catch(() => {});
  }
})();
