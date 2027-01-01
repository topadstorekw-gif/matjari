// بطاقة المنتج المشتركة بين صفحات المتجر — كل المنتجات من قاعدة البيانات فقط (لا توجد منتجات تجريبية)
const Catalog = (function () {
  // صورة بديلة لمنتج بدون صورة
  const NO_IMG = 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect width="100" height="100" fill="#f3f4f4"/><path d="M30 66l14-18 10 12 8-9 12 15z" fill="#d5d9d9"/><circle cx="62" cy="38" r="6" fill="#d5d9d9"/></svg>');
  const IMG = { placeholder: NO_IMG };

  const fmt = n => Number(n).toFixed(3);
  // السعر بأسلوب أمازون: الرقم الكبير والفلوس أصغر
  const priceHtml = n => {
    const [whole, fils] = fmt(n).split('.');
    return `<span class="pc-price"><span class="pc-cur">د.ك</span><span class="pc-whole">${whole}</span><span class="pc-fils">.${fils}</span></span>`;
  };
  const escH = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

  // سفاري يرسم الصورة متأخرة عن البطاقة عند النزول (وحتى لو كانت محمّلة من قبل): sync = تُرسم معها. للنسخ المصغّرة فقط لأنها خفيفة
  const sync = u => String(u || '').includes('-thumb.') ? ' decoding="sync"' : '';

  // علامتا «جديد» (آخر 15 منتجاً) و«الأكثر مبيعاً» (أكثر 10 بيعاً) على صورة المنتج: data-nw و data-bs على <html> من الخادم، ونفس الشكل في التطبيق NewBadge
  const idSet = k => new Set((document.documentElement.dataset[k] || '').split(',').filter(Boolean));
  const newest = idSet('nw'), best = idSet('bs');
  const NEW_B = '<span class="nw-b"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m19 9 1.25-2.75L23 5l-2.75-1.25L19 1l-1.25 2.75L15 5l2.75 1.25L19 9zm-7.500.500L9 4 6.500 9.500 1 12l5.500 2.500L9 20l2.500-5.500L17 12l-5.500-2.500zM19 15l-1.250 2.750L15 19l2.750 1.250L19 23l1.250-2.750L23 19l-2.750-1.250L19 15z"/></svg><i>جديد</i></span>';
  const BEST_B = '<span class="nw-b nw-h"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M13.500 1c.600 4-1.300 5.700-3 7.500C8.800 10.300 9 11.500 9.300 13 7.800 12.300 7.200 11 7.300 9.300 5.300 11 4 13 4 15.500 4 20 7.600 23 12 23s8-3 8-7.500C20 9 16 6 13.500 1z"/></svg><i>الأكثر مبيعاً</i></span>';
  const markN = id => newest.has(String(id)) + best.has(String(id));
  const marks = id => markN(id) ? `<span class="nw-s">${newest.has(String(id)) ? NEW_B : ''}${best.has(String(id)) ? BEST_B : ''}</span>` : '';

  // المنتجات المعروضة في الصفحة (لزر «أضف إلى السلة»)
  const byId = {};

  // دوائر ألوان المنتج تحت صورته (p.colors من ProductOptions::withColors، ونفس الشكل في التطبيق CardColors): حتى 5، والأكثر 4 و«+عدد»
  const edge = c => {   // إطار الدائرة من درجة لونها: أغمق على الكرت الفاتح [0] وأفتح على الداكن [1]
    const n = [1, 3, 5].map(i => parseInt(c.slice(i, i + 2), 16));
    return [n.map(a => Math.round(a * .45)), n.map(a => Math.round(a * .7 + 76))].map(a => `rgb(${a.join(' ')})`);
  };
  const more = (url, k, n) => url ? `<a href="${url}" class="pcs-m${k}" aria-label="كل الألوان">+${n}</a>` : `<span class="pcs-m${k}">+${n}</span>`;
  const swatches = (p, url) => {   // url للعدد الزائد، وبدونه (بطاقة كلها رابط) يصير نصاً
    const all = p.colors, n = all.length > 5 ? 4 : all.length, show = all.slice(0, n), on = all.find(c => c.id === p.color);
    if (on && !show.includes(on)) show[n - 1] = on;
    return `<div class="pcs" role="group" aria-label="الألوان">${show.map(c => { const e = edge(c.hex); return `<button type="button" data-c="${escH(c.id)}" aria-pressed="${c === on}" aria-label="${escH(c.name)}" title="${escH(c.name)}" style="--c:${escH(c.hex)};--e:${e[0]};--d:${e[1]}"></button>`; }).join('')}${all.length > n ? more(url, '', all.length - n) : ''}${all.length > 4 ? more(url, ' pcs-n', all.length - 3) : ''}</div>`;   // pcs-n: في الكرت الضيق 3 ألوان والباقي عدد
  };
  // المنتج بلونه المختار: صوره وسعره. images: null (طرق عرض بدون تقليب) والصورة الكبيرة (cartImg) تبقى كما طلبها home.js
  const tinted = p => {
    const c = p.colors?.find(c => c.id === p.color);
    return !c ? p : { ...p, price: c.price, old: c.old, stock: c.stock, ...(!c.image ? {} : { image: c.image, ...(p.cartImg ? { cartImg: c.thumb || c.image } : { thumb: c.thumb, images_thumb: c.images_thumb }), images: p.images === null ? null : c.images }) };
  };

  // رابط المنتج، وبعد اختيار لون على البطاقة يفتح على نفس اللون
  const urlOf = p => '/p/' + encodeURIComponent(p.slug) + (p.picked ? '?v=' + p.colors.find(c => c.id === p.color).v : '');
  const press = b => b.parentNode.querySelectorAll('button').forEach(x => x.setAttribute('aria-pressed', x === b));
  // تنتظر صورة اللون حتى تجهز، و false إذا ضغط لوناً ثانياً قبلها
  const ready = async (url, b) => {
    const im = new Image(); im.src = url;
    await Promise.race([im.decode().catch(() => {}), new Promise(r => setTimeout(r, 2500))]);
    return b.getAttribute('aria-pressed') === 'true';
  };

  // بطاقة منتج من قاعدة البيانات
  function dbCard(src) {
    const p = tinted(src), id = 'db-' + p.id;
    // صورة السلة/السلة الجانبية/الدفع تُعرض صغيرة ← النسخة الصغيرة thumb إن وجدت
    byId[id] = { id, canonical: id, name: p.name, img: p.cartImg || p.thumb || p.images_thumb?.[0] || p.image || NO_IMG, price: p.price, old: p.old, stock: p.stock, preorder: p.stock === 0 && !!p.preorder };
    const url = urlOf(src);
    if (p.options) Object.assign(byId[id], { choose: url, src });   // له خيارات (لون…): الاختيار من صفحة المنتج
    const off = p.old ? Math.round((1 - p.price / p.old) * 100) : 0;
    // تقليب صور المنتج داخل البطاقة (نفس مفتاح التطبيق في لوحة التحكم ← التطبيق: تحكم وإحصاءات ← data-cg على <html> من الخادم)
    const gal = document.documentElement.hasAttribute('data-cg') && Array.isArray(p.images) && p.images.length > 1 ? p.images : null;
    const alt = escH(p.alt || p.name);
    const media = gal
      ? `<a href="${url}" class="pc-img pc-gal at-start">
        <span class="pcg-track">${gal.map((u, i) => `<span class="pcg-s"><img ${i ? 'data-src' : 'src'}="${escH(p.images_thumb?.[i] || u)}" alt="${alt}" loading="lazy"${sync(p.images_thumb?.[i] || u)} draggable="false"></span>`).join('')}</span>
        <span class="pcg-dots" aria-hidden="true">${gal.map((u, i) => `<i${i ? '' : ' class="on"'}></i>`).join('')}</span>
        <span class="pcg-nav prev" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m9 6 6 6-6 6"/></svg></span>
        <span class="pcg-nav next" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m15 6-6 6 6 6"/></svg></span>
        ${marks(p.id)}
      </a>`
      : `<a href="${url}" class="pc-img">
        <img src="${escH(p.thumb || p.image || NO_IMG)}" alt="${alt}" loading="lazy"${sync(p.thumb || p.image)}>${marks(p.id)}
      </a>`;
    return `<article class="pc${['', ' nw-c', ' nw-c nw-c2'][markN(p.id)]}" data-id="${id}">
      ${media}
      <div class="pc-body">${p.colors ? swatches(p, url) : ''}
        <a href="${url}" class="pc-name">${escH(p.name)}</a>
        <div class="pc-prices">
          ${off ? `<span class="pc-off">-${off}%</span>` : ''}
          ${priceHtml(p.price)}
        </div>
        ${p.old ? `<div class="pc-old">السعر السابق: <s>${fmt(p.old)} د.ك</s></div>` : ''}
        ${p.stock === 0 && p.preorder ? '<span class="pc-stock low">حجز مسبق</span>' : p.stock === 0 ? '<span class="pc-stock out">نفد من المخزون</span>' : !p.options && p.stock <= (window.LOW_MAX || 5) ? `<span class="pc-stock low">${p.stock === 1 ? 'آخر قطعة' : `آخر ${p.stock} قطع`}</span>` : ''}
        ${p.stock === 0 && p.preorder ? '<button type="button" class="pc-add" data-pre="1">احجز الآن</button>' : p.stock === 0 ? '<button type="button" class="pc-add" disabled>غير متوفر</button>' : p.options ? '<button type="button" class="pc-add">عرض الخيارات</button>' : '<button type="button" class="pc-add">أضف إلى السلة</button>'}
      </div>
    </article>`;
  }

  // الضغط على لون: صورة البطاقة وسعرها ورابطها لهذا اللون، بعد ما تجهز صورته (بدون وميض)
  document.addEventListener('click', async e => {
    const b = e.target.closest?.('.pcs button');
    if (!b) return;
    const card = b.closest('.pc'), src = byId[card?.dataset.id]?.src;
    if (!src || b.getAttribute('aria-pressed') === 'true') return;
    press(b);
    const t = document.createElement('template');
    t.innerHTML = dbCard({ ...src, color: b.dataset.c, picked: true });
    const now = t.content.querySelector('.pc-img');
    if (!await ready(now.querySelector('img').src, b)) return;
    now.classList.add('pcs-in');
    card.querySelector('.pc-img').replaceWith(now);
    const row = b.parentNode, rest = [...t.content.querySelector('.pc-body').children].slice(1);
    while (row.nextSibling) row.nextSibling.remove();
    row.after(...rest);
    row.querySelectorAll('a').forEach(a => { a.href = now.href; });
  });

  // بطاقات تحميل (رمادية) تظهر حتى تصل المنتجات من قاعدة البيانات
  const skeleton = n => Array.from({ length: n }, () => `<article class="pc pc-skel" aria-hidden="true"><span class="pc-img"></span><div class="pc-body"><i></i><i></i><i class="s"></i></div></article>`).join('');

  // صف منتجات: متحرك (تمرير) أو شبكة
  const ARROW = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg>';
  // style: شكل بطاقات المنتجات من لوحة التحكم (ps-<style>؛ classic أو فارغ = الشكل الأصلي)
  // طرق عرض القسم الجديدة (لوحة التحكم ← الأقسام ← «العرض في الصفحة الرئيسية»): .prow.pv.pv-<view>، بنفس بطاقات المنتج (شكل البطاقة ps-* لا يُطبَّق عليها)
  const VIEWS = ['featured', 'list', 'spot', 'circles', 'bento', 'band'];
  // المنتجات فقط بدون العنوان (تُستخدم أيضاً داخل «تبويبات الأقسام» في home.js)
  const rowBody = (layout, cards) => VIEWS.includes(layout) ? `<div class="pv-g">${cards}</div>` : layout === 'grid'
        ? `<div class="prow-grid">${cards}</div>`
        : `<div class="prow-scroll">
        <button type="button" class="prow-arrow prev" aria-label="السابق"><svg viewBox="0 0 24 24"><path d="m9 6 6 6-6 6"/></svg></button>
        <div class="prow-track">${cards}</div>
        <button type="button" class="prow-arrow next" aria-label="التالي"><svg viewBox="0 0 24 24"><path d="m15 6-6 6 6 6"/></svg></button>
      </div>`;
  // كلاس شكل البطاقات للصف (يبدأ بمسافة)، وفارغ للكلاسيكي ولطرق العرض الجديدة
  const psClass = (layout, style) => !VIEWS.includes(layout) && /^[a-z]+$/.test(style || '') && style !== 'classic' ? ' ps-' + style : '';
  function row(id, title, layout, cards, link, style) {
    const view = VIEWS.includes(layout), ps = psClass(layout, style);
    return `<section class="prow${ps}${view ? ' pv pv-' + layout : ''}" aria-labelledby="t-${id}">
      <div class="prow-head">
        <h2 id="t-${id}">${escH(title)}</h2>
        ${link ? `<a href="${escH(link)}" class="prow-all">عرض الكل${ARROW}</a>` : ''}
      </div>
      ${rowBody(layout, cards)}
    </section>`;
  }
  // «عرض كبير متحرك»: منتج واحد في كل شريحة + أسهم ونقاط ومصغّرات (الصفحات عربية: التالي على اليسار)
  function spots(scope) {
    scope.querySelectorAll('.pv-spot:not([data-pv])').forEach(sec => {
      sec.dataset.pv = '1';
      const g = sec.querySelector('.pv-g'), cards = [...g.children];
      if (cards.length < 2) return;
      const src = c => c.querySelector('.pc-img img')?.getAttribute('src') || '';
      sec.insertAdjacentHTML('beforeend', `<div class="pv-th">${cards.map((c, i) => `<button type="button" class="pv-tb${i ? '' : ' on'}" aria-label="المنتج ${i + 1}"><img src="${escH(src(c))}" alt="" loading="lazy"${sync(src(c))}></button>`).join('')}</div>
        <div class="pv-nav"><button type="button" class="pv-ar prev" aria-label="السابق"><svg viewBox="0 0 24 24"><path d="m9 6 6 6-6 6"/></svg></button>
        <span class="pv-dots" aria-hidden="true">${cards.map((c, i) => `<i${i ? '' : ' class="on"'}></i>`).join('')}</span>
        <button type="button" class="pv-ar next" aria-label="التالي"><svg viewBox="0 0 24 24"><path d="m15 6-6 6 6 6"/></svg></button></div>`);
      const rtl = getComputedStyle(g).direction === 'rtl';
      const pos = () => Math.max(0, Math.min(cards.length - 1, Math.round(Math.abs(g.scrollLeft) / (g.clientWidth || 1))));
      const go = i => g.scrollTo({ left: (rtl ? -1 : 1) * Math.max(0, Math.min(cards.length - 1, i)) * g.clientWidth, behavior: 'smooth' });
      const sync = () => {
        const i = pos();
        sec.querySelectorAll('.pv-dots i').forEach((d, k) => d.classList.toggle('on', k === i));
        sec.querySelectorAll('.pv-tb').forEach((b, k) => b.classList.toggle('on', k === i));
        sec.querySelector('.pv-ar.prev').disabled = i === 0;
        sec.querySelector('.pv-ar.next').disabled = i === cards.length - 1;
      };
      sec.querySelector('.pv-ar.prev').addEventListener('click', () => go(pos() - 1));
      sec.querySelector('.pv-ar.next').addEventListener('click', () => go(pos() + 1));
      sec.querySelectorAll('.pv-tb').forEach((b, k) => b.addEventListener('click', () => go(k)));
      g.addEventListener('scroll', sync, { passive: true });
      sync();
    });
  }
  // أسهم التمرير (الديسكتوب). في الصفحات العربية «التالي» يحرّك المحتوى لليسار
  function arrows(scope) {
    spots(scope);
    scope.querySelectorAll('.prow-scroll:not([data-arrows])').forEach(box => {
      box.dataset.arrows = '1';
      const track = box.querySelector('.prow-track');
      // أسهم الصف نفسه: البطاقات فيها أسهم تقليب صور بنفس الاسم (.pcg-nav.next)
      const prev = box.querySelector('.prow-arrow.prev'), next = box.querySelector('.prow-arrow.next');
      const step = () => track.clientWidth * 0.8;
      next.addEventListener('click', () => track.scrollBy({ left: -step(), behavior: 'smooth' }));
      prev.addEventListener('click', () => track.scrollBy({ left: step(), behavior: 'smooth' }));
      const update = () => {
        const max = track.scrollWidth - track.clientWidth;
        const pos = Math.abs(track.scrollLeft);
        prev.hidden = pos < 5;
        next.hidden = pos > max - 5;
      };
      track.addEventListener('scroll', update, { passive: true });
      // في الجوال يتغيّر ارتفاع الشاشة مع ظهور/اختفاء شريط المتصفح أثناء التمرير: نتجاهله ونحدّث مع تغيّر العرض فقط
      let w = innerWidth, raf = 0;
      window.addEventListener('resize', () => {
        if (innerWidth === w || raf) return;
        w = innerWidth;
        raf = requestAnimationFrame(() => { raf = 0; update(); });
      });
      update();
    });
  }

  // تقليب الصور: النقاط تتبع السحب، والأسهم (للماوس فقط) تقلّب بدون فتح المنتج
  function galPos(track) {
    const w = track.clientWidth || 1, n = track.children.length;
    return Math.max(0, Math.min(n - 1, Math.round(Math.abs(track.scrollLeft) / w)));
  }
  function galSync(track) {
    const box = track.parentElement, i = galPos(track), n = track.children.length;
    box.querySelectorAll('.pcg-dots i').forEach((d, k) => d.classList.toggle('on', k === i));
    box.classList.toggle('at-start', i === 0);
    box.classList.toggle('at-end', i === n - 1);
  }
  // الصور المخفية (data-src) تُحمَّل عند أول تفاعل مع البطاقة فقط (مرور/لمس/تركيز/سحب/أسهم) — قبل بدء السحب حتى لا تظهر شريحة فارغة
  function galLoad(box) {
    box.querySelectorAll('img[data-src]').forEach(img => { img.src = img.dataset.src; img.removeAttribute('data-src'); });
  }
  const galWake = e => { const b = e.target.closest && e.target.closest('.pc-gal'); if (b) galLoad(b); };
  ['pointerover', 'pointerdown', 'touchstart', 'focusin'].forEach(t => document.addEventListener(t, galWake, { capture: true, passive: true }));
  document.addEventListener('scroll', e => { const t = e.target; if (t.classList && t.classList.contains('pcg-track')) { galLoad(t.parentElement); galSync(t); } }, true);
  document.addEventListener('click', e => {
    const b = e.target.closest && e.target.closest('.pcg-nav'); if (!b) return;
    e.preventDefault(); e.stopPropagation();
    galLoad(b.parentElement);
    const track = b.parentElement.querySelector('.pcg-track');
    // الصفحات عربية: الصورة التالية على اليسار
    track.scrollBy({ left: (b.classList.contains('next') ? -1 : 1) * track.clientWidth, behavior: 'smooth' });
  }, true);

  return { sync, marks, swatches, tinted, urlOf, press, ready, IMG, byId, dbCard, fmt, priceHtml, skeleton, row, rowBody, psClass, arrows, VIEWS };
})();

