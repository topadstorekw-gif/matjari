// صفحة كل العلامات التجارية
(function () {
  const grid = document.getElementById('bpGrid');
  const entries = Object.entries(Catalog.BRANDS);
  // عدد المنتجات لكل علامة (منتج واحد لكل اسم)
  const seen = new Set();
  const counts = {};
  Catalog.all.forEach(p => {
    if (!p.brand || seen.has(p.name)) return;
    seen.add(p.name);
    counts[p.brand] = (counts[p.brand] || 0) + 1;
  });
  // صيغة العدد بالعربي: منتج واحد، منتجان، 3 منتجات، 11 منتجاً
  const countText = n => n === 0 ? 'لا توجد منتجات' : n === 1 ? 'منتج واحد' : n === 2 ? 'منتجان' : n <= 10 ? `${n} منتجات` : `${n} منتجاً`;
  document.getElementById('bpTotal').textContent = `${entries.length} علامات تجارية`;
  grid.innerHTML = entries.map(([key, b]) => `
    <a href="search.html?q=${encodeURIComponent(b.name)}" class="bp-card" style="--brand:${b.color}">
      <span class="bp-band"></span>
      <span class="bp-logo"><img src="${b.logo}" alt="${b.name}"></span>
      <span class="bp-names"><b>${b.ar}</b><small>${b.name}</small></span>
      <p class="bp-desc">${b.desc}</p>
      <span class="bp-count">${countText(counts[key] || 0)}</span>
      <span class="bp-btn">تسوق منتجات ${b.ar}<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg></span>
    </a>`).join('');
})();
