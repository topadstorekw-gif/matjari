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

  // 1) تحميل: صفوف رمادية بدون أي منتج تجريبي
  const skelRow = full => `<section class="prow${full ? ' w-full' : ''}" aria-hidden="true"><div class="prow-head"><span class="skel-box skel-title"></span></div><div class="prow-scroll"><div class="prow-track">${Catalog.skeleton(6)}</div></div></section>`;
  // window.__HOME__ = بيانات /api/home داخل الصفحة من الخادم (بدون انتظار طلب ثانٍ)، وإلا نجلبها كالسابق
  const inline = window.__HOME__ && typeof window.__HOME__ === 'object' ? window.__HOME__ : null;
  // بطلب المالك: المربعات تظهر نص ثانية حتى لو البيانات جاهزة. إلا عند الرجوع من صفحة ثانية، حتى يرجع العميل لنفس مكانه
  const back = performance.getEntriesByType?.('navigation')[0]?.type === 'back_forward';
  const hold = inline && !back && !root.hasAttribute('data-quick') ? 500 : 0;   // data-quick = أوقفها التاجر من لوحة التحكم
  // صف لكل قسم منتجات (حتى 4) بعرضه Box أو Full، وما بعدها (العلامات والفوتر) مخفي في style.css حتى يُرسم كل قسم في مكانه
  if (!root.hasAttribute('data-empty') && (!inline || hold)) {   // data-empty = لا يوجد قسم منتجات مفعّل (من الخادم)
    const list = (inline && Array.isArray(inline.sections) ? inline.sections : []).filter(s => ['products', 'deals', 'bundle', 'tabs'].includes(s.type)).slice(0, 4);
    root.innerHTML = list.length ? list.map(s => skelRow(s.width === 'full')).join('') : skelRow(root.hasAttribute('data-full')).repeat(2);
  }
  root.setAttribute('aria-busy', 'true');

  // شكل البطاقات من لوحة التحكم (classic = التصميم الأصلي)
  const STYLES = ['soft', 'circles', 'dark', 'pastel', 'feature'];
  const cardsHtml = (cards, style) => cards.map(c => `
      <div class="ac${STYLES.includes(style) ? ' st-' + style : ''}">
        <h3>${esc(c.title)}</h3>
        <div class="ag">${c.items.map((it, j) => `
          <a href="${esc(it.link)}"><span class="atl">${it.image ? `<img src="${esc(style === 'feature' && !j ? it.image : (it.thumb || it.image))}" alt="${esc(it.alt)}" loading="lazy"${Catalog.sync(style === 'feature' && !j ? it.image : (it.thumb || it.image))}>` : `<b class="atl-ph">${esc(it.name.trim().charAt(0))}</b>`}</span><small>${esc(it.name)}</small></a>`).join('')}
        </div>
        <a href="${esc(c.link)}" class="lk">عرض المزيد</a>
      </div>`).join('');
  // «بطاقات عريضة» (tiles): كل أقسام البلوك بطاقات أفقية (الاسم + الجملة + سهم + صورة كبيرة) بدون عنوان البطاقة و«عرض المزيد»
  const tilesHtml = cards => cards.flatMap(c => c.items).map(it => `
      <a class="ctl-t" href="${esc(it.link)}"><span class="ctl-img">${it.image ? `<img src="${esc(it.thumb || it.image)}" alt="${esc(it.alt)}" loading="lazy"${Catalog.sync(it.thumb || it.image)}>` : ''}</span><span class="ctl-h"><b>${esc(it.name)}</b></span>${it.sub ? `<span class="ctl-s">${esc(it.sub)}</span>` : ''}<span class="ctl-go" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M9 5l7 7-7 7"/></svg></span></a>`).join('');

  // «شريط الأقسام» (strip*): كل أقسام البلوك في صف واحد يُسحب يمين ويسار (الأسهم للماوس فقط) — .cst في style.css
  // view = grid: ثابت، شبكة 3 في السطر على الجوال (.cst-grid)
  const stripItems = (s, lay) => s.cards.flatMap(c => c.items).map((it, i) => `<a class="cst-i${lay ? lay.hide(i) : ''}" href="${esc(it.link)}"><span class="cst-im">${it.image ? `<img src="${esc(it.thumb || it.image)}" alt="${esc(it.alt)}" loading="lazy"${Catalog.sync(it.thumb || it.image)}>` : `<i>${esc(it.name.trim().charAt(0))}</i>`}</span><b><span>${esc(it.name)}</span></b></a>`).join('');
  // «مربعات صغيرة» (strip-box): صفوف بالعدد المختار. نفس HomeSectionController::boxLay حتى لا تتحرك الصفحة بعد مربعات التحميل
  const boxLay = s => {
    const n = s.cards.reduce((a, c) => a + c.items.length, 0), r = s.rows, grid = s.view === 'grid', c = r ? Math.ceil(n / r) : n;
    const t = Math.min(8, Math.max(6, c)), d = Math.min(11, Math.max(8, c));
    return {
      style: ` style="--r:${r || 1};--c:${c};--t:${t};--d:${d}"`,
      hide: i => grid && r ? [[3, 3], [4, 4], [6, 6], [t, 8], [d, 11]].map(([w, k]) => i >= r * w ? ' x' + k : '').join('') : '',
      dots: grid ? '' : [3, 6, 8, 11].map(w => c > w ? ' d' + w : '').join('')
    };
  };
  const stripHtml = s => {
    const lay = s.style === 'strip-box' ? boxLay(s) : null, st = lay ? lay.style : '', h2 = s.head ? `<h2>${esc(s.head)}</h2>` : '';
    return (lay && (h2 || s.view === 'grid') ? `<div class="cst-h">${h2}<a class="cst-all" href="/products">عرض الكل<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 5-7 7 7 7"/></svg></a></div>` : h2)
      + (s.view === 'grid' ? `<div class="cst-r"${st}>${stripItems(s, lay)}</div>` : `<div class="prow-scroll">
      <button type="button" class="prow-arrow prev" aria-label="السابق" hidden><svg viewBox="0 0 24 24"><path d="m9 6 6 6-6 6"/></svg></button>
      <div class="prow-track cst-r"${st}>${stripItems(s, lay)}</div>
      <button type="button" class="prow-arrow next" aria-label="التالي" hidden><svg viewBox="0 0 24 24"><path d="m15 6-6 6 6 6"/></svg></button></div>`)
      + (lay && lay.dots ? `<div class="cst-d${lay.dots}" aria-hidden="true"></div>` : '');
  };
  // النقاط تتبع السحب
  const boxWire = g => {
    const d = g.querySelector('.cst-d'), tr = g.querySelector('.cst-r');
    if (!d) return;
    let on = -1, raf = 0;
    const draw = () => {
      raf = 0;
      const w = tr.clientWidth, m = tr.scrollWidth - w, n = w && m > 4 ? Math.max(2, Math.ceil(tr.scrollWidth / w - .15)) : 0;
      if (d.children.length !== n) { d.innerHTML = '<i></i>'.repeat(n); on = -1; }
      const at = n ? Math.round(Math.min(1, Math.abs(tr.scrollLeft) / m) * (n - 1)) : -1;
      if (at !== on) { d.children[on]?.classList.remove('on'); d.children[at]?.classList.add('on'); on = at; }
    };
    const ask = () => { if (!raf) raf = requestAnimationFrame(draw); };
    tr.addEventListener('scroll', ask, { passive: true });
    if (window.ResizeObserver) new ResizeObserver(ask).observe(tr); else ask();
  };

  // بوكس العروض: خلفية ملوّنة من لوحة التحكم + بطاقات بيضاء (الخصم «عرض لمدة محدودة» والسعر القديم مشطوب)
  const dealsFg = hex => {
    const n = parseInt(String(hex).slice(1), 16), c = [n >> 16, (n >> 8) & 255, n & 255].map(v => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; });
    return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2] > 0.4 ? '#0f1111' : '#fff';   // نص فاتح على الخلفية الغامقة والعكس
  };
  const dealCard = src => {
    const p = Catalog.tinted(src), url = Catalog.urlOf(src);
    const off = p.old ? Math.round((1 - p.price / p.old) * 100) : 0;
    return `<a class="dl-card" href="${url}">
        <span class="dl-img"><img src="${esc(p.thumb || p.image || Catalog.IMG.placeholder)}" alt="${esc(p.alt || p.name)}" loading="lazy"${Catalog.sync(p.thumb || p.image)}>${Catalog.marks(p.id)}</span>
        ${p.colors ? Catalog.swatches(p) : ''}
        <span class="dl-name">${esc(p.name)}</span>
        ${off > 0 ? `<span class="dl-tags"><b class="dl-off">خصم ${off}%</b><em>عرض لمدة محدودة</em></span>` : ''}
        <span class="dl-prices">${Catalog.priceHtml(p.price)}${p.old ? `<s>${Catalog.fmt(p.old)} د.ك</s>` : ''}</span>
      </a>`;
  };
  const dealsHtml = s => {
    const bg = /^#[0-9a-f]{6}$/i.test(s.bg || '') ? s.bg : '#ec6b2c';
    return `<section class="deals" style="--dl-bg:${bg};--dl-fg:${dealsFg(bg)}" aria-labelledby="t-d${s.id}">
      <div class="dl-head"><h2 id="t-d${s.id}">${esc(s.title)}</h2>${s.link ? `<a href="${esc(s.link)}" class="dl-all">اكتشف كل العروض</a>` : ''}</div>
      <div class="dl-track">${s.products.map(dealCard).join('')}</div>
    </section>`;
  };
  // لون على بطاقة العرض: البطاقة كلها رابط، فالضغط يبدّل صورتها وسعرها بدون ما يفتحها
  const dealColors = (w, products) => w.addEventListener('click', async e => {
    const b = e.target.closest('.pcs button');
    if (!b) return;
    e.preventDefault();
    const card = b.closest('.dl-card'), src = products[[...card.parentNode.children].indexOf(card)];
    if (!src || b.getAttribute('aria-pressed') === 'true') return;
    Catalog.press(b);
    const t = document.createElement('template');
    t.innerHTML = dealCard({ ...src, color: b.dataset.c, picked: true });
    const now = t.content.firstElementChild;
    if (!await Catalog.ready(now.querySelector('.dl-img img').src, b)) return;
    now.querySelector('.dl-img').classList.add('pcs-in');
    now.querySelector('.pcs').replaceWith(b.parentNode);
    card.href = now.href;
    card.replaceChildren(...now.childNodes);
  });

  // «كمّل جهازك» (bundle): جهاز + كمالياته. السلة تأخذ السعر العادي دائماً، والسعر الخاص يحسبه الخادم كخصم في السلة (Bundles.php)
  const kwd = n => Catalog.fmt(n) + ' د.ك';
  // الاسم العربي بدون تكرار الاسم الإنجليزي الطويل في آخره (نفس التطبيق و ProductWeek::shortName)
  const shortName = name => {
    const n = String(name ?? '').trim(), m = n.match(/\s+[A-Za-z][A-Za-z0-9 .\-–&,]{19,}$/);
    return m && m.index >= 10 ? n.slice(0, m.index) : n;
  };
  const PLUS = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>';
  const CHECK = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>';
  const CART_ADD = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 4h2.2l2.5 11a2 2 0 0 0 2 1.6h7.6a2 2 0 0 0 2-1.5l1-3.6M13 3v7M9.5 6.5h7"/><circle cx="10" cy="20.3" r="1.2"/><circle cx="17" cy="20.3" r="1.2"/></svg>';
  // main: الزر يضيف الجهاز معها (السعر الخاص مشروط بالجهاز وليس في السلة بعد)
  const bundleLabel = (s, main) => {
    const t = s.items.reduce((a, p) => a + (p.special ?? p.price), main ? s.main.price : 0);
    const w = main ? 'أضف الجهاز مع الكماليات' : { 1: 'أضف للسلة', 2: 'أضف الاثنين', 3: 'أضف الثلاثة' }[s.items.length] || 'أضف الكل';
    return { total: t, html: `${CART_ADD}<span>${w}</span><i aria-hidden="true">·</i><bdi>${kwd(t)}</bdi>` };
  };
  const bundleRow = p => {
    const url = '/p/' + encodeURIComponent(p.slug), sp = p.special !== null && p.special !== undefined;
    const pre = p.stock === 0 && p.preorder;
    return `<li class="bnd-row">
        <a class="bnd-pic" href="${url}" tabindex="-1" aria-hidden="true"><img src="${esc(p.thumb || p.images_thumb?.[0] || p.image || Catalog.IMG.placeholder)}" alt="" loading="lazy"${Catalog.sync(p.thumb || p.images_thumb?.[0] || p.image)}>${Catalog.marks(p.id)}</a>
        <div class="bnd-tx">
          <a class="bnd-name" href="${url}">${esc(shortName(p.name))}</a>
          <div class="bnd-pr"><b${sp ? ' class="bnd-sp"' : ''}>${kwd(sp ? p.special : p.price)}</b>${sp ? `<s class="bnd-was">${kwd(p.price)}</s>` : p.old > p.price ? `<s class="bnd-old pc-old">${kwd(p.old)}</s>` : ''}${pre ? '<span class="bnd-pre">حجز مسبق</span>' : ''}</div>
        </div>
        <button type="button" class="bnd-add" data-id="${p.id}" aria-label="${pre ? 'احجز' : 'أضف للسلة'}: ${esc(shortName(p.name))}">${PLUS}</button>
      </li>`;
  };
  function bundle(s) {
    const m = s.main, url = '/p/' + encodeURIComponent(m.slug), n = s.items.length;
    [m, ...s.items].forEach(p => Catalog.dbCard(p));   // تسجيل المنتجات في Catalog.byId (نفس بيانات السلة لباقي البطاقات)
    const inCart = () => typeof Cart !== 'undefined' && Cart.items().some(i => String(i.id).split('-')[1] === String(m.id));
    const needMain = () => !!s.require_main && !inCart();
    let label = bundleLabel(s, needMain());
    const w = document.createElement('div');
    w.className = 'rows-wrap bnd-wrap';
    w.innerHTML = `<section class="bnd ${n > 6 ? 'bnd-lg' : n > 3 ? 'bnd-md' : 'bnd-sm'}${n === 1 ? ' bnd-1' : ''}${s.require_main ? ' bnd-req' : ''}" aria-labelledby="t-b${s.id}">
      <div class="bnd-head">
        <a class="bnd-main" href="${url}" aria-label="${esc(m.name)}"><img src="${esc(m.image || m.thumb || Catalog.IMG.placeholder)}" alt="${esc(m.alt || m.name)}" loading="lazy">${Catalog.marks(m.id)}</a>
        <div class="bnd-ht"><h2 id="t-b${s.id}"><a href="${url}">${esc(s.title)}</a></h2>${s.subtitle ? `<p>${esc(s.subtitle)}</p>` : ''}</div>
      </div>
      <ul class="bnd-list">${s.items.map(bundleRow).join('')}</ul>
      <div class="bnd-foot">${s.require_main && s.items.some(p => p.special !== null && p.special !== undefined) ? '<p class="bnd-hint">السعر الخاص للكماليات عند شراء الجهاز معها</p>' : ''}
        <button type="button" class="bnd-all">${label.html}</button></div>
    </section>`;
    const off = () => document.body.classList.contains('purchase-off');
    const put = p => {
      const c = Catalog.byId['db-' + p.id];
      Cart.add({ id: c.id, name: c.name, img: c.img, price: c.price, old: c.old, ...(c.preorder ? { preorder: true } : {}) });   // السعر العادي وليس الخاص
      return c;
    };
    const done = item => {
      window.CartPop?.show(item);
      const icon = document.querySelector('.cart');
      icon?.classList.remove('bump'); void icon?.offsetWidth; icon?.classList.add('bump');
    };
    const flash = (btn, html, back) => {
      btn.classList.add('done'); btn.innerHTML = html;
      clearTimeout(btn._t);
      btn._t = setTimeout(() => { btn.classList.remove('done'); btn.innerHTML = typeof back === 'function' ? back() : back; }, 1400);
    };
    w.addEventListener('click', e => {
      const one = e.target.closest('.bnd-add'), all = e.target.closest('.bnd-all');
      if ((!one && !all) || off() || typeof Cart === 'undefined') return;
      if (one) {
        const p = s.items.find(i => String(i.id) === one.dataset.id);
        if (p.options) { location.href = '/p/' + encodeURIComponent(p.slug); return; }   // له خيارات: الاختيار من صفحة المنتج
        const c = put(p);
        flash(one, CHECK, PLUS);
        // السعر الخاص يظهر في التنبيه إذا لا يحتاج الجهاز، أو الجهاز في السلة
        done({ name: c.name, img: c.img, price: needMain() ? p.price : (p.special ?? p.price) });
        return;
      }
      if (all.classList.contains('done')) return;   // ضغطتان متتاليتان لا تضيفان مرتين
      const total = label.total, list = needMain() ? [m, ...s.items] : s.items, opt = list.find(p => p.options);
      if (opt) {
        const has = p => Cart.items().some(i => String(i.id).split('-')[1] === String(p.id));
        list.filter(p => !p.options && !has(p)).forEach(put);
        location.href = '/p/' + encodeURIComponent((list.find(p => p.options && !has(p)) || opt).slug);
        return;
      }   // الباقي في السلة، وهذا يُختار خياره من صفحته
      const first = list.map(put)[0], k = list.length;
      flash(all, `${CHECK}<span>أُضيفت للسلة</span>`, () => label.html);
      done({ name: k === 1 ? first.name : `${s.title}: ${k === 2 ? 'منتجان' : k + (k <= 10 ? ' منتجات' : ' منتجاً')}`, img: first.img, price: total });
    });
    // الجهاز دخل السلة أو خرج منها: الزر يضيف الكماليات فقط (بدون جهاز ثانٍ) ومجموعها
    if (s.require_main) document.addEventListener('cart:change', () => {
      const all = w.querySelector('.bnd-all');
      label = bundleLabel(s, needMain());
      if (!all.classList.contains('done')) all.innerHTML = label.html;
    });
    return w;
  }

  // بطاقات المنتجات حسب طريقة العرض: تقليب الصور داخل البطاقة ليس للطرق الجديدة (عدا «منتج مميز + شبكة»)
  // البطاقات الكبيرة تأخذ الصورة الأصلية، والباقي النسخة الصغيرة thumb (أسرع على الجوال)؛ صورة السلة تبقى الصغيرة (cartImg)
  const viewCards = (products, view) => {
    const noGal = Catalog.VIEWS.includes(view) && view !== 'featured';
    const big = i => view === 'spot' || (view === 'featured' && i === 0) || (view === 'bento' && i % 6 === 0);
    return (view === 'featured' ? products.slice(0, 7) : products).map((p, i) => Catalog.dbCard({ ...p, ...(noGal ? { images: null } : {}), ...(big(i) ? { thumb: null, images_thumb: null, cartImg: p.thumb || p.images_thumb?.[0] } : {}) })).join('');
  };

  // «أقسام بتبويبات» (tabs): أزرار أقسام فوق المنتجات؛ منتجات التبويب تُرسم عند فتحه أول مرة
  // s.view = طريقة العرض (نفس تصاميم أقسام المنتجات): carousel | grid | featured | list | spot، و s.style = شكل البطاقات (ps-*) مع carousel و grid فقط
  // s.bar = شكل شريط أسماء الأقسام: pills (الأصلي) | photos صورة القسم في دائرة | line خط برتقالي وعدد المنتجات | folder شريط كحلي وتبويب متصل
  const TAB_BARS = ['photos', 'line', 'folder'];
  function tabs(s) {
    const list = s.tabs.filter(t => Array.isArray(t.products) && t.products.length);
    if (!list.length) return null;
    const w = document.createElement('div'), id = i => `ctb${s.id}-${i}`, view = s.view || 'grid', ps = Catalog.psClass(view, s.style), style = TAB_BARS.includes(s.bar) ? s.bar : '';
    const pic = t => `<span class="ctb-im" aria-hidden="true">${t.image ? `<img src="${esc(t.image)}" alt="" width="68" height="68" loading="lazy"${Catalog.sync(t.image)}>` : `<b>${esc([...String(t.name).trim()][0] || '')}</b>`}</span>`;
    const label = t => !style ? esc(t.name) : style === 'line' ? `${esc(t.name)}<span class="ctb-n" aria-hidden="true">${t.products.length}</span>` : `${pic(t)}<span class="ctb-nm">${esc(t.name)}</span>`;
    w.className = 'rows-wrap ctb-wrap';
    w.innerHTML = `<section class="prow ctb${ps}${style ? ` ctb-${style}` : ''}" ${s.title ? `aria-labelledby="t-t${s.id}"` : 'aria-label="منتجات حسب القسم"'}>
      ${s.title ? `<div class="prow-head"><h2 id="t-t${s.id}">${esc(s.title)}</h2></div>` : ''}
      <div class="ctb-tabs" role="tablist" aria-label="${esc(s.title || 'الأقسام')}">${list.map((t, i) => `<button type="button" role="tab" class="ctb-tab" id="${id(i)}" aria-controls="${id(i)}p" aria-selected="${i === 0}" tabindex="${i ? -1 : 0}"${style === 'folder' ? ` title="${esc(t.name)}"` : ''}>${label(t)}</button>`).join('')}</div>
      ${list.map((t, i) => `<div class="ctb-panel" role="tabpanel" id="${id(i)}p" aria-labelledby="${id(i)}"${i ? ' hidden' : ''}></div>`).join('')}
    </section>`;
    const bar = w.querySelector('.ctb-tabs'), btns = [...bar.children], panels = [...w.querySelectorAll('.ctb-panel')];
    const fill = i => {
      const t = list[i];
      if (!panels[i].firstChild) panels[i].innerHTML = `<div${Catalog.VIEWS.includes(view) ? ` class="pv pv-${view}"` : ''}>${Catalog.rowBody(view, viewCards(t.products, view))}</div>${t.link ? `<a class="ctb-all" href="${esc(t.link)}">عرض كل ${esc(t.name)}</a>` : ''}`;
    };
    const open = (i, focus) => {
      fill(i);
      btns.forEach((b, k) => { b.setAttribute('aria-selected', String(k === i)); b.tabIndex = k === i ? 0 : -1; });
      panels.forEach((p, k) => { p.hidden = k !== i; });
      // الأسهم والنقاط تُحسب بعد ظهور التبويب (المخفي عرضه صفر)
      Catalog.arrows(panels[i]);
      panels[i].querySelectorAll('.prow-track, .pv-g').forEach(t => t.dispatchEvent(new Event('scroll')));
      if (focus) btns[i].focus({ preventScroll: true });
      // الزر المختار يبقى ظاهراً في وسط الشريط (تمرير أفقي فقط)
      const a = btns[i].getBoundingClientRect(), b = bar.getBoundingClientRect();
      bar.scrollBy({ left: a.left + a.width / 2 - b.left - b.width / 2, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    };
    bar.addEventListener('click', e => { const b = e.target.closest('.ctb-tab'); if (b) open(btns.indexOf(b)); });
    bar.addEventListener('keydown', e => {
      const i = btns.indexOf(e.target), n = btns.length;
      const to = { ArrowLeft: (i + 1) % n, ArrowRight: (i - 1 + n) % n, Home: 0, End: n - 1 }[e.key];   // بالعربي: اليسار = التالي
      if (i < 0 || to === undefined) return;
      e.preventDefault();
      open(to, true);
    });
    fill(0);
    return w;
  }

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
    if (h.image) el.style.setProperty('--hero-img', `url("${String(h.image).replace(/["\\]/g, '').replace(/^(?!\/|https?:)/, '/')}")`);
    const btn = h.button_text ? (h.button_link
      ? `<a class="hero-btn" href="${esc(h.button_link)}">${esc(h.button_text)}</a>`
      : `<button type="button" class="hero-btn" data-open-drawer>${esc(h.button_text)}</button>`) : '';
    el.querySelector('.hero-in').innerHTML = `<h1 id="heroTitle">${esc(h.title).replace(/\n/g, '<br>')}</h1>${h.text ? `<p>${esc(h.text)}</p>` : ''}${btn}`;
    el.querySelector('[data-open-drawer]')?.addEventListener('click', () => document.body.classList.add('drawer-open'));
  }

  // 2) ترتيب الصفحة وأقسامها من لوحة التحكم
  (hold ? new Promise(ok => setTimeout(ok, hold, inline)) : inline ? Promise.resolve(inline) : Api.get('home')).then(r => {
    hero(r.hero);
    if (!Array.isArray(r.sections)) { fail(); return; }
    Object.values(blocks).forEach(el => el?.remove());
    root.remove();
    const frag = document.createDocumentFragment();
    let rows = null;   // أقسام المنتجات المتتالية في حاوية واحدة (نفس المسافات)
    let cats = null;   // بلوكات «بطاقات الأقسام» المتتالية تُدمج في صف واحد (بطاقتان + بطاقة = 3 بجانب بعض)
    // «منتج الأسبوع» (رسمه الخادم) في مكانه من لوحة التحكم: at = كم قسماً قبله؛ 0 يبقى أول الصفحة تحت السلايدر
    const week = document.getElementById('productWeek'), weekAt = r.product_week?.at || 0;
    const putWeek = () => { rows = cats = null; week.classList.toggle('pw-mid', !!(frag.childElementCount)); frag.appendChild(week); };
    // عرض القسم من لوحة التحكم: full = من طرف الشاشة لطرفها في الجوال والتابلت (.w-full في style.css)
    const wide = (el, s) => el?.classList.toggle('w-full', s.width === 'full');
    r.sections.forEach((s, i) => {
      if (week && weekAt && i === weekAt) putWeek();
      if (s.type !== 'categories') cats = null;
      if (s.type === 'deals') {
        rows = null;
        if (!Array.isArray(s.products) || !s.products.length) return;
        const w = document.createElement('div');
        w.className = 'rows-wrap deals-wrap';
        w.innerHTML = dealsHtml(s);
        dealColors(w, s.products);
        wide(w.firstElementChild, s);
        frag.appendChild(w);
        return;
      }
      if (s.type === 'bundle' || s.type === 'tabs') {
        rows = null;
        const el = s.type === 'tabs' ? (Array.isArray(s.tabs) ? tabs(s) : null) : (s.main && Array.isArray(s.items) && s.items.length ? bundle(s) : null);
        if (el) { wide(el.firstElementChild, s); frag.appendChild(el); }
        return;
      }
      if (s.type !== 'products') {
        rows = null;
        if (s.type === 'categories') {
          if (!blocks.categories || !Array.isArray(s.cards) || !s.cards.length) return;
          const strip = /^strip(-photo|-color|-box)?$/.test(s.style);
          if (s.style === 'tiles' || strip) {   // بلوك مستقل لا يُدمج مع غيره
            cats = null;
            const el = blocks.categories.cloneNode(true), g = el.querySelector('.acr');
            g.removeAttribute('aria-hidden');
            g.setAttribute('aria-label', (strip && s.head) || 'تسوّق حسب القسم');
            g.className = strip ? 'acr cst cst-' + s.style + (s.view === 'grid' ? ' cst-grid' : '') + (s.box === 'wide' ? ' cst-bx-round cst-bx-wide' : /^(plain|round|tint|bar)$/.test(s.box) ? ' cst-bx-' + s.box : '') : 'acr ctl-on';
            g.innerHTML = strip ? stripHtml(s) : tilesHtml(s.cards);
            if (s.style === 'strip-box') boxWire(g);
            el.dataset.block = 'categories';
            wide(el, s);
            frag.appendChild(el);
            return;
          }
          if (!cats || cats.parentElement.closest('.acr-wrap').classList.contains('w-full') !== (s.width === 'full')) {   // Box و Full لا يُدمجان في صف واحد
            const el = blocks.categories.cloneNode(true);
            const g = el.querySelector('.acr');   // القالب قد يكون مربعات تحميل شريط الأقسام
            g.className = 'acr';
            g.removeAttribute('aria-hidden');
            g.setAttribute('aria-label', 'تسوّق حسب القسم');
            g.innerHTML = '';
            el.dataset.block = 'categories';
            wide(el, s);
            frag.appendChild(el);
            cats = el.querySelector('.acr');
          }
          cats.insertAdjacentHTML('beforeend', cardsHtml(s.cards, s.style));
          cats.dataset.n = String(Math.min(cats.children.length, 4));   // عدد الأعمدة حسب عدد البطاقات (CSS)
          return;
        }
        if (blocks[s.type]) {
          if (s.type === 'brands' && s.title) { const h = blocks.brands.querySelector('h2'); if (h) h.textContent = s.title; }
          if (s.type === 'brands') wide(blocks.brands.querySelector('.brands'), s);
          frag.appendChild(blocks[s.type]);
        }
        return;
      }
      if (!rows) {
        rows = document.createElement('div');
        rows.className = 'rows-wrap';
        frag.appendChild(rows);
      }
      // view = طريقة العرض الحقيقية (layout يبقى carousel/grid لتطبيق الجوال)
      const view = s.view || s.layout;
      rows.insertAdjacentHTML('beforeend', Catalog.row('h' + s.id, s.title, view, viewCards(s.products, view), s.link, s.style));
      wide(rows.lastElementChild, s);
    });
    if (week && weekAt && weekAt >= r.sections.length) putWeek();
    // بطاقات الأقسام تتداخل مع البنر في التصميم: فقط البلوك الذي يأتي مباشرة بعد البنر
    frag.querySelectorAll('[data-block="categories"]').forEach(el => {
      el.classList.toggle('acr-solo', !(blocks.hero && el.previousElementSibling === blocks.hero));
    });
    main.appendChild(frag);
    Catalog.arrows(main);
    // بعد فتح الصفحة: صور الشاشتين التاليتين تُحمّل قبل ما يوصلها العميل (سفاري ينتظر حتى تقترب جداً)
    const ahead = () => {
      const io = new IntersectionObserver(es => es.forEach(e => {
        if (!e.isIntersecting) return;
        io.unobserve(e.target);
        e.target.loading = 'eager';
      }), { rootMargin: '200% 0px' });
      main.querySelectorAll('img[loading="lazy"]').forEach(img => io.observe(img));
    };
    if (window.IntersectionObserver) { if (document.readyState === 'complete') ahead(); else addEventListener('load', ahead, { once: true }); }
  }).catch(fail);
})();
