/* «منتج الأسبوع» في رئيسية المتجر: العدّاد حتى نهاية العرض + التقليب بالأسهم والنقاط والسحب (مثل التطبيق) */
(() => {
  const box = document.getElementById('productWeek');
  if (!box) return;

  // العدّاد: «3 يوم 04:59:54» — ينتهي الوقت ← تختفي البطاقة
  const ends = Date.parse(box.dataset.ends || '');
  const cds = [...box.querySelectorAll('.pw-cd')];   // شكل hero: عدّاد في كل بطاقة
  if (cds.length && ends) {
    const two = n => String(n).padStart(2, '0');
    const tick = () => {
      const left = Math.floor((ends - Date.now()) / 1000);
      if (left <= 0) { box.remove(); clearInterval(timer); return; }
      const d = Math.floor(left / 86400);
      cds.forEach(cd => {
        const days = cd.querySelector('.pw-days');
        days.textContent = d > 0 ? d + ' يوم' : '';
        days.hidden = d === 0;
        cd.querySelector('.pw-t').textContent = `${two(Math.floor(left / 3600) % 24)}:${two(Math.floor(left / 60) % 60)}:${two(left % 60)}`;
        cd.hidden = false;
      });
    };
    const timer = setInterval(tick, 1000);
    tick();
  }

  if (box.classList.contains('pwh')) { hero(); return; }

  const track = box.querySelector('.pw-track');
  const items = [...box.querySelectorAll('.pw-item')];
  if (items.length < 2) return;
  const prev = box.querySelector('.pw-prev'), next = box.querySelector('.pw-next');
  const dots = [...box.querySelectorAll('.pw-dots button')];
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
  let index = 0;

  const current = () => {
    const mid = track.getBoundingClientRect().left + track.clientWidth / 2;
    let best = 0, dist = Infinity;
    items.forEach((it, i) => { const r = it.getBoundingClientRect(); const d = Math.abs(r.left + r.width / 2 - mid); if (d < dist) { dist = d; best = i; } });
    return best;
  };
  const paint = () => {
    index = current();
    prev.disabled = index === 0;
    next.disabled = index === items.length - 1;
    dots.forEach((b, i) => b.setAttribute('aria-current', i === index ? 'true' : 'false'));
  };
  const go = i => {
    i = Math.max(0, Math.min(items.length - 1, i));
    const delta = items[i].getBoundingClientRect().left - track.getBoundingClientRect().left;
    track.scrollBy({ left: delta, behavior: reduce ? 'auto' : 'smooth' });
  };

  let raf = 0;
  track.addEventListener('scroll', () => { cancelAnimationFrame(raf); raf = requestAnimationFrame(paint); }, { passive: true });
  prev.addEventListener('click', () => go(index - 1));
  next.addEventListener('click', () => go(index + 1));
  dots.forEach((b, i) => b.addEventListener('click', () => go(i)));
  box.addEventListener('keydown', e => {
    if (e.key === 'ArrowLeft') { e.preventDefault(); go(index + 1); }   // بالعربي: اليسار = التالي
    if (e.key === 'ArrowRight') { e.preventDefault(); go(index - 1); }
  });
  addEventListener('resize', () => { if (track.clientWidth) go(index); });
  paint();

  // الشكل الأصفر الكبير: بطاقة واحدة في الجوال والآيباد (تتغير تلقائياً أو بالسحب) وعدة بطاقات بجانب بعض في الشاشات الكبيرة ← النقاط حسب مواضع التمرير الفعلية
  function hero() {
    const track = box.querySelector('.pwh-track'), items = [...track.children];
    if (items.length < 2) return;
    const prev = box.querySelector('.pw-prev'), next = box.querySelector('.pw-next');
    const dots = [...box.querySelectorAll('.pwh-dots button')];
    const reduce = matchMedia('(prefers-reduced-motion: reduce)');
    let stops = [0], index = 0;
    const paint = () => {
      const x = Math.abs(track.scrollLeft);
      index = stops.reduce((b, s, i) => Math.abs(s - x) < Math.abs(stops[b] - x) ? i : b, 0);
      prev.disabled = index === 0;
      next.disabled = index === stops.length - 1;
      dots.forEach((b, i) => b.setAttribute('aria-current', i === index ? 'true' : 'false'));
    };
    const measure = () => {
      const max = track.scrollWidth - track.clientWidth;
      const right = items[0].getBoundingClientRect().right;
      stops = [];
      items.forEach(it => { const s = Math.min(max, right - it.getBoundingClientRect().right); if (!stops.length || s - stops[stops.length - 1] > 8) stops.push(s); });
      dots.forEach((b, i) => { b.hidden = i >= stops.length; });
      box.classList.toggle('pwh-fit', stops.length < 2);
      paint();
      restart();
    };
    const go = i => track.scrollTo({ left: -stops[Math.max(0, Math.min(stops.length - 1, i))], behavior: reduce.matches ? 'auto' : 'smooth' });
    // التغيير التلقائي (بطاقة واحدة في الشاشة فقط، والثواني من لوحة التحكم؛ 0 = موقّف): يتوقف عند اللمس أو الماوس أو التركيز، وعند إخفاء الصفحة أو خروج القسم من الشاشة (مثل السلايدر)
    const every = (Number(box.dataset.autoplay) || 0) * 1000;
    let timer = null, hold = false, hover = false, focus = false, visible = false;
    const stop = () => { clearInterval(timer); timer = null; };
    function restart() {
      stop();
      if (!every || hold || hover || focus || !visible || document.hidden || reduce.matches || stops.length < items.length || items[0].offsetWidth < track.clientWidth * .6) return;
      ready(index + 1);
      timer = setInterval(() => { const i = (index + 1) % stops.length; go(i); ready(i + 1); }, every);
    }
    // صورة البطاقة القادمة تتحمّل قبل دورها حتى لا تظهر فارغة
    const ready = i => { const img = items[i % items.length].querySelector('img'); if (img) img.loading = 'eager'; };
    let raf = 0, w = innerWidth, back = 0;
    track.addEventListener('scroll', () => { cancelAnimationFrame(raf); raf = requestAnimationFrame(paint); }, { passive: true });
    track.addEventListener('touchstart', () => { hold = true; clearTimeout(back); stop(); }, { passive: true });
    ['touchend', 'touchcancel'].forEach(t => track.addEventListener(t, () => { clearTimeout(back); back = setTimeout(() => { hold = false; restart(); }, 1500); }, { passive: true }));
    box.addEventListener('pointerenter', e => { if (e.pointerType === 'mouse') { hover = true; stop(); } });
    box.addEventListener('pointerleave', e => { if (e.pointerType === 'mouse') { hover = false; restart(); } });
    box.addEventListener('focusin', e => { if (e.target.matches(':focus-visible')) { focus = true; stop(); } });
    box.addEventListener('focusout', () => { focus = false; restart(); });
    document.addEventListener('visibilitychange', restart);
    new IntersectionObserver(([e]) => { visible = e.isIntersecting; restart(); }, { threshold: .5 }).observe(box);
    prev.addEventListener('click', () => { go(index - 1); restart(); });
    next.addEventListener('click', () => { go(index + 1); restart(); });
    dots.forEach((b, i) => b.addEventListener('click', () => { go(i); restart(); }));
    box.addEventListener('keydown', e => {
      if (e.key === 'ArrowLeft') { e.preventDefault(); go(index + 1); }   // بالعربي: اليسار = التالي
      if (e.key === 'ArrowRight') { e.preventDefault(); go(index - 1); }
    });
    // تدوير الشاشة: نبقى على نفس المنتج
    addEventListener('resize', () => { if (innerWidth !== w) { w = innerWidth; const i = index; measure(); track.scrollTo({ left: -stops[Math.min(i, stops.length - 1)], behavior: 'auto' }); } });
    measure();
  }
})();