/* آيفون وآيباد: صف ينسحب يمين ويسار (overflow auto) يرسمه سفاري كطبقة مستقلة، ولا يبدأ رسمها إلا لحظة دخوله الشاشة،
   فيظهر عنوان القسم وتحته فراغ عند النزول السريع. الحل: الصف خارج الشاشة وأثناء النزول جزء عادي من الصفحة (تُرسم مقدماً)،
   ويصير قابلاً للسحب (rs-on) وهو ظاهر أول ما تبطئ الصفحة أو تقف. التصميم في style.css (html[data-rs]). باقي الأجهزة بدون تغيير */
(() => {
  if (!window.IntersectionObserver || !window.CSS || !CSS.supports('-webkit-touch-callout', 'none')) return;
  const ROWS = '.prow-track:not(.cst-r), .pcg-track, .dl-track, .pw-track, .pwh-track, .ctb-tabs, .pv-spot .pv-g, .pv-circles .pv-g, .pv-band .pv-g';
  const known = new WeakSet(), shown = new Set();
  let timer = 0, raf = 0, y0 = scrollY, t0 = 0;
  const wake = () => shown.forEach(el => el.classList.add('rs-on'));
  const calm = () => { clearTimeout(timer); timer = setTimeout(wake, 90); };
  // آخر الانزلاق بطيء ويطول: لا ننتظر الوقوف التام حتى لا تضيع أول سحبة على الصف (السرعة px/ms كل 50ms)
  const onScroll = () => {
    calm();
    const t = performance.now(), dt = t - t0;
    if (dt < 50) return;
    if (dt < 200 && Math.abs(scrollY - y0) / dt < .4) wake();
    y0 = scrollY; t0 = t;
  };
  const io = new IntersectionObserver(list => {
    list.forEach(({ target, isIntersecting }) => {
      if (isIntersecting) shown.add(target);
      else { shown.delete(target); target.classList.remove('rs-on'); }
    });
    calm();
  });
  const find = () => {
    raf = 0;
    document.querySelectorAll(ROWS).forEach(el => { if (!known.has(el)) { known.add(el); io.observe(el); } });
  };
  document.documentElement.setAttribute('data-rs', '');
  addEventListener('scroll', onScroll, { passive: true });
  // الأقسام تُضاف بعد فتح الصفحة
  new MutationObserver(() => { raf = raf || requestAnimationFrame(find); }).observe(document.documentElement, { childList: true, subtree: true });
  find();
})();
