// الصفحة الرئيسية: كل الأقسام والمنتجات من «واجهة المتجر» في لوحة التحكم (قاعدة البيانات فقط)
// حتى تصل البيانات تظهر بطاقات تحميل رمادية بدل منتجات تجريبية
(function () {
  const root = document.getElementById('productRows');
  if (!root) return;
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const main = document.querySelector('main.home');
  const blocks = {
    hero: main.querySelector('.hero'),
    categories: main.querySelector('.acr-wrap'),
    brands: main.querySelector('.brands')?.closest('.rows-wrap')
  };

  // 1) تحميل: صفّان رماديان بدون أي منتج تجريبي
  const skelRow = () => `<section class="prow" aria-hidden="true"><div class="prow-head"><span class="skel-box skel-title"></span></div><div class="prow-scroll"><div class="prow-track">${Catalog.skeleton(6)}</div></div></section>`;
  root.innerHTML = skelRow() + skelRow();
  root.setAttribute('aria-busy', 'true');

  const cardsHtml = cards => cards.map(c => `
      <div class="ac">
        <h3>${esc(c.title)}</h3>
        <div class="ag">${c.items.map(it => `
          <a href="${esc(it.link)}"><span class="atl">${it.image ? `<img src="${esc(it.image)}" alt="${esc(it.alt)}" loading="lazy">` : `<b class="atl-ph">${esc(it.name.trim().charAt(0))}</b>`}</span><small>${esc(it.name)}</small></a>`).join('')}
        </div>
        <a href="${esc(c.link)}" class="lk">عرض المزيد</a>
      </div>`).join('');

  function fail() {
    // بدون خادم: لا نعرض منتجات أو أقسام وهمية
    root.remove();
    blocks.categories?.remove();
    if (blocks.hero && blocks.hero.classList.contains('hero-loading')) { blocks.hero.remove(); blocks.hero = null; }
  }
  if (typeof Api === 'undefined') { fail(); return; }

  // البنر الرئيسي من لوحة التحكم (واجهة المتجر ← البنر الرئيسي)
  function hero(h) {
    const el = blocks.hero;
    if (!el) return;
    if (!h || h.enabled === false || !(h.title || h.text)) { el.remove(); blocks.hero = null; return; }
    el.classList.remove('hero-loading');
    el.classList.toggle('has-img', !!h.image);
    if (h.image) el.style.setProperty('--hero-img', `url("${String(h.image).replace(/["\\]/g, '')}")`);
    const btn = h.button_text ? (h.button_link
      ? `<a class="hero-btn" href="${esc(h.button_link)}">${esc(h.button_text)}</a>`
      : `<button type="button" class="hero-btn" data-open-drawer>${esc(h.button_text)}</button>`) : '';
    el.querySelector('.hero-in').innerHTML = `<h1 id="heroTitle">${esc(h.title).replace(/\n/g, '<br>')}</h1>${h.text ? `<p>${esc(h.text)}</p>` : ''}${btn}`;
    el.querySelector('[data-open-drawer]')?.addEventListener('click', () => document.body.classList.add('drawer-open'));
  }

  // 2) ترتيب الصفحة وأقسامها من لوحة التحكم
  Api.get('home').then(r => {
    hero(r.hero);
    if (!Array.isArray(r.sections)) { fail(); return; }
    Object.values(blocks).forEach(el => el?.remove());
    root.remove();
    const frag = document.createDocumentFragment();
    let rows = null;   // أقسام المنتجات المتتالية في حاوية واحدة (نفس المسافات)
    let cats = null;   // بلوكات «بطاقات الأقسام» المتتالية تُدمج في صف واحد (بطاقتان + بطاقة = 3 بجانب بعض)
    r.sections.forEach(s => {
      if (s.type !== 'categories') cats = null;
      if (s.type !== 'products') {
        rows = null;
        if (s.type === 'categories') {
          if (!blocks.categories || !Array.isArray(s.cards) || !s.cards.length) return;
          if (!cats) {
            const el = blocks.categories.cloneNode(true);
            el.querySelector('.acr').innerHTML = '';
            el.dataset.block = 'categories';
            frag.appendChild(el);
            cats = el.querySelector('.acr');
          }
          cats.insertAdjacentHTML('beforeend', cardsHtml(s.cards));
          cats.dataset.n = String(Math.min(cats.children.length, 4));   // عدد الأعمدة حسب عدد البطاقات (CSS)
          return;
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
      rows.insertAdjacentHTML('beforeend', Catalog.row('h' + s.id, s.title, s.layout, s.products.map(Catalog.dbCard).join(''), s.link));
    });
    // بطاقات الأقسام تتداخل مع البنر في التصميم: فقط البلوك الذي يأتي مباشرة بعد البنر
    frag.querySelectorAll('[data-block="categories"]').forEach(el => {
      el.classList.toggle('acr-solo', !(blocks.hero && el.previousElementSibling === blocks.hero));
    });
    main.appendChild(frag);
    Catalog.arrows(main);
  }).catch(fail);
})();
