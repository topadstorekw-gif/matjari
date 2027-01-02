// شبكة أو قائمة: طريقة عرض المنتجات في صفحات الأقسام والعلامات والبحث والعروض وكل المنتجات.
// الاختيار يُحفظ في جهاز العميل (mj-view) ويُطبَّق قبل الرسم من <head> الصفحة (الكلاس vw-list على <html>)، والشكل كله في style.css.
(() => {
  const KEY = 'mj-view', root = document.documentElement;
  const box = document.querySelector('.vwt'), grid = document.querySelector('.search-page .sp-grid');
  if (!box || !grid) return;
  const isList = () => root.classList.contains('vw-list');

  // ===== القائمة فقط: المنتج يملأ مربع صورته =====
  // كثير من صور المنتجات حولها فراغ أبيض كبير، فيصغر المنتج في الصورة الضيقة. نقيس مكانه على نسخة 48px ونكبّره بـ ‎--z --x --y
  // والصورة تبقى مخفية لحظة القياس (الكلاس fz = جاهزة) حتى لا تظهر صغيرة ثم تكبر
  const N = 48, seen = new Map();
  root.classList.add('vw-fit');
  let ctx = null;
  function fit(img) {
    img.classList.add('fz');
    const src = img.currentSrc || img.src;
    if (!src || !img.naturalWidth) return;
    let v = seen.get(src);
    if (v === undefined) {
      v = null;
      try {
        ctx ??= Object.assign(document.createElement('canvas'), { width: N, height: N }).getContext('2d', { willReadFrequently: true });
        ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, N, N);
        const k = N / Math.max(img.naturalWidth, img.naturalHeight), w = img.naturalWidth * k, h = img.naturalHeight * k;
        ctx.drawImage(img, (N - w) / 2, (N - h) / 2, w, h);
        const d = ctx.getImageData(0, 0, N, N).data;
        let l = N, r = -1, t = N, b = -1;
        for (let i = 0, p = 0; p < N * N; p++, i += 4) {
          if (d[i] > 244 && d[i + 1] > 244 && d[i + 2] > 244) continue;
          const x = p % N, y = (p / N) | 0;
          if (x < l) l = x; if (x > r) r = x; if (y < t) t = y; if (y > b) b = y;
        }
        if (r >= 0) {
          const z = Math.min(1.9, .97 * N / Math.max(r - l + 1, b - t + 1)), pc = (a, c) => ((.5 - (a + c + 1) / 2 / N) * 100).toFixed(1) + '%';
          v = [z.toFixed(3), pc(l, r), pc(t, b)];
        }
      } catch (e) { /* صورة من موقع ثانٍ لا تُقرأ: تبقى بحجمها */ }
      seen.set(src, v);
    }
    if (v) { const s = img.style; s.setProperty('--z', v[0]); s.setProperty('--x', v[1]); s.setProperty('--y', v[2]); }
  }
  // الصورة تُقاس لحظة وصولها، والمعروف قياسها فوراً، والباقي على دفعات صغيرة حتى لا تعلّق الصفحة
  grid.addEventListener('load', e => { if (isList() && e.target.tagName === 'IMG') fit(e.target); }, true);
  grid.addEventListener('error', e => e.target.classList?.add('fz'), true);
  const all = () => {
    const wait = [];
    grid.querySelectorAll('.pc-img img').forEach(i => { if (!i.complete || !i.src || i.classList.contains('fz')) return; seen.has(i.src) ? fit(i) : wait.push(i); });
    const near = wait.filter(i => { const y = i.getBoundingClientRect().top; return y > -200 && y < innerHeight + 200; });
    near.splice(0, 8).forEach(fit);
    const rest = wait.filter(i => !i.classList.contains('fz'));
    const step = () => { rest.splice(0, 3).forEach(fit); if (rest.length) setTimeout(step, 16); };
    if (rest.length) setTimeout(step, 16);
  };
  new MutationObserver(() => { if (isList()) all(); }).observe(grid, { childList: true, subtree: true });

  const show = v => {
    const list = v === 'list';
    root.classList.toggle('vw-list', list);
    box.querySelectorAll('button').forEach(b => b.setAttribute('aria-pressed', String((b.dataset.view === 'list') === list)));
    if (list) all();
  };
  box.addEventListener('click', e => {
    const b = e.target.closest('button');
    if (!b) return;
    show(b.dataset.view);
    try { localStorage.setItem(KEY, b.dataset.view); } catch (x) { /* التصفح الخاص: يبقى لهذه الصفحة */ }
  });
  // الرجوع بالمتصفح لصفحة محفوظة: نفس آخر اختيار
  addEventListener('pageshow', e => { if (e.persisted) { try { show(localStorage.getItem(KEY) === 'list' ? 'list' : 'grid'); } catch (x) { /* */ } } });
  show(isList() ? 'list' : 'grid');
})();
