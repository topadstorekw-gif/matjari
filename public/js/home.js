// الصفحة الرئيسية: أقسام المنتجات بأسلوب أمازون
// تُعرض أولاً بالتصميم الحالي، ثم تُرتَّب وتُملأ من «واجهة المتجر» في لوحة التحكم إذا توفر الخادم
(function () {
  const { SECTIONS, card } = Catalog;
  const root = document.getElementById('productRows');
  if (!root) return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const ARROW = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg>';

  // قسم منتجات: متحرك (صف يتحرك يميناً ويساراً) أو ثابت (شبكة، منتجين في كل صف على الجوال)
  function section(id, title, layout, cards, link) {
    return `<section class="prow" aria-labelledby="t-${id}">
      <div class="prow-head">
        <h2 id="t-${id}">${esc(title)}</h2>
        ${link ? `<a href="${esc(link)}" class="prow-all">عرض الكل${ARROW}</a>` : ''}
      </div>
      ${layout === 'grid'
        ? `<div class="prow-grid">${cards}</div>`
        : `<div class="prow-scroll">
        <button type="button" class="prow-arrow prev" aria-label="السابق"><svg viewBox="0 0 24 24"><path d="m9 6 6 6-6 6"/></svg></button>
        <div class="prow-track">${cards}</div>
        <button type="button" class="prow-arrow next" aria-label="التالي"><svg viewBox="0 0 24 24"><path d="m15 6-6 6 6 6"/></svg></button>
      </div>`}
    </section>`;
  }

  // أسهم التمرير (الديسكتوب)
  function arrows(scope) {
    scope.querySelectorAll('.prow-scroll').forEach(box => {
      const track = box.querySelector('.prow-track');
      const step = () => track.clientWidth * 0.8;
      // في الصفحات العربية: "التالي" يحرّك المحتوى لليسار (قيمة سالبة)
      box.querySelector('.next').addEventListener('click', () => track.scrollBy({ left: -step(), behavior: 'smooth' }));
      box.querySelector('.prev').addEventListener('click', () => track.scrollBy({ left: step(), behavior: 'smooth' }));
      const update = () => {
        const max = track.scrollWidth - track.clientWidth;
        const pos = Math.abs(track.scrollLeft);
        box.querySelector('.prev').hidden = pos < 5;
        box.querySelector('.next').hidden = pos > max - 5;
      };
      track.addEventListener('scroll', update, { passive: true });
      window.addEventListener('resize', update);
      update();
    });
  }

  // 1) التصميم الحالي (يظهر فوراً، ويبقى إذا لم يتوفر الخادم)
  root.innerHTML = SECTIONS.map(s => section(s.id, s.title, s.layout, s.products.map((p, i) => card(p, s.id, i)).join(''), '#')).join('');
  arrows(root);

  // 2) ترتيب الصفحة من لوحة التحكم
  if (typeof Api === 'undefined') return;
  Api.get('home').then(r => {
    if (!Array.isArray(r.sections)) return;   // قاعدة البيانات لم تُحدَّث بعد
    const main = document.querySelector('main.home');
    const blocks = {
      hero: main.querySelector('.hero'),
      categories: main.querySelector('.acr-wrap'),
      brands: main.querySelector('.brands')?.closest('.rows-wrap')
    };
    Object.values(blocks).forEach(el => el?.remove());
    root.remove();
    const frag = document.createDocumentFragment();
    let rows = null;   // أقسام المنتجات المتتالية في حاوية واحدة (نفس المسافات)
    r.sections.forEach(s => {
      if (s.type !== 'products') {
        rows = null;
        // بطاقات الأقسام من لوحة التحكم (null = لم تُضبط بعد فيبقى التصميم الحالي)
        if (s.type === 'categories' && Array.isArray(s.cards)) {
          if (!s.cards.length || !blocks.categories) return;
          blocks.categories.querySelector('.acr').innerHTML = s.cards.map(c => `
            <div class="ac">
              <h3>${esc(c.title)}</h3>
              <div class="ag">${c.items.map(it => `
                <a href="${esc(it.link)}"><span class="atl">${it.image ? `<img src="${esc(it.image)}" alt="${esc(it.alt)}" loading="lazy">` : `<b class="atl-ph">${esc(it.name.trim().charAt(0))}</b>`}</span><small>${esc(it.name)}</small></a>`).join('')}
              </div>
              <a href="${esc(c.link)}" class="lk">عرض المزيد</a>
            </div>`).join('');
        }
        if (blocks[s.type]) {
          if (s.type === 'brands' && s.title) { const h = blocks.brands.querySelector('h2'); if (h) h.textContent = s.title; }
          frag.appendChild(blocks[s.type]);
        }
        return;
      }
      if (!rows) {
        rows = document.createElement('div');
        rows.className = 'rows-wrap';
        frag.appendChild(rows);
      }
      rows.insertAdjacentHTML('beforeend', section('h' + s.id, s.title, s.layout, s.products.map(Catalog.dbCard).join(''), s.link));
    });
    // بطاقات الأقسام تتداخل مع البنر في التصميم، فإذا لم يكن البنر قبلها مباشرة نلغي التداخل
    if (blocks.categories) blocks.categories.classList.toggle('acr-solo', blocks.categories.previousElementSibling !== blocks.hero || !frag.contains(blocks.hero));
    main.appendChild(frag);
    arrows(main);
  }).catch(() => {});
})();
