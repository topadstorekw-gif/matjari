// ستوري المنتجات في رئيسية المتجر: نفس تصميم التطبيق وسلوكه (lib/widgets/product_stories.dart).
// الدوائر والبيانات من الخادم (App\Services\AppStories::html)، وهنا العارض والحركة. الشكل في css/stories.css
(function () {
  const box = document.getElementById('stories'), raw = document.getElementById('storiesData');
  if (!box || !raw) return;
  const { items, seconds, name, logo } = JSON.parse(raw.textContent);
  const KEY = 'stories-seen-v1', $ = (s, r = document) => r.querySelector(s);
  const el = (h) => { const t = document.createElement('template'); t.innerHTML = h.trim(); return t.content.firstChild; };
  const ic = d => `<svg viewBox="0 0 24 24" aria-hidden="true">${d}</svg>`;
  const L = ic('<path d="m15 5-7 7 7 7"/>'), R = ic('<path d="m9 5 7 7-7 7"/>'), X = ic('<path d="M6 6l12 12M18 6 6 18"/>');
  const CART = ic('<path d="M3 4h3l2.5 11h10L21 7H7"/><circle cx="10" cy="19.5" r="1.3"/><circle cx="17" cy="19.5" r="1.3"/>'), OK = ic('<path d="m5 12.5 4.5 4.5L19 7.5"/>');
  const kd = n => Catalog.fmt(n) + ' د.ك', still = matchMedia('(prefers-reduced-motion:reduce)');
  let seen = []; try { seen = JSON.parse(localStorage.getItem(KEY)) || []; } catch (e) { /* */ }

  // ===== الدوائر =====
  // الدائرة = منتج أو صورة أو قسم فيه عدة منتجات؛ c رقم دائرة العنصر، وfirst أول عنصر في كل دائرة
  const rail = $('.stq-in', box), dots = [...rail.children], first = dots.map((_, c) => items.findIndex(s => s.c === c));
  dots.forEach((b, c) => {
    const i = first[c], s = items[i];
    let im = $('img', b);
    if (!im) { im = new Image(); im.alt = ''; im.src = Catalog.IMG.placeholder; $('.stq-r>span', b).append(im); return bind(b, i); }
    if (s.type !== 'image') { if (im.complete && im.naturalWidth) trim(im); else im.addEventListener('load', () => trim(im), { once: true }); }
    bind(b, i);
  });
  function bind(b, i) {
    b.addEventListener('click', () => open(i));
    // المحتوى يتجهز من أول لمسة، فتبدأ حركة الفتح بدون انتظار
    b.addEventListener('pointerdown', () => { ahead(items[i]); if (!v.classList.contains('up')) draw(i); });
  }
  // المنتج أكبر داخل الدائرة: نقص الفراغ الأبيض حوله
  function trim(im) {
    try {
      const c = document.createElement('canvas'), n = 80, g = c.getContext('2d', { willReadFrequently: true }), k = n / Math.max(im.naturalWidth, im.naturalHeight), w = Math.round(im.naturalWidth * k), h = Math.round(im.naturalHeight * k);
      c.width = w; c.height = h; g.fillStyle = '#fff'; g.fillRect(0, 0, w, h); g.drawImage(im, 0, 0, w, h);
      const d = g.getImageData(0, 0, w, h).data; let x0 = w, x1 = 0, y0 = h, y1 = 0;
      for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) { const p = (y * w + x) * 4; if (Math.min(d[p], d[p + 1], d[p + 2]) < 238) { x0 = Math.min(x0, x); x1 = Math.max(x1, x + 1); y0 = Math.min(y0, y); y1 = Math.max(y1, y + 1); } }
      if (x1 <= x0) return;
      const z = Math.min(2.2, 1.04 * n / Math.hypot(x1 - x0, y1 - y0));
      im.style.transform = `scale(${z}) translate(${((w / 2 - (x0 + x1) / 2) / n * 100).toFixed(2)}%,${((h / 2 - (y0 + y1) / 2) / n * 100).toFixed(2)}%)`;
    } catch (e) { /* */ }
  }
  function arrows() { const m = rail.scrollWidth - rail.clientWidth, x = Math.abs(rail.scrollLeft); $('.stq-a.p', box).classList.toggle('on', x > 4); $('.stq-a.n', box).classList.toggle('on', x < m - 4); }
  rail.addEventListener('scroll', arrows, { passive: true });
  $('.stq-a.p', box).onclick = () => rail.scrollBy({ left: rail.clientWidth * .7, behavior: still.matches ? 'auto' : 'smooth' });
  $('.stq-a.n', box).onclick = () => rail.scrollBy({ left: -rail.clientWidth * .7, behavior: still.matches ? 'auto' : 'smooth' });
  new ResizeObserver(arrows).observe(rail);

  // ===== العارض =====
  // div جاهز ومخفي (visibility) وليس <dialog>: ‏showModal يعيد حساب الصفحة كاملة فتعلّق لحظة الفتح على الجوال الضعيف
  const v = el(`<div class="stv" role="dialog" aria-modal="true" aria-label="ستوري المنتجات"><div class="stv-bg"></div><button type="button" class="stv-s p" aria-label="السابق">${R}</button><div class="stv-b">
    <div class="stv-h"><div class="stv-l${items.length > 50 ? ' x2' : items.length > 20 ? ' many' : ''}">${'<i><b></b></i>'.repeat(items.length)}</div><div class="stv-t"><img alt=""><span></span><button type="button" class="stv-x" aria-label="إغلاق">${X}</button></div></div>
    <div class="stv-p"><img alt=""><div class="stv-z"><button type="button" aria-label="السابق"></button><button type="button" aria-label="التالي"></button></div></div>
    <div class="stv-c"><h3></h3><div class="stv-m"></div><button type="button" class="stv-g add"></button><a class="stv-g see">رؤية المنتج بالكامل</a></div>
    <div class="stv-v"><a class="stv-g go">زيارة</a></div></div><button type="button" class="stv-s n" aria-label="التالي">${L}</button></div>`);
  document.body.append(v);
  if (logo) $('.stv-t img', v).src = logo; else $('.stv-t img', v).hidden = true; $('.stv-t span', v).textContent = name;
  const b = $('.stv-b', v), im = $('.stv-p>img', v), bars = [...v.querySelectorAll('.stv-l b')], btn = $('.add', v), [pv, nx] = v.querySelectorAll('.stv-z button');
  let at = 0, ready = -1, t = 0, last = 0, on = false, down = false, wait = 0, tm = 0;
  const label = () => { btn.className = 'stv-g add'; btn.innerHTML = CART + `<span>${items[at].preorder && !items[at].stock ? 'احجز الآن' : items[at].options ? 'عرض الخيارات' : 'أضف للسلة'}</span>`; };

  function draw(i) {
    at = ready = i;
    const s = items[i], pic = s.type === 'image', small = !on && !pic && !s.full && s.thumb;   // الفتح بالصورة الصغيرة (جاهزة من الدائرة)، والكبيرة بعد الحركة
    v.classList.toggle('pic', pic); v.classList.remove('lt'); im.style.cssText = ''; im.parentNode.style.background = '';
    im.onload = pic ? fill : null; im.src = small || s.image || Catalog.IMG.placeholder; im.alt = s.name; if (pic && im.complete) fill();
    if (on && !still.matches) im.animate(pic ? [{ opacity: 0 }, { opacity: 1 }] : [{ opacity: 0, transform: 'scale(.94)' }, { opacity: 1, transform: 'none' }], { duration: 320, easing: 'cubic-bezier(.2,.7,.3,1)' });
    $('.stv-c', v).hidden = pic; $('.stv-v', v).hidden = !pic;
    if (pic) {
      // رابط موقع ثاني (انستقرام…) يفتح في تبويب جديد ويبقى المتجر مفتوحاً
      const go = $('.go', v), out = new URL(s.link, location.href).host !== location.host;
      go.href = s.link; go.target = out ? '_blank' : ''; go.rel = out ? 'noopener' : '';
    }
    else {
      $('.stv-c h3', v).textContent = s.name; $('.see', v).href = '/p/' + encodeURIComponent(s.slug); label();
      const off = s.old > s.price ? Math.round((1 - s.price / s.old) * 100) : 0;
      $('.stv-m', v).innerHTML = `<bdi>${kd(s.price)}</bdi>` + (s.old > s.price ? `<s><bdi>${kd(s.old)}</bdi></s>` : '') + (off ? `<em>خصم ${off}%</em>` : '');
    }
  }
  function show(i) {
    if (on || ready !== i) draw(i);
    t = 0; wait = 0; clearTimeout(tm);
    const s = items[i];
    bars.forEach((x, k) => { x.style.transform = `scaleX(${k < i ? 1 : 0})`; });
    if (!seen.includes(String(s.id))) seen.push(String(s.id));
    dots.forEach(d => { if (d.dataset.id.split(' ').every(x => seen.includes(x))) d.classList.add('seen'); });
    try { localStorage.setItem(KEY, JSON.stringify(seen.filter(x => items.some(s => String(s.id) === x)))); } catch (e) { /* */ }
    const d = dots[s.c].getBoundingClientRect(), r = rail.getBoundingClientRect();
    if (d.left < r.left) rail.scrollLeft += d.left - r.left - 8; else if (d.right > r.right) rail.scrollLeft += d.right - r.right + 8;
    $('.stv-s.p', v).disabled = i === 0;
    setTimeout(() => {   // بعد حركة الدخول
      if (!on || at !== i) return;
      ahead(items[i + 1]); ahead(s);
      if (s.type !== 'image') s.done?.then(() => { if (on && at === i && s.image && !im.src.endsWith(s.image)) im.src = s.image; });
    }, 450);
  }
  // صورة المالك كاملة بدون قص تحت الاسم، ولون أطرافها يكمل الباقي (FillPhoto في التطبيق)
  function fill() {
    const box = im.parentNode, W = box.clientWidth, H = box.clientHeight, iw = im.naturalWidth, ih = im.naturalHeight;
    if (!iw || items[at].type !== 'image' || getComputedStyle(box).position !== 'absolute') return;
    const hd = $('.stv-h', v).offsetHeight, ft = 86, k = Math.min(W / iw, (H - hd) / ih), w = iw * k, h = ih * k, fr = H - hd - ft - h, top = fr >= 0 ? hd + fr / 2 : hd;
    im.style.cssText = `position:absolute;left:${(W - w) / 2}px;top:${top}px;width:${w}px;height:${h}px`;
    const c = edges(items[at], im); if (!c) return;
    v.classList.toggle('lt', c.dark);
    box.style.background = w < W - 1 ? `${c.l} left/50.5% 100% no-repeat,${c.r} right/50.5% 100% no-repeat` : `${c.t} top/100% ${top + 1}px no-repeat,${c.b} bottom/100% ${Math.max(0, H - top - h + 1)}px no-repeat`;
  }
  // ألوان أطراف الصورة تُحسب مرة واحدة لكل صورة، ومقدماً قبل ما يوصلها العميل (ahead) حتى لا تعلّق الحركة
  function edges(s, im) {
    if (s.edges !== undefined) return s.edges;
    try {
      const iw = im.naturalWidth, ih = im.naturalHeight, x = Math.max(1, iw * .012), y = Math.max(1, ih * .012);
      let dark = false;
      const edge = (end, side) => {
        const c = document.createElement('canvas'), g = c.getContext('2d', { willReadFrequently: true }); c.width = side ? 2 : 8; c.height = side ? 8 : 2;
        side ? g.drawImage(im, (iw - x) * end, 0, x, ih, 0, 0, 2, 8) : g.drawImage(im, 0, (ih - y) * end, iw, y, 0, 0, 8, 2);
        if (!end && !side) { const d = g.getImageData(0, 0, 8, 2).data; let l = 0; for (let i = 0; i < d.length; i += 4) l += (.2126 * (d[i] / 255) ** 2.2 + .7152 * (d[i + 1] / 255) ** 2.2 + .0722 * (d[i + 2] / 255) ** 2.2) / (d.length / 4); dark = l < .32; }
        return `url(${c.toDataURL()})`;
      };
      s.edges = { t: edge(0), b: edge(1), l: edge(0, 1), r: edge(1, 1) }; s.edges.dark = dark;
    } catch (e) { s.edges = null; }
    return s.edges;
  }
  function ahead(s) {
    if (!s?.image || s.ready) return;
    const n = s.ready = new Image(); n.src = s.image;
    s.done = (n.decode ? n.decode() : Promise.resolve()).then(() => { s.full = true; if (s.type === 'image') edges(s, n); }).catch(() => { /* */ });
  }
  function origin() {
    const r = $('.stq-r', dots[items[at].c]).getBoundingClientRect(), p = b.getBoundingClientRect();
    b.style.setProperty('--x', r.left + r.width / 2 - p.left + 'px'); b.style.setProperty('--y', r.top + r.height / 2 - p.top + 'px');
    const X = r.left + r.width / 2 - p.left, Y = r.top + r.height / 2 - p.top;
    b.style.setProperty('--far', Math.ceil(Math.hypot(Math.max(X, p.width - X), Math.max(Y, p.height - Y))) + 20 + 'px');
  }
  let end = 0;
  function open(i) {
    if (on) return;
    clearTimeout(end); show(i); b.style.transform = b.style.borderRadius = ''; origin();
    v.classList.add('up'); on = true; down = false; last = performance.now() + 420;
    // الحركة تبدأ بعد رسم المحتوى، فلا يأكل التجهيز أولها
    requestAnimationFrame(() => requestAnimationFrame(() => { if (!on) return; v.classList.add('on'); $('.stv-x', v).focus({ preventScroll: true }); }));
    requestAnimationFrame(tick);
  }
  function close() {
    if (!on) return; on = false; origin(); v.classList.remove('on', 'drag'); b.style.transform = '';
    dots[items[at].c].focus({ preventScroll: true });
    ready = -1; end = setTimeout(() => { v.classList.remove('up'); b.style.borderRadius = ''; }, still.matches ? 0 : 340);
  }
  function go(d) { const i = at + d; if (i >= items.length) close(); else show(Math.max(0, i)); }
  function tick(ms) {
    if (!on) return; const dt = Math.max(0, Math.min(ms - last, 100)); if (ms > last) last = ms;
    if (wait > 0) wait -= dt; else if (!down && !document.hidden && !v.classList.contains('hold')) t += dt;
    bars[at].style.transform = `scaleX(${Math.min(1, t / seconds / 1000)})`; if (t >= seconds * 1000) go(1); requestAnimationFrame(tick);
  }
  // نفس سلة المتجر، ولا نتجاوز الكمية المتوفرة (الحجز المسبق بلا حد)
  function add(s) {
    const id = 'db-' + s.id, pre = !s.stock && !!s.preorder, have = Cart.items().find(x => x.id === id)?.qty || 0;
    if (have >= (pre ? Cart.MAX_QTY : Math.min(s.stock, Cart.MAX_QTY))) return false;
    Cart.add({ id, name: s.name, img: s.thumb || Catalog.IMG.placeholder, price: s.price, old: s.old, ...(pre ? { preorder: true } : {}) });
    const c = document.querySelector('.cart'); c?.classList.remove('bump'); void c?.offsetWidth; c?.classList.add('bump');
    return true;
  }
  btn.onclick = () => {
    if (wait > 0 || document.body.classList.contains('purchase-off')) return;
    if (items[at].options) { v.classList.add('hold'); location.href = '/p/' + encodeURIComponent(items[at].slug); return; }   // له خيارات: الاختيار من صفحة المنتج
    const ok = add(items[at]); btn.classList.add(ok ? 'ok' : 'full');
    btn.innerHTML = ok ? OK + '<span role="status">تمت الإضافة</span>' : '<span role="status">لا توجد كمية إضافية متوفرة</span>'; wait = 1500; tm = setTimeout(label, 1500);
  };
  // فتح صفحة: الوقت يقف حتى لا ينتقل قبل ما تفتح، ويكمل إذا رجع العميل
  $('.see', v).onclick = $('.go', v).onclick = e => { if (!e.currentTarget.target && !e.metaKey && !e.ctrlKey) v.classList.add('hold'); };
  addEventListener('pageshow', () => v.classList.remove('hold'));
  $('.stv-x', v).onclick = close; $('.stv-s.p', v).onclick = () => go(-1); $('.stv-s.n', v).onclick = () => go(1);
  $('.stv-bg', v).onclick = close;
  // الصفحة تحت العارض ما تتحرك (بدون overflow على الصفحة كلها: يعيد حسابها كاملة ويعلّق لحظة الفتح على الجوال الضعيف)
  v.addEventListener('wheel', e => e.preventDefault(), { passive: false });
  v.addEventListener('keydown', e => { if (['ArrowUp', 'ArrowDown', 'PageUp', 'PageDown', 'Home', 'End'].includes(e.key) || (e.key === ' ' && !e.target.closest('button'))) e.preventDefault(); });
  document.addEventListener('keydown', e => {
    if (!on) return;
    if (e.key === 'Escape') close();
    if (e.key === 'ArrowLeft') go(1);
    if (e.key === 'ArrowRight') go(-1);
    // Tab يبقى داخل العارض
    if (e.key === 'Tab') {
      const f = [...v.querySelectorAll('button,a[href]')].filter(x => !x.disabled && x.offsetParent), k = f.indexOf(document.activeElement);
      if (k < 0 || k === (e.shiftKey ? 0 : f.length - 1)) { e.preventDefault(); f[e.shiftKey ? f.length - 1 : 0].focus(); }
    }
  });
  // الضغط المطوّل يوقف الوقت، والسحب للأسفل يغلق
  let y0 = 0, x0 = 0, t0 = 0, dy = 0, tap = true;
  b.addEventListener('pointerdown', e => { down = true; tap = true; y0 = e.clientY; x0 = e.clientX; t0 = performance.now(); dy = 0; });
  addEventListener('pointermove', e => {
    if (!down || !on) return; if (Math.hypot(e.clientY - y0, e.clientX - x0) > 10) tap = false;
    dy = Math.max(0, e.clientY - y0); if (dy > 10) { v.classList.add('drag'); b.style.transform = `translateY(${dy}px) scale(${1 - Math.min(dy, 400) / 2600})`; b.style.borderRadius = Math.min(dy * 1.5, 28) + 'px'; }
  });
  const up = () => {
    if (!down) return; down = false; const fast = dy > 30 && dy / (performance.now() - t0) > .9, was = v.classList.contains('drag');
    if (performance.now() - t0 > 400) tap = false; v.classList.remove('drag'); if (dy > 110 || fast) close(); else if (was) b.style.transform = b.style.borderRadius = '';
  };
  addEventListener('pointerup', up); addEventListener('pointercancel', up);
  pv.onclick = e => { if (tap || !e.detail) go(-1); }; nx.onclick = e => { if (tap || !e.detail) go(1); };
  addEventListener('resize', () => { if (on && items[at].type === 'image') { im.style.cssText = im.parentNode.style.background = ''; fill(); } });
})();
