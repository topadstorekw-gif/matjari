// صفحة كل العلامات التجارية (من قاعدة البيانات فقط)
(function () {
  const grid = document.getElementById('bpGrid');
  if (!grid) return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  // صيغة العدد بالعربي: منتج واحد، منتجان، 3 منتجات، 11 منتجاً
  const countText = n => n === 0 ? 'لا توجد منتجات' : n === 1 ? 'منتج واحد' : n === 2 ? 'منتجان' : n <= 10 ? `${n} منتجات` : `${n} منتجاً`;
  const brandsWord = n => n === 0 ? 'لا توجد علامات تجارية بعد' : n === 1 ? 'علامة تجارية واحدة' : n === 2 ? 'علامتان تجاريتان' : n <= 10 ? `${n} علامات تجارية` : `${n} علامة تجارية`;

  function draw(list) {
    document.getElementById('bpTotal').textContent = brandsWord(list.length);
    // الشعار يُعرض صغيراً ← النسخة الصغيرة logo_thumb إن وجدت، وما بعد الصف الأول بتحميل كسول
    grid.innerHTML = list.map((b, i) => `
      <a href="/b/${encodeURIComponent(b.slug)}" class="bp-card" style="--brand:${esc(b.color || '#232f3e')}">
        <span class="bp-band"></span>
        <span class="bp-logo">${b.logo ? `<img src="${esc(b.logo_thumb || b.logo)}" alt="${esc(b.alt || b.name)}"${b.title ? ` title="${esc(b.title)}"` : ''}${i >= 4 ? ' loading="lazy"' : ''}>` : `<b class="brand-ph">${esc(b.name)}</b>`}</span>
        <span class="bp-names"><b>${esc(b.name_ar)}</b><small>${esc(b.name)}</small></span>
        ${b.description ? `<p class="bp-desc">${esc(b.description)}</p>` : ''}
        <span class="bp-count">${countText(b.count || 0)}</span>
        <span class="bp-btn">تسوق منتجات ${esc(b.name_ar)}<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg></span>
      </a>`).join('');
  }
  // تحميل: بطاقات رمادية
  document.getElementById('bpTotal').textContent = 'جارٍ التحميل…';
  grid.innerHTML = Array.from({ length: 4 }, () => '<span class="bp-card skel-box" style="min-height:260px" aria-hidden="true"></span>').join('');
  if (typeof Api === 'undefined') { draw([]); return; }
  Api.get('brands').then(r => draw(r.brands || [])).catch(() => { draw([]); document.getElementById('bpTotal').textContent = 'تعذّر تحميل العلامات التجارية'; });
})();
